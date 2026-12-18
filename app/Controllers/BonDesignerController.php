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
use App\Core\Uploader;
use App\Services\BonDesigner\BonAssets;
use App\Services\BonDesigner\BonCompany;
use App\Services\BonDesigner\BonGenerator;
use App\Services\BonDesigner\BonPresets;
use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\BonSeriesService;
use App\Services\BonDesigner\BonTemplateService;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * BON DESIGNER PRO : bons A5 en deux pages (original société + duplicata client), concepteur visuel,
 * séries de numérotation, génération par lots, impression et historique.
 */
final class BonDesignerController extends Controller
{
    public const STATUS_BADGE = ['generated' => 'primary', 'printed' => 'success', 'cancelled' => 'secondary'];

    private function crumbs(string $label): array
    {
        return [['Bon Designer', url('bon-designer')], [$label, null]];
    }

    /* ================================================================== Tableau de bord */

    public function dashboard(): void
    {
        BonTemplateService::ensureStarter();
        $this->view('bon_designer/dashboard', [
            'title' => t('bd.title'),
            'breadcrumbs' => [['Bon Designer', null]],
            'stats' => $this->db->fetch("SELECT
                (SELECT COUNT(*) FROM bon_templates WHERE is_archived = 0) AS templates,
                (SELECT COUNT(*) FROM bon_numbering_series WHERE is_active = 1) AS series,
                (SELECT COUNT(*) FROM bon_generated_documents) AS documents,
                (SELECT COUNT(*) FROM bon_generated_documents WHERE status = 'generated') AS unprinted,
                (SELECT COALESCE(SUM(pages), 0) FROM bon_print_history) AS printed_pages"),
            'series' => BonSeriesService::list(true),
            'templates' => array_slice(BonTemplateService::list(), 0, 6),
            'logs' => $this->db->fetchAll('SELECT l.id, l.kind, l.first_number, l.last_number, l.documents, l.pages, l.template_name, l.created_at, u.full_name
                FROM bon_generation_logs l LEFT JOIN users u ON u.id = l.created_by ORDER BY l.id DESC LIMIT 8'),
            'company' => BonCompany::profile(),
        ]);
    }

    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^bon-designer(/[a-z0-9/_-]*)?$#', $back) ? $back : 'bon-designer');
    }

    /* ================================================================== Profil société */

    public function company(): void
    {
        $this->view('bon_designer/company', ['title' => t('bd.company'), 'breadcrumbs' => $this->crumbs(t('bd.company')), 'company' => BonCompany::profile()]);
    }

    public function companySave(): void
    {
        $old = BonCompany::profile();
        $limits = ['name' => 150, 'name_ar' => 150, 'activity' => 150, 'activity_ar' => 150, 'address' => 255, 'address_ar' => 255, 'city' => 80,
            'phone' => 40, 'phone2' => 40, 'whatsapp' => 40, 'email' => 150, 'website' => 150, 'ice' => 30, 'if' => 30, 'rc' => 30, 'patente' => 30, 'slogan' => 150];
        $vals = [];
        foreach ($limits as $k => $max) {
            $vals[$k] = mb_substr(trim(Request::string($k)), 0, $max);
        }
        if ($vals['name'] === '') {
            $this->fail(t('bd.company_name_required'), 'bon-designer/company');
        }
        if ($vals['email'] !== '' && !filter_var($vals['email'], FILTER_VALIDATE_EMAIL)) {
            $this->fail(t('bd.invalid_email'), 'bon-designer/company');
        }
        if ($vals['ice'] !== '' && !preg_match('/^\d{15}$/', $vals['ice'])) {
            $this->fail(t('bd.invalid_ice'), 'bon-designer/company');
        }
        foreach (['brand' => '#1f3a93', 'brand2' => '#f39c12'] as $k => $def) {
            $c = strtolower(Request::string($k));
            $vals[$k] = preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : $def;
        }
        try {
            if (!empty($_FILES['logo']['name'])) {
                $path = Uploader::publicImage('logo', 'branding', 2048, 1200);
                $prev = (string) Settings::get('business_logo', '');
                Settings::set('business_logo', $path, 'business', 'string');
                if ($prev !== '' && $prev !== $path) {
                    Uploader::deletePublic($prev);
                }
            } elseif (Request::string('remove_logo') === '1') {
                Uploader::deletePublic((string) Settings::get('business_logo', ''));
                Settings::set('business_logo', '', 'business', 'string');
            }
        } catch (\Throwable $e) {
            $this->fail($e instanceof \DomainException || $e instanceof \RuntimeException ? $e->getMessage() : t('bd.logo_error'), 'bon-designer/company');
        }
        foreach (BonCompany::KEYS as $k => $setting) {
            Settings::set($setting, $vals[$k], 'business', 'string');
        }
        AuditLog::log('update', 'bon_designer', 'company', null, 'Profil société des bons modifié', $old, $vals);
        Session::flash('success', t('bd.company_saved'));
        $this->redirect('bon-designer/company');
    }

    /* ================================================================== Modèles */

    public function templates(): void
    {
        BonTemplateService::ensureStarter();
        $archived = Request::string('archived') === '1';
        $this->view('bon_designer/templates', [
            'title' => t('bd.library'), 'breadcrumbs' => $this->crumbs(t('bd.library')),
            'presets' => BonPresets::list(), 'templates' => BonTemplateService::list($archived), 'archived' => $archived,
        ]);
    }

    public function templateCreate(): void
    {
        try {
            $id = BonTemplateService::createFromPreset(Request::string('preset', 'commande'), Request::string('name') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/templates');
        }
        AuditLog::log('create', 'bon_designer', 'bon_template', $id, 'Modèle de bon créé');
        $this->redirect('bon-designer/templates/' . $id);
    }

    public function designer(int $id): void
    {
        $tpl = BonTemplateService::load($id);
        if (!$tpl) {
            $this->fail(t('bd.template_not_found'), 'bon-designer/templates');
        }
        $company = BonCompany::profile();
        unset($company['logo_path']);
        $issues = BonTemplateService::check($tpl);
        $this->view('bon_designer/designer', [
            'title' => $tpl['name'], 'breadcrumbs' => $this->crumbs(t('bd.designer')),
            'tpl' => $tpl, 'company' => $company, 'issues' => $issues,
            'presets' => BonPresets::list(),
            'boot' => [
                'template' => $tpl, 'company' => $company,
                'logo' => $company['logo'] !== '' ? asset($company['logo']) : '',
                'fonts' => asset('fonts/bon/'),
                'urls' => ['save' => url('bon-designer/templates/' . $id), 'preview' => url('bon-designer/templates/' . $id . '/preview'),
                    'check' => url('bon-designer/templates/' . $id . '/check'), 'asset' => url('bon-designer/assets'), 'assetShow' => url('bon-designer/asset'),
                    'duplicate' => url('bon-designer/templates/' . $id . '/duplicate'), 'library' => url('bon-designer/templates')],
                'types' => ['element' => BonTemplateService::ELEMENT_TYPES, 'field' => BonTemplateService::FIELD_TYPES, 'column' => BonTemplateService::COLUMN_TYPES],
                'lineCatalog' => BonPresets::LINE_CATALOG,
                'presets' => BonPresets::list(),
                'sampleNumber' => ($ser = BonSeriesService::list(true)) ? BonSeriesService::format($ser[0], (int) $ser[0]['next_number']) : 'BC-0001',
                'issues' => $issues,
                'i18n' => Lang::prefixed('bd.js.'),
                'locale' => Lang::locale(),
            ],
            'scripts' => [asset('js/bon-designer.js')],
        ]);
    }

    /** Charge le JSON envoyé par le concepteur. */
    private function postedTemplate(): array
    {
        $raw = (string) Request::post('template', '');
        if ($raw === '' && str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
            $raw = json_encode(Request::json()['template'] ?? []);
        }
        if (strlen($raw) > 3_000_000) {
            throw new \DomainException(t('bd.too_large'));
        }
        $in = json_decode($raw, true);
        if (!is_array($in)) {
            throw new \DomainException(t('bd.invalid_json'));
        }
        return $in;
    }

    public function templateSave(int $id): void
    {
        if (!BonTemplateService::load($id)) {
            $this->json(['success' => false, 'message' => t('bd.template_not_found')], 404);
        }
        try {
            $version = Request::int('version') ?: null;
            BonTemplateService::save($id, $this->postedTemplate(), $version);
            $tpl = BonTemplateService::load($id);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        AuditLog::log('update', 'bon_designer', 'bon_template', $id, 'Modèle « ' . $tpl['name'] . ' » enregistré (v' . $tpl['version'] . ')');
        $this->json(['success' => true, 'version' => $tpl['version'], 'issues' => BonTemplateService::check($tpl), 'message' => t('bd.saved')]);
    }

    public function templateCheck(int $id): void
    {
        try {
            $tpl = BonTemplateService::normalize($this->postedTemplate());
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'issues' => BonTemplateService::check($tpl)]);
    }

    /** Aperçu PDF du modèle en cours d'édition (non enregistré) : deux pages A5, numéro d'exemple. */
    public function templatePreview(int $id): void
    {
        try {
            $tpl = BonTemplateService::normalize($this->postedTemplate());
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $tpl['_cache'] = 'preview';
        $series = BonSeriesService::list(true);
        $number = $series ? BonSeriesService::format($series[0], (int) $series[0]['next_number']) : 'BC-0001';
        $sample = Request::string('sample') === '1' ? self::sampleData($tpl) : null;
        $pdf = new PdfWriter($tpl['name']);
        $r = new BonRenderer($pdf);
        $company = BonCompany::profile();
        foreach ([0, 1] as $pi) {
            $pdf->addPage(BonRenderer::wPt(), BonRenderer::hPt(), $r->pageContent($tpl, $pi, ['company' => $company, 'number' => $number, 'page' => $pi + 1, 'pages' => 2,
                'sheet' => $pi + 1, 'sheets' => 2, 'date' => date('d/m/Y'), 'title' => $tpl['name'], 'data' => $sample]));
        }
        $this->pdfResponse($pdf->output(), 'apercu-' . $tpl['doc_type'] . '.pdf', Request::string('dl') === '1');
    }

    /** Données d'exemple réalistes pour l'aperçu « rempli ». */
    private static function sampleData(array $tpl): array
    {
        $d = ['fields' => [], 'customer' => [], 'shipping' => [], 'payment' => [], 'items' => [], 'discount' => 0, 'tax_rate' => 20];
        $samples = ['name' => 'Société Atlas Média', 'company' => 'Atlas Média SARL', 'phone' => '0661 23 45 67', 'address' => '45 bd Zerktouni, Casablanca', 'city' => 'Casablanca',
            'ice' => '001525874000045', 'email' => 'contact@atlas.ma', 'contact' => 'M. Alaoui', 'mode' => 'Virement', 'deposit' => '500,00 DH', 'due' => date('d/m/Y', strtotime('+7 days')),
            'carrier' => 'Livraison interne', 'date' => date('d/m/Y', strtotime('+3 days'))];
        foreach ($tpl['fields'] as $k => $f) {
            if (in_array($f['type'], ['customer', 'shipping', 'payment'], true)) {
                foreach ($f['lines'] as $l) {
                    $d[$f['type']][$l['key']] = $samples[$l['key']] ?? $l['label'];
                }
            } elseif ($f['type'] === 'date') {
                $d['fields'][$k] = date('Y-m-d');
            } elseif ($f['type'] === 'dropdown') {
                $d['fields'][$k] = $f['options'][0] ?? '';
            } elseif ($f['type'] === 'checkbox') {
                $d['fields'][$k] = '1';
            } elseif ($f['type'] === 'number') {
                $d['fields'][$k] = '3';
            } elseif (in_array($f['type'], ['text', 'free_text'], true)) {
                $d['fields'][$k] = $f['default'] !== '' ? $f['default'] : ($f['type'] === 'free_text' ? 'Livraison au bureau du client, emballage soigné.' : 'REF-2026-118');
            }
        }
        $d['items'] = [
            ['code' => 'CV-350', 'designation' => 'Cartes de visite 350 g, pelliculage mat', 'qty' => 500, 'unit_price' => 0.8],
            ['code' => 'FLY-A5', 'designation' => 'Flyers A5 recto-verso / مطويات', 'qty' => 1000, 'unit_price' => 0.45],
            ['code' => 'BCH-3M', 'designation' => 'Bâche 3 × 1 m avec œillets', 'qty' => 2, 'unit_price' => 240],
        ];
        $d['deposit'] = 500;
        return $d;
    }

    public function templateDuplicate(int $id): void
    {
        try {
            $new = BonTemplateService::duplicate($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/templates');
        }
        AuditLog::log('create', 'bon_designer', 'bon_template', $new, 'Modèle dupliqué depuis #' . $id);
        Session::flash('success', t('bd.duplicated'));
        $this->redirect('bon-designer/templates/' . $new);
    }

    public function templateArchive(int $id): void
    {
        BonTemplateService::archive($id, true);
        Session::flash('success', t('bd.archived'));
        $this->redirect('bon-designer/templates');
    }

    public function templateRestore(int $id): void
    {
        BonTemplateService::archive($id, false);
        Session::flash('success', t('bd.restored'));
        $this->redirect('bon-designer/templates');
    }

    public function templateDelete(int $id): void
    {
        try {
            BonTemplateService::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/templates');
        }
        AuditLog::log('delete', 'bon_designer', 'bon_template', $id, 'Modèle de bon supprimé');
        Session::flash('success', t('bd.deleted'));
        $this->redirect('bon-designer/templates');
    }

    public function templateExport(int $id): void
    {
        try {
            $data = BonTemplateService::export($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/templates');
        }
        $name = preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $data['template']['name'] ?? 'modele') ?: 'modele'));
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="bon-' . trim($name, '-') . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    public function templateImport(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->fail(t('bd.choose_json'), 'bon-designer/templates');
        }
        if ((int) $f['size'] > 3_000_000) {
            $this->fail(t('bd.too_large'), 'bon-designer/templates');
        }
        try {
            $id = BonTemplateService::import((string) file_get_contents($f['tmp_name']));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/templates');
        }
        AuditLog::log('create', 'bon_designer', 'bon_template', $id, 'Modèle importé');
        Session::flash('success', t('bd.imported'));
        $this->redirect('bon-designer/templates/' . $id);
    }

    /* ================================================================== Images du concepteur */

    public function assetUpload(): void
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->json(['success' => false, 'message' => t('bd.choose_image')], 422);
        }
        try {
            $src = BonAssets::store($f['tmp_name'], (int) $f['size']);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        [$w, $h] = getimagesize((string) BonAssets::path($src)) ?: [0, 0];
        $this->json(['success' => true, 'src' => $src, 'url' => url('bon-designer/asset', ['f' => substr($src, 6)]), 'px' => [$w, $h]]);
    }

    public function assetShow(): void
    {
        $path = BonAssets::path('asset:' . Request::string('f'));
        if (!$path) {
            http_response_code(404);
            exit;
        }
        $mime = (string) (getimagesize($path)['mime'] ?? 'application/octet-stream');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }

    /* ================================================================== Numérotation */

    public function series(): void
    {
        $this->view('bon_designer/series', [
            'title' => t('bd.numbering'), 'breadcrumbs' => $this->crumbs(t('bd.numbering')),
            'series' => BonSeriesService::list(), 'templates' => BonTemplateService::list(),
            'edit' => Request::int('edit') ? BonSeriesService::get(Request::int('edit')) : null,
        ]);
    }

    private function seriesInput(): array
    {
        return ['name' => Request::string('name'), 'prefix' => Request::string('prefix'), 'suffix' => Request::string('suffix'), 'digits' => Request::int('digits', 4),
            'next_number' => Request::int('next_number', 1), 'template_id' => Request::int('template_id') ?: null, 'is_active' => Request::string('is_active') === '1' ? 1 : 0];
    }

    public function seriesCreate(): void
    {
        try {
            $id = BonSeriesService::save(null, $this->seriesInput());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/series');
        }
        AuditLog::log('create', 'bon_designer', 'bon_series', $id, 'Série de numérotation créée');
        Session::flash('success', t('bd.series_saved'));
        $this->redirect('bon-designer/series');
    }

    public function seriesUpdate(int $id): void
    {
        try {
            BonSeriesService::save($id, $this->seriesInput());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/series', ['edit' => $id]);
        }
        AuditLog::log('update', 'bon_designer', 'bon_series', $id, 'Série de numérotation modifiée');
        Session::flash('success', t('bd.series_saved'));
        $this->redirect('bon-designer/series');
    }

    public function seriesDelete(int $id): void
    {
        try {
            BonSeriesService::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/series');
        }
        AuditLog::log('delete', 'bon_designer', 'bon_series', $id, 'Série de numérotation supprimée');
        Session::flash('success', t('bd.deleted'));
        $this->redirect('bon-designer/series');
    }

    public function seriesPreview(int $id): void
    {
        try {
            $start = Request::int('start') ?: null;
            $this->json(['success' => true] + BonSeriesService::preview($id, $start, max(1, min(BonGenerator::maxBatch(), Request::int('count', 1)))));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /* ================================================================== Génération par lots */

    public function batch(): void
    {
        BonTemplateService::ensureStarter();
        $this->view('bon_designer/batch', [
            'title' => t('bd.batch'), 'breadcrumbs' => $this->crumbs(t('bd.batch')),
            'series' => BonSeriesService::list(true), 'templates' => BonTemplateService::list(), 'max' => BonGenerator::maxBatch(),
            'defaultMode' => (string) Settings::get('bon_default_print_mode', 'both'),
        ]);
    }

    public function batchRun(): void
    {
        $count = Request::int('count');
        $start = Request::int('start') ?: null;
        $end = Request::int('end');
        if ($start && $end && $end >= $start) {
            $count = $end - $start + 1;
        }
        try {
            $logId = BonGenerator::batch(Request::int('series_id'), Request::int('template_id'), $start, $count, ['note' => Request::string('note')]);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/batch');
        }
        $log = $this->db->fetch('SELECT * FROM bon_generation_logs WHERE id = ?', [$logId]);
        AuditLog::log('create', 'bon_designer', 'bon_generation', $logId, 'Lot généré : ' . $log['first_number'] . ' → ' . $log['last_number'] . ' (' . $log['documents'] . ' bons, ' . $log['pages'] . ' pages A5)');
        Session::flash('success', t('bd.batch_done', ['n' => $log['documents'], 'pages' => $log['pages'], 'first' => $log['first_number'], 'last' => $log['last_number']]));
        $this->redirect('bon-designer/generations/' . $logId);
    }

    public function generation(int $id): void
    {
        $log = $this->db->fetch('SELECT l.*, s.name AS series_name, u.full_name FROM bon_generation_logs l JOIN bon_numbering_series s ON s.id = l.series_id
            LEFT JOIN users u ON u.id = l.created_by WHERE l.id = ?', [$id]);
        if (!$log) {
            $this->fail(t('bd.not_found'), 'bon-designer/documents');
        }
        unset($log['snapshot']);
        $this->view('bon_designer/generation', [
            'title' => $log['first_number'] . ' → ' . $log['last_number'], 'breadcrumbs' => $this->crumbs(t('bd.export')),
            'log' => $log, 'defaultMode' => (string) Settings::get('bon_default_print_mode', 'both'),
            'cancelled' => (int) $this->db->fetchColumn("SELECT COUNT(*) FROM bon_generated_documents WHERE log_id = ? AND status = 'cancelled'", [$id]),
            'prints' => $this->db->fetchAll('SELECT h.*, u.full_name FROM bon_print_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.log_id = ? ORDER BY h.id DESC LIMIT 20', [$id]),
        ]);
    }

    /* ================================================================== Bon rempli */

    public function fill(): void
    {
        BonTemplateService::ensureStarter();
        $templates = BonTemplateService::list();
        $tid = Request::int('template') ?: (int) ($templates[0]['id'] ?? 0);
        $tpl = $tid ? BonTemplateService::load($tid) : null;
        $prefill = null;
        $type = Request::string('source');
        $sid = Request::int('source_id');
        if ($type !== '' && $sid) {
            try {
                $prefill = BonGenerator::importSource($type, $sid);
            } catch (\DomainException $e) {
                Session::flash('warning', $e->getMessage());
            }
        }
        $this->view('bon_designer/fill', [
            'title' => t('bd.fill'), 'breadcrumbs' => $this->crumbs(t('bd.fill')),
            'templates' => $templates, 'tpl' => $tpl, 'series' => BonSeriesService::list(true), 'prefill' => $prefill,
            'quotations' => $this->db->fetchAll("SELECT q.id, q.number, c.full_name FROM quotations q LEFT JOIN customers c ON c.id = q.customer_id ORDER BY q.id DESC LIMIT 100"),
            'orders' => $this->db->fetchAll('SELECT o.id, o.number, c.full_name FROM sales_orders o LEFT JOIN customers c ON c.id = o.customer_id ORDER BY o.id DESC LIMIT 100'),
            'table' => $tpl ? self::tableOf($tpl) : null,
        ]);
    }

    public static function tableOf(array $tpl): ?array
    {
        foreach ($tpl['pages'][0]['elements'] as $e) {
            if ($e['type'] === 'table') {
                return $e['props'];
            }
        }
        return null;
    }

    private function filledInput(): array
    {
        return ['fields' => (array) Request::post('fields', []), 'customer' => (array) Request::post('customer', []), 'shipping' => (array) Request::post('shipping', []),
            'payment' => (array) Request::post('payment', []), 'items' => (array) Request::post('items', []), 'discount' => Request::string('discount'),
            'tax_rate' => Request::string('tax_rate'), 'deposit' => Request::string('deposit'), 'customer_id' => Request::int('customer_id')];
    }

    public function fillSave(): void
    {
        $tid = Request::int('template_id');
        $source = Request::string('source_type');
        try {
            $docId = BonGenerator::single(Request::int('series_id'), $tid, $this->filledInput(),
                in_array($source, ['quotation', 'sales_order'], true) ? $source : null, Request::int('source_id') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/fill', ['template' => $tid]);
        }
        $number = (string) $this->db->fetchColumn('SELECT number FROM bon_generated_documents WHERE id = ?', [$docId]);
        AuditLog::log('create', 'bon_designer', 'bon_document', $docId, 'Bon ' . $number . ' rempli et numéroté');
        Session::flash('success', t('bd.fill_done', ['number' => $number]));
        $this->redirect('bon-designer/documents/' . $docId);
    }

    /* ================================================================== Documents */

    public function documents(): void
    {
        $q = Request::string('q');
        $status = Request::string('status');
        $seriesId = Request::int('series');
        $w = ['1 = 1'];
        $prm = [];
        if ($q !== '') {
            $w[] = '(d.number LIKE :q1 OR c.full_name LIKE :q2 OR d.data LIKE :q3)';
            $prm += ['q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%"];
        }
        if (isset(self::STATUS_BADGE[$status])) {
            $w[] = 'd.status = :st';
            $prm['st'] = $status;
        }
        if ($seriesId) {
            $w[] = 'd.series_id = :se';
            $prm['se'] = $seriesId;
        }
        $from = 'FROM bon_generated_documents d JOIN bon_numbering_series s ON s.id = d.series_id LEFT JOIN customers c ON c.id = d.customer_id
            LEFT JOIN bon_templates t ON t.id = d.template_id WHERE ' . implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $from, $prm));
        $this->view('bon_designer/documents', [
            'title' => t('bd.documents'), 'breadcrumbs' => $this->crumbs(t('bd.documents')), 'p' => $pg, 'q' => $q, 'status' => $status, 'seriesId' => $seriesId,
            'rows' => $this->db->fetchAll('SELECT d.id, d.number, d.status, d.print_count, d.last_printed_at, d.created_at, d.data IS NOT NULL AS filled, d.log_id,
                s.name AS series_name, c.full_name, t.name AS template_name ' . $from . " ORDER BY d.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'series' => BonSeriesService::list(), 'defaultMode' => (string) Settings::get('bon_default_print_mode', 'both'),
        ]);
    }

    public function document(int $id): void
    {
        $d = $this->db->fetch('SELECT d.*, s.name AS series_name, c.full_name, l.snapshot, l.first_number, l.last_number, u.full_name AS creator
            FROM bon_generated_documents d JOIN bon_numbering_series s ON s.id = d.series_id JOIN bon_generation_logs l ON l.id = d.log_id
            LEFT JOIN customers c ON c.id = d.customer_id LEFT JOIN users u ON u.id = l.created_by WHERE d.id = ?', [$id]);
        if (!$d) {
            $this->fail(t('bd.not_found'), 'bon-designer/documents');
        }
        $snap = json_decode((string) $d['snapshot'], true) ?: [];
        unset($d['snapshot']);
        $tpl = $snap['template'] ?? null;
        $this->view('bon_designer/document', [
            'title' => $d['number'], 'breadcrumbs' => $this->crumbs($d['number']), 'd' => $d, 'tpl' => $tpl,
            'data' => $d['data'] ? (json_decode((string) $d['data'], true) ?: []) : null,
            'pages' => $this->db->fetchAll('SELECT * FROM bon_generated_pages WHERE document_id = ? ORDER BY page_no', [$id]),
            'prints' => $this->db->fetchAll("SELECT h.*, u.full_name FROM bon_print_history h LEFT JOIN users u ON u.id = h.user_id
                WHERE h.series_id = ? AND ? BETWEEN h.first_number AND h.last_number ORDER BY h.id DESC LIMIT 20", [$d['series_id'], $d['number']]),
            'table' => $tpl ? self::tableOf($tpl) : null,
            'defaultMode' => (string) Settings::get('bon_default_print_mode', 'both'),
        ]);
    }

    public function documentCancel(int $id): void
    {
        try {
            BonGenerator::cancel($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/documents/' . $id);
        }
        Session::flash('success', t('bd.cancelled'));
        $this->redirect('bon-designer/documents/' . $id);
    }

    public function documentUpdate(int $id): void
    {
        try {
            BonGenerator::updateData($id, $this->filledInput());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/documents/' . $id);
        }
        Session::flash('success', t('bd.saved'));
        $this->redirect('bon-designer/documents/' . $id);
    }

    /* ================================================================== Impression */

    /**
     * PDF d'impression. Sélection : log=ID | ids[]=… | series=ID&from=&to=. Mode : both (défaut) | original | duplicate.
     * Imposition A4 2-poses uniquement si impose=a4_2up est demandé explicitement.
     */
    public function print(): void
    {
        $sel = ['log' => Request::int('log'), 'ids' => (array) Request::input('ids', []), 'series' => Request::int('series'),
            'from' => Request::int('from'), 'to' => Request::int('to')];
        $mode = Request::string('mode', (string) Settings::get('bon_default_print_mode', 'both'));
        $mode = in_array($mode, BonGenerator::MODES, true) ? $mode : 'both';
        $impose = Request::string('impose') === 'a4_2up' ? 'a4_2up' : 'none';
        $scope = $sel['log'] ? 'batch' : ($sel['ids'] ? (count($sel['ids']) === 1 ? 'document' : 'selection') : 'series');
        $docs = BonGenerator::select($sel);
        if (count($docs) > BonGenerator::maxBatch()) {
            $this->fail(t('bd.too_many', ['max' => BonGenerator::maxBatch()]), 'bon-designer/documents');
        }
        try {
            [$bytes, $pages] = BonGenerator::pdf($docs, $mode, $impose, 'Bons ' . ($docs[0]['number'] ?? ''));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'bon-designer/documents');
        }
        $download = Request::string('dl') === '1';
        BonGenerator::recordPrint($docs, $scope, $mode, $impose, $pages, $download ? 'pdf' : 'print');
        $first = $docs[0]['number'];
        $last = $docs[count($docs) - 1]['number'];
        $name = 'bons-' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $first . ($first !== $last ? '_' . $last : '')) . ($mode !== 'both' ? '-' . $mode : '') . ($impose !== 'none' ? '-a4' : '') . '.pdf';
        $this->pdfResponse($bytes, $name, $download);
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

    /* ================================================================== Historique & paramètres */

    public function history(): void
    {
        $tab = Request::string('tab') === 'generations' ? 'generations' : 'prints';
        if ($tab === 'prints') {
            $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) FROM bon_print_history'));
            $rows = $this->db->fetchAll("SELECT h.*, u.full_name, s.name AS series_name FROM bon_print_history h LEFT JOIN users u ON u.id = h.user_id
                LEFT JOIN bon_numbering_series s ON s.id = h.series_id ORDER BY h.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}");
        } else {
            $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) FROM bon_generation_logs'));
            $rows = $this->db->fetchAll("SELECT l.id, l.kind, l.first_number, l.last_number, l.documents, l.pages, l.template_name, l.template_version, l.duration_ms, l.created_at,
                u.full_name, s.name AS series_name FROM bon_generation_logs l LEFT JOIN users u ON u.id = l.created_by LEFT JOIN bon_numbering_series s ON s.id = l.series_id
                ORDER BY l.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}");
        }
        $this->view('bon_designer/history', ['title' => t('bd.history'), 'breadcrumbs' => $this->crumbs(t('bd.history')), 'tab' => $tab, 'rows' => $rows, 'p' => $pg]);
    }

    public function settings(): void
    {
        $this->view('bon_designer/settings', ['title' => t('bd.settings'), 'breadcrumbs' => $this->crumbs(t('bd.settings')),
            'mode' => (string) Settings::get('bon_default_print_mode', 'both'), 'max' => BonGenerator::maxBatch(), 'safe' => (float) Settings::get('bon_safe_margin', 5)]);
    }

    public function settingsSave(): void
    {
        $mode = Request::string('mode');
        Settings::set('bon_default_print_mode', in_array($mode, BonGenerator::MODES, true) ? $mode : 'both', 'bon_designer', 'string');
        Settings::set('bon_max_batch', (string) max(1, min(10000, Request::int('max', 2000))), 'bon_designer', 'string');
        Settings::set('bon_safe_margin', (string) max(0, min(20, Request::decimal('safe', 5))), 'bon_designer', 'string');
        AuditLog::log('update', 'bon_designer', 'settings', null, 'Paramètres Bon Designer modifiés');
        Session::flash('success', t('bd.saved'));
        $this->redirect('bon-designer/settings');
    }
}
