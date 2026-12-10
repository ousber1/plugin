<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\QuotationService;
use App\Services\ResetService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\TestCase;

/** Scénarios métier avancés : acompte / solde, facture d'un ticket, m², packs, échéances, remise à zéro. */
final class AdvancedFlowTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::openCash();
    }

    public function testDepositThenBalanceInvoice(): void
    {
        $c = Fixtures::customer();
        $p = Fixtures::product(['selling_price' => 1000, 'stock' => 10]);
        $q = QuotationService::save(null, ['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 5, 'unit_price' => 1000]]]);
        $quoteTotal = (float) $this->db()->fetchColumn('SELECT total FROM quotations WHERE id = ?', [$q]); // 6 000 TTC
        $dep = InvoiceService::deposit($q, 30);
        InvoiceService::validate($dep);
        $this->assertMoney(1800, $this->db()->fetchColumn('SELECT total FROM invoices WHERE id = ?', [$dep]), 'Acompte 30 % TTC');
        $this->assertThrows(fn() => InvoiceService::deposit($q, 80), \DomainException::class, 'dépasserait');
        $this->assertThrows(fn() => InvoiceService::fromQuotation($q), \DomainException::class, 'solde');

        $bal = InvoiceService::balance($q);
        InvoiceService::validate($bal);
        $balTotal = (float) $this->db()->fetchColumn('SELECT total FROM invoices WHERE id = ?', [$bal]);
        $this->assertMoney($quoteTotal - 1800, $balTotal, 'Solde = devis − acomptes');
        $this->assertThrows(fn() => InvoiceService::balance($q), \DomainException::class, 'existe déjà');
        $this->assertMoney($quoteTotal, CustomerService::balance($c), 'Le client doit exactement le montant du devis');
    }

    public function testInvoiceFromPaidTicket(): void
    {
        $c = Fixtures::customer();
        $p = Fixtures::product(['selling_price' => 50]);
        $s = SaleService::checkout(['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 2, 'unit_price' => 50]],
            'payments' => [['method_id' => Fixtures::methodId('card'), 'amount' => 120]]]);
        $before = CustomerService::balance($c);
        $inv = InvoiceService::fromSale($s['id']);
        $row = $this->db()->fetch('SELECT * FROM invoices WHERE id = ?', [$inv]);
        $this->assertSame('paid', $row['status'], 'Le paiement du ticket solde la facture');
        $this->assertMoney(120, $row['total']);
        $this->assertMoney($before, CustomerService::balance($c), 'Pas de double comptage du ticket et de la facture');
        $this->assertThrows(fn() => InvoiceService::fromSale($s['id']), \DomainException::class, 'déjà été facturé');
        // CA : le ticket facturé n'est compté qu'une fois
        $n = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM ' . \App\Services\Analytics::revenueSql() . " r WHERE (r.source = 'sale' AND r.doc_id = ?) OR (r.source = 'invoice' AND r.doc_id = ?)", [$s['id'], $inv]);
        $this->assertSame(1, $n);
    }

    public function testCreditSaleSettledByPayment(): void
    {
        $c = Fixtures::customer(['credit_limit' => 5000]);
        $p = Fixtures::product(['selling_price' => 100]);
        $s = SaleService::checkout(['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 3, 'unit_price' => 100]], 'payments' => []]);
        $this->assertMoney(360, CustomerService::balance($c));
        PaymentService::register($c, 360, Fixtures::methodId('card'), date('Y-m-d'), null, null, [], [$s['id'] => 360]);
        $this->assertMoney(0, CustomerService::balance($c), 'Ticket à crédit soldé');
    }

    public function testAreaProductPricing(): void
    {
        $p = Fixtures::product(['unit_id' => Fixtures::unitId('m2'), 'selling_price' => 120, 'track_stock' => 0, 'stock' => 0, 'product_type' => 'print_job']);
        $s = SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 2, 'width' => 300, 'height' => 150, 'unit_price' => 120]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 1296]]]);
        // 3 m × 1,5 m × 2 = 9 m² × 120 = 1 080 HT, 1 296 TTC
        $this->assertMoney(1296, $s['total']);
        $item = $this->db()->fetch('SELECT * FROM sale_items WHERE sale_id = ?', [$s['id']]);
        $this->assertSame(9.0, (float) $item['quantity'], 'Quantité facturée en m²');
        $this->assertContains('300', (string) $item['description'], 'Dimensions dans la désignation');
        $this->assertThrows(fn() => SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 120]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 200]]]), \DomainException::class, 'largeur');
    }

    public function testPackDeductsComponentStock(): void
    {
        $a = Fixtures::product(['selling_price' => 30, 'stock' => 20]);
        $b = Fixtures::product(['selling_price' => 20, 'stock' => 20]);
        $pack = $this->db()->insert('packs', ['code' => Fixtures::unique('PK'), 'name' => 'Pack test', 'price' => 40, 'tax_id' => 1, 'is_active' => 1]);
        $this->db()->insert('pack_items', ['pack_id' => $pack, 'product_id' => $a, 'quantity' => 2]);
        $this->db()->insert('pack_items', ['pack_id' => $pack, 'product_id' => $b, 'quantity' => 1]);
        $s = SaleService::checkout(['items' => [['type' => 'pack', 'pack_id' => $pack, 'quantity' => 3, 'unit_price' => 40]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 144]]]);
        $this->assertMoney(144, $s['total']);
        $this->assertSame(14.0, Fixtures::stock('product', $a), '3 packs × 2');
        $this->assertSame(17.0, Fixtures::stock('product', $b), '3 packs × 1');
    }

    public function testOverdueAndExpiredRefresh(): void
    {
        $c = Fixtures::customer();
        $p = Fixtures::product();
        $inv = InvoiceService::saveDraft(null, ['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 100]],
            'issue_date' => date('Y-m-d', strtotime('-20 days')), 'due_date' => date('Y-m-d', strtotime('-5 days'))]);
        InvoiceService::validate($inv);
        InvoiceService::refreshOverdue();
        $this->assertSame('overdue', $this->db()->fetchColumn('SELECT status FROM invoices WHERE id = ?', [$inv]));
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'invoice_overdue' AND entity_id = ?", [$inv]) >= 1, 'Alerte de retard');

        $q = QuotationService::save(null, ['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 100]],
            'issue_date' => date('Y-m-d', strtotime('-40 days')), 'valid_until' => date('Y-m-d', strtotime('-1 day'))]);
        QuotationService::setStatus($q, 'sent');
        QuotationService::refreshExpired();
        $this->assertSame('expired', $this->db()->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$q]));
    }

    public function testResetSalesKeepsCatalogAndUsers(): void
    {
        $p = Fixtures::product(['stock' => 5]);
        SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 100]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 120]]]);
        $products = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM products');
        $users = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM users');
        $r = ResetService::run(['sales'], true);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM sales'));
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM invoices'));
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM payments'));
        $this->assertSame($products, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM products'), 'Catalogue conservé');
        $this->assertSame($users, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM users'), 'Utilisateurs conservés');
        $this->assertContains('/storage/backups/tests/', (string) \App\Services\BackupService::pathOf((string) $r['backup']), 'Copie de sécurité créée');
        // Numérotation repartie de 1
        Fixtures::openCash();
        $s = SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 100]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 120]]]);
        $this->assertMatches('/-0*1$/', $s['number'], 'Numérotation remise à 1');
        BackupTest::cleanup();
    }
}
