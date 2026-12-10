<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Services\CashService;
use App\Services\StockService;

/**
 * Données de test : comptes par rôle, articles, clients, fournisseurs, caisse.
 * Tous les comptes de test ont le mot de passe Fixtures::PASSWORD.
 */
final class Fixtures
{
    public const PASSWORD = 'Test-12345!';
    public const ROLES = ['admin' => 1, 'manager' => 2, 'cashier' => 3, 'production' => 4, 'designer' => 5, 'stock' => 6];

    private static int $seq = 0;

    /** Crée un compte par rôle (appelé une fois par le lanceur). */
    public static function createUsers(): void
    {
        $db = Database::instance();
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        foreach (self::ROLES as $code => $roleId) {
            $db->insert('users', [
                'role_id' => $roleId, 'full_name' => 'Test ' . ucfirst($code), 'username' => 't_' . $code,
                'email' => 't_' . $code . '@example.test', 'password_hash' => $hash, 'is_active' => 1,
                'password_changed_at' => date('Y-m-d H:i:s'),
            ]);
        }
        Settings::set('business_name', 'HO CREATIVE TEST', 'business');
        Settings::set('business_email', 'contact@example.test', 'business');
    }

    public static function userId(string $role): int
    {
        return (int) Database::instance()->fetchColumn('SELECT id FROM users WHERE username = ?', ['t_' . $role]);
    }

    /** Simule un utilisateur connecté (contexte des services : Auth::id(), Auth::can()). */
    public static function actingAs(?string $role): ?int
    {
        $id = $role === null ? null : self::userId($role);
        $_SESSION = [];
        if ($id !== null) {
            $_SESSION['_auth_user_id'] = $id;
        }
        $ref = new \ReflectionClass(Auth::class);
        foreach (['user', 'permissions'] as $prop) {
            $ref->getProperty($prop)->setValue(null, null);
        }
        return $id;
    }

    public static function unique(string $prefix): string
    {
        return $prefix . '-' . getmypid() . '-' . (++self::$seq);
    }

    public static function unitId(string $code): int
    {
        return (int) Database::instance()->fetchColumn('SELECT id FROM units WHERE code = ?', [$code]);
    }

    public static function methodId(string $code): int
    {
        return (int) Database::instance()->fetchColumn('SELECT id FROM payment_methods WHERE code = ?', [$code]);
    }

    /** Produit (par défaut : 100 DH HT, TVA 20 %, stock suivi, 50 en stock à 40 DH). */
    public static function product(array $o = []): int
    {
        $db = Database::instance();
        $stock = (float) ($o['stock'] ?? 50);
        unset($o['stock']);
        $id = $db->insert('products', $o + [
            'code' => self::unique('P'), 'name' => 'Produit ' . self::unique('test'), 'product_type' => 'product',
            'unit_id' => self::unitId('piece'), 'purchase_price' => 40, 'selling_price' => 100, 'min_selling_price' => 0,
            'tax_id' => 1, 'track_stock' => 1, 'is_active' => 1, 'allow_price_override' => 1,
        ]);
        if ($stock > 0 && (int) ($o['track_stock'] ?? 1) === 1) {
            StockService::move('product', $id, $stock, 'adjustment', null, null, null, 'Stock initial (test)');
        }
        return $id;
    }

    /** Matière (par défaut : 10 DH l'unité, 100 en stock). */
    public static function material(array $o = []): int
    {
        $db = Database::instance();
        $stock = (float) ($o['stock'] ?? 100);
        $cost = (float) ($o['unit_cost'] ?? 10);
        unset($o['stock']);
        $id = $db->insert('materials', $o + [
            'code' => self::unique('M'), 'name' => 'Matière ' . self::unique('test'), 'material_type' => 'paper',
            'unit_id' => self::unitId('feuille'), 'unit_cost' => $cost, 'is_active' => 1,
        ]);
        if ($stock > 0) {
            StockService::move('material', $id, $stock, 'adjustment', null, null, null, 'Stock initial (test)');
        }
        return $id;
    }

    public static function customer(array $o = []): int
    {
        return Database::instance()->insert('customers', $o + [
            'code' => self::unique('C'), 'type' => 'entreprise', 'full_name' => 'Client ' . self::unique('test'),
            'company_name' => 'Société Test', 'email' => 'client@example.test', 'is_active' => 1, 'credit_limit' => 0,
        ]);
    }

    public static function supplier(array $o = []): int
    {
        return Database::instance()->insert('suppliers', $o + ['code' => self::unique('F'), 'name' => 'Fournisseur ' . self::unique('test')]);
    }

    /** Session de caisse ouverte (réutilise celle en cours). */
    public static function openCash(float $opening = 500): int
    {
        $s = CashService::openSession();
        return $s ? (int) $s['id'] : CashService::open($opening, 'Session de test');
    }

    public static function stock(string $kind, int $id): float
    {
        return (float) Database::instance()->fetchColumn('SELECT stock_quantity FROM ' . ($kind === 'product' ? 'products' : 'materials') . ' WHERE id = ?', [$id]);
    }
}
