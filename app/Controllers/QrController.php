<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Services\Qr\QrAssets;
use App\Services\Qr\QrCampaigns;
use App\Services\Qr\QrCodes;
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrIntegration;
use App\Services\Qr\QrLog;
use App\Services\Qr\QrPayload;
use App\Services\Qr\QrScans;
use App\Services\Qr\QrSettings;
use App\Services\Qr\QrSheet;
use App\Services\Qr\QrTemplates;
use App\Services\Qr\QrValidationException;

/**
 * SMART QR CODE GENERATOR — tableau de bord, liste, sélecteur de type, studio (aperçu en direct, test de lecture),
 * fiche (QR dynamique, statistiques, liens POS, historique), exports, planches et logos / documents.
 * Campagnes, lots, analyses, modèles et réglages : QrAdminController. Redirection publique : QrPublicController.
 */
final class QrController extends Controller
{
    public static function crumbs(string $label, ?array $mid = null): array
    {
        return array_values(array_filter([[t('qr.title'), 'qr'], $mid, [$label, null]]));
    }

    private function code(int $id): array
    {
        $q = QrCodes::get($id);
        if (!$q) {
            http_response_code(404);
            $this->fail(t('qr.err.not_found'), 'qr/codes');
        }
        return $q;
    }

    /** Réponse JSON d'erreur : messages par champ pour le studio. */
    public static function errorPayload(\Throwable $e): array
    {
        if ($e instanceof QrValidationException) {
            return ['success' => false, 'message' => $e->getMessage(), 'errors' => $e->messages()];
        }
        if ($e instanceof \DomainException) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
        \App\Core\Logger::error('QR : ' . $e->getMessage());
        return ['success' => false, 'message' => t('qr.err.generic')];
    }

    private function ajaxFail(\Throwable $e): never
    {
        $this->json(self::errorPayload($e), 422);
    }

    /** Erreur sur une action de formulaire : message flash et retour. */
    private function formFail(\Throwable $e, string $route): never
    {
        $p = self::errorPayload($e);
        $this->fail($p['message'], $route);
    }

    public static function fileOut(string $content, string $mime, string $name, bool $download = true): never
    {
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($content));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        if ($mime === 'image/svg+xml') {
            header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:");
        }
        echo $content;
        exit;
    }

    private function customers(): array
    {
        return $this->db->fetchAll("SELECT id, code, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 1000");
    }

    private function products(): array
    {
        return $this->db->fetchAll('SELECT id, code, name, selling_price FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name LIMIT 2000');
    }

    private function orders(?int $customerId = null): array
    {
        $sql = "SELECT so.id, so.number, so.customer_id, c.full_name AS customer_name FROM sales_orders so JOIN customers c ON c.id = so.customer_id
            WHERE so.deleted_at IS NULL AND so.status <> 'cancelled'";
        return $customerId ? $this->db->fetchAll($sql . ' AND so.customer_id = ? ORDER BY so.id DESC LIMIT 200', [$customerId])
            : $this->db->fetchAll($sql . ' ORDER BY so.id DESC LIMIT 300');
    }

    /* ================================================================== Tableau de bord et liste */

    public function dashboard(): void
    {
        QrTemplates::ensure();
        $from = date('Y-m-d', strtotime('-29 days'));
        $to = date('Y-m-d');
        $k = $this->db->fetch("SELECT COUNT(*) AS total,
                SUM(mode = 'dynamic') AS dynamic, SUM(mode = 'static') AS static_n,
                SUM(status = 'ready') AS ready, SUM(status = 'draft') AS draft,
                SUM(mode = 'dynamic' AND is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())) AS active,
                SUM(mode = 'dynamic' AND expires_at IS NOT NULL AND expires_at <= NOW()) AS expired,
                COALESCE(SUM(scan_count), 0) AS scans
            FROM qr_codes WHERE status <> 'archived'");
        $this->view('qr/dashboard', [
            'title' => t('qr.title'), 'breadcrumbs' => [[t('qr.title'), null]],
            'k' => $k, 'stats' => can('qr.analytics.view') ? QrScans::stats([], $from, $to) : null,
            'recent' => QrCodes::list([], 8), 'top' => can('qr.analytics.view') ? QrScans::top($from, $to, 6) : [],
            'campaigns' => QrCampaigns::list(true), 'templates' => array_slice(QrTemplates::list(), 0, 6),
            'baseUrl' => QrSettings::get('public_base_url'),
        ]);
    }

    public function index(): void
    {
        $f = ['q' => Request::string('q'), 'type' => Request::string('type'), 'mode' => Request::string('mode'), 'status' => Request::string('status'),
            'customer_id' => Request::int('customer_id'), 'campaign_id' => Request::int('campaign_id'), 'product_id' => Request::int('product_id'),
            'sales_order_id' => Request::int('sales_order_id'), 'bulk_batch_id' => Request::int('bulk_batch_id')];
        $page = max(1, Request::int('page', 1));
        $total = QrCodes::count($f);
        $this->view('qr/index', [
            'title' => t('qr.menu.codes'), 'breadcrumbs' => self::crumbs(t('qr.menu.codes')),
            'rows' => QrCodes::list($f, 30, ($page - 1) * 30), 'f' => $f, 'pager' => new Paginator($total, 30, $page),
            'campaigns' => QrCampaigns::list(),
        ]);
    }

    /* ================================================================== Sélecteur de type et studio */

    public function create(): void
    {
        QrTemplates::ensure();
        $type = Request::string('type');
        $tplId = Request::int('template');
        if ($type === '' && !$tplId) {
            $this->view('qr/types', ['title' => t('qr.new'), 'breadcrumbs' => self::crumbs(t('qr.new')), 'templates' => QrTemplates::list()]);
            return;
        }
        $tpl = $tplId ? QrTemplates::get($tplId) : null;
        $type = $tpl['qr_type'] ?? (isset(QrPayload::TYPES[$type]) ? $type : 'url');
        $design = $tpl['design'] ?? QrDesign::normalize(['ecc' => QrSettings::get('default_ecc'), 'size_mm' => QrSettings::num('default_size_mm')]);
        $data = $tpl['data'] ?? [];
        $links = ['customer_id' => Request::int('customer_id') ?: ($tpl['customer_id'] ?? 0), 'product_id' => Request::int('product_id'),
            'sales_order_id' => Request::int('sales_order_id'), 'campaign_id' => Request::int('campaign_id')];
        if ($links['product_id'] && $type === 'product') {
            $data['product_id'] = (string) $links['product_id'];
        }
        if ($links['sales_order_id'] && !$links['customer_id']) {
            $links['customer_id'] = (int) $this->db->fetchColumn('SELECT customer_id FROM sales_orders WHERE id = ?', [$links['sales_order_id']]);
        }
        $q = ['id' => 0, 'number' => '', 'name' => '', 'qr_type' => $type, 'mode' => Request::string('mode') === 'dynamic' && QrPayload::TYPES[$type]['dynamic'] ? 'dynamic' : ($tpl['mode'] ?? 'static'),
            'data' => $data, 'design' => $design, 'template_id' => $tpl['id'] ?? null, 'short_code' => null, 'redirect_url' => null, 'ready' => false, 'verify' => null] + $links;
        $this->studioView($q, t('qr.new'));
    }

    public function edit(int $id): void
    {
        $q = $this->code($id);
        $this->studioView($q, $q['number']);
    }

    private function studioView(array $q, string $title): void
    {
        $cid = (int) ($q['customer_id'] ?? 0) ?: null;
        $this->view('qr/studio', [
            'title' => $title, 'breadcrumbs' => self::crumbs($title, [t('qr.menu.codes'), 'qr/codes']),
            'q' => $q, 'types' => QrPayload::TYPES, 'logos' => QrAssets::logos($cid), 'documents' => QrAssets::documents(),
            'customers' => $this->customers(), 'products' => $this->products(), 'orders' => $this->orders(),
            'campaigns' => QrCampaigns::list(), 'rules' => QrSettings::printRules(),
            'palette' => $this->palette($cid),
        ]);
    }

    /** Palette de marque : couleurs du profil papeterie du client, puis couleurs de l'entreprise. */
    private function palette(?int $customerId): array
    {
        $colors = ['#000000', '#1f3a93', '#0f5132', '#7a1f1f', '#3d2a6e', '#ff6a00'];
        try {
            if ($customerId) {
                foreach ($this->db->fetchAll('SELECT brand_color, brand2_color FROM stationery_customer_profiles WHERE customer_id = ? ORDER BY is_default DESC, id LIMIT 2', [$customerId]) as $p) {
                    foreach ($p as $c) {
                        if ($c && ($c = QrDesign::color($c))) {
                            array_unshift($colors, $c);
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }
        return array_slice(array_values(array_unique($colors)), 0, 10);
    }

    public function preview(): void
    {
        $id = Request::int('id');
        $existing = $id ? QrCodes::get($id) : null;
        try {
            $p = QrCodes::preview($_POST, $existing);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $msg = static fn(array $codes): array => array_map(static fn($c) => ['code' => $c, 'text' => t('qr.chk.' . $c)], $codes);
        $fieldErrors = [];
        foreach ($p['field_errors'] as $f => $c) {
            $fieldErrors[$f] = t('qr.err.' . $c);
        }
        $this->json(['success' => true, 'svg' => $p['svg'], 'payload' => $p['payload'], 'destination' => $p['destination'], 'summary' => $p['summary'],
            'field_errors' => $fieldErrors, 'errors' => $msg($p['errors']), 'warnings' => $msg($p['warnings']), 'info' => $p['info'], 'dims' => $p['dims'],
            'mode' => $p['mode'], 'type' => $p['type']]);
    }

    public function store(): void
    {
        try {
            $id = QrCodes::save(null, $_POST);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $q = QrCodes::find($id);
        $this->json(['success' => true, 'id' => $id, 'ready' => $q['ready'], 'verify' => $q['verify'], 'url' => url('qr/codes/' . $id),
            'save_url' => url('qr/codes/' . $id), 'edit_url' => url('qr/codes/' . $id . '/edit'), 'export_url' => url('qr/codes/' . $id . '/export'),
            'message' => $q['ready'] ? t('qr.saved_ready') : t('qr.saved_not_ready')]);
    }

    public function update(int $id): void
    {
        $this->code($id);
        try {
            QrCodes::save($id, $_POST);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $q = QrCodes::find($id);
        $this->json(['success' => true, 'id' => $id, 'ready' => $q['ready'], 'verify' => $q['verify'], 'url' => url('qr/codes/' . $id),
            'save_url' => url('qr/codes/' . $id), 'edit_url' => url('qr/codes/' . $id . '/edit'), 'export_url' => url('qr/codes/' . $id . '/export'),
            'message' => $q['ready'] ? t('qr.saved_ready') : t('qr.saved_not_ready')]);
    }

    public function verify(int $id): void
    {
        $this->code($id);
        try {
            $r = QrCodes::verify($id);
        } catch (\Throwable $e) {
            if (Request::isAjax()) {
                $this->ajaxFail($e);
            }
            $this->formFail($e, 'qr/codes/' . $id);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'verify' => $r, 'ready' => (bool) $r['passed']]);
        }
        Session::flash($r['passed'] ? 'success' : 'error', $r['passed'] ? t('qr.verify_ok') : t('qr.verify_fail'));
        $this->redirect('qr/codes/' . $id);
    }

    /* ================================================================== Fiche */

    public function show(int $id): void
    {
        $q = $this->code($id);
        $from = Request::string('from') ?: date('Y-m-d', strtotime('-29 days'));
        $to = Request::string('to') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from > $to) {
            [$from, $to] = [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')];
        }
        $preview = null;
        try {
            [$g, $logo] = QrCodes::geometry($q);
            $preview = \App\Services\Qr\QrRender::svg($g, $logo, $q['design']['size_mm'] / $g['n'], false);
        } catch (\Throwable) {
        }
        $this->view('qr/show', [
            'title' => $q['number'], 'breadcrumbs' => self::crumbs($q['number'], [t('qr.menu.codes'), 'qr/codes']),
            'q' => $q, 'preview' => $preview, 'redirects' => $q['mode'] === 'dynamic' ? QrCodes::redirects($id) : [],
            'versions' => QrCodes::versions($id), 'activity' => QrLog::forQr($id),
            'stats' => $q['mode'] === 'dynamic' && can('qr.analytics.view') ? QrScans::stats(['qr_id' => $id], $from, $to) : null,
            'customers' => $this->customers(), 'products' => $this->products(), 'orders' => $this->orders(),
            'items' => $q['sales_order_id'] ? $this->db->fetchAll('SELECT id, description, quantity FROM sales_order_items WHERE sales_order_id = ? ORDER BY id', [$q['sales_order_id']]) : [],
            'campaigns' => QrCampaigns::list(), 'designs' => can('stationery.edit') ? QrIntegration::stationeryTargets((int) $q['customer_id'] ?: null) : [],
            'tab' => Request::string('tab') ?: 'overview', 'from' => $from, 'to' => $to,
        ]);
    }

    /* ================================================================== Exports */

    public function export(int $id): void
    {
        $q = $this->code($id);
        $fmt = in_array(Request::string('f'), ['svg', 'png', 'pdf'], true) ? Request::string('f') : 'svg';
        $draft = Request::string('draft') === '1';
        if (!$draft) {
            try {
                QrCodes::requireReady($q);
            } catch (\DomainException $e) {
                $this->fail($e->getMessage(), 'qr/codes/' . $id);
            }
        }
        try {
            $f = QrCodes::export($q, $fmt, ['dpi' => Request::int('dpi', (int) $q['design']['dpi']), 'marks' => Request::string('marks') === '1']);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        QrLog::log('export', 'Export ' . strtoupper($fmt) . ($draft ? ' (brouillon, non vérifié)' : ''), $id);
        self::fileOut($f['content'], $f['mime'], ($draft ? 'BROUILLON-' : '') . $f['name'], Request::string('inline') !== '1');
    }

    /** Planche de QR (étiquettes, stickers, cartes, menus, emballages) avec traits de coupe. */
    public function sheetForm(): void
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($_GET['ids'] ?? []))));
        if (!$ids && Request::int('id')) {
            $ids = [Request::int('id')];
        }
        $this->view('qr/sheet', [
            'title' => t('qr.menu.sheet'), 'breadcrumbs' => self::crumbs(t('qr.menu.sheet')),
            'selected' => $ids, 'codes' => QrCodes::list(['status' => 'ready'], 300),
        ]);
    }

    public function sheet(): void
    {
        $items = [];
        foreach ((array) ($_POST['items'] ?? []) as $qid => $copies) {
            if ((int) $copies > 0) {
                $items[] = ['qr_id' => (int) $qid, 'copies' => min(5000, (int) $copies)];
            }
        }
        try {
            if (!$items) {
                throw new \DomainException(t('qr.err.sheet_empty'));
            }
            $r = QrSheet::render($items, $_POST);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/sheet');
        }
        QrLog::log('sheet', 'Planche PDF : ' . $r['cells'] . ' QR, ' . $r['pages'] . ' page(s)');
        self::fileOut($r['pdf'], 'application/pdf', 'planche-qr-' . date('Ymd-His') . '.pdf', Request::string('download') === '1');
    }

    /* ================================================================== QR dynamique */

    public function destination(int $id): void
    {
        $this->code($id);
        try {
            QrCodes::setDestination($id, Request::string('destination'), Request::string('note'));
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.destination_saved'));
        $this->redirect('qr/codes/' . $id, ['tab' => 'dynamic']);
    }

    public function active(int $id): void
    {
        $this->code($id);
        QrCodes::setActive($id, Request::string('on') === '1');
        Session::flash('success', t(Request::string('on') === '1' ? 'qr.activated' : 'qr.deactivated'));
        $this->redirect('qr/codes/' . $id, ['tab' => 'dynamic']);
    }

    public function access(int $id): void
    {
        $this->code($id);
        try {
            $pw = Request::string('password');
            QrCodes::setAccess($id, Request::string('starts_at') ?: null, Request::string('expires_at') ?: null, $pw !== '' ? $pw : null, Request::string('clear_password') === '1');
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.access_saved'));
        $this->redirect('qr/codes/' . $id, ['tab' => 'dynamic']);
    }

    /* ================================================================== Actions */

    public function duplicate(int $id): void
    {
        $this->code($id);
        try {
            $new = QrCodes::duplicate($id);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.duplicated'));
        $this->redirect('qr/codes/' . $new . '/edit');
    }

    public function archive(int $id): void
    {
        $this->code($id);
        Request::string('restore') === '1' ? QrCodes::restore($id) : QrCodes::archive($id);
        Session::flash('success', t(Request::string('restore') === '1' ? 'qr.restored' : 'qr.archived'));
        $this->redirect('qr/codes/' . $id);
    }

    public function delete(int $id): void
    {
        $this->code($id);
        try {
            QrCodes::delete($id);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.deleted'));
        $this->redirect('qr/codes');
    }

    public function link(int $id): void
    {
        $this->code($id);
        $in = [];
        foreach (['customer_id', 'product_id', 'sales_order_id', 'sales_order_item_id', 'campaign_id'] as $k) {
            if (array_key_exists($k, $_POST)) {
                $in[$k] = Request::int($k);
            }
        }
        if (isset($in['campaign_id']) && !can('qr.campaigns.manage')) {
            unset($in['campaign_id']);
        }
        try {
            QrIntegration::link($id, $in);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.links_saved'));
        $this->redirect('qr/codes/' . $id, ['tab' => 'links']);
    }

    public function stationery(int $id): void
    {
        $this->code($id);
        try {
            $r = QrIntegration::insertIntoStationery($id, Request::int('design_id'));
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.inserted_stationery'));
        $this->redirect('stationery/designs/' . (int) $r['design_id'] . '/studio');
    }

    public function production(int $id): void
    {
        $this->code($id);
        try {
            $r = QrIntegration::sendToProduction($id, ['quantity' => Request::int('quantity', 1), 'notes' => Request::string('notes'), 'due_date' => Request::string('due_date')]);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.sent_production', ['n' => $r['number']]));
        $this->redirect('production/' . (int) $r['production_order_id']);
    }

    public function saveTemplate(int $id): void
    {
        $this->code($id);
        try {
            QrTemplates::saveFromQr($id, Request::string('name'), Request::string('with_customer') === '1');
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/codes/' . $id);
        }
        Session::flash('success', t('qr.template_saved'));
        $this->redirect('qr/templates');
    }

    /* ================================================================== Logos et documents */

    public function assetUpload(): void
    {
        $kind = Request::string('kind') === 'document' ? 'document' : 'logo';
        $cid = Request::int('customer_id') ?: null;
        try {
            $id = $kind === 'logo' ? QrAssets::uploadLogo($_FILES['file'] ?? [], $cid) : QrAssets::uploadDocument($_FILES['file'] ?? [], $cid);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $a = QrAssets::get($id);
        $this->json(['success' => true, 'id' => $id, 'kind' => $kind, 'name' => $a['original_name'],
            'url' => $kind === 'logo' ? url('qr/assets/' . $id) : QrSettings::documentUrl((string) $a['public_token'])]);
    }

    public function assetShow(int $id): void
    {
        $a = QrAssets::get($id);
        $path = QrAssets::path($a);
        if (!$a || !$path || $a['kind'] !== 'logo') {
            http_response_code(404);
            exit;
        }
        self::fileOut((string) file_get_contents($path), 'image/png', 'logo-' . $id . '.png', false);
    }

    public function assetDelete(int $id): void
    {
        try {
            QrAssets::delete($id);
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $this->json(['success' => true]);
    }
}
