<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Lang;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\BonDesigner\BonAssets;
use App\Services\BonDesigner\BonCompany;
use App\Services\BonDesigner\Pdf\PdfWriter;
use App\Services\Serial\Barcode;
use App\Services\Serial\SerialData;
use App\Services\Serial\SerialFormat;
use App\Services\Serial\SerialPresets;
use App\Services\Serial\SerialProduction;
use App\Services\Serial\SerialProducts;
use App\Services\Serial\SerialRenderer;
use App\Services\Serial\SerialSeries;
use App\Services\Serial\SerialTemplates;
use App\Services\Serial\SerialVerify;
use App\Services\Serial\SheetLayout;

/**
 * SMART NUMBERING & SERIAL DESIGNER PRO : billets, cartes, coupons et étiquettes numérotés,
 * données variables, QR / codes-barres, imposition, production par lots, vérification.
 */
final class SerialController extends Controller
{
    public const BATCH_BADGE = ['queued' => 'secondary', 'running' => 'primary', 'paused' => 'warning', 'completed' => 'success', 'failed' => 'danger', 'cancelled' => 'dark'];
    public const STATUS_BADGE = ['generated' => 'secondary', 'printed' => 'primary', 'active' => 'success', 'used' => 'info', 'redeemed' => 'info', 'expired' => 'warning', 'cancelled' => 'danger'];

    private function crumbs(string $label, array $extra = []): array
    {
        return array_merge([[t('sr.title'), url('serial')]], $extra, [[$label, null]]);
    }

    private function ajaxFail(string $message, int $code = 422): never
    {
        $this->json(['success' => false, 'message' => $message], $code);
    }

    private function pdfResponse(string $bytes, string $name, bool $download): never
    {
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $bytes;
        exit;
    }

    private static function slug(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: 'fichier')), '-') ?: 'fichier';
    }

    /* ================================================================== Tableau de bord */

    public function dashboard(): void
    {
        SerialTemplates::ensureStarter();
        $this->view('serial/dashboard', [
            'title' => t('sr.title'), 'breadcrumbs' => [[t('sr.title'), null]],
            'stats' => $this->db->fetch("SELECT
                (SELECT COUNT(*) FROM serial_templates WHERE is_archived = 0) AS templates,
                (SELECT COUNT(*) FROM serial_numbering_series WHERE is_active = 1) AS series,
                (SELECT COUNT(*) FROM serial_production_batches) AS batches,
                (SELECT COUNT(*) FROM serial_production_batches WHERE status IN ('queued','running','paused')) AS active_batches,
                (SELECT COUNT(*) FROM serial_generated_records) AS records,
                (SELECT COUNT(*) FROM serial_verification_logs WHERE created_at >= CURDATE()) AS scans_today"),
            'statuses' => SerialVerify::stats(),
            'batches' => $this->db->fetchAll('SELECT b.id, b.number, b.name, b.status, b.phase, b.quantity, b.records_done, b.parts_done, b.parts_total, b.created_at, b.validated, s.name AS series_name
                FROM serial_production_batches b JOIN serial_numbering_series s ON s.id = b.series_id ORDER BY b.id DESC LIMIT 8'),
            'products' => SerialProducts::list(true),
            'scans' => SerialVerify::recent(8),
        ]);
    }

    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^serial(/[a-z0-9/_-]*)?$#', $back) ? $back : 'serial');
    }

    /* ================================================================== Types de produits */

    public function products(): void
    {
        $this->view('serial/products', ['title' => t('sr.menu.products'), 'breadcrumbs' => $this->crumbs(t('sr.menu.products')),
            'products' => SerialProducts::list(), 'templates' => SerialTemplates::list(), 'series' => SerialSeries::list(true),
            'edit' => Request::int('edit') ? SerialProducts::find(Request::int('edit')) : null]);
    }

    private function productInput(): array
    {
        return ['name' => Request::string('name'), 'name_ar' => Request::string('name_ar'), 'icon' => Request::string('icon'), 'width_mm' => Request::decimal('width_mm'),
            'height_mm' => Request::decimal('height_mm'), 'bleed_mm' => Request::decimal('bleed_mm'), 'double_sided' => Request::string('double_sided') === '1',
            'default_template_id' => Request::int('default_template_id'), 'default_series_id' => Request::int('default_series_id'), 'is_active' => Request::string('is_active', '1') === '1'];
    }

    public function productSave(?int $id = null): void
    {
        try {
            $id = SerialProducts::save($id, $this->productInput());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/products', $id ? ['edit' => $id] : []);
        }
        AuditLog::log('update', 'serial', 'serial_product', $id, 'Type de produit numéroté enregistré');
        Session::flash('success', t('sr.saved'));
        $this->redirect('serial/products');
    }

    public function productUpdate(int $id): void
    {
        $this->productSave($id);
    }

    public function productDelete(int $id): void
    {
        try {
            SerialProducts::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/products');
        }
        AuditLog::log('delete', 'serial', 'serial_product', $id, 'Type de produit supprimé');
        Session::flash('success', t('sr.deleted'));
        $this->redirect('serial/products');
    }

    /* ================================================================== Modèles */

    public function templates(): void
    {
        SerialTemplates::ensureStarter();
        $archived = Request::string('archived') === '1';
        $product = Request::int('product');
        $list = array_values(array_filter(SerialTemplates::list($archived), static fn($t) => ($archived ? (int) $t['is_archived'] === 1 : true) && (!$product || (int) $t['product_id'] === $product)));
        $this->view('serial/templates', ['title' => t('sr.menu.templates'), 'breadcrumbs' => $this->crumbs(t('sr.menu.templates')),
            'templates' => $list, 'presets' => SerialPresets::PRESETS, 'products' => SerialProducts::list(true), 'sizes' => SerialTemplates::SIZES,
            'archived' => $archived, 'product' => $product]);
    }

    /** Menu « Designer » : rouvre le dernier modèle modifié. */
    public function openDesigner(): void
    {
        SerialTemplates::ensureStarter();
        $id = (int) $this->db->fetchColumn('SELECT id FROM serial_templates WHERE is_archived = 0 ORDER BY COALESCE(updated_at, created_at) DESC, id DESC LIMIT 1');
        $this->redirect($id ? 'serial/templates/' . $id : 'serial/templates');
    }

    public function templateCreate(): void
    {
        $preset = Request::string('preset');
        $name = Request::string('name');
        try {
            if ($preset !== '' && isset(SerialPresets::PRESETS[$preset])) {
                $id = SerialTemplates::createFromPreset($preset, $name ?: null);
            } else {
                $size = SerialTemplates::SIZES[Request::string('size')] ?? null;
                $w = $size ? $size[1] : Request::decimal('w');
                $h = $size ? $size[2] : Request::decimal('h');
                if (Request::string('orientation') === 'landscape' && $h > $w || Request::string('orientation') === 'portrait' && $w > $h) {
                    [$w, $h] = [$h, $w];
                }
                $productId = Request::int('product_id') ?: null;
                $id = SerialTemplates::save(null, ['name' => $name ?: t('sr.new_template'), 'product_id' => $productId, 'w' => $w ?: 85.6, 'h' => $h ?: 53.98,
                    'settings' => ['bleed' => 2, 'safe' => 3, 'double' => Request::string('double') === '1'],
                    'sides' => [['elements' => [['id' => 'serial', 'type' => 'serial', 'name' => 'N°', 'x' => 4, 'y' => 4, 'w' => min(50, max(10, ($w ?: 85.6) - 8)), 'h' => 7,
                        'props' => ['text' => 'N° {serial}', 'size' => 11, 'bold' => true, 'font' => 'mono']]]], ['elements' => []]]]);
            }
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/templates');
        }
        AuditLog::log('create', 'serial', 'serial_template', $id, 'Modèle numéroté créé');
        $this->redirect('serial/templates/' . $id);
    }

    public function designer(int $id): void
    {
        $tpl = SerialTemplates::load($id);
        if (!$tpl) {
            $this->fail(t('sr.not_found'), 'serial/templates');
        }
        $company = BonCompany::profile();
        $logo = !empty($company['logo_path']) ? url('serial/asset', ['f' => 'logo']) : null;
        $i18n = Lang::prefixed('sr.js.');
        $this->view('serial/designer', ['title' => $tpl['name'], 'breadcrumbs' => $this->crumbs($tpl['name'], [[t('sr.menu.templates'), url('serial/templates')]]),
            'tpl' => $tpl, 'boot' => [
                'template' => $tpl, 'company' => ['name' => $company['name'] ?? '', 'phone' => $company['phone'] ?? '', 'brand' => $company['brand'] ?? '#1f3a93', 'brand2' => $company['brand2'] ?? '#f39c12',
                    'website' => $company['website'] ?? '', 'city' => $company['city'] ?? ''],
                'logo' => $logo, 'sizes' => SerialTemplates::SIZES, 'products' => array_map(static fn($p) => ['id' => (int) $p['id'], 'name' => $p['name']], SerialProducts::list(true)),
                'symbologies' => Barcode::TYPES, 'policies' => SerialTemplates::POLICIES, 'fieldTypes' => SerialTemplates::FIELD_TYPES,
                'issues' => SerialTemplates::check($tpl), 'i18n' => $i18n,
                'urls' => ['save' => url('serial/templates/' . $id), 'preview' => url('serial/templates/' . $id . '/preview'), 'check' => url('serial/templates/' . $id . '/check'),
                    'asset' => url('serial/assets'), 'assetShow' => url('serial/asset'), 'batch' => url('serial/batch', ['template' => $id]), 'library' => url('serial/templates')],
            ]]);
    }

    private function postedTemplate(): array
    {
        $raw = (string) Request::post('template', '');
        if (strlen($raw) > 3_000_000) {
            throw new \DomainException(t('sr.too_large'));
        }
        $in = json_decode($raw, true);
        if (!is_array($in)) {
            throw new \DomainException(t('sr.invalid_json'));
        }
        return $in;
    }

    public function templateSave(int $id): void
    {
        try {
            $in = $this->postedTemplate();
            SerialTemplates::save($id, $in, Request::int('version') ?: null);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage(), 409);
        }
        $tpl = SerialTemplates::load($id);
        AuditLog::log('update', 'serial', 'serial_template', $id, 'Modèle enregistré (v' . $tpl['version'] . ')');
        $this->json(['success' => true, 'version' => (int) $tpl['version'], 'issues' => SerialTemplates::check($tpl)]);
    }

    public function templateCheck(int $id): void
    {
        try {
            $tpl = SerialTemplates::normalize($this->postedTemplate());
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        $this->json(['success' => true, 'issues' => SerialTemplates::check($tpl)]);
    }

    /** Aperçu PDF du modèle (valeurs d'exemple), recto + verso, fond perdu et traits de coupe visibles. */
    public function templatePreview(int $id): void
    {
        try {
            $tpl = SerialTemplates::normalize($this->postedTemplate());
            $pdf = new PdfWriter($tpl['name']);
            $r = new SerialRenderer($pdf, $tpl, ['company' => BonCompany::profile(), 'batch' => 'APERÇU', 'batch_name' => $tpl['name'], 'date' => date('d/m/Y'), 'total' => 1000, 'product' => '']);
            $n = max(1, min(3, Request::int('copies', 1)));
            for ($i = 1; $i <= $n; $i++) {
                $rec = SerialRenderer::sampleRecord($tpl, $i);
                $r->codes($rec);
                $r->addIndividual($rec, (bool) $tpl['settings']['double'], ['cut' => $tpl['settings']['radius'] > 0 ? 'die' : 'straight', 'corner_radius' => $tpl['settings']['radius'], 'perforation' => true, 'fold' => $tpl['settings']['fold']]);
            }
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        $this->pdfResponse($pdf->output(), 'apercu-' . self::slug($tpl['name']) . '.pdf', Request::string('dl') === '1');
    }

    public function templateDuplicate(int $id): void
    {
        try {
            $new = SerialTemplates::duplicate($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/templates');
        }
        AuditLog::log('create', 'serial', 'serial_template', $new, 'Modèle dupliqué depuis #' . $id);
        Session::flash('success', t('sr.duplicated'));
        $this->redirect('serial/templates/' . $new);
    }

    public function templateDefault(int $id): void
    {
        try {
            SerialTemplates::setDefault($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/templates');
        }
        Session::flash('success', t('sr.default_set'));
        $this->redirect('serial/templates');
    }

    public function templateArchive(int $id): void
    {
        $archive = Request::string('restore') !== '1';
        $this->db->update('serial_templates', ['is_archived' => $archive ? 1 : 0, 'is_default' => 0], 'id = :wid', ['wid' => $id]);
        AuditLog::log('update', 'serial', 'serial_template', $id, $archive ? 'Modèle archivé' : 'Modèle restauré');
        Session::flash('success', $archive ? t('sr.archived') : t('sr.restored'));
        $this->redirect('serial/templates', $archive ? [] : ['archived' => 1]);
    }

    public function templateExport(int $id): void
    {
        try {
            $data = SerialTemplates::export($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/templates');
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="serial-' . self::slug((string) $data['template']['name']) . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    public function templateImport(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->fail(t('sr.choose_json'), 'serial/templates');
        }
        if ((int) $f['size'] > 5_000_000) {
            $this->fail(t('sr.too_large'), 'serial/templates');
        }
        $data = json_decode((string) file_get_contents($f['tmp_name']), true);
        try {
            $id = SerialTemplates::import(is_array($data) ? $data : [], Request::int('product_id') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/templates');
        }
        AuditLog::log('create', 'serial', 'serial_template', $id, 'Modèle importé');
        Session::flash('success', t('sr.imported'));
        $this->redirect('serial/templates/' . $id);
    }

    public function assetUpload(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->ajaxFail(t('sr.choose_image'));
        }
        try {
            $src = BonAssets::store($f['tmp_name'], (int) $f['size']);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        [$w, $h] = getimagesize((string) BonAssets::path($src)) ?: [0, 0];
        $this->json(['success' => true, 'src' => $src, 'url' => url('serial/asset', ['f' => substr($src, 6)]), 'px' => [$w, $h]]);
    }

    public function assetShow(): void
    {
        $f = Request::string('f');
        $path = $f === 'logo' ? (BonCompany::profile()['logo_path'] ?? null) : BonAssets::path('asset:' . $f);
        if (!$path || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . (string) (getimagesize($path)['mime'] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    /* ================================================================== Numérotation */

    public function series(): void
    {
        $edit = Request::int('edit') ? SerialSeries::find(Request::int('edit')) : null;
        $this->view('serial/series', ['title' => t('sr.menu.numbering'), 'breadcrumbs' => $this->crumbs(t('sr.menu.numbering')),
            'series' => SerialSeries::list(), 'products' => SerialProducts::list(true), 'edit' => $edit,
            'allocations' => $edit ? SerialSeries::allocations((int) $edit['id']) : [],
            'preview' => $edit ? SerialSeries::preview($edit, 20) : null]);
    }

    private function seriesInput(): array
    {
        $keys = ['name', 'product_id', 'mode', 'pattern', 'prefix', 'suffix', 'separator_char', 'digits', 'zero_pad', 'num_format', 'step', 'start_number', 'end_number', 'random_length', 'charset', 'is_active'];
        $in = [];
        foreach ($keys as $k) {
            $in[$k] = Request::input($k, '');
        }
        $in['zero_pad'] = Request::string('zero_pad') === '1';
        $in['is_active'] = Request::string('is_active', '1') === '1';
        return $in;
    }

    public function seriesCreate(): void
    {
        try {
            $id = SerialSeries::save(null, $this->seriesInput());
        } catch (\DomainException $e) {
            Session::flashInput($_POST);
            $this->fail($e->getMessage(), 'serial/series');
        }
        AuditLog::log('create', 'serial', 'serial_series', $id, 'Série de numérotation créée');
        Session::flash('success', t('sr.saved'));
        $this->redirect('serial/series', ['edit' => $id]);
    }

    public function seriesUpdate(int $id): void
    {
        try {
            SerialSeries::save($id, $this->seriesInput());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/series', ['edit' => $id]);
        }
        AuditLog::log('update', 'serial', 'serial_series', $id, 'Série de numérotation modifiée');
        Session::flash('success', t('sr.saved'));
        $this->redirect('serial/series', ['edit' => $id]);
    }

    public function seriesDelete(int $id): void
    {
        try {
            SerialSeries::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/series', ['edit' => $id]);
        }
        AuditLog::log('delete', 'serial', 'serial_series', $id, 'Série supprimée');
        Session::flash('success', t('sr.deleted'));
        $this->redirect('serial/series');
    }

    /** Aperçu des 20 premiers numéros (série enregistrée ou saisie en cours, sans rien réserver). */
    public function seriesPreview(): void
    {
        try {
            $id = Request::int('id');
            $row = $id ? SerialSeries::find($id) : null;
            if (Request::string('draft') === '1' || !$row) {
                $in = $this->seriesInput();
                $in['name'] = trim((string) $in['name']) !== '' ? $in['name'] : 'brouillon';
                $draft = SerialSeries::input($in);
                $draft['next_number'] = $row ? max((int) $row['next_number'], (int) $draft['start_number']) : (int) $draft['start_number'];
                $draft['id'] = $row['id'] ?? 0;
                $row = $draft;
            }
            $start = Request::string('start') !== '' ? Request::int('start') : null;
            $this->json(['success' => true] + SerialSeries::preview($row, 20, $start, max(0, Request::int('quantity'))));
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
    }

    /* ================================================================== Données variables */

    public function data(): void
    {
        $this->view('serial/data', ['title' => t('sr.menu.data'), 'breadcrumbs' => $this->crumbs(t('sr.menu.data')),
            'imports' => SerialData::list(), 'templates' => SerialTemplates::list()]);
    }

    public function dataUpload(): void
    {
        $tplId = Request::int('template_id') ?: null;
        $name = Request::string('name');
        try {
            $kind = Request::string('kind');
            if ($kind === 'manual') {
                $id = SerialData::importText(Request::string('text'), $tplId, $name);
            } elseif ($kind === 'customers') {
                $ids = array_map('intval', (array) Request::post('customer_ids', []));
                if (Request::string('all_customers') === '1') {
                    $ids = array_map('intval', array_column($this->db->fetchAll('SELECT id FROM customers WHERE is_active = 1 AND deleted_at IS NULL ORDER BY full_name LIMIT 20000'), 'id'));
                }
                $id = SerialData::fromCustomers($ids, $tplId, $name);
            } elseif ($kind === 'products') {
                $ids = array_map('intval', (array) Request::post('product_ids', []));
                $id = SerialData::fromProducts($ids, $tplId, $name, max(1, min(1000, Request::int('copies', 1))));
            } else {
                $f = $_FILES['file'] ?? null;
                if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                    throw new \DomainException(t('sr.choose_file'));
                }
                $id = SerialData::importFile($f['tmp_name'], (string) $f['name'], (int) $f['size'], $tplId, $name);
            }
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/data');
        }
        AuditLog::log('create', 'serial', 'serial_import', $id, 'Données variables importées');
        Session::flash('success', t('sr.data_imported'));
        $this->redirect('serial/data/' . $id, $tplId ? ['template' => $tplId] : []);
    }

    public function dataShow(int $id): void
    {
        $imp = SerialData::find($id);
        if (!$imp) {
            $this->fail(t('sr.not_found'), 'serial/data');
        }
        $tplId = Request::int('template') ?: (int) ($imp['template_id'] ?? 0);
        $tpl = $tplId ? SerialTemplates::load($tplId) : null;
        $mapping = $imp['mapping'];
        if ($tpl && !$mapping) {
            $mapping = SerialData::autoMap($imp['headers'], $tpl['fields']);
        }
        $total = (int) $imp['row_count'];
        $rows = SerialData::rows($id, 0, 25);
        $this->view('serial/data_show', ['title' => $imp['name'], 'breadcrumbs' => $this->crumbs($imp['name'], [[t('sr.menu.data'), url('serial/data')]]),
            'imp' => $imp, 'tpl' => $tpl, 'templates' => SerialTemplates::list(), 'mapping' => $mapping, 'rows' => $rows,
            'missing' => $tpl ? SerialData::missingRequired($id, $tpl['fields'], $mapping) : [],
            'samples' => $tpl ? array_map(static fn($r) => SerialData::recordData($tpl['fields'], $mapping, $r), array_filter([$rows[0] ?? null, SerialData::rows($id, max(0, intdiv($total, 2) - 1), 1)[0] ?? null, SerialData::rows($id, max(0, $total - 1), 1)[0] ?? null])) : []]);
    }

    public function dataMapping(int $id): void
    {
        $tplId = Request::int('template_id');
        $tpl = SerialTemplates::load($tplId);
        if (!$tpl || !SerialData::find($id)) {
            $this->fail(t('sr.not_found'), 'serial/data');
        }
        $map = [];
        foreach ((array) Request::post('map', []) as $k => $v) {
            if ($v !== '' && isset($tpl['fields'][$k])) {
                $map[$k] = (int) $v;
            }
        }
        SerialData::saveMapping($id, $map, $tplId);
        Session::flash('success', t('sr.mapping_saved'));
        if (Request::string('then') === 'batch') {
            $this->redirect('serial/batch', ['template' => $tplId, 'import' => $id]);
        }
        $this->redirect('serial/data/' . $id, ['template' => $tplId]);
    }

    public function dataDelete(int $id): void
    {
        try {
            SerialData::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/data/' . $id);
        }
        AuditLog::log('delete', 'serial', 'serial_import', $id, 'Données variables supprimées');
        Session::flash('success', t('sr.deleted'));
        $this->redirect('serial/data');
    }

    /** Modèle Excel à remplir : une colonne par champ du modèle. */
    public function dataTemplateXlsx(int $id): void
    {
        $tpl = SerialTemplates::load($id);
        if (!$tpl) {
            $this->fail(t('sr.not_found'), 'serial/data');
        }
        $f = tempnam(sys_get_temp_dir(), 'srx');
        SerialData::templateXlsx($tpl, $f);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="donnees-' . self::slug($tpl['name']) . '.xlsx"');
        header('Content-Length: ' . filesize($f));
        readfile($f);
        @unlink($f);
        exit;
    }

    public function searchCustomers(): void
    {
        $q = '%' . Request::string('q') . '%';
        $this->json(['success' => true, 'items' => $this->db->fetchAll('SELECT id, full_name AS name, company_name, phone FROM customers WHERE is_active = 1 AND deleted_at IS NULL AND (full_name LIKE ? OR company_name LIKE ? OR phone LIKE ?) ORDER BY full_name LIMIT 30', [$q, $q, $q])]);
    }

    public function searchProducts(): void
    {
        $q = '%' . Request::string('q') . '%';
        $this->json(['success' => true, 'items' => $this->db->fetchAll('SELECT id, name, code, barcode FROM products WHERE is_active = 1 AND deleted_at IS NULL AND (name LIKE ? OR code LIKE ? OR barcode LIKE ?) ORDER BY name LIMIT 30', [$q, $q, $q])]);
    }

    /* ================================================================== QR & codes-barres */

    public function codes(): void
    {
        $this->view('serial/codes', ['title' => t('sr.menu.codes'), 'breadcrumbs' => $this->crumbs(t('sr.menu.codes')), 'types' => Barcode::TYPES]);
    }

    /** Génère un QR ou un code-barres isolé (contrôle qualité, fichier SVG / PDF). */
    public function codesRender(): void
    {
        $kind = Request::string('kind') === 'qr' ? 'qr' : 'barcode';
        $value = Request::string('value');
        $w = max(5, min(200, Request::decimal('w') ?: ($kind === 'qr' ? 25 : 50)));
        $h = max(5, min(200, Request::decimal('h') ?: ($kind === 'qr' ? 25 : 18)));
        $format = Request::string('format');
        try {
            if ($value === '') {
                throw new \DomainException(t('sr.code_empty'));
            }
            $el = $kind === 'qr'
                ? ['id' => 'c', 'type' => 'qrcode', 'x' => 2, 'y' => 2, 'w' => $w, 'h' => $h, 'props' => ['content' => $value, 'ecc' => Request::string('ecc', 'M'), 'color' => Request::string('color', '#000000') ?: '#000000', 'quiet' => Request::int('quiet', 2)]]
                : ['id' => 'c', 'type' => 'barcode', 'x' => 2, 'y' => 2, 'w' => $w, 'h' => $h, 'props' => ['symbology' => Request::string('symbology', 'code128'), 'content' => $value, 'text' => Request::string('text', '1') === '1', 'color' => Request::string('color', '#000000') ?: '#000000']];
            $tpl = SerialTemplates::normalize(['name' => 'Code', 'w' => $w + 4, 'h' => $h + 4, 'settings' => ['bleed' => 0, 'safe' => 0, 'verify' => false], 'sides' => [['elements' => [$el]], []]]);
            $info = ['kind' => $kind, 'value' => $value, 'warnings' => []];
            if ($kind === 'qr') {
                $n = SerialRenderer::qrSize($value, $tpl['sides'][0]['elements'][0]['props']['ecc']);
                if (!$n) {
                    throw new \DomainException(t('sr.qr_too_long'));
                }
                $quiet = $tpl['sides'][0]['elements'][0]['props']['quiet'];
                $module = min($w, $h) / ($n + 2 * $quiet);
                $info += ['modules' => $n, 'module_mm' => round($module, 3), 'version' => intdiv($n - 17, 4)];
                if ($module < 0.33) {
                    $info['warnings'][] = sprintf(t('sr.qr_small'), round($module, 2));
                }
                if ($quiet < 2) {
                    $info['warnings'][] = t('sr.qr_quiet');
                }
            } else {
                $sym = $tpl['sides'][0]['elements'][0]['props']['symbology'];
                $enc = Barcode::encode($sym, $value);
                $info += ['value' => $enc['value'], 'symbology' => Barcode::TYPES[$sym], 'modules' => strlen($enc['modules']), 'x_mm' => round($w / (strlen($enc['modules']) + 2 * $enc['quiet']), 3)];
                $info['warnings'] = Barcode::quality($sym, $enc, $w, $h, false);
            }
            $pdf = new PdfWriter('Code');
            (new SerialRenderer($pdf, $tpl, ['company' => BonCompany::profile()]))->addIndividual(['seq' => 1, 'number' => 1, 'serial' => $value, 'token' => '', 'verify_url' => '', 'data' => []], false, ['cut' => 'none']);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        if ($format === 'pdf') {
            $this->pdfResponse($pdf->output(), ($kind === 'qr' ? 'qr' : 'code-barres') . '-' . self::slug($value) . '.pdf', true);
        }
        $this->json(['success' => true, 'info' => $info, 'svg' => $kind === 'qr' ? self::qrSvg($value, $tpl['sides'][0]['elements'][0]['props']) : self::barSvg($tpl['sides'][0]['elements'][0]['props']['symbology'], $value, (bool) $tpl['sides'][0]['elements'][0]['props']['text'])]);
    }

    private static function qrSvg(string $value, array $p): string
    {
        $m = SerialRenderer::qrMatrix($value, $p['ecc']) ?? [];
        $n = count($m);
        $q = (int) $p['quiet'];
        $d = '';
        foreach ($m as $y => $row) {
            foreach ($row as $x => $on) {
                if ($on) {
                    $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h1v1h-1z';
                }
            }
        }
        $s = $n + 2 * $q;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $s . ' ' . $s . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="' . e($p['color']) . '" d="' . $d . '"/></svg>';
    }

    private static function barSvg(string $sym, string $value, bool $text): string
    {
        $enc = Barcode::encode($sym, $value);
        $q = $enc['quiet'];
        $n = strlen($enc['modules']) + 2 * $q;
        $d = '';
        foreach (str_split($enc['modules']) as $i => $b) {
            if ($b === '1') {
                $d .= 'M' . ($i + $q) . ' 0h1v' . (($enc['guards'][$i] ?? false) ? 52 : 46) . 'h-1z';
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . ($text ? 60 : 52) . '" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path d="' . $d . '"/>'
            . ($text ? '<text x="' . ($n / 2) . '" y="58" font-family="monospace" font-size="8" text-anchor="middle">' . e($enc['text']) . '</text>' : '') . '</svg>';
    }

    /* ================================================================== Imposition */

    public function imposition(): void
    {
        $tplId = Request::int('template');
        $templates = SerialTemplates::list();
        $tpl = $tplId ? SerialTemplates::load($tplId) : (isset($templates[0]) ? SerialTemplates::load((int) $templates[0]['id']) : null);
        $this->view('serial/imposition', ['title' => t('sr.menu.imposition'), 'breadcrumbs' => $this->crumbs(t('sr.menu.imposition')),
            'templates' => $templates, 'tpl' => $tpl, 'papers' => SerialProduction::papers(), 'series' => SerialSeries::list(true),
            'boot' => ['i18n' => Lang::prefixed('sr.js.'), 'urls' => ['compute' => url('serial/imposition/compute'), 'proof' => url('serial/imposition/proof'), 'batch' => url('serial/batch')]]]);
    }

    /** Disposition calculée (ou positions manuelles vérifiées) au format JSON pour l'éditeur. */
    public function impositionCompute(): void
    {
        $tpl = SerialTemplates::load(Request::int('template_id'));
        if (!$tpl) {
            $this->ajaxFail(t('sr.not_found'), 404);
        }
        try {
            $opt = SerialProduction::options($_POST, $tpl);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        $qty = max(0, Request::int('quantity'));
        $l = $opt['layout'];
        $sheets = $qty > 0 ? SheetLayout::sheetsNeeded($qty, (int) $l['per_sheet']) : 0;
        $this->json(['success' => true, 'layout' => $l, 'card' => ['w' => $tpl['w'], 'h' => $tpl['h'], 'bleed' => $tpl['settings']['bleed'], 'radius' => $tpl['settings']['radius'],
            'stub' => $tpl['settings']['stub'], 'double' => $tpl['settings']['double']], 'paper' => $opt['paper'], 'sheets' => $sheets, 'quantity' => $qty,
            'pages' => $sheets * ($opt['duplex'] !== 'none' ? 2 : 1), 'manual' => $opt['manual'],
            'order' => $qty > 0 ? array_map(static fn($j) => (SheetLayout::recordIndex($opt['order'], 0, $j, (int) $l['per_sheet'], $sheets, $qty) ?? -1) + 1, array_keys($l['slots'])) : []]);
    }

    public function impositionProof(): void
    {
        $tpl = SerialTemplates::load(Request::int('template_id'));
        if (!$tpl) {
            $this->ajaxFail(t('sr.not_found'), 404);
        }
        try {
            $opt = SerialProduction::options($_POST, $tpl);
            $series = Request::int('series_id') ? SerialSeries::find(Request::int('series_id')) : null;
            $bytes = SerialProduction::sheetProof($tpl, $opt, $series);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        $this->pdfResponse($bytes, 'epreuve-' . self::slug($tpl['name']) . '.pdf', Request::string('dl') === '1');
    }

    /* ================================================================== Générateur de lots */

    public function batch(): void
    {
        $templates = SerialTemplates::list();
        $tplId = Request::int('template') ?: (int) ($templates[0]['id'] ?? 0);
        $tpl = $tplId ? SerialTemplates::load($tplId) : null;
        $product = $tpl && $tpl['product_id'] ? SerialProducts::find((int) $tpl['product_id']) : null;
        $this->view('serial/batch', ['title' => t('sr.menu.batch'), 'breadcrumbs' => $this->crumbs(t('sr.menu.batch')),
            'templates' => $templates, 'tpl' => $tpl, 'issues' => $tpl ? SerialTemplates::check($tpl) : [], 'series' => SerialSeries::list(true),
            'defaultSeries' => (int) ($product['default_series_id'] ?? 0), 'imports' => SerialData::list(60), 'importId' => Request::int('import'),
            'papers' => SerialProduction::papers(), 'customers' => [],
            'boot' => ['i18n' => Lang::prefixed('sr.js.'), 'urls' => ['compute' => url('serial/imposition/compute'), 'proof' => url('serial/imposition/proof'),
                'seriesPreview' => url('serial/series/preview'), 'preview' => url('serial/batch/preview'), 'self' => url('serial/batch')]]]);
    }

    /** Aperçu de la première, de la copie du milieu et de la dernière (aucun numéro réservé). */
    public function batchPreview(): void
    {
        $tpl = SerialTemplates::load(Request::int('template_id'));
        $series = SerialSeries::find(Request::int('series_id'));
        if (!$tpl || !$series) {
            $this->ajaxFail(t('sr.choose_tpl_series'));
        }
        try {
            $importId = Request::string('source') === 'import' ? Request::int('import_id') : 0;
            $imp = $importId ? SerialData::find($importId) : null;
            $qty = $imp ? (int) $imp['row_count'] : max(1, Request::int('quantity', 1));
            $mapping = $imp ? ($imp['mapping'] ?: SerialData::autoMap($imp['headers'], $tpl['fields'])) : [];
            $start = Request::string('start') !== '' ? Request::int('start') : null;
            [$bytes, $labels] = SerialProduction::previewPdf($tpl, $series, $qty, $start, $importId ?: null, $mapping,
                ['cut' => Request::string('cut', 'straight'), 'corner_radius' => Request::decimal('corner_radius'), 'perforation' => Request::string('perforation', '1') === '1', 'fold' => Request::string('fold', 'none')]);
        } catch (\DomainException $e) {
            $this->ajaxFail($e->getMessage());
        }
        header('X-Serial-Labels: ' . rawurlencode(json_encode($labels)));
        $this->pdfResponse($bytes, 'apercu-copies.pdf', false);
    }

    public function batchCreate(): void
    {
        $in = $_POST;
        unset($in['_csrf']);
        if (Request::string('source') === 'import') {
            $imp = SerialData::find(Request::int('import_id'));
            $in['mapping'] = $imp['mapping'] ?? [];
            $tpl = SerialTemplates::load(Request::int('template_id'));
            if ($imp && $tpl && !$in['mapping']) {
                $in['mapping'] = SerialData::autoMap($imp['headers'], $tpl['fields']);
            }
        }
        try {
            $id = SerialProduction::create($in);
        } catch (\DomainException $e) {
            Session::flashInput($_POST);
            $this->fail($e->getMessage(), 'serial/batch', ['template' => Request::int('template_id')]);
        }
        $b = SerialProduction::find($id);
        AuditLog::log('create', 'serial', 'serial_batch', $id, sprintf('Lot %s : %d ex., n° %s → %s', $b['number'], $b['quantity'], $b['first_number'], $b['last_number']));
        Session::flash('success', sprintf(t('sr.batch_created'), $b['number']));
        $this->redirect('serial/batches/' . $id);
    }

    public function batches(): void
    {
        $status = Request::string('status');
        $q = trim(Request::string('q'));
        $where = ['1 = 1'];
        $params = [];
        if (isset(self::BATCH_BADGE[$status])) {
            $where[] = 'b.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[] = '(b.number LIKE ? OR b.name LIKE ? OR EXISTS (SELECT 1 FROM serial_generated_records r WHERE r.batch_id = b.id AND r.serial = ?))';
            array_push($params, '%' . $q . '%', '%' . $q . '%', $q);
        }
        $w = implode(' AND ', $where);
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM serial_production_batches b WHERE $w", $params);
        $pg = new Paginator($total, 25, Request::int('page', 1));
        $this->view('serial/batches', ['title' => t('sr.menu.history'), 'breadcrumbs' => $this->crumbs(t('sr.menu.history')), 'status' => $status, 'q' => $q, 'pg' => $pg,
            'batches' => $this->db->fetchAll("SELECT b.id, b.number, b.name, b.status, b.phase, b.quantity, b.records_done, b.sheets, b.pages, b.validated, b.created_at, b.regenerations,
                    s.name AS series_name, t.name AS template_name, u.full_name AS user_name, a.first_number, a.last_number, a.void_count,
                    (SELECT MIN(serial) FROM serial_generated_records r WHERE r.batch_id = b.id AND r.seq = 1) AS first_serial,
                    (SELECT serial FROM serial_generated_records r WHERE r.batch_id = b.id AND r.seq = b.quantity) AS last_serial
                FROM serial_production_batches b JOIN serial_numbering_series s ON s.id = b.series_id LEFT JOIN serial_templates t ON t.id = b.template_id
                LEFT JOIN users u ON u.id = b.created_by LEFT JOIN serial_number_allocations a ON a.batch_id = b.id
                WHERE $w ORDER BY b.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $params),
            'prints' => $this->db->fetchAll('SELECT h.*, b.number AS batch_number, u.full_name AS user_name FROM serial_print_history h LEFT JOIN serial_production_batches b ON b.id = h.batch_id
                LEFT JOIN users u ON u.id = h.user_id ORDER BY h.id DESC LIMIT 30')]);
    }

    public function batchShow(int $id): void
    {
        $b = SerialProduction::find($id);
        if (!$b) {
            $this->fail(t('sr.not_found'), 'serial/batches');
        }
        $series = SerialSeries::find((int) $b['series_id']);
        $cfg = SerialSeries::config($series);
        $statusCounts = [];
        foreach ($this->db->fetchAll('SELECT status, COUNT(*) n FROM serial_generated_records WHERE batch_id = ? GROUP BY status', [$id]) as $r) {
            $statusCounts[$r['status']] = (int) $r['n'];
        }
        $q = trim(Request::string('q'));
        $recs = $this->db->fetchAll('SELECT id, seq, serial, status, sheet_no, slot_no, use_count, expires_on, data FROM serial_generated_records WHERE batch_id = ?'
            . ($q !== '' ? ' AND (serial LIKE ? OR data LIKE ?)' : '') . ' ORDER BY seq LIMIT 50', $q !== '' ? [$id, '%' . $q . '%', '%' . $q . '%'] : [$id]);
        $this->view('serial/batch_show', ['title' => $b['number'], 'breadcrumbs' => $this->crumbs($b['number'], [[t('sr.menu.history'), url('serial/batches')]]),
            'b' => $b, 'snap' => SerialProduction::snapshot($id), 'statusCounts' => $statusCounts, 'records' => $recs, 'q' => $q,
            'firstSerial' => $b['first_number'] !== null ? SerialFormat::format($cfg, (int) $b['first_number'], new \DateTimeImmutable((string) $b['created_at'])) : '',
            'lastSerial' => $b['last_number'] !== null ? SerialFormat::format($cfg, (int) $b['last_number'], new \DateTimeImmutable((string) $b['created_at'])) : '',
            'random' => $cfg['mode'] === 'random', 'papers' => SerialProduction::papers(),
            'history' => $this->db->fetchAll('SELECT h.*, u.full_name AS user_name FROM serial_print_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.batch_id = ? ORDER BY h.id DESC LIMIT 30', [$id]),
            'boot' => ['tick' => url('serial/batches/' . $id . '/tick'), 'status' => url('serial/batches/' . $id . '/status'), 'i18n' => Lang::prefixed('sr.js.')]]);
    }

    /** Avance le traitement pendant quelques secondes (appelé par la page du lot ; la tâche planifiée prend le relais). */
    public function batchTick(int $id): void
    {
        session_write_close();
        $this->json(SerialProduction::tick($id, max(1.0, min(10.0, (float) Settings::get('serial_tick_seconds', 4)))));
    }

    public function batchStatus(int $id): void
    {
        $this->json(SerialProduction::snapshot($id));
    }

    private function batchAction(int $id, callable $fn, string $ok, string $log): never
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/batches/' . $id);
        }
        AuditLog::log('update', 'serial', 'serial_batch', $id, $log);
        Session::flash('success', $ok);
        $this->redirect('serial/batches/' . $id);
    }

    public function batchPause(int $id): void
    {
        $this->batchAction($id, fn() => SerialProduction::pause($id), t('sr.paused'), 'Lot suspendu');
    }

    public function batchResume(int $id): void
    {
        $this->batchAction($id, fn() => SerialProduction::resume($id), t('sr.resumed'), 'Lot repris');
    }

    public function batchCancel(int $id): void
    {
        $reason = Request::string('reason');
        $this->batchAction($id, fn() => SerialProduction::cancel($id, $reason), t('sr.cancelled'), 'Lot annulé : ' . $reason);
    }

    public function batchRegenerate(int $id): void
    {
        $in = Request::string('change_layout') === '1' ? $_POST : null;
        if ($in) {
            unset($in['_csrf'], $in['change_layout']);
        }
        $this->batchAction($id, fn() => SerialProduction::regenerate($id, $in), t('sr.regenerating'), 'Lot régénéré (mêmes numéros)');
    }

    public function batchApprove(int $id): void
    {
        $n = 0;
        $this->batchAction($id, function () use ($id, &$n) {
            $n = SerialProduction::approve($id);
        }, t('sr.approved'), 'Lot approuvé pour l\'impression');
    }

    public function batchFile(int $id): void
    {
        $b = SerialProduction::find($id);
        $name = Request::string('f');
        $path = $b ? SerialProduction::file($b, $name) : null;
        if (!$path) {
            $this->fail(t('sr.file_missing'), 'serial/batches/' . $id);
        }
        if (!(int) $b['validated'] && Request::string('force') !== '1') {
            $this->fail(t('sr.not_validated'), 'serial/batches/' . $id);
        }
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $action = match (true) {
            $name === ($b['files']['cutlines'] ?? '') => 'cutlines',
            $ext === 'svg' => 'svg',
            $ext === 'zip' => 'individual',
            default => 'download',
        };
        $pages = 0;
        foreach ($b['files']['parts'] ?? [] as $p) {
            if ($p['name'] === $name) {
                $pages = (int) $p['pages'];
            }
        }
        SerialProduction::history($id, $action, $name, $pages);
        $mime = ['pdf' => 'application/pdf', 'svg' => 'image/svg+xml', 'zip' => 'application/zip'][$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . (Request::string('inline') === '1' && $ext === 'pdf' ? 'inline' : 'attachment') . '; filename="' . $b['number'] . '-' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function batchCsv(int $id): void
    {
        try {
            $csv = SerialProduction::recordsCsv($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/batches');
        }
        $b = SerialProduction::find($id);
        SerialProduction::history($id, 'records_csv', 'numeros.csv');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $b['number'] . '-numeros.csv"');
        echo $csv;
        exit;
    }

    public function recordPdf(int $id): void
    {
        try {
            [$bytes, $serial, $pages] = SerialProduction::recordPdf($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'serial/verify');
        }
        $rec = $this->db->fetch('SELECT batch_id FROM serial_generated_records WHERE id = ?', [$id]);
        SerialProduction::history((int) $rec['batch_id'], 'record_pdf', $serial . '.pdf', $pages, null, $id);
        $this->pdfResponse($bytes, self::slug($serial) . '.pdf', Request::string('dl') === '1');
    }

    /* ================================================================== Vérification */

    public function verify(): void
    {
        $q = trim(Request::string('q'));
        $rec = $q !== '' ? SerialVerify::lookup($q) : null;
        if ($q !== '') {
            SerialVerify::log($rec ? (int) $rec['id'] : null, 'lookup', $rec ? 'ok' : 'not_found', 'staff', '', $q);
        }
        $this->view('serial/verify', ['title' => t('sr.menu.verify'), 'breadcrumbs' => $this->crumbs(t('sr.menu.verify')), 'q' => $q, 'rec' => $rec,
            'logs' => $rec ? SerialVerify::logs((int) $rec['id']) : [], 'recent' => SerialVerify::recent(15), 'stats' => SerialVerify::stats(),
            'boot' => ['lookup' => url('serial/verify/lookup'), 'act' => url('serial/records/__ID__/act'), 'record' => url('serial/records/__ID__'), 'i18n' => Lang::prefixed('sr.js.')]]);
    }

    private function recordJson(?array $r): array
    {
        if (!$r) {
            return ['found' => false];
        }
        $v = SerialVerify::verdict($r);
        return ['found' => true, 'id' => (int) $r['id'], 'serial' => $r['serial'], 'status' => $r['status'], 'status_label' => t('sr.st.' . $r['status']), 'verdict' => $v,
            'policy' => $r['policy'], 'use_count' => (int) $r['use_count'], 'status_at' => $r['status_at'] ? format_date($r['status_at'], true) : null, 'status_by' => $r['status_by_name'],
            'batch' => $r['batch_number'], 'batch_name' => $r['batch_name'], 'product' => $r['product_name'], 'series' => $r['series_name'], 'seq' => (int) $r['seq'],
            'expires_on' => $r['expires_on'] ? format_date($r['expires_on']) : null, 'customer' => $r['customer_name'], 'data' => $r['data'], 'sheet' => $r['sheet_no'], 'slot' => $r['slot_no'],
            'url' => url('serial/records/' . $r['id'])];
    }

    /** Recherche par scan (caméra / lecteur) ou saisie ; avec action=use|redeem, valide dans la foulée. */
    public function verifyLookup(): void
    {
        $q = trim(Request::string('q'));
        $channel = Request::string('channel') === 'scan' ? 'scan' : 'staff';
        $r = $q !== '' ? SerialVerify::lookup($q) : null;
        if (!$r) {
            SerialVerify::log(null, 'lookup', 'not_found', $channel, '', $q);
            $this->json(['success' => true, 'record' => ['found' => false], 'message' => t('sr.not_found_code')]);
        }
        $action = Request::string('action');
        if (in_array($action, ['use', 'redeem'], true)) {
            if (!Auth::can('serial.verify')) {
                $this->ajaxFail(t('sr.forbidden'), 403);
            }
            $res = SerialVerify::act((int) $r['id'], $action, $channel);
            $this->json(['success' => true, 'result' => $res['result'], 'message' => $res['message'], 'record' => $this->recordJson($res['record'])]);
        }
        SerialVerify::log((int) $r['id'], 'lookup', 'ok', $channel, '', $q);
        $this->json(['success' => true, 'record' => $this->recordJson($r)]);
    }

    public function recordShow(int $id): void
    {
        $r = SerialVerify::record($id);
        if (!$r) {
            $this->fail(t('sr.not_found'), 'serial/verify');
        }
        $this->redirect('serial/verify', ['q' => $r['token']]);
    }

    public function recordAct(int $id): void
    {
        try {
            $res = SerialVerify::act($id, Request::string('action'), 'staff', Request::string('note'));
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->ajaxFail($e->getMessage());
            }
            $this->fail($e->getMessage(), 'serial/records/' . $id);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'result' => $res['result'], 'message' => $res['message'], 'record' => $this->recordJson($res['record'])]);
        }
        Session::flash($res['result'] === 'ok' ? 'success' : 'warning', $res['message']);
        $this->redirect('serial/verify', ['q' => $res['record']['token']]);
    }

    /** Page publique de vérification (QR imprimé) : statut seulement, aucune donnée client. */
    public function publicVerify(string $token): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        if (!SerialVerify::publicAllowed()) {
            http_response_code(429);
            $this->view('serial/public', ['title' => t('sr.public_title'), 'pv' => ['found' => false, 'limited' => true]], 'public');
            return;
        }
        $r = SerialVerify::lookup($token);
        $r = $r && $r['token'] === $token ? $r : null;
        SerialVerify::log($r ? (int) $r['id'] : null, 'lookup', $r ? 'ok' : 'not_found', 'public', '', mb_substr($token, 0, 6) . '…');
        if (!$r) {
            http_response_code(404);
        }
        $this->view('serial/public', ['title' => t('sr.public_title'), 'pv' => SerialVerify::publicView($r),
            'staffUrl' => $r && Auth::check() && can('serial.verify') ? url('serial/verify', ['q' => $token]) : null], 'public');
    }

    /* ================================================================== Paramètres */

    public function settings(): void
    {
        $this->view('serial/settings', ['title' => t('sr.menu.settings'), 'breadcrumbs' => $this->crumbs(t('sr.menu.settings')), 'papers' => SerialProduction::papers(),
            'values' => ['serial_verify_base_url' => Settings::get('serial_verify_base_url', ''), 'serial_sheets_per_file' => (int) Settings::get('serial_sheets_per_file', 50),
                'serial_tick_seconds' => (int) Settings::get('serial_tick_seconds', 4), 'serial_max_quantity' => (int) Settings::get('serial_max_quantity', 100000),
                'serial_individual_max' => (int) Settings::get('serial_individual_max', 2000), 'serial_default_paper_id' => (int) Settings::get('serial_default_paper_id', 0),
                'serial_public_verify' => (bool) Settings::get('serial_public_verify', true), 'serial_qr_ecc' => (string) Settings::get('serial_qr_ecc', 'M')],
            'storage' => $this->storageSize()]);
    }

    private function storageSize(): int
    {
        $dir = BASE_PATH . '/storage/serial/batches';
        $n = 0;
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $n += $f->getSize();
            }
        }
        return $n;
    }

    public function settingsSave(): void
    {
        $base = trim(Request::string('serial_verify_base_url'));
        if ($base !== '' && !preg_match('#^https?://[^\s<>"]+$#i', $base)) {
            $this->fail(t('sr.bad_url'), 'serial/settings');
        }
        Settings::set('serial_verify_base_url', rtrim($base, '/'), 'serial', 'string');
        Settings::set('serial_sheets_per_file', (string) max(1, min(500, Request::int('serial_sheets_per_file', 50))), 'serial', 'int');
        Settings::set('serial_tick_seconds', (string) max(1, min(10, Request::int('serial_tick_seconds', 4))), 'serial', 'int');
        Settings::set('serial_max_quantity', (string) max(100, min(1000000, Request::int('serial_max_quantity', 100000))), 'serial', 'int');
        Settings::set('serial_individual_max', (string) max(10, min(20000, Request::int('serial_individual_max', 2000))), 'serial', 'int');
        Settings::set('serial_default_paper_id', (string) Request::int('serial_default_paper_id'), 'serial', 'int');
        Settings::set('serial_public_verify', Request::string('serial_public_verify') === '1' ? '1' : '0', 'serial', 'bool');
        Settings::set('serial_qr_ecc', in_array(Request::string('serial_qr_ecc'), SerialTemplates::ECC, true) ? Request::string('serial_qr_ecc') : 'M', 'serial', 'string');
        AuditLog::log('update', 'serial', null, null, 'Paramètres de numérotation modifiés');
        Session::flash('success', t('sr.saved'));
        $this->redirect('serial/settings');
    }

    /** Supprime les fichiers PDF des lots terminés depuis N jours (les numéros restent ; régénérables à l'identique). */
    public function settingsPurge(): void
    {
        $days = max(7, Request::int('days', 90));
        $n = 0;
        foreach ($this->db->fetchAll("SELECT id FROM serial_production_batches WHERE status IN ('completed','cancelled') AND COALESCE(completed_at, cancelled_at, created_at) < (NOW() - INTERVAL ? DAY)", [$days]) as $r) {
            SerialProduction::purgeFiles((int) $r['id']);
            $this->db->query("UPDATE serial_production_batches SET files = NULL, validated = 0, validation = JSON_OBJECT('ok', false, 'errors', JSON_ARRAY('Fichiers purgés : régénérez le lot pour les retrouver (mêmes numéros).')) WHERE id = ? AND status = 'completed'", [$r['id']]);
            $n++;
        }
        AuditLog::log('delete', 'serial', null, null, 'Fichiers de production purgés : ' . $n . ' lot(s)');
        Session::flash('success', sprintf(t('sr.purged'), $n));
        $this->redirect('serial/settings');
    }
}
