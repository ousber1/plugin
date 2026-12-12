<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Services\DocumentRenderer;
use App\Services\OrderSlipService;

/**
 * Bons de retrait / reçus d'acompte remis au client (commande en délai ou acompte versé).
 */
final class OrderSlipController extends Controller
{
    private const FROM = 'FROM order_slips o JOIN customers c ON c.id = o.customer_id
        LEFT JOIN sales s ON s.id = o.sale_id LEFT JOIN invoices i ON i.id = o.invoice_id';

    /** Reste à payer à jour, calculé en SQL pour la liste. */
    private const LIVE_BALANCE = "CASE WHEN o.is_manual = 1 THEN GREATEST(0, o.total - o.deposit - o.final_payment)
        WHEN o.sale_id IS NOT NULL AND s.status IN ('completed','partially_refunded') THEN GREATEST(0, s.total - s.paid_amount)
        WHEN o.invoice_id IS NOT NULL AND i.status NOT IN ('draft','cancelled') THEN GREATEST(0, i.balance_due) ELSE o.balance END";

    public function index(): void
    {
        $status = Request::string('status', 'open');
        $status = isset(OrderSlipService::STATUSES[$status]) || $status === 'late' || $status === 'all' ? $status : 'open';
        $q = Request::string('q');
        $w = ['1=1'];
        $p = [];
        if ($status === 'late') {
            $w[] = "o.status = 'open' AND o.expected_date < CURDATE()";
        } elseif ($status !== 'all') {
            $w[] = 'o.status = :st';
            $p['st'] = $status;
        }
        if ($q !== '') {
            $q = explode('|', $q)[0]; // QR scanné
            $w[] = '(o.number = :q0 OR o.pickup_code = :q1 OR o.number LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4 OR o.contact_name LIKE :q5 OR o.contact_phone LIKE :q6 OR s.number = :q7 OR i.number = :q8)';
            $p += ['q0' => $q, 'q1' => strtoupper($q), 'q2' => "%{$q}%", 'q3' => "%{$q}%", 'q4' => "%{$q}%", 'q5' => "%{$q}%", 'q6' => "%{$q}%", 'q7' => $q, 'q8' => $q];
        }
        $where = implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . self::FROM . " WHERE {$where}", $p));
        $rows = $this->db->fetchAll('SELECT o.*, c.full_name, c.company_name, c.is_walk_in, s.number AS sale_number, i.number AS invoice_number, ' . self::LIVE_BALANCE . ' AS live_balance '
            . self::FROM . " WHERE {$where} ORDER BY (o.status = 'open') DESC, o.expected_date IS NULL, o.expected_date, o.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p);
        // Un seul résultat exact (scan du QR / saisie du code) : ouverture directe
        if ($q !== '' && count($rows) === 1 && (strcasecmp($rows[0]['number'], $q) === 0 || strcasecmp($rows[0]['pickup_code'], $q) === 0)) {
            $this->redirect('order-slips/' . $rows[0]['id']);
        }
        $this->view('order_slips/index', [
            'title' => 'Bons de retrait & acomptes', 'rows' => $rows, 'p' => $pg, 'status' => $status, 'q' => $q,
            'counts' => $this->db->fetch("SELECT SUM(status = 'open') AS open, SUM(status = 'open' AND expected_date < CURDATE()) AS late,
                SUM(status = 'open' AND expected_date = CURDATE()) AS today FROM order_slips"),
            'toCollect' => (float) $this->db->fetchColumn('SELECT COALESCE(SUM(' . self::LIVE_BALANCE . '), 0) ' . self::FROM . " WHERE o.status = 'open'"),
        ]);
    }

    public function create(): void
    {
        if (Request::int('manual') === 1) {
            $this->createManual();
            return;
        }
        $saleId = Request::int('sale') ?: null;
        $invoiceId = Request::int('invoice') ?: null;
        if ($existing = ($saleId || $invoiceId) ? OrderSlipService::openFor($saleId, $invoiceId) : null) {
            Session::flash('info', 'Un bon de retrait est déjà ouvert pour cette commande.');
            $this->redirect('order-slips/' . $existing['id']);
        }
        try {
            $src = OrderSlipService::source($saleId, $invoiceId);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'order-slips');
        }
        $this->view('order_slips/form', ['title' => 'Nouveau bon de retrait', 'src' => $src,
            'defaultDate' => OrderSlipService::defaultDate(),
            'breadcrumbs' => [['Bons de retrait', 'order-slips'], ['Nouveau', null]]]);
    }

    /** Bon manuel (sans ticket ni facture) : choix du client puis saisie des montants. */
    private function createManual(): void
    {
        $customerId = Request::int('customer') ?: (int) old('customer_id', 0);
        $customer = $customerId ? $this->db->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]) : null;
        $this->view('order_slips/manual', ['title' => 'Nouveau bon de retrait manuel', 'customer' => $customer,
            'walkInId' => OrderSlipService::walkInId(), 'methods' => OrderSlipService::methods(),
            'defaultDate' => OrderSlipService::defaultDate(),
            'breadcrumbs' => [['Bons de retrait', 'order-slips'], ['Nouveau (manuel)', null]]]);
    }

    public function store(): void
    {
        if (Request::post('manual')) {
            try {
                $id = OrderSlipService::createManual($_POST);
            } catch (\DomainException $e) {
                $this->fail($e->getMessage(), 'order-slips/create', ['manual' => 1, 'customer' => Request::int('customer_id')]);
            }
            Session::flash('success', 'Bon de retrait établi : imprimez-le et remettez-le au client.');
            $this->redirect('order-slips/' . $id, ['print' => 1]);
        }
        $saleId = Request::int('sale_id') ?: null;
        $invoiceId = Request::int('invoice_id') ?: null;
        try {
            $id = OrderSlipService::create($saleId, $invoiceId, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'order-slips/create', $saleId ? ['sale' => $saleId] : ['invoice' => $invoiceId]);
        }
        Session::flash('success', 'Bon de retrait établi : imprimez-le et remettez-le au client.');
        $this->redirect('order-slips/' . $id, ['print' => 1]);
    }

    private function load(int $id): array
    {
        try {
            return OrderSlipService::find($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'order-slips');
        }
    }

    public function show(int $id): void
    {
        $o = $this->load($id);
        $this->view('order_slips/show', [
            'title' => 'Bon ' . $o['number'], 'o' => $o, 'live' => OrderSlipService::live($o),
            'customer' => $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$o['customer_id']]),
            'sale' => $o['sale_id'] ? $this->db->fetch('SELECT id, number FROM sales WHERE id = ?', [$o['sale_id']]) : null,
            'invoice' => $o['invoice_id'] ? $this->db->fetch('SELECT id, number FROM invoices WHERE id = ?', [$o['invoice_id']]) : null,
            'people' => $this->db->fetch('SELECT (SELECT full_name FROM users WHERE id = ?) AS creator, (SELECT full_name FROM users WHERE id = ?) AS collector',
                [$o['created_by'], $o['collected_by']]),
            'breadcrumbs' => [['Bons de retrait', 'order-slips'], [$o['number'], null]],
        ]);
    }

    private function printData(array $o): array
    {
        return [
            'o' => $o, 'customer' => $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$o['customer_id']]),
            'ref' => $o['sale_id'] ? 'Ticket ' . $this->db->fetchColumn('SELECT number FROM sales WHERE id = ?', [$o['sale_id']])
                : ($o['invoice_id'] ? 'Facture ' . $this->db->fetchColumn('SELECT number FROM invoices WHERE id = ?', [$o['invoice_id']])
                : ($o['deposit_method_id'] ? 'Acompte : ' . $this->db->fetchColumn('SELECT name FROM payment_methods WHERE id = ?', [$o['deposit_method_id']]) : '')),
            'qr' => DocumentRenderer::qr($o['number']),
            'creator' => $this->db->fetchColumn('SELECT full_name FROM users WHERE id = ?', [$o['created_by']]),
        ];
    }

    /** A4 : exemplaire client + exemplaire agence (à découper). Impression ou PDF (?format=pdf). */
    public function print(int $id): void
    {
        $o = $this->load($id);
        $data = $this->printData($o) + ['title' => OrderSlipService::title($o) . ' ' . $o['number']];
        if (Request::string('format') === 'pdf') {
            $pdf = DocumentRenderer::pdfFromHtml(\App\Core\View::render('order_slips/print', $data + ['forPdf' => true], null), 'portrait');
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . (Request::get('download') ? 'attachment' : 'inline') . '; filename="bon-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $o['number']) . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            exit;
        }
        echo \App\Core\View::render('order_slips/print', $data, null);
        exit;
    }

    /** Ticket 80 / 58 mm pour l'imprimante du point de vente. */
    public function ticket(int $id): void
    {
        $o = $this->load($id);
        $width = Request::int('w') === 58 ? 58 : 80;
        echo \App\Core\View::render('order_slips/ticket', $this->printData($o) + ['title' => $o['number'], 'width' => $width], null);
        exit;
    }

    public function collect(int $id): void
    {
        try {
            OrderSlipService::collect($id, Request::string('collected_name'), (bool) Request::post('allow_unpaid'), Request::int('settle_method_id') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'order-slips/' . $id);
        }
        Session::flash('success', 'Retrait de la commande enregistré.');
        $this->redirect('order-slips/' . $id);
    }

    public function cancel(int $id): void
    {
        try {
            OrderSlipService::cancel($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'order-slips/' . $id);
        }
        Session::flash('success', 'Bon annulé.');
        $this->redirect('order-slips/' . $id);
    }
}
