<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Settings;
use App\Services\Ai\AiProviders;
use App\Services\ProductionService;
use App\Services\QuotationService;
use App\Services\ResetService;
use App\Services\WhatsApp\WaAccounts;
use App\Services\WhatsApp\WaAnalytics;
use App\Services\WhatsApp\WaAssistant;
use App\Services\WhatsApp\WaAutomation;
use App\Services\WhatsApp\WaInbox;
use App\Services\WhatsApp\WaMedia;
use App\Services\WhatsApp\WaPhone;
use App\Services\WhatsApp\WaPos;
use App\Services\WhatsApp\WaSender;
use App\Services\WhatsApp\WaWebhook;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Messagerie WhatsApp unifiée, contre une doublure de l'API Cloud de Meta (tests/lib/wa_stub.php) :
 * compte (secrets chiffrés, test, modèles paginés), webhook (vérification, signature HMAC, idempotence),
 * messages entrants (client reconnu, médias téléchargés, STOP/START), statuts dans le désordre,
 * envoi (fenêtre de 24 h, modèles, fichiers, nouveaux essais, échec), automatisations (consentement,
 * dédoublonnage), actions POS (devis PDF, conversion), visibilité par agent, assistant IA, statistiques
 * et remise à zéro.
 */
final class WhatsAppTest extends TestCase
{
    private const PNID = '109876543210';
    private const WABA = '209876543210';
    private const SECRET = 'app-secret-for-tests';

    private static function stub(): string
    {
        return (string) getenv('HOC_AI_STUB');
    }

    private static function account(): array
    {
        $id = (int) Database::instance()->fetchColumn('SELECT id FROM wa_accounts WHERE phone_number_id = ?', [self::PNID]);
        $id = WaAccounts::save($id ?: null, ['name' => 'Agence test', 'phone_number_id' => self::PNID, 'waba_id' => self::WABA, 'api_version' => 'v21.0',
            'graph_base_url' => self::stub(), 'access_token' => 'wa-test-token', 'app_secret' => self::SECRET, 'verify_token' => 'verify-token-test-123',
            'is_active' => 1, 'is_default' => 1]);
        return WaAccounts::find($id);
    }

    /** Corps de webhook au format Meta. */
    private static function hook(array $messages = [], array $statuses = [], array $contacts = []): string
    {
        return json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => self::WABA, 'changes' => [['field' => 'messages', 'value' => array_filter([
            'messaging_product' => 'whatsapp', 'metadata' => ['display_phone_number' => '212522000000', 'phone_number_id' => self::PNID],
            'contacts' => $contacts, 'messages' => $messages, 'statuses' => $statuses])]]]]]);
    }

    private static function text(string $from, string $body, ?string $wamid = null, array $extra = []): array
    {
        return ['from' => $from, 'id' => $wamid ?? 'wamid.IN' . bin2hex(random_bytes(6)), 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $body]] + $extra;
    }

    /** Livraison signée comme Meta : signature → enregistrement → traitement. Retourne l'id d'évènement ou null (doublon). */
    private static function deliver(string $raw): ?int
    {
        $acc = WaWebhook::signedBy($raw, 'sha256=' . hash_hmac('sha256', $raw, self::SECRET));
        $id = WaWebhook::store($raw, $acc ? (int) $acc['id'] : null);
        if ($id) {
            WaWebhook::process($id);
        }
        return $id;
    }

    private function inbound(string $from, string $body, string $name = 'Client WA'): array
    {
        self::deliver(self::hook([self::text($from, $body)], [], [['profile' => ['name' => $name], 'wa_id' => $from]]));
        return WaInbox::find((int) $this->db()->fetchColumn('SELECT v.id FROM wa_conversations v JOIN wa_contacts c ON c.id = v.contact_id WHERE c.wa_id = ?', [$from]));
    }

    private static function phone(): string
    {
        return '2126' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function clearErrorLog(string $needle): void
    {
        $f = BASE_PATH . '/storage/logs/app-' . date('Y-m') . '.log';
        if (is_file($f)) {
            file_put_contents($f, implode('', array_filter(file($f) ?: [], static fn($l) => !str_contains($l, $needle))));
        }
    }

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        if (self::stub() === '') {
            $this->skip('Doublure de l\'API WhatsApp non démarrée.');
        }
        Settings::set('wa_business_hours', ['1' => ['00:00', '23:59'], '2' => ['00:00', '23:59'], '3' => ['00:00', '23:59'], '4' => ['00:00', '23:59'],
            '5' => ['00:00', '23:59'], '6' => ['00:00', '23:59'], '7' => ['00:00', '23:59']], 'whatsapp', 'json');
        Settings::set('wa_inbound_consent', false, 'whatsapp', 'bool');
    }

    public function testPhoneNormalization(): void
    {
        $this->assertSame('212612345678', WaPhone::normalize('06 12 34 56 78'));
        $this->assertSame('212612345678', WaPhone::normalize('+212 6-12-34-56-78'));
        $this->assertSame('212612345678', WaPhone::normalize('00212612345678'));
        $this->assertSame('33612345678', WaPhone::normalize('+33 6 12 34 56 78'));
        $this->assertSame('', WaPhone::normalize('12'));
        $this->assertSame('612345678', WaPhone::tail('212612345678'));
    }

    public function testAccountSecretsAreEncryptedConnectionAndTemplates(): void
    {
        $acc = self::account();
        $this->assertNotContains('wa-test-token', (string) $acc['access_token'], 'Jeton chiffré en base');
        $this->assertNotContains(self::SECRET, (string) $acc['app_secret'], 'Secret chiffré en base');
        $this->assertSame('wa-test-token', WaAccounts::secret($acc['access_token']));
        // Champs secrets laissés vides : conservés
        WaAccounts::save((int) $acc['id'], ['name' => 'Agence test', 'phone_number_id' => self::PNID, 'waba_id' => self::WABA, 'graph_base_url' => self::stub(), 'is_active' => 1]);
        $this->assertSame('wa-test-token', WaAccounts::secret(WaAccounts::find((int) $acc['id'])['access_token']), 'Jeton conservé si le champ est vide');
        $this->assertThrows(fn() => WaAccounts::save(null, ['name' => 'X', 'phone_number_id' => '1', 'waba_id' => '2', 'graph_base_url' => 'http://evil.example.com']),
            \DomainException::class, 'Graph');
        $this->assertThrows(fn() => WaAccounts::save(null, ['name' => 'X', 'phone_number_id' => self::PNID, 'waba_id' => '2']), \DomainException::class, 'déjà');

        $r = WaAccounts::test((int) $acc['id']);
        $this->assertTrue($r['ok'], 'Connexion : ' . $r['message']);
        $this->assertSame('HO Creative Test', WaAccounts::find((int) $acc['id'])['verified_name']);

        $n = WaAccounts::syncTemplates((int) $acc['id']);
        $this->assertSame(5, $n, 'Deux pages de modèles lues');
        $approved = array_column(WaAccounts::templates((int) $acc['id']), 'name');
        $this->assertTrue(in_array('relance_devis', $approved, true) && in_array('order_ready', $approved, true), 'Modèles approuvés disponibles');
        $this->assertFalse(in_array('promo_rejected', $approved, true), 'Modèle refusé exclu');
        $tpl = $this->db()->fetch("SELECT * FROM wa_templates WHERE name = 'relance_devis'");
        $this->assertSame(2, (int) $tpl['param_count'], 'Variables {{1}} {{2}} comptées');

        // Mauvais jeton : erreur Meta traduite, compte marqué en erreur
        $this->db()->update('wa_accounts', ['access_token' => \App\Core\Crypto::encrypt('mauvais')], 'id = :id', ['id' => $acc['id']]);
        $r = WaAccounts::test((int) $acc['id']);
        $this->assertFalse($r['ok']);
        $this->assertContains('expiré ou invalide', $r['message']);
        self::account();
    }

    public function testWebhookVerificationSignatureAndIdempotency(): void
    {
        self::account();
        $this->assertSame('1158201444', WaWebhook::verify('subscribe', 'verify-token-test-123', '1158201444'));
        $this->assertSame(null, WaWebhook::verify('subscribe', 'mauvais-jeton', '1158201444'));
        $this->assertSame(null, WaWebhook::verify('unsubscribe', 'verify-token-test-123', '1158201444'));

        $from = self::phone();
        $raw = self::hook([self::text($from, 'Bonjour', 'wamid.DUP1')], [], [['profile' => ['name' => 'Yassine'], 'wa_id' => $from]]);
        $this->assertSame(null, WaWebhook::signedBy($raw, 'sha256=' . hash_hmac('sha256', $raw, 'autre-secret')), 'Signature d\'un autre secret refusée');
        $this->assertSame(null, WaWebhook::signedBy($raw, ''), 'Signature absente refusée');
        $this->assertSame(null, WaWebhook::signedBy($raw . ' ', 'sha256=' . hash_hmac('sha256', $raw, self::SECRET)), 'Corps modifié refusé');

        $this->assertNotNull(self::deliver($raw));
        $this->assertSame(null, self::deliver($raw), 'Renvoi identique ignoré');
        // Même message dans une autre enveloppe (Meta renvoie parfois) : pas de doublon
        self::deliver(self::hook([self::text($from, 'Bonjour', 'wamid.DUP1')]));
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE wamid = 'wamid.DUP1'"));
        $conv = WaInbox::find((int) $this->db()->fetchColumn('SELECT conversation_id FROM wa_messages WHERE wamid = ?', ['wamid.DUP1']));
        $this->assertSame(1, (int) $conv['unread_count']);
        $this->assertSame('Yassine', $conv['profile_name']);
        $this->assertTrue(WaInbox::inWindow($conv), 'Fenêtre de 24 h ouverte');

        // Objet étranger : ignoré sans erreur
        $id = WaWebhook::store('{"object":"page","entry":[]}', null);
        WaWebhook::process($id);
        $this->assertSame('ignored', $this->db()->fetchColumn('SELECT status FROM wa_webhook_events WHERE id = ?', [$id]));
    }

    public function testInboundMatchesCustomerAllTypesAndMediaDownload(): void
    {
        self::account();
        $from = self::phone();
        $cust = Fixtures::customer(['phone' => '0' . substr($from, 3, 1) . ' ' . substr($from, 4, 2) . ' ' . substr($from, 6, 2) . ' ' . substr($from, 8, 2) . ' ' . substr($from, 10, 2),
            'full_name' => 'Karim Bennani', 'company_name' => null]);
        $conv = $this->inbound($from, 'Salam');
        $this->assertSame($cust, (int) $conv['customer_id'], 'Client reconnu par son numéro (format local)');
        $this->assertSame('Karim Bennani', WaInbox::displayName($conv));

        $msgs = [
            ['from' => $from, 'id' => 'wamid.IMG' . $cust, 'timestamp' => (string) time(), 'type' => 'image', 'image' => ['id' => 'MEDIA111', 'mime_type' => 'image/png', 'caption' => 'Mon logo']],
            ['from' => $from, 'id' => 'wamid.LOC' . $cust, 'timestamp' => (string) time(), 'type' => 'location', 'location' => ['latitude' => 33.57, 'longitude' => -7.59, 'name' => 'Agence']],
            ['from' => $from, 'id' => 'wamid.BTN' . $cust, 'timestamp' => (string) time(), 'type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'ok', 'title' => 'Je confirme']]],
            ['from' => $from, 'id' => 'wamid.UNK' . $cust, 'timestamp' => (string) time(), 'type' => 'unsupported', 'errors' => [['code' => 131051, 'title' => 'Message type unknown']]],
            ['from' => $from, 'id' => 'wamid.REA' . $cust, 'timestamp' => (string) time(), 'type' => 'reaction', 'reaction' => ['message_id' => 'wamid.IMG' . $cust, 'emoji' => '👍']],
        ];
        self::deliver(self::hook($msgs));
        $rows = $this->db()->fetchAll('SELECT type, body, reply_to_id FROM wa_messages WHERE conversation_id = ? ORDER BY id', [$conv['id']]);
        $this->assertCount(6, $rows);
        $this->assertSame('Mon logo', $rows[1]['body']);
        $this->assertContains('maps.google.com/?q=33.57,-7.59', (string) $rows[2]['body']);
        $this->assertSame('Je confirme', $rows[3]['body']);
        $this->assertContains('Message type unknown', (string) $rows[4]['body']);
        $this->assertNotNull($rows[5]['reply_to_id'], 'Réaction rattachée au message visé');
        $this->assertSame(5, (int) WaInbox::find((int) $conv['id'])['unread_count'], 'La réaction ne compte pas comme non lu');

        // Média : téléchargé depuis l'URL signée, empreinte vérifiée, stocké hors du web
        $this->assertContains('1/1', WaMedia::downloadPending());
        $att = $this->db()->fetch("SELECT a.* FROM wa_attachments a JOIN wa_messages m ON m.id = a.message_id WHERE m.wamid = ?", ['wamid.IMG' . $cust]);
        $this->assertSame('done', $att['download_status']);
        $abs = WaMedia::absolute($att['path']);
        $this->assertTrue($abs !== null && is_file($abs) && str_starts_with((string) file_get_contents($abs), "\x89PNG"), 'Image PNG enregistrée');
        $this->assertTrue(is_file(WaMedia::dir() . '/.htaccess'), 'Dossier des médias protégé');
        $this->assertSame(null, WaMedia::absolute('../../config/config.php'), 'Chemin hors dossier refusé');

        WaInbox::markRead((int) $conv['id']);
        $this->assertSame(0, (int) WaInbox::find((int) $conv['id'])['unread_count']);
    }

    public function testSendingWindowTemplatesFilesRetriesAndStatuses(): void
    {
        self::account();
        WaAccounts::syncTemplates((int) self::account()['id']);
        $from = self::phone();
        $conv = $this->inbound($from, 'Bonjour, vous êtes ouverts ?');
        $cid = (int) $conv['id'];

        // Signature d'agent ajoutée, réponse citée
        $this->db()->query('INSERT INTO wa_agents (user_id, signature) VALUES (?, ?) ON DUPLICATE KEY UPDATE signature = VALUES(signature)', [Fixtures::userId('admin'), 'Sara — HO Creative']);
        $inId = (int) $this->db()->fetchColumn("SELECT id FROM wa_messages WHERE conversation_id = ? AND direction = 'in'", [$cid]);
        $m = WaSender::sendText($cid, 'Oui, jusqu\'à 19 h.', ['reply_to_id' => $inId]);
        $this->assertSame('sent', $m['status']);
        $this->assertMatches('/^wamid\.OUT/', (string) $m['wamid']);
        $this->assertContains('— Sara — HO Creative', (string) $m['body']);
        $this->assertNotNull($m['reply_to_wamid'], 'Contexte de réponse transmis');
        $this->assertSame(null, WaInbox::find($cid)['awaiting_reply_since'], 'Plus en attente de réponse');

        // Statuts dans le désordre : read puis delivered → reste « read »
        $ts = (string) time();
        self::deliver(self::hook([], [['id' => $m['wamid'], 'status' => 'read', 'timestamp' => $ts, 'recipient_id' => $from]]));
        self::deliver(self::hook([], [['id' => $m['wamid'], 'status' => 'delivered', 'timestamp' => $ts, 'recipient_id' => $from]]));
        $row = $this->db()->fetch('SELECT * FROM wa_messages WHERE id = ?', [$m['id']]);
        $this->assertSame('read', $row['status'], 'Un statut ne recule jamais');
        $this->assertNotNull($row['delivered_at']);
        $this->assertSame(3, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_message_status WHERE message_id = ?', [$m['id']]), 'Historique sent/read/delivered');

        // Limite de débit : en file avec nouvel essai programmé ; erreur définitive : échec + notification
        $q = WaSender::sendText($cid, 'test FAIL429', ['no_signature' => true]);
        $this->assertSame('queued', $q['status']);
        $this->assertSame('130429', $q['error_code']);
        $this->assertNotNull($q['next_attempt_at']);
        $f = WaSender::sendText($cid, 'test FAIL400', ['no_signature' => true]);
        $this->assertSame('failed', $f['status']);
        $this->assertContains('24 h', (string) $f['error_message']);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE dedup_key = ?", ['wa_fail_' . $f['id']]), 'Agent averti de l\'échec');
        $this->assertThrows(fn() => WaSender::retry((int) $m['id']), \DomainException::class, 'échec');

        // Statut « failed » renvoyé par Meta après coup
        $late = WaSender::sendText($cid, 'Votre BAT est prêt', ['no_signature' => true]);
        self::deliver(self::hook([], [['id' => $late['wamid'], 'status' => 'failed', 'timestamp' => (string) time(), 'recipient_id' => $from,
            'errors' => [['code' => 131026, 'title' => 'Message undeliverable']]]]));
        $this->assertSame('failed', $this->db()->fetchColumn('SELECT status FROM wa_messages WHERE id = ?', [$late['id']]));

        // Fichier : téléversé chez Meta puis envoyé par identifiant
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $doc = WaSender::sendFile($cid, $pdf, 'application/pdf', 'devis.pdf', 'Votre devis');
        $this->assertSame('sent', $doc['status']);
        $this->assertSame('document', $doc['type']);
        $this->assertMatches('/^MEDIAUP\d+$/', (string) $this->db()->fetchColumn('SELECT media_id FROM wa_attachments WHERE message_id = ?', [$doc['id']]));
        $this->assertThrows(fn() => WaSender::sendFile($cid, 'MZ', 'application/x-msdownload', 'virus.exe'), \DomainException::class, 'non accepté');

        // Transfert vers une autre conversation
        $other = $this->inbound(self::phone(), 'Salut');
        $fw = WaSender::forward((int) $doc['id'], (int) $other['id']);
        $this->assertSame(1, (int) $fw['is_forwarded']);
        $this->assertSame('sent', $fw['status']);

        // Hors fenêtre : texte refusé, modèle approuvé accepté avec ses variables
        $this->db()->query('UPDATE wa_contacts SET last_inbound_at = NOW() - INTERVAL 25 HOUR WHERE id = ?', [$conv['contact_id']]);
        $this->assertThrows(fn() => WaSender::sendText($cid, 'Relance'), \DomainException::class, '24 h');
        $tpl = (int) $this->db()->fetchColumn("SELECT id FROM wa_templates WHERE name = 'relance_devis'");
        $this->assertThrows(fn() => WaSender::sendTemplate($cid, $tpl, ['Karim']), \DomainException::class, '2 variable');
        $this->assertThrows(fn() => WaSender::sendTemplate($cid, $tpl, ["Karim\nX", 'D-1']), \DomainException::class, 'invalide');
        $t = WaSender::sendTemplate($cid, $tpl, ['Karim', 'DEV-2026-0001']);
        $this->assertSame('sent', $t['status']);
        $this->assertSame('Bonjour Karim, avez-vous pu consulter le devis DEV-2026-0001 ?', $t['body']);
        $rej = (int) $this->db()->fetchColumn("SELECT id FROM wa_templates WHERE name = 'promo_rejected'");
        $this->assertThrows(fn() => WaSender::sendTemplate($cid, $rej, ['x']), \DomainException::class, 'approuvé');

        // File d'attente : le message limité par Meta repart une fois l'heure passée
        $this->db()->query('UPDATE wa_messages SET next_attempt_at = NOW() - INTERVAL 1 MINUTE, body = ?, payload = ? WHERE id = ?',
            ['test ok', json_encode(['kind' => 'text', 'text' => 'test ok']), $q['id']]);
        WaSender::processQueue();
        $this->assertSame('sent', $this->db()->fetchColumn('SELECT status FROM wa_messages WHERE id = ?', [$q['id']]));
    }

    public function testConsentStopAndAutomations(): void
    {
        $acc = self::account();
        WaAccounts::syncTemplates((int) $acc['id']);
        $from = self::phone();
        $cust = Fixtures::customer(['whatsapp' => '+' . $from, 'full_name' => 'Nadia Tazi', 'company_name' => null]);

        // Bienvenue (une fois) et notification nouveau contact
        WaAutomation::save('welcome', ['is_enabled' => 1, 'message_text' => 'Bienvenue chez {company}, {customer_name} !'], Fixtures::userId('admin'));
        $conv = $this->inbound($from, 'Bonjour');
        $this->inbound($from, 'Encore moi');
        $auto = $this->db()->fetchAll("SELECT * FROM wa_messages WHERE conversation_id = ? AND automation_code = 'welcome'", [$conv['id']]);
        $this->assertCount(1, $auto, 'Message de bienvenue unique');
        $this->assertContains('Nadia Tazi', (string) $auto[0]['body']);
        $this->assertSame('queued', $auto[0]['status'], 'Envoyé après la réponse au webhook');
        WaSender::processQueue();
        $this->assertSame('sent', $this->db()->fetchColumn('SELECT status FROM wa_messages WHERE id = ?', [$auto[0]['id']]));

        // Notifications sortantes : refusées sans consentement explicite
        WaAutomation::save('ready_pickup', ['is_enabled' => 1, 'message_text' => 'Bonjour {customer_name}, votre commande {number} est prête. Suivi : {tracking_url}',
            'template' => 'order_ready|fr', 'template_params' => 'customer_name,number'], Fixtures::userId('admin'));
        $this->assertSame('pas de consentement', WaAutomation::fire('ready_pickup', $cust, 'test:1', ['number' => 'OP-1']));
        WaInbox::setConsent((int) $conv['id'], 'opted_in', 'Accord oral au comptoir');

        // Ordre de production prêt : un seul message même si le statut repasse
        $p = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $po = ProductionService::save(null, ['customer_id' => $cust, 'title' => 'Flyers'], [['product_id' => $p, 'quantity' => 100]]);
        ProductionService::setStatus($po, 'ready');
        ProductionService::setStatus($po, 'production');
        ProductionService::setStatus($po, 'ready');
        $ready = $this->db()->fetchAll("SELECT body FROM wa_messages WHERE conversation_id = ? AND automation_code = 'ready_pickup'", [$conv['id']]);
        $this->assertCount(1, $ready, 'Jamais deux fois le même évènement');
        $this->assertContains('/t/', (string) $ready[0]['body']);

        // Hors fenêtre de 24 h : modèle approuvé avec ses variables
        $this->db()->query('UPDATE wa_contacts SET last_inbound_at = NOW() - INTERVAL 2 DAY WHERE id = ?', [$conv['contact_id']]);
        $this->assertSame('envoyé', WaAutomation::fire('ready_pickup', $cust, 'test:2', ['number' => 'OP-99']));
        $tpl = $this->db()->fetch("SELECT * FROM wa_messages WHERE automation_ref = 'test:2'");
        $this->assertSame('template', $tpl['type']);
        $this->assertContains('Nadia Tazi', (string) $tpl['body']);
        $this->assertContains('OP-99', (string) $tpl['body']);
        WaAutomation::save('production_status', ['is_enabled' => 1, 'message_text' => 'Statut : {status}'], Fixtures::userId('admin'));
        $this->assertSame('hors fenêtre de 24 h et aucun modèle', WaAutomation::fire('production_status', $cust, 'test:3', []));

        // STOP : désinscription, plus aucune automatisation ; START : réinscription
        $this->inbound($from, 'STOP');
        $this->assertSame('opted_out', WaInbox::find((int) $conv['id'])['consent']);
        $this->assertSame('pas de consentement', WaAutomation::fire('ready_pickup', $cust, 'test:4', ['number' => 'OP-2']));
        $this->inbound($from, 'start');
        $this->assertSame('opted_in', WaInbox::find((int) $conv['id'])['consent']);

        // Horaires : réponse d'absence une fois par jour, à la place de la bienvenue
        Settings::set('wa_business_hours', [], 'whatsapp', 'json');
        WaAutomation::save('business_hours', ['is_enabled' => 1, 'message_text' => 'Nous sommes fermés, réponse demain.'], Fixtures::userId('admin'));
        $c2 = $this->inbound(self::phone(), 'Allô ?');
        $this->inbound($c2['wa_id'], 'Allô ??');
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE conversation_id = ? AND automation_code = 'business_hours'", [$c2['id']]));
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE conversation_id = ? AND automation_code = 'welcome'", [$c2['id']]));
        foreach (['welcome', 'ready_pickup', 'production_status', 'business_hours'] as $code) {
            WaAutomation::save($code, ['is_enabled' => 0], Fixtures::userId('admin'));
        }
    }

    public function testPosActionsQuotationPdfConversionAndPanel(): void
    {
        self::account();
        $from = self::phone();
        $conv = $this->inbound($from, 'Je voudrais 1000 flyers A5', 'Hamid');
        $cid = (int) $conv['id'];
        $this->assertSame(null, $conv['customer_id'], 'Numéro inconnu');

        // Création de la fiche client depuis la conversation (numéro WhatsApp pré-rempli)
        $cust = WaInbox::createCustomer($cid, ['full_name' => 'Hamid Alami', 'type' => 'particulier']);
        $this->assertSame($cust, (int) WaInbox::find($cid)['customer_id']);
        $this->assertSame('+' . $from, $this->db()->fetchColumn('SELECT whatsapp FROM customers WHERE id = ?', [$cust]));

        $p = Fixtures::product(['name' => 'Flyers A5', 'selling_price' => 0.5, 'track_stock' => 0, 'stock' => 0]);
        $q = QuotationService::save(null, ['customer_id' => $cust, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1000, 'unit_price' => 0.5]]]);
        WaInbox::linkDocument($cid, 'quotation', $q);
        $m = WaPos::sendDocument($cid, 'quotation', $q);
        $this->assertSame('sent', $m['status']);
        $this->assertSame('document', $m['type']);
        $this->assertContains('Devis', (string) $m['body']);
        $this->assertSame('sent', $this->db()->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$q]), 'Brouillon passé à « envoyé »');
        $att = $this->db()->fetch('SELECT * FROM wa_attachments WHERE message_id = ?', [$m['id']]);
        $this->assertTrue(str_starts_with((string) file_get_contents(WaMedia::absolute($att['path'])), '%PDF'), 'PDF du devis joint');

        // Document d'un autre client refusé
        $foreign = QuotationService::save(null, ['customer_id' => Fixtures::customer(), 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 1, 'unit_price' => 1]]]);
        $this->assertThrows(fn() => WaPos::sendDocument($cid, 'quotation', $foreign), \DomainException::class);

        // Conversion du devis en commande
        $so = WaPos::convertQuotation($cid, $q);
        $this->assertSame('converted', $this->db()->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$q]));
        $this->assertSame($q, (int) $this->db()->fetchColumn('SELECT quotation_id FROM sales_orders WHERE id = ?', [$so]));

        $panel = WaPos::panel($cid);
        $this->assertSame($cust, (int) $panel['customer']['id']);
        $this->assertTrue(in_array($q, array_map('intval', array_column($panel['quotations'], 'id')), true), 'Devis visible dans le panneau');
        $this->assertTrue(in_array($so, array_map('intval', array_column($panel['orders'], 'id')), true), 'Commande active visible');

        $txt = WaPos::draftText($cid, 'order', $so);
        $this->assertContains((string) $this->db()->fetchColumn('SELECT number FROM sales_orders WHERE id = ?', [$so]), $txt);

        // Gestion : notes, étiquettes, priorité, relance, clôture/réouverture, historique
        $note = WaInbox::addNote($cid, 'Client pressé, livrer samedi');
        $tag = (int) $this->db()->fetchColumn('SELECT id FROM wa_tags ORDER BY id LIMIT 1');
        WaInbox::setTags($cid, [$tag]);
        WaInbox::setPriority($cid, 'urgent');
        $this->assertThrows(fn() => WaInbox::addFollowup($cid, date('Y-m-d H:i', time() - 3600), 'x'), \DomainException::class, 'future');
        $fu = WaInbox::addFollowup($cid, date('Y-m-d H:i', time() + 3600), 'Rappeler pour le BAT');
        $this->db()->query('UPDATE wa_followups SET due_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$fu]);
        $this->assertContains('1', WaInbox::notifyDueFollowups());
        WaInbox::closeFollowup($cid, $fu);
        WaInbox::setStatus($cid, 'closed');
        $this->assertSame('closed', WaInbox::find($cid)['status']);
        $this->inbound($from, 'Merci !');
        $this->assertSame('open', WaInbox::find($cid)['status'], 'Rouverte par un message du client');
        $actions = array_column(WaInbox::history($cid), 'action');
        foreach (['note', 'tags', 'priority', 'followup', 'close', 'reopen', 'document', 'order'] as $a) {
            $this->assertTrue(in_array($a, $actions, true), 'Historique : ' . $a);
        }
        WaInbox::deleteNote($cid, $note);

        // Statistiques : devis et commande attribués à WhatsApp
        $s = WaAnalytics::summary(date('Y-m-01'), date('Y-m-d'));
        $this->assertTrue($s['kpi']['quotations'] >= 1 && $s['kpi']['orders'] >= 1, 'Devis et commandes WhatsApp comptés');
        $this->assertTrue($s['kpi']['avg_response_min'] !== null, 'Délai de réponse calculé');
    }

    public function testAgentVisibilityAndAssignment(): void
    {
        self::account();
        $a = $this->inbound(self::phone(), 'Conversation A');
        $b = $this->inbound(self::phone(), 'Conversation B');
        $cashier = Fixtures::userId('cashier');
        WaInbox::assign((int) $a['id'], Fixtures::userId('manager'));
        WaInbox::assign((int) $b['id'], null);

        Fixtures::actingAs('cashier');
        $ids = array_map('intval', array_column(WaInbox::list(['status' => 'all'], 200), 'id'));
        $this->assertFalse(in_array((int) $a['id'], $ids, true), 'Conversation d\'un collègue masquée');
        $this->assertTrue(in_array((int) $b['id'], $ids, true), 'Conversation non attribuée visible');
        $this->assertThrows(fn() => WaInbox::require((int) $a['id']), \DomainException::class, 'autre agent');

        Fixtures::actingAs('admin');
        WaInbox::assign((int) $b['id'], $cashier, true);
        $this->assertSame($cashier, (int) WaInbox::find((int) $b['id'])['assigned_to']);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_conversation_events WHERE conversation_id = ? AND action = 'transfer'", [$b['id']]));
        Fixtures::actingAs('cashier');
        $this->assertSame(1, count(WaInbox::list(['box' => 'mine', 'status' => 'all'])), 'Boîte « mes conversations »');
        Fixtures::actingAs('admin');
    }

    public function testAiAssistantSuggestsButNeverConfirms(): void
    {
        self::account();
        $pid = (int) $this->db()->fetchColumn("SELECT id FROM ai_providers WHERE code = 'anthropic'");
        AiProviders::save($pid, ['api_key' => 'test-key-123456', 'base_url' => self::stub(), 'is_active' => 1]);
        Settings::set('ai_daily_budget_mad', 1000, 'ai', 'decimal');
        Settings::set('ai_monthly_budget_mad', 10000, 'ai', 'decimal');
        Settings::set('ai_user_daily_jobs', 500, 'ai', 'int');

        $from = self::phone();
        $conv = $this->inbound($from, 'salam bghit 500 cartes visite o bache 2m f 1m, wach momkin samedi ?');
        Settings::set('wa_ai_enabled', false, 'whatsapp', 'bool');
        $this->assertThrows(fn() => WaAssistant::analyze((int) $conv['id']), \DomainException::class, 'désactivé');
        Settings::set('wa_ai_enabled', true, 'whatsapp', 'bool');

        $card = Fixtures::product(['name' => 'Cartes de visite premium', 'selling_price' => 0.8, 'track_stock' => 0, 'stock' => 0]);
        $a = WaAssistant::analyze((int) $conv['id']);
        $this->assertSame('quote_request', $a['intent']);
        $this->assertSame(500, (int) $a['items'][0]['quantity']);
        $this->assertSame(200, (int) $a['items'][1]['width_cm']);
        $this->assertTrue(count($a['suggestions']) >= 1, 'Produits du catalogue proposés');
        $this->assertNotContains('DH', (string) $a['suggested_reply'], 'Pas de prix dans la réponse suggérée');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM wa_messages WHERE conversation_id = ? AND direction = 'out'", [$conv['id']]), 'Rien n\'est envoyé automatiquement');
        $req = array_values(array_filter(array_map(static fn($l) => json_decode($l, true), file(BASE_PATH . '/storage/ai_stub.log') ?: []), static fn($r) => ($r['p'] ?? '') === '/v1/messages'));
        $this->assertContains('never state or confirm a price', strtolower(json_encode(end($req)['body']['system'] ?? '')), 'Consigne : ne jamais confirmer de prix');

        // Brouillon de devis : client requis, prix du POS, statut brouillon
        $this->assertThrows(fn() => WaAssistant::draftQuotation((int) $conv['id'], [['product_id' => $card, 'quantity' => 500]]), \DomainException::class, 'fiche client');
        WaInbox::linkCustomer((int) $conv['id'], Fixtures::customer());
        $q = WaAssistant::draftQuotation((int) $conv['id'], [['product_id' => $card, 'quantity' => 500]]);
        $row = $this->db()->fetch('SELECT * FROM quotations WHERE id = ?', [$q]);
        $this->assertSame('draft', $row['status'], 'Jamais envoyé ni confirmé sans un agent');
        $this->assertMoney(400, (float) $this->db()->fetchColumn('SELECT SUM(line_subtotal) FROM quotation_items WHERE quotation_id = ?', [$q]), 'Prix des règles du POS (500 × 0,80)');
    }

    public function testResetKeepsConfigurationAndWipesConversations(): void
    {
        self::account();
        $this->inbound(self::phone(), 'À effacer');
        $tags = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_tags');
        $automations = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_automations');
        ResetService::run(['whatsapp'], false);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_conversations'));
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_messages'));
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_accounts'), 'Compte conservé');
        $this->assertSame($tags, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_tags'), 'Étiquettes conservées');
        $this->assertSame($automations, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM wa_automations'), 'Automatisations conservées');
        $this->assertSame(WaMedia::SEND_TYPES['application/pdf'][0], 'document');
    }
}
