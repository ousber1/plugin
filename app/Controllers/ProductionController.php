<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Uploader;
use App\Services\ProductionService;

/**
 * Ordres de production : liste, Kanban, calendrier, fiche (workflow, fichiers,
 * consommations, temps machine), bon de fabrication imprimable.
 */
final class ProductionController extends Controller
{
    public const FILE_TYPES = ['artwork' => 'Fichier d\'impression', 'preview' => 'Aperçu', 'proof' => 'BAT / épreuve', 'attachment' => 'Pièce jointe', 'delivery_proof' => 'Preuve de livraison'];

    private function filters(): array
    {
        $status = Request::string('status');
        return [
            'q' => Request::string('q'),
            'status' => $status === 'open' || $status === 'late' || isset(status_map('production')[$status]) ? $status : '',
            'priority' => isset(ProductionService::PRIORITIES[Request::string('priority')]) ? Request::string('priority') : '',
            'assigned' => Request::int('assigned'), 'machine' => Request::int('machine'),
            'mine' => Request::int('mine'),
        ];
    }

    private function where(array $f): array
    {
        $w = ['po.deleted_at IS NULL'];
        $p = [];
        $open = "'" . implode("','", ProductionService::OPEN) . "'";
        if ($f['q'] !== '') {
            $w[] = '(po.number LIKE :q1 OR po.title LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4)';
            $p += ['q1' => "%{$f['q']}%", 'q2' => "%{$f['q']}%", 'q3' => "%{$f['q']}%", 'q4' => "%{$f['q']}%"];
        }
        if ($f['status'] === 'open') {
            $w[] = "po.status IN ({$open})";
        } elseif ($f['status'] === 'late') {
            $w[] = "po.status IN ({$open}) AND po.deadline < NOW()";
        } elseif ($f['status'] !== '') {
            $w[] = 'po.status = :st';
            $p['st'] = $f['status'];
        }
        if ($f['priority'] !== '') {
            $w[] = 'po.priority = :pr';
            $p['pr'] = $f['priority'];
        }
        if ($f['assigned']) {
            $w[] = 'po.assigned_to = :as';
            $p['as'] = $f['assigned'];
        }
        if ($f['mine']) {
            $w[] = 'po.assigned_to = :me';
            $p['me'] = Auth::id();
        }
        if ($f['machine']) {
            $w[] = '(po.machine_id = :ma1 OR po.id IN (SELECT production_order_id FROM production_order_items WHERE machine_id = :ma2))';
            $p += ['ma1' => $f['machine'], 'ma2' => $f['machine']];
        }
        return [implode(' AND ', $w), $p];
    }

    private const SELECT = "SELECT po.*, COALESCE(NULLIF(c.company_name,''), c.full_name) AS customer_name, u.full_name AS assignee, m.name AS machine_name,
            (SELECT COUNT(*) FROM production_order_items WHERE production_order_id = po.id) AS items_count,
            (SELECT COUNT(*) FROM production_order_items WHERE production_order_id = po.id AND is_done = 1) AS items_done,
            (SELECT COUNT(*) FROM production_files WHERE production_order_id = po.id) AS files_count
          FROM production_orders po JOIN customers c ON c.id = po.customer_id LEFT JOIN users u ON u.id = po.assigned_to LEFT JOIN machines m ON m.id = po.machine_id";

    public function index(): void
    {
        ProductionService::refreshAlerts();
        $f = $this->filters();
        [$where, $params] = $this->where($f);
        $p = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) FROM production_orders po JOIN customers c ON c.id = po.customer_id WHERE {$where}", $params));
        $order = $f['status'] === 'completed' || $f['status'] === 'cancelled' ? 'po.updated_at DESC' : "po.deadline IS NULL, po.deadline, FIELD(po.priority,'urgent','high','normal','low')";
        $this->view('production/index', [
            'title' => 'Production', 'f' => $f, 'p' => $p,
            'orders' => $this->db->fetchAll(self::SELECT . " WHERE {$where} ORDER BY {$order} LIMIT {$p->limit()} OFFSET {$p->offset()}", $params),
            'counts' => $this->counts(), 'users' => $this->users(), 'machines' => $this->machines(),
        ]);
    }

    private function counts(): array
    {
        $rows = $this->db->fetchAll('SELECT status, COUNT(*) AS n FROM production_orders WHERE deleted_at IS NULL GROUP BY status');
        $c = array_column($rows, 'n', 'status');
        $open = "'" . implode("','", ProductionService::OPEN) . "'";
        $c['late'] = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM production_orders WHERE deleted_at IS NULL AND status IN ({$open}) AND deadline < NOW()");
        $c['today'] = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM production_orders WHERE deleted_at IS NULL AND status IN ({$open}) AND DATE(deadline) = CURDATE()");
        $c['open'] = array_sum(array_intersect_key($c, array_flip(ProductionService::OPEN)));
        return $c;
    }

    public function kanban(): void
    {
        ProductionService::refreshAlerts();
        $f = $this->filters();
        $f['status'] = '';
        [$where, $params] = $this->where($f);
        $rows = $this->db->fetchAll(self::SELECT . " WHERE {$where} AND (po.status NOT IN ('completed','cancelled') OR po.completed_at >= (NOW() - INTERVAL 7 DAY))
            ORDER BY FIELD(po.priority,'urgent','high','normal','low'), po.deadline IS NULL, po.deadline", $params);
        $cols = array_fill_keys(ProductionService::FLOW, []);
        foreach ($rows as $r) {
            if (isset($cols[$r['status']])) {
                $cols[$r['status']][] = $r;
            }
        }
        $this->view('production/kanban', ['title' => 'Kanban de production', 'cols' => $cols, 'f' => $f, 'users' => $this->users(), 'machines' => $this->machines(),
            'scripts' => [asset('js/production.js')], 'breadcrumbs' => [['Production', 'production'], ['Kanban', null]]]);
    }

    public function calendar(): void
    {
        $month = preg_match('/^\d{4}-\d{2}$/', Request::string('month')) ? Request::string('month') : date('Y-m');
        $start = $month . '-01';
        $end = date('Y-m-t', strtotime($start));
        $rows = $this->db->fetchAll(self::SELECT . " WHERE po.deleted_at IS NULL AND po.status <> 'cancelled' AND po.deadline BETWEEN ? AND ? ORDER BY po.deadline",
            [$start . ' 00:00:00', $end . ' 23:59:59']);
        $byDay = [];
        foreach ($rows as $r) {
            $byDay[substr($r['deadline'], 0, 10)][] = $r;
        }
        $designs = $this->db->fetchAll("SELECT d.id, d.number, d.title, d.deadline, d.status FROM design_orders d WHERE d.deleted_at IS NULL AND d.status NOT IN ('cancelled','delivered') AND d.deadline BETWEEN ? AND ?",
            [$start . ' 00:00:00', $end . ' 23:59:59']);
        $designByDay = [];
        foreach ($designs as $d) {
            $designByDay[substr($d['deadline'], 0, 10)][] = $d;
        }
        $this->view('production/calendar', ['title' => 'Calendrier de production', 'month' => $month, 'start' => $start, 'end' => $end,
            'byDay' => $byDay, 'designByDay' => $designByDay, 'noDeadline' => (int) $this->db->fetchColumn("SELECT COUNT(*) FROM production_orders WHERE deleted_at IS NULL AND deadline IS NULL AND status NOT IN ('completed','cancelled')"),
            'breadcrumbs' => [['Production', 'production'], ['Calendrier', null]]]);
    }

    public function create(): void
    {
        $customer = Request::int('customer') ? $this->db->fetch('SELECT id, code, full_name AS name, company_name FROM customers WHERE id = ? AND deleted_at IS NULL', [Request::int('customer')]) : null;
        $this->form(null, [], $customer);
    }

    public function store(): void
    {
        try {
            $id = ProductionService::save(null, $this->payload(), $this->itemsPayload());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/create');
        }
        Session::flash('success', 'Ordre de production créé.');
        $this->redirect('production/' . $id);
    }

    public function edit(int $id): void
    {
        $o = $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        if (in_array($o['status'], ['completed', 'cancelled'], true)) {
            Session::flash('warning', 'Un ordre terminé ou annulé n\'est plus modifiable.');
            $this->redirect('production/' . $id);
        }
        $items = $this->db->fetchAll('SELECT poi.*, p.code AS product_code FROM production_order_items poi LEFT JOIN products p ON p.id = poi.product_id WHERE production_order_id = ? ORDER BY sort_order, id', [$id]);
        $customer = $this->db->fetch('SELECT id, code, full_name AS name, company_name FROM customers WHERE id = ?', [$o['customer_id']]);
        $this->form($o, $items, $customer);
    }

    public function update(int $id): void
    {
        $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        try {
            ProductionService::save($id, $this->payload(), $this->itemsPayload());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $id . '/edit');
        }
        Session::flash('success', 'Ordre de production mis à jour.');
        $this->redirect('production/' . $id);
    }

    private function form(?array $o, array $items, ?array $customer): void
    {
        $this->view('production/form', [
            'title' => $o ? 'Modifier ' . $o['number'] : 'Nouvel ordre de production', 'o' => $o, 'items' => $items, 'customer' => $customer,
            'users' => $this->users(), 'machines' => $this->machines(),
            'materials' => $this->db->fetchAll('SELECT m.id, m.code, m.name, u.symbol FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.deleted_at IS NULL AND m.is_active = 1 ORDER BY m.name'),
            'scripts' => [asset('js/production.js')],
            'breadcrumbs' => [['Production', 'production'], [$o ? $o['number'] : 'Nouvel ordre', null]],
        ]);
    }

    private function payload(): array
    {
        $d = [];
        foreach (['customer_id', 'title', 'priority', 'assigned_to', 'machine_id', 'deadline', 'instructions', 'notes', 'estimated_minutes'] as $k) {
            $d[$k] = Request::post($k);
        }
        return $d;
    }

    private function itemsPayload(): array
    {
        $items = Request::post('items');
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    public function show(int $id): void
    {
        $o = $this->db->fetch(self::SELECT . ' WHERE po.id = ? AND po.deleted_at IS NULL', [$id]);
        if (!$o) {
            Session::flash('danger', 'Ordre de production introuvable.');
            $this->redirect('production');
        }
        $this->view('production/show', [
            'title' => $o['number'], 'o' => $o,
            'customer' => $this->db->fetch('SELECT id, code, full_name AS name, company_name, phone, whatsapp FROM customers WHERE id = ?', [$o['customer_id']]),
            'items' => $this->db->fetchAll(
                'SELECT poi.*, mt.name AS material_name, ma.name AS machine_name, un.symbol AS unit_symbol FROM production_order_items poi
                   LEFT JOIN materials mt ON mt.id = poi.material_id LEFT JOIN machines ma ON ma.id = poi.machine_id LEFT JOIN units un ON un.id = poi.unit_id
                  WHERE poi.production_order_id = ? ORDER BY poi.sort_order, poi.id', [$id]),
            'history' => $this->db->fetchAll('SELECT h.*, u.full_name FROM production_status_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.production_order_id = ? ORDER BY h.created_at DESC, h.id DESC', [$id]),
            'files' => $this->db->fetchAll('SELECT f.*, u.full_name FROM production_files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.production_order_id = ? OR f.design_order_id IN (SELECT id FROM design_orders WHERE production_order_id = ?) ORDER BY f.created_at DESC', [$id, $id]),
            'consumptions' => $this->db->fetchAll(
                'SELECT mc.*, mt.name AS material_name, un.symbol, ma.name AS machine_name, u.full_name FROM material_consumption mc JOIN materials mt ON mt.id = mc.material_id
                   JOIN units un ON un.id = mt.unit_id LEFT JOIN machines ma ON ma.id = mc.machine_id LEFT JOIN users u ON u.id = mc.user_id
                  WHERE mc.production_order_id = ? ORDER BY mc.created_at DESC', [$id]),
            'usage' => $this->db->fetchAll('SELECT mu.*, ma.name AS machine_name, u.full_name FROM machine_usage mu JOIN machines ma ON ma.id = mu.machine_id LEFT JOIN users u ON u.id = mu.user_id WHERE mu.production_order_id = ? ORDER BY mu.usage_date DESC, mu.id DESC', [$id]),
            'designs' => $this->db->fetchAll('SELECT d.*, u.full_name AS designer FROM design_orders d LEFT JOIN users u ON u.id = d.designer_id WHERE d.production_order_id = ? AND d.deleted_at IS NULL', [$id]),
            'links' => [
                'quotation' => $o['quotation_id'] ? $this->db->fetch('SELECT id, number, total FROM quotations WHERE id = ?', [$o['quotation_id']]) : null,
                'sales_order' => $o['sales_order_id'] ? $this->db->fetch('SELECT id, number, total FROM sales_orders WHERE id = ?', [$o['sales_order_id']]) : null,
                'invoice' => $o['invoice_id'] ? $this->db->fetch('SELECT id, number, total FROM invoices WHERE id = ?', [$o['invoice_id']]) : null,
                'sale' => $o['sale_id'] ? $this->db->fetch('SELECT id, number, total FROM sales WHERE id = ?', [$o['sale_id']]) : null,
            ],
            'revenue' => $this->revenue($o),
            'trackUrl' => \App\Services\TrackingService::productionUrl($id),
            'emails' => \App\Services\CustomerMailService::history('production_order', $id),
            'customerEmail' => \App\Services\CustomerMailService::customerEmail((int) $o['customer_id']),
            'deliveries' => $this->db->fetchAll('SELECT id, number, status, delivery_date FROM deliveries WHERE production_order_id = ? ORDER BY id DESC', [$id]),
            'materials' => $this->db->fetchAll('SELECT m.id, m.code, m.name, m.stock_quantity, u.symbol FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.deleted_at IS NULL AND m.is_active = 1 ORDER BY m.name'),
            'machines' => $this->machines(), 'users' => $this->users(), 'scripts' => [asset('js/production.js')],
            'breadcrumbs' => [['Production', 'production'], [$o['number'], null]],
        ]);
    }

    /** Chiffre d'affaires HT du document lié (pour la marge réelle). */
    private function revenue(array $o): ?float
    {
        foreach (['invoice_id' => 'invoices', 'sale_id' => 'sales', 'sales_order_id' => 'sales_orders', 'quotation_id' => 'quotations'] as $k => $t) {
            if ($o[$k]) {
                $r = $this->db->fetch("SELECT total, tax_total FROM {$t} WHERE id = ?", [$o[$k]]);
                if ($r) {
                    return round((float) $r['total'] - (float) $r['tax_total'], 2);
                }
            }
        }
        return null;
    }

    /** Changement de statut (formulaire ou AJAX depuis le Kanban). */
    public function status(int $id): void
    {
        $to = Request::string('status');
        try {
            ProductionService::setStatus($id, $to, Request::string('note') ?: null);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'status' => $to, 'label' => status_map('production')[$to][0] ?? $to]);
        }
        Session::flash('success', 'Statut mis à jour : ' . (status_map('production')[$to][0] ?? $to) . '.');
        $this->redirect('production/' . $id);
    }

    public function assign(int $id): void
    {
        $o = $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        $uid = Request::int('assigned_to') ?: null;
        $this->db->update('production_orders', ['assigned_to' => $uid], 'id = :id', ['id' => $id]);
        if ($uid && $uid !== Auth::id()) {
            \App\Services\NotificationService::create('production_new', 'Travail assigné : ' . $o['number'], $o['title'], 'production/' . $id, 'info', $uid, null, null, 'production_order', $id);
        }
        AuditLog::log('assign', 'production', 'production_order', $id, 'Ordre ' . $o['number'] . ' assigné');
        Session::flash('success', 'Responsable mis à jour.');
        $this->redirect('production/' . $id);
    }

    public function toggleItem(int $id, int $itemId): void
    {
        $this->db->query('UPDATE production_order_items SET is_done = 1 - is_done WHERE id = ? AND production_order_id = ?', [$itemId, $id]);
        $done = (int) $this->db->fetchColumn('SELECT is_done FROM production_order_items WHERE id = ?', [$itemId]);
        if (Request::isAjax()) {
            $c = $this->db->fetch('SELECT COUNT(*) AS n, SUM(is_done) AS d FROM production_order_items WHERE production_order_id = ?', [$id]);
            $this->json(['success' => true, 'done' => $done, 'total' => (int) $c['n'], 'finished' => (int) $c['d']]);
        }
        $this->redirect('production/' . $id);
    }

    public function consume(int $id): void
    {
        $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        try {
            ProductionService::consume($id, Request::int('material_id'), Request::decimal('quantity'), Request::int('machine_id') ?: null, Request::string('notes') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        Session::flash('success', 'Consommation enregistrée et déduite du stock.');
        $this->redirect('production/' . $id);
    }

    public function deduct(int $id): void
    {
        $o = $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        if ($o['materials_deducted_at']) {
            $this->fail('Les matières de la nomenclature ont déjà été déduites le ' . format_date($o['materials_deducted_at'], true) . '.', 'production/' . $id);
        }
        try {
            $n = $this->db->transaction(static fn() => ProductionService::deductMaterials($id));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        Session::flash($n ? 'success' : 'warning', $n ? $n . ' consommation(s) déduite(s) du stock selon la nomenclature des produits.' : 'Aucune matière à déduire : aucune nomenclature ni matière renseignée sur les lignes.');
        $this->redirect('production/' . $id);
    }

    public function deleteConsumption(int $id, int $cid): void
    {
        $c = $this->db->fetch('SELECT * FROM material_consumption WHERE id = ? AND production_order_id = ?', [$cid, $id]);
        if (!$c) {
            $this->redirect('production/' . $id);
        }
        try {
            $this->db->transaction(function () use ($c, $id): void {
                // Remet la matière en stock (mouvement d'ajustement positif)
                \App\Services\StockService::move('material', (int) $c['material_id'], (float) $c['quantity'], 'adjustment', null, 'production', $id, 'Annulation consommation #' . $c['id']);
                $this->db->query('DELETE FROM material_consumption WHERE id = ?', [$c['id']]);
                ProductionService::recalcCost($id);
            });
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        AuditLog::log('delete', 'production', 'material_consumption', (int) $c['id'], 'Consommation annulée, matière remise en stock');
        Session::flash('success', 'Consommation annulée : la matière est remise en stock.');
        $this->redirect('production/' . $id);
    }

    public function cancel(int $id): void
    {
        try {
            ProductionService::setStatus($id, 'cancelled', Request::string('note') ?: 'Annulé');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        Session::flash('success', 'Ordre annulé.');
        $this->redirect('production/' . $id);
    }

    public function delete(int $id): void
    {
        $o = $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        if ((int) $this->db->fetchColumn('SELECT COUNT(*) FROM material_consumption WHERE production_order_id = ?', [$id]) > 0) {
            $this->fail('Cet ordre a des consommations de matières enregistrées : annulez-le plutôt que de le supprimer.', 'production/' . $id);
        }
        $this->db->update('production_orders', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'production', 'production_order', $id, 'Ordre ' . $o['number'] . ' supprimé');
        Session::flash('success', 'Ordre de production supprimé.');
        $this->redirect('production');
    }

    /** Lance la production depuis un document commercial. */
    public function from(string $type, int $docId): void
    {
        $back = ['quotation' => 'quotations/', 'sales-order' => 'sales-orders/', 'invoice' => 'invoices/', 'sale' => 'sales/'][$type] ?? null;
        if ($back === null) {
            $this->redirect('production');
        }
        try {
            $id = match ($type) {
                'quotation' => ProductionService::fromQuotation($docId),
                'sales-order' => ProductionService::fromSalesOrder($docId),
                'invoice' => ProductionService::fromInvoice($docId),
                'sale' => ProductionService::fromSale($docId, true),
            };
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $back . $docId);
        }
        Session::flash('success', 'Ordre de production créé. Vérifiez l\'échéance et assignez-le à un opérateur.');
        $this->redirect('production/' . $id);
    }

    public function print(int $id): void
    {
        $o = $this->db->fetch(self::SELECT . ' WHERE po.id = ? AND po.deleted_at IS NULL', [$id]);
        if (!$o) {
            $this->redirect('production');
        }
        $this->view('production/print', [
            'title' => 'Bon de fabrication ' . $o['number'], 'o' => $o,
            'customer' => $this->db->fetch('SELECT full_name AS name, company_name, phone FROM customers WHERE id = ?', [$o['customer_id']]),
            'items' => $this->db->fetchAll('SELECT poi.*, mt.name AS material_name, ma.name AS machine_name FROM production_order_items poi LEFT JOIN materials mt ON mt.id = poi.material_id LEFT JOIN machines ma ON ma.id = poi.machine_id WHERE poi.production_order_id = ? ORDER BY poi.sort_order, poi.id', [$id]),
            'files' => $this->db->fetchAll('SELECT original_name, file_type FROM production_files WHERE production_order_id = ?', [$id]),
        ], 'print');
    }

    /** Fiche de suivi A5 avec QR code (atelier + client). ?pdf=1 pour le PDF A5. */
    public function sheet(int $id): void
    {
        $o = $this->db->fetch(self::SELECT . ' WHERE po.id = ? AND po.deleted_at IS NULL', [$id]);
        if (!$o) {
            $this->redirect('production');
        }
        $url = \App\Services\TrackingService::productionUrl($id);
        $data = [
            'title' => 'Fiche de suivi ' . $o['number'], 'o' => $o, 'trackUrl' => $url,
            'qr' => \App\Services\DocumentRenderer::qr($url),
            'customer' => $this->db->fetch('SELECT full_name AS name, company_name, phone, whatsapp, is_walk_in FROM customers WHERE id = ?', [$o['customer_id']]),
            'items' => $this->db->fetchAll('SELECT poi.*, mt.name AS material_name, ma.name AS machine_name, un.symbol AS unit_symbol FROM production_order_items poi
                LEFT JOIN materials mt ON mt.id = poi.material_id LEFT JOIN machines ma ON ma.id = poi.machine_id LEFT JOIN units un ON un.id = poi.unit_id
                WHERE poi.production_order_id = ? ORDER BY poi.sort_order, poi.id', [$id]),
            'refs' => array_filter([
                $o['sales_order_id'] ? 'BC ' . $this->db->fetchColumn('SELECT number FROM sales_orders WHERE id = ?', [$o['sales_order_id']]) : null,
                $o['invoice_id'] ? 'Facture ' . $this->db->fetchColumn('SELECT number FROM invoices WHERE id = ?', [$o['invoice_id']]) : null,
                $o['sale_id'] ? 'Ticket ' . $this->db->fetchColumn('SELECT number FROM sales WHERE id = ?', [$o['sale_id']]) : null,
                $o['quotation_id'] ? 'Devis ' . $this->db->fetchColumn('SELECT number FROM quotations WHERE id = ?', [$o['quotation_id']]) : null,
            ]),
        ];
        if (Request::get('pdf')) {
            $pdf = \App\Services\DocumentRenderer::pdfFromHtml(\App\Core\View::render('production/sheet', $data + ['forPdf' => true], null), 'portrait', 'A5');
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="suivi-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $o['number']) . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            exit;
        }
        echo \App\Core\View::render('production/sheet', $data + ['forPdf' => false], null);
        exit;
    }

    /** Envoi immédiat de l'avancement au client par e-mail. */
    public function email(int $id): void
    {
        try {
            \App\Services\CustomerMailService::sendManual('production_order', $id, Request::string('to'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        Session::flash('success', 'Avancement envoyé par e-mail au client.');
        $this->redirect('production/' . $id);
    }

    /* ------------------------------------------------------------------
       Fichiers (production et design) — stockage privé
       ------------------------------------------------------------------ */

    public function upload(int $id): void
    {
        $o = $this->findOrFail('production_orders', $id, 'production', 'Ordre de production');
        try {
            $this->storeFile('production', $id, ['production_order_id' => $id]);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 'production/' . $id);
        }
        AuditLog::log('upload', 'production', 'production_order', $id, 'Fichier ajouté à ' . $o['number']);
        Session::flash('success', 'Fichier ajouté.');
        $this->redirect('production/' . $id);
    }

    /** @return int id du fichier */
    public static function storeFile(string $folder, int $id, array $link, ?string $type = null): int
    {
        [$stored, $mime, $size, $original] = Uploader::privateFile('file', $folder . '/' . $id);
        $type ??= Request::string('file_type');
        return \App\Core\Database::instance()->insert('production_files', $link + [
            'file_type' => isset(self::FILE_TYPES[$type]) ? $type : 'attachment', 'original_name' => $original, 'stored_name' => $stored,
            'mime_type' => $mime, 'file_size' => $size, 'description' => mb_substr(Request::string('description'), 0, 255) ?: null, 'uploaded_by' => Auth::id(),
        ]);
    }

    public function file(int $fileId): void
    {
        $f = $this->db->fetch('SELECT * FROM production_files WHERE id = ?', [$fileId]);
        if ($f && !Auth::can($f['production_order_id'] ? 'production.view' : 'design.view') && !Auth::can('design.view')) {
            $this->authorize('production.view');
        }
        $path = $f ? BASE_PATH . '/storage/uploads/' . $f['stored_name'] : '';
        if (!$f || !preg_match('#^(production|design)/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $f['stored_name']) || !is_file($path)) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        $inline = in_array($f['mime_type'], ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'], true) && Request::get('inline');
        header('Content-Type: ' . ($inline ? $f['mime_type'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($f['original_name']) . '"; filename*=UTF-8\'\'' . rawurlencode($f['original_name']));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
        header('Cache-Control: private, max-age=600');
        readfile($path);
        exit;
    }

    public function deleteFile(int $fileId): void
    {
        $f = $this->db->fetch('SELECT * FROM production_files WHERE id = ?', [$fileId]);
        if (!$f) {
            $this->redirect('production');
        }
        $back = $f['production_order_id'] ? 'production/' . $f['production_order_id'] : 'design/' . $f['design_order_id'];
        if (!Auth::can($f['production_order_id'] ? 'production.edit' : 'design.manage')) {
            $this->authorize($f['production_order_id'] ? 'production.edit' : 'design.manage');
        }
        $path = BASE_PATH . '/storage/uploads/' . $f['stored_name'];
        if (preg_match('#^(production|design)/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $f['stored_name']) && is_file($path)) {
            @unlink($path);
        }
        $this->db->query('DELETE FROM production_files WHERE id = ?', [$fileId]);
        AuditLog::log('delete', 'production', 'production_file', $fileId, 'Fichier supprimé : ' . $f['original_name']);
        Session::flash('success', 'Fichier supprimé.');
        $this->redirect($back);
    }

    /* ------------------------------------------------------------------
       Rapport des consommations de matières
       ------------------------------------------------------------------ */
    public function consumption(): void
    {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('from')) ? Request::string('from') : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('to')) ? Request::string('to') : date('Y-m-d');
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        $extra = '';
        if (Request::int('material')) {
            $extra .= ' AND mc.material_id = ?';
            $params[] = Request::int('material');
        }
        if (Request::int('machine')) {
            $extra .= ' AND mc.machine_id = ?';
            $params[] = Request::int('machine');
        }
        $base = "FROM material_consumption mc JOIN materials mt ON mt.id = mc.material_id JOIN units un ON un.id = mt.unit_id LEFT JOIN machines ma ON ma.id = mc.machine_id LEFT JOIN production_orders po ON po.id = mc.production_order_id LEFT JOIN users u ON u.id = mc.user_id WHERE mc.created_at BETWEEN ? AND ?{$extra}";
        $this->view('production/consumption', [
            'title' => 'Consommations de matières', 'from' => $from, 'to' => $to, 'materialId' => Request::int('material'), 'machineId' => Request::int('machine'),
            'byMaterial' => $this->db->fetchAll("SELECT mt.id, mt.code, mt.name, un.symbol, SUM(mc.quantity) AS qty, SUM(mc.total_cost) AS cost, COUNT(*) AS n, mt.stock_quantity {$base} GROUP BY mt.id ORDER BY cost DESC, qty DESC", $params),
            'byMachine' => $this->db->fetchAll("SELECT COALESCE(ma.name, 'Sans machine') AS name, ma.id, SUM(mc.total_cost) AS cost, COUNT(*) AS n {$base} GROUP BY ma.id ORDER BY cost DESC", $params),
            'rows' => $this->db->fetchAll("SELECT mc.*, mt.name AS material_name, un.symbol, po.number, po.id AS po_id, ma.name AS machine_name, u.full_name {$base} ORDER BY mc.created_at DESC LIMIT 300", $params),
            'totals' => $this->db->fetch("SELECT COALESCE(SUM(mc.total_cost),0) AS cost, COUNT(*) AS n, COUNT(DISTINCT mc.production_order_id) AS orders {$base}", $params),
            'materials' => $this->db->fetchAll('SELECT id, name FROM materials WHERE deleted_at IS NULL ORDER BY name'),
            'machines' => $this->machines(),
            'breadcrumbs' => [['Production', 'production'], ['Consommations', null]],
        ]);
    }

    /* ------------------------------------------------------------------ */

    private function users(): array
    {
        return $this->db->fetchAll('SELECT u.id, u.full_name, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.deleted_at IS NULL AND u.is_active = 1 ORDER BY u.full_name');
    }

    private function machines(): array
    {
        return $this->db->fetchAll("SELECT id, code, name, status FROM machines WHERE deleted_at IS NULL AND is_active = 1 ORDER BY code");
    }
}
