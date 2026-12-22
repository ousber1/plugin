<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\BonDesigner\BonAssets;
use App\Services\Stationery\StationeryCarnet;
use App\Services\Stationery\StationeryCatalog;
use App\Services\Stationery\StationeryCosting;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryFonts;
use App\Services\Stationery\StationeryImposition;
use App\Services\Stationery\StationeryLayout;
use App\Services\Stationery\StationeryNumbering;
use App\Services\Stationery\StationeryPreflight;
use App\Services\Stationery\StationeryProfiles;
use App\Services\Stationery\StationeryRenderer;
use App\Services\Stationery\StationeryReports;
use App\Services\Stationery\StationerySvg;
use App\Services\Stationery\StationeryTemplates;
use App\Services\Stationery\StationeryWorkflow;

/**
 * SMART STATIONERY & DOCUMENT DESIGNER — créations (fiche, studio, BAT, chiffrage, carnet, numérotation,
 * imposition, commande POS, production). Les catalogues, modèles, profils, séries, rapports et réglages
 * sont dans StationeryAdminController.
 */
final class StationeryController extends Controller
{
    public static function crumbs(string $label, ?array $mid = null): array
    {
        return array_values(array_filter([['Papeterie', url('stationery')], $mid, [$label, null]]));
    }

    private function design(int $id): array
    {
        $d = StationeryDesigns::find($id);
        if (!$d) {
            http_response_code(404);
            $this->fail(t('st.err.not_found'), 'stationery/designs');
        }
        return $d;
    }

    private function ajaxFail(\Throwable $e): never
    {
        $this->json(['success' => false, 'message' => $e instanceof \DomainException ? $e->getMessage() : t('st.err.generic')], 422);
    }

    public static function pdfResponse(string $bytes, string $name, bool $download): never
    {
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $bytes;
        exit;
    }

    public static function fileResponse(string $path, string $name, string $mime, bool $download = true): never
    {
        if (!is_file($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    /* ================================================================== Tableau de bord */

    public function locale(): void
    {
        try {
            \App\Core\Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^stationery(/[a-z0-9/_-]*)?$#', $back) ? $back : 'stationery');
    }

    public function dashboard(): void
    {
        StationeryTemplates::ensureStarter();
        $this->view('stationery/dashboard', [
            'title' => t('st.title'), 'breadcrumbs' => [['Papeterie', null]],
            'k' => StationeryReports::kpis(),
            'recent' => StationeryDesigns::search([], 8, 0)['rows'],
            'queue' => StationeryDesigns::search(['status' => 'production'], 8, 0)['rows'],
            'waiting' => StationeryDesigns::search(['status' => 'waiting_approval'], 6, 0)['rows'],
        ]);
    }

    /* ================================================================== Nouveau document */

    public function create(): void
    {
        StationeryTemplates::ensureStarter();
        $customerId = Request::int('customer_id');
        $customer = $customerId ? $this->db->fetch("SELECT id, code, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE id = ? AND deleted_at IS NULL", [$customerId]) : null;
        $typeId = Request::int('type');
        $this->view('stationery/new', [
            'title' => t('st.new'), 'breadcrumbs' => self::crumbs(t('st.new')),
            'customer' => $customer, 'profiles' => $customer ? StationeryProfiles::forCustomer((int) $customer['id']) : [],
            'categories' => StationeryCatalog::categories(), 'types' => StationeryCatalog::types(),
            'typeId' => $typeId, 'templateId' => Request::int('template'),
            'templates' => $typeId ? StationeryTemplates::search(['type' => $typeId, 'customer' => $customer['id'] ?? null], 60)['rows'] : [],
            'series' => $customer ? StationeryNumbering::list((int) $customer['id']) : [],
            'papers' => $this->db->fetchAll('SELECT id, name, sheet_w_mm, sheet_h_mm FROM imposition_papers WHERE is_active = 1 ORDER BY name'),
        ]);
    }

    public function store(): void
    {
        try {
            $id = StationeryDesigns::create($_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/new', array_filter(['customer_id' => Request::int('customer_id'), 'type' => Request::int('document_type_id')]));
        }
        Session::flash('success', t('st.created'));
        $this->redirect('stationery/designs/' . $id . '/studio');
    }

    /* ================================================================== Liste, file de production, BAT */

    private function listing(string $view, string $title, array $forced): void
    {
        $f = ['q' => Request::string('q'), 'status' => Request::string('status'), 'type' => Request::int('type'), 'customer' => Request::int('customer'),
            'mine' => Request::string('mine') === '1'] + $forced;
        $page = max(1, Request::int('page', 1));
        $res = StationeryDesigns::search($f, 30, ($page - 1) * 30);
        $this->view('stationery/' . $view, [
            'title' => $title, 'breadcrumbs' => self::crumbs($title), 'rows' => $res['rows'], 'f' => $f,
            'pager' => new Paginator($res['total'], 30, $page), 'types' => StationeryCatalog::types(),
        ]);
    }

    public function index(): void
    {
        $this->listing('designs', t('st.designs'), []);
    }

    public function production(): void
    {
        $rows = StationeryDesigns::search(['status' => 'production'], 300, 0)['rows'];
        $cols = [];
        foreach (StationeryCatalog::PRODUCTION_STAGES as $s) {
            $cols[$s] = array_values(array_filter($rows, static fn($r) => $r['status'] === $s));
        }
        $this->view('stationery/production', ['title' => t('st.production_queue'), 'breadcrumbs' => self::crumbs(t('st.production_queue')), 'cols' => $cols,
            'delivered' => StationeryDesigns::search(['status' => 'delivered'], 10, 0)['rows']]);
    }

    public function approvals(): void
    {
        $this->view('stationery/approvals', ['title' => t('st.approvals'), 'breadcrumbs' => self::crumbs(t('st.approvals')),
            'waiting' => StationeryDesigns::search(['status' => 'waiting_approval'], 100, 0)['rows'],
            'approved' => StationeryDesigns::search(['status' => 'approved'], 100, 0)['rows'],
            'design' => StationeryDesigns::search(['status' => 'design'], 100, 0)['rows']]);
    }

    /* ================================================================== Fiche d'une création */

    public function show(int $id): void
    {
        $d = $this->design($id);
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null;
        $values = StationeryDesigns::values($d);
        $costing = StationeryCosting::latest($id);
        $calc = StationeryCarnet::calculate($d['layout'], $spec, (int) $d['quantity'], StationeryCarnet::paper((int) $d['paper_id'] ?: null), (float) Settings::get('st_waste_percent', 5));
        $this->view('stationery/design', [
            'title' => $d['number'], 'breadcrumbs' => self::crumbs($d['number'], [t('st.designs'), url('stationery/designs')]),
            'd' => $d, 'spec' => $spec, 'calc' => $calc, 'costing' => $costing,
            'preflight' => StationeryPreflight::check($d, $d['layout'], $values, $d['profile'], []),
            'versions' => StationeryDesigns::versions($id), 'reservation' => StationeryNumbering::activeForDesign($id),
            'reservations' => $this->db->fetchAll('SELECT * FROM stationery_numbering_reservations WHERE design_id = ? ORDER BY id DESC', [$id]),
            'series' => StationeryNumbering::list((int) $d['customer_id']), 'profiles' => StationeryProfiles::forCustomer((int) $d['customer_id']),
            'papers' => $this->db->fetchAll('SELECT id, name, sheet_w_mm, sheet_h_mm FROM imposition_papers WHERE is_active = 1 ORDER BY name'),
            'machines' => $this->db->fetchAll("SELECT id, name FROM machines WHERE status <> 'retired' ORDER BY name"),
            'users' => $this->db->fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'),
            'checklist' => StationeryDesigns::checklist($id), 'jobs' => StationeryImposition::jobs($id), 'activity' => StationeryDesigns::activity($id, 60),
            'tab' => Request::string('tab') ?: 'overview',
        ]);
    }

    public function update(int $id): void
    {
        $this->design($id);
        try {
            StationeryDesigns::update($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/designs/' . $id, ['tab' => Request::string('tab') ?: 'overview']);
    }

    public function status(int $id): void
    {
        $this->design($id);
        try {
            StationeryDesigns::setStatus($id, Request::string('status'), Request::string('note'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.status_changed'));
        $this->redirect('stationery/designs/' . $id);
    }

    public function duplicate(int $id): void
    {
        $this->design($id);
        $new = StationeryDesigns::duplicate($id);
        Session::flash('success', t('st.duplicated'));
        $this->redirect('stationery/designs/' . $new);
    }

    public function reorder(int $id): void
    {
        $this->design($id);
        try {
            $new = StationeryDesigns::reorder($id, Request::int('quantity') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.reordered'));
        $this->redirect('stationery/designs/' . $new);
    }

    public function delete(int $id): void
    {
        $this->design($id);
        try {
            StationeryDesigns::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.deleted'));
        $this->redirect('stationery/designs');
    }

    /* ================================================================== Studio */

    public function studio(int $id): void
    {
        $d = $this->design($id);
        if (!in_array($d['status'], StationeryDesigns::EDITABLE, true)) {
            Session::flash('warning', t('st.err.locked'));
        }
        $copy = StationeryCarnet::printCopies((int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null)[0] ?? ['label' => '', 'label_ar' => ''];
        $values = StationeryDesigns::values($d) + ['document_number' => StationeryDesigns::sampleNumber($d), 'copy_label' => (string) $copy['label'], 'copy_label_ar' => (string) ($copy['label_ar'] ?? '')];
        $this->studioView([
            'kind' => 'design', 'id' => $id, 'name' => $d['title'], 'number' => $d['number'], 'version' => (int) $d['version'], 'layout' => $d['layout'],
            'readonly' => !in_array($d['status'], StationeryDesigns::EDITABLE, true), 'values' => $values,
            'company' => StationeryProfiles::company($d['profile']), 'medical' => (bool) (int) $d['type']['is_medical'],
            'logoUrl' => $d['profile'] && $d['profile']['logo'] ? url('stationery/profiles/' . $d['profile_id'] . '/logo') : null,
            'urls' => ['save' => url('stationery/designs/' . $id . '/layout'), 'preview' => url('stationery/designs/' . $id . '/preview'),
                'check' => url('stationery/designs/' . $id . '/check'), 'svg' => url('stationery/designs/' . $id . '/svg'),
                'back' => url('stationery/designs/' . $id), 'template' => can('stationery.templates.manage') ? url('stationery/designs/' . $id . '/save-template') : null],
            'title' => $d['title'] . ' — ' . $d['number'], 'crumb' => [$d['number'], url('stationery/designs/' . $id)],
        ] + self::nfcBoot($id));
    }

    /** Carte NFC : zones antenne / puce affichées dans le studio, retour vers la commande NFC. */
    private static function nfcBoot(int $designId): array
    {
        if (!\App\Services\Nfc\NfcSetup::tablesExist()) {
            return [];
        }
        $n = \App\Core\Database::instance()->fetch('SELECT id, card_job_id FROM nfc_card_designs WHERE stationery_design_id = ?', [$designId]);
        if (!$n) {
            return [];
        }
        return ['nfcZones' => \App\Services\Nfc\NfcDesigns::zones((int) $n['id']),
            'nfcLabels' => array_combine(\App\Services\Nfc\NfcDesigns::ZONE_KINDS, array_map(static fn($k) => t('nfc.zone.' . $k), \App\Services\Nfc\NfcDesigns::ZONE_KINDS))];
    }

    /** Studio commun aux créations et aux modèles. */
    public function studioView(array $b): void
    {
        $b['urls'] += ['asset' => url('stationery/assets'), 'assetShow' => url('stationery/asset'), 'font' => url('stationery/font')];
        $b['formats'] = StationeryCatalog::FORMATS;
        $b['medicalText'] = t('st.medical_rule');
        unset($b['company']['logo_path']);
        $b['fields'] = StationeryLayout::FIELDS;
        $b['fonts'] = array_map(static fn($f) => ['key' => 'cf_' . $f['id'], 'name' => $f['name']], StationeryFonts::all());
        $b['labels'] = ['fields' => array_combine(StationeryLayout::FIELDS, array_map(static fn($k) => t('st.field.' . $k), StationeryLayout::FIELDS))];
        $this->view('stationery/studio', ['title' => $b['title'], 'breadcrumbs' => self::crumbs(t('st.studio'), $b['crumb']), 'boot' => $b]);
    }

    private function postedLayout(): array
    {
        $raw = (string) ($_POST['layout'] ?? '');
        if ($raw === '' || strlen($raw) > 4_000_000) {
            $this->json(['success' => false, 'message' => t('st.err.layout_invalid')], 422);
        }
        $l = json_decode($raw, true);
        if (!is_array($l)) {
            $this->json(['success' => false, 'message' => t('st.err.layout_invalid')], 422);
        }
        return StationeryLayout::normalize($l);
    }

    public function saveLayout(int $id): void
    {
        $this->design($id);
        $layout = $this->postedLayout();
        try {
            $v = StationeryDesigns::saveLayout($id, $layout, Request::int('version') ?: null);
            if (($title = trim(Request::string('name'))) !== '') {
                StationeryDesigns::update($id, ['title' => $title]);
            }
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $d = StationeryDesigns::get($id);
        $this->json(['success' => true, 'version' => $v, 'status' => $d['status'], 'message' => t('st.saved')]);
    }

    public function preview(int $id): void
    {
        $d = $this->design($id);
        $layout = $this->postedLayout();
        try {
            $pdf = StationeryDesigns::pdf($d, 'proof', $layout, t('st.preview') . ' ' . $d['number']);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        self::pdfResponse($pdf['pdf'], StationeryDesigns::fileName($d, 'preview'), false);
    }

    public function check(int $id): void
    {
        $d = $this->design($id);
        $layout = $this->postedLayout();
        $values = StationeryDesigns::values($d);
        try {
            $pdf = StationeryDesigns::pdf($d, 'proof', $layout);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $this->json(['success' => true] + StationeryPreflight::check($d, $layout, $values, $d['profile'], $pdf['warnings']));
    }

    /** Export SVG d'une face (aperçu vectoriel ; source des exports PNG / JPEG du navigateur). */
    public function svg(int $id): void
    {
        $d = $this->design($id);
        $layout = Request::isPost() ? $this->postedLayout() : $d['layout'];
        $side = max(0, min(1, Request::int('side')));
        $copies = StationeryCarnet::printCopies((int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null);
        $values = StationeryDesigns::values($d) + ['document_number' => StationeryDesigns::sampleNumber($d), 'copy_label' => $copies[0]['label'], 'copy_label_ar' => $copies[0]['label_ar']];
        $values['qr_code'] = StationeryLayout::resolve((string) $layout['qr_content'], $values);
        $values['barcode'] = StationeryLayout::resolve((string) $layout['barcode_content'], $values);
        $svg = StationerySvg::render($layout, $side, $values, StationeryProfiles::company($d['profile']), Request::string('bleed') !== '0');
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; img-src data:; style-src \'unsafe-inline\'');
        if (Request::string('dl') === '1') {
            header('Content-Disposition: attachment; filename="' . substr(StationeryDesigns::fileName($d, 'proof'), 0, -4) . '-' . ($side ? 'VERSO' : 'RECTO') . '.svg"');
        }
        echo $svg;
        exit;
    }

    /** PDF : proof (BAT d'exemple), print (fichier d'impression : tous les numéros réservés). */
    public function pdf(int $id): void
    {
        $d = $this->design($id);
        $mode = Request::string('mode') === 'print' ? 'print' : 'proof';
        if ($mode === 'print' && !in_array($d['status'], ['approved', 'ready', 'printing', 'finishing', 'quality_control', 'ready_delivery', 'delivered'], true)) {
            $this->fail(t('st.err.approval_required'), 'stationery/designs/' . $id);
        }
        try {
            $layout = $mode === 'print' && $d['approved_version_id'] ? StationeryDesigns::version($id, (int) $d['approved_version_id'])['layout'] : null;
            $pdf = StationeryDesigns::pdf($d, $mode, $layout);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        StationeryNumbering::log($id, 'design', $id, 'exported', strtoupper($mode) . ' PDF — ' . $pdf['pages'] . ' p.');
        self::pdfResponse($pdf['pdf'], StationeryDesigns::fileName($d, $mode === 'print' ? 'print' : 'proof'), Request::string('dl') === '1');
    }

    public function versionPdf(int $id, int $vid): void
    {
        $d = $this->design($id);
        try {
            $v = StationeryDesigns::version($id, $vid);
        } catch (\DomainException) {
            http_response_code(404);
            $this->fail(t('st.err.not_found'), 'stationery/designs/' . $id);
        }
        self::fileResponse(StationeryDesigns::dir() . '/' . basename((string) $v['pdf_path']), StationeryDesigns::fileName($d, 'proof', (int) $v['version_no']), 'application/pdf', Request::string('dl') === '1');
    }

    public function saveAsTemplate(int $id): void
    {
        $d = $this->design($id);
        try {
            $tid = StationeryTemplates::create(['name' => Request::string('name') ?: $d['title'], 'document_type_id' => $d['document_type_id'],
                'customer_id' => Request::string('scope') === 'customer' ? $d['customer_id'] : null, 'language' => Request::string('language') ?: 'fr',
                'portal_visible' => Request::string('portal') === '1'], $d['layout']);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'id' => $tid, 'message' => t('st.template_saved'), 'url' => url('stationery/templates/' . $tid . '/studio')]);
    }

    /* ================================================================== BAT, commande, production */

    public function sendProof(int $id): void
    {
        $this->design($id);
        try {
            $r = StationeryWorkflow::sendProof($id, Request::string('notify') !== '0', Request::string('note'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.proof_sent', ['c' => implode(', ', $r['channels'] ?? []) ?: '—']));
        if (!empty($r['url'])) {
            Session::flash('info', t('st.proof_link', ['u' => $r['url']]));
        }
        $this->redirect('stationery/designs/' . $id);
    }

    public function syncProof(int $id): void
    {
        $this->design($id);
        StationeryWorkflow::sync($id);
        $this->redirect('stationery/designs/' . $id);
    }

    public function order(int $id): void
    {
        $this->design($id);
        try {
            $r = StationeryWorkflow::order($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.ordered', ['so' => $r['sales_order_number'] ?? '', 'po' => $r['production_number'] ?? '']));
        if (!empty($r['stock_alert'])) {
            Session::flash('warning', t('st.stock.low', ['m' => $r['stock_alert']['material'], 'need' => $r['stock_alert']['need'], 'have' => $r['stock_alert']['have']]));
        }
        $this->redirect('stationery/designs/' . $id);
    }

    public function quote(int $id): void
    {
        $this->design($id);
        try {
            $qid = StationeryWorkflow::quote($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id);
        }
        Session::flash('success', t('st.quoted'));
        $this->redirect('quotations/' . $qid);
    }

    public function productionStep(int $id): void
    {
        $d = $this->design($id);
        try {
            StationeryWorkflow::production($d, Request::string('to'), Request::string('note'));
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->fail($e->getMessage(), Request::string('back') === 'queue' ? 'stationery/production' : 'stationery/designs/' . $id);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true]);
        }
        Session::flash('success', t('st.status_changed'));
        $this->redirect(Request::string('back') === 'queue' ? 'stationery/production' : 'stationery/designs/' . $id);
    }

    public function toggleCheck(int $id): void
    {
        $this->design($id);
        try {
            StationeryDesigns::toggleCheck($id, Request::string('key'), Request::string('on') === '1');
        } catch (\DomainException $e) {
            $this->ajaxFail($e);
        }
        $this->json(['success' => true, 'checklist' => StationeryDesigns::checklist($id)]);
    }

    /* ================================================================== Carnet, chiffrage, numérotation, imposition */

    public function carnetSave(int $id): void
    {
        $d = $this->design($id);
        if (!(int) $d['type']['is_carnet']) {
            $this->fail(t('st.err.not_carnet'), 'stationery/designs/' . $id);
        }
        if (!in_array($d['status'], StationeryDesigns::EDITABLE, true)) {
            $this->fail(t('st.err.locked'), 'stationery/designs/' . $id, ['tab' => 'carnet']);
        }
        $spec = StationeryCarnet::save($id, $_POST);
        // Quantité de la création = nombre de carnets
        $this->db->update('stationery_designs', ['quantity' => (int) $spec['books']], 'id = :id', ['id' => $id]);
        StationeryNumbering::log($id, 'design', $id, 'carnet', $spec['books'] . ' carnets × ' . $spec['sets_per_book'] . ' jeux × ' . $spec['copies_per_set'] . ' ex.');
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/designs/' . $id, ['tab' => 'carnet']);
    }

    public function costing(int $id): void
    {
        $d = $this->design($id);
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null;
        $in = array_intersect_key($_POST, array_flip(['waste_percent', 'margin', 'price_override', 'override_reason', 'finishing_extra', 'outsourcing', 'include_design']));
        if (!can('stationery.pricing.edit')) {
            unset($in['price_override'], $in['override_reason'], $in['margin']);
        }
        $res = StationeryCosting::compute($d, $d['layout'], $spec, $in);
        if (Request::string('save') === '1') {
            try {
                StationeryCosting::save($id, $res, $in);
            } catch (\DomainException $e) {
                $this->ajaxFail($e);
            }
        }
        $res['labels'] = array_combine(array_column($res['lines'], 'key'), array_map(static fn($k) => t('st.cost.' . $k), array_column($res['lines'], 'key')));
        $this->json(['success' => true, 'saved' => Request::string('save') === '1'] + $res);
    }

    public function reserve(int $id): void
    {
        $d = $this->design($id);
        if (!$d['numbering_id']) {
            $this->fail(t('st.err.series_required'), 'stationery/designs/' . $id, ['tab' => 'numbering']);
        }
        if (StationeryNumbering::activeForDesign($id)) {
            $this->fail(t('st.err.already_reserved'), 'stationery/designs/' . $id, ['tab' => 'numbering']);
        }
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null;
        $qty = Request::int('quantity') ?: ($spec ? (int) $spec['books'] * (int) $spec['sets_per_book'] : (int) $d['quantity']);
        try {
            $r = StationeryNumbering::reserve((int) $d['numbering_id'], $qty, Request::int('start') ?: null, $id, Request::string('note'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id, ['tab' => 'numbering']);
        }
        Session::flash('success', t('st.reserved', ['a' => $r['first_code'], 'b' => $r['last_code']]));
        $this->redirect('stationery/designs/' . $id, ['tab' => 'numbering']);
    }

    public function imposePreview(int $id): void
    {
        $d = $this->design($id);
        try {
            $pv = StationeryImposition::preview($d, $_POST);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $this->json(['success' => true, 'per_sheet' => $pv['layout']['per_sheet'], 'rows' => $pv['layout']['rows'], 'cols' => $pv['layout']['cols'],
            'utilization' => $pv['layout']['utilization'], 'sheets' => $pv['sheets_per_copy'], 'slots' => $pv['layout']['slots'],
            'sheet_w' => $pv['params']['sheet_w'], 'sheet_h' => $pv['params']['sheet_h'], 'copies' => $pv['copies'] ?? 1]);
    }

    public function impose(int $id): void
    {
        $this->design($id);
        try {
            $r = StationeryImposition::run($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/designs/' . $id, ['tab' => 'imposition']);
        }
        Session::flash('success', t('st.imposed', ['p' => $r['pages'], 'n' => $r['per_sheet'], 'u' => $r['utilization']]));
        $this->redirect('stationery/designs/' . $id, ['tab' => 'imposition']);
    }

    public function imposedPdf(int $id, int $jid): void
    {
        $d = $this->design($id);
        $j = $this->db->fetch('SELECT * FROM stationery_imposition_jobs WHERE id = ? AND design_id = ?', [$jid, $id]);
        if (!$j || !$j['pdf_path']) {
            $this->fail(t('st.err.not_found'), 'stationery/designs/' . $id);
        }
        self::fileResponse(StationeryDesigns::dir() . '/' . basename((string) $j['pdf_path']), substr(StationeryDesigns::fileName($d), 0, -4) . '-IMPOSE-' . $jid . '.pdf', 'application/pdf', Request::string('dl') === '1');
    }

    /* ================================================================== Images et polices du studio */

    public function assetUpload(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->json(['success' => false, 'message' => t('st.err.image_required')], 422);
        }
        try {
            $src = BonAssets::store($f['tmp_name'], (int) $f['size']);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        [$w, $h] = getimagesize((string) BonAssets::path($src)) ?: [0, 0];
        $this->json(['success' => true, 'src' => $src, 'url' => url('stationery/asset', ['f' => substr($src, 6)]), 'px' => [$w, $h]]);
    }

    public function assetShow(): void
    {
        $f = Request::string('f');
        $path = preg_match('/^[a-f0-9]{32}\.(png|jpg|webp)$/', $f) ? BonAssets::path('asset:' . $f) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . (string) (getimagesize($path)['mime'] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }

    /** Logo d'un profil (aperçu dans le studio et les fiches). */
    public function profileLogo(int $id): void
    {
        $p = StationeryProfiles::find($id);
        $path = $p && $p['logo'] ? BonAssets::path((string) $p['logo']) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . (string) (getimagesize($path)['mime'] ?? 'application/octet-stream'));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    public function font(int $id): void
    {
        $f = StationeryFonts::find($id);
        if (!$f) {
            http_response_code(404);
            exit;
        }
        self::fileResponse(StationeryFonts::path($f), 'font-' . $id . '.ttf', 'font/ttf', false);
    }
}
