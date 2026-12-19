<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Settings;
use App\Services\Portal\PortalAuth;
use App\Services\Portal\PortalOrders;
use Tests\Fixtures;
use Tests\Http;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * SMART ORDER PORTAL PRO par HTTP : inscription et connexion, catalogue, estimation AJAX, panier, envoi
 * de la demande avec fichiers (multipart), page de suivi, isolation entre clients, suivi public sans
 * données personnelles, arabe RTL, pages d'administration et permissions par rôle, CSRF.
 */
final class PortalHttpTest extends TestCase
{
    public function setUp(): void
    {
        Settings::set('portal_enabled', true, 'portal', 'bool');
        Settings::set('portal_registration', true, 'portal', 'bool');
        Settings::set('portal_require_verification', false, 'portal', 'bool');
        $this->db()->query('DELETE FROM portal_activity_logs');
        PortalAuth::reset();
    }

    private function register(Http $h, string $email, string $name): void
    {
        $h->get('client/register');
        $this->assertSame(200, $h->status);
        $h->post('client/register', ['full_name' => $name, 'company_name' => 'Société ' . $name, 'phone' => '0661234567', 'email' => $email,
            'password' => 'Portail#2026x', 'password_confirm' => 'Portail#2026x', 'terms' => '1']);
        $this->assertSame(302, $h->status, 'inscription');
        $this->assertMatches('#client/dashboard$#', $h->location());
    }

    private function noRawKeys(string $body, string $where): void
    {
        $this->assertSame(0, preg_match('/\bop\.(?:admin|err|k|set|status|tab|m|ps)\.[a-z_]+\b/', $body, $m), $where . ' : clé non traduite ' . ($m[0] ?? ''));
        $this->assertNotContains('Warning:', $body);
        $this->assertNotContains('Deprecated:', $body);
    }

    public function testCustomerOrdersWithFilesAndStaffHandlesRequest(): void
    {
        $email = 'http.' . bin2hex(random_bytes(3)) . '@example.test';
        $c = new Http();
        $c->get('client');
        $this->assertSame(200, $c->status);
        $this->assertContains('Impression grand format', $c->body);
        $this->noRawKeys($c->body, 'accueil');

        // Sans compte : le tableau de bord renvoie vers la connexion
        $c->get('client/dashboard');
        $this->assertSame(302, $c->status);
        $this->assertMatches('#client/login$#', $c->location());

        $this->register($c, $email, 'Karim Http');
        $c->get('client/dashboard');
        $this->assertSame(200, $c->status);
        $this->assertContains('Karim Http', $c->body);

        // Produit + estimation AJAX
        $c->get('client/p/cartes-de-visite');
        $this->assertSame(200, $c->status);
        $this->assertContains('id="op-config"', $c->body);
        $this->noRawKeys($c->body, 'produit');
        preg_match('/name="product_id" value="(\d+)"/', $c->body, $m);
        $pid = (int) ($m[1] ?? 0);
        $this->assertTrue($pid > 0, 'product_id');
        // Options cochées par défaut, comme les envoie le navigateur
        $opts = [];
        preg_match_all('/name="f\[(\d+)\]" value="(\d+)" checked/', $c->body, $mm, PREG_SET_ORDER);
        foreach ($mm as $x) {
            $opts['f[' . $x[1] . ']'] = $x[2];
        }
        $this->assertSame(2, count($opts), 'options par défaut');
        $c->post('client/estimate', ['product_id' => $pid, 'qty' => 500] + $opts, true, ['X-Requested-With' => 'XMLHttpRequest']);
        $d = $c->data();
        $this->assertTrue($d['success'] ?? false, 'estimation');
        $this->assertTrue(($d['ok'] ?? false) === true, 'estimation valide');
        $c->post('client/estimate', ['product_id' => $pid, 'qty' => 5] + $opts, true, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertTrue(($c->data()['ok'] ?? true) === false, 'quantité minimale refusée');

        // Panier puis commande avec deux fichiers en AJAX
        $c->post('client/cart', ['product_id' => $pid, 'qty' => 500, 'instructions' => 'Recto verso, logo en haut'] + $opts);
        $this->assertSame(302, $c->status);
        $c->get('client/cart');
        $this->assertSame(200, $c->status);
        $this->assertMatches('/name="files\[([a-f0-9]+)\]\[\]"/', $c->body);
        preg_match('/name="files\[([a-f0-9]+)\]\[\]"/', $c->body, $m);
        $key = $m[1];
        $pdf = PdfFixture::file(['w' => 85, 'h' => 55]);
        $png = PdfFixture::png(300, 200, 72);
        $c->upload('client/checkout', ['delivery_mode' => 'pickup', 'title' => 'Cartes boutique', 'terms' => '1', 'file_notes[' . $key . ']' => 'Version finale'],
            ['files[' . $key . '][0]' => [$pdf, 'application/pdf', 'carte.pdf'], 'files[' . $key . '][1]' => [$png, 'image/png', 'logo.png']]);
        $this->assertSame(302, $c->status, 'envoi');
        $this->assertMatches('#client/orders/([a-f0-9]{32})$#', $c->location());
        preg_match('#client/orders/([a-f0-9]{32})$#', $c->location(), $m);
        $token = $m[1];
        $r = $this->db()->fetch('SELECT * FROM portal_order_requests WHERE tracking_token = ?', [$token]);
        $this->assertSame('Cartes boutique', $r['title']);
        $this->assertSame(2, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM portal_order_files WHERE request_id = ?', [$r['id']]));
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM portal_order_files WHERE request_id = ? AND warnings LIKE '%low_resolution%'", [$r['id']]), 'logo 72 dpi signalé');

        $c->get('client/orders/' . $token);
        $this->assertSame(200, $c->status);
        $this->assertContains($r['number'], $c->body);
        $this->assertContains('data:image/png;base64', $c->body, 'QR code');
        $this->assertContains('carte.pdf', $c->body);
        $this->noRawKeys($c->body, 'commande');
        $fid = (int) $this->db()->fetchColumn('SELECT id FROM portal_order_files WHERE request_id = ? ORDER BY id LIMIT 1', [$r['id']]);
        $c->get('client/orders/' . $token . '/file/' . $fid . '?dl=1');
        $this->assertSame(200, $c->status);
        $this->assertSame('%PDF', substr($c->body, 0, 4));

        // Message du client
        $c->get('client/orders/' . $token);
        $c->post('client/orders/' . $token . '/message', ['body' => 'Pouvez-vous livrer vendredi ?']);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM portal_messages WHERE request_id = ? AND author_type = 'customer'", [$r['id']]));

        // Un autre client ne voit rien
        $o = new Http();
        $this->register($o, 'other.' . bin2hex(random_bytes(3)) . '@example.test', 'Autre Client');
        $o->get('client/orders/' . $token);
        $this->assertSame(404, $o->status);
        $o->get('client/orders/' . $token . '/file/' . $fid);
        $this->assertSame(404, $o->status);
        $o->get('client/orders');
        $this->assertNotContains($r['number'], $o->body);

        // Suivi public : étape sans données personnelles
        $p = new Http();
        $p->get('client/suivi/' . $token);
        $this->assertSame(200, $p->status);
        $this->assertContains($r['number'], $p->body);
        $this->assertNotContains('Karim', $p->body);
        $this->assertNotContains('carte.pdf', $p->body);
        $p->get('client/suivi/' . str_repeat('0', 31) . 'a');
        $this->assertSame(404, $p->status);

        // Arabe RTL
        $c->get('client');
        $c->post('client/lang', ['lang' => 'ar', 'back' => 'client/orders/' . $token]);
        $c->get('client/orders/' . $token);
        $this->assertContains('dir="rtl"', $c->body);
        $this->assertContains('طلبياتي', $c->body);
        $this->noRawKeys($c->body, 'commande AR');

        // Équipe : la demande apparaît dans le POS, le devis est créé puis envoyé
        $s = new Http();
        $s->login('t_designer');
        $s->get('portal/requests');
        $this->assertSame(200, $s->status);
        $this->assertContains($r['number'], $s->body);
        $s->get('portal/requests/' . $r['id']);
        $this->assertSame(200, $s->status);
        $this->assertContains('Pouvez-vous livrer vendredi', $s->body);
        $this->noRawKeys($s->body, 'fiche admin');
        $s->post('portal/requests/' . $r['id'] . '/message', ['body' => 'Oui, vendredi matin.']);
        $this->assertSame(302, $s->status);

        $a = new Http();
        $a->login('t_admin');
        $a->get('portal/requests/' . $r['id']);
        $a->post('portal/requests/' . $r['id'] . '/quote');
        $this->assertSame(302, $a->status);
        $this->assertMatches('#quotations/\d+/edit$#', $a->location());
        $req = PortalOrders::get((int) $r['id']);
        $this->assertTrue((int) $req['quotation_id'] > 0, 'devis POS créé');
        $a->get('portal/requests/' . $r['id']);
        $a->post('portal/requests/' . $r['id'] . '/send-quote', ['deposit_percent' => 50, 'message' => 'Voici votre devis']);
        $this->assertSame('quote_sent', PortalOrders::get((int) $r['id'])['status']);

        // Le client voit le devis et l'accepte : un seul bon de commande
        $c->post('client/lang', ['lang' => 'fr', 'back' => 'client']);
        $c->get('client/orders/' . $token . '?tab=quote');
        $this->assertContains('name="decision" value="accept"', $c->body);
        $c->post('client/orders/' . $token . '/quote', ['decision' => 'accept', 'signer' => 'Karim Http']);
        $this->assertSame('awaiting_approval', PortalOrders::get((int) $r['id'])['status'], 'devis consulté, accord sans case cochée refusé');
        $this->assertSame(null, PortalOrders::get((int) $r['id'])['sales_order_id']);
        $c->get('client/orders/' . $token);
        $c->post('client/orders/' . $token . '/quote', ['decision' => 'accept', 'signer' => 'Karim Http', 'agree' => '1']);
        $req = PortalOrders::get((int) $r['id']);
        $this->assertTrue((int) $req['sales_order_id'] > 0, 'bon de commande');
        $this->assertSame('awaiting_deposit', $req['status']);
        $c->get('client/orders/' . $token);
        $c->post('client/orders/' . $token . '/quote', ['decision' => 'accept', 'signer' => 'Karim Http', 'agree' => '1']);
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM sales_orders WHERE quotation_id = ?', [$req['quotation_id']]), 'un seul bon de commande');

        // Documents : le devis se télécharge, pas un autre document
        $c->get('client/orders/' . $token . '/doc/quotation/' . $req['quotation_id']);
        $this->assertSame(200, $c->status);
        $this->assertSame('%PDF', substr($c->body, 0, 4));
        $c->get('client/orders/' . $token . '/doc/quotation/' . ((int) $req['quotation_id'] + 999));
        $this->assertSame(404, $c->status);

        // Déclaration de paiement (CSRF exigé)
        $before = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM portal_payments WHERE request_id = ?', [$r['id']]);
        $c->post('client/orders/' . $token . '/pay', ['_csrf' => 'bad', 'amount' => '10', 'method' => 'transfer'], false);
        $this->assertSame($before, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM portal_payments WHERE request_id = ?', [$r['id']]), 'CSRF');
        $c->get('client/orders/' . $token . '?tab=payment');
        $c->upload('client/orders/' . $token . '/pay', ['amount' => (string) $req['deposit_required'], 'method' => 'transfer', 'reference' => 'VIR-778'],
            ['proof' => [$png, 'image/png', 'virement.png']]);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM portal_payments WHERE request_id = ? AND status = 'declared'", [$r['id']]));

        // Pages d'administration
        foreach (['portal', 'portal/requests?status=payment', 'portal/payments', 'portal/catalogue', 'portal/products/' . $this->db()->fetchColumn("SELECT id FROM portal_products WHERE slug = 'cartes-de-visite'"),
                  'portal/products/create', 'portal/customers', 'portal/templates', 'portal/settings'] as $page) {
            $a->get($page);
            $this->assertSame(200, $a->status, $page);
            $this->noRawKeys($a->body, $page);
        }
        $a->get('portal/payments');
        $this->assertContains('VIR-778', $a->body);

        // Permissions : la production consulte mais ne règle pas le portail
        $prod = new Http();
        $prod->login('t_production');
        $prod->get('portal/requests/' . $r['id']);
        $this->assertSame(200, $prod->status);
        $prod->get('portal/settings');
        $this->assertSame(403, $prod->status);
        $prod->get('portal/payments');
        $this->assertSame(403, $prod->status);
    }

    public function testDisabledPortalAndLoginThrottling(): void
    {
        $email = 'lock.' . bin2hex(random_bytes(3)) . '@example.test';
        $c = new Http();
        $this->register($c, $email, 'Client Verrou');
        $c->post('client/logout');
        for ($i = 0; $i < 5; $i++) {
            $c->get('client/login');
            $c->post('client/login', ['email' => $email, 'password' => 'mauvais-mot']);
        }
        $c->get('client/login');
        $c->post('client/login', ['email' => $email, 'password' => 'Portail#2026x']);
        $this->assertMatches('#client/login$#', $c->location(), 'compte verrouillé');

        Settings::set('portal_enabled', false, 'portal', 'bool');
        $x = new Http();
        $x->get('client');
        $this->assertSame(503, $x->status);
        Settings::set('portal_enabled', true, 'portal', 'bool');
    }
}
