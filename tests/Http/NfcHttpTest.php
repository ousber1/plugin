<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Settings;
use App\Services\Nfc\NfcCatalog;
use App\Services\Nfc\NfcJobs;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcSetup;
use App\Services\Portal\PortalAuth;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * SMART NFC BUSINESS CARD STUDIO par HTTP : les 14 pages + fiche commande (tous onglets) en FR et AR sans clé non
 * traduite, permissions par rôle, CSRF, création de commande par le formulaire, chiffrage AJAX, profil public
 * (actif / suspendu = 410 sans donnée / vCard / bouton), QR décodé, et espace client isolé entre deux comptes.
 */
final class NfcHttpTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        NfcSetup::ensure();
        $this->db()->query('DELETE FROM qr_code_rate_limits');
        Settings::set('portal_enabled', true, 'portal', 'bool');
        Settings::set('portal_registration', true, 'portal', 'bool');
        Settings::set('portal_require_verification', false, 'portal', 'bool');
        PortalAuth::reset();
    }

    private function clean(string $body, string $where): void
    {
        $this->assertSame(0, preg_match('/\bnfc\.[a-z_]+(?:\.[a-zA-Z_]+)*\b/', strip_tags($body), $m), $where . ' : clé non traduite ' . ($m[0] ?? ''));
        foreach (['Warning:', 'Fatal error', 'Deprecated:', 'Notice:', 'Uncaught'] as $bad) {
            $this->assertNotContains($bad, $body);
        }
    }

    private function product(): array
    {
        return NfcCatalog::product((int) $this->db()->fetchColumn("SELECT id FROM nfc_card_products WHERE code = 'NFC-PVC'"));
    }

    public function testAllPagesInBothLanguagesPermissionsAndOrderForm(): void
    {
        $m = (new Http())->login('t_manager');
        $cid = Fixtures::customer();
        $p = $this->product();
        // Chiffrage AJAX puis création par le formulaire
        $m->get('nfc/new?customer_id=' . $cid);
        $this->assertSame(200, $m->status);
        $m->post('nfc/quote', ['card_product_id' => $p['id'], 'quantity' => 25], true, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
        $q = $m->data();
        $this->assertTrue($q['success'] ?? false, 'chiffrage');
        $this->assertTrue((float) $q['cost']['total_price'] > (float) $q['cost']['total_cost'], 'prix > coût');
        $m->post('nfc/jobs', ['customer_id' => $cid, 'card_product_id' => $p['id'], 'quantity' => 3, 'full_name' => 'Karim Bennani', 'job_title' => 'Gérant',
            'company' => 'Bennani Print', 'language' => 'fr', 'contacts' => [['kind' => 'mobile', 'value' => '0661234567'], ['kind' => 'email', 'value' => 'karim@example.test']],
            'create_order' => '1']);
        $this->assertSame(302, $m->status, 'création commande');
        $jid = (int) $this->db()->fetchColumn('SELECT MAX(id) FROM nfc_card_production_jobs');
        $j = NfcJobs::get($jid);
        $this->assertNotNull($j['sales_order_id'], 'bon de commande créé');
        $this->assertSame(3, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM nfc_chip_assignments WHERE card_job_id = ?', [$jid]));
        // Conception depuis la fiche
        $m->get('nfc/jobs/' . $jid . '?tab=design');
        $tpl = (int) $this->db()->fetchColumn("SELECT id FROM nfc_card_templates WHERE code = 'minimal_white'");
        $m->post('nfc/jobs/' . $jid . '/design', ['template_id' => $tpl]);
        $this->assertSame(302, $m->status);
        $did = (int) $this->db()->fetchColumn('SELECT id FROM nfc_card_designs WHERE card_job_id = ?', [$jid]);
        $this->assertTrue($did > 0, 'conception créée');
        $m->post('nfc/designs/' . $did . '/zones', ['zones' => [['kind' => 'antenna_zone', 'side' => 0, 'x' => 20, 'y' => 8, 'w' => 45, 'h' => 38]]]);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM nfc_card_design_elements WHERE design_id = ? AND kind = 'antenna_zone'", [$did]));
        $pid = (int) $j['profile_id'];
        $pages = ['nfc', 'nfc/new', 'nfc/new?customer_id=' . $cid, 'nfc/jobs', 'nfc/jobs?stage=new&flow=ready_made', 'nfc/designs', 'nfc/profiles', 'nfc/profiles/' . $pid,
            'nfc/station', 'nfc/station?job=' . $jid, 'nfc/qc', 'nfc/inventory', 'nfc/products', 'nfc/products?tab=materials', 'nfc/products?tab=finishings', 'nfc/products?tab=chips',
            'nfc/products?tab=suppliers', 'nfc/products?edit=' . $p['id'], 'nfc/hardware', 'nfc/templates', 'nfc/analytics', 'nfc/portal', 'nfc/settings'];
        foreach (['overview', 'units', 'design', 'production', 'qc', 'delivery', 'logs'] as $tab) {
            $pages[] = 'nfc/jobs/' . $jid . '?tab=' . $tab;
        }
        foreach (['fr', 'ar'] as $loc) {
            $m->get('nfc');
            $m->post('nfc/locale', ['locale' => $loc, 'back' => 'nfc']);
            $this->assertSame(302, $m->status);
            foreach ($pages as $pg) {
                $m->get($pg);
                $this->assertSame(200, $m->status, $loc . ' ' . $pg);
                $this->clean($m->body, $loc . ' ' . $pg);
            }
            if ($loc === 'ar') {
                $m->get('nfc');
                $this->assertContains('dir="rtl"', $m->body);
                $this->assertContains('بطاقات NFC', $m->body);
            }
        }
        $m->post('nfc/locale', ['locale' => 'fr', 'back' => 'nfc']);
        $m->get('nfc/station/status');
        $this->assertTrue($m->data()['success'] ?? false, 'état station JSON');
        $m->get('nfc/templates/' . $tpl . '/preview');
        $this->assertSame('%PDF', substr($m->body, 0, 4), 'aperçu modèle PDF');
        $m->get('nfc/analytics?format=csv');
        $this->assertContains('date;visites;actions', $m->body);
        // CSRF obligatoire
        $m->post('nfc/settings', ['nfc_public_base_url' => 'https://evil.example'], false);
        $this->assertTrue(in_array($m->status, [302, 403, 419], true), 'CSRF refusé (' . $m->status . ')');
        $this->assertSame('https://card.hocreative.shop', (string) Settings::get('nfc_public_base_url'));
        $m->get('nfc/settings');
        $m->post('nfc/settings', ['nfc_public_base_url' => 'http://insecure.example', 'nfc_max_attempts' => 3, 'nfc_signature_window' => 300]);
        $this->assertSame('https://card.hocreative.shop', (string) Settings::get('nfc_public_base_url'), 'http refusé');
        // Rôles
        $s = (new Http())->login('t_stock');
        $s->get('nfc/inventory');
        $this->assertSame(200, $s->status, 'stock : inventaire');
        $s->get('nfc/settings');
        $this->assertSame(403, $s->status, 'stock : pas de réglages');
        $s->get('nfc/hardware');
        $this->assertSame(403, $s->status, 'stock : pas de matériel');
        $c = (new Http())->login('t_cashier');
        $c->get('nfc/new');
        $this->assertSame(200, $c->status, 'caisse : nouvelle commande');
        $c->get('nfc/station');
        $this->assertSame(403, $c->status, 'caisse : pas de programmation');
        $c->get('nfc/jobs/' . $jid . '?tab=units');
        $this->assertSame(200, $c->status);
        $this->assertNotContains('/reprogram', $c->body, 'caisse : pas d\'action de reprogrammation');
    }

    public function testPublicProfileStatesQrAndClientIsolation(): void
    {
        $m = (new Http())->login('t_manager');
        // Deux comptes client (inscription réelle)
        $a = new Http();
        $b = new Http();
        foreach ([[$a, 'Amal'], [$b, 'Bilal']] as [$h, $name]) {
            $h->get('client/register');
            $h->post('client/register', ['full_name' => $name . ' NFC', 'company_name' => 'Société ' . $name . ' NFC', 'phone' => '0661234567',
                'email' => strtolower($name) . '.' . bin2hex(random_bytes(3)) . '@example.test', 'password' => 'Portail#2026x', 'password_confirm' => 'Portail#2026x', 'terms' => '1']);
            $this->assertSame(302, $h->status, 'inscription ' . $name);
        }
        $cid = (int) $this->db()->fetchColumn("SELECT id FROM customers WHERE company_name = 'Société Amal NFC' ORDER BY id DESC LIMIT 1");
        // Profil créé par le personnel
        $m->get('nfc/profiles');
        $m->post('nfc/profiles', ['customer_id' => $cid, 'full_name' => 'Amal Idrissi', 'company' => 'Idrissi Design']);
        $this->assertSame(302, $m->status);
        $pid = (int) $this->db()->fetchColumn('SELECT MAX(id) FROM nfc_digital_profiles WHERE customer_id = ?', [$cid]);
        $m->get('nfc/profiles/' . $pid);
        $m->post('nfc/profiles/' . $pid, ['full_name' => 'Amal Idrissi', 'job_title' => 'Architecte', 'company' => 'Idrissi Design', 'language' => 'fr', 'style' => 'classic',
            'theme_color' => '#123456', 'accent_color' => '#f15a24', 'show_vcard' => '1', 'noindex' => '1', 'description' => 'Bureau à Rabat',
            'contacts' => [['kind' => 'mobile', 'value' => '0661112233'], ['kind' => 'email', 'value' => 'amal@example.test'], ['kind' => 'website', 'value' => 'idrissi.example']],
            'socials' => [['network' => 'instagram', 'url' => 'https://instagram.com/idrissi']]]);
        $this->assertSame(302, $m->status);
        $p = NfcProfiles::get($pid);
        $this->assertSame('Architecte', $p['job_title']);
        // Brouillon : 404 public, aucune donnée
        $pub = new Http();
        $pub->get('p/' . $p['slug']);
        $this->assertSame(404, $pub->status, 'brouillon non publié');
        $this->assertNotContains('Amal', $pub->body);
        $m->post('nfc/profiles/' . $pid . '/status', ['action' => 'activate']);
        $pub->get('p/' . $p['slug']);
        $this->assertSame(200, $pub->status, 'profil actif');
        $this->assertContains('Amal Idrissi', $pub->body);
        $this->assertContains('noindex', $pub->headers['x-robots-tag'] ?? '');
        $this->assertContains("script-src 'none'", $pub->headers['content-security-policy'] ?? '');
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM nfc_profile_analytics WHERE profile_id = ? AND event = 'visit'", [$pid]));
        $pub->get('p/' . $p['slug'] . '/vcard');
        $this->assertContains('BEGIN:VCARD', $pub->body);
        $this->assertContains('FN:Amal Idrissi', $pub->body);
        $call = null;
        foreach (NfcProfiles::get($pid)['buttons'] as $bt) {
            if ($bt['kind'] === 'call') {
                $call = (int) $bt['id'];
            }
        }
        $this->assertNotNull($call, 'bouton appel généré');
        $pub->get('p/' . $p['slug'] . '/go/' . $call);
        $this->assertSame(302, $pub->status);
        $this->assertSame('tel:+212661112233', $pub->headers['location'] ?? '');
        $pub->get('p/' . $p['slug'] . '/go/999999');
        $this->assertSame(404, $pub->status, 'bouton inconnu');
        // QR (PNG décodé côté serveur avant envoi)
        $m->get('nfc/profiles/' . $pid . '/qr?format=png');
        $this->assertSame("\x89PNG", substr($m->body, 0, 4));
        $this->assertSame($p['url'], \App\Services\Qr\QrVerify::decode($m->body)['text'] ?? null, 'QR = URL du profil');
        $m->get('nfc/profiles/' . $pid . '/qr?format=svg');
        $this->assertContains('<svg', $m->body);
        // Espace client : A voit et modifie, B reçoit 404
        $a->get('client/nfc');
        $this->assertSame(200, $a->status);
        $this->clean($a->body, 'client nfc');
        $this->assertContains('Amal Idrissi', $a->body);
        $a->get('client/nfc/' . $pid);
        $this->assertSame(200, $a->status);
        $this->clean($a->body, 'client profil');
        $a->post('client/nfc/' . $pid, ['full_name' => 'Amal Idrissi', 'job_title' => 'Architecte DPLG', 'company' => 'Idrissi Design', 'language' => 'ar', 'style' => 'bold',
            'theme_color' => '#123456', 'accent_color' => '#f15a24', 'show_vcard' => '1', 'contacts' => [['kind' => 'mobile', 'value' => '0661112233']]]);
        $this->assertSame(302, $a->status);
        $this->assertSame('Architecte DPLG', NfcProfiles::get($pid)['job_title'], 'modifié par le client');
        $this->assertSame('portal', $this->db()->fetchColumn('SELECT source FROM nfc_profile_versions WHERE profile_id = ? ORDER BY id DESC LIMIT 1', [$pid]));
        $pub->get('p/' . $p['slug']);
        $this->assertContains('Architecte DPLG', $pub->body, 'même URL, nouveau contenu, puce inchangée');
        $this->assertContains('dir="rtl"', $pub->body);
        $a->get('client/nfc/' . $pid . '/qr?format=png');
        $this->assertSame("\x89PNG", substr($a->body, 0, 4));
        $b->get('client/nfc/' . $pid);
        $this->assertSame(404, $b->status, 'isolation entre clients');
        $b->post('client/nfc/' . $pid, ['full_name' => 'Pirate']);
        $this->assertSame(404, $b->status);
        $this->assertSame('Amal Idrissi', NfcProfiles::get($pid)['full_name']);
        $b->get('client/nfc/' . $pid . '/qr');
        $this->assertSame(404, $b->status);
        // Demande de suspension par le client, suspension par le personnel → 410 sans aucune donnée
        $a->get('client/nfc/' . $pid);
        $a->post('client/nfc/' . $pid . '/suspend', ['reason' => 'Carte perdue']);
        $this->assertNotNull($this->db()->fetchColumn('SELECT suspension_requested_at FROM nfc_digital_profiles WHERE id = ?', [$pid]));
        $m->get('nfc/portal');
        $this->assertContains('Amal Idrissi', $m->body);
        $m->post('nfc/profiles/' . $pid . '/status', ['action' => 'suspend', 'reason' => 'Carte perdue']);
        $pub->get('p/' . $p['slug']);
        $this->assertSame(410, $pub->status, 'profil suspendu');
        $this->assertNotContains('Amal', $pub->body);
        $this->assertNotContains('0661112233', $pub->body);
        $pub->get('p/' . $p['slug'] . '/vcard');
        $this->assertSame(410, $pub->status);
        $pub->get('p/AAAAAAAAAAAAAAAA');
        $this->assertSame(404, $pub->status);
    }
}
