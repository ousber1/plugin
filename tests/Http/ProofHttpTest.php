<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\ProductionService;
use App\Services\Proof\ProofService;
use Tests\Fixtures;
use Tests\Http;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * BAT client par HTTP : création depuis un ordre (multipart), éditeur, publication + lien, portail sans compte
 * (aperçu, fichier en bac à sable, annotation AJAX, approbation en deux étapes, certificat), langue arabe RTL,
 * liens invalides / expirés, permissions par rôle et CSRF.
 */
final class ProofHttpTest extends TestCase
{
    private function order(): int
    {
        Fixtures::actingAs('admin');
        $customer = Fixtures::customer();
        return ProductionService::save(null, ['customer_id' => $customer, 'title' => 'Stickers vitrine', 'priority' => 'normal'],
            [['description' => 'Sticker 50x50', 'width' => 5, 'height' => 5, 'quantity' => 100]]);
    }

    public function testStaffCreatesPublishesAndCustomerApproves(): void
    {
        $order = $this->order();
        $pdf = PdfFixture::file(['w' => 50, 'h' => 50]);
        $png = PdfFixture::png(400, 400, 300, true);
        $h = new Http();
        $h->login('t_designer');
        $h->get('proofs/create?production=' . $order);
        $this->assertSame(200, $h->status);
        $this->assertContains('Stickers vitrine', $h->body);

        // Sans CSRF : rien n'est créé
        $before = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM client_proofs');
        $h->upload('proofs', ['_csrf' => 'x', 'production_order_id' => $order, 'title' => 'Sticker'], ['files[0]' => [$pdf, 'application/pdf', 'sticker.pdf']]);
        $this->assertSame($before, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM client_proofs'), 'CSRF');

        $h->get('proofs/create?production=' . $order);
        $h->upload('proofs', ['production_order_id' => $order, 'title' => 'Sticker vitrine rond', 'category' => 'stickers', 'instructions' => 'Vérifiez le numéro de téléphone'],
            ['files[0]' => [$pdf, 'application/pdf', 'sticker.pdf'], 'files[1]' => [$png, 'image/png', 'apercu.png']]);
        $this->assertSame(302, $h->status);
        $this->assertMatches('#proofs/(\d+)$#', $h->location());
        preg_match('#proofs/(\d+)$#', $h->location(), $m);
        $id = (int) $m[1];
        $p = ProofService::get($id);
        $this->assertSame($order, (int) $p['production_order_id']);
        $draft = ProofService::draftVersion($id);
        $this->assertSame(2, count(ProofService::files((int) $draft['id'])));

        $h->get('proofs/' . $id);
        $this->assertSame(200, $h->status);
        $this->assertContains('data-proof-viewer', $h->body);
        $this->assertContains($p['number'], $h->body);
        $this->assertNotContains('Warning', $h->body);

        // L'ordre de production affiche le BAT et le blocage
        $h->get('production/' . $order);
        $this->assertContains($p['number'], $h->body);

        // Publication + envoi : un lien sécurisé est créé
        $h->post('proofs/' . $id . '/publish', ['note' => 'Première version', 'send_now' => '1']);
        $this->assertSame(302, $h->status);
        $p = ProofService::get($id);
        $this->assertSame('sent', $p['status']);
        $h->get('proofs/' . $id);
        $this->assertMatches('#/bat/([a-f0-9]{48})#', $h->body);
        preg_match('#/bat/([a-f0-9]{48})#', $h->body, $m);
        $token = $m[1];

        // Portail client : aucun compte
        $c = new Http();
        $c->get('bat/' . $token);
        $this->assertSame(200, $c->status);
        $this->assertContains('Sticker vitrine rond', $c->body);
        $this->assertContains('Vérifiez le numéro de téléphone', $c->body);
        $this->assertContains('noindex', $c->headers['x-robots-tag'] ?? $c->body);
        $this->assertNotContains('proofs/' . $id, $c->body, 'Aucun lien interne exposé');
        $this->assertSame('viewed', ProofService::get($id)['status']);
        $files = ProofService::files((int) $p['current_version_id']);
        $c->get('bat/' . $token . '/file?k=' . $files[0]['public_key']);
        $this->assertSame(200, $c->status);
        $this->assertSame('%PDF', substr($c->body, 0, 4));
        $this->assertContains('sandbox', $c->headers['content-security-policy'] ?? '');
        // Téléchargement refusé (non autorisé) : servi en ligne seulement
        $c->get('bat/' . $token . '/file?k=' . $files[0]['public_key'] . '&dl=1');
        $this->assertNotContains('attachment', $c->headers['content-disposition'] ?? '');
        $c->get('bat/' . $token . '/file?k=' . str_repeat('0', 24));
        $this->assertSame(404, $c->status);

        // Annotation AJAX (nom obligatoire)
        $c->get('bat/' . $token);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
        $c->post('bat/' . $token . '/comment', ['body' => 'Agrandir le texte', 'file_id' => $files[0]['id'], 'page' => 1, 'kind' => 'pin', 'x' => '0.5', 'y' => '0.5'], true, $ajax);
        $this->assertSame(false, $c->data()['success'] ?? null, 'Nom requis');
        $c->post('bat/' . $token . '/comment', ['name' => 'Salma Client', 'body' => 'Agrandir le texte', 'file_id' => $files[0]['id'], 'page' => 1, 'kind' => 'pin', 'x' => '0.5', 'y' => '0.5'], true, $ajax);
        $this->assertSame(true, $c->data()['success'] ?? null, $c->body);
        $this->assertSame('under_review', ProofService::get($id)['status']);

        // Approbation sans confirmation finale → refusée
        $c->get('bat/' . $token);
        $this->assertContains('data-cp-approve', $c->body);
        preg_match('/name="statement" value="([^"]+)"/', $c->body, $sm);
        $statement = html_entity_decode($sm[1], ENT_QUOTES);
        $vid = (int) $p['current_version_id'];
        $c->post('bat/' . $token . '/decision', ['decision' => 'approved', 'version_id' => $vid, 'name' => 'Salma Client', 'statement' => $statement, 'confirm' => '0']);
        $this->assertSame('under_review', ProofService::get($id)['status']);
        $c->get('bat/' . $token);
        $c->post('bat/' . $token . '/decision', ['decision' => 'approved', 'version_id' => $vid, 'name' => 'Salma Client', 'statement' => $statement, 'confirm' => '1', 'contact' => '0611223344']);
        $this->assertSame(302, $c->status);
        $p = ProofService::get($id);
        $this->assertSame('approved', $p['status']);
        $a = $this->db()->fetch('SELECT * FROM client_proof_approvals WHERE proof_id = ? AND decision = ?', [$id, 'approved']);
        $this->assertSame('portal', $a['method']);
        $this->assertSame('Salma Client', $a['reviewer_name']);
        $this->assertNotNull($a['ip_address']);
        $c->get('bat/' . $token);
        $this->assertContains($a['certificate_no'], $c->body);
        $c->get('bat/' . $token . '/certificate');
        $this->assertSame(200, $c->status);
        $this->assertSame('%PDF', substr($c->body, 0, 4));
        // Équipe : certificat, historique
        $h->get('proofs/' . $id . '/certificate/' . $a['id']);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $h->get('proofs/history');
        $this->assertContains($a['certificate_no'], $h->body);

        // Arabe : page RTL
        $c->get('bat/' . $token);
        $c->post('bat/' . $token . '/lang', ['lang' => 'ar']);
        $c->get('bat/' . $token);
        $this->assertContains('dir="rtl"', $c->body);
        $this->assertContains('bootstrap.rtl', $c->body);
    }

    public function testInvalidExpiredAndPermissions(): void
    {
        $c = new Http();
        $c->get('bat/' . str_repeat('ab', 24));
        $this->assertSame(404, $c->status);
        $order = $this->order();
        Fixtures::actingAs('admin');
        $id = ProofService::create(['production_order_id' => $order, 'title' => 'Flyer', 'category' => 'flyers']);
        ProofService::addFile($id, PdfFixture::file(['w' => 148, 'h' => 210]), 'flyer.pdf', false);
        ProofService::publish($id);
        $token = substr(ProofService::send($id, false)['url'], -48);
        $this->db()->query('UPDATE client_proof_tokens SET expires_at = ? WHERE proof_id = ?', [date('Y-m-d H:i:s', time() - 10), $id]);
        $c->get('bat/' . $token);
        $this->assertSame(410, $c->status);
        $c->get('bat/' . $token . '/file?k=' . ProofService::files((int) ProofService::get($id)['current_version_id'])[0]['public_key']);
        $this->assertSame(410, $c->status, 'Fichier inaccessible après expiration');

        // Rôles : caisse sans accès ; production en lecture ; graphiste ne peut pas déroger
        $h = new Http();
        $h->login('t_cashier');
        $h->get('proofs');
        $this->assertSame(403, $h->status);
        $h = new Http();
        $h->login('t_production');
        $h->get('proofs/' . $id);
        $this->assertSame(200, $h->status);
        $h->post('proofs/' . $id . '/publish', ['note' => 'x']);
        $this->assertSame(403, $h->status);
        $h = new Http();
        $h->login('t_designer');
        $h->get('proofs/' . $id);
        $h->post('proofs/' . $id . '/override', ['reason' => 'Je veux imprimer tout de suite']);
        $this->assertSame(403, $h->status);
        $this->assertSame(null, ProofService::get($id)['override_version_id']);
        $h = new Http();
        $h->login('t_manager');
        $h->get('proofs/' . $id);
        $h->post('proofs/' . $id . '/override', ['reason' => 'Accord du client par téléphone, urgence salon']);
        $this->assertSame((int) ProofService::get($id)['current_version_id'], (int) ProofService::get($id)['override_version_id']);
    }
}
