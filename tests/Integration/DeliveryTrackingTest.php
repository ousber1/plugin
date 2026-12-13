<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Settings;
use App\Services\CustomerMailService;
use App\Services\DeliveryNoteService;
use App\Services\InvoiceService;
use App\Services\ProductionService;
use App\Services\SaleService;
use App\Services\TrackingService;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Bons de livraison (générateur depuis facture / ticket / ordre de production / manuel, livraisons partielles,
 * statuts, lien avec la production), fiche de suivi A5 avec QR code, page de suivi publique et e-mails aux
 * clients réellement envoyés à un serveur SMTP de test (avec le bon de livraison en PDF).
 */
final class DeliveryTrackingTest extends TestCase
{
    private static string $mailDir = '';

    public function setUpClass(): void
    {
        // Serveur SMTP de test : chaque e-mail reçu devient un fichier .eml
        self::$mailDir = BASE_PATH . '/storage/logs/tests/mails-' . getmypid();
        @mkdir(self::$mailDir, 0700, true);
        $port = 20000 + random_int(0, 9999);
        $proc = proc_open([PHP_BINARY, BASE_PATH . '/tests/lib/smtp_sink.php', (string) $port, self::$mailDir],
            [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes);
        for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port, $e, $s, 0.1); $i++) {
            usleep(100000);
        }
        register_shutdown_function(static function () use ($proc): void {
            if (is_resource($proc)) {
                proc_terminate($proc);
            }
            array_map('unlink', glob(self::$mailDir . '/*') ?: []);
            @rmdir(self::$mailDir);
        });
        Settings::set('smtp_host', '127.0.0.1', 'mail', 'string');
        Settings::set('smtp_port', $port, 'mail', 'int');
        Settings::set('smtp_encryption', 'none', 'mail', 'string');
        Settings::set('smtp_username', '', 'mail', 'string');
        Settings::set('mail_from_address', 'atelier@example.test', 'mail', 'string');
        Settings::set('customer_email_enabled', true, 'notifications', 'bool');
        Settings::set('customer_email_statuses', ['production', 'ready', 'delivery', 'completed'], 'notifications', 'json');
        Settings::set('customer_email_delivery', true, 'notifications', 'bool');
        Settings::set('customer_email_attach_pdf', true, 'notifications', 'bool');
    }

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Fixtures::openCash();
    }

    /** E-mails reçus par le serveur de test (contenu brut décodé). */
    private function mails(): array
    {
        $out = [];
        foreach (glob(self::$mailDir . '/*.eml') ?: [] as $f) {
            $raw = (string) file_get_contents($f);
            $out[] = $raw . "\n" . implode("\n", array_map(static fn($b) => (string) base64_decode(preg_replace('/\s+/', '', $b), true),
                preg_match_all('/\r?\n\r?\n([A-Za-z0-9+\/=\r\n]{80,})/', $raw, $m) ? $m[1] : []));
        }
        return $out;
    }

    private function sale(int $customer, int $qty = 10): array
    {
        $p = Fixtures::product(['selling_price' => 50, 'name' => 'Kakemono 80×200']);
        return SaleService::checkout(['customer_id' => $customer, 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => $qty, 'unit_price' => 50]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => $qty * 60]]]);
    }

    public function testInvoicePartialDeliveriesNumberingAndLimits(): void
    {
        $c = Fixtures::customer(['address' => '12 rue Atlas', 'city' => 'Casablanca', 'phone' => '0611223344']);
        $sale = $this->sale($c, 10);
        $inv = InvoiceService::fromSale($sale['id']);
        $src = DeliveryNoteService::source('invoice', $inv);
        $this->assertCount(1, $src['items']);
        $line = $src['items'][0];
        $this->assertSame(10.0, (float) $line['remaining'], 'Tout reste à livrer');

        // 1re livraison partielle : 4 sur 10
        $id1 = DeliveryNoteService::create(['source_type' => 'invoice', 'source_id' => $inv],
            [['source_item_id' => $line['id'], 'description' => $line['description'], 'quantity' => 4]]);
        $d1 = DeliveryNoteService::find($id1);
        $this->assertMatches('/^BL-\d{4}-\d{4}$/', $d1['number'], 'Numéro BL- automatique');
        $this->assertMatches('/^[a-f0-9]{32}$/', (string) $d1['tracking_token'], 'Jeton de suivi pour le QR');
        $this->assertSame('ready', $d1['status']);
        $this->assertSame('12 rue Atlas, Casablanca', $d1['address'], 'Adresse reprise de la fiche client');
        $this->assertSame('0611223344', $d1['contact_phone']);
        $this->assertSame($inv, (int) $d1['invoice_id']);

        // Il reste 6 : impossible d'en livrer 7
        $this->assertSame(6.0, (float) DeliveryNoteService::source('invoice', $inv)['items'][0]['remaining']);
        $this->assertThrows(fn() => DeliveryNoteService::create(['source_type' => 'invoice', 'source_id' => $inv],
            [['source_item_id' => $line['id'], 'description' => 'x', 'quantity' => 7]]), \DomainException::class, 'il reste');
        $id2 = DeliveryNoteService::create(['source_type' => 'invoice', 'source_id' => $inv],
            [['source_item_id' => $line['id'], 'description' => $line['description'], 'quantity' => 6]]);
        $this->assertSame(0.0, (float) DeliveryNoteService::source('invoice', $inv)['items'][0]['remaining'], 'Tout est livré');
        $n1 = (int) substr($d1['number'], -4);
        $this->assertSame($n1 + 1, (int) substr(DeliveryNoteService::find($id2)['number'], -4), 'Numérotation continue');

        // Annuler le 2e bon : les 6 redeviennent à livrer
        DeliveryNoteService::cancel($id2, 'Erreur de saisie');
        $this->assertSame(6.0, (float) DeliveryNoteService::source('invoice', $inv)['items'][0]['remaining']);
        $this->assertSame(['ready', 'cancelled'], array_column($this->db()->fetchAll('SELECT to_status FROM delivery_status_history WHERE delivery_id = ? ORDER BY id', [$id2]), 'to_status'));
        // Facture brouillon : refus
        $draft = InvoiceService::saveDraft(null, ['customer_id' => $c, 'items' => [['type' => 'custom', 'description' => 'Test', 'quantity' => 1, 'unit_price' => 10]]]);
        $this->assertThrows(fn() => DeliveryNoteService::source('invoice', $draft), \DomainException::class, 'non validé');
    }

    public function testManualNoteWalkInAndValidation(): void
    {
        $walkIn = (int) $this->db()->fetchColumn('SELECT id FROM customers WHERE is_walk_in = 1 LIMIT 1');
        $this->assertThrows(fn() => DeliveryNoteService::create(['customer_id' => $walkIn], [['description' => 'Bâche', 'quantity' => 1]]),
            \DomainException::class, 'destinataire');
        $this->assertThrows(fn() => DeliveryNoteService::create(['customer_id' => Fixtures::customer()], [['description' => '', 'quantity' => 2]]),
            \DomainException::class, 'au moins une ligne');
        $id = DeliveryNoteService::create(['customer_id' => $walkIn, 'contact_name' => 'Karim B.', 'contact_phone' => '0700000000', 'driver_name' => 'Livreur interne'],
            [['description' => 'Bâche 3×1 m', 'dimensions' => '300 × 100 cm', 'unit' => 'pcs', 'quantity' => '2,5'], ['description' => 'Œillets', 'quantity' => 0]]);
        $items = $this->db()->fetchAll('SELECT * FROM delivery_items WHERE delivery_id = ?', [$id]);
        $this->assertCount(1, $items, 'Ligne à quantité nulle ignorée');
        $this->assertSame(2.5, (float) $items[0]['quantity'], 'Virgule décimale acceptée');
        $this->assertSame(null, $items[0]['ordered_quantity'], 'Bon manuel : pas de quantité commandée');
        // Livraison : nom obligatoire, pas dans le futur ; client comptoir : aucun e-mail
        $this->assertThrows(fn() => DeliveryNoteService::deliver($id, ' '), \DomainException::class, 'nom');
        $this->assertThrows(fn() => DeliveryNoteService::deliver($id, 'Karim', date('Y-m-d H:i', strtotime('+2 days'))), \DomainException::class, 'futur');
        DeliveryNoteService::deliver($id, 'Karim');
        $this->assertSame('delivered', DeliveryNoteService::find($id)['status']);
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM customer_emails WHERE entity_type = 'delivery' AND entity_id = ?", [$id]), 'Jamais d\'e-mail au client comptoir');
        $this->assertThrows(fn() => DeliveryNoteService::ship($id), \DomainException::class);
        // Un bon livré : annulation réservée à l'administrateur
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => DeliveryNoteService::cancel($id, 'Test refus'), \DomainException::class, 'administrateur');
        Fixtures::actingAs('admin');
    }

    public function testProductionTrackingFlowAndCustomerEmails(): void
    {
        $c = Fixtures::customer(['email' => 'acheteur@example.test', 'full_name' => 'Samira Alaoui', 'company_name' => null]);
        $p = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0, 'name' => 'Flyers A5']);
        $before = count($this->mails());
        $po = ProductionService::save(null, ['customer_id' => $c, 'title' => 'Flyers A5 recto-verso', 'deadline' => date('Y-m-d', strtotime('+2 days')) . ' 17:00'],
            [['product_id' => $p, 'quantity' => 500, 'width' => 14.8, 'height' => 21]]);
        $o = $this->db()->fetch('SELECT * FROM production_orders WHERE id = ?', [$po]);
        $this->assertMatches('/^[a-f0-9]{32}$/', (string) $o['tracking_token'], 'Jeton de suivi à la création');
        $this->assertSame($o['tracking_token'], TrackingService::productionToken($po), 'Jeton stable');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM customer_emails WHERE entity_id = ? AND entity_type = 'production_order'", [$po]), '« Commande reçue » non cochée : pas d\'e-mail');

        // Statuts : production puis prêt → 2 e-mails en file, un seul par étape même si on repasse
        ProductionService::setStatus($po, 'production');
        ProductionService::setStatus($po, 'quality_control');
        ProductionService::setStatus($po, 'production', 'retour');
        ProductionService::setStatus($po, 'ready');
        $events = array_column($this->db()->fetchAll("SELECT event FROM customer_emails WHERE entity_type = 'production_order' AND entity_id = ? ORDER BY id", [$po]), 'event');
        $this->assertSame(['status_production', 'status_ready'], $events, 'Étapes cochées seulement, sans doublon');

        // Page de suivi : étapes et avancement
        $t = TrackingService::resolve($o['tracking_token']);
        $this->assertSame('production', $t['type']);
        $steps = TrackingService::timeline($t['row']);
        $codes = array_column($steps, 0);
        $this->assertTrue(in_array('quality_control', $codes, true) && !in_array('design', $codes, true), 'Étapes de design masquées si non utilisées');
        $states = array_combine($codes, array_column($steps, 2));
        $this->assertSame('done', $states['production']);
        $this->assertSame('current', $states['ready']);
        $this->assertSame('todo', $states['completed']);
        $this->assertSame(75, TrackingService::progress($t['row']));
        $this->assertSame(null, TrackingService::resolve('../../etc/passwd'), 'Jeton invalide refusé');
        $this->assertSame(null, TrackingService::resolve(str_repeat('0', 32)));

        // Envoi réel au serveur SMTP de test
        $this->assertContains('2 envoyé(s)', CustomerMailService::processPending());
        $mails = array_slice($this->mails(), $before);
        $this->assertCount(2, $mails, '2 e-mails reçus par le serveur SMTP');
        $this->assertContains('acheteur@example.test', $mails[1]);
        $this->assertContains('prête', $mails[1], 'Message « prête à récupérer »');
        $this->assertContains('/t/' . $o['tracking_token'], $mails[1], 'Lien de suivi dans l\'e-mail');
        $this->assertSame(2, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM customer_emails WHERE entity_id = ? AND entity_type = 'production_order' AND status = 'sent'", [$po]));

        // Bon de livraison depuis l'ordre : expédier → ordre en « Livraison » ; livrer → ordre « Terminé »
        $src = DeliveryNoteService::source('production', $po);
        $dn = DeliveryNoteService::create(['source_type' => 'production', 'source_id' => $po],
            [['source_item_id' => $src['items'][0]['id'], 'description' => $src['items'][0]['description'], 'dimensions' => $src['items'][0]['dimensions'], 'quantity' => 500]]);
        $this->assertSame((int) $src['items'][0]['id'], (int) $this->db()->fetchColumn('SELECT production_order_item_id FROM delivery_items WHERE delivery_id = ?', [$dn]), 'Ligne de production liée');
        DeliveryNoteService::ship($dn, 'Amana');
        $this->assertSame('delivery', $this->db()->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$po]));
        DeliveryNoteService::deliver($dn, 'Samira Alaoui');
        $this->assertSame('completed', $this->db()->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$po]), 'Ordre terminé quand tout est livré');
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'delivery_done' AND entity_id = ?", [$dn]));

        CustomerMailService::processPending();
        $mails = array_slice($this->mails(), $before);
        // production, prêt, livraison (statut), terminé (statut), BL en route, BL livré
        $this->assertCount(6, $mails, 'Avis de production et de livraison envoyés');
        $last = end($mails);
        $this->assertContains('application/pdf', $last, 'Bon de livraison joint en PDF');
        $this->assertContains('bon-livraison-BL-', $last);
        $this->assertContains('%PDF', $last, 'Pièce jointe PDF valide');

        // Envoi manuel (toujours possible, adresse saisie)
        CustomerMailService::sendManual('delivery', $dn, 'autre@example.test');
        $all = $this->mails();
        $this->assertContains('autre@example.test', (string) end($all));
        $this->assertThrows(fn() => CustomerMailService::sendManual('delivery', $dn, 'pas-un-email'), \DomainException::class, 'invalide');
    }

    public function testEmailFailureIsRecordedAndNotified(): void
    {
        $c = Fixtures::customer(['email' => 'erreur@example.test']);
        $dn = DeliveryNoteService::create(['customer_id' => $c], [['description' => 'Panneau', 'quantity' => 1]]);
        $port = Settings::get('smtp_port');
        Settings::set('smtp_port', 1, 'mail', 'int');   // serveur injoignable
        try {
            DeliveryNoteService::ship($dn);
            CustomerMailService::processPending();
        } finally {
            Settings::set('smtp_port', $port, 'mail', 'int');
            // Erreurs SMTP volontaires : retirées du journal technique contrôlé en fin de suite
            foreach (glob(BASE_PATH . '/storage/logs/tests/app-*.log') ?: [] as $f) {
                $lines = file($f) ?: [];
                file_put_contents($f, implode('', array_filter($lines, static fn($l) => !str_contains($l, '127.0.0.1:1)'))));
            }
        }
        $m = $this->db()->fetch("SELECT * FROM customer_emails WHERE entity_type = 'delivery' AND entity_id = ?", [$dn]);
        $this->assertSame('failed', $m['status'], 'Échec enregistré (une seule tentative, pas de doublon)');
        $this->assertNotNull($m['error']);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'customer_email_failed' AND entity_id = ?", [$dn]), 'L\'équipe est prévenue');
        // Désactivé : rien en file
        Settings::set('customer_email_enabled', false, 'notifications', 'bool');
        try {
            $this->assertSame(null, CustomerMailService::delivery($dn, 'delivery_delivered'));
        } finally {
            Settings::set('customer_email_enabled', true, 'notifications', 'bool');
        }
    }

    public function testPdfFormatsAndSaleSource(): void
    {
        $c = Fixtures::customer();
        $sale = $this->sale($c, 3);
        $dn = DeliveryNoteService::create(['source_type' => 'sale', 'source_id' => $sale['id']],
            array_map(static fn($i) => ['source_item_id' => $i['id'], 'description' => $i['description'], 'quantity' => $i['remaining']], DeliveryNoteService::source('sale', $sale['id'])['items']));
        $this->assertSame((int) $sale['id'], (int) DeliveryNoteService::find($dn)['sale_id']);
        foreach (['a4' => [595.28, 841.89], 'a5' => [419.53, 595.28]] as $fmt => [$w, $h]) {
            $pdf = DeliveryNoteService::pdf($dn, $fmt);
            $this->assertSame('%PDF', substr($pdf, 0, 4));
            $this->assertTrue((bool) preg_match('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+([\d.]+)\s+([\d.]+)#', $pdf, $m), 'MediaBox présente');
            $this->assertTrue(abs((float) $m[1] - $w) < 1 && abs((float) $m[2] - $h) < 1, "Page {$fmt} : {$m[1]} × {$m[2]} pt");
        }
    }
}
