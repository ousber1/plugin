<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Auth;
use App\Core\Settings;
use Tests\Fixtures;
use Tests\TestCase;

/** Connexion, verrouillage, comptes désactivés, droits par rôle. */
final class AuthTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs(null);
        $this->db()->query('DELETE FROM login_attempts');
        $this->db()->query('UPDATE users SET failed_attempts = 0, locked_until = NULL, is_active = 1');
    }

    public function testLoginSuccessByUsernameOrEmail(): void
    {
        [$ok] = Auth::attempt('t_cashier', Fixtures::PASSWORD);
        $this->assertTrue($ok);
        $this->assertSame(Fixtures::userId('cashier'), Auth::id());
        Fixtures::actingAs(null);
        [$ok] = Auth::attempt('T_CASHIER@example.test', Fixtures::PASSWORD);
        $this->assertTrue($ok, 'Identifiant insensible à la casse, e-mail accepté');
    }

    public function testWrongPasswordGivesGenericMessage(): void
    {
        [$ok, $msg] = Auth::attempt('t_cashier', 'mauvais');
        $this->assertFalse($ok);
        [, $msg2] = Auth::attempt('compte-inexistant', 'mauvais');
        $this->assertSame($msg, $msg2, 'Même message que le compte existe ou non (pas d\'énumération)');
        $this->assertSame(null, Auth::id());
    }

    public function testAccountLockedAfterMaxAttempts(): void
    {
        $max = max(3, (int) Settings::get('max_login_attempts', 5));
        for ($i = 0; $i < $max; $i++) {
            Auth::attempt('t_designer', 'mauvais-' . $i);
        }
        $this->assertNotNull($this->db()->fetchColumn('SELECT locked_until FROM users WHERE username = ?', ['t_designer']), 'Compte verrouillé');
        [$ok, $msg] = Auth::attempt('t_designer', Fixtures::PASSWORD);
        $this->assertFalse($ok, 'Le bon mot de passe est refusé pendant le verrouillage');
        $this->assertContains('verrouillé', $msg);
    }

    public function testInactiveAccountRefused(): void
    {
        $this->db()->query("UPDATE users SET is_active = 0 WHERE username = 't_stock'");
        [$ok, $msg] = Auth::attempt('t_stock', Fixtures::PASSWORD);
        $this->assertFalse($ok);
        $this->assertContains('désactivé', $msg);
    }

    public function testPasswordsAreHashed(): void
    {
        $hash = (string) $this->db()->fetchColumn("SELECT password_hash FROM users WHERE username = 't_admin'");
        $this->assertNotContains(Fixtures::PASSWORD, $hash);
        $this->assertTrue(password_verify(Fixtures::PASSWORD, $hash));
        $this->assertTrue(count(Auth::passwordErrors('court')) > 0, 'Mot de passe trop court refusé');
    }

    public function testRolePermissions(): void
    {
        Fixtures::actingAs('admin');
        $this->assertTrue(Auth::can('settings.manage') && Auth::can('backups.manage'), 'Administrateur : tous les droits');
        Fixtures::actingAs('manager');
        $this->assertTrue(Auth::can('reports.view'));
        $this->assertFalse(Auth::can('settings.manage'), 'Manager : pas les paramètres');
        $this->assertFalse(Auth::can('backups.manage'), 'Manager : pas les sauvegardes');
        Fixtures::actingAs('cashier');
        $this->assertTrue(Auth::can('pos.access'));
        foreach (['settings.manage', 'users.manage', 'reports.view', 'products.view_cost', 'pos.price_override', 'data.export', 'system.reset'] as $p) {
            $this->assertFalse(Auth::can($p), 'Caissier sans ' . $p);
        }
        Fixtures::actingAs('production');
        $this->assertTrue(Auth::can('production.status'));
        $this->assertFalse(Auth::can('pos.access'), 'Production : pas de caisse');
    }

    public function testUserPermissionOverride(): void
    {
        $uid = Fixtures::userId('cashier');
        $pid = (int) $this->db()->fetchColumn("SELECT id FROM permissions WHERE code = 'reports.view'");
        $this->db()->insert('user_permissions', ['user_id' => $uid, 'permission_id' => $pid, 'allowed' => 1]);
        Fixtures::actingAs('cashier');
        $this->assertTrue(Auth::can('reports.view'), 'Droit ajouté à un utilisateur');
        $this->db()->query('DELETE FROM user_permissions WHERE user_id = ?', [$uid]);
    }
}
