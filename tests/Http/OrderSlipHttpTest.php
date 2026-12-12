<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\OrderSlipService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/** Bon de retrait par HTTP : création depuis le ticket, A4 (2 exemplaires), PDF, ticket, recherche par code, retrait. */
final class OrderSlipHttpTest extends TestCase
{
    public function testSlipFromSaleThroughThePages(): void
    {
        Fixtures::openCash();
        $c = Fixtures::customer(['credit_limit' => 5000, 'phone' => '0661000000']);
        $p = Fixtures::product(['selling_price' => 500, 'track_stock' => 0]);
        $sale = SaleService::checkout(['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 500]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 200]]]);

        $h = new Http();
        $h->login('t_cashier');
        $this->assertContains('order-slips/create', $h->get('sales/' . $sale['id'])->body, 'Bouton sur la vente');
        $h->get('order-slips/create?sale=' . $sale['id']);
        $this->assertSame(200, $h->status);
        $this->assertContains('600,00', $h->body, 'Total 600 TTC');
        $this->assertContains('400,00', $h->body, 'Reste 400');
        $h->post('order-slips', ['sale_id' => $sale['id'], 'expected_date' => date('Y-m-d', strtotime('+2 days')), 'delay_reason' => 'Impression grand format',
            'contact_name' => 'Société Test', 'contact_phone' => '0661000000', 'description' => "1 × Bâche 3×1 m\nŒillets tous les 50 cm"]);
        $this->assertSame(302, $h->status);
        $this->assertMatches('#order-slips/(\d+)#', $h->location());
        preg_match('#order-slips/(\d+)#', $h->location(), $m);
        $o = OrderSlipService::find((int) $m[1]);

        $h->get('order-slips/' . $o['id']);
        $this->assertContains($o['pickup_code'], $h->body);
        $h->get('order-slips/' . $o['id'] . '/print');
        $this->assertSame(200, $h->status);
        $this->assertSame(2, substr_count($h->body, $o['number'] . '</div>'), 'Deux exemplaires');
        foreach (['Exemplaire client', 'Exemplaire agence', 'REÇU D&#039;ACOMPTE', '600,00', '200,00', '400,00', 'Deux cents dirhams', 'data:image/png;base64'] as $needle) {
            $this->assertContains($needle, $h->body, 'A4 : ' . $needle);
        }
        $h->get('order-slips/' . $o['id'] . '/print?format=pdf');
        $this->assertSame('%PDF', substr($h->body, 0, 4), 'PDF généré');
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $h->body), 'PDF sur une seule page A4');
        $h->get('order-slips/' . $o['id'] . '/ticket');
        $this->assertContains('RESTE À PAYER', $h->body, 'Ticket 80 mm');
        $this->assertContains($o['pickup_code'], $h->body);

        // Recherche par code de retrait (ou QR scanné) : ouverture directe du bon
        $h->get('order-slips?q=' . strtolower($o['pickup_code']));
        $this->assertSame(302, $h->status);
        $this->assertContains('order-slips/' . $o['id'], $h->location());
        $h->get('order-slips?q=' . urlencode($o['number']));
        $this->assertContains('order-slips/' . $o['id'], $h->location());
        $this->assertSame(200, $h->get('order-slips?status=late')->status);

        // Retrait : refusé avec solde, accepté avec confirmation
        $h->get('order-slips/' . $o['id']);
        $h->post('order-slips/' . $o['id'] . '/collect', ['collected_name' => 'M. Test']);
        $this->assertSame('open', OrderSlipService::find($o['id'])['status']);
        $h->get('order-slips/' . $o['id']);
        $h->post('order-slips/' . $o['id'] . '/collect', ['collected_name' => 'M. Test', 'allow_unpaid' => '1']);
        $this->assertSame('collected', OrderSlipService::find($o['id'])['status']);

        $d = new Http();
        $d->login('t_designer');
        $this->assertSame(403, $d->get('order-slips')->status, 'Réservé aux utilisateurs du POS');
    }

    public function testManualSlipThroughThePages(): void
    {
        Fixtures::openCash();
        $c = Fixtures::customer(['phone' => '0662000000']);
        $h = new Http();
        $h->login('t_cashier');
        $this->assertContains('manual=1', $h->get('order-slips')->body, 'Bouton « Nouveau bon manuel »');
        $this->assertSame(200, $h->get('order-slips/create?manual=1')->status);
        $this->assertContains('Client comptoir', $h->body);
        $h->get('order-slips/create?manual=1&customer=' . $c);
        $this->assertSame(200, $h->status);
        $this->assertContains('name="total"', $h->body);
        $h->post('order-slips', ['manual' => '1', 'customer_id' => $c, 'total' => '800', 'deposit' => '300', 'deposit_method_id' => Fixtures::methodId('cash'),
            'description' => 'Panneau Dibond 1×1 m', 'expected_date' => date('Y-m-d', strtotime('+2 days'))]);
        $this->assertSame(302, $h->status);
        preg_match('#order-slips/(\d+)#', $h->location(), $m);
        $o = OrderSlipService::find((int) $m[1]);
        $this->assertSame(1, (int) $o['is_manual']);
        $this->assertContains('Bon manuel', $h->get('order-slips/' . $o['id'])->body);
        $this->assertContains('settle_method_id', $h->body, 'Encaissement du solde au retrait');
        $h->get('order-slips/' . $o['id'] . '/print');
        foreach (['800,00', '300,00', '500,00', 'Trois cents dirhams', 'Acompte : '] as $needle) {
            $this->assertContains($needle, $h->body, 'A4 : ' . $needle);
        }
        $h->get('order-slips/' . $o['id']);
        $h->post('order-slips/' . $o['id'] . '/collect', ['collected_name' => 'M. Test', 'settle_method_id' => Fixtures::methodId('cash')]);
        $o = OrderSlipService::find($o['id']);
        $this->assertSame('collected', $o['status']);
        $this->assertMoney(500, $o['final_payment']);
        $this->assertContains('Manuel', $h->get('order-slips?status=collected')->body);

        // Erreur de saisie : retour au formulaire avec message
        $h->post('order-slips', ['manual' => '1', 'customer_id' => $c, 'total' => '100', 'deposit' => '500', 'deposit_method_id' => Fixtures::methodId('cash'), 'description' => 'X']);
        $this->assertContains('manual=1', $h->location());
    }
}
