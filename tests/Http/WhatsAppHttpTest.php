<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\WhatsApp\WaAccounts;
use App\Services\WhatsApp\WaInbox;
use App\Services\WhatsApp\WaMedia;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * Messagerie WhatsApp par HTTP : webhook public (vérification Meta, signature HMAC obligatoire, sans CSRF ni session),
 * boîte de réception et API AJAX (CSRF exigé), permissions par rôle, visibilité entre agents, accès aux médias,
 * réglages sans fuite des secrets et interface arabe (RTL).
 */
final class WhatsAppHttpTest extends TestCase
{
    private const PNID = '109876543211';
    private const SECRET = 'http-app-secret-123';

    private function account(): array
    {
        Fixtures::actingAs('admin');
        $id = (int) $this->db()->fetchColumn('SELECT id FROM wa_accounts WHERE phone_number_id = ?', [self::PNID]);
        $id = WaAccounts::save($id ?: null, ['name' => 'Agence HTTP', 'phone_number_id' => self::PNID, 'waba_id' => '209876543211',
            'graph_base_url' => (string) getenv('HOC_AI_STUB') ?: 'https://graph.facebook.com', 'access_token' => 'wa-test-token',
            'app_secret' => self::SECRET, 'verify_token' => 'http-verify-token-1', 'is_active' => 1]);
        return WaAccounts::find($id);
    }

    private function hook(string $from, string $body, string $wamid): string
    {
        return (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '209876543211', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '212522000001', 'phone_number_id' => self::PNID],
            'contacts' => [['profile' => ['name' => 'Client HTTP'], 'wa_id' => $from]],
            'messages' => [['from' => $from, 'id' => $wamid, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $body]]]]]]]]]);
    }

    private function convOf(string $from): int
    {
        return (int) $this->db()->fetchColumn('SELECT v.id FROM wa_conversations v JOIN wa_contacts c ON c.id = v.contact_id WHERE c.wa_id = ?', [$from]);
    }

    public function testWebhookVerifySignatureAndNoCsrf(): void
    {
        if ((string) getenv('HOC_AI_STUB') === '') {
            $this->skip('Doublure non démarrée.');
        }
        $this->account();
        $h = new Http();
        $h->get('whatsapp/webhook?hub.mode=subscribe&hub.verify_token=http-verify-token-1&hub.challenge=987654321');
        $this->assertSame(200, $h->status);
        $this->assertSame('987654321', $h->body, 'Challenge renvoyé tel quel');
        $h->get('whatsapp/webhook?hub.mode=subscribe&hub.verify_token=faux&hub.challenge=987654321');
        $this->assertSame(403, $h->status);

        $from = '2126' . random_int(10000000, 99999999);
        $raw = $this->hook($from, 'Bonjour, prix des roll-up ?', 'wamid.HTTP' . $from);
        $h->raw('whatsapp/webhook', $raw);
        $this->assertSame(401, $h->status, 'Sans signature : refusé');
        $h->raw('whatsapp/webhook', $raw, ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', $raw, 'mauvais')]);
        $this->assertSame(401, $h->status, 'Mauvaise signature : refusé');
        $this->assertSame(0, $this->convOf($from));

        $sig = 'sha256=' . hash_hmac('sha256', $raw, self::SECRET);
        $h->raw('whatsapp/webhook', $raw, ['X-Hub-Signature-256' => $sig]);
        $this->assertSame(200, $h->status, 'Signé : accepté sans jeton CSRF ni session');
        $this->assertSame('EVENT_RECEIVED', $h->body);
        $conv = $this->convOf($from);
        $this->assertTrue($conv > 0, 'Conversation créée');
        $h->raw('whatsapp/webhook', $raw, ['X-Hub-Signature-256' => $sig]);
        $this->assertSame(200, $h->status, 'Renvoi acquitté');
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_messages WHERE conversation_id = ?', [$conv]), 'Sans doublon');
        $this->assertNotNull($this->db()->fetchColumn('SELECT last_webhook_at FROM wa_accounts WHERE phone_number_id = ?', [self::PNID]));

        // Le CSRF reste exigé partout ailleurs
        $a = new Http();
        $a->login('t_admin');
        $a->post('whatsapp/api/conversations/' . $conv . '/send', ['text' => 'Sans jeton'], false, ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertTrue(in_array($a->status, [403, 419], true), 'API sans jeton CSRF refusée (' . $a->status . ')');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE conversation_id = ? AND direction = 'out'", [$conv]));
    }

    public function testInboxApiPermissionsVisibilityAndMedia(): void
    {
        if ((string) getenv('HOC_AI_STUB') === '') {
            $this->skip('Doublure non démarrée.');
        }
        $acc = $this->account();
        $from = '2126' . random_int(10000000, 99999999);
        $h = new Http();
        $raw = $this->hook($from, 'Je veux 200 stickers', 'wamid.H2' . $from);
        $h->raw('whatsapp/webhook', $raw, ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', $raw, self::SECRET)]);
        $conv = $this->convOf($from);
        WaInbox::assign($conv, null); // répartition automatique éventuelle annulée
        $ajax = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        // Caissier : boîte et réponse, mais ni réglages ni statistiques
        $c = new Http();
        $c->login('t_cashier');
        $c->get('whatsapp');
        $this->assertSame(200, $c->status);
        $this->assertContains('wa-app', $c->body);
        $this->assertNotContains('wa-test-token', $c->body, 'Jeton jamais envoyé au navigateur');
        $this->assertNotContains(self::SECRET, $c->body);
        $c->get('whatsapp/settings');
        $this->assertSame(403, $c->status);
        $c->get('whatsapp/dashboard');
        $this->assertSame(403, $c->status);
        $c->get('whatsapp/api/conversations?status=all', $ajax);
        $this->assertTrue(in_array($conv, array_map('intval', array_column($c->data()['items'] ?? [], 'id')), true), 'Conversation listée');
        $c->get('whatsapp/api/conversations/' . $conv . '/messages', $ajax);
        $this->assertSame('Je veux 200 stickers', $c->data()['items'][0]['body'] ?? null);
        $c->post('whatsapp/api/conversations/' . $conv . '/send', ['text' => 'Bonjour, quelle taille ?'], true, $ajax);
        $this->assertSame(200, $c->status, $c->body);
        $this->assertSame('sent', $c->data()['status'] ?? null);
        $c->post('whatsapp/api/conversations/' . $conv . '/send', ['text' => ''], true, $ajax);
        $this->assertSame(422, $c->status, 'Message vide refusé');

        // Attribuée à un collègue : invisible et inaccessible pour le caissier
        Fixtures::actingAs('admin');
        WaInbox::assign($conv, Fixtures::userId('manager'));
        $c->get('whatsapp/api/conversations/' . $conv . '/messages', $ajax);
        $this->assertSame(422, $c->status, 'Conversation d\'un autre agent refusée');
        $c->post('whatsapp/api/conversations/' . $conv . '/send', ['text' => 'Intrusion'], true, $ajax);
        $this->assertSame(422, $c->status);
        $c->post('whatsapp/api/conversations/' . $conv . '/assign', ['user_id' => Fixtures::userId('cashier')], true, $ajax);
        $this->assertSame(Fixtures::userId('manager'), (int) $this->db()->fetchColumn('SELECT assigned_to FROM wa_conversations WHERE id = ?', [$conv]), 'Pas de réattribution sans droit');

        // Production : aucun accès à la messagerie
        $p = new Http();
        $p->login('t_production');
        $p->get('whatsapp');
        $this->assertSame(403, $p->status);

        // Médias : servis à un agent autorisé, en bac à sable, jamais directement
        $msg = (int) $this->db()->fetchColumn('SELECT id FROM wa_messages WHERE conversation_id = ? LIMIT 1', [$conv]);
        $rel = WaMedia::store(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='), 'image/png');
        $att = $this->db()->insert('wa_attachments', ['message_id' => $msg, 'mime_type' => 'image/png', 'path' => $rel, 'download_status' => 'done', 'filename' => 'logo.png']);
        $a = new Http();
        $a->login('t_admin');
        $a->get('whatsapp/media/' . $att);
        $this->assertSame(200, $a->status);
        $this->assertSame('image/png', $a->headers['content-type'] ?? '');
        $this->assertContains('sandbox', $a->headers['content-security-policy'] ?? '');
        $c->get('whatsapp/media/' . $att);
        $this->assertSame(404, $c->status, 'Média d\'une conversation non visible');
        $h->get('storage/whatsapp/tests/' . $rel);
        $this->assertSame(403, $h->status, 'Dossier des médias inaccessible par le web');

        // Réglages : secrets jamais réaffichés
        $a->get('whatsapp/settings?account=' . $acc['id']);
        $this->assertSame(200, $a->status);
        $this->assertContains('http-verify-token-1', $a->body, 'Jeton de vérification affiché pour Meta');
        $this->assertNotContains('wa-test-token', $a->body);
        $this->assertNotContains(self::SECRET, $a->body);
        $a->get('whatsapp/dashboard');
        $this->assertSame(200, $a->status);

        // Interface arabe : sens de lecture RTL
        $a->post('whatsapp/locale', ['locale' => 'ar']);
        $a->get('whatsapp');
        $this->assertContains('dir="rtl"', $a->body);
        $this->assertContains('رسائل واتساب', $a->body);
        $a->post('whatsapp/locale', ['locale' => 'fr']);
        $a->get('whatsapp/settings?account=0');
        $this->assertNotContains('http-verify-token-1', $a->body, 'Formulaire vierge pour un nouveau numéro');
    }
}
