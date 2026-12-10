<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/** Parcours caissier complet par HTTP : ouverture de caisse, vente AJAX, ticket, PDF. */
final class PosHttpTest extends TestCase
{
    public function testCashierSaleFlow(): void
    {
        $product = Fixtures::product(['selling_price' => 150, 'stock' => 10]);
        $h = new Http();
        $h->login('t_cashier');
        $h->get('cash');
        if (!\App\Services\CashService::openSession()) {
            $h->post('cash/open', ['opening_balance' => '300']);
            $this->assertSame(302, $h->status);
        }
        $this->assertSame(200, $h->get('pos')->status);
        $this->assertContains('posConfig', $h->body, 'Configuration du POS présente');

        $h->json('pos/checkout', ['items' => [['type' => 'product', 'product_id' => $product, 'quantity' => 2, 'unit_price' => 150]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 400]]]);
        $this->assertSame(200, $h->status, 'Vente acceptée : ' . $h->body);
        $sale = $h->data()['sale'] ?? [];
        $this->assertMoney(360, $sale['total'] ?? null);
        $this->assertMoney(40, $sale['change'] ?? null);
        $this->assertSame(8.0, Fixtures::stock('product', $product));

        $receipt = $h->get(parse_url((string) $sale['receipt_url'], PHP_URL_PATH) . '?' . (string) parse_url((string) $sale['receipt_url'], PHP_URL_QUERY));
        $this->assertSame(200, $receipt->status);
        $this->assertContains((string) $sale['number'], $receipt->body, 'Ticket imprimable');

        // Erreur métier : réponse 422 lisible, rien n'est enregistré
        $h->json('pos/checkout', ['items' => [['type' => 'product', 'product_id' => $product, 'quantity' => 99, 'unit_price' => 150]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 20000]]]);
        $this->assertSame(422, $h->status);
        $this->assertContains('Stock insuffisant', (string) ($h->data()['message'] ?? ''));
    }

    /** Plusieurs caisses encaissent en même temps : numéros uniques et stock exact (verrous). */
    public function testConcurrentSales(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->skip('Serveur de test multi-processus indisponible sous Windows');
        }
        $product = Fixtures::product(['selling_price' => 10, 'stock' => 30]);
        $clients = [];
        foreach (['t_cashier', 't_manager', 't_admin'] as $u) {
            for ($k = 0; $k < 4; $k++) {
                $c = new Http();
                $c->login($u);
                $c->get('pos');
                $clients[] = $c;
            }
        }
        if (!\App\Services\CashService::openSession()) {
            \App\Services\CashService::open(100);
        }
        $requests = [];
        foreach ($clients as $c) {
            $requests[] = [$c, 'pos/checkout', ['items' => [['type' => 'product', 'product_id' => $product, 'quantity' => 3, 'unit_price' => 10]],
                'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 36]]]];
        }
        $results = Http::parallel($requests); // 12 ventes de 3 pour 30 en stock : 10 acceptées, 2 refusées
        $ok = array_values(array_filter($results, static fn($r) => $r['status'] === 200));
        $refused = array_filter($results, static fn($r) => $r['status'] === 422);
        $this->assertSame(12, count($ok) + count($refused), 'Aucune erreur serveur : ' . json_encode(array_column($results, 'status')));
        $this->assertSame(10, count($ok), 'Ventes acceptées dans la limite du stock');
        $numbers = array_map(static fn($r) => $r['data']['sale']['number'], $ok);
        $this->assertSame(count($numbers), count(array_unique($numbers)), 'Numéros de ticket uniques');
        $this->assertSame(0.0, Fixtures::stock('product', $product), 'Stock jamais négatif');
        $moved = (float) $this->db()->fetchColumn("SELECT -SUM(quantity) FROM stock_movements WHERE product_id = ? AND movement_type = 'sale'", [$product]);
        $this->assertSame(30.0, $moved, 'Journal de stock cohérent');
    }

    public function testInvoicePdfDownload(): void
    {
        $inv = (int) $this->db()->fetchColumn("SELECT id FROM invoices WHERE status <> 'draft' ORDER BY id DESC LIMIT 1");
        if (!$inv) {
            $this->skip('Aucune facture (lancez aussi la suite integration)');
        }
        $h = new Http();
        $h->login('t_manager');
        $h->get('documents/invoice/' . $inv . '/pdf?download=1');
        $this->assertSame(200, $h->status);
        $this->assertContains('application/pdf', $h->headers['content-type'] ?? '');
        $this->assertContains('attachment', $h->headers['content-disposition'] ?? '');
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $q = (int) $this->db()->fetchColumn('SELECT MAX(id) FROM quotations');
        if ($q) {
            $this->assertSame('%PDF', substr($h->get('documents/quotation/' . $q . '/pdf')->body, 0, 4), 'Devis en PDF');
        }
        // Un designer n'a pas accès aux factures
        $d = new Http();
        $d->login('t_designer');
        $this->assertSame(403, $d->get('documents/invoice/' . $inv . '/pdf')->status, 'PDF de facture refusé sans droit');
    }
}
