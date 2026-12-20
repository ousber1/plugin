<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Settings;
use App\Services\Portal\PortalAuth;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryTemplates;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * SMART STATIONERY par HTTP : toutes les pages de l'équipe, permissions par rôle, CSRF, création depuis un modèle,
 * enregistrement du studio (AJAX, conflit de version), exports SVG / PDF, calculateur, et portail B2B
 * (aperçu, demande, isolation entre deux comptes clients).
 */
final class StationeryHttpTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Settings::set('portal_enabled', true, 'portal', 'bool');
        Settings::set('portal_registration', true, 'portal', 'bool');
        Settings::set('portal_require_verification', false, 'portal', 'bool');
        Settings::set('st_portal_enabled', true, 'stationery', 'bool');
        $this->db()->query('DELETE FROM portal_activity_logs');
        PortalAuth::reset();
        StationeryTemplates::ensureStarter();
    }

    private function clean(string $body, string $where): void
    {
        $this->assertSame(0, preg_match('/\bst\.[a-z_]+(?:\.[a-z_]+)*\b/', strip_tags($body), $m), $where . ' : clé non traduite ' . ($m[0] ?? ''));
        $this->assertNotContains('Warning:', $body);
        $this->assertNotContains('Fatal error', $body);
        $this->assertNotContains('Deprecated:', $body);
    }

    private function tpl(string $code): int
    {
        return (int) $this->db()->fetchColumn('SELECT id FROM stationery_templates WHERE code = ?', [$code]);
    }

    public function testStaffPagesPermissionsAndCsrf(): void
    {
        $m = (new Http())->login('t_manager');
        foreach (['stationery', 'stationery/new', 'stationery/designs', 'stationery/catalog', 'stationery/templates', 'stationery/profiles', 'stationery/carnets',
            'stationery/numbering', 'stationery/approvals', 'stationery/production', 'stationery/calculator', 'stationery/portal', 'stationery/reports',
            'stationery/reports?kind=numbering', 'stationery/settings'] as $p) {
            $m->get($p);
            $this->assertSame(200, $m->status, $p);
            $this->clean($m->body, $p);
        }
        // Rapport CSV et PDF
        $m->get('stationery/reports?kind=types&format=csv');
        $this->assertSame(200, $m->status);
        $this->assertContains('text/csv', $m->headers['content-type'] ?? '');
        $m->get('stationery/reports?kind=customers&format=pdf');
        $this->assertSame('%PDF', substr($m->body, 0, 4));
        // Rôle stock : aucun accès ; caisse : pas de réglages
        $s = (new Http())->login('t_stock');
        $s->get('stationery');
        $this->assertSame(403, $s->status);
        $c = (new Http())->login('t_cashier');
        $c->get('stationery');
        $this->assertSame(200, $c->status);
        $c->get('stationery/settings');
        $this->assertSame(403, $c->status);
        $c->post('stationery/settings', ['st_margin_percent' => '1']);
        $this->assertSame(403, $c->status);
        $this->assertSame(45.0, (float) Settings::get('st_margin_percent', 45));
        // CSRF obligatoire
        $m->post('stationery/numbering', ['_csrf' => 'mauvais', 'name' => 'Pirate'], false);
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM stationery_numbering_series WHERE name = 'Pirate'"));
    }

    public function testCreateEditExportAndCalculate(): void
    {
        $customer = Fixtures::customer(['company_name' => 'Imprimerie Http']);
        $d = (new Http())->login('t_designer');
        $d->get('stationery/new?customer_id=' . $customer);
        $this->assertSame(200, $d->status);
        $d->post('stationery/designs', ['customer_id' => $customer, 'template_id' => $this->tpl('starter_business_card'), 'quantity' => 500]);
        $this->assertSame(302, $d->status);
        $this->assertTrue((bool) preg_match('#stationery/designs/(\d+)/studio$#', $d->location(), $mm), 'redirigé vers le studio');
        $id = (int) $mm[1];
        $d->get('stationery/designs/' . $id . '/studio');
        $this->assertSame(200, $d->status);
        $this->assertContains('id="stStudio"', $d->body);
        $this->clean($d->body, 'studio');
        $design = StationeryDesigns::get($id);
        $layout = $design['layout'];
        $layout['pages'][0]['elements'][] = ['id' => 'http1', 'type' => 'text', 'x' => 5, 'y' => 30, 'w' => 50, 'h' => 6, 'props' => ['text' => 'Bonjour <b>HTTP</b>', 'size' => 8]];
        $d->post('stationery/designs/' . $id . '/layout', ['layout' => json_encode($layout), 'version' => (int) $design['version']], true, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(200, $d->status);
        $this->assertTrue((bool) $d->data()['success']);
        // Version périmée → conflit, rien n'est écrasé
        $d->post('stationery/designs/' . $id . '/layout', ['layout' => json_encode($design['layout']), 'version' => (int) $design['version']], true, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertFalse((bool) ($d->data()['success'] ?? true));
        // SVG vectoriel sûr (texte échappé, CSP)
        $d->get('stationery/designs/' . $id . '/svg');
        $this->assertSame(200, $d->status);
        $this->assertContains('image/svg+xml', $d->headers['content-type'] ?? '');
        $this->assertContains("default-src 'none'", $d->headers['content-security-policy'] ?? '');
        $this->assertContains('Bonjour &lt;b&gt;HTTP&lt;/b&gt;', $d->body);
        // PDF BAT ; PDF d'impression refusé avant accord
        $d->get('stationery/designs/' . $id . '/pdf');
        $this->assertSame('%PDF', substr($d->body, 0, 4));
        $d->get('stationery/designs/' . $id . '/pdf?mode=print');
        $this->assertSame(302, $d->status);
        // Calculateur (le graphiste n'a pas le droit de chiffrer)
        $d->post('stationery/calculator', ['document_type_id' => $design['document_type_id'], 'quantity' => 1000], true, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(403, $d->status);
        $m = (new Http())->login('t_manager');
        $m->get('stationery/calculator');
        $m->post('stationery/calculator', ['document_type_id' => $design['document_type_id'], 'quantity' => 1000, 'margin' => 40], true, ['X-Requested-With' => 'XMLHttpRequest']);
        $res = $m->data();
        $this->assertTrue((bool) $res['success']);
        $this->assertTrue($res['final_price'] > $res['total_cost'] && $res['total_cost'] > 0);
        $m->get('stationery/designs/' . $id . '?tab=costing');
        $this->assertSame(200, $m->status);
        $this->clean($m->body, 'fiche création');
    }

    public function testClientPortalRequestsAreIsolated(): void
    {
        $a = new Http();
        $b = new Http();
        foreach ([[$a, 'Amina'], [$b, 'Badr']] as [$h, $name]) {
            $h->get('client/register');
            $h->post('client/register', ['full_name' => $name . ' Papeterie', 'company_name' => 'Société ' . $name, 'phone' => '0661234567',
                'email' => strtolower($name) . '.' . bin2hex(random_bytes(3)) . '@example.test', 'password' => 'Portail#2026x', 'password_confirm' => 'Portail#2026x', 'terms' => '1']);
            $this->assertSame(302, $h->status, 'inscription ' . $name);
        }
        $a->get('client/papeterie');
        $this->assertSame(200, $a->status);
        $this->clean($a->body, 'portail papeterie');
        $tpl = $this->tpl('starter_letterhead');
        $a->get('client/papeterie/t/' . $tpl);
        $this->assertSame(200, $a->status);
        $a->get('client/papeterie/t/' . $tpl . '/preview');
        $this->assertContains('image/svg+xml', $a->headers['content-type'] ?? '');
        $this->assertContains('Société Amina', $a->body);
        $a->post('client/papeterie/request', ['kind' => 'template', 'template_id' => $tpl, 'quantity' => 500]);
        $this->assertSame(302, $a->status);
        $req = $this->db()->fetch("SELECT r.* FROM stationery_portal_requests r JOIN customers c ON c.id = r.customer_id WHERE c.company_name = 'Société Amina' ORDER BY r.id DESC LIMIT 1");
        $this->assertNotNull($req);
        $a->get('client/papeterie?tab=requests');
        $this->assertContains($req['number'], $a->body);
        // B ne voit pas et ne peut pas annuler la demande de A
        $b->get('client/papeterie?tab=requests');
        $this->assertNotContains($req['number'], $b->body);
        $b->post('client/papeterie/requests/' . $req['id'] . '/cancel');
        $this->assertSame('submitted', $this->db()->fetchColumn('SELECT status FROM stationery_portal_requests WHERE id = ?', [$req['id']]));
        // Modèle propre à A : inaccessible à B
        $own = StationeryTemplates::duplicate($tpl);
        $this->db()->update('stationery_templates', ['customer_id' => $req['customer_id'], 'portal_visible' => 1], 'id = :id', ['id' => $own]);
        $b->get('client/papeterie/t/' . $own);
        $this->assertSame(404, $b->status);
        $b->get('client/papeterie/t/' . $own . '/preview');
        $this->assertSame(404, $b->status);
        // Côté équipe : la demande apparaît et se transforme en création
        $m = (new Http())->login('t_manager');
        $m->get('stationery/portal');
        $this->assertContains($req['number'], $m->body);
        $m->get('stationery/portal/requests/' . $req['id']);
        $this->assertSame(200, $m->status);
        $m->post('stationery/portal/requests/' . $req['id'] . '/convert');
        $this->assertSame(302, $m->status);
        $conv = $this->db()->fetch('SELECT status, design_id FROM stationery_portal_requests WHERE id = ?', [$req['id']]);
        $this->assertSame('in_design', $conv['status']);
        $this->assertSame((int) $req['customer_id'], (int) StationeryDesigns::get((int) $conv['design_id'])['customer_id']);
        $m->post('stationery/portal/requests/' . $req['id'] . '/convert');
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM stationery_designs WHERE portal_request_id = ?', [$req['id']]), 'conversion unique');
        // Sans session client : redirection vers la connexion
        $anon = (new Http())->get('client/papeterie');
        $this->assertSame(302, $anon->status);
        $this->assertMatches('#client/login$#', $anon->location());
    }
}
