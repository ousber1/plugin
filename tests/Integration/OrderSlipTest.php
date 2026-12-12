<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\OrderSlipService;
use App\Services\PaymentService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\TestCase;

/** Bons de retrait / reçus d'acompte : montants, référence, code, retrait, solde. */
final class OrderSlipTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::openCash();
    }

    /** Vente de 3 × 100 HT (360 TTC) avec un acompte en espèces. */
    private function depositSale(int $customer, float $deposit): array
    {
        $p = Fixtures::product(['selling_price' => 100]);
        return SaleService::checkout(['customer_id' => $customer, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 3, 'unit_price' => 100, 'notes' => 'Kakemono 80×200']],
            'payments' => $deposit > 0 ? [['method_id' => Fixtures::methodId('cash'), 'amount' => $deposit]] : []]);
    }

    public function testDepositSlipAmountsReferenceAndCode(): void
    {
        $c = Fixtures::customer(['credit_limit' => 5000, 'phone' => '0612345678']);
        $sale = $this->depositSale($c, 100);
        $id = OrderSlipService::create($sale['id'], null, ['expected_date' => date('Y-m-d', strtotime('+3 days')), 'delay_reason' => 'Impression grand format']);
        $o = OrderSlipService::find($id);
        $this->assertMatches('/^BR-\d{4}-\d{4}$/', $o['number'], 'Référence générée automatiquement');
        $this->assertMatches('/^[A-HJ-NP-Z2-9]{6}$/', $o['pickup_code'], 'Code de retrait sans caractère ambigu');
        $this->assertMoney(360, $o['total'], 'Prix total');
        $this->assertMoney(100, $o['deposit'], 'Acompte');
        $this->assertMoney(260, $o['balance'], 'Reste à payer');
        $this->assertSame('0612345678', $o['contact_phone'], 'Téléphone repris de la fiche client');
        $this->assertContains('Kakemono 80×200', (string) $o['description'], 'Travaux repris des lignes');
        $this->assertSame('REÇU D\'ACOMPTE & BON DE RETRAIT', OrderSlipService::title($o));

        $next = OrderSlipService::create($this->depositSale($c, 50)['id'], null, []);
        $na = (int) substr($o['number'], -4);
        $this->assertSame($na + 1, (int) substr(OrderSlipService::find($next)['number'], -4), 'Numéros consécutifs');

        // Un seul bon ouvert par commande
        $this->assertThrows(fn() => OrderSlipService::create($sale['id'], null, []), \DomainException::class, 'déjà ouvert');

        // Retrait refusé tant que le solde n'est pas payé (sauf confirmation)
        $this->assertThrows(fn() => OrderSlipService::collect($id, 'Client'), \DomainException::class, 'Reste à payer');
        PaymentService::register($c, 260, Fixtures::methodId('card'), date('Y-m-d'), null, null, [], [$sale['id'] => 260]);
        $live = OrderSlipService::live(OrderSlipService::find($id));
        $this->assertMoney(0, $live['balance'], 'Solde à jour après règlement');
        $this->assertMoney(260, OrderSlipService::find($id)['balance'], 'Montant imprimé conservé');
        OrderSlipService::collect($id, 'Mme Client');
        $o = OrderSlipService::find($id);
        $this->assertSame('collected', $o['status']);
        $this->assertSame('Mme Client', $o['collected_name']);
        $this->assertThrows(fn() => OrderSlipService::collect($id, 'X'), \DomainException::class);

        // Retrait avec solde impayé : possible uniquement avec confirmation (client enregistré)
        OrderSlipService::collect($next, 'Client', true);
        $this->assertSame('collected', OrderSlipService::find($next)['status']);
    }

    public function testFullyPaidOrderNeedsPickupDate(): void
    {
        $p = Fixtures::product(['selling_price' => 100]);
        $sale = SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 100]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 120]]]);
        $this->assertThrows(fn() => OrderSlipService::create($sale['id'], null, ['contact_name' => 'Ali', 'contact_phone' => '0600000000']), \DomainException::class, 'date de retrait');
        $this->assertThrows(fn() => OrderSlipService::create($sale['id'], null, ['expected_date' => date('Y-m-d', strtotime('+1 day'))]), \DomainException::class, 'Client comptoir');
        $this->assertThrows(fn() => OrderSlipService::create($sale['id'], null, ['expected_date' => '2000-01-01', 'contact_name' => 'Ali', 'contact_phone' => '06']), \DomainException::class, 'passée');
        $id = OrderSlipService::create($sale['id'], null, ['expected_date' => date('Y-m-d', strtotime('+1 day')), 'contact_name' => 'Ali', 'contact_phone' => '0600000000']);
        $o = OrderSlipService::find($id);
        $this->assertMoney(120, $o['deposit']);
        $this->assertMoney(0, $o['balance']);
        $this->assertSame('BON DE RETRAIT', OrderSlipService::title($o), 'Commande payée : bon de retrait simple');
        $this->assertThrows(fn() => OrderSlipService::cancel($id, ''), \DomainException::class, 'motif');
        OrderSlipService::cancel($id, 'Doublon');
        $this->assertSame('cancelled', OrderSlipService::find($id)['status']);
        // Annulé : un nouveau bon peut être établi
        OrderSlipService::create($sale['id'], null, ['expected_date' => date('Y-m-d', strtotime('+2 days')), 'contact_name' => 'Ali', 'contact_phone' => '0600000000']);
    }

    public function testFromInvoiceAndRefusedSources(): void
    {
        $c = Fixtures::customer(['credit_limit' => 5000]);
        $sale = $this->depositSale($c, 0);
        $inv = \App\Services\InvoiceService::fromSale($sale['id']);
        $id = OrderSlipService::create(null, $inv, []);
        $o = OrderSlipService::find($id);
        $this->assertSame($inv, (int) $o['invoice_id']);
        $this->assertMoney(360, $o['total']);
        $this->assertMoney(360, $o['balance']);
        $this->assertThrows(fn() => OrderSlipService::create(null, null, []), \DomainException::class);
        $this->assertThrows(fn() => OrderSlipService::create(999999, null, []), \DomainException::class, 'introuvable');
    }
}
