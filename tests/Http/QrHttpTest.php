<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Settings;
use App\Services\Portal\PortalAuth;
use App\Services\Qr\QrSettings;
use App\Services\Qr\QrVerify;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * SMART QR CODE GENERATOR par HTTP : pages FR / AR, permissions par rôle, CSRF, studio (aperçu, enregistrement
 * avec test de lecture), exports décodés, redirection publique (/q/…) avec mot de passe, désactivation et limite
 * de débit, document hébergé, lot depuis une saisie, planche PDF, et espace client B2B isolé.
 */
final class QrHttpTest extends TestCase
{
    private const XHR = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        $this->db()->query('DELETE FROM qr_code_rate_limits');
        $this->db()->query("DELETE FROM qr_code_settings WHERE setting_key IN ('rate_limit_per_minute', 'public_base_url')");
        QrSettings::reset();
        Settings::set('portal_enabled', true, 'portal', 'bool');
        Settings::set('portal_registration', true, 'portal', 'bool');
        Settings::set('portal_require_verification', false, 'portal', 'bool');
        PortalAuth::reset();
    }

    private function clean(string $body, string $where): void
    {
        $this->assertSame(0, preg_match('/\bqr\.[a-z_]+(?:\.[a-zA-Z_]+)+\b/', strip_tags($body), $m), $where . ' : clé non traduite ' . ($m[0] ?? ''));
        $this->assertNotContains('Warning:', $body);
        $this->assertNotContains('Fatal error', $body);
        $this->assertNotContains('Deprecated:', $body);
    }

    /** Crée un QR par le studio (AJAX) et renvoie la réponse JSON. */
    private function create(Http $h, array $in): array
    {
        $h->get('qr/new?type=' . ($in['qr_type'] ?? 'url'));
        $h->post('qr/codes', $in, true, self::XHR);
        return $h->data() + ['_status' => $h->status];
    }

    public function testPagesPermissionsAndCsrfInBothLanguages(): void
    {
        $m = (new Http())->login('t_manager');
        $r = $this->create($m, ['qr_type' => 'url', 'mode' => 'static', 'name' => 'Pages', 'data' => ['url' => 'https://example.com/pages']]);
        $this->assertTrue($r['success'] ?? false, 'création');
        $id = (int) $r['id'];
        $pages = ['qr', 'qr/codes', 'qr/new', 'qr/new?type=vcard', 'qr/new?type=wifi', 'qr/new?type=payment', 'qr/new?type=event', 'qr/new?type=document',
            'qr/codes/' . $id, 'qr/codes/' . $id . '?tab=links', 'qr/codes/' . $id . '?tab=history', 'qr/codes/' . $id . '/edit',
            'qr/campaigns', 'qr/bulk', 'qr/sheet', 'qr/analytics', 'qr/templates', 'qr/settings'];
        foreach (['fr', 'ar'] as $loc) {
            $m->get('qr');
            $m->post('qr/locale', ['locale' => $loc, 'back' => 'qr']);
            foreach ($pages as $p) {
                $m->get($p);
                $this->assertSame(200, $m->status, $loc . ' ' . $p);
                $this->clean($m->body, $loc . ' ' . $p);
            }
            if ($loc === 'ar') {
                $m->get('qr');
                $this->assertContains('dir="rtl"', $m->body);
                $this->assertContains('رموز QR', $m->body);
            }
        }
        $m->post('qr/locale', ['locale' => 'fr', 'back' => 'qr']);
        // Rôle stock : aucun accès ; caisse : création statique seulement, pas de réglages ni de dynamique
        $s = (new Http())->login('t_stock');
        $s->get('qr');
        $this->assertSame(403, $s->status);
        $s->get('q/' . 'AbCdEf2345');
        $this->assertSame(404, $s->status, 'la redirection publique répond même sans droit');
        $c = (new Http())->login('t_cashier');
        $c->get('qr/settings');
        $this->assertSame(403, $c->status);
        $c->get('qr/codes/' . $id . '/export?f=svg');
        $this->assertSame(403, $c->status, 'export réservé');
        $r = $this->create($c, ['qr_type' => 'url', 'mode' => 'dynamic', 'data' => ['url' => 'https://example.com/caisse']]);
        $this->assertFalse($r['success'] ?? true, 'dynamique refusé à la caisse');
        $this->assertSame(422, $r['_status']);
        // CSRF obligatoire
        $n = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM qr_codes');
        $m->post('qr/codes', ['_csrf' => 'mauvais', 'qr_type' => 'text', 'data' => ['text' => 'pirate']], false, self::XHR);
        $this->assertSame($n, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM qr_codes'));
    }

    public function testStudioExportsAndPublicRedirect(): void
    {
        $m = (new Http())->login('t_manager');
        $m->get('qr/new?type=url');
        // Aperçu : SVG + erreurs par champ
        $m->post('qr/preview', ['qr_type' => 'url', 'mode' => 'dynamic', 'data' => ['url' => 'pas une url'], 'design' => ['module' => 'rounded']], true, self::XHR);
        $p = $m->data();
        $this->assertTrue($p['success']);
        $this->assertTrue(isset($p['field_errors']['url']), 'erreur de champ');
        $m->post('qr/preview', ['qr_type' => 'url', 'mode' => 'static', 'data' => ['url' => 'example.com/apercu'], 'design' => ['module' => 'dots', 'fg' => '#1f3a93']], true, self::XHR);
        $p = $m->data();
        $this->assertContains('<svg', (string) $p['svg']);
        $this->assertSame('https://example.com/apercu', $p['payload']);
        // Création d'un QR dynamique : test de lecture réel à l'enregistrement
        $r = $this->create($m, ['qr_type' => 'url', 'mode' => 'dynamic', 'name' => 'Affiche HTTP', 'data' => ['url' => 'https://example.com/v1'],
            'design' => ['module' => 'rounded', 'eye_outer' => 'circle', 'ecc' => 'Q', 'size_mm' => 35, 'frame' => 'banner_bottom', 'caption' => 'Scannez-moi']]);
        $this->assertTrue($r['ready'] ?? false, 'QR vérifié ' . json_encode($r, JSON_UNESCAPED_UNICODE));
        $this->assertTrue($r['verify']['decode']['passed']);
        $id = (int) $r['id'];
        $q = $this->db()->fetch('SELECT short_code, payload FROM qr_codes WHERE id = ?', [$id]);
        // Exports : PNG décodé = adresse courte ; SVG ; PDF
        $m->get('qr/codes/' . $id . '/export?f=png&dpi=300');
        $this->assertSame(200, $m->status);
        $this->assertSame("\x89PNG", substr($m->body, 0, 4));
        $png1 = $m->body;
        $this->assertSame($q['payload'], QrVerify::decode($png1)['text']);
        $m->get('qr/codes/' . $id . '/export?f=svg');
        $this->assertContains('image/svg+xml', $m->headers['content-type'] ?? '');
        $this->assertContains('Scannez-moi', $m->body);
        $m->get('qr/codes/' . $id . '/export?f=pdf&marks=1');
        $this->assertSame('%PDF', substr($m->body, 0, 4));
        // Redirection publique
        $v = new Http();
        $v->get('q/' . $q['short_code'], ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel) Chrome/126 Mobile']);
        $this->assertSame(302, $v->status);
        $this->assertSame('https://example.com/v1', $v->location());
        $this->assertContains('no-store', $v->headers['cache-control'] ?? '');
        // Nouvelle destination sans changer l'image
        $m->get('qr/codes/' . $id . '?tab=dynamic');
        $m->post('qr/codes/' . $id . '/destination', ['destination' => 'https://example.com/v2', 'note' => 'Saison 2']);
        $this->assertSame(302, $m->status);
        $v->get('q/' . $q['short_code']);
        $this->assertSame('https://example.com/v2', $v->location());
        $m->get('qr/codes/' . $id . '/export?f=png&dpi=300');
        $this->assertSame(md5($png1), md5($m->body), 'image identique après changement de destination');
        // Mot de passe
        $m->get('qr/codes/' . $id . '?tab=dynamic');
        $m->post('qr/codes/' . $id . '/access', ['password' => 'secret42']);
        $w = new Http();
        $w->get('q/' . $q['short_code']);
        $this->assertSame(200, $w->status);
        $this->assertContains('name="password"', $w->body);
        $w->post('q/' . $q['short_code'], ['password' => 'mauvais']);
        $this->assertSame(401, $w->status);
        $w->post('q/' . $q['short_code'], ['password' => 'secret42']);
        $this->assertSame(302, $w->status);
        $this->assertSame('https://example.com/v2', $w->location());
        // Désactivation
        $m->get('qr/codes/' . $id . '?tab=dynamic');
        $m->post('qr/codes/' . $id . '/active', ['on' => '0']);
        $v->get('q/' . $q['short_code']);
        $this->assertSame(410, $v->status);
        $this->clean($v->body, 'page publique');
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM qr_code_scans WHERE qr_id = ? AND outcome = 'inactive'", [$id]) >= 1);
        // Limite de débit
        $this->db()->query("INSERT INTO qr_code_settings (setting_key, setting_value) VALUES ('rate_limit_per_minute', '5') ON DUPLICATE KEY UPDATE setting_value = '5'");
        $this->db()->query('DELETE FROM qr_code_rate_limits');
        $codes = [];
        for ($i = 0; $i < 7; $i++) {
            $codes[] = (new Http())->get('q/' . $q['short_code'])->status;
        }
        $this->assertTrue(in_array(429, $codes, true), 'limite de débit atteinte : ' . implode(',', $codes));
        $this->db()->query("DELETE FROM qr_code_settings WHERE setting_key = 'rate_limit_per_minute'");
        $this->db()->query('DELETE FROM qr_code_rate_limits');
        // Document PDF hébergé, servi par un jeton public
        $pdf = tempnam(sys_get_temp_dir(), 'qrdoc') . '.pdf';
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $m->get('qr/new?type=document');
        $m->upload('qr/assets', ['kind' => 'document'], ['file' => [$pdf, 'application/pdf', 'menu.pdf']]);
        $up = $m->data();
        @unlink($pdf);
        $this->assertTrue($up['success'] ?? false, 'envoi du PDF');
        $d = new Http();
        $d->get(preg_replace('#^https?://[^/]+/#', '', (string) $up['url']));
        $this->assertSame(200, $d->status);
        $this->assertSame('%PDF', substr($d->body, 0, 4));
        $bad = tempnam(sys_get_temp_dir(), 'qrbad') . '.pdf';
        file_put_contents($bad, '<?php echo 1;');
        $m->upload('qr/assets', ['kind' => 'document'], ['file' => [$bad, 'application/pdf', 'evil.pdf']]);
        @unlink($bad);
        $this->assertSame(422, $m->status, 'faux PDF refusé');
    }

    public function testBulkSheetProductionAndClientIsolation(): void
    {
        $m = (new Http())->login('t_manager');
        // Lot depuis une saisie : 3 valides, 1 doublon, 1 invalide
        $m->get('qr/bulk');
        $text = "name;url\nA;https://example.com/a\nB;https://example.com/b\nC;https://example.com/c\nA bis;https://example.com/a\nX;ftp://bad";
        $m->post('qr/bulk', ['source' => 'manual', 'qr_type' => 'url', 'mode' => 'static', 'text' => $text, 'name' => 'Lot HTTP']);
        $this->assertSame(302, $m->status);
        $this->assertMatches('#qr/bulk/(\d+)$#', $m->location());
        preg_match('#qr/bulk/(\d+)$#', $m->location(), $mm);
        $bid = (int) $mm[1];
        $m->get('qr/bulk/' . $bid);
        $this->assertSame(200, $m->status);
        $this->clean($m->body, 'lot');
        $m->post('qr/bulk/' . $bid . '/generate', ['limit' => 20], true, self::XHR);
        $g = $m->data();
        $this->assertSame(3, $g['generated']);
        $this->assertSame(3, $g['verified']);
        $this->assertSame(0, $g['remaining']);
        $m->get('qr/bulk/' . $bid);
        $m->post('qr/bulk/' . $bid . '/zip', ['formats' => ['svg', 'png'], 'dpi' => 150, 'sheet' => '1', 'paper' => 'A4', 'preset' => 'sticker_40', 'marks' => '1']);
        $this->assertSame("PK\x03\x04", substr($m->body, 0, 4));
        $m->get('qr/bulk/' . $bid . '/report');
        $this->assertContains('text/csv', $m->headers['content-type'] ?? '');
        $this->assertSame(6, count(array_filter(explode("\n", trim($m->body)))), 'en-tête + 5 lignes');
        // Planche PDF
        $ids = $this->db()->fetchAll('SELECT id FROM qr_codes WHERE bulk_batch_id = ?', [$bid]);
        $m->get('qr/sheet');
        $items = [];
        foreach ($ids as $r) {
            $items[(int) $r['id']] = 4;
        }
        $m->post('qr/sheet', ['items' => $items, 'paper' => 'A4', 'preset' => 'sticker_40', 'marks' => '1', 'download' => '1']);
        $this->assertSame('%PDF', substr($m->body, 0, 4));
        // Espace client : deux comptes, un seul voit le QR
        $a = new Http();
        $b = new Http();
        foreach ([[$a, 'Assia'], [$b, 'Brahim']] as [$h, $name]) {
            $h->get('client/register');
            $h->post('client/register', ['full_name' => $name . ' QR', 'company_name' => 'Société ' . $name . ' QR', 'phone' => '0661234567',
                'email' => strtolower($name) . '.' . bin2hex(random_bytes(3)) . '@example.test', 'password' => 'Portail#2026x', 'password_confirm' => 'Portail#2026x', 'terms' => '1']);
            $this->assertSame(302, $h->status, 'inscription ' . $name);
        }
        $cid = (int) $this->db()->fetchColumn("SELECT id FROM customers WHERE company_name = 'Société Assia QR' ORDER BY id DESC LIMIT 1");
        $qid = (int) $ids[0]['id'];
        $m->get('qr/codes/' . $qid . '?tab=links');
        $m->post('qr/codes/' . $qid . '/link', ['customer_id' => $cid]);
        $this->assertSame($cid, (int) $this->db()->fetchColumn('SELECT customer_id FROM qr_codes WHERE id = ?', [$qid]));
        $a->get('client/qr');
        $this->assertSame(200, $a->status);
        $this->clean($a->body, 'client qr');
        $this->assertContains('QRB', $this->db()->fetchColumn('SELECT number FROM qr_code_bulk_batches WHERE id = ?', [$bid]));
        $a->get('client/qr/' . $qid);
        $this->assertSame(200, $a->status);
        $a->get('client/qr/' . $qid . '/export?f=png');
        $this->assertSame("\x89PNG", substr($a->body, 0, 4));
        $b->get('client/qr/' . $qid);
        $this->assertSame(404, $b->status, 'isolation entre clients');
        $b->get('client/qr/' . $qid . '/export?f=png');
        $this->assertSame(404, $b->status);
        // Envoi en production (client lié) : une seule fois
        $m->get('qr/codes/' . $qid . '?tab=links');
        $m->post('qr/codes/' . $qid . '/production', ['quantity' => 200]);
        $this->assertMatches('#production/\d+$#', $m->location());
        $po = (int) $this->db()->fetchColumn('SELECT production_order_id FROM qr_codes WHERE id = ?', [$qid]);
        $this->assertTrue($po > 0);
        $this->assertSame(2, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM production_files WHERE production_order_id = ?', [$po]));
        $m->get('qr/codes/' . $qid . '?tab=links');
        $m->post('qr/codes/' . $qid . '/production', ['quantity' => 200]);
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM qr_codes WHERE id = ? AND production_order_id = ?', [$qid, $po]));
        // Encart QR sur la fiche client
        $m->get('customers/' . $cid);
        $this->assertContains('id="qr-panel"', $m->body);
    }
}
