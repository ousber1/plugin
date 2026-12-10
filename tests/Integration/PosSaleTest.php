<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Settings;
use App\Services\CashService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\TestCase;

/** Point de vente : encaissement, contrôles serveur, crédit, annulation, retour. */
final class PosSaleTest extends TestCase
{
    private int $product;

    public function setUp(): void
    {
        Fixtures::openCash();
        $this->product = Fixtures::product(['selling_price' => 100, 'stock' => 20]);
    }

    private function cart(int $qty = 2, ?float $price = null): array
    {
        return [['type' => 'product', 'product_id' => $this->product, 'quantity' => $qty, 'unit_price' => $price ?? 100]];
    }

    public function testCashSaleWithChange(): void
    {
        $session = CashService::openSession();
        $expectedBefore = CashService::expectedCash((int) $session['id']);
        $r = SaleService::checkout(['items' => $this->cart(2), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 300]]]);
        $this->assertMoney(240, $r['total'], '2 × 100 HT + TVA 20 %');
        $this->assertMoney(60, $r['change'], 'Monnaie rendue');
        $this->assertMatches('/^[A-Z]+-\d{4}-\d+$/', $r['number'], 'Numérotation');
        $this->assertSame(18.0, Fixtures::stock('product', $this->product), 'Stock déduit');
        $sale = $this->db()->fetch('SELECT * FROM sales WHERE id = ?', [$r['id']]);
        $this->assertSame('completed', $sale['status']);
        $this->assertMoney(240, $sale['paid_amount']);
        $this->assertMoney(80, $sale['cost_total'], 'Coût 2 × 40');
        $paid = $this->db()->fetchColumn("SELECT SUM(amount) FROM payments WHERE sale_id = ? AND status = 'valid'", [$r['id']]);
        $this->assertMoney(240, $paid, 'Reçu net de la monnaie');
        $this->assertMoney($expectedBefore + 240, CashService::expectedCash((int) $session['id']), 'Caisse créditée du montant net');
    }

    public function testSequentialNumbers(): void
    {
        $cash = [['method_id' => Fixtures::methodId('cash'), 'amount' => 120]];
        $a = SaleService::checkout(['items' => $this->cart(1), 'payments' => $cash]);
        $b = SaleService::checkout(['items' => $this->cart(1), 'payments' => $cash]);
        $na = (int) substr(strrchr($a['number'], '-'), 1);
        $nb = (int) substr(strrchr($b['number'], '-'), 1);
        $this->assertSame($na + 1, $nb, 'Numéros consécutifs sans trou');
    }

    public function testTamperedPriceRefusedForCashier(): void
    {
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1, 1.0), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 1.2]]]),
            \DomainException::class);
        $this->assertSame(20.0, Fixtures::stock('product', $this->product), 'Rien n\'est enregistré');
    }

    public function testGlobalDiscountLimit(): void
    {
        Fixtures::actingAs('cashier');
        $max = (float) Settings::get('max_discount_percent', 20);
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1), 'discount_type' => 'percent', 'discount_value' => $max + 10,
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 200]]]), \DomainException::class);
    }

    public function testIncompletePaymentNeedsCreditRights(): void
    {
        // Client comptoir : pas de crédit
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 50]]]),
            \DomainException::class, 'client');
        // Client sans limite de crédit
        $c = Fixtures::customer(['credit_limit' => 0]);
        $this->assertThrows(fn() => SaleService::checkout(['customer_id' => $c, 'items' => $this->cart(1), 'payments' => []]), \DomainException::class, 'crédit');
        // Client avec limite suffisante : vente à crédit acceptée
        $c2 = Fixtures::customer(['credit_limit' => 1000]);
        $r = SaleService::checkout(['customer_id' => $c2, 'items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 20]]]);
        $this->assertMoney(100, $r['due'], 'Reste dû');
        $this->assertMoney(100, \App\Services\CustomerService::balance($c2), 'Solde client');
        // Dépassement de limite
        $this->assertThrows(fn() => SaleService::checkout(['customer_id' => $c2, 'items' => $this->cart(10), 'payments' => []]), \DomainException::class, 'limite');
    }

    public function testReferenceRequiredForTransfer(): void
    {
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('transfer'), 'amount' => 120]]]),
            \DomainException::class, 'Référence');
        $r = SaleService::checkout(['items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('transfer'), 'amount' => 120, 'reference' => 'VIR-1']]]);
        $this->assertMoney(0, $r['change']);
    }

    public function testNoChangeOnCardOverpayment(): void
    {
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('card'), 'amount' => 500]]]),
            \DomainException::class, 'monnaie');
    }

    public function testInsufficientStockRefused(): void
    {
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(50), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 6000]]]),
            \DomainException::class, 'Stock insuffisant');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM sales WHERE total > 5000"), 'Transaction annulée');
    }

    public function testCashierCannotCancelButManagerCan(): void
    {
        $r = SaleService::checkout(['items' => $this->cart(3), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 360]]]);
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => SaleService::cancel($r['id'], 'Erreur de saisie'), \DomainException::class, 'autorisé');
        Fixtures::actingAs('manager');
        SaleService::cancel($r['id'], 'Erreur de saisie');
        $this->assertSame('cancelled', $this->db()->fetchColumn('SELECT status FROM sales WHERE id = ?', [$r['id']]));
        $this->assertSame(20.0, Fixtures::stock('product', $this->product), 'Stock réintégré');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM payments WHERE sale_id = ? AND status = 'valid'", [$r['id']]));
    }

    public function testPartialReturn(): void
    {
        $r = SaleService::checkout(['items' => $this->cart(4), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 480]]]);
        $item = (int) $this->db()->fetchColumn('SELECT id FROM sale_items WHERE sale_id = ?', [$r['id']]);
        SaleService::processReturn($r['id'], [$item => 1], [$item => 1], Fixtures::methodId('cash'), 'Article défectueux');
        $this->assertSame('partially_refunded', $this->db()->fetchColumn('SELECT status FROM sales WHERE id = ?', [$r['id']]));
        $this->assertSame(17.0, Fixtures::stock('product', $this->product), '20 − 4 + 1');
        $this->assertMoney(120, $this->db()->fetchColumn('SELECT refunded_amount FROM sales WHERE id = ?', [$r['id']]));
    }

    public function testClosedCashRefusesSale(): void
    {
        $s = CashService::openSession();
        CashService::close((int) $s['id'], CashService::expectedCash((int) $s['id']), [], 'Fin de test');
        $this->assertThrows(fn() => SaleService::checkout(['items' => $this->cart(1), 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 120]]]),
            \DomainException::class, 'caisse est fermée');
        Fixtures::openCash();
    }
}
