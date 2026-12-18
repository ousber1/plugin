<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\Serial\SerialSeries;
use App\Services\Serial\SerialTemplates;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * SMART NUMBERING & SERIAL DESIGNER PRO par HTTP : permissions par rôle, CSRF, concepteur (version / conflit / aperçu),
 * lot complet lancé par le formulaire et traité par la page (tick), fichiers bloqués tant que le lot n'est pas validé,
 * scan au contrôle avec double utilisation refusée, page publique (jeton sensible à la casse, sans donnée client, limite de débit).
 */
final class SerialHttpTest extends TestCase
{
    private const XHR = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    private function setupData(): array
    {
        Fixtures::actingAs('admin');
        $tid = SerialTemplates::save(null, [
            'name' => 'HTTP billet ' . uniqid(), 'w' => 90, 'h' => 50, 'settings' => ['bleed' => 2, 'safe' => 2, 'policy' => 'single_use'],
            'fields' => [['key' => 'name', 'label' => 'Nom', 'default' => 'Invité', 'sample' => 'Nadia']],
            'sides' => [['elements' => [
                ['id' => 'n', 'type' => 'serial', 'x' => 3, 'y' => 3, 'w' => 50, 'h' => 7, 'props' => ['text' => 'N° {serial}', 'size' => 11]],
                ['id' => 'f', 'type' => 'field', 'x' => 3, 'y' => 12, 'w' => 50, 'h' => 6, 'props' => ['text' => '{field.name}']],
                ['id' => 'q', 'type' => 'qrcode', 'x' => 64, 'y' => 20, 'w' => 22, 'h' => 22, 'props' => ['content' => '{verify_url}']],
            ]], ['elements' => []]],
        ]);
        $prefix = 'W' . strtoupper(substr(md5(uniqid('', true)), 0, 4)) . '-';
        $sid = SerialSeries::save(null, ['name' => 'HTTP ' . $prefix, 'prefix' => $prefix, 'digits' => 5, 'zero_pad' => 1, 'start_number' => 1, 'step' => 1]);
        Fixtures::actingAs(null);
        return [$tid, $sid, $prefix];
    }

    private function batchForm(int $tid, int $sid, int $qty): array
    {
        return ['template_id' => $tid, 'series_id' => $sid, 'source' => 'none', 'quantity' => $qty, 'name' => 'Lot HTTP',
            'paper_kind' => 'sheet', 'paper_id' => 0, 'paper_w' => 320, 'paper_h' => 450, 'margin_top' => 8, 'margin_right' => 8, 'margin_bottom' => 8, 'margin_left' => 8,
            'gutter_x' => 4, 'gutter_y' => 4, 'rotation' => 'auto', 'rows' => 0, 'cols' => 0, 'order' => 'cut_stack', 'cut' => 'straight', 'corner_radius' => 0, 'cut_offset' => 0,
            'fold' => 'none', 'lamination' => 'none', 'perforation' => 1, 'marks' => 1, 'slug' => 1, 'cutlines' => 1, 'export' => 'sheets'];
    }

    public function testPermissionsByRole(): void
    {
        [$tid] = $this->setupData();
        $cashier = (new Http())->login('t_cashier');
        foreach (['serial', 'serial/verify', 'serial/batches', 'serial/templates', 'serial/series', 'serial/codes'] as $p) {
            $cashier->get($p);
            $this->assertSame(200, $cashier->status, 'Caissier : ' . $p);
        }
        foreach (['serial/templates/' . $tid, 'serial/batch', 'serial/data', 'serial/imposition', 'serial/settings'] as $p) {
            $cashier->get($p);
            $this->assertSame(403, $cashier->status, 'Caissier refusé : ' . $p);
        }
        $designer = (new Http())->login('t_designer');
        $designer->get('serial/templates/' . $tid);
        $this->assertSame(200, $designer->status);
        $this->assertContains('serial-designer.js', $designer->body);
        $designer->get('serial/batch');
        $this->assertSame(403, $designer->status, 'Le graphiste ne lance pas de lot');
        $designer->get('serial/verify');
        $this->assertSame(403, $designer->status, 'Le graphiste ne valide pas les billets');

        $prod = (new Http())->login('t_production');
        foreach (['serial/batch?template=' . $tid, 'serial/data', 'serial/imposition'] as $p) {
            $prod->get($p);
            $this->assertSame(200, $prod->status, 'Production : ' . $p);
        }
        $prod->get('serial/templates/' . $tid);
        $this->assertSame(403, $prod->status);

        $stock = (new Http())->login('t_stock');
        $stock->get('serial');
        $this->assertSame(403, $stock->status);

        $admin = (new Http())->login('t_admin');
        foreach (['serial', 'serial/products', 'serial/designer', 'serial/templates', 'serial/series', 'serial/data', 'serial/codes', 'serial/imposition',
                     'serial/batch', 'serial/batches', 'serial/verify', 'serial/settings', 'serial/templates/' . $tid] as $p) {
            $admin->get($p);
            $this->assertTrue(in_array($admin->status, [200, 302], true), 'Admin : ' . $p . ' → ' . $admin->status);
            $this->assertNotContains('Fatal error', $admin->body);
        }
        // Arabe : même pages, sens RTL
        $admin->post('serial/locale', ['locale' => 'ar', 'back' => 'serial/verify']);
        $admin->get('serial/verify');
        $this->assertContains('dir="rtl"', $admin->body);
        $this->assertContains('التحقق', $admin->body);
        $admin->post('serial/locale', ['locale' => 'fr', 'back' => 'serial']);
    }

    public function testDesignerSaveConflictCheckAndPreview(): void
    {
        [$tid] = $this->setupData();
        $tpl = SerialTemplates::load($tid);
        $h = (new Http())->login('t_designer');
        $h->get('serial/templates/' . $tid);

        $h->post('serial/templates/' . $tid, ['_csrf' => 'bad', 'template' => json_encode($tpl), 'version' => $tpl['version']], true, self::XHR);
        $this->assertTrue($h->status === 403 || $h->status === 419, 'CSRF → ' . $h->status);

        $tpl['name'] = 'Renommé HTTP';
        $tpl['sides'][0]['elements'][] = ['id' => 'bc', 'type' => 'barcode', 'x' => 3, 'y' => 30, 'w' => 50, 'h' => 12, 'props' => ['symbology' => 'code128', 'content' => '{serial}']];
        $h->post('serial/templates/' . $tid, ['template' => json_encode($tpl), 'version' => $tpl['version']], true, self::XHR);
        $this->assertSame(200, $h->status, $h->body);
        $d = $h->data();
        $this->assertSame((int) $tpl['version'] + 1, (int) $d['version']);
        $this->assertSame('Renommé HTTP', SerialTemplates::load($tid)['name']);

        // Version périmée : refus, rien d'écrasé
        $h->post('serial/templates/' . $tid, ['template' => json_encode($tpl), 'version' => $tpl['version']], true, self::XHR);
        $this->assertSame(409, $h->status);
        $this->assertSame((int) $d['version'], (int) SerialTemplates::load($tid)['version']);

        // Contrôle : un élément hors format est signalé
        $bad = $tpl;
        $bad['sides'][0]['elements'][] = ['id' => 'out', 'type' => 'text', 'x' => 85, 'y' => 45, 'w' => 30, 'h' => 10, 'props' => ['text' => 'Débord']];
        $h->post('serial/templates/' . $tid . '/check', ['template' => json_encode($bad)], true, self::XHR);
        $this->assertSame(200, $h->status);
        $this->assertTrue(count($h->data()['issues']) > 0, 'Débordement signalé');

        // Aperçu PDF : 3 copies au format fini + fond perdu (94 × 54 mm)
        $h->post('serial/templates/' . $tid . '/preview', ['template' => json_encode($tpl), 'copies' => 3], true, self::XHR);
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $h->body));
    }

    public function testBatchThroughFormTickFilesAndScan(): void
    {
        [$tid, $sid, $prefix] = $this->setupData();
        $h = (new Http())->login('t_admin');
        $h->get('serial/batch?template=' . $tid);
        $this->assertSame(200, $h->status);

        // Aperçu première / milieu / dernière : aucun numéro réservé
        $next = (int) $this->db()->fetchColumn('SELECT next_number FROM serial_numbering_series WHERE id = ?', [$sid]);
        $h->post('serial/batch/preview', $this->batchForm($tid, $sid, 120), true, self::XHR);
        $this->assertSame(200, $h->status, $h->body);
        $labels = json_decode(rawurldecode($h->headers['x-serial-labels'] ?? '[]'), true);
        $this->assertSame([$prefix . '00001', $prefix . '00060', $prefix . '00120'], array_column($labels, 'serial'));
        $this->assertSame($next, (int) $this->db()->fetchColumn('SELECT next_number FROM serial_numbering_series WHERE id = ?', [$sid]));

        // Lancement sans CSRF refusé
        $h->post('serial/batch', ['_csrf' => 'bad'] + $this->batchForm($tid, $sid, 120));
        $this->assertTrue(in_array($h->status, [302, 403, 419], true), 'CSRF lot ' . $h->status);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM serial_production_batches WHERE series_id = ?', [$sid]));

        $h->post('serial/batch', $this->batchForm($tid, $sid, 120));
        $this->assertSame(302, $h->status);
        $bid = (int) $this->db()->fetchColumn('SELECT id FROM serial_production_batches WHERE series_id = ? ORDER BY id DESC LIMIT 1', [$sid]);
        $this->assertTrue($bid > 0, 'Lot créé : ' . ($h->headers['location'] ?? ''));
        $this->assertSame(121, (int) $this->db()->fetchColumn('SELECT next_number FROM serial_numbering_series WHERE id = ?', [$sid]), 'Plage réservée au lancement');

        // Fichier demandé avant la fin : refusé
        $h->get('serial/batches/' . $bid . '/file?f=production-001.pdf');
        $this->assertTrue($h->status >= 300, 'Pas de fichier avant validation : ' . $h->status);

        // La page fait avancer le lot
        $h->get('serial/batches/' . $bid);
        $this->assertContains('/tick', $h->body);
        $s = [];
        for ($i = 0; $i < 60; $i++) {
            $h->post('serial/batches/' . $bid . '/tick', [], true, self::XHR + ['X-CSRF-Token' => (string) $h->csrf]);
            $this->assertSame(200, $h->status, $h->body);
            $s = $h->data();
            if (!in_array($s['status'], ['queued', 'running'], true)) {
                break;
            }
        }
        $this->assertSame('completed', $s['status'], json_encode($s));
        $this->assertTrue($s['validated']);

        $h->get('serial/batches/' . $bid . '/file?f=production-001.pdf');
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $h->get('serial/batches/' . $bid . '/file?f=../../config/config.php');
        $this->assertTrue($h->status >= 300, 'Nom de fichier hors liste refusé');
        $h->get('serial/batches/' . $bid . '/csv');
        $this->assertSame(200, $h->status);
        $this->assertSame(121, substr_count(trim($h->body), "\n") + 1);
        $this->assertSame(2, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM serial_print_history WHERE batch_id = ?', [$bid]));

        // Contrôle à l'entrée : 1re utilisation acceptée, la 2e refusée (même par un autre agent)
        $serial = $prefix . '00042';
        $gate1 = (new Http())->login('t_cashier');
        $gate1->get('serial/verify');
        $gate1->post('serial/verify/lookup', ['q' => $serial, 'channel' => 'scan', 'action' => 'use'], true, self::XHR);
        $this->assertSame('ok', $gate1->data()['result'] ?? null, $gate1->body);
        $gate2 = (new Http())->login('t_manager');
        $gate2->get('serial/verify');
        $gate2->post('serial/verify/lookup', ['q' => $serial, 'channel' => 'scan', 'action' => 'use'], true, self::XHR);
        $this->assertSame('already_used', $gate2->data()['result'] ?? null);
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT use_count FROM serial_generated_records WHERE serial = ?', [$serial]));

        // Recherche par URL du QR
        $token = (string) $this->db()->fetchColumn('SELECT token FROM serial_generated_records WHERE serial = ?', [$prefix . '00007']);
        $gate1->post('serial/verify/lookup', ['q' => 'https://exemple.ma/v/' . $token], true, self::XHR);
        $this->assertSame($prefix . '00007', $gate1->data()['record']['serial'] ?? null);

        // Annulation : motif obligatoire ; le graphiste ne peut pas agir
        $rid = (int) $this->db()->fetchColumn('SELECT id FROM serial_generated_records WHERE serial = ?', [$prefix . '00008']);
        $gate1->post('serial/records/' . $rid . '/act', ['action' => 'cancel', 'note' => ''], true, self::XHR);
        $this->assertSame(422, $gate1->status);
        $des = (new Http())->login('t_designer');
        $des->get('serial');
        $des->post('serial/records/' . $rid . '/act', ['action' => 'use'], true, self::XHR);
        $this->assertSame(403, $des->status);
    }

    public function testPublicVerifyPageAndRateLimit(): void
    {
        [$tid, $sid, $prefix] = $this->setupData();
        $h = (new Http())->login('t_admin');
        $h->get('serial/batch');
        $h->post('serial/batch', $this->batchForm($tid, $sid, 10));
        $bid = (int) $this->db()->fetchColumn('SELECT id FROM serial_production_batches WHERE series_id = ? ORDER BY id DESC LIMIT 1', [$sid]);
        for ($i = 0; $i < 30; $i++) {
            $h->post('serial/batches/' . $bid . '/tick', [], true, self::XHR + ['X-CSRF-Token' => (string) $h->csrf]);
            if (!in_array($h->data()['status'] ?? '', ['queued', 'running'], true)) {
                break;
            }
        }
        $token = (string) $this->db()->fetchColumn('SELECT token FROM serial_generated_records WHERE serial = ?', [$prefix . '00003']);
        $this->db()->query("UPDATE serial_generated_records SET data = JSON_OBJECT('name', 'Client Secret Nadia') WHERE serial = ?", [$prefix . '00003']);

        $this->db()->query("DELETE FROM serial_verification_logs WHERE channel = 'public'");
        $pub = new Http();
        $pub->get('v/' . $token);
        $this->assertSame(200, $pub->status);
        $this->assertContains($prefix . '00003', $pub->body);
        $this->assertNotContains('Client Secret Nadia', $pub->body, 'Aucune donnée client sur la page publique');
        $this->assertContains('noindex', strtolower($pub->headers['x-robots-tag'] ?? ''));

        // Jeton modifié (casse) : inconnu
        $pub->get('v/' . (strtolower($token) !== $token ? strtolower($token) : strtoupper($token)));
        $this->assertSame(404, $pub->status);

        // Limite : après 30 échecs, 429 même pour un jeton valide
        $this->db()->query("DELETE FROM serial_verification_logs WHERE channel = 'public'");
        for ($i = 0; $i < 30; $i++) {
            $this->db()->insert('serial_verification_logs', ['record_id' => null, 'query' => 'x', 'action' => 'lookup', 'result' => 'not_found', 'channel' => 'public', 'ip' => '127.0.0.1']);
        }
        $pub->get('v/' . $token);
        $this->assertSame(429, $pub->status);
        $this->db()->query("DELETE FROM serial_verification_logs WHERE channel = 'public'");
    }
}
