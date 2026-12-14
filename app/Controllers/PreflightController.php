<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Lang;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Uploader;
use App\Core\View;
use App\Services\DocumentRenderer;
use App\Services\Preflight\PreflightService;

/**
 * Smart File Preflight : liste + dépôt, espace d'inspection, corrections, décision, rapport, profils.
 */
final class PreflightController extends Controller
{
    public const RESULT_BADGE = ['pass' => 'success', 'warning' => 'warning', 'fail' => 'danger'];
    public const STATUS_BADGE = ['inspected' => 'primary', 'approved' => 'success', 'rejected' => 'danger', 'correction_requested' => 'warning', 'cancelled' => 'secondary'];

    /* ================================================================== Liste + nouveau contrôle */

    public function index(): void
    {
        $status = Request::string('status');
        $result = Request::string('result');
        $q = Request::string('q');
        $w = ['1 = 1'];
        $prm = [];
        if (isset(self::STATUS_BADGE[$status])) { $w[] = 'j.status = :s'; $prm['s'] = $status; }
        if (isset(self::RESULT_BADGE[$result])) { $w[] = 'r.status = :r'; $prm['r'] = $result; }
        if ($q !== '') {
            $w[] = '(j.number LIKE :q1 OR j.title LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4 OR po.number LIKE :q5 OR r.original_name LIKE :q6)';
            for ($i = 1; $i <= 6; $i++) {
                $prm['q' . $i] = "%{$q}%";
            }
        }
        $from = 'FROM preflight_jobs j JOIN preflight_profiles p ON p.id = j.profile_id LEFT JOIN preflight_results r ON r.id = j.current_result_id
            LEFT JOIN customers c ON c.id = j.customer_id LEFT JOIN production_orders po ON po.id = j.production_order_id
            LEFT JOIN quotations qu ON qu.id = j.quotation_id WHERE ' . implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $from, $prm));
        $prefill = ['customer_id' => null, 'quotation_id' => null, 'production_order_id' => null, 'profile_id' => null, 'expected_w_mm' => null, 'expected_h_mm' => null, 'title' => ''];
        $customerLabel = '';
        try {
            $po = Request::int('production');
            $qu = Request::int('quotation');
            if ($po || $qu) {
                $prefill = PreflightService::defaults($po ?: null, $qu ?: null);
            }
        } catch (\DomainException $e) {
            Session::flash('warning', $e->getMessage());
        }
        if ($prefill['customer_id']) {
            $c = $this->db->fetch('SELECT full_name, company_name FROM customers WHERE id = ?', [$prefill['customer_id']]);
            $customerLabel = $c ? trim($c['full_name'] . ($c['company_name'] ? ' — ' . $c['company_name'] : '')) : '';
        }
        $this->view('preflight/index', [
            'title' => t('pf.title'), 'status' => $status, 'result' => $result, 'q' => $q, 'p' => $pg,
            'rows' => $this->db->fetchAll('SELECT j.*, p.name AS profile_name, r.original_name, r.file_type, r.version, r.score, r.status AS result_status,
                r.errors_count, r.warnings_count, c.full_name, c.company_name, po.number AS po_number, qu.number AS q_number ' . $from
                . " ORDER BY j.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'counts' => array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM preflight_jobs GROUP BY status'), 'n', 'status'),
            'resultCounts' => array_column($this->db->fetchAll("SELECT r.status, COUNT(*) AS n FROM preflight_jobs j JOIN preflight_results r ON r.id = j.current_result_id
                WHERE j.status NOT IN ('cancelled') GROUP BY r.status"), 'n', 'status'),
            'profiles' => PreflightService::profiles(), 'prefill' => $prefill, 'customerLabel' => $customerLabel,
            'orders' => $this->db->fetchAll("SELECT po.id, po.number, po.title, po.customer_id FROM production_orders po WHERE po.deleted_at IS NULL
                AND po.status NOT IN ('completed','cancelled') ORDER BY po.id DESC LIMIT 200"),
            'quotations' => $this->db->fetchAll("SELECT id, number, title, customer_id FROM quotations WHERE status NOT IN ('refused','expired') ORDER BY id DESC LIMIT 200"),
            'maxMb' => (int) Settings::get('preflight_max_mb', 100),
            'scripts' => [asset('js/preflight.js')],
            'breadcrumbs' => [['Production', null], [t('pf.title'), null]],
        ]);
    }

    /** Dépôt d'un fichier (XHR avec progression, ou formulaire classique). */
    public function store(): void
    {
        try {
            $file = $this->uploaded('file');
            $id = PreflightService::createJob($_POST, $file['tmp_name'], (string) $file['name']);
        } catch (\DomainException | \RuntimeException $e) {
            $this->respondError($e->getMessage(), 'preflight');
        }
        $this->respondOk('preflight/' . $id);
    }

    /** Contrôle d'un fichier déjà joint à un ordre de production. */
    public function fromProductionFile(int $id): void
    {
        try {
            $job = PreflightService::createFromProductionFile($id, ['profile_id' => Request::int('profile_id') ?: null]);
        } catch (\DomainException | \RuntimeException $e) {
            Session::flash('danger', $e->getMessage());
            $this->back('preflight');
        }
        $this->redirect('preflight/' . $job);
    }

    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^preflight(/[a-z0-9/_-]*)?$#', $back) ? $back : 'preflight');
    }

    /* ================================================================== Espace d'inspection */

    public function show(int $id): void
    {
        $job = $this->job($id);
        $resultId = Request::int('v') ?: (int) $job['current_result_id'];
        $r = PreflightService::result($resultId);
        if ((int) $r['job_id'] !== $id) {
            $this->fail(t('pf.err.not_found'), 'preflight/' . $id);
        }
        $analysis = json_decode((string) $r['analysis'], true) ?: [];
        $profile = json_decode((string) $r['profile_snapshot'], true) ?: [];
        $isCurrent = (int) $r['id'] === (int) $job['current_result_id'];
        $orderBlocked = $job['production_order_id'] ? PreflightService::blockingJobs((int) $job['production_order_id']) : [];
        $this->view('preflight/show', [
            'title' => $job['number'] . ' — ' . t('pf.title'), 'job' => $job, 'r' => $r, 'analysis' => $analysis, 'profile' => $profile,
            'isCurrent' => $isCurrent, 'issues' => PreflightService::issues((int) $r['id']), 'versions' => PreflightService::versions($id),
            'history' => PreflightService::historyRows($id), 'corrections' => PreflightService::corrections($id),
            'profiles' => PreflightService::profiles(), 'blocking' => (bool) array_filter($orderBlocked, static fn($b) => (int) $b['id'] === $id),
            'orders' => $this->db->fetchAll("SELECT id, number, title FROM production_orders WHERE deleted_at IS NULL AND (customer_id = ? OR id = ?) ORDER BY id DESC LIMIT 100",
                [(int) $job['customer_id'], (int) $job['production_order_id']]),
            'quotations' => $job['customer_id'] ? $this->db->fetchAll('SELECT id, number, title FROM quotations WHERE customer_id = ? ORDER BY id DESC LIMIT 100', [(int) $job['customer_id']]) : [],
            'customer' => $job['customer_id'] ? $this->db->fetch('SELECT id, full_name, company_name, phone, whatsapp, email, is_walk_in FROM customers WHERE id = ?', [(int) $job['customer_id']]) : null,
            'maxMb' => (int) round(PreflightService::maxBytes(PreflightService::profile((int) $job['profile_id'])) / 1048576),
            'config' => [
                'fileUrl' => url('preflight/' . $id . '/file/' . $r['id']), 'type' => $r['file_type'], 'thumbUrl' => url('preflight/' . $id . '/thumb/' . $r['id']),
                'needThumb' => $r['preview_path'] === null && in_array($r['file_type'], ['pdf', 'tiff'], true),
                'pages' => array_map(static fn($p) => ['n' => $p['n'], 'media' => $p['media'], 'crop' => $p['crop'], 'trim' => $p['trim'], 'bleed' => $p['bleed'], 'rotate' => $p['rotate']], is_array($analysis['pages'] ?? null) ? $analysis['pages'] : []),
                'raster' => $r['file_type'] !== 'pdf' ? ['w' => $analysis['width'] ?? null, 'h' => $analysis['height'] ?? null, 'w_mm' => $r['width_mm'], 'h_mm' => $r['height_mm']] : null,
                'bleed' => (float) ($profile['bleed_mm'] ?? 0), 'safe' => (float) ($profile['safe_mm'] ?? 0),
                'expected' => $job['expected_w_mm'] ? [(float) $job['expected_w_mm'], (float) $job['expected_h_mm']] : null,
                'pdfjs' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
                'pdfjsWorker' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
                'utif' => 'https://cdn.jsdelivr.net/npm/utif@3.1.0/UTIF.js', 'pako' => 'https://cdn.jsdelivr.net/npm/pako@2.1.0/dist/pako.min.js',
                'i18n' => Lang::prefixed('pf.'),
            ],
            'scripts' => [asset('js/preflight.js')],
            'breadcrumbs' => [['Production', null], [t('pf.title'), 'preflight'], [$job['number'], null]],
        ]);
    }

    /** Fichier d'une version (aperçu inline sécurisé ou téléchargement). */
    public function file(int $id, int $resultId): void
    {
        $r = $this->ownResult($id, $resultId);
        $path = PreflightService::path($r['file_path']);
        if (!is_file($path)) {
            http_response_code(404);
            exit(t('pf.err.file'));
        }
        $this->send($path, $r['mime_type'], $r['original_name'], Request::get('dl') !== null);
    }

    public function thumb(int $id, int $resultId): void
    {
        $r = $this->ownResult($id, $resultId);
        if (Request::isPost()) {
            try {
                PreflightService::savePreview((int) $r['id'], (string) Request::post('image', ''));
            } catch (\DomainException $e) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->json(['success' => true]);
        }
        if (!$r['preview_path'] || !is_file(PreflightService::path($r['preview_path']))) {
            http_response_code(404);
            exit;
        }
        $this->send(PreflightService::path($r['preview_path']), 'image/png', 'apercu.png', false);
    }

    public function replace(int $id): void
    {
        $this->job($id);
        try {
            $file = $this->uploaded('file');
            PreflightService::replaceFile($id, $file['tmp_name'], (string) $file['name']);
        } catch (\DomainException | \RuntimeException $e) {
            $this->respondError($e->getMessage(), 'preflight/' . $id);
        }
        $this->respondOk('preflight/' . $id);
    }

    public function correct(int $id): void
    {
        $this->job($id);
        try {
            $params = [];
            if (Request::string('bleed_mm') !== '') {
                $params['bleed_mm'] = max(0.5, min(50, Request::decimal('bleed_mm')));
            }
            if (Request::int('dpi') > 0) {
                $params['dpi'] = Request::int('dpi');
            }
            $out = PreflightService::correct($id, Request::string('type'), Request::post('confirm') === '1', $params);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/' . $id);
        }
        Session::flash(['done' => 'success', 'unavailable' => 'warning', 'failed' => 'danger'][$out['status']], $out['message']);
        $this->redirect('preflight/' . $id);
    }

    public function decide(int $id): void
    {
        $this->job($id);
        try {
            PreflightService::decide($id, Request::string('action'), Request::string('note'), Request::post('override') === '1');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/' . $id);
        }
        Session::flash('success', t('pf.status.' . PreflightService::job($id)['status']));
        $this->redirect('preflight/' . $id);
    }

    public function update(int $id): void
    {
        $this->job($id);
        try {
            PreflightService::updateJob($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/' . $id);
        }
        Session::flash('success', t('pf.saved'));
        $this->redirect('preflight/' . $id);
    }

    public function reinspect(int $id): void
    {
        $this->job($id);
        try {
            PreflightService::reinspect($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/' . $id);
        }
        Session::flash('success', t('pf.done'));
        $this->redirect('preflight/' . $id);
    }

    public function cancel(int $id): void
    {
        $this->job($id);
        try {
            PreflightService::cancel($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/' . $id);
        }
        $this->redirect('preflight/' . $id);
    }

    /** Rapport d'inspection PDF (dompdf). */
    public function report(int $id): void
    {
        $job = $this->job($id);
        $r = PreflightService::result(Request::int('v') ?: (int) $job['current_result_id']);
        if ((int) $r['job_id'] !== $id) {
            $this->fail(t('pf.err.not_found'), 'preflight/' . $id);
        }
        $thumb = null;
        if ($r['preview_path'] && is_file(PreflightService::path($r['preview_path']))) {
            $thumb = 'data:image/png;base64,' . base64_encode((string) file_get_contents(PreflightService::path($r['preview_path'])));
        } elseif (in_array($r['file_type'], ['png', 'jpg'], true) && $r['file_size'] < 6_000_000) {
            $thumb = 'data:' . $r['mime_type'] . ';base64,' . base64_encode((string) file_get_contents(PreflightService::path($r['file_path'])));
        }
        // dompdf ne met pas en forme l'arabe (liaisons, RTL) : le rapport PDF est toujours en français
        Lang::use('fr');
        $html = View::render('preflight/report', [
            'job' => $job, 'r' => $r, 'analysis' => json_decode((string) $r['analysis'], true) ?: [], 'profile' => json_decode((string) $r['profile_snapshot'], true) ?: [],
            'issues' => PreflightService::issues((int) $r['id']), 'thumb' => $thumb, 'corrections' => PreflightService::corrections($id),
        ], null);
        $pdf = DocumentRenderer::pdfFromHtml($html, 'portrait', 'A4');
        $name = 'Preflight-' . preg_replace('/[^A-Za-z0-9-]/', '-', $job['number']) . '-v' . $r['version'] . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (Request::get('inline') ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }

    /* ================================================================== Profils */

    public function profiles(): void
    {
        $edit = Request::int('edit');
        $this->view('preflight/profiles', [
            'title' => t('pf.profiles'), 'profiles' => PreflightService::profiles(false),
            'edit' => $edit ? $this->db->fetch('SELECT * FROM preflight_profiles WHERE id = ?', [$edit]) : null,
            'new' => Request::get('new') !== null,
            'usage' => array_column($this->db->fetchAll('SELECT profile_id, COUNT(*) AS n FROM preflight_jobs GROUP BY profile_id'), 'n', 'profile_id'),
            'products' => array_column($this->db->fetchAll('SELECT preflight_profile_id, COUNT(*) AS n FROM products WHERE preflight_profile_id IS NOT NULL AND deleted_at IS NULL GROUP BY preflight_profile_id'), 'n', 'preflight_profile_id'),
            'rules' => ['block' => (bool) Settings::get('preflight_block_production', true), 'require' => (bool) Settings::get('preflight_require_for_production', false),
                'max' => (int) Settings::get('preflight_max_mb', 100)],
            'breadcrumbs' => [['Production', null], [t('pf.title'), 'preflight'], [t('pf.profiles'), null]],
        ]);
    }

    public function profileStore(): void
    {
        try {
            PreflightService::saveProfile($_POST, null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/profiles', ['new' => 1]);
        }
        Session::flash('success', t('pf.saved'));
        $this->redirect('preflight/profiles');
    }

    public function profileUpdate(int $id): void
    {
        try {
            PreflightService::saveProfile($_POST, $id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'preflight/profiles', ['edit' => $id]);
        }
        Session::flash('success', t('pf.saved'));
        $this->redirect('preflight/profiles');
    }

    public function rules(): void
    {
        Settings::set('preflight_block_production', Request::post('block') === '1' ? '1' : '0', 'preflight', 'bool');
        Settings::set('preflight_require_for_production', Request::post('require') === '1' ? '1' : '0', 'preflight', 'bool');
        Settings::set('preflight_max_mb', (string) max(1, min(2000, Request::int('max', 100))), 'preflight', 'int');
        \App\Core\AuditLog::log('update', 'preflight', 'settings', null, 'Règles de production preflight modifiées');
        Session::flash('success', t('pf.saved'));
        $this->redirect('preflight/profiles');
    }

    /* ================================================================== Outils */

    private function job(int $id): array
    {
        try {
            return PreflightService::job($id);
        } catch (\DomainException) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => t('pf.err.not_found')], 404);
            }
            $this->fail(t('pf.err.not_found'), 'preflight');
        }
    }

    private function ownResult(int $id, int $resultId): array
    {
        try {
            $r = PreflightService::result($resultId);
        } catch (\DomainException) {
            $r = null;
        }
        if (!$r || (int) $r['job_id'] !== $id) {
            http_response_code(404);
            exit(t('pf.err.file'));
        }
        return $r;
    }

    private function uploaded(string $field): array
    {
        $f = $_FILES[$field] ?? null;
        if (!is_array($f) || is_array($f['error'] ?? null)) {
            throw new \DomainException(t('pf.choose_file'));
        }
        if ((int) $f['error'] !== UPLOAD_ERR_OK) {
            throw new \DomainException(Uploader::errorMessage((int) $f['error']));
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new \DomainException('Fichier invalide.');
        }
        if ((int) $f['size'] > PreflightService::maxBytes()) {
            throw new \DomainException('Le fichier dépasse ' . (int) round(PreflightService::maxBytes() / 1048576) . ' Mo.');
        }
        return $f;
    }

    private function respondOk(string $route): never
    {
        if (Request::isAjax()) {
            $this->json(['success' => true, 'redirect' => url($route)]);
        }
        $this->redirect($route);
    }

    private function respondError(string $message, string $route): never
    {
        if (Request::isAjax()) {
            $this->json(['success' => false, 'message' => $message], 422);
        }
        $this->fail($message, $route);
    }

    private function send(string $path, string $mime, string $name, bool $download): never
    {
        $name = preg_replace('/[\r\n"]/', '_', $name);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        // Un SVG client ne peut jamais exécuter de script, même ouvert directement
        header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }
}
