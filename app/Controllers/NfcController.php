<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\Nfc\NfcCatalog;
use App\Services\Nfc\NfcCosting;
use App\Services\Nfc\NfcDesigns;
use App\Services\Nfc\NfcInventory;
use App\Services\Nfc\NfcJobs;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcProgramming;
use App\Services\Nfc\NfcQuality;
use App\Services\Nfc\NfcSetup;
use App\Services\Nfc\NfcValidationException;

/**
 * SMART NFC BUSINESS CARD STUDIO — commandes, conception, file de production, contrôle qualité,
 * station de programmation et postes matériels.
 */
final class NfcController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!NfcSetup::tablesExist()) {
            http_response_code(503);
            exit('Module NFC non installé : appliquez la migration 2026_12_28_022_nfc_cards.sql.');
        }
        NfcSetup::ensure();
    }

    public static function crumbs(string $label, ?array $mid = null): array
    {
        return array_values(array_filter([[t('nfc.title'), 'nfc'], $mid, [$label, null]]));
    }

    /** Message d'erreur lisible (validation champ par champ ou refus métier). */
    public static function message(\Throwable $e): string
    {
        if ($e instanceof NfcValidationException) {
            return $e->getMessage() . ' ' . implode(' · ', array_unique($e->errors));
        }
        if ($e instanceof \DomainException) {
            return $e->getMessage();
        }
        \App\Core\Logger::error('NFC : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
        return t('nfc.err.generic');
    }

    private function done(string $route, string $ok = '', array $query = []): never
    {
        if ($ok !== '') {
            Session::flash('success', $ok);
        }
        $this->redirect($route, $query);
    }

    private function job(int $id): array
    {
        $j = NfcJobs::find($id);
        if (!$j) {
            http_response_code(404);
            $this->fail(t('nfc.err.not_found'), 'nfc/jobs');
        }
        return $j;
    }

    private function customers(): array
    {
        return $this->db->fetchAll("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name, phone FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 2000");
    }

    /* ================================================================== Tableau de bord */

    public function dashboard(): void
    {
        $this->view('nfc/dashboard', ['title' => t('nfc.title'), 'breadcrumbs' => [[t('nfc.title'), null]], 'k' => NfcJobs::dashboard(),
            'jobs' => NfcJobs::list(['status' => 'open'], 12), 'stock' => NfcInventory::summary(), 'readers' => NfcProgramming::readers(),
            'failures' => NfcProgramming::logs(['result' => 'failure'], 8)]);
    }

    /* ================================================================== Nouvelle commande */

    public function create(): void
    {
        $customer = Request::int('customer_id');
        $this->view('nfc/new', ['title' => t('nfc.new'), 'breadcrumbs' => self::crumbs(t('nfc.new')), 'customers' => $this->customers(),
            'products' => NfcCatalog::products(true), 'finishings' => NfcCatalog::finishings(true), 'customerId' => $customer,
            'profiles' => $customer ? NfcProfiles::list(['customer_id' => $customer]) : []]);
    }

    /** Chiffrage en direct (AJAX). */
    public function quote(): void
    {
        try {
            $p = NfcCatalog::product(Request::int('card_product_id'));
            $fin = array_values(array_filter(array_map('strval', (array) ($_POST['finishings'] ?? []))));
            $qty = max(1, min(10000, Request::int('quantity', 1)));
            $this->json(['success' => true, 'cost' => NfcCosting::compute($p, $qty, $fin)]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'message' => self::message($e)], 422);
        }
    }

    public function store(): void
    {
        $in = $_POST;
        $in['finishings'] = (array) ($_POST['finishings'] ?? []);
        $in['profile'] = ['full_name' => Request::string('full_name'), 'job_title' => Request::string('job_title'), 'company' => Request::string('company'),
            'language' => Request::string('language'), 'contacts' => (array) ($_POST['contacts'] ?? []), 'socials' => (array) ($_POST['socials'] ?? [])];
        $in['create_order'] = !empty($_POST['create_order']);
        try {
            $id = NfcJobs::create($in);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/new', ['customer_id' => Request::int('customer_id')]);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.job_created'));
    }

    /* ================================================================== File de production */

    public function jobs(): void
    {
        $f = ['status' => Request::string('status', 'open'), 'stage' => Request::string('stage'), 'route' => Request::string('flow'), 'q' => Request::string('q')];
        if ($f['status'] === 'all') {
            $f['status'] = '';
        }
        $this->view('nfc/jobs', ['title' => t('nfc.menu.queue'), 'breadcrumbs' => self::crumbs(t('nfc.menu.queue')), 'rows' => NfcJobs::list($f, 300), 'f' => $f]);
    }

    public function show(int $id): void
    {
        $j = $this->job($id);
        $tab = in_array(Request::string('tab'), ['units', 'design', 'qc', 'production', 'delivery', 'logs'], true) ? Request::string('tab') : 'overview';
        $d = NfcDesigns::forJob($id);
        $j = NfcJobs::get($id);
        $units = NfcJobs::units($id);
        $qc = NfcQuality::state($id);
        foreach ($units as &$u) {
            $u['missing'] = NfcQuality::missing($u, $qc);
        }
        unset($u);
        $this->view('nfc/job', ['title' => $j['number'], 'breadcrumbs' => self::crumbs($j['number'], [t('nfc.menu.queue'), 'nfc/jobs']), 'j' => $j, 'tab' => $tab,
            'units' => $units, 'design' => $d, 'designVersions' => $d ? NfcDesigns::versions((int) $d['id']) : [], 'approvals' => $d ? NfcDesigns::approvals((int) $d['id']) : [],
            'templates' => NfcDesigns::templates(false, $j['route']), 'product' => NfcCatalog::product((int) $j['card_product_id']), 'assembly' => NfcJobs::assembly($id),
            'checks' => NfcQuality::checks($id, 200), 'deliveries' => NfcJobs::deliveries($id), 'logs' => NfcProgramming::logs(['card_job_id' => $id], 200),
            'profiles' => NfcProfiles::list(['customer_id' => (int) $j['customer_id']]), 'next' => NfcJobs::nextStage($j)]);
    }

    public function advance(int $id): void
    {
        $this->job($id);
        try {
            NfcJobs::advance($id, Request::string('stage'), Request::string('note'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.stage', ['s' => t('nfc.stage.' . Request::string('stage'))]));
    }

    public function order(int $id): void
    {
        $this->job($id);
        try {
            NfcJobs::createOrder($id);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.order'));
    }

    public function assembly(int $id): void
    {
        $this->job($id);
        try {
            NfcJobs::recordAssembly($id, $_POST);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'production']);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.saved'), ['tab' => 'production']);
    }

    public function assignProfile(int $id): void
    {
        $this->job($id);
        $nos = array_map('intval', preg_split('/[\s,;]+/', Request::string('units')) ?: []);
        try {
            $n = NfcJobs::assignProfile($id, $nos, Request::int('profile_id'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'units']);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.assigned', ['n' => $n]), ['tab' => 'units']);
    }

    public function cancel(int $id): void
    {
        $this->job($id);
        try {
            NfcJobs::cancel($id, Request::string('reason'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.cancelled'));
    }

    public function deliver(int $id): void
    {
        $this->job($id);
        try {
            NfcJobs::deliver($id, $_POST);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'delivery']);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.delivered'), ['tab' => 'delivery']);
    }

    private function unit(int $id): array
    {
        $u = $this->db->fetch('SELECT * FROM nfc_chip_assignments WHERE id = ?', [$id]);
        if (!$u) {
            http_response_code(404);
            $this->fail(t('nfc.err.not_found'), 'nfc/jobs');
        }
        return $u;
    }

    public function unitDefective(int $id): void
    {
        $u = $this->unit($id);
        try {
            NfcJobs::markDefective($id, Request::string('reason'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $u['card_job_id'], ['tab' => 'units']);
        }
        $this->done('nfc/jobs/' . $u['card_job_id'], t('nfc.flash.defective'), ['tab' => 'units']);
    }

    public function unitReprogram(int $id): void
    {
        $u = $this->unit($id);
        try {
            NfcJobs::reprogram($id);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $u['card_job_id'], ['tab' => 'units']);
        }
        $this->done('nfc/jobs/' . $u['card_job_id'], t('nfc.flash.reprogram'), ['tab' => 'units']);
    }

    /* ================================================================== Conception */

    public function designs(): void
    {
        $rows = $this->db->fetchAll("SELECT d.*, j.number AS job_number, j.stage, j.status AS job_status, j.quantity, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name,
                s.number AS st_number, s.version AS st_version, t.name AS template_name, cp.number AS proof_number, cp.status AS proof_status
            FROM nfc_card_designs d JOIN nfc_card_production_jobs j ON j.id = d.card_job_id JOIN customers c ON c.id = j.customer_id
            JOIN stationery_designs s ON s.id = d.stationery_design_id LEFT JOIN nfc_card_templates t ON t.id = d.template_id LEFT JOIN client_proofs cp ON cp.id = s.proof_id
            ORDER BY j.status = 'open' DESC, d.updated_at DESC, d.id DESC LIMIT 300");
        $waiting = $this->db->fetchAll("SELECT j.id, j.number, j.quantity, j.route, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer_name FROM nfc_card_production_jobs j
            JOIN customers c ON c.id = j.customer_id WHERE j.status = 'open' AND NOT EXISTS (SELECT 1 FROM nfc_card_designs d WHERE d.card_job_id = j.id) ORDER BY j.id DESC LIMIT 100");
        $this->view('nfc/designs', ['title' => t('nfc.menu.designer'), 'breadcrumbs' => self::crumbs(t('nfc.menu.designer')), 'rows' => $rows, 'waiting' => $waiting]);
    }

    public function designCreate(int $id): void
    {
        $this->job($id);
        try {
            NfcDesigns::createForJob($id, Request::int('template_id'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'design']);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.design_created'), ['tab' => 'design']);
    }

    private function design(int $id): array
    {
        $d = NfcDesigns::find($id);
        if (!$d) {
            http_response_code(404);
            $this->fail(t('nfc.err.not_found'), 'nfc/designs');
        }
        return $d;
    }

    public function designCheck(int $id): void
    {
        $d = $this->design($id);
        try {
            $r = NfcDesigns::check($id);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $d['card_job_id'], ['tab' => 'design']);
        }
        Session::flash($r['errors'] ? 'warning' : 'success', t('nfc.flash.checked', ['e' => $r['errors'], 'w' => $r['warnings']]));
        $this->redirect('nfc/jobs/' . $d['card_job_id'], ['tab' => 'design']);
    }

    public function designZones(int $id): void
    {
        $d = $this->design($id);
        $zones = is_array($_POST['zones'] ?? null) ? array_values($_POST['zones']) : json_decode((string) ($_POST['zones'] ?? '[]'), true);
        try {
            NfcDesigns::saveZones($id, is_array($zones) ? $zones : []);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $d['card_job_id'], ['tab' => 'design']);
        }
        $this->done('nfc/jobs/' . $d['card_job_id'], t('nfc.flash.saved'), ['tab' => 'design']);
    }

    public function designProof(int $id): void
    {
        $d = $this->design($id);
        try {
            $r = NfcDesigns::sendProof($id, !empty($_POST['notify']), Request::string('note'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $d['card_job_id'], ['tab' => 'design']);
        }
        $this->done('nfc/jobs/' . $d['card_job_id'], t('nfc.flash.proof_sent', ['v' => $r['design_version'], 'c' => implode(', ', $r['channels'] ?: [t('nfc.link_only')])]), ['tab' => 'design']);
    }

    public function designTemplate(int $id): void
    {
        $d = $this->design($id);
        try {
            NfcDesigns::saveAsTemplate($id, Request::string('name'), Request::string('name_ar'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $d['card_job_id'], ['tab' => 'design']);
        }
        $this->done('nfc/templates', t('nfc.flash.template_saved'));
    }

    /** PDF d'impression approuvé (recto / verso, traits de coupe). */
    public function printPdf(int $id): void
    {
        $this->job($id);
        try {
            $pdf = NfcDesigns::printPdf($id);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'design']);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $pdf['name'] . '"');
        header('Cache-Control: private, no-store');
        echo $pdf['pdf'];
    }

    /* ================================================================== Contrôle qualité */

    public function qc(): void
    {
        $this->view('nfc/qc', ['title' => t('nfc.menu.qc'), 'breadcrumbs' => self::crumbs(t('nfc.menu.qc')), 'rows' => NfcJobs::list(['status' => 'open', 'stage' => 'qc'], 200),
            'recent' => $this->db->fetchAll("SELECT q.*, j.number, a.unit_no, u.full_name FROM nfc_quality_checks q JOIN nfc_card_production_jobs j ON j.id = q.card_job_id
                LEFT JOIN nfc_chip_assignments a ON a.id = q.unit_id LEFT JOIN users u ON u.id = q.operator_id ORDER BY q.id DESC LIMIT 40")]);
    }

    public function qcRecord(int $id): void
    {
        $this->job($id);
        try {
            NfcQuality::record($id, Request::int('unit_id') ?: null, Request::string('check_type'), Request::string('result') === 'pass', Request::string('evidence'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'qc']);
        }
        $this->done('nfc/jobs/' . $id, t('nfc.flash.saved'), ['tab' => 'qc']);
    }

    public function qcPass(int $id): void
    {
        $this->job($id);
        try {
            $r = NfcQuality::passUnits($id, (array) ($_POST['units'] ?? []), !empty($_POST['physical_ok']), Request::string('evidence'));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/jobs/' . $id, ['tab' => 'qc']);
        }
        Session::flash($r['blocked'] ? 'warning' : 'success', t('nfc.flash.qc_passed', ['n' => $r['passed'], 'b' => count($r['blocked'])]));
        $this->redirect('nfc/jobs/' . $id, ['tab' => 'qc']);
    }

    /* ================================================================== Station de programmation */

    public function station(): void
    {
        $this->view('nfc/station', ['title' => t('nfc.menu.station'), 'breadcrumbs' => self::crumbs(t('nfc.menu.station')),
            'readers' => array_values(array_filter(NfcProgramming::readers(), static fn($r) => $r['status'] !== 'disabled')),
            'jobs' => NfcJobs::list(['status' => 'open'], 200), 'batches' => NfcInventory::batches(), 'tasks' => NfcProgramming::jobs([], 30),
            'logs' => NfcProgramming::logs([], 40), 'demo' => (bool) Settings::get('nfc_allow_demo', false), 'preselect' => Request::int('job')]);
    }

    public function stationStart(): void
    {
        try {
            $mode = Request::string('mode', 'program');
            NfcProgramming::createJob(Request::int('reader_id'), $mode, Request::int('card_job_id') ?: null, Request::int('batch_id') ?: null);
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/station');
        }
        $this->done('nfc/station', t('nfc.flash.task_started'));
    }

    public function stationCancel(int $id): void
    {
        NfcProgramming::cancelJob($id);
        $this->done('nfc/station', t('nfc.flash.task_cancelled'));
    }

    /** État en direct pour l'écran de la station (sondage AJAX). */
    public function stationStatus(): void
    {
        $readers = array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'demo' => (bool) (int) $r['is_demo'], 'status' => $r['status'],
            'device' => $r['device_name'], 'online' => $r['last_seen_at'] && strtotime($r['last_seen_at']) >= time() - 120, 'last_seen' => $r['last_seen_at']], NfcProgramming::readers());
        $tasks = array_map(static fn($t) => ['id' => (int) $t['id'], 'reader' => $t['reader_name'], 'mode' => $t['mode'], 'status' => $t['status'], 'job' => $t['job_number'],
            'batch' => $t['batch_number'], 'total' => (int) $t['total'], 'done' => (int) $t['done_count'], 'failed' => (int) $t['failed_count'], 'demo' => (bool) (int) $t['is_demo']],
            NfcProgramming::jobs(['status' => 'open'], 20));
        $logs = array_map(static fn($l) => ['at' => substr((string) $l['created_at'], 11, 8), 'reader' => $l['reader_name'], 'job' => $l['job_number'], 'unit' => $l['unit_no'],
            'step' => $l['step'], 'ok' => $l['result'] === 'success', 'code' => $l['error_code'], 'msg' => $l['message'], 'uid' => $l['uid'], 'demo' => (bool) (int) $l['is_demo']],
            NfcProgramming::logs([], 25));
        $this->json(['success' => true, 'readers' => $readers, 'tasks' => $tasks, 'logs' => $logs, 'at' => date('H:i:s')]);
    }

    /* ================================================================== Matériel */

    public function hardware(): void
    {
        $this->view('nfc/hardware', ['title' => t('nfc.menu.hardware'), 'breadcrumbs' => self::crumbs(t('nfc.menu.hardware')), 'readers' => NfcProgramming::readers(),
            'hw' => NfcProgramming::hardwareLogs(60), 'secret' => Session::get('_nfc_secret'), 'demo' => (bool) Settings::get('nfc_allow_demo', false),
            'endpoint' => rtrim(url(''), '/')]);
        Session::forget('_nfc_secret');
    }

    public function readerStore(): void
    {
        try {
            $r = NfcProgramming::createReader(Request::string('name'), Request::string('location'), !empty($_POST['is_demo']));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/hardware');
        }
        Session::set('_nfc_secret', $r);
        $this->done('nfc/hardware', t('nfc.flash.reader_created'));
    }

    public function readerRegenerate(int $id): void
    {
        try {
            Session::set('_nfc_secret', NfcProgramming::regenerate($id));
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/hardware');
        }
        $this->done('nfc/hardware', t('nfc.flash.reader_key'));
    }

    public function readerToggle(int $id): void
    {
        try {
            $r = NfcProgramming::reader($id);
            NfcProgramming::setReaderStatus($id, $r['status'] === 'disabled');
        } catch (\Throwable $e) {
            $this->fail(self::message($e), 'nfc/hardware');
        }
        $this->done('nfc/hardware', t('nfc.flash.saved'));
    }

    /** Archive ZIP du pont local (tools/nfc-bridge), sans fichier de configuration. */
    public function bridgeZip(): void
    {
        $dir = BASE_PATH . '/tools/nfc-bridge';
        $tmp = tempnam(sys_get_temp_dir(), 'nfcz');
        $zip = new \ZipArchive();
        if (!class_exists(\ZipArchive::class) || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            $this->fail(t('nfc.err.zip'), 'nfc/hardware');
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($dir) + 1);
            if (preg_match('#(^|/)(__pycache__|bridge\.ini$)#', $rel)) {
                continue;
            }
            $zip->addFile($f->getPathname(), 'nfc-bridge/' . $rel);
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="hoc-nfc-bridge.zip"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        @unlink($tmp);
    }
}
