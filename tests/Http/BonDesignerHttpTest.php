<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\BonDesigner\BonSeriesService;
use App\Services\BonDesigner\BonTemplateService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * BON DESIGNER PRO par HTTP : permissions par rôle, CSRF, enregistrement XHR du concepteur (versions),
 * aperçu PDF A5, lot numéroté, impression (historique), bon rempli et lots simultanés sans doublon.
 */
final class BonDesignerHttpTest extends TestCase
{
    private function setupData(): array
    {
        Fixtures::actingAs('admin');
        $tid = BonTemplateService::createFromPreset('commande', 'HTTP test ' . uniqid());
        $prefix = 'H' . strtoupper(substr(md5(uniqid('', true)), 0, 5)) . '-';
        $sid = BonSeriesService::save(null, ['name' => 'Série ' . $prefix, 'prefix' => $prefix, 'suffix' => '', 'digits' => 4,
            'next_number' => 1, 'template_id' => $tid, 'is_active' => 1]);
        Fixtures::actingAs(null);
        return [$tid, $sid, $prefix];
    }

    public function testPermissionsByRole(): void
    {
        [$tid] = $this->setupData();
        $cashier = new Http();
        $cashier->login('t_cashier');
        foreach (['bon-designer', 'bon-designer/documents', 'bon-designer/history', 'bon-designer/batch', 'bon-designer/fill'] as $p) {
            $cashier->get($p);
            $this->assertSame(200, $cashier->status, 'Caissier : ' . $p);
        }
        foreach (['bon-designer/templates', 'bon-designer/templates/' . $tid, 'bon-designer/company', 'bon-designer/series', 'bon-designer/settings'] as $p) {
            $cashier->get($p);
            $this->assertSame(403, $cashier->status, 'Caissier refusé : ' . $p);
        }

        $designer = new Http();
        $designer->login('t_designer');
        $designer->get('bon-designer/templates/' . $tid);
        $this->assertSame(200, $designer->status);
        $this->assertContains('bon-designer.js', $designer->body);
        $designer->get('bon-designer/batch');
        $this->assertSame(403, $designer->status, 'Le graphiste ne génère pas de lots');

        $stock = new Http();
        $stock->login('t_stock');
        $stock->get('bon-designer');
        $this->assertSame(403, $stock->status);

        $admin = new Http();
        $admin->login('t_admin');
        foreach (['bon-designer', 'bon-designer/company', 'bon-designer/templates', 'bon-designer/series', 'bon-designer/settings', 'bon-designer/generations/0'] as $p) {
            $admin->get($p);
            $this->assertTrue(in_array($admin->status, [200, 302], true), 'Admin : ' . $p . ' → ' . $admin->status);
        }
    }

    public function testDesignerSaveVersionCsrfAndPreview(): void
    {
        [$tid] = $this->setupData();
        $tpl = BonTemplateService::load($tid);
        $h = new Http();
        $h->login('t_designer');
        $h->get('bon-designer/templates/' . $tid);
        $xhr = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

        // Sans CSRF : refus, version inchangée
        $h->post('bon-designer/templates/' . $tid, ['_csrf' => 'bad', 'template' => json_encode($tpl), 'version' => $tpl['version']], true, $xhr);
        $this->assertTrue($h->status === 403 || $h->status === 419, 'CSRF → ' . $h->status);
        $this->assertSame((int) $tpl['version'], (int) $this->db()->fetchColumn('SELECT version FROM bon_templates WHERE id = ?', [$tid]));

        $tpl['name'] = 'Renommé HTTP';
        $tpl['pages'][1]['elements'][] = ['type' => 'text', 'x' => 10, 'y' => 150, 'w' => 60, 'h' => 8, 'props' => ['text' => 'Merci pour votre confiance']];
        $h->post('bon-designer/templates/' . $tid, ['template' => json_encode($tpl), 'version' => $tpl['version']], true, $xhr);
        $this->assertSame(200, $h->status, $h->body);
        $d = $h->data();
        $this->assertTrue($d['success'] ?? false);
        $this->assertSame((int) $tpl['version'] + 1, (int) $d['version']);
        $saved = BonTemplateService::load($tid);
        $this->assertSame('Renommé HTTP', $saved['name']);
        $this->assertContains('Merci pour votre confiance', json_encode($saved['pages'][1], JSON_UNESCAPED_UNICODE));
        $this->assertNotContains('Merci pour votre confiance', json_encode($saved['pages'][0], JSON_UNESCAPED_UNICODE));

        // Version périmée : conflit, rien d'écrasé
        $h->post('bon-designer/templates/' . $tid, ['template' => json_encode($tpl), 'version' => $tpl['version']], true, $xhr);
        $this->assertSame(422, $h->status);
        $this->assertSame((int) $d['version'], (int) $this->db()->fetchColumn('SELECT version FROM bon_templates WHERE id = ?', [$tid]));

        // JSON invalide
        $h->post('bon-designer/templates/' . $tid, ['template' => '{oops', 'version' => $d['version']], true, $xhr);
        $this->assertSame(422, $h->status);

        // Aperçu : PDF de 2 pages A5
        $h->post('bon-designer/templates/' . $tid . '/preview', ['template' => json_encode($saved), 'sample' => '1'], true, $xhr);
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertContains('application/pdf', $h->headers['content-type'] ?? '');
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $h->body));
        $this->assertMatches('#/MediaBox\s*\[\s*0 0 419\.52\d* 595\.27\d*#', $h->body);

        // Export JSON du modèle puis import → nouveau modèle
        $h->get('bon-designer/templates/' . $tid . '/export');
        $this->assertSame(200, $h->status);
        $this->assertContains('attachment', $h->headers['content-disposition'] ?? '');
        $json = $h->body;
        $this->assertSame(2, count(json_decode($json, true)['template']['pages'] ?? json_decode($json, true)['pages'] ?? []));
        $before = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_templates');
        $f = tempnam(sys_get_temp_dir(), 'bonimp') . '.json';
        file_put_contents($f, $json);
        $h->get('bon-designer/templates');
        $h->upload('bon-designer/templates/import', [], ['file' => [$f, 'application/json', 'modele.json']]);
        @unlink($f);
        $this->assertSame(302, $h->status);
        $this->assertSame($before + 1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_templates'));
    }

    public function testBatchPrintFillAndHistory(): void
    {
        [$tid, $sid, $prefix] = $this->setupData();
        $h = new Http();
        $h->login('t_cashier');
        $h->get('bon-designer/batch');
        $this->assertSame(200, $h->status);

        // Aperçu de numérotation (AJAX)
        $h->get('bon-designer/series/' . $sid . '/preview?count=10', ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(200, $h->status);
        $this->assertContains($prefix . '0001', $h->body);
        $this->assertContains($prefix . '0010', $h->body);

        // Sans CSRF : aucun bon
        $h->post('bon-designer/batch', ['_csrf' => 'x', 'series_id' => $sid, 'template_id' => $tid, 'count' => 5]);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ?', [$sid]));

        $h->get('bon-designer/batch');
        $h->post('bon-designer/batch', ['series_id' => $sid, 'template_id' => $tid, 'start' => 1, 'end' => 25]);
        $this->assertSame(302, $h->status);
        $this->assertMatches('#generations/(\d+)#', $h->location());
        preg_match('#generations/(\d+)#', $h->location(), $m);
        $logId = (int) $m[1];
        $log = $this->db()->fetch('SELECT * FROM bon_generation_logs WHERE id = ?', [$logId]);
        $this->assertSame(25, (int) $log['documents']);
        $this->assertSame(50, (int) $log['pages']);
        $this->assertSame($prefix . '0001', $log['first_number']);
        $this->assertSame($prefix . '0025', $log['last_number']);
        $this->assertSame(26, (int) $this->db()->fetchColumn('SELECT next_number FROM bon_numbering_series WHERE id = ?', [$sid]));

        $h->get('bon-designer/generations/' . $logId);
        $this->assertSame(200, $h->status);
        $this->assertContains($prefix . '0025', $h->body);

        // Re-générer la même plage : refus (doublons)
        $h->post('bon-designer/batch', ['series_id' => $sid, 'template_id' => $tid, 'start' => 20, 'end' => 30]);
        $this->assertSame(25, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ?', [$sid]));

        // Impression des deux copies (par défaut) : 50 pages, historique enregistré
        $prints = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_print_history');
        $h->get('bon-designer/generations/' . $logId);
        $h->post('bon-designer/print', ['log' => $logId, 'dl' => '1']);
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertContains('attachment', $h->headers['content-disposition'] ?? '');
        $this->assertSame(50, preg_match_all('#/Type\s*/Page[^s]#', $h->body));
        $row = $this->db()->fetch('SELECT * FROM bon_print_history ORDER BY id DESC LIMIT 1');
        $this->assertSame($prints + 1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_print_history'));
        $this->assertSame('both', $row['mode']);
        $this->assertSame('batch', $row['scope']);
        $this->assertSame(50, (int) $row['pages']);

        // Original seulement, sélection de 2 bons → 2 pages
        $ids = array_map(fn ($r) => (int) $r['id'], $this->db()->fetchAll('SELECT id FROM bon_generated_documents WHERE series_id = ? ORDER BY id LIMIT 2', [$sid]));
        $h->post('bon-designer/print', ['ids' => $ids, 'mode' => 'original']);
        $this->assertSame(200, $h->status);
        $this->assertContains('inline', $h->headers['content-disposition'] ?? '');
        $this->assertSame(2, preg_match_all('#/Type\s*/Page[^s]#', $h->body));
        $this->assertSame('selection', $this->db()->fetchColumn('SELECT scope FROM bon_print_history ORDER BY id DESC LIMIT 1'));

        // Bon rempli : prend le numéro suivant
        $h->get('bon-designer/fill?template=' . $tid);
        $this->assertSame(200, $h->status);
        $h->post('bon-designer/fill', ['series_id' => $sid, 'template_id' => $tid,
            'customer' => ['name' => 'Client HTTP'], 'items' => [['code' => 'A1', 'designation' => 'Flyers A5', 'qty' => '2', 'unit_price' => '150']]]);
        $this->assertSame(302, $h->status);
        $doc = $this->db()->fetch('SELECT * FROM bon_generated_documents WHERE series_id = ? ORDER BY id DESC LIMIT 1', [$sid]);
        $this->assertSame($prefix . '0026', $doc['number']);
        $this->assertContains('Client HTTP', (string) $doc['data']);
        $h->get('bon-designer/documents/' . $doc['id']);
        $this->assertSame(200, $h->status);
        $this->assertContains($prefix . '0026', $h->body);

        // Historique et liste
        $h->get('bon-designer/history');
        $this->assertSame(200, $h->status);
        $h->get('bon-designer/documents?q=' . urlencode($prefix . '0026'));
        $this->assertSame(200, $h->status);
        $this->assertContains($prefix . '0026', $h->body);

        // Annulation : le numéro reste consommé
        $h->post('bon-designer/documents/' . $doc['id'] . '/cancel', ['reason' => 'Erreur client']);
        $this->assertSame('cancelled', $this->db()->fetchColumn('SELECT status FROM bon_generated_documents WHERE id = ?', [$doc['id']]));
        $this->assertSame(27, (int) $this->db()->fetchColumn('SELECT next_number FROM bon_numbering_series WHERE id = ?', [$sid]));
    }

    public function testConcurrentBatchesNeverDuplicateNumbers(): void
    {
        [$tid, $sid, $prefix] = $this->setupData();
        $clients = [];
        for ($i = 0; $i < 4; $i++) {
            $c = new Http();
            $c->login($i % 2 ? 't_cashier' : 't_admin');
            $c->get('bon-designer/batch');
            $clients[] = $c;
        }
        // 4 lots de 15 bons lancés en même temps, numérotation automatique (sans numéro de départ)
        $mh = curl_multi_init();
        $hs = [];
        foreach ($clients as $i => $c) {
            $ch = curl_init(rtrim(Http::$base, '/') . '/bon-designer/batch');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_NOPROXY => '*', CURLOPT_TIMEOUT => 60,
                CURLOPT_COOKIEFILE => $c->jarPath(),
                CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $c->csrf, 'series_id' => $sid, 'template_id' => $tid, 'count' => 15])]);
            curl_multi_add_handle($mh, $ch);
            $hs[$i] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.2);
            }
        } while ($running && $st === CURLM_OK);
        foreach ($hs as $ch) {
            $this->assertSame(302, (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE));
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);

        $numbers = array_column($this->db()->fetchAll('SELECT number FROM bon_generated_documents WHERE series_id = ? ORDER BY number', [$sid]), 'number');
        $this->assertCount(60, $numbers);
        $this->assertCount(60, array_unique($numbers), 'Aucun doublon');
        $this->assertSame($prefix . '0001', $numbers[0]);
        $this->assertSame($prefix . '0060', $numbers[59]);
        $this->assertSame(61, (int) $this->db()->fetchColumn('SELECT next_number FROM bon_numbering_series WHERE id = ?', [$sid]));
        $this->assertSame(120, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_pages p JOIN bon_generated_documents d ON d.id = p.document_id WHERE d.series_id = ?', [$sid]));
        // Chaque bon : exactement 2 pages, original puis duplicata
        $bad = (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM (SELECT p.document_id, COUNT(*) n, GROUP_CONCAT(p.copy_type ORDER BY p.page_no) c
            FROM bon_generated_pages p JOIN bon_generated_documents d ON d.id = p.document_id WHERE d.series_id = ? GROUP BY p.document_id
            HAVING n <> 2 OR c <> 'original,duplicate') x", [$sid]);
        $this->assertSame(0, $bad);
    }
}
