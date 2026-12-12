<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\CustomerService;
use App\Services\NestingService;

/**
 * Auto nesting DTF & sticker : espace de travail, projets, calculateur, historique.
 */
final class NestingController extends Controller
{
    /* ------------------------------------------------------------------
       Pages
       ------------------------------------------------------------------ */

    /** Projets enregistrés. */
    public function index(): void
    {
        $type = Request::string('type');
        $status = Request::string('status');
        $q = Request::string('q');
        $w = ['p.deleted_at IS NULL'];
        $prm = [];
        if (isset(NestingService::TYPES[$type])) { $w[] = 'p.type = :t'; $prm['t'] = $type; }
        if (isset(NestingService::STATUSES[$status])) { $w[] = 'p.status = :s'; $prm['s'] = $status; }
        elseif ($status === '') { $w[] = "p.status <> 'archived'"; }
        if ($q !== '') {
            $w[] = '(p.number LIKE :q1 OR p.name LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4)';
            $prm += ['q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%", 'q4' => "%{$q}%"];
        }
        $from = 'FROM nesting_projects p LEFT JOIN customers c ON c.id = p.customer_id LEFT JOIN production_orders po ON po.id = p.production_order_id WHERE ' . implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $from, $prm));
        $this->view('nesting/index', [
            'title' => 'Projets d\'imbrication', 'type' => $type, 'status' => $status, 'q' => $q, 'p' => $pg,
            'rows' => $this->db->fetchAll('SELECT p.*, c.full_name, c.company_name, c.is_walk_in, po.number AS po_number,
                (SELECT COUNT(*) FROM nesting_items i WHERE i.project_id = p.id) AS designs ' . $from
                . " ORDER BY p.updated_at IS NULL, COALESCE(p.updated_at, p.created_at) DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'breadcrumbs' => [['Production', null], ['Projets d\'imbrication', null]],
        ]);
    }

    /** Accueil DTF / sticker : nouveau projet + projets récents du type. */
    public function start(string $type): void
    {
        if (!isset(NestingService::TYPES[$type])) {
            $this->redirect('nesting');
        }
        $this->view('nesting/start', [
            'title' => $type === 'dtf' ? 'DTF Auto Nesting' : 'Sticker Auto Nesting', 'type' => $type,
            'materials' => NestingService::materials($type),
            'recent' => $this->db->fetchAll("SELECT p.*, c.full_name, c.company_name FROM nesting_projects p LEFT JOIN customers c ON c.id = p.customer_id
                WHERE p.type = ? AND p.deleted_at IS NULL AND p.status <> 'archived' ORDER BY COALESCE(p.updated_at, p.created_at) DESC LIMIT 12", [$type]),
            'breadcrumbs' => [['Production', null], [$type === 'dtf' ? 'DTF Auto Nesting' : 'Sticker Auto Nesting', null]],
        ]);
    }

    public function dtf(): void { $this->start('dtf'); }

    public function sticker(): void { $this->start('sticker'); }

    public function store(): void
    {
        $type = Request::string('type');
        try {
            $id = NestingService::create($type, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), isset(NestingService::TYPES[$type]) ? 'nesting/' . $type : 'nesting');
        }
        $this->redirect('nesting/' . $id);
    }

    public function fromProduction(int $orderId): void
    {
        try {
            $id = NestingService::fromProductionOrder($orderId, Request::string('type') === 'sticker' ? 'sticker' : 'dtf');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $orderId);
        }
        Session::flash('success', 'Projet d\'imbrication créé pour l\'ordre de production : importez les fichiers de la commande (panneau « Visuels »).');
        $this->redirect('nesting/' . $id);
    }

    public function fromSale(int $saleId): void
    {
        try {
            $id = NestingService::fromSale($saleId, Request::string('type') === 'sticker' ? 'sticker' : 'dtf');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'sales/' . $saleId);
        }
        $this->redirect('nesting/' . $id);
    }

    /** Espace de travail (éditeur). */
    public function show(int $id): void
    {
        $p = $this->project($id);
        $customer = $p['customer_id'] ? $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$p['customer_id']]) : null;
        $this->view('nesting/editor', [
            'title' => $p['number'] . ' — ' . $p['name'], 'p' => $p,
            'boot' => [
                'project' => $p, 'items' => NestingService::items($id), 'stats' => NestingService::stats($p, NestingService::items($id)),
                'materials' => NestingService::materials($p['type']),
                'customer' => $customer ? ['id' => (int) $customer['id'], 'name' => CustomerService::displayName($customer)] : null,
                'productionOrder' => $p['production_order_id'] ? $this->db->fetch('SELECT id, number, title, status FROM production_orders WHERE id = ?', [$p['production_order_id']]) : null,
                'sale' => $p['sale_id'] ? $this->db->fetch('SELECT id, number FROM sales WHERE id = ?', [$p['sale_id']]) : null,
                'productions' => $this->db->fetchAll('SELECT l.*, u.full_name AS user_name, po.number AS po_number FROM nesting_production_logs l LEFT JOIN users u ON u.id = l.user_id
                    LEFT JOIN production_orders po ON po.id = l.production_order_id WHERE l.project_id = ? ORDER BY l.id DESC LIMIT 20', [$id]),
                'openOrders' => $p['customer_id'] ? $this->db->fetchAll("SELECT id, number, title FROM production_orders WHERE customer_id = ? AND deleted_at IS NULL
                    AND status NOT IN ('completed','cancelled') ORDER BY id DESC LIMIT 30", [$p['customer_id']]) : [],
                'settings' => [
                    'defaultDpi' => (int) Settings::get('nesting_default_dpi', 300), 'minDpi' => (int) Settings::get('nesting_min_dpi', 150),
                    'timeBudget' => max(1, min(30, (int) Settings::get('nesting_time_budget', 4))) * 1000,
                    'spotKiss' => (string) Settings::get('nesting_spot_kiss', 'CutContour'), 'spotDie' => (string) Settings::get('nesting_spot_die', 'Thru-cut'),
                    'maxUpload' => min(self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size'), max(1, (int) Settings::get('nesting_max_upload_mb', 40)) * 1048576),
                    'currency' => (string) Settings::get('currency_symbol', 'DH'),
                ],
                'can' => ['manage' => Auth::can('nesting.manage'), 'produce' => Auth::can('nesting.produce'), 'settings' => Auth::can('nesting.settings')],
                'urls' => [
                    'save' => url('nesting/' . $id . '/save'), 'upload' => url('nesting/' . $id . '/items'), 'placeholder' => url('nesting/' . $id . '/placeholders'),
                    'item' => url('nesting/' . $id . '/items/0'), 'file' => url('nesting/items/0/file'), 'sources' => url('nesting/' . $id . '/sources'),
                    'export' => url('nesting/' . $id . '/exports'), 'produce' => url('nesting/' . $id . '/produce'), 'self' => url('nesting/' . $id),
                    'lookup' => url('customers/lookup'), 'list' => url('nesting'),
                    'pdfjs' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
                    'pdfjsWorker' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
                    'engine' => asset('js/nesting/engine.js'), 'worker' => asset('js/nesting/worker.js'),
                ],
            ],
            'scripts' => [asset('js/nesting/engine.js'), asset('js/nesting/geometry.js'), asset('js/nesting/export.js'), asset('js/nesting/editor.js')],
            'bodyClass' => 'hoc-nesting-page',
            'breadcrumbs' => [['Production', null], [$p['type'] === 'dtf' ? 'DTF Auto Nesting' : 'Sticker Auto Nesting', 'nesting/' . $p['type']], [$p['number'], null]],
        ]);
    }

    public function data(int $id): void
    {
        $p = $this->project($id);
        $items = NestingService::items($id);
        $this->json(['success' => true, 'project' => $p, 'items' => $items, 'stats' => NestingService::stats($p, $items)]);
    }

    public function history(): void
    {
        $from = Request::string('from', date('Y-m-01'));
        $to = Request::string('to', date('Y-m-d'));
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d');
        $type = Request::string('type');
        $w = 'l.created_at BETWEEN :f AND :t' . (isset(NestingService::TYPES[$type]) ? ' AND p.type = :ty' : '');
        $prm = ['f' => $from . ' 00:00:00', 't' => $to . ' 23:59:59'] + (isset(NestingService::TYPES[$type]) ? ['ty' => $type] : []);
        $base = 'FROM nesting_production_logs l JOIN nesting_projects p ON p.id = l.project_id LEFT JOIN customers c ON c.id = p.customer_id
            LEFT JOIN users u ON u.id = l.user_id LEFT JOIN production_orders po ON po.id = l.production_order_id LEFT JOIN materials m ON m.id = l.material_id WHERE ' . $w;
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . $base, $prm));
        $this->view('nesting/history', [
            'title' => 'Historique de production', 'from' => $from, 'to' => $to, 'type' => $type, 'p' => $pg,
            'rows' => $this->db->fetchAll('SELECT l.*, p.number, p.name, p.type, c.full_name, c.company_name, u.full_name AS user_name, po.number AS po_number, m.name AS material_name '
                . $base . " ORDER BY l.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $prm),
            'totals' => $this->db->fetch("SELECT SUM(CASE WHEN l.action = 'produced' THEN 1 ELSE -1 END) AS runs,
                SUM(CASE WHEN l.action = 'produced' THEN l.copies ELSE -l.copies END) AS copies,
                SUM(CASE WHEN l.action = 'produced' THEN l.length_cm ELSE -l.length_cm END) AS length_cm,
                SUM(CASE WHEN l.action = 'produced' THEN l.material_area_m2 ELSE -l.material_area_m2 END) AS area,
                SUM(l.cost) AS cost, SUM(l.price) AS price " . $base, $prm),
            'breadcrumbs' => [['Production', null], ['Historique de production', null]],
        ]);
    }

    public function calculator(): void
    {
        $this->view('nesting/calculator', [
            'title' => 'Calculateur matière', 'materials' => NestingService::materials(),
            'scripts' => [asset('js/nesting/engine.js'), asset('js/nesting/calculator.js')],
            'breadcrumbs' => [['Production', null], ['Calculateur matière', null]],
        ]);
    }

    /** Crée un projet à partir du calculateur (gabarits sans fichier). */
    public function fromCalculator(): void
    {
        $type = Request::string('type') === 'sticker' ? 'sticker' : 'dtf';
        $rows = json_decode((string) Request::input('rows', '[]'), true);
        try {
            if (!is_array($rows) || !$rows) {
                throw new \DomainException('Ajoutez au moins un visuel au calcul.');
            }
            $id = $this->db->transaction(static function () use ($type, $rows): int {
                $id = NestingService::create($type, $_POST);
                foreach (array_slice($rows, 0, 200) as $i => $r) {
                    NestingService::addPlaceholder($id, ['name' => $r['name'] ?? ('Visuel ' . ($i + 1)), 'width_cm' => $r['w'] ?? 0, 'height_cm' => $r['h'] ?? 0, 'quantity' => $r['qty'] ?? 1]);
                }
                return $id;
            });
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'nesting/calculator');
        }
        Session::flash('success', 'Projet créé avec des gabarits : lancez l\'imbrication, puis remplacez les gabarits par les fichiers du client.');
        $this->redirect('nesting/' . $id, ['autonest' => 1]);
    }

    public function materials(): void
    {
        $this->view('nesting/materials', [
            'title' => 'Supports & tarifs', 'rows' => NestingService::materials(null, false),
            'stock' => $this->db->fetchAll("SELECT m.id, m.code, m.name, u.code AS unit FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.deleted_at IS NULL AND m.is_active = 1 ORDER BY m.name"),
            'breadcrumbs' => [['Production', null], ['Calculateur matière', 'nesting/calculator'], ['Supports & tarifs', null]],
        ]);
    }

    public function materialStore(): void
    {
        $this->materialSave(null);
    }

    public function materialUpdate(int $id): void
    {
        if (!$this->db->fetchColumn('SELECT id FROM nesting_materials WHERE id = ?', [$id])) {
            $this->redirect('nesting/materials');
        }
        $this->materialSave($id);
    }

    private function materialSave(?int $id): void
    {
        try {
            NestingService::saveMaterial($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'nesting/materials');
        }
        Session::flash('success', 'Support enregistré.');
        $this->redirect('nesting/materials');
    }

    /* ------------------------------------------------------------------
       API de l'éditeur (JSON)
       ------------------------------------------------------------------ */

    public function save(int $id): void
    {
        $this->project($id);
        try {
            $r = NestingService::save($id, Request::json());
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], str_contains($e->getMessage(), 'modifié entre-temps') ? 409 : 422);
        }
        $this->json(['success' => true, 'version' => (int) $r['project']['version'], 'status' => $r['project']['status'], 'stats' => $r['stats']]);
    }

    public function upload(int $id): void
    {
        $this->project($id);
        try {
            $item = NestingService::addUpload($id, $_POST);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'item' => $item, 'version' => $this->version($id)]);
    }

    public function placeholder(int $id): void
    {
        $this->project($id);
        try {
            $item = NestingService::addPlaceholder($id, $_POST);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'item' => $item, 'version' => $this->version($id)]);
    }

    public function duplicateItem(int $id, int $itemId): void
    {
        $this->project($id);
        try {
            $item = NestingService::duplicateItem($id, $itemId);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'item' => $item, 'version' => $this->version($id)]);
    }

    public function deleteItem(int $id, int $itemId): void
    {
        $this->project($id);
        try {
            NestingService::deleteItem($id, $itemId);
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true, 'version' => $this->version($id)]);
    }

    /** Fichier d'un visuel : PNG d'impression (inline) ou original (téléchargement). */
    public function file(int $itemId): void
    {
        $it = $this->db->fetch('SELECT i.* FROM nesting_items i JOIN nesting_projects p ON p.id = i.project_id WHERE i.id = ? AND p.deleted_at IS NULL', [$itemId]);
        $source = Request::string('kind') === 'source';
        $rel = $it ? ($source ? $it['source_path'] : $it['raster_path']) : null;
        $path = NestingService::safePath($rel) ? BASE_PATH . '/storage/uploads/' . $rel : '';
        if (!$path || !is_file($path)) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        $name = $source ? (string) $it['original_name'] : preg_replace('/\.[a-z0-9]{2,4}$/i', '', (string) ($it['original_name'] ?: $it['name'])) . '-impression.png';
        header('Content-Type: ' . ($source ? 'application/octet-stream' : 'image/png'));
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
        $files = NestingService::orderFiles($p);
        foreach ($files as &$f) {
            $f['url'] = url('nesting/' . $id . '/sources/' . $f['kind'] . '/' . $f['id']);
        }
        $this->json(['success' => true, 'files' => $files]);
    }

    public function source(int $id, string $kind, int $fileId): void
    {
        $p = $this->project($id);
        try {
            [$path, $name] = NestingService::orderFilePath($p, $kind, $fileId);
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
            NestingService::logExport($id, Request::json());
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true]);
    }

    public function produce(int $id): void
    {
        $this->project($id);
        try {
            $logId = NestingService::produce($id, Request::int('production_order_id') ?: null, Request::string('notes') ?: null, (bool) Request::input('again'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'nesting/' . $id);
        }
        $log = $this->db->fetch('SELECT l.*, m.name AS material_name, u.code AS unit FROM nesting_production_logs l LEFT JOIN materials m ON m.id = l.material_id
            LEFT JOIN units u ON u.id = m.unit_id WHERE l.id = ?', [$logId]);
        $parts = [$log['material_id'] ? number_fr((float) $log['material_qty'], 3) . ' ' . $log['unit'] . ' de « ' . $log['material_name'] . ' » déduits du stock'
            : 'aucun stock déduit (support non lié à une matière de stock : Calculateur matière › Supports & tarifs)'];
        $parts[] = $log['production_order_id'] ? 'coût transmis à l\'ordre de production' : 'aucun ordre de production lié';
        Session::flash($log['material_id'] ? 'success' : 'warning', 'Production enregistrée : ' . implode(' ; ', $parts) . '.');
        $this->redirect('nesting/' . $id);
    }

    public function cancelProduction(int $id, int $logId): void
    {
        $this->project($id);
        try {
            NestingService::cancelProduction($id, $logId, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'nesting/' . $id);
        }
        Session::flash('success', 'Production annulée : la matière éventuellement déduite est remise en stock.');
        $this->redirect('nesting/' . $id);
    }

    public function duplicate(int $id): void
    {
        $this->project($id);
        $new = NestingService::duplicate($id);
        Session::flash('success', 'Projet dupliqué.');
        $this->redirect('nesting/' . $new);
    }

    public function archive(int $id): void
    {
        $p = $this->project($id);
        NestingService::setArchived($id, $p['status'] !== 'archived');
        Session::flash('success', $p['status'] !== 'archived' ? 'Projet archivé.' : 'Projet restauré.');
        $this->redirect('nesting/' . $id);
    }

    public function delete(int $id): void
    {
        $this->project($id);
        NestingService::delete($id);
        Session::flash('success', 'Projet supprimé.');
        $this->redirect('nesting');
    }

    /* ------------------------------------------------------------------ */

    private function project(int $id): array
    {
        try {
            return NestingService::find($id);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 404);
            }
            $this->fail($e->getMessage(), 'nesting');
        }
    }

    private function version(int $id): int
    {
        return (int) $this->db->fetchColumn('SELECT version FROM nesting_projects WHERE id = ?', [$id]);
    }

    private static function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n ?: PHP_INT_MAX };
    }
}
