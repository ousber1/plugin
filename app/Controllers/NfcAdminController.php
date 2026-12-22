<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\Nfc\NfcAnalytics;
use App\Services\Nfc\NfcCatalog;
use App\Services\Nfc\NfcDesigns;
use App\Services\Nfc\NfcInventory;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcSetup;

/**
 * SMART NFC BUSINESS CARD STUDIO — profils hébergés, stock de puces, produits / matières / finitions,
 * statistiques, modèles, espace client et réglages.
 */
final class NfcAdminController extends Controller
{
    /** Réglages modifiables : clé => [type, min, max]. */
    public const SETTINGS = [
        'nfc_public_base_url' => ['string'], 'nfc_allow_demo' => ['bool'], 'nfc_auto_register_uid' => ['bool'], 'nfc_require_https' => ['bool'],
        'nfc_max_attempts' => ['int', 1, 10], 'nfc_signature_window' => ['int', 30, 900], 'nfc_default_hosting_price' => ['decimal', 0, 100000],
        'nfc_hosting_grace_days' => ['int', 0, 365], 'nfc_analytics_retention_days' => ['int', 30, 1825], 'nfc_profile_rate_limit' => ['int', 10, 1000],
    ];

    public function __construct()
    {
        parent::__construct();
        if (!NfcSetup::tablesExist()) {
            http_response_code(503);
            exit('Module NFC non installé.');
        }
        NfcSetup::ensure();
    }

    private function done(string $route, string $ok = '', array $query = []): never
    {
        if ($ok !== '') {
            Session::flash('success', $ok);
        }
        $this->redirect($route, $query);
    }

    private function period(): array
    {
        $from = Request::string('from') ?: date('Y-m-d', strtotime('-29 days'));
        $to = Request::string('to') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from > $to || strtotime($to) - strtotime($from) > 731 * 86400) {
            return [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')];
        }
        return [$from, $to];
    }

    public function locale(): void
    {
        try {
            \App\Core\Lang::save((int) \App\Core\Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'nfc');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^nfc(/[a-z0-9/_-]*)?$#', $back) ? $back : 'nfc');
    }

    /* ================================================================== Profils */

    public function profiles(): void
    {
        $f = ['status' => Request::string('status'), 'q' => Request::string('q'), 'customer_id' => Request::int('customer_id')];
        $this->view('nfc/profiles', ['title' => t('nfc.menu.profiles'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.profiles')), 'rows' => NfcProfiles::list($f, 500), 'f' => $f,
            'customers' => $this->db->fetchAll("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 2000")]);
    }

    public function profileStore(): void
    {
        try {
            $id = NfcProfiles::create(Request::int('customer_id'), ['full_name' => Request::string('full_name'), 'company' => Request::string('company')]);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles');
        }
        $this->done('nfc/profiles/' . $id, t('nfc.flash.profile_created'));
    }

    private function loadProfile(int $id): array
    {
        $p = NfcProfiles::find($id);
        if (!$p) {
            http_response_code(404);
            $this->fail(t('nfc.err.not_found'), 'nfc/profiles');
        }
        return $p;
    }

    public function profile(int $id): void
    {
        $p = $this->loadProfile($id);
        [$from, $to] = $this->period();
        $this->view('nfc/profile', ['title' => $p['full_name'], 'breadcrumbs' => NfcController::crumbs($p['number'], [t('nfc.menu.profiles'), 'nfc/profiles']), 'p' => $p,
            'versions' => NfcProfiles::versions($id), 'subs' => NfcProfiles::subscriptions($id), 'stats' => NfcAnalytics::stats(['profile_id' => $id], $from, $to),
            'from' => $from, 'to' => $to, 'cards' => $this->db->fetchAll('SELECT a.id, a.unit_no, a.status, a.is_demo, j.id AS job_id, j.number, ch.uid FROM nfc_chip_assignments a
                JOIN nfc_card_production_jobs j ON j.id = a.card_job_id LEFT JOIN nfc_chips ch ON ch.id = a.chip_id WHERE a.profile_id = ? ORDER BY a.id DESC LIMIT 200', [$id]),
            'customer' => $this->db->fetch("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE id = ?", [$p['customer_id']])]);
    }

    /** Champs du formulaire de profil (personnel et espace client). */
    public static function profileInput(): array
    {
        $rows = static function (string $key, array $cols): array {
            $out = [];
            foreach ((array) ($_POST[$key] ?? []) as $r) {
                if (is_array($r)) {
                    $out[] = array_intersect_key($r, array_flip($cols));
                }
            }
            return $out;
        };
        return ['full_name' => Request::string('full_name'), 'job_title' => Request::string('job_title'), 'company' => Request::string('company'),
            'description' => (string) ($_POST['description'] ?? ''), 'language' => Request::string('language'), 'style' => Request::string('style'),
            'theme_color' => Request::string('theme_color'), 'accent_color' => Request::string('accent_color'), 'show_vcard' => !empty($_POST['show_vcard']),
            'noindex' => !empty($_POST['noindex']), 'contacts' => $rows('contacts', ['kind', 'label', 'value']), 'socials' => $rows('socials', ['network', 'url']),
            'buttons' => $rows('buttons', ['kind', 'label', 'target'])];
    }

    public function profileUpdate(int $id): void
    {
        $this->loadProfile($id);
        try {
            NfcProfiles::update($id, self::profileInput());
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles/' . $id);
        }
        $this->done('nfc/profiles/' . $id, t('nfc.flash.profile_saved'));
    }

    public function profileMedia(int $id): void
    {
        $this->loadProfile($id);
        try {
            NfcProfiles::uploadMedia($id, Request::string('kind'), $_FILES['file'] ?? []);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles/' . $id);
        }
        $this->done('nfc/profiles/' . $id, t('nfc.flash.saved'));
    }

    public function profileStatus(int $id): void
    {
        $this->loadProfile($id);
        try {
            match (Request::string('action')) {
                'activate' => NfcProfiles::activate($id),
                'suspend' => NfcProfiles::suspend($id, Request::string('reason')),
                'revoke' => NfcProfiles::revoke($id, Request::string('reason')),
                default => throw new \DomainException(t('nfc.err.invalid')),
            };
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles/' . $id);
        }
        $this->done('nfc/profiles/' . $id, t('nfc.flash.saved'));
    }

    public function profileSubscription(int $id): void
    {
        $this->loadProfile($id);
        try {
            NfcProfiles::addSubscription($id, Request::string('plan'), Request::string('starts_on'), Request::decimal('price'));
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles/' . $id);
        }
        $this->done('nfc/profiles/' . $id, t('nfc.flash.saved'));
    }

    public function profileQr(int $id): void
    {
        $p = $this->loadProfile($id);
        try {
            $f = NfcProfiles::qrFile($p, Request::string('format', 'svg'));
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/profiles/' . $id);
        }
        header('Content-Type: ' . $f['mime']);
        header('Content-Disposition: ' . (Request::string('dl') ? 'attachment' : 'inline') . '; filename="qr-' . $p['number'] . '.' . $f['ext'] . '"');
        header('Cache-Control: private, no-store');
        echo $f['body'];
    }

    /** Aperçu interne du profil public (même en brouillon ou suspendu), sans statistiques. */
    public function profilePreview(int $id): void
    {
        $p = $this->loadProfile($id);
        $this->view('nfc/public', ['p' => $p, 'preview' => true, 'title' => $p['full_name']], null);
    }

    /* ================================================================== Stock de puces */

    public function inventory(): void
    {
        $f = ['status' => Request::string('status'), 'batch_id' => Request::int('batch_id'), 'q' => Request::string('q'), 'demo' => Request::int('demo')];
        $this->view('nfc/inventory', ['title' => t('nfc.menu.inventory'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.inventory')), 'summary' => NfcInventory::summary(),
            'batches' => NfcInventory::batches(), 'chips' => NfcInventory::chips($f, 300), 'tx' => NfcInventory::transactions(60), 'f' => $f,
            'models' => NfcCatalog::chipModels(), 'suppliers' => NfcCatalog::suppliers(), 'blanks' => array_values(array_filter(NfcCatalog::materials(true), static fn($m) => (int) $m['is_blank_card']))]);
    }

    public function batchStore(): void
    {
        try {
            $id = NfcInventory::receiveBatch($_POST);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/inventory');
        }
        $this->done('nfc/inventory', t('nfc.flash.batch_received'), ['batch_id' => $id]);
    }

    public function batchUids(int $id): void
    {
        try {
            $r = NfcInventory::registerUids($id, (string) ($_POST['uids'] ?? ''), 'import');
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/inventory', ['batch_id' => $id]);
        }
        Session::flash($r['duplicates'] || $r['invalid'] ? 'warning' : 'success', t('nfc.flash.uids', ['a' => $r['added'], 'd' => count($r['duplicates']), 'i' => count($r['invalid'])]));
        $this->redirect('nfc/inventory', ['batch_id' => $id]);
    }

    public function chipStatus(int $id): void
    {
        try {
            NfcInventory::setStatus($id, Request::string('status'), Request::string('note'));
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/inventory');
        }
        $this->done('nfc/inventory', t('nfc.flash.saved'));
    }

    /* ================================================================== Produits */

    public function products(): void
    {
        $this->view('nfc/products', ['title' => t('nfc.menu.products'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.products')),
            'products' => NfcCatalog::products(), 'materials' => NfcCatalog::materials(), 'finishings' => NfcCatalog::finishings(), 'models' => NfcCatalog::chipModels(),
            'suppliers' => NfcCatalog::suppliers(), 'posSuppliers' => $this->db->fetchAll('SELECT id, name FROM suppliers WHERE deleted_at IS NULL ORDER BY name LIMIT 1000'),
            'edit' => Request::int('edit') ? NfcCatalog::product(Request::int('edit')) : null, 'tab' => Request::string('tab', 'products')]);
    }

    public function productSave(int $id): void
    {
        $in = $_POST;
        $in['default_finishings'] = (array) ($_POST['default_finishings'] ?? []);
        $in['price_tiers'] = array_values(array_filter(array_map(static fn($r) => is_array($r) && (int) ($r['min_qty'] ?? 0) > 0
            ? ['min_qty' => (int) $r['min_qty'], 'discount' => (float) str_replace(',', '.', (string) ($r['discount'] ?? 0))] : null, (array) ($_POST['tiers'] ?? []))));
        try {
            NfcCatalog::saveProduct($id, $in);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/products', $id ? ['edit' => $id] : []);
        }
        $this->done('nfc/products', t('nfc.flash.saved'));
    }

    public function materialSave(int $id): void
    {
        try {
            NfcCatalog::saveMaterial($id, $_POST);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/products', ['tab' => 'materials']);
        }
        $this->done('nfc/products', t('nfc.flash.saved'), ['tab' => 'materials']);
    }

    public function finishingSave(int $id): void
    {
        try {
            NfcCatalog::saveFinishing($id, $_POST);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/products', ['tab' => 'finishings']);
        }
        $this->done('nfc/products', t('nfc.flash.saved'), ['tab' => 'finishings']);
    }

    public function chipModelSave(int $id): void
    {
        NfcCatalog::saveChipModel($id, $_POST);
        $this->done('nfc/products', t('nfc.flash.saved'), ['tab' => 'chips']);
    }

    public function supplierSave(): void
    {
        try {
            NfcCatalog::saveSupplier($_POST);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/products', ['tab' => 'suppliers']);
        }
        $this->done('nfc/products', t('nfc.flash.saved'), ['tab' => 'suppliers']);
    }

    /* ================================================================== Statistiques */

    public function analytics(): void
    {
        [$from, $to] = $this->period();
        $pid = Request::int('profile_id');
        $scope = $pid ? ['profile_id' => $pid] : [];
        $stats = NfcAnalytics::stats($scope, $from, $to);
        if (Request::string('format') === 'csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="nfc-stats-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['date', 'visites', 'actions'], ';');
            foreach ($stats['daily'] as $d => $r) {
                fputcsv($out, [$d, $r['visits'], $r['clicks']], ';');
            }
            fclose($out);
            exit;
        }
        $this->view('nfc/analytics', ['title' => t('nfc.menu.analytics'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.analytics')), 'stats' => $stats,
            'top' => NfcAnalytics::top($from, $to, 15), 'from' => $from, 'to' => $to, 'profileId' => $pid, 'profiles' => NfcProfiles::list([], 500)]);
    }

    /* ================================================================== Modèles */

    public function templates(): void
    {
        $this->view('nfc/templates', ['title' => t('nfc.menu.templates'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.templates')), 'rows' => NfcDesigns::templates(true),
            'usage' => array_column($this->db->fetchAll('SELECT template_id, COUNT(*) AS n FROM nfc_card_designs GROUP BY template_id'), 'n', 'template_id')]);
    }

    public function templateToggle(int $id): void
    {
        try {
            NfcDesigns::toggleTemplate($id);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/templates');
        }
        $this->done('nfc/templates', t('nfc.flash.saved'));
    }

    /** Aperçu PDF d'un modèle avec des valeurs d'exemple. */
    public function templatePreview(int $id): void
    {
        try {
            $t = NfcDesigns::template($id);
        } catch (\Throwable $e) {
            $this->fail(NfcController::message($e), 'nfc/templates');
        }
        $values = ['custom_field_1' => 'Yassine Alaoui', 'custom_field_2' => 'Directeur commercial', 'custom_field_3' => 'Atlas Print', 'custom_field_4' => '+212 661 23 45 67',
            'custom_field_5' => 'contact@atlas.example', 'custom_field_6' => 'atlas.example', 'custom_field_7' => NfcSetup::publicBase() . '/p/ExempleAbCd2345'];
        $res = \App\Services\Stationery\StationeryRenderer::document($t['layout'], ['title' => $t['name'], 'company' => \App\Services\Stationery\StationeryProfiles::company(null),
            'values' => $values, 'records' => [['number' => '']], 'copies' => [['label' => '', 'label_ar' => '']], 'marks' => true, 'proof' => 'APERÇU — ' . $t['name']]);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="modele-' . $t['code'] . '.pdf"');
        echo $res['pdf'];
    }

    /* ================================================================== Espace client (vue personnel) */

    public function portal(): void
    {
        $this->view('nfc/portal', ['title' => t('nfc.menu.portal'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.portal')),
            'requests' => $this->db->fetchAll("SELECT p.*, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name FROM nfc_digital_profiles p JOIN customers c ON c.id = p.customer_id
                WHERE p.suspension_requested_at IS NOT NULL AND p.status = 'active' ORDER BY p.suspension_requested_at DESC"),
            'edits' => $this->db->fetchAll("SELECT v.*, p.number, p.full_name FROM nfc_profile_versions v JOIN nfc_digital_profiles p ON p.id = v.profile_id WHERE v.source = 'portal'
                ORDER BY v.id DESC LIMIT 50"),
            'accounts' => (int) $this->db->fetchColumn("SELECT COUNT(DISTINCT pc.id) FROM portal_customers pc JOIN nfc_digital_profiles p ON p.customer_id = pc.customer_id WHERE p.deleted_at IS NULL"),
            'portalOn' => \App\Services\Portal\Portal::enabled()]);
    }

    /* ================================================================== Réglages */

    public function settings(): void
    {
        $vals = [];
        foreach (self::SETTINGS as $k => $_) {
            $vals[$k] = Settings::get($k);
        }
        $this->view('nfc/settings', ['title' => t('nfc.menu.settings'), 'breadcrumbs' => NfcController::crumbs(t('nfc.menu.settings')), 'vals' => $vals,
            'pdftoppm' => (bool) array_filter(['/usr/local/bin/pdftoppm', '/usr/bin/pdftoppm'], 'is_executable'), 'zip' => class_exists(\ZipArchive::class)]);
    }

    public function settingsSave(): void
    {
        $url = rtrim(trim(Request::string('nfc_public_base_url')), '/');
        if (!preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#i', $url)) {
            $this->fail(t('nfc.err.base_url'), 'nfc/settings');
        }
        foreach (self::SETTINGS as $k => $def) {
            $type = $def[0];
            $v = match ($type) {
                'bool' => !empty($_POST[$k]),
                'int' => max($def[1], min($def[2], Request::int($k))),
                'decimal' => max($def[1], min($def[2], Request::decimal($k))),
                default => $url,
            };
            Settings::set($k, $v, 'nfc', $type);
        }
        AuditLog::log('update', 'nfc', 'settings', null, 'Réglages NFC modifiés');
        $this->done('nfc/settings', t('nfc.flash.saved'));
    }
}
