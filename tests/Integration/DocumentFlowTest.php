<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\CreditNoteService;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\QuotationService;
use Tests\Fixtures;
use Tests\TestCase;

/** Devis → facture → paiements → avoir → annulation, avec les règles comptables. */
final class DocumentFlowTest extends TestCase
{
    private int $customer;
    private int $product;

    public function setUp(): void
    {
        Fixtures::openCash();
        $this->customer = Fixtures::customer();
        $this->product = Fixtures::product(['selling_price' => 500, 'stock' => 100]);
    }

    private function items(int $qty = 2): array
    {
        return [['type' => 'product', 'product_id' => $this->product, 'quantity' => $qty, 'unit_price' => 500]];
    }

    private function invoice(int $qty = 2): int
    {
        $id = InvoiceService::saveDraft(null, ['customer_id' => $this->customer, 'items' => $this->items($qty)]);
        InvoiceService::validate($id);
        return $id;
    }

    public function testQuotationTotalsAndNumber(): void
    {
        $q = QuotationService::save(null, ['customer_id' => $this->customer, 'items' => $this->items(2), 'discount_type' => 'percent', 'discount_value' => 10,
            'fees' => ['design_fees' => 100]]);
        $row = $this->db()->fetch('SELECT * FROM quotations WHERE id = ?', [$q]);
        $this->assertMatches('/^DEV-/', (string) $row['number']);
        $this->assertSame('draft', $row['status']);
        $this->assertMoney(900, (float) $row['subtotal'] - (float) $row['discount_total'], '1000 − 10 %');
        $this->assertMoney(100, $row['design_fees']);
        $this->assertTrue((float) $row['total'] > 1000, 'Total TTC avec frais');
        $this->assertCount(1, $this->db()->fetchAll('SELECT id FROM quotation_items WHERE quotation_id = ?', [$q]));
    }

    public function testWalkInCustomerRefusedOnDocuments(): void
    {
        $this->assertThrows(fn() => QuotationService::save(null, ['customer_id' => 1, 'items' => $this->items()]), \DomainException::class, 'client');
    }

    public function testQuotationToInvoiceKeepsTotals(): void
    {
        $q = QuotationService::save(null, ['customer_id' => $this->customer, 'items' => $this->items(3)]);
        $inv = InvoiceService::fromQuotation($q);
        $number = InvoiceService::validate($inv);
        $this->assertMatches('/^FAC-/', $number);
        $qt = (float) $this->db()->fetchColumn('SELECT total FROM quotations WHERE id = ?', [$q]);
        $it = $this->db()->fetch('SELECT * FROM invoices WHERE id = ?', [$inv]);
        $this->assertMoney($qt, $it['total'], 'Même total que le devis');
        $this->assertMoney(1800, $it['total'], '3 × 500 × 1,2');
        $this->assertSame('converted', $this->db()->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$q]));
        $this->assertSame(1, (int) $it['is_locked'], 'Facture validée verrouillée');
        $this->assertThrows(fn() => QuotationService::save($q, ['customer_id' => $this->customer, 'items' => $this->items(1)]), \DomainException::class, 'converti');
    }

    public function testValidatedInvoiceIsImmutable(): void
    {
        $inv = $this->invoice();
        $this->assertThrows(fn() => InvoiceService::saveDraft($inv, ['customer_id' => $this->customer, 'items' => $this->items(1)]), \DomainException::class, 'avoir');
        $this->assertThrows(fn() => InvoiceService::validate($inv), \DomainException::class, 'déjà validée');
    }

    public function testPartialThenFullPayment(): void
    {
        $inv = $this->invoice(); // 1 200 TTC
        $this->assertSame('unpaid', $this->db()->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$inv]));
        PaymentService::register($this->customer, 500, Fixtures::methodId('card'), date('Y-m-d'), null, null, [$inv => 500], []);
        $row = $this->db()->fetch('SELECT * FROM invoices WHERE id = ?', [$inv]);
        $this->assertSame('partial', $row['status']);
        $this->assertMoney(700, $row['balance_due']);
        $this->assertMoney(700, CustomerService::balance($this->customer), 'Solde client');
        PaymentService::register($this->customer, 700, Fixtures::methodId('cash'), date('Y-m-d'), null, null, [$inv => 700], []);
        $row = $this->db()->fetch('SELECT * FROM invoices WHERE id = ?', [$inv]);
        $this->assertSame('paid', $row['status']);
        $this->assertMoney(0, $row['balance_due']);
    }

    public function testOverAllocationRefusedAndAdvanceKept(): void
    {
        $inv = $this->invoice(1); // 600 TTC
        $this->assertThrows(fn() => PaymentService::register($this->customer, 900, Fixtures::methodId('card'), date('Y-m-d'), null, null, [$inv => 900], []),
            \DomainException::class, 'supérieur');
        $r = PaymentService::register($this->customer, 900, Fixtures::methodId('card'), date('Y-m-d'), null, null, [$inv => 600], []);
        $this->assertMoney(300, $r['advance'], 'Reliquat conservé en avance');
        $this->assertSame('paid', $this->db()->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$inv]));
        $this->assertThrows(fn() => PaymentService::register($this->customer, 10, Fixtures::methodId('card'), date('Y-m-d', strtotime('+2 days')), null, null, [], []),
            \DomainException::class, 'future');
    }

    public function testCancelledPaymentReopensInvoice(): void
    {
        $inv = $this->invoice(1);
        $r = PaymentService::register($this->customer, 600, Fixtures::methodId('card'), date('Y-m-d'), null, null, [$inv => 600], []);
        PaymentService::cancel((int) $r['ids'][0], 'Chèque rejeté');
        $this->assertSame('unpaid', $this->db()->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$inv]));
    }

    public function testPartialCreditNoteWithRestock(): void
    {
        $inv = $this->invoice(2);
        $stock = Fixtures::stock('product', $this->product);
        $item = (int) $this->db()->fetchColumn('SELECT id FROM invoice_items WHERE invoice_id = ?', [$inv]);
        $cn = CreditNoteService::create($inv, [$item => 1], 'Une pièce défectueuse', true, 'apply');
        $c = $this->db()->fetch('SELECT * FROM credit_notes WHERE id = ?', [$cn]);
        $this->assertMatches('/^AV-/', (string) $c['number']);
        $this->assertMoney(600, $c['total']);
        $row = $this->db()->fetch('SELECT * FROM invoices WHERE id = ?', [$inv]);
        $this->assertMoney(600, $row['balance_due'], 'Avoir imputé sur la facture');
        $this->assertSame($stock + 1, Fixtures::stock('product', $this->product), 'Retour en stock');
        $this->assertThrows(fn() => CreditNoteService::create($inv, [$item => 2], 'Trop', false, 'apply'), \DomainException::class, 'supérieure');
    }

    public function testCashierCannotIssueCreditNoteOrCancel(): void
    {
        $inv = $this->invoice(1);
        $item = (int) $this->db()->fetchColumn('SELECT id FROM invoice_items WHERE invoice_id = ?', [$inv]);
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => CreditNoteService::create($inv, [$item => 1], 'Test droits', false, 'apply'), \DomainException::class, 'autorisé');
        $this->assertThrows(fn() => InvoiceService::cancel($inv, 'Test droits'), \DomainException::class, 'autorisé');
    }

    public function testInvoiceCancellationCreatesCreditNote(): void
    {
        $inv = $this->invoice(1);
        InvoiceService::cancel($inv, 'Erreur de client');
        $this->assertSame('cancelled', $this->db()->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$inv]));
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM credit_notes WHERE invoice_id = ? AND status <> 'cancelled'", [$inv]),
            'Annulation neutralisée par un avoir (numérotation continue)');
        $this->assertMoney(0, CustomerService::balance($this->customer));
    }
}
