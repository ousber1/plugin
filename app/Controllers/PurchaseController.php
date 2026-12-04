<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Csv;
use App\Core\Paginator;
use App\Core\Receipt;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CashService;
use App\Services\PurchaseService;

/**
 * Achats : commandes fournisseurs, réceptions, factures fournisseurs, règlements, retours, relevés.
 */
final class PurchaseController extends Controller
{
    /** Lignes postées : item_type[], item_id[], description[], quantity[], unit_cost[], tax_rate[]. */
    private function postedItems(): array
    {
        $col = static fn(string $k): array => is_array($_POST[$k] ?? null) ? array_values($_POST[$k]) : [];
        $dec = static fn($v): float => (float) str_replace([' ', "\u{202f}", "\u{a0}", ','], ['', '', '', '.'], (string) $v);
        $types = $col('item_type');
        $ids = $col('item_id');
        $desc = $col('description');
        $qty = $col('quantity');
        $cost = $col('unit_cost');
        $tax = $col('tax_rate');
        $items = [];
        foreach ($qty as $i => $q) {
            $items[] = ['type' => (string) ($types[$i] ?? 'free'), 'item_id' => (int) ($ids[$i] ?? 0), 'description' => (string) ($desc[$i] ?? ''),
                'quantity' => $dec($q), 'unit_cost' => $dec($cost[$i] ?? 0), 'tax_rate' => $dec($tax[$i] ?? 0)];
        }
        return $items;
    }

    private function suppliers(): array
    {
        return $this->db->fetchAll('SELECT id, COALESCE(NULLIF(company, \'\'), name) AS name, payment_terms_days FROM suppliers WHERE deleted_at IS NULL AND is_active = 1 ORDER BY name');
    }

    private function methods(): array
    {
        return $this->db->fetchAll('SELECT id, name, affects_cash, requires_reference FROM payment_methods WHERE is_active = 1 AND is_credit = 0 ORDER BY sort_order');
    }

    private function period(): array
    {
        $from = Request::string('from');
        $to = Request::string('to');
        return [preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-01-01'), preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d')];
    }

    /** Lignes d'un document pour réafficher le formulaire. */
    private function linesFor(string $table, string $fk, int $id): array
    {
        return $this->db->fetchAll("SELECT l.*, IF(l.material_id IS NOT NULL, 'material', IF(l.product_id IS NOT NULL, 'product', 'free')) AS item_type,
            COALESCE(l.material_id, l.product_id) AS item_id, COALESCE(um.symbol, up.symbol) AS unit
            FROM {$table} l LEFT JOIN materials m ON m.id = l.material_id LEFT JOIN units um ON um.id = m.unit_id
            LEFT JOIN products p ON p.id = l.product_id LEFT JOIN units up ON up.id = p.unit_id WHERE l.{$fk} = ? ORDER BY l.id", [$id]);
    }

    /** Dernier prix connu d'une matière / d'un produit (chez ce fournisseur si possible). */
    public function price(): void
    {
        $type = Request::string('type');
        $id = Request::int('id');
        $supplier = Request::int('supplier');
        $price = null;
        $source = '';
        if ($type === 'material') {
            if ($supplier) {
                $price = $this->db->fetchColumn('SELECT price FROM supplier_material_prices WHERE supplier_id = ? AND material_id = ? ORDER BY valid_from DESC, id DESC LIMIT 1', [$supplier, $id]);
                $source = 'Dernier prix de ce fournisseur';
            }
            if ($price === false || $price === null) {
                $price = $this->db->fetchColumn('SELECT NULLIF(last_purchase_cost, 0) FROM materials WHERE id = ?', [$id]) ?: $this->db->fetchColumn('SELECT unit_cost FROM materials WHERE id = ?', [$id]);
                $source = 'Dernier coût d\'achat';
            }
        } elseif ($type === 'product') {
            $price = $this->db->fetchColumn('SELECT purchase_price FROM products WHERE id = ?', [$id]);
            $source = 'Prix d\'achat de la fiche produit';
        }
        Response::json(['success' => true, 'price' => $price !== false && $price !== null ? round((float) $price, 4) : null, 'source' => $source]);
    }

    /* ------------------------------------------------------------------
       Bons de commande
       ------------------------------------------------------------------ */

    public function index(): void
    {
        $status = Request::string('status');
        $supplier = Request::int('supplier');
        $q = Request::string('q');
        $w = ['1=1'];
        $p = [];
        if (isset(PurchaseService::ORDER_STATUSES[$status])) {
            $w[] = 'o.status = :st';
            $p['st'] = $status;
        } elseif ($status === 'open') {
            $w[] = "o.status IN ('draft','sent','partially_received')";
        }
        if ($supplier) {
            $w[] = 'o.supplier_id = :sup';
            $p['sup'] = $supplier;
        }
        if ($q !== '') {
            $w[] = '(o.number LIKE :q1 OR s.name LIKE :q2 OR s.company LIKE :q3)';
            $p += ['q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%"];
        }
        $where = implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) FROM purchase_orders o JOIN suppliers s ON s.id = o.supplier_id WHERE {$where}", $p));
        $this->view('purchases/index', [
            'title' => 'Commandes fournisseurs', 'p' => $pg, 'status' => $status, 'supplier' => $supplier, 'q' => $q, 'suppliers' => $this->suppliers(),
            'rows' => $this->db->fetchAll("SELECT o.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, (SELECT COUNT(*) FROM purchase_order_items WHERE purchase_order_id = o.id) AS n_items,
                (SELECT id FROM purchase_invoices WHERE purchase_order_id = o.id AND status <> 'cancelled' LIMIT 1) AS invoice_id
                FROM purchase_orders o JOIN suppliers s ON s.id = o.supplier_id WHERE {$where} ORDER BY o.order_date DESC, o.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p),
            'counts' => array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM purchase_orders GROUP BY status'), 'n', 'status'),
        ]);
    }

    public function create(): void
    {
        $lines = [];
        $supplier = Request::int('supplier');
        // Réapprovisionnement : matières sous le stock minimum du fournisseur
        if (Request::string('restock') && $supplier) {
            foreach ($this->db->fetchAll('SELECT m.id, m.name, m.min_stock, m.stock_quantity, u.symbol,
                    COALESCE((SELECT price FROM supplier_material_prices WHERE supplier_id = m.supplier_id AND material_id = m.id ORDER BY valid_from DESC, id DESC LIMIT 1), NULLIF(m.last_purchase_cost, 0), m.unit_cost) AS cost
                    FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.supplier_id = ? AND m.deleted_at IS NULL AND m.is_active = 1 AND m.stock_quantity < m.min_stock', [$supplier]) as $m) {
                $lines[] = ['item_type' => 'material', 'item_id' => $m['id'], 'description' => $m['name'], 'unit' => $m['symbol'],
                    'quantity' => max(1, round((float) $m['min_stock'] * 2 - (float) $m['stock_quantity'], 3)), 'unit_cost' => $m['cost'], 'tax_rate' => 20];
            }
        }
        $this->view('purchases/order_form', ['title' => 'Nouvelle commande fournisseur', 'o' => $supplier ? ['supplier_id' => $supplier] : null, 'lines' => $lines,
            'suppliers' => $this->suppliers(), 'breadcrumbs' => [['Achats', 'purchases'], ['Nouvelle commande', null]],
            'scripts' => [asset('js/purchases.js')]]);
    }

    public function store(): void
    {
        try {
            $id = PurchaseService::saveOrder(null, $_POST, $this->postedItems());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/create');
        }
        if (Request::string('send')) {
            PurchaseService::setOrderStatus($id, 'sent');
        }
        Session::flash('success', 'Commande fournisseur enregistrée.');
        $this->redirect('purchases/' . $id);
    }

    private function order(int $id): array
    {
        $o = $this->db->fetch('SELECT o.*, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier, s.company, s.phone, s.email, s.address, s.city, s.ice, u.full_name AS user_name
            FROM purchase_orders o JOIN suppliers s ON s.id = o.supplier_id LEFT JOIN users u ON u.id = o.user_id WHERE o.id = ?', [$id]);
        if (!$o) {
            $this->fail('Commande introuvable.', 'purchases');
        }
        return $o;
    }

    public function show(int $id): void
    {
        $o = $this->order($id);
        $this->view('purchases/order_show', [
            'title' => 'Commande ' . $o['number'], 'o' => $o, 'lines' => $this->linesFor('purchase_order_items', 'purchase_order_id', $id),
            'invoices' => $this->db->fetchAll('SELECT id, number, supplier_invoice_number, status, total, invoice_date FROM purchase_invoices WHERE purchase_order_id = ? ORDER BY id', [$id]),
            'receipts' => $this->db->fetchAll("SELECT sm.created_at, sm.quantity, sm.unit_cost, COALESCE(m.name, p.name) AS item, u.full_name FROM stock_movements sm
                LEFT JOIN materials m ON m.id = sm.material_id LEFT JOIN products p ON p.id = sm.product_id LEFT JOIN users u ON u.id = sm.user_id
                WHERE sm.reference_type = 'purchase_order' AND sm.reference_id = ? ORDER BY sm.id", [$id]),
            'breadcrumbs' => [['Achats', 'purchases'], [$o['number'], null]],
        ]);
    }

    public function edit(int $id): void
    {
        $o = $this->order($id);
        if (!in_array($o['status'], ['draft', 'sent'], true)) {
            $this->fail('Cette commande ne peut plus être modifiée.', 'purchases/' . $id);
        }
        $this->view('purchases/order_form', ['title' => 'Modifier la commande ' . $o['number'], 'o' => $o,
            'lines' => $this->linesFor('purchase_order_items', 'purchase_order_id', $id), 'suppliers' => $this->suppliers(),
            'breadcrumbs' => [['Achats', 'purchases'], [$o['number'], 'purchases/' . $id], ['Modifier', null]], 'scripts' => [asset('js/purchases.js')]]);
    }

    public function update(int $id): void
    {
        try {
            PurchaseService::saveOrder($id, $_POST, $this->postedItems());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/' . $id . '/edit');
        }
        Session::flash('success', 'Commande mise à jour.');
        $this->redirect('purchases/' . $id);
    }

    public function status(int $id): void
    {
        try {
            PurchaseService::setOrderStatus($id, Request::string('status'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/' . $id);
        }
        Session::flash('success', 'Statut de la commande mis à jour.');
        $this->redirect('purchases/' . $id);
    }

    public function receive(int $id): void
    {
        $q = [];
        foreach ((array) ($_POST['received'] ?? []) as $itemId => $v) {
            $q[(int) $itemId] = (float) str_replace([' ', ','], ['', '.'], (string) $v);
        }
        try {
            $n = PurchaseService::receive($id, $q, Request::string('note') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/' . $id);
        }
        Session::flash('success', $n . ' ligne(s) réceptionnée(s) : stock et coût moyen mis à jour.');
        $this->redirect('purchases/' . $id);
    }

    public function toInvoice(int $id): void
    {
        try {
            $iid = PurchaseService::invoiceFromOrder($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/' . $id);
        }
        Session::flash('success', 'Facture fournisseur créée : vérifiez le n° de facture du fournisseur, l\'échéance et joignez le justificatif.');
        $this->redirect('purchases/invoices/' . $iid . '/edit');
    }

    public function print(int $id): void
    {
        $o = $this->order($id);
        $this->printable('purchases/order_print', ['title' => 'Bon de commande ' . $o['number'], 'o' => $o,
            'lines' => $this->linesFor('purchase_order_items', 'purchase_order_id', $id),
            'docHeadRight' => '<div class="text-end"><div class="doc-title">BON DE COMMANDE</div><div class="fw-bold">' . e($o['number']) . '</div><div>Date : ' . e(format_date($o['order_date'])) . '</div></div>',
        ], 'bon-commande-' . $o['number']);
    }

    /* ------------------------------------------------------------------
       Factures fournisseurs
       ------------------------------------------------------------------ */

    private function invoiceWhere(): array
    {
        [$from, $to] = $this->period();
        $f = ['from' => $from, 'to' => $to, 'status' => Request::string('status'), 'supplier' => Request::int('supplier'), 'q' => Request::string('q')];
        $w = ['pi.invoice_date BETWEEN :from AND :to'];
        $p = ['from' => $from, 'to' => $to];
        if (isset(PurchaseService::INVOICE_STATUSES[$f['status']])) {
            $w[] = 'pi.status = :st';
            $p['st'] = $f['status'];
        } elseif ($f['status'] === 'open') {
            $w = ["pi.status IN ('unpaid','partial')"];
            $p = [];
        } elseif ($f['status'] === 'overdue') {
            $w = ["pi.status IN ('unpaid','partial')", 'pi.due_date < CURDATE()'];
            $p = [];
        }
        if ($f['supplier']) {
            $w[] = 'pi.supplier_id = :sup';
            $p['sup'] = $f['supplier'];
        }
        if ($f['q'] !== '') {
            $w[] = '(pi.number LIKE :q1 OR pi.supplier_invoice_number LIKE :q2 OR s.name LIKE :q3 OR s.company LIKE :q4)';
            $p += ['q1' => "%{$f['q']}%", 'q2' => "%{$f['q']}%", 'q3' => "%{$f['q']}%", 'q4' => "%{$f['q']}%"];
        }
        return [$f, implode(' AND ', $w), $p];
    }

    public function invoices(): void
    {
        PurchaseService::notifyDue();
        [$f, $where, $p] = $this->invoiceWhere();
        $from = 'FROM purchase_invoices pi JOIN suppliers s ON s.id = pi.supplier_id';
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) {$from} WHERE {$where}", $p));
        $this->view('purchases/invoices', [
            'title' => 'Factures fournisseurs', 'f' => $f, 'p' => $pg, 'suppliers' => $this->suppliers(),
            'rows' => $this->db->fetchAll("SELECT pi.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, pi.total - pi.paid_amount - pi.returned_amount AS due {$from} WHERE {$where}
                ORDER BY pi.invoice_date DESC, pi.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p),
            'totals' => $this->db->fetch("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN pi.status <> 'cancelled' THEN pi.total END), 0) AS total,
                COALESCE(SUM(CASE WHEN pi.status IN ('unpaid','partial') THEN pi.total - pi.paid_amount - pi.returned_amount END), 0) AS due {$from} WHERE {$where}", $p),
            'overdue' => $this->db->fetch("SELECT COUNT(*) AS n, COALESCE(SUM(total - paid_amount - returned_amount), 0) AS due FROM purchase_invoices WHERE status IN ('unpaid','partial') AND due_date < CURDATE()"),
        ]);
    }

    public function exportInvoices(): void
    {
        [, $where, $p] = $this->invoiceWhere();
        $rows = $this->db->fetchAll("SELECT pi.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, pi.total - pi.paid_amount - pi.returned_amount AS due FROM purchase_invoices pi
            JOIN suppliers s ON s.id = pi.supplier_id WHERE {$where} ORDER BY pi.invoice_date, pi.id", $p);
        foreach ($rows as &$r) {
            $r['status_fr'] = PurchaseService::INVOICE_STATUSES[$r['status']][0] ?? $r['status'];
            $r['date_fr'] = format_date($r['invoice_date']);
            $r['due_fr'] = format_date($r['due_date']);
            foreach (['subtotal', 'tax_total', 'total', 'paid_amount', 'returned_amount', 'due'] as $k) {
                $r[$k] = (float) $r[$k];
            }
        }
        unset($r);
        Csv::download('factures-fournisseurs-' . date('Y-m-d') . '.csv', ['number' => 'N° interne', 'supplier_invoice_number' => 'N° fournisseur', 'supplier' => 'Fournisseur',
            'date_fr' => 'Date', 'due_fr' => 'Échéance', 'subtotal' => 'Total HT', 'tax_total' => 'TVA', 'total' => 'Total TTC', 'paid_amount' => 'Payé',
            'returned_amount' => 'Retours', 'due' => 'Reste dû', 'status_fr' => 'Statut'], $rows);
    }

    public function createInvoice(): void
    {
        $this->view('purchases/invoice_form', ['title' => 'Nouvelle facture fournisseur', 'inv' => Request::int('supplier') ? ['supplier_id' => Request::int('supplier')] : null, 'lines' => [],
            'suppliers' => $this->suppliers(), 'breadcrumbs' => [['Factures fournisseurs', 'purchases/invoices'], ['Nouvelle', null]], 'scripts' => [asset('js/purchases.js')]]);
    }

    public function storeInvoice(): void
    {
        try {
            $file = Receipt::store('attachment', 'purchases');
            $id = PurchaseService::saveInvoice(null, $_POST, $this->postedItems(), $file);
        } catch (\DomainException | \RuntimeException $e) {
            $this->fail($e->getMessage(), 'purchases/invoices/create');
        }
        Session::flash('success', 'Facture fournisseur enregistrée.');
        $this->redirect('purchases/invoices/' . $id);
    }

    private function invoice(int $id): array
    {
        $inv = $this->db->fetch('SELECT pi.*, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier, s.payment_terms_days, o.number AS order_number, u.full_name AS user_name,
            pi.total - pi.paid_amount - pi.returned_amount AS due
            FROM purchase_invoices pi JOIN suppliers s ON s.id = pi.supplier_id LEFT JOIN purchase_orders o ON o.id = pi.purchase_order_id
            LEFT JOIN users u ON u.id = pi.user_id WHERE pi.id = ?', [$id]);
        if (!$inv) {
            $this->fail('Facture fournisseur introuvable.', 'purchases/invoices');
        }
        return $inv;
    }

    public function showInvoice(int $id): void
    {
        $inv = $this->invoice($id);
        $this->view('purchases/invoice_show', [
            'title' => 'Facture fournisseur ' . $inv['number'], 'inv' => $inv, 'lines' => $this->linesFor('purchase_invoice_items', 'purchase_invoice_id', $id),
            'payments' => $this->db->fetchAll('SELECT sp.*, pm.name AS method, u.full_name FROM supplier_payments sp JOIN payment_methods pm ON pm.id = sp.payment_method_id
                LEFT JOIN users u ON u.id = sp.user_id WHERE sp.purchase_invoice_id = ? ORDER BY sp.payment_date, sp.id', [$id]),
            'returns' => $this->db->fetchAll('SELECT * FROM supplier_returns WHERE purchase_invoice_id = ? ORDER BY id', [$id]),
            'methods' => $this->methods(), 'cashOpen' => (bool) CashService::openSession(),
            'breadcrumbs' => [['Factures fournisseurs', 'purchases/invoices'], [$inv['number'], null]],
        ]);
    }

    public function editInvoice(int $id): void
    {
        $inv = $this->invoice($id);
        $this->view('purchases/invoice_form', ['title' => 'Modifier la facture ' . $inv['number'], 'inv' => $inv,
            'lines' => $this->linesFor('purchase_invoice_items', 'purchase_invoice_id', $id), 'suppliers' => $this->suppliers(),
            'breadcrumbs' => [['Factures fournisseurs', 'purchases/invoices'], [$inv['number'], 'purchases/invoices/' . $id], ['Modifier', null]], 'scripts' => [asset('js/purchases.js')]]);
    }

    public function updateInvoice(int $id): void
    {
        $inv = $this->invoice($id);
        try {
            $file = Receipt::store('attachment', 'purchases');
            PurchaseService::saveInvoice($id, $_POST + ['purchase_order_id' => $inv['purchase_order_id']], $this->postedItems(), $file);
            if ($file && $inv['attachment']) {
                Receipt::delete($inv['attachment'], 'purchases');
            }
        } catch (\DomainException | \RuntimeException $e) {
            $this->fail($e->getMessage(), 'purchases/invoices/' . $id . '/edit');
        }
        Session::flash('success', 'Facture fournisseur mise à jour.');
        $this->redirect('purchases/invoices/' . $id);
    }

    public function cancelInvoice(int $id): void
    {
        try {
            PurchaseService::cancelInvoice($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/invoices/' . $id);
        }
        Session::flash('success', 'Facture fournisseur annulée.');
        $this->redirect('purchases/invoices/' . $id);
    }

    public function attachment(int $id): void
    {
        $inv = $this->db->fetch('SELECT attachment, number FROM purchase_invoices WHERE id = ?', [$id]);
        if (!$inv || !Receipt::send($inv['attachment'], 'purchases', 'facture-fournisseur-' . $inv['number'])) {
            $this->fail('Justificatif introuvable.', 'purchases/invoices');
        }
    }

    /* ------------------------------------------------------------------
       Règlements
       ------------------------------------------------------------------ */

    public function payments(): void
    {
        [$from, $to] = $this->period();
        $supplier = Request::int('supplier');
        $method = Request::int('method');
        $w = ['sp.payment_date BETWEEN :from AND :to'];
        $p = ['from' => $from, 'to' => $to];
        if ($supplier) {
            $w[] = 'sp.supplier_id = :sup';
            $p['sup'] = $supplier;
        }
        if ($method) {
            $w[] = 'sp.payment_method_id = :m';
            $p['m'] = $method;
        }
        $where = implode(' AND ', $w);
        $base = 'FROM supplier_payments sp JOIN suppliers s ON s.id = sp.supplier_id JOIN payment_methods pm ON pm.id = sp.payment_method_id
            LEFT JOIN purchase_invoices pi ON pi.id = sp.purchase_invoice_id LEFT JOIN users u ON u.id = sp.user_id';
        if (Request::string('export') && can('reports.export')) {
            $rows = $this->db->fetchAll("SELECT sp.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, pm.name AS method, pi.number AS invoice {$base} WHERE {$where} ORDER BY sp.payment_date, sp.id", $p);
            foreach ($rows as &$r) {
                $r['amount'] = (float) $r['amount'];
                $r['date_fr'] = format_date($r['payment_date']);
                $r['status_fr'] = $r['status'] === 'valid' ? 'Valide' : 'Annulé';
            }
            unset($r);
            Csv::download('reglements-fournisseurs-' . date('Y-m-d') . '.csv', ['number' => 'N°', 'date_fr' => 'Date', 'supplier' => 'Fournisseur', 'invoice' => 'Facture',
                'method' => 'Mode', 'reference' => 'Référence', 'amount' => 'Montant', 'status_fr' => 'Statut'], $rows);
        }
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) {$base} WHERE {$where}", $p));
        $this->view('purchases/payments', [
            'title' => 'Règlements fournisseurs', 'from' => $from, 'to' => $to, 'supplier' => $supplier, 'method' => $method, 'p' => $pg,
            'suppliers' => $this->suppliers(), 'methods' => $this->methods(), 'cashOpen' => (bool) CashService::openSession(),
            'rows' => $this->db->fetchAll("SELECT sp.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, pm.name AS method, pi.number AS invoice, u.full_name {$base} WHERE {$where}
                ORDER BY sp.payment_date DESC, sp.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p),
            'total' => (float) $this->db->fetchColumn("SELECT COALESCE(SUM(sp.amount), 0) {$base} WHERE {$where} AND sp.status = 'valid'", $p),
            'byMethod' => $this->db->fetchAll("SELECT pm.name, SUM(sp.amount) AS total {$base} WHERE {$where} AND sp.status = 'valid' GROUP BY pm.id ORDER BY total DESC", $p),
        ]);
    }

    public function pay(): void
    {
        $back = Request::string('back');
        $back = preg_match('#^(purchases/invoices/\d+|suppliers/\d+|purchases/payments|debts/suppliers)$#', $back) ? $back : 'purchases/payments';
        try {
            $ids = PurchaseService::pay($_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $back);
        }
        Session::flash('success', count($ids) > 1 ? 'Règlement enregistré et réparti sur ' . count($ids) . ' pièces (factures les plus anciennes d\'abord).' : 'Règlement enregistré.');
        $this->redirect($back);
    }

    public function cancelPayment(int $id): void
    {
        try {
            PurchaseService::cancelPayment($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/payments');
        }
        Session::flash('success', 'Règlement annulé.');
        $this->back('purchases/payments');
    }

    /* ------------------------------------------------------------------
       Retours
       ------------------------------------------------------------------ */

    public function returns(): void
    {
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) FROM supplier_returns'));
        $this->view('purchases/returns', [
            'title' => 'Retours fournisseurs', 'p' => $pg,
            'rows' => $this->db->fetchAll("SELECT r.*, COALESCE(NULLIF(s.company, ''), s.name) AS supplier, pi.number AS invoice, (SELECT COUNT(*) FROM supplier_return_items WHERE supplier_return_id = r.id) AS n_items
                FROM supplier_returns r JOIN suppliers s ON s.id = r.supplier_id LEFT JOIN purchase_invoices pi ON pi.id = r.purchase_invoice_id
                ORDER BY r.return_date DESC, r.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}"),
        ]);
    }

    public function createReturn(): void
    {
        $inv = Request::int('invoice') ? $this->db->fetch("SELECT * FROM purchase_invoices WHERE id = ? AND status <> 'cancelled'", [Request::int('invoice')]) : null;
        $lines = $inv ? array_values(array_filter($this->linesFor('purchase_invoice_items', 'purchase_invoice_id', (int) $inv['id']), static fn($l) => $l['item_type'] !== 'free')) : [];
        $this->view('purchases/return_form', ['title' => 'Nouveau retour fournisseur', 'inv' => $inv, 'lines' => $lines, 'suppliers' => $this->suppliers(),
            'invoices' => $this->db->fetchAll("SELECT pi.id, pi.number, pi.supplier_invoice_number, pi.supplier_id, COALESCE(NULLIF(s.company, ''), s.name) AS name FROM purchase_invoices pi JOIN suppliers s ON s.id = pi.supplier_id
                WHERE pi.status <> 'cancelled' ORDER BY pi.invoice_date DESC LIMIT 200"),
            'breadcrumbs' => [['Retours fournisseurs', 'purchases/returns'], ['Nouveau', null]], 'scripts' => [asset('js/purchases.js')]]);
    }

    public function storeReturn(): void
    {
        try {
            $id = PurchaseService::saveReturn($_POST, $this->postedItems());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/returns/create', Request::int('purchase_invoice_id') ? ['invoice' => Request::int('purchase_invoice_id')] : []);
        }
        Session::flash('success', 'Retour enregistré en brouillon : validez-le pour sortir le stock et constater l\'avoir.');
        $this->redirect('purchases/returns/' . $id);
    }

    public function showReturn(int $id): void
    {
        $r = $this->db->fetch('SELECT r.*, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier, pi.number AS invoice, u.full_name FROM supplier_returns r JOIN suppliers s ON s.id = r.supplier_id
            LEFT JOIN purchase_invoices pi ON pi.id = r.purchase_invoice_id LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ?', [$id]);
        if (!$r) {
            $this->fail('Retour introuvable.', 'purchases/returns');
        }
        $this->view('purchases/return_show', ['title' => 'Retour ' . $r['number'], 'r' => $r,
            'lines' => $this->db->fetchAll('SELECT ri.*, COALESCE(m.name, p.name) AS name, COALESCE(um.symbol, up.symbol) AS unit FROM supplier_return_items ri
                LEFT JOIN materials m ON m.id = ri.material_id LEFT JOIN units um ON um.id = m.unit_id LEFT JOIN products p ON p.id = ri.product_id
                LEFT JOIN units up ON up.id = p.unit_id WHERE ri.supplier_return_id = ?', [$id]),
            'breadcrumbs' => [['Retours fournisseurs', 'purchases/returns'], [$r['number'], null]]]);
    }

    public function validateReturn(int $id): void
    {
        try {
            PurchaseService::validateReturn($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/returns/' . $id);
        }
        Session::flash('success', 'Retour validé : stock mis à jour et avoir constaté.');
        $this->redirect('purchases/returns/' . $id);
    }

    public function cancelReturn(int $id): void
    {
        try {
            PurchaseService::cancelReturn($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'purchases/returns/' . $id);
        }
        Session::flash('success', 'Retour annulé.');
        $this->redirect('purchases/returns/' . $id);
    }

    /* ------------------------------------------------------------------
       Relevé fournisseur
       ------------------------------------------------------------------ */

    public function statement(int $id): void
    {
        $s = $this->findOrFail('suppliers', $id, 'suppliers', 'Fournisseur');
        [$from, $to] = $this->period();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $this->printable('purchases/statement', ['title' => 'Relevé fournisseur — ' . $s['name'], 's' => $s, 'from' => $from, 'to' => $to,
            'st' => PurchaseService::statement($id, $from, $to)], 'releve-fournisseur-' . $s['code'] . '-' . $to);
    }
}
