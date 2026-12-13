<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\InvoiceService;
use App\Services\ProductionService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * Bons de livraison et suivi par HTTP : générateur depuis la facture (livraison partielle), bon manuel,
 * impression A4 / A5 / PDF avec QR, fiche de suivi A5 de production, page publique sans prix ni connexion,
 * permissions et protection CSRF.
 */
final class DeliveryHttpTest extends TestCase
{
    public function testDeliveryNoteFromInvoiceThroughThePages(): void
    {
        Fixtures::actingAs('admin');
        Fixtures::openCash();
        $c = Fixtures::customer(['address' => '5 bd Zerktouni', 'city' => 'Casablanca', 'phone' => '0661000000']);
        $p = Fixtures::product(['selling_price' => 120, 'track_stock' => 0, 'name' => 'Roll-up 85×200']);
        $sale = SaleService::checkout(['customer_id' => $c, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 8, 'unit_price' => 120]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 2000]]]);
        $inv = InvoiceService::fromSale($sale['id']);
        $line = (int) $this->db()->fetchColumn('SELECT id FROM invoice_items WHERE invoice_id = ?', [$inv]);

        $h = new Http();
        $h->login('t_cashier');
        $this->assertContains('deliveries/create?from=invoice', $h->get('invoices/' . $inv)->body, 'Bouton sur la facture');
        $h->get('deliveries/create?from=invoice&id=' . $inv);
        $this->assertSame(200, $h->status);
        $this->assertContains('Roll-up 85×200', $h->body);
        $this->assertContains('5 bd Zerktouni, Casablanca', $h->body, 'Adresse pré-remplie');
        // Plus que le restant : refusé, rien n'est créé
        $h->post('deliveries', ['source_type' => 'invoice', 'source_id' => $inv, 'delivery_date' => date('Y-m-d'),
            'items' => [['source_item_id' => $line, 'description' => 'Roll-up', 'quantity' => 9]]]);
        $this->assertSame(302, $h->status);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM deliveries WHERE invoice_id = ?', [$inv]));
        // Sans jeton CSRF : refusé
        $h->post('deliveries', ['source_type' => 'invoice', 'source_id' => $inv, 'items' => [['source_item_id' => $line, 'description' => 'x', 'quantity' => 1]]], false);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM deliveries WHERE invoice_id = ?', [$inv]), 'CSRF');
        // Livraison partielle 5 / 8
        $h->post('deliveries', ['source_type' => 'invoice', 'source_id' => $inv, 'delivery_date' => date('Y-m-d'), 'driver_name' => 'Livreur interne',
            'items' => [['source_item_id' => $line, 'description' => 'Roll-up 85×200', 'quantity' => '5']]]);
        $this->assertMatches('#deliveries/(\d+)#', $h->location());
        preg_match('#deliveries/(\d+)#', $h->location(), $m);
        $id = (int) $m[1];
        $dn = $this->db()->fetch('SELECT * FROM deliveries WHERE id = ?', [$id]);

        $h->get('deliveries/' . $id);
        $this->assertSame(200, $h->status);
        $this->assertContains($dn['number'], $h->body);
        $this->assertContains('/t/' . $dn['tracking_token'], $h->body, 'Lien de suivi');
        foreach (['a4' => 'Imprimer (A4)', 'a5' => 'Imprimer (A5)'] as $fmt => $label) {
            $h->get('deliveries/' . $id . '/print?format=' . $fmt);
            $this->assertSame(200, $h->status);
            foreach (['BON DE <span>LIVRAISON</span>', $dn['number'], 'data:image/png;base64', $label, 'Réception client'] as $needle) {
                $this->assertContains($needle, $h->body, $fmt . ' : ' . $needle);
            }
            $this->assertNotContains('120,00', $h->body, 'Aucun prix sur le bon de livraison');
        }
        $h->get('deliveries/' . $id . '/print?format=a5&pdf=1');
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertTrue((bool) preg_match('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+(419\.5\d*)\s+(595\.2\d*)#', $h->body), 'PDF au format A5');
        // Formulaire suivant : il reste 3
        $h->get('deliveries/create?from=invoice&id=' . $inv);
        $this->assertContains('reste 3', $h->body);

        // Recherche par QR (lien complet) : ouverture directe
        $h->get('deliveries?q=' . urlencode('https://exemple.ma/t/' . $dn['tracking_token']));
        $this->assertContains('deliveries/' . $id, $h->location());

        // Expédier puis livrer
        $h->post('deliveries/' . $id . '/ship', ['driver_name' => 'Hamid']);
        $this->assertSame('in_delivery', $this->db()->fetchColumn('SELECT status FROM deliveries WHERE id = ?', [$id]));
        $h->post('deliveries/' . $id . '/deliver', ['recipient_name' => 'Mme Bennani', 'delivered_at' => date('Y-m-d\TH:i')]);
        $row = $this->db()->fetch('SELECT status, recipient_name FROM deliveries WHERE id = ?', [$id]);
        $this->assertSame(['delivered', 'Mme Bennani'], [$row['status'], $row['recipient_name']]);

        // Suivi public : sans connexion, sans prix
        $pub = new Http();
        $pub->get('t/' . $dn['tracking_token']);
        $this->assertSame(200, $pub->status);
        $this->assertContains('Votre commande a été livrée', $pub->body);
        $this->assertContains('Mme Bennani', $pub->body);
        $this->assertNotContains('120,00', $pub->body);
        $this->assertNotContains('Ouvrir la fiche interne', $pub->body, 'Pas de lien interne pour le public');
        $this->assertContains('noindex', $pub->body);
        $this->assertSame(404, $pub->get('t/' . str_repeat('a', 32))->status, 'Jeton inconnu');
        $this->assertSame(404, $pub->get('t/abc')->status);
        // Le personnel connecté voit le lien vers la fiche interne
        $this->assertContains('Ouvrir la fiche interne', $h->get('t/' . $dn['tracking_token'])->body);
    }

    public function testManualNoteProductionSheetAndPermissions(): void
    {
        Fixtures::actingAs('admin');
        $c = Fixtures::customer(['full_name' => 'Youssef Idrissi', 'company_name' => 'Atlas Events']);
        $po = ProductionService::save(null, ['customer_id' => $c, 'title' => 'Bâches événement', 'priority' => 'urgent', 'instructions' => 'Œillets tous les 50 cm'],
            [['description' => 'Bâche 400×200', 'quantity' => 3, 'width' => 400, 'height' => 200]]);
        $token = (string) $this->db()->fetchColumn('SELECT tracking_token FROM production_orders WHERE id = ?', [$po]);

        $h = new Http();
        $h->login('t_production');
        $h->get('production/' . $po);
        $this->assertContains('production/' . $po . '/sheet', $h->body, 'Bouton fiche de suivi A5');
        $this->assertContains('/t/' . $token, $h->body);
        $h->get('production/' . $po . '/sheet');
        $this->assertSame(200, $h->status);
        foreach (['size: A5', 'Fiche de suivi', 'Bâches événement', 'URGENT', 'Œillets tous les 50 cm', 'Contrôle qualité', 'data:image/png;base64', '/t/' . $token] as $needle) {
            $this->assertContains($needle, $h->body, 'Fiche A5 : ' . $needle);
        }
        $h->get('production/' . $po . '/sheet?pdf=1');
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertTrue((bool) preg_match('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+(419\.5\d*)\s+(595\.2\d*)#', $h->body), 'PDF A5');
        // Changement de statut → page publique à jour
        $h->post('production/' . $po . '/status', ['status' => 'production']);
        $pub = (new Http())->get('t/' . $token);
        $this->assertContains('Votre commande est en cours de fabrication', $pub->body);
        $this->assertContains('Atlas Events', $pub->body);
        $this->assertNotContains('Idrissi', $pub->body, 'Pas le nom complet du client');

        // Bon manuel depuis la page
        $h->get('deliveries/create?customer=' . $c);
        $this->assertSame(200, $h->status);
        $h->post('deliveries', ['customer_id' => $c, 'delivery_date' => date('Y-m-d'), 'contact_name' => 'Youssef',
            'items' => [['description' => 'Bâche 400×200', 'dimensions' => '400 × 200 cm', 'unit' => 'pcs', 'quantity' => '3'], ['description' => '', 'quantity' => '']]]);
        $this->assertMatches('#deliveries/\d+#', $h->location());

        // Permissions : le rôle stock n'a pas accès ; le caissier ne peut pas annuler
        $s = new Http();
        $s->login('t_stock');
        $this->assertSame(403, $s->get('deliveries')->status);
        $this->assertSame(403, $s->get('production/' . $po . '/sheet')->status);
        $id = (int) $this->db()->fetchColumn('SELECT MAX(id) FROM deliveries');
        $k = new Http();
        $k->login('t_cashier');
        $k->post('deliveries/' . $id . '/cancel', ['reason' => 'Test']);
        $this->assertSame(403, $k->status);
        $this->assertSame('ready', $this->db()->fetchColumn('SELECT status FROM deliveries WHERE id = ?', [$id]));
        // Paramètres : e-mails aux clients
        $a = new Http();
        $a->login('t_admin');
        $a->get('settings/notifications');
        $this->assertContains('E-mails automatiques aux clients', $a->body);
        $a->post('settings/notifications', ['customer_email_enabled' => '1', 'customer_email_statuses' => ['ready', 'completed'], 'customer_email_delivery' => '1']);
        \App\Core\Settings::flush();
        $this->assertSame(['ready', 'completed'], \App\Services\CustomerMailService::productionStatuses());
        $this->assertSame(false, (bool) \App\Core\Settings::get('customer_email_attach_pdf', true));
        \App\Core\Settings::set('customer_email_enabled', false, 'notifications', 'bool');
    }
}
