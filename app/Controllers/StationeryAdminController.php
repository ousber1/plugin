<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\DocumentRenderer;
use App\Services\Stationery\StationeryCarnet;
use App\Services\Stationery\StationeryCatalog;
use App\Services\Stationery\StationeryCosting;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryFonts;
use App\Services\Stationery\StationeryLayout;
use App\Services\Stationery\StationeryNumbering;
use App\Services\Stationery\StationeryPortal;
use App\Services\Stationery\StationeryProfiles;
use App\Services\Stationery\StationeryRenderer;
use App\Services\Stationery\StationeryReports;
use App\Services\Stationery\StationeryStarters;
use App\Services\Stationery\StationeryTemplates;

/**
 * Papeterie : catalogue, bibliothèque de modèles, profils de marque clients, séries de numérotation,
 * carnets, calculateur, portail B2B (demandes et droits), rapports, réglages et polices.
 */
final class StationeryAdminController extends Controller
{
    private function crumbs(string $label, ?array $mid = null): array
    {
        return StationeryController::crumbs($label, $mid);
    }

    private function papers(): array
    {
        return $this->db->fetchAll('SELECT id, name, sheet_w_mm, sheet_h_mm, price_per_sheet FROM imposition_papers WHERE is_active = 1 ORDER BY name');
    }

    /* ================================================================== Catalogue */

    public function catalog(): void
    {
        StationeryTemplates::ensureStarter();
        $counts = [];
        foreach ($this->db->fetchAll('SELECT document_type_id, COUNT(*) AS n FROM stationery_templates WHERE archived_at IS NULL GROUP BY document_type_id') as $r) {
            $counts[(int) $r['document_type_id']] = (int) $r['n'];
        }
        $this->view('stationery/catalog', ['title' => t('st.catalog'), 'breadcrumbs' => $this->crumbs(t('st.catalog')),
            'families' => StationeryCatalog::categories('family'), 'sectors' => StationeryCatalog::categories('sector'), 'types' => StationeryCatalog::types(false),
            'counts' => $counts, 'products' => $this->db->fetchAll('SELECT id, name, code AS sku FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name LIMIT 1000')]);
    }

    public function typeSave(int $id): void
    {
        try {
            StationeryCatalog::saveType($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/catalog');
        }
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/catalog');
    }

    /* ================================================================== Modèles */

    public function templates(): void
    {
        StationeryTemplates::ensureStarter();
        $f = ['q' => Request::string('q'), 'type' => Request::int('type'), 'family' => Request::int('family'), 'sector' => Request::int('sector'),
            'format' => Request::string('format'), 'language' => Request::string('language'), 'tier' => Request::string('tier'), 'customer' => Request::int('customer'),
            'favorites' => Request::string('favorites') === '1', 'recent' => Request::string('recent') === '1', 'archived' => Request::string('archived') === '1'];
        $page = max(1, Request::int('page', 1));
        $res = StationeryTemplates::search($f, 36, ($page - 1) * 36);
        $this->view('stationery/templates', ['title' => t('st.templates'), 'breadcrumbs' => $this->crumbs(t('st.templates')), 'rows' => $res['rows'], 'f' => $f,
            'pager' => new Paginator($res['total'], 36, $page), 'types' => StationeryCatalog::types(), 'families' => StationeryCatalog::categories('family'),
            'sectors' => StationeryCatalog::categories('sector')]);
    }

    public function templateCreate(): void
    {
        try {
            $id = StationeryTemplates::create($_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/templates');
        }
        $this->redirect('stationery/templates/' . $id . '/studio');
    }

    public function templateStudio(int $id): void
    {
        $t = StationeryTemplates::find($id) ?? $this->fail(t('st.err.not_found'), 'stationery/templates');
        $type = StationeryCatalog::type((int) $t['document_type_id']);
        $profile = $t['customer_id'] ? (StationeryProfiles::forCustomer((int) $t['customer_id'])[0] ?? null) : null;
        $values = StationeryProfiles::values($profile, null);
        $values = array_map(static fn($v) => $v, $values) + ['document_number' => (int) $type['is_numbered'] ? 'N° 000001' : '', 'date' => date('d/m/Y')];
        foreach (StationeryLayout::FIELDS as $k) {
            if (($values[$k] ?? '') === '' && str_starts_with($k, 'company_')) {
                $values[$k] = '';
            }
        }
        (new StationeryController())->studioView([
            'kind' => 'template', 'id' => $id, 'name' => $t['name'], 'number' => $type['name'], 'version' => (int) $t['version'], 'layout' => $t['layout'],
            'readonly' => !can('stationery.templates.manage'), 'values' => $values, 'company' => StationeryProfiles::company($profile),
            'medical' => (bool) (int) $type['is_medical'], 'sample' => true,
            'logoUrl' => $profile && $profile['logo'] ? url('stationery/profiles/' . $profile['id'] . '/logo') : null,
            'urls' => ['save' => url('stationery/templates/' . $id . '/layout'), 'preview' => url('stationery/templates/' . $id . '/preview'),
                'check' => null, 'svg' => null, 'back' => url('stationery/templates'), 'template' => null],
            'title' => $t['name'], 'crumb' => [t('st.templates'), url('stationery/templates')],
        ]);
    }

    private function postedLayout(): array
    {
        $l = json_decode((string) ($_POST['layout'] ?? ''), true);
        if (!is_array($l) || strlen((string) $_POST['layout']) > 4_000_000) {
            $this->json(['success' => false, 'message' => t('st.err.layout_invalid')], 422);
        }
        return StationeryLayout::normalize($l);
    }

    public function templateSaveLayout(int $id): void
    {
        StationeryTemplates::get($id);
        try {
            $v = StationeryTemplates::saveLayout($id, $this->postedLayout(), Request::int('version') ?: null, Request::string('note'));
            if (($name = trim(Request::string('name'))) !== '') {
                $t = StationeryTemplates::get($id);
                StationeryTemplates::updateMeta($id, ['name' => $name, 'document_type_id' => $t['document_type_id'], 'name_ar' => $t['name_ar'], 'sector_id' => $t['sector_id'],
                    'language' => $t['language'], 'tier' => $t['tier'], 'customer_id' => $t['customer_id'], 'portal_visible' => $t['portal_visible']]);
            }
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'version' => $v, 'message' => t('st.saved')]);
    }

    public function templatePreview(int $id): void
    {
        $t = StationeryTemplates::get($id);
        $layout = Request::isPost() ? $this->postedLayout() : $t['layout'];
        $profile = $t['customer_id'] ? (StationeryProfiles::forCustomer((int) $t['customer_id'])[0] ?? null) : null;
        $res = StationeryRenderer::document($layout, ['title' => $t['name'], 'company' => StationeryProfiles::company($profile),
            'values' => StationeryProfiles::values($profile, null) + ['date' => date('d/m/Y')], 'records' => [['number' => '000001']],
            'copies' => [['label' => '', 'label_ar' => '', 'color' => '#ffffff', 'print_number' => true]], 'marks' => true, 'proof' => t('st.preview') . ' — ' . $t['name']]);
        StationeryController::pdfResponse($res['pdf'], 'modele-' . $id . '.pdf', false);
    }

    /** Vignette SVG d'un modèle (bibliothèque). */
    public function templateSvg(int $id): void
    {
        $t = StationeryTemplates::get($id);
        $profile = $t['customer_id'] ? (StationeryProfiles::forCustomer((int) $t['customer_id'])[0] ?? null) : null;
        $values = StationeryProfiles::values($profile, null) + ['date' => date('d/m/Y'), 'document_number' => '000001', 'copy_label' => '', 'copy_label_ar' => ''];
        foreach ($t['layout']['fields'] as $k => $f) {
            $values[$k] = (string) $f['default'];
        }
        $values['qr_code'] = StationeryLayout::resolve((string) $t['layout']['qr_content'], $values);
        $values['barcode'] = StationeryLayout::resolve((string) $t['layout']['barcode_content'], $values);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; img-src data:; style-src \'unsafe-inline\'');
        header('Cache-Control: private, max-age=300');
        echo \App\Services\Stationery\StationerySvg::render($t['layout'], 0, $values, StationeryProfiles::company($profile), false);
        exit;
    }

    public function templateMeta(int $id): void
    {
        try {
            StationeryTemplates::updateMeta($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/templates');
        }
        Session::flash('success', t('st.saved'));
        $this->back('stationery/templates');
    }

    public function templateDuplicate(int $id): void
    {
        $new = StationeryTemplates::duplicate($id, Request::int('customer_id') ?: null);
        Session::flash('success', t('st.duplicated'));
        $this->redirect('stationery/templates/' . $new . '/studio');
    }

    public function templateArchive(int $id): void
    {
        StationeryTemplates::archive($id, Request::string('archived') !== '0');
        Session::flash('success', t('st.saved'));
        $this->back('stationery/templates');
    }

    public function templateFavorite(int $id): void
    {
        $on = StationeryTemplates::toggleFavorite($id);
        if (Request::isAjax()) {
            $this->json(['success' => true, 'favorite' => $on]);
        }
        $this->back('stationery/templates');
    }

    public function templateVersions(int $id): void
    {
        $this->json(['success' => true, 'versions' => array_map(static fn($v) => array_diff_key($v, ['layout' => 1]), StationeryTemplates::versions($id))]);
    }

    public function templateRestore(int $id): void
    {
        try {
            StationeryTemplates::restore($id, Request::int('version'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/templates/' . $id . '/studio');
        }
        Session::flash('success', t('st.restored'));
        $this->redirect('stationery/templates/' . $id . '/studio');
    }

    public function templateExport(int $id): void
    {
        $data = StationeryTemplates::export($id);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="modele-papeterie-' . $id . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo $json;
        exit;
    }

    public function templateImport(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || (int) $f['size'] > 20 * 1024 * 1024) {
            $this->fail(t('st.err.import_file'), 'stationery/templates');
        }
        try {
            $id = StationeryTemplates::import((string) file_get_contents($f['tmp_name']));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/templates');
        }
        Session::flash('success', t('st.imported'));
        $this->redirect('stationery/templates/' . $id . '/studio');
    }

    /* ================================================================== Profils de marque */

    public function profiles(): void
    {
        $page = max(1, Request::int('page', 1));
        $res = StationeryProfiles::search(Request::string('q'), 40, ($page - 1) * 40);
        $this->view('stationery/profiles', ['title' => t('st.profiles'), 'breadcrumbs' => $this->crumbs(t('st.profiles')), 'rows' => $res['rows'],
            'pager' => new Paginator($res['total'], 40, $page), 'q' => Request::string('q')]);
    }

    public function profileForm(int $id = 0): void
    {
        $p = $id ? (StationeryProfiles::find($id) ?? $this->fail(t('st.err.not_found'), 'stationery/profiles')) : null;
        $customerId = $p ? (int) $p['customer_id'] : Request::int('customer_id');
        $customer = $customerId ? $this->db->fetch("SELECT id, code, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE id = ? AND deleted_at IS NULL", [$customerId]) : null;
        if (!$p && $customer) {
            $p = StationeryProfiles::fromCustomer((int) $customer['id']);
        }
        $this->view('stationery/profile', ['title' => $id ? $p['label'] : t('st.profile_new'), 'breadcrumbs' => $this->crumbs($id ? $p['label'] : t('st.profile_new'), [t('st.profiles'), url('stationery/profiles')]),
            'p' => $p, 'id' => $id, 'customer' => $customer, 'fonts' => StationeryFonts::all(),
            'designs' => $customer ? StationeryDesigns::search(['customer' => $customer['id']], 20, 0)['rows'] : [],
            'others' => $customer ? StationeryProfiles::forCustomer((int) $customer['id']) : [],
            'perm' => $customer ? StationeryPortal::permissions((int) $customer['id']) : null,
            'hidden' => $customer ? StationeryPortal::hiddenTemplates((int) $customer['id']) : [],
            'portalTemplates' => $customer ? StationeryTemplates::forPortal((int) $customer['id']) : []]);
    }

    public function profileSave(int $id = 0): void
    {
        $customerId = $id ? (int) StationeryProfiles::get($id)['customer_id'] : Request::int('customer_id');
        try {
            $pid = StationeryProfiles::save($id ?: null, $customerId, $_POST);
            $f = $_FILES['logo'] ?? null;
            if (is_array($f) && (int) ($f['error'] ?? 4) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
                StationeryProfiles::setLogo($pid, $f['tmp_name'], (int) $f['size']);
            }
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $id ? 'stationery/profiles/' . $id : 'stationery/profiles/new', $id ? [] : ['customer_id' => $customerId]);
        }
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/profiles/' . $pid);
    }

    public function profileVerify(int $id): void
    {
        try {
            StationeryProfiles::verifyMedical($id, Request::string('evidence'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/profiles/' . $id);
        }
        Session::flash('success', t('st.medical_verified'));
        $this->redirect('stationery/profiles/' . $id);
    }

    public function profileDelete(int $id): void
    {
        StationeryProfiles::delete($id);
        Session::flash('success', t('st.deleted'));
        $this->redirect('stationery/profiles');
    }

    public function portalPermissions(int $customerId): void
    {
        try {
            StationeryPortal::setPermissions($customerId, $_POST, Auth::id());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/profiles');
        }
        Session::flash('success', t('st.saved'));
        $this->back('stationery/profiles');
    }

    /* ================================================================== Carnets */

    public function carnets(): void
    {
        $rows = $this->db->fetchAll("SELECT d.id, d.number, d.title, d.status, d.quantity, d.price_ht, s.books, s.sets_per_book, s.copies_per_set, s.ncr, s.binding,
                COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name, t.name AS type_name,
                (SELECT CONCAT(r.first_code, ' → ', r.last_code) FROM stationery_numbering_reservations r WHERE r.design_id = d.id AND r.status <> 'cancelled' ORDER BY r.id DESC LIMIT 1) AS range_label
            FROM stationery_designs d JOIN stationery_carnet_specs s ON s.design_id = d.id JOIN customers c ON c.id = d.customer_id
            JOIN stationery_document_types t ON t.id = d.document_type_id WHERE d.deleted_at IS NULL ORDER BY FIELD(d.status, 'cancelled', 'delivered'), d.id DESC LIMIT 200");
        $this->view('stationery/carnets', ['title' => t('st.carnets'), 'breadcrumbs' => $this->crumbs(t('st.carnets')), 'rows' => $rows,
            'types' => array_values(array_filter(StationeryCatalog::types(), static fn($t) => (int) $t['is_carnet']))]);
    }

    /* ================================================================== Calculateur (estimation rapide, sans création) */

    public function calculator(): void
    {
        $this->view('stationery/calculator', ['title' => t('st.calculator'), 'breadcrumbs' => $this->crumbs(t('st.calculator')),
            'types' => StationeryCatalog::types(), 'papers' => $this->papers(), 'machines' => $this->db->fetchAll("SELECT id, name FROM machines WHERE status <> 'retired' ORDER BY name"),
            'margin' => (float) Settings::get('st_margin_percent', 45), 'waste' => (float) Settings::get('st_waste_percent', 5)]);
    }

    public function estimate(): void
    {
        try {
            $type = StationeryCatalog::type(Request::int('document_type_id'));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $layout = StationeryStarters::layout($type);
        $sides = Request::int('sides') === 2 ? 2 : (int) $layout['page']['sides'];
        if ($sides !== (int) $layout['page']['sides']) {
            $layout['page']['sides'] = $sides;
            $layout = StationeryLayout::normalize($layout);
        }
        $design = ['id' => 0, 'customer_id' => Request::int('customer_id') ?: 0, 'quantity' => max(1, min(1000000, Request::int('quantity', (int) $type['default_qty']))),
            'paper_id' => Request::int('paper_id') ?: null, 'machine_id' => Request::int('machine_id') ?: null, 'type' => $type];
        $spec = null;
        if ((int) $type['is_carnet']) {
            $n = max(1, min(6, Request::int('copies_per_set', 2)));
            $copies = [];
            for ($i = 0; $i < $n; $i++) {
                $c = StationeryCarnet::DEFAULT_COPIES[$i] ?? ['label' => 'Copie ' . $i, 'label_ar' => '', 'paper_color' => '#ffffff'];
                $copies[] = $c + ['paper_id' => null, 'print_number' => 1];
            }
            $spec = ['sets_per_book' => max(1, min(500, Request::int('sets_per_book', 50))), 'books' => max(1, min(100000, Request::int('books', 10))), 'copies_per_set' => $n,
                'ncr' => Request::string('ncr', '1') === '1' ? 1 : 0, 'perforation' => in_array(Request::string('perforation'), ['none', 'line', 'stub'], true) ? Request::string('perforation') : 'line',
                'binding' => in_array(Request::string('binding'), StationeryCarnet::BINDINGS, true) ? Request::string('binding') : 'glued_head',
                'cover' => in_array(Request::string('cover'), ['none', 'cardboard', 'printed'], true) ? Request::string('cover') : 'cardboard',
                'back_cover' => 'cardboard', 'cover_lamination' => Request::string('cover_lamination') === '1' ? 1 : 0, 'stub_mm' => 0, 'copies' => $copies];
            $design['quantity'] = $spec['books'];
        }
        $in = array_intersect_key($_POST, array_flip(['waste_percent', 'margin', 'finishing_extra', 'outsourcing', 'include_design']));
        if (!can('stationery.pricing.edit')) {
            unset($in['margin']);
        }
        $res = StationeryCosting::compute($design, $layout, $spec, $in);
        $res['labels'] = array_combine(array_column($res['lines'], 'key'), array_map(static fn($k) => t('st.cost.' . $k), array_column($res['lines'], 'key')));
        $res['format'] = $layout['page']['w'] . ' × ' . $layout['page']['h'] . ' mm';
        $this->json(['success' => true] + $res);
    }

    /* ================================================================== Numérotation */

    public function numbering(): void
    {
        $this->view('stationery/numbering', ['title' => t('st.numbering'), 'breadcrumbs' => $this->crumbs(t('st.numbering')), 'series' => StationeryNumbering::list(),
            'types' => array_values(array_filter(StationeryCatalog::types(), static fn($t) => (int) $t['is_numbered'] || (int) $t['is_carnet'])),
            'customer' => Request::int('customer_id') ? $this->db->fetch("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE id = ?", [Request::int('customer_id')]) : null]);
    }

    public function numberingCreate(): void
    {
        try {
            $id = StationeryNumbering::create($_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/numbering');
        }
        Session::flash('success', t('st.series_created'));
        $this->redirect('stationery/numbering/' . $id);
    }

    public function numberingShow(int $id): void
    {
        try {
            $r = StationeryNumbering::report($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/numbering');
        }
        $this->view('stationery/numbering_show', ['title' => $r['series']['name'], 'breadcrumbs' => $this->crumbs($r['series']['name'], [t('st.numbering'), url('stationery/numbering')]),
            'r' => $r, 'preview' => StationeryNumbering::preview($id, 5),
            'logs' => $this->db->fetchAll("SELECT l.*, u.full_name FROM stationery_activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE l.entity IN ('numbering','reservation') AND l.entity_id IN
                (SELECT ? UNION SELECT id FROM stationery_numbering_reservations WHERE numbering_id = ?) ORDER BY l.id DESC LIMIT 60", [$id, $id])]);
    }

    public function numberingUpdate(int $id): void
    {
        try {
            StationeryNumbering::update($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/numbering/' . $id);
        }
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/numbering/' . $id);
    }

    public function reservationCancel(int $rid): void
    {
        $r = StationeryNumbering::reservation($rid);
        try {
            StationeryNumbering::cancel($rid, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/numbering/' . $r['numbering_id']);
        }
        Session::flash('success', t('st.reservation_cancelled'));
        $this->back('stationery/numbering/' . $r['numbering_id']);
    }

    /* ================================================================== Portail B2B (équipe) */

    public function portal(): void
    {
        $this->view('stationery/portal', ['title' => t('st.portal'), 'breadcrumbs' => $this->crumbs(t('st.portal')),
            'rows' => StationeryPortal::inbox(Request::string('status') ?: null), 'status' => Request::string('status'), 'enabled' => StationeryPortal::enabled(),
            'customers' => $this->db->fetchAll("SELECT c.id, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS name, COUNT(DISTINCT pc.id) AS accounts,
                    (SELECT COUNT(*) FROM stationery_designs d WHERE d.customer_id = c.id AND d.deleted_at IS NULL) AS designs
                FROM portal_customers pc JOIN customers c ON c.id = pc.customer_id WHERE pc.status = 'active' GROUP BY c.id ORDER BY name LIMIT 200")]);
    }

    public function portalRequest(int $id): void
    {
        try {
            $r = StationeryPortal::request($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/portal');
        }
        $this->view('stationery/portal_request', ['title' => $r['number'], 'breadcrumbs' => $this->crumbs($r['number'], [t('st.portal'), url('stationery/portal')]), 'r' => $r,
            'template' => $r['template_id'] ? StationeryTemplates::find((int) $r['template_id']) : null,
            'type' => $r['document_type_id'] ? StationeryCatalog::type((int) $r['document_type_id']) : null,
            'design' => $r['design_id'] ? StationeryDesigns::find((int) $r['design_id']) : null]);
    }

    public function portalConvert(int $id): void
    {
        try {
            $did = StationeryPortal::convert($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/portal/requests/' . $id);
        }
        Session::flash('success', t('st.request_converted'));
        $this->redirect('stationery/designs/' . $did . '/studio');
    }

    public function portalCancel(int $id): void
    {
        try {
            StationeryPortal::cancel($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/portal/requests/' . $id);
        }
        Session::flash('success', t('st.request_cancelled'));
        $this->redirect('stationery/portal');
    }

    public function portalLogo(int $id): void
    {
        try {
            $r = StationeryPortal::request($id);
        } catch (\DomainException) {
            http_response_code(404);
            exit;
        }
        $path = $r['logo'] ? \App\Services\BonDesigner\BonAssets::path((string) $r['logo']) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        StationeryController::fileResponse($path, 'logo-' . $r['number'] . '.' . pathinfo($path, PATHINFO_EXTENSION), (string) (getimagesize($path)['mime'] ?? 'image/png'), false);
    }

    /* ================================================================== Rapports */

    public function reports(): void
    {
        [$from, $to] = StationeryReports::period(Request::string('from') ?: null, Request::string('to') ?: null);
        $kind = in_array(Request::string('kind'), StationeryReports::REPORTS, true) ? Request::string('kind') : 'types';
        $report = StationeryReports::report($kind, $from, $to);
        $format = Request::string('format');
        if ($format === 'csv') {
            $csv = StationeryReports::csv($report);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="papeterie-' . $kind . '-' . $from . '-' . $to . '.csv"');
            header('X-Content-Type-Options: nosniff');
            echo $csv;
            exit;
        }
        $data = ['title' => t('st.reports'), 'breadcrumbs' => $this->crumbs(t('st.reports')), 'report' => $report, 'kind' => $kind, 'from' => $from, 'to' => $to];
        if ($format === 'pdf') {
            $html = \App\Core\View::render('stationery/report_pdf', $data, null);
            StationeryController::pdfResponse(DocumentRenderer::pdfFromHtml($html, 'landscape'), 'papeterie-' . $kind . '-' . $from . '-' . $to . '.pdf', true);
        }
        $this->view('stationery/reports', $data + ['k' => StationeryReports::kpis()]);
    }

    /* ================================================================== Réglages et polices */

    public const SETTINGS = ['st_margin_percent', 'st_waste_percent', 'st_design_fee', 'st_labor_hour', 'st_minutes_per_100_sheets', 'st_cut_cost_per_sheet',
        'st_perforation_per_sheet', 'st_numbering_per_set', 'st_ncr_sheet_cost', 'st_cover_cost', 'st_lamination_cost', 'st_binding_glued_head', 'st_binding_stapled',
        'st_binding_stitched', 'st_binding_wire', 'st_packaging_per_100'];
    public const FLAGS = ['st_require_medical_verification', 'st_portal_enabled', 'st_low_stock_alert'];

    public function settings(): void
    {
        $vals = [];
        foreach (self::SETTINGS as $k) {
            $vals[$k] = (float) Settings::get($k, 0);
        }
        foreach (self::FLAGS as $k) {
            $vals[$k] = (bool) Settings::get($k, true);
        }
        $vals['st_default_paper_id'] = (int) Settings::get('st_default_paper_id', 1);
        $vals['st_proof_days'] = (int) Settings::get('st_proof_days', 7);
        $this->view('stationery/settings', ['title' => t('st.settings'), 'breadcrumbs' => $this->crumbs(t('st.settings')), 'vals' => $vals, 'papers' => $this->papers(),
            'fonts' => StationeryFonts::all()]);
    }

    public function settingsSave(): void
    {
        foreach (self::SETTINGS as $k) {
            $v = str_replace(',', '.', trim((string) ($_POST[$k] ?? '')));
            if ($v !== '' && is_numeric($v) && (float) $v >= 0 && (float) $v <= 100000) {
                Settings::set($k, (float) $v, 'stationery', 'decimal');
            }
        }
        foreach (self::FLAGS as $k) {
            Settings::set($k, !empty($_POST[$k]), 'stationery', 'bool');
        }
        $paper = Request::int('st_default_paper_id');
        if ($paper && $this->db->fetchColumn('SELECT id FROM imposition_papers WHERE id = ?', [$paper])) {
            Settings::set('st_default_paper_id', $paper, 'stationery', 'int');
        }
        Settings::set('st_proof_days', max(1, min(90, Request::int('st_proof_days', 7))), 'stationery', 'int');
        \App\Core\AuditLog::log('update', 'stationery', 'settings', null, 'Réglages papeterie modifiés');
        Session::flash('success', t('st.saved'));
        $this->redirect('stationery/settings');
    }

    public function fontUpload(): void
    {
        $f = $_FILES['font'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->fail(t('st.err.font_file'), 'stationery/settings');
        }
        try {
            StationeryFonts::store($f['tmp_name'], (int) $f['size'], Request::string('name') ?: (string) pathinfo((string) $f['name'], PATHINFO_FILENAME));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/settings');
        }
        Session::flash('success', t('st.font_added'));
        $this->redirect('stationery/settings');
    }

    public function fontDelete(int $id): void
    {
        try {
            StationeryFonts::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stationery/settings');
        }
        Session::flash('success', t('st.deleted'));
        $this->redirect('stationery/settings');
    }
}
