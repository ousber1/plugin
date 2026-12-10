<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\PurchaseService;
use Tests\Fixtures;
use Tests\TestCase;

/** Achats : commande, réception partielle, coût moyen, facture et règlement fournisseur. */
final class PurchaseTest extends TestCase
{
    public function testOrderPartialReceptionInvoiceAndPayment(): void
    {
        $supplier = Fixtures::supplier();
        $m = Fixtures::material(['stock' => 0, 'unit_cost' => 0]);
        $order = PurchaseService::saveOrder(null, ['supplier_id' => $supplier, 'order_date' => date('Y-m-d')],
            [['type' => 'material', 'item_id' => $m, 'quantity' => 100, 'unit_cost' => 2.5, 'tax_rate' => 20]]);
        $o = $this->db()->fetch('SELECT * FROM purchase_orders WHERE id = ?', [$order]);
        $this->assertMoney(300, $o['total'], '100 × 2,50 × 1,2');
        $line = (int) $this->db()->fetchColumn('SELECT id FROM purchase_order_items WHERE purchase_order_id = ?', [$order]);

        PurchaseService::receive($order, [$line => 40]);
        $this->assertSame(40.0, Fixtures::stock('material', $m));
        $this->assertSame('partially_received', $this->db()->fetchColumn('SELECT status FROM purchase_orders WHERE id = ?', [$order]));
        $this->assertMoney(2.5, $this->db()->fetchColumn('SELECT unit_cost FROM materials WHERE id = ?', [$m]), 'Coût d\'achat HT');
        $this->assertThrows(fn() => PurchaseService::receive($order, [$line => 61]), \DomainException::class);
        PurchaseService::receive($order, [$line => 60]);
        $this->assertSame('received', $this->db()->fetchColumn('SELECT status FROM purchase_orders WHERE id = ?', [$order]));
        $this->assertSame(100.0, Fixtures::stock('material', $m));

        $inv = PurchaseService::invoiceFromOrder($order);
        $this->assertMoney(300, PurchaseService::balance($supplier), 'Dette fournisseur');
        PurchaseService::pay(['supplier_id' => $supplier, 'amount' => 100, 'payment_method_id' => Fixtures::methodId('card'), 'payment_date' => date('Y-m-d'), 'purchase_invoice_id' => $inv]);
        $this->assertMoney(200, PurchaseService::balance($supplier));
        $this->assertSame(100.0, Fixtures::stock('material', $m), 'La facture d\'une commande reçue n\'entre pas deux fois en stock');
    }

    public function testCashPaymentLeavesTheRegister(): void
    {
        Fixtures::openCash(1000);
        $session = \App\Services\CashService::openSession();
        $before = \App\Services\CashService::expectedCash((int) $session['id']);
        $supplier = Fixtures::supplier();
        PurchaseService::saveInvoice(null, ['supplier_id' => $supplier, 'invoice_date' => date('Y-m-d'), 'supplier_reference' => Fixtures::unique('FF')],
            [['type' => 'free', 'description' => 'Encre', 'quantity' => 1, 'unit_cost' => 100, 'tax_rate' => 20]]);
        PurchaseService::pay(['supplier_id' => $supplier, 'amount' => 120, 'payment_method_id' => Fixtures::methodId('cash'), 'payment_date' => date('Y-m-d')]);
        $this->assertMoney($before - 120, \App\Services\CashService::expectedCash((int) $session['id']));
        $this->assertMoney(0, PurchaseService::balance($supplier));
    }
}
