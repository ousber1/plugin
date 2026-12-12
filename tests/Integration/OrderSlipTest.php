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

    /** Bon manuel : montants saisis, acompte et solde encaissés sur le bon, mouvements de caisse en espèces. */
    public function testManualSlipWithCashDepositAndSettlement(): void
    {
        $session = Fixtures::openCash();
        $cash = \App\Services\CashService::expectedCash($session);
        $c = Fixtures::customer(['phone' => '0677000000']);
        $base = ['customer_id' => $c, 'total' => '1 500,00', 'deposit' => '500', 'deposit_method_id' => Fixtures::methodId('cash'),
            'description' => 'Enseigne lumineuse 2×0,5 m', 'expected_date' => date('Y-m-d', strtotime('+5 days'))];
        $this->assertThrows(fn() => OrderSlipService::createManual(['customer_id' => 0] + $base), \DomainException::class, 'client');
        $this->assertThrows(fn() => OrderSlipService::createManual(['total' => '0'] + $base), \DomainException::class, 'prix total');
        $this->assertThrows(fn() => OrderSlipService::createManual(['deposit' => '2000'] + $base), \DomainException::class, 'acompte');
        $this->assertThrows(fn() => OrderSlipService::createManual(['description' => ''] + $base), \DomainException::class, 'travaux');
        $this->assertThrows(fn() => OrderSlipService::createManual(['deposit_method_id' => 0] + $base), \DomainException::class, 'mode de paiement');

        $id = OrderSlipService::createManual($base);
        $o = OrderSlipService::find($id);
        $this->assertMatches('/^BR-\d{4}-\d{4}$/', $o['number'], 'Référence automatique');
        $this->assertSame(1, (int) $o['is_manual']);
        $this->assertMoney(1500, $o['total']);
        $this->assertMoney(500, $o['deposit']);
        $this->assertMoney(1000, $o['balance']);
        $this->assertSame('0677000000', $o['contact_phone']);
        $this->assertMoney($cash + 500, \App\Services\CashService::expectedCash($session), 'Acompte en espèces entré en caisse');
        $this->assertSame('REÇU D\'ACOMPTE & BON DE RETRAIT', OrderSlipService::title($o));

        // Retrait : solde encaissé au moment du retrait
        $this->assertThrows(fn() => OrderSlipService::collect($id, 'Client'), \DomainException::class, 'Reste à payer');
        OrderSlipService::collect($id, 'M. Client', false, Fixtures::methodId('cash'));
        $o = OrderSlipService::find($id);
        $this->assertSame('collected', $o['status']);
        $this->assertMoney(1000, $o['final_payment']);
        $this->assertMoney(0, OrderSlipService::live($o)['balance']);
        $this->assertMoney($cash + 1500, \App\Services\CashService::expectedCash($session), 'Solde entré en caisse');

        // Client comptoir : contact obligatoire, retrait impossible sans encaisser le solde
        $walk = ['customer_id' => OrderSlipService::walkInId(), 'deposit_method_id' => Fixtures::methodId('card')] + $base;
        $this->assertThrows(fn() => OrderSlipService::createManual($walk), \DomainException::class, 'Client comptoir');
        $w = OrderSlipService::createManual(['contact_name' => 'Youssef', 'contact_phone' => '0600112233'] + $walk);
        $this->assertMoney($cash + 1500, \App\Services\CashService::expectedCash($session), 'Carte : pas d\'espèces');
        $this->assertThrows(fn() => OrderSlipService::collect($w, 'Youssef', true), \DomainException::class, 'Client comptoir');

        // Commande payée intégralement : date de retrait obligatoire
        $this->assertThrows(fn() => OrderSlipService::createManual(['deposit' => '1500', 'expected_date' => ''] + $base), \DomainException::class, 'date de retrait');
        $full = OrderSlipService::createManual(['deposit' => '1500'] + $base);
        $this->assertSame('BON DE RETRAIT', OrderSlipService::title(OrderSlipService::find($full)));
        OrderSlipService::collect($full, 'Client');
        $this->assertSame('collected', OrderSlipService::find($full)['status']);
    }
}
