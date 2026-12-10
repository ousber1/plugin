<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/** Sécurité vue du navigateur : session, CSRF, droits, en-têtes, échappement, injection. */
final class SecurityHttpTest extends TestCase
{
    public function setUp(): void
    {
        $this->db()->query('DELETE FROM login_attempts');
        $this->db()->query('UPDATE users SET failed_attempts = 0, locked_until = NULL, is_active = 1');
    }

    public function testGuestIsRedirectedToLogin(): void
    {
        $h = (new Http())->get('');
        $this->assertSame(302, $h->status);
        $this->assertContains('login', $h->location());
        $this->assertSame(302, (new Http())->get('invoices')->status);
        $json = (new Http())->json('pos/checkout', [], false);
        $this->assertTrue(in_array($json->status, [401, 419], true), 'AJAX sans session refusé (' . $json->status . ')');
    }

    public function testSecurityHeadersAndSessionCookie(): void
    {
        $h = (new Http())->get('login');
        $this->assertSame(200, $h->status);
        $this->assertSame('nosniff', $h->headers['x-content-type-options'] ?? '');
        $this->assertSame('SAMEORIGIN', $h->headers['x-frame-options'] ?? '');
        $this->assertContains("frame-ancestors 'self'", $h->headers['content-security-policy'] ?? '');
        $cookie = strtolower($h->headers['set-cookie'] ?? '');
        $this->assertContains('httponly', $cookie, 'Cookie de session HttpOnly');
        $this->assertContains('samesite', $cookie, 'Cookie de session SameSite');
    }

    public function testLoginLogout(): void
    {
        $h = new Http();
        $h->login('t_admin', 'mauvais');
        $this->assertNotContains('dashboard', $h->location());
        $this->assertSame(302, $h->get('')->status, 'Toujours déconnecté après un échec');
        $h->login('t_admin');
        $this->assertSame(302, $h->status);
        $this->assertSame(200, $h->get('')->status, 'Tableau de bord accessible');
        $h->post('logout');
        $this->assertSame(302, $h->get('')->status, 'Session détruite à la déconnexion');
    }

    public function testCsrfRequiredOnPost(): void
    {
        $h = new Http();
        $h->login('t_admin');
        $h->get('customers/create');
        // Formulaire classique : refus puis retour à la page avec le message « Le formulaire a expiré »
        $h->post('customers', ['full_name' => 'Sans jeton', 'type' => 'particulier'], false);
        $this->assertSame(302, $h->status, 'Formulaire sans jeton refusé');
        $h->post('customers', ['full_name' => 'Sans jeton', 'type' => 'particulier', '_csrf' => 'faux']);
        $this->assertSame(302, $h->status, 'Jeton falsifié refusé');
        $this->assertContains('expiré', $h->get('customers')->body, 'Message affiché à l\'utilisateur');
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM customers WHERE full_name = 'Sans jeton'"));
        $h->get('pos');
        $this->assertSame(419, $h->json('pos/checkout', ['items' => []], false)->status, 'AJAX sans en-tête X-CSRF-Token refusé');
    }

    public function testRolePagesForbidden(): void
    {
        $h = new Http();
        $h->login('t_cashier');
        foreach (['settings', 'users', 'roles', 'reports', 'backups', 'exports', 'analytics', 'logs', 'system/reset', 'purchases'] as $page) {
            $this->assertSame(403, $h->get($page)->status, 'Caissier : ' . $page . ' interdit');
        }
        $this->assertSame(200, $h->get('pos')->status, 'Caissier : point de vente autorisé');
        $h2 = new Http();
        $h2->login('t_designer');
        $this->assertSame(403, $h2->get('pos')->status, 'Designer : pas de caisse');
    }

    public function testOutputIsEscaped(): void
    {
        $name = '<script>alert("xss")</script>' . Fixtures::unique('X');
        $id = Fixtures::customer(['full_name' => $name, 'company_name' => null]);
        $h = new Http();
        $h->login('t_admin');
        $page = $h->get('customers/' . $id)->body;
        $this->assertSame(200, $h->status);
        $this->assertNotContains('<script>alert("xss")', $page, 'Aucun script injecté');
        $this->assertContains('&lt;script&gt;', $page, 'Nom affiché échappé');
    }

    public function testSqlInjectionProbesAreHarmless(): void
    {
        $h = new Http();
        $h->login('t_admin');
        foreach (["' OR '1'='1", '1; DROP TABLE users; --', '%27%22%5C', "\\' UNION SELECT password_hash FROM users -- "] as $probe) {
            foreach (['customers', 'products', 'invoices', 'logs'] as $page) {
                $h->get($page . '?q=' . rawurlencode($probe) . '&sort=' . rawurlencode($probe) . '&page=' . rawurlencode($probe));
                $this->assertTrue($h->status < 500, $page . ' : pas d\'erreur serveur pour « ' . $probe . ' »');
                $this->assertNotContains('$2y$', $h->body, 'Aucune empreinte de mot de passe divulguée');
            }
        }
        $this->assertTrue((int) $this->db()->fetchColumn('SELECT COUNT(*) FROM users') >= 6, 'Table users intacte');
    }

    public function testCronEndpointRequiresToken(): void
    {
        $this->assertSame(403, (new Http())->get('cron/' . str_repeat('ab', 20))->status);
        $token = \App\Services\Scheduler::token();
        $h = (new Http())->get('cron/' . $token);
        $this->assertSame(200, $h->status);
        $this->assertContains('Durée', $h->body, 'Rapport des tâches');
    }

    public function testMaintenanceMode(): void
    {
        \App\Core\Settings::set('maintenance_mode', true, 'advanced', 'bool');
        try {
            $c = new Http();
            $c->login('t_cashier');
            $this->assertSame(503, $c->get('pos')->status, 'Caissier bloqué');
            $a = new Http();
            $a->login('t_admin');
            $this->assertSame(200, $a->get('pos')->status, 'Administrateur toujours actif');
        } finally {
            \App\Core\Settings::set('maintenance_mode', false, 'advanced', 'bool');
        }
    }
}
