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
use App\Services\CustomerService;
use App\Services\ImpositionService;

/**
 * Smart imposition : tableau de bord, espace de travail, papiers, API de l'éditeur.
 */
final class ImpositionController extends Controller
{
    /* ------------------------------------------------------------------
       Pages
       ------------------------------------------------------------------ */

    /** Modes d'imposition + projets (filtres statut, mode, recherche). */
    public function index(): void
    {
        $mode = Request::string('mode');
        $status = Request::string('status');
        $q = Request::string('q');
        $w = ['p.deleted_at IS NULL'];
        $prm = [];
        if (isset(ImpositionService::MODES[$mode])) { $w[] = 'p.mode = :m'; $prm['m'] = $mode; }
        if (isset(ImpositionService::STATUSES[$status])) { $w[] = 'p.status = :s'; $prm['s'] = $status; }
        if ($q !== '') {
            $w[] = '(p.number LIKE :q1 OR p.name LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4 OR po.number LIKE :q5)';
            $prm += ['q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%", 'q4' => "%{$q}%", 'q5' => "%{$q}%"];
        }
        $from = 'FROM imposition_projects p LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN production_orders po ON po.id = p.production_order_id
            LEFT JOIN imposition_papers pa ON pa.id = p.paper_id WHERE ' . implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $from, $prm));
        $this->view('imposition/index', [
            'title' => t('imp.title'), 'mode' => $mode, 'status' => $status, 'q' => $q, 'p' => $pg,
            'papers' => ImpositionService::papers(),
            'counts' => $this->db->fetchAll("SELECT status, COUNT(*) AS n FROM imposition_projects WHERE deleted_at IS NULL GROUP BY status"),
            'rows' => $this->db->fetchAll('SELECT p.*, c.full_name, c.company_name, c.is_walk_in, po.number AS po_number, pa.name AS paper_name,
                (SELECT COUNT(*) FROM imposition_items i WHERE i.project_id = p.id) AS designs ' . $from
                . " ORDER BY COALESCE(p.updated_at, p.created_at) DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'breadcrumbs' => [['Production', null], [t('imp.title'), null]],
        ]);
    }

    public function store(): void
    {
        $mode = Request::string('mode');
        try {
            $id = ImpositionService::create($mode, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'imposition');
        }
        $this->redirect('imposition/' . $id);
    }

    public function fromProduction(int $orderId): void
    {
        $this->fromOrder('production', $orderId, 'production/' . $orderId);
    }

    public function fromSale(int $saleId): void
    {
        $this->fromOrder('sale', $saleId, 'sales/' . $saleId);
    }

    private function fromOrder(string $source, int $id, string $back): void
    {
        $mode = Request::string('mode');
        try {
            $pid = ImpositionService::fromOrder($source, $id, Request::int('item_id') ?: null, isset(ImpositionService::MODES[$mode]) ? $mode : 'multi');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $back);
        }
        Session::flash('success', t('imp.msg.from_order'));
        $this->redirect('imposition/' . $pid);
    }

    /** Espace de travail. */
    public function show(int $id): void
    {
        $p = $this->project($id);
        $customer = $p['customer_id'] ? $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$p['customer_id']]) : null;
        $items = ImpositionService::items($id);
        $sheets = ImpositionService::sheets($id);
        $st = ImpositionService::stats($p, $items, $sheets);
        $line = null;
        if ($p['production_order_item_id']) {
            $line = $this->db->fetch('SELECT description, width, height, dimension_unit, quantity FROM production_order_items WHERE id = ?', [$p['production_order_item_id']]);
        } elseif ($p['sale_item_id']) {
            $line = $this->db->fetch('SELECT description, width, height, dimension_unit, quantity FROM sale_items WHERE id = ?', [$p['sale_item_id']]);
        }
        if ($line) {
            $f = ['mm' => 1, 'cm' => 10, 'm' => 1000][$line['dimension_unit'] ?? 'mm'] ?? 1;
            $line['width_mm'] = $line['width'] !== null ? round((float) $line['width'] * $f, 2) : null;
            $line['height_mm'] = $line['height'] !== null ? round((float) $line['height'] * $f, 2) : null;
        }
        $this->view('imposition/editor', [
            'title' => $p['number'] . ' — ' . $p['name'], 'p' => $p,
            'boot' => [
                'project' => $p, 'items' => $items, 'sheets' => $sheets, 'stats' => $st, 'costs' => ImpositionService::costs($p, $st),
                'papers' => ImpositionService::papers(), 'standard' => ImpositionService::STANDARD_SHEETS,
                'customer' => $customer ? ['id' => (int) $customer['id'], 'name' => CustomerService::displayName($customer)] : null,
                'productionOrder' => $p['production_order_id'] ? $this->db->fetch('SELECT id, number, title, status FROM production_orders WHERE id = ?', [$p['production_order_id']]) : null,
                'sale' => $p['sale_id'] ? $this->db->fetch('SELECT id, number FROM sales WHERE id = ?', [$p['sale_id']]) : null,
                'line' => $line,
                'approvedBy' => $p['approved_by'] ? $this->db->fetchColumn('SELECT full_name FROM users WHERE id = ?', [$p['approved_by']]) : null,
                'exports' => $this->db->fetchAll('SELECT e.*, u.full_name AS user_name FROM imposition_exports e LEFT JOIN users u ON u.id = e.user_id
                    WHERE e.project_id = ? ORDER BY e.id DESC LIMIT 15', [$id]),
                'actions' => $this->actions($p),
                'settings' => [
                    'itemSize' => ImpositionService::MODES[$p['mode']][2] ?? null,
                    'defaultDpi' => (int) Settings::get('imposition_default_dpi', 300), 'minDpi' => (int) Settings::get('imposition_min_dpi', 250),
                    'timeBudget' => max(1, min(30, (int) Settings::get('imposition_time_budget', 4))) * 1000,
                    'spotKiss' => (string) Settings::get('nesting_spot_kiss', 'CutContour'), 'spotDie' => (string) Settings::get('nesting_spot_die', 'Thru-cut'),
                    'maxUpload' => min(self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size'), max(1, (int) Settings::get('imposition_max_upload_mb', 60)) * 1048576),
                    'currency' => (string) Settings::get('currency_symbol', 'DH'), 'company' => (string) Settings::get('company_name', 'HO CREATIVE'),
                    'locked' => in_array($p['status'], ImpositionService::LOCKED, true),
                ],
                'can' => ['manage' => Auth::can('imposition.manage'), 'approve' => Auth::can('imposition.approve'),
                    'produce' => Auth::can('imposition.produce'), 'settings' => Auth::can('imposition.settings')],
                'locale' => Lang::locale(), 'i18n' => Lang::prefixed('imp.'),
                'urls' => [
                    'save' => url('imposition/' . $id . '/save'), 'upload' => url('imposition/' . $id . '/items'), 'placeholder' => url('imposition/' . $id . '/placeholders'),
                    'item' => url('imposition/' . $id . '/items/0'), 'file' => url('imposition/items/0/file'), 'sources' => url('imposition/' . $id . '/sources'),
                    'export' => url('imposition/' . $id . '/exports'), 'status' => url('imposition/' . $id . '/status'), 'self' => url('imposition/' . $id),
                    'lookup' => url('customers/lookup'), 'list' => url('imposition'), 'worker' => asset('js/imposition/worker.js'),
                    'pdfjs' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
                    'pdfjsWorker' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
                    'utif' => 'https://cdn.jsdelivr.net/npm/utif@3.1.0/UTIF.js', 'pako' => 'https://cdn.jsdelivr.net/npm/pako@2.1.0/dist/pako.min.js',
                ],
            ],
            'scripts' => [asset('js/nesting/engine.js'), asset('js/nesting/geometry.js'), asset('js/nesting/export.js'),
                asset('js/imposition/impose.js'), asset('js/imposition/export.js'), asset('js/imposition/editor.js')],
            'bodyClass' => 'hoc-imposition-page',
            'breadcrumbs' => [['Production', null], [t('imp.title'), 'imposition'], [$p['number'], null]],
        ]);
    }

    /** Actions de statut proposées à l'utilisateur. */
    private function actions(array $p): array
    {
        $out = [];
        foreach (ImpositionService::ACTIONS as $action => [$target, $perm, $from]) {
            if (in_array($p['status'], $from, true) && Auth::can($perm)) {
                $out[] = ['action' => $action, 'target' => $target];
            }
        }
        return $out;
    }

    public function papers(): void
    {
        $this->view('imposition/papers', [
            'title' => t('imp.papers'), 'papers' => ImpositionService::papers(false),
            'materials' => $this->db->fetchAll("SELECT m.id, m.code, m.name, u.code AS unit FROM materials m JOIN units u ON u.id = m.unit_id
                WHERE m.deleted_at IS NULL ORDER BY (m.material_type = 'paper') DESC, m.name"),
            'breadcrumbs' => [['Production', null], [t('imp.title'), 'imposition'], [t('imp.papers'), null]],
        ]);
    }

    public function paperStore(): void
    {
        $this->paperSave(null);
    }

    public function paperUpdate(int $id): void
    {
        $this->paperSave($id);
    }

    private function paperSave(?int $id): void
    {
        try {
            ImpositionService::savePaper($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'imposition/papers');
        }
        Session::flash('success', t('imp.msg.paper_saved'));
        $this->redirect('imposition/papers');
    }

    /** Langue d'interface (français / arabe) de l'utilisateur connecté. */
    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'imposition');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^imposition(/[a-z0-9/_-]*)?$#', $back) ? $back : 'imposition');
    }

    /* ------------------------------------------------------------------
       API de l'éditeur (JSON)
       ------------------------------------------------------------------ */

    public function save(int $id): void
    {
        $this->project($id);
        try {
            $r = ImpositionService::save($id, Request::json());
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], str_contains($e->getMessage(), t('imp.err.version')) ? 409 : 422);
        }
        $this->json(['success' => true, 'version' => (int) $r['project']['version'], 'status' => $r['project']['status'],
            'stats' => $r['stats'], 'costs' => $r['costs'], 'warnings' => $r['warnings'], 'missing' => $r['missing'], 'actions' => $this->actions($r['project'])]);
    }

    public function upload(int $id): void
    {
        $this->itemAction($id, static fn () => ImpositionService::addUpload($id, $_POST));
    }

    public function uploadBack(int $id, int $itemId): void
    {
        $this->itemAction($id, static fn () => ImpositionService::addUpload($id, $_POST, $itemId));
    }

    public function placeholder(int $id): void
    {
        $this->itemAction($id, static fn () => ImpositionService::addPlaceholder($id, $_POST));
    }

    public function duplicateItem(int $id, int $itemId): void
    {
        $this->itemAction($id, static fn () => ImpositionService::duplicateItem($id, $itemId));
    }

    public function deleteItem(int $id, int $itemId): void
    {
        $this->itemAction($id, static function () use ($id, $itemId) { ImpositionService::deleteItem($id, $itemId); return null; });
    }

    public function deleteBack(int $id, int $itemId): void
    {
        $this->itemAction($id, static fn () => (ImpositionService::deleteItem($id, $itemId, true) ?? ImpositionService::item($itemId)));
    }

    private function itemAction(int $id, callable $fn): void
    {
        $this->project($id);
        try {
            $item = $fn();
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $p = ImpositionService::find($id);
        $this->json(['success' => true, 'item' => $item, 'version' => (int) $p['version'], 'status' => $p['status'], 'actions' => $this->actions($p)]);
    }

    /** Fichier d'un visuel : image d'impression (inline) ou original (téléchargement), recto ou verso. */
    public function file(int $itemId): void
    {
        $it = $this->db->fetch('SELECT i.* FROM imposition_items i JOIN imposition_projects p ON p.id = i.project_id WHERE i.id = ? AND p.deleted_at IS NULL', [$itemId]);
        $back = Request::string('side') === 'back';
        $source = Request::string('kind') === 'source';
        $rel = $it ? $it[($back ? 'back_' : '') . ($source ? 'source_path' : 'raster_path')] : null;
        $path = ImpositionService::safePath($rel) ? BASE_PATH . '/storage/uploads/' . $rel : '';
        if (!$path || !is_file($path)) {
            http_response_code(404);
            exit(t('imp.err.file'));
        }
        $orig = (string) ($it[$back ? 'back_original_name' : 'original_name'] ?: $it['name']);
        $ext = pathinfo($rel, PATHINFO_EXTENSION);
        $name = $source ? $orig : preg_replace('/\.[a-z0-9]{2,4}$/i', '', $orig) . '-impression.' . $ext;
        header('Content-Type: ' . ($source ? 'application/octet-stream' : ($ext === 'jpg' ? 'image/jpeg' : 'image/png')));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($source || Request::get('download') ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, max-age=86400');
        readfile($path);
        exit;
    }

    public function sources(int $id): void
    {
        $p = $this->project($id);
        $files = ImpositionService::orderFiles($p);
        foreach ($files as &$f) {
            $f['url'] = url('imposition/' . $id . '/sources/' . $f['kind'] . '/' . $f['id']);
        }
        $this->json(['success' => true, 'files' => $files]);
    }

    public function source(int $id, string $kind, int $fileId): void
    {
        $p = $this->project($id);
        try {
            [$path, $name] = ImpositionService::orderFilePath($p, $kind, $fileId);
        } catch (\DomainException $e) {
            http_response_code(404);
            exit($e->getMessage());
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public function export(int $id): void
    {
        $this->project($id);
        try {
            $r = ImpositionService::logExport($id, $_FILES ? $_POST : Request::json());
        } catch (\DomainException | \RuntimeException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $p = ImpositionService::find($id);
        $this->json(['success' => true, 'production_file_id' => $r['production_file_id'], 'status' => $p['status'], 'version' => (int) $p['version'], 'actions' => $this->actions($p)]);
    }

    /** Changement de statut (bon à tirer, production, fin, annulation). */
    public function status(int $id): void
    {
        $this->project($id);
        try {
            $r = ImpositionService::transition($id, Request::string('action'), Request::string('note'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'imposition/' . $id);
        }
        Session::flash('success', t('imp.msg.status', ['status' => t('imp.status.' . $r['status'])]) . ($r['message'] !== '' ? ' ' . $r['message'] : ''));
        $this->redirect('imposition/' . $id);
    }

    public function duplicate(int $id): void
    {
        $this->project($id);
        $new = ImpositionService::duplicate($id);
        Session::flash('success', t('imp.msg.duplicated'));
        $this->redirect('imposition/' . $new);
    }

    public function delete(int $id): void
    {
        $this->project($id);
        try {
            ImpositionService::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'imposition/' . $id);
        }
        Session::flash('success', t('imp.msg.deleted'));
        $this->redirect('imposition');
    }

    /* ------------------------------------------------------------------ */

    private function project(int $id): array
    {
        try {
            return ImpositionService::find($id);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 404);
            }
            $this->fail($e->getMessage(), 'imposition');
        }
    }

    private static function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n ?: PHP_INT_MAX };
    }
}
