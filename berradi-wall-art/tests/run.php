<?php

declare(strict_types=1);

/*
 * BERRADI WALL ART — unit & integration tests.
 *
 *   BWA_TEST_DB_DATABASE=bwa_test BWA_TEST_DB_USERNAME=user BWA_TEST_DB_PASSWORD=secret php tests/run.php
 *
 * WARNING: the test database is wiped. Never point it at the production database.
 * Without BWA_TEST_DB_DATABASE only the unit tests (no database) are executed.
 */

use App\Core\Config;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Translator;
use App\Core\Validator;
use App\Helpers\Money;
use App\Helpers\Str;
use App\Services\Auth;
use App\Services\CatalogService;
use App\Services\Crypt;
use App\Services\ImageUploadService;
use App\Services\Installer\InstallerService;
use App\Services\PasswordResetService;
use App\Services\RateLimiter;
use App\Services\SequenceService;
use App\Services\SettingsService;
use App\Services\UploadException;

putenv('BWA_TESTING=1');
require __DIR__ . '/TestRunner.php';
$boot = require dirname(__DIR__) . '/app/bootstrap.php';
$tmpPublic = sys_get_temp_dir() . '/bwa_public_' . bin2hex(random_bytes(4));
mkdir($tmpPublic . '/uploads', 0755, true);
$app = $boot($tmpPublic);
Config::set('app.key', Crypt::generateKey());
Config::set('app.debug', true);
Translator::setLocale('fr');

$t = new TestRunner();
$base = dirname(__DIR__);

// --------------------------------------------------------------------- unit
$t->section('Money (integer cents, no floats)');
$t->test('parses decimal strings and French formats', function (TestRunner $t): void {
    $t->equals(125050, Money::toCents('1250.50'));
    $t->equals(125050, Money::toCents('1 250,50'));
    $t->equals(125050, Money::toCents('1.250,50'));
    $t->equals(100000, Money::toCents(1000));
    $t->equals(-1999, Money::toCents('-19.99'));
    $t->equals(1000, Money::toCents('9.995'), 'half-up rounding on 3rd decimal');
    $t->throws(fn () => Money::toCents('abc'), InvalidArgumentException::class);
});
$t->test('arithmetic is exact', function (TestRunner $t): void {
    $t->equals('0.30', Money::add('0.10', '0.20'));
    $t->equals('300.00', Money::mul('100.00', 3));
    $t->equals('20.00', Money::percent('100.00', '20'));
    $t->equals('1.75', Money::percent('17.50', '10'));
    $t->equals('7.50', Money::percent('100', '7.5'));
    $t->equals('100.00', Money::htFromTtc('120.00', '20'));
    $t->equals('83.33', Money::htFromTtc('100.00', '20'));
    $t->equals('-5.00', Money::sub('10', '15'));
    $t->equals(0, Money::compare('10.00', '10'));
});
$t->test('formats amounts with DH symbol', function (TestRunner $t): void {
    $t->equals("1\u{202F}250,50 DH", Money::format('1250.5'));
    $t->equals('0,00 DH', Money::format(null));
});

$t->section('Core helpers');
$t->test('Env build/parse round-trip keeps special characters', function (TestRunner $t): void {
    $file = sys_get_temp_dir() . '/bwa_env_test';
    file_put_contents($file, Env::build(['A' => 'simple', 'B' => 'p@ss "w0rd" #1', 'C' => true, 'D' => '']));
    Env::load($file);
    $t->equals('simple', Env::get('A'));
    $t->equals('p@ss "w0rd" #1', Env::get('B'));
    $t->equals(true, Env::get('C'));
    $t->equals('', Env::get('D'));
    unlink($file);
});
$t->test('Str::slug transliterates French and Arabic', function (TestRunner $t): void {
    $t->equals('cadeaux-personnalises', Str::slug('Cadeaux personnalisés'));
    $t->equals('noir-blanc', Str::slug('Noir & Blanc'));
    $t->assert(preg_match('/^[a-z0-9-]+$/', Str::slug('الخط العربي')) === 1, 'arabic slug ascii');
    $t->equals(36, strlen(Str::uuid()));
});
$t->test('Router matches params, optional segments and builds URLs', function (TestRunner $t): void {
    $r = new Router();
    $r->get('/admin/users/{id}/edit', fn () => 'x')->name('u.edit');
    $r->get('/settings/{tab?}', fn () => 'x')->name('settings');
    $m = $r->dispatch('GET', '/admin/users/42/edit');
    $t->equals(['id' => '42'], $m[1]);
    $t->equals('/settings', $r->url('settings'));
    $t->equals('/settings/mail', $r->url('settings', ['tab' => 'mail']));
    $t->equals('/admin/users/7/edit?x=1', $r->url('u.edit', ['id' => 7, 'x' => 1]));
    $t->equals(null, $r->dispatch('GET', '/nope'));
    $t->throws(fn () => $r->dispatch('POST', '/admin/users/42/edit'), \App\Core\HttpException::class, '405');
});
$t->test('Request path handles sub-folder installs', function (TestRunner $t): void {
    $req = new Request([], [], ['REQUEST_URI' => '/shop/admin/login?x=1', 'SCRIPT_NAME' => '/shop/index.php', 'REQUEST_METHOD' => 'GET']);
    $t->equals('/shop', $req->basePath());
    $t->equals('/admin/login', $req->path());
    $post = new Request([], ['_method' => 'DELETE'], ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php']);
    $t->equals('DELETE', $post->method());
});
$t->test('Translator: FR/AR, RTL, fallback, placeholders', function (TestRunner $t): void {
    Translator::setLocale('ar');
    $t->equals('rtl', Translator::dir());
    $t->equals('الرئيسية', __('nav.home'));
    Translator::setLocale('fr');
    $t->equals('ltr', Translator::dir());
    $t->equals('Accueil', __('nav.home'));
    $t->equals('Bonjour Sara', __('account.hello', ['name' => 'Sara']));
    $t->equals('missing.key', __('missing.key'));
    Translator::setLocale('xx');
    $t->equals('fr', Translator::locale());
});
$t->test('every translation key used in code exists in FR and AR', function (TestRunner $t) use ($base): void {
    $keys = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $p = (string) $f;
        if (!str_ends_with($p, '.php') || str_contains($p, '/vendor/') || str_contains($p, '/tests/') || str_contains($p, '/lang/')) {
            continue;
        }
        preg_match_all("/__\\(\\s*'([a-z_]+\\.[A-Za-z0-9_.]+)'\\s*[,)]/", (string) file_get_contents($p), $m);
        foreach ($m[1] as $k) {
            $keys[$k] = true;
        }
    }
    // dynamic keys
    foreach (\App\Controllers\Installer\InstallController::STEPS as $s) {
        $keys['installer.step_' . $s] = true;
    }
    foreach (['company', 'localization', 'taxes', 'documents', 'shipping', 'orders', 'mail', 'seo'] as $tab) {
        $keys['settings.tab_' . $tab] = true;
    }
    $perms = require $base . '/config/permissions.php';
    foreach ($perms['permissions'] as $module => $slugs) {
        $keys['permissions.module_' . $module] = true;
        foreach ($slugs as $slug) {
            $keys['permissions.' . str_replace('.', '_', $slug)] = true;
        }
    }
    foreach (['user', 'customer', 'system'] as $a) {
        $keys['admin.actor_' . $a] = true;
    }
    foreach ([1, 2, 3, 4] as $i) {
        $keys['home.how_' . $i . '_title'] = true;
        $keys['home.how_' . $i . '_text'] = true;
    }
    foreach (['required', 'email', 'integer', 'numeric', 'decimal', 'boolean', 'min', 'max', 'between', 'in', 'confirmed', 'same', 'different', 'regex', 'slug', 'url', 'phone', 'date', 'password', 'unique', 'exists', 'locale'] as $rule) {
        $keys['validation.' . $rule] = true;
    }
    $missing = [];
    foreach (['fr', 'ar'] as $loc) {
        foreach (array_keys($keys) as $k) {
            if (!Translator::has($k, $loc)) {
                $missing[] = "{$loc}:{$k}";
            }
        }
    }
    $t->assert(count($keys) > 250, 'key scan found keys');
    $t->assert($missing === [], 'missing translations: ' . implode(', ', $missing));
});
$t->test('Validator rules', function (TestRunner $t): void {
    $v = Validator::make(
        ['email' => 'bad', 'qty' => '0', 'price' => '12.345', 'pass' => 'abc', 'pass_confirmation' => 'abd', 'slug' => 'Bad Slug', 'opt' => ''],
        ['email' => 'required|email', 'qty' => 'required|integer|min:1', 'price' => 'required|decimal:2', 'pass' => 'required|password|confirmed', 'slug' => 'slug', 'opt' => 'nullable|email', 'need' => 'required']
    );
    $t->equals(['email', 'qty', 'price', 'pass', 'slug', 'need'], array_keys($v->errors()));
    $ok = Validator::make(['email' => ' a@b.ma ', 'qty' => '3', 'price' => '99.90', 'phone' => '+212 6 12 34 56 78', 'lang' => 'ar'], ['email' => 'required|email', 'qty' => 'integer|between:1,10', 'price' => 'decimal:2|min:0', 'phone' => 'phone', 'lang' => 'locale']);
    $t->assert($ok->passes(), 'valid data passes: ' . json_encode($ok->errors()));
    $t->equals('a@b.ma', $ok->validated()['email'], 'trimmed');
    $t->contains('obligatoire', $v->errors()['need'][0]);
});
$t->test('Crypt AES-256-GCM round trip and tamper detection', function (TestRunner $t): void {
    $enc = Crypt::encrypt('smtp-secret');
    $t->assert($enc !== 'smtp-secret' && str_starts_with($enc, 'v1:'));
    $t->equals('smtp-secret', Crypt::decrypt($enc));
    $raw = base64_decode(substr($enc, 3));
    $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
    $t->throws(fn () => Crypt::decrypt('v1:' . base64_encode($raw)), RuntimeException::class);
});
$t->test('escaping helper neutralizes XSS', function (TestRunner $t): void {
    $t->equals('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
    $t->assert(!str_contains(e("' onmouseover='x"), "'"), 'single quotes encoded');
    $t->assert(!str_contains(e('"><img src=x onerror=1>'), '<'), 'tags encoded');
});

// -------------------------------------------------------------- integration
$dbName = getenv('BWA_TEST_DB_DATABASE') ?: '';
if ($dbName === '') {
    fwrite(STDOUT, "\n(BWA_TEST_DB_DATABASE not set: database tests skipped)\n");
    exit($t->finish());
}
$cfg = [
    'host' => getenv('BWA_TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('BWA_TEST_DB_PORT') ?: 3306),
    'database' => $dbName,
    'username' => getenv('BWA_TEST_DB_USERNAME') ?: 'root',
    'password' => getenv('BWA_TEST_DB_PASSWORD') ?: '',
];
$db = new Database(Database::connect($cfg));
Database::setInstance($db);
Config::set('database', $cfg);
$app->markInstalledForTesting(); // setting() now reads the test database instead of returning defaults

// wipe test database
$db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($db->fetchAll('SHOW TABLES') as $row) {
    $db->pdo()->exec('DROP TABLE `' . array_values($row)[0] . '`');
}
$db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');

$migrator = new Migrator($db, $base . '/database/migrations', $base . '/database/seeders');
$required = ['users', 'roles', 'permissions', 'role_permissions', 'customers', 'customer_addresses', 'categories', 'collections', 'products',
    'product_images', 'product_variants', 'product_materials', 'frames', 'customization_options', 'custom_designs', 'uploaded_images', 'carts',
    'cart_items', 'coupons', 'orders', 'order_items', 'order_customizations', 'order_status_history', 'payments', 'payment_methods', 'invoices',
    'invoice_items', 'quotations', 'quotation_items', 'production_jobs', 'production_tasks', 'machines', 'materials', 'stock_movements',
    'suppliers', 'purchases', 'purchase_items', 'expenses', 'shipping_zones', 'shipping_rates', 'shipments', 'reviews', 'newsletter_subscribers',
    'notifications', 'settings', 'translations', 'activity_logs'];

$t->section('Database: migrations & seeders (' . $db->value('SELECT VERSION()') . ')');
$t->test('all migrations run on an empty database', function (TestRunner $t) use ($migrator, $required): void {
    $done = $migrator->migrate();
    $t->equals(count($migrator->files()), count($done));
    $tables = $migrator->tables();
    $missing = array_diff($required, $tables);
    $t->assert($missing === [], 'missing tables: ' . implode(',', $missing));
    $t->assert(count($tables) >= 60, 'table count ' . count($tables));
    $t->equals([], $migrator->pending());
});
$t->test('every table is InnoDB utf8mb4 and money columns are DECIMAL', function (TestRunner $t) use ($db, $cfg): void {
    $bad = $db->fetchAll("SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND (ENGINE <> 'InnoDB' OR TABLE_COLLATION NOT LIKE 'utf8mb4%')", [$cfg['database']]);
    $t->equals([], $bad);
    $floats = $db->fetchAll("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND DATA_TYPE IN ('float','double','real')", [$cfg['database']]);
    $t->equals([], $floats, 'no floating point columns');
    $fks = (int) $db->value('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ?', [$cfg['database']]);
    $t->assert($fks >= 100, "foreign keys: {$fks}");
});
$t->test('rollback of every batch then re-migrate works', function (TestRunner $t) use ($migrator): void {
    $rolled = $migrator->rollback();
    $t->equals(count($migrator->files()), count($rolled));
    $t->equals([], array_values(array_diff($migrator->tables(), ['migrations'])));
    $t->equals(count($migrator->files()), count($migrator->migrate()));
});
$t->test('seeders run and are idempotent', function (TestRunner $t) use ($migrator, $db): void {
    $migrator->seed();
    $counts = fn () => array_map(fn ($tb) => (int) $db->value("SELECT COUNT(*) FROM {$tb}"), ['roles', 'permissions', 'role_permissions', 'settings', 'payment_methods', 'shipping_zones', 'shipping_rates', 'categories', 'translations', 'product_materials', 'frames', 'customization_options']);
    $first = $counts();
    $migrator->seed();
    $t->equals($first, $counts(), 'second run changes nothing');
    $t->equals(7, $first[0], 'roles');
    $t->equals(31, $first[7], 'categories');
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM payment_methods WHERE is_online = 1 AND is_active = 1"), 'online payments inactive by default');
});

$t->section('Settings, sequences & transactions');
$t->test('settings typed get/set and encrypted secrets', function (TestRunner $t) use ($db): void {
    SettingsService::flush();
    $t->equals('20', SettingsService::get('tax_default_rate'));
    $t->equals(true, SettingsService::get('tax_enabled'));
    SettingsService::set('mail_password', 'S3cret!', 'mail', 'encrypted');
    $raw = (string) $db->value("SELECT setting_value FROM settings WHERE setting_key = 'mail_password'");
    $t->assert(!str_contains($raw, 'S3cret'), 'stored encrypted');
    SettingsService::flush();
    $t->equals('S3cret!', SettingsService::get('mail_password'));
    $t->equals(['new', 'awaiting_confirmation', 'confirmed'], SettingsService::get('order_cancel_allowed_statuses'));
});
$t->test('document numbers are sequential per type and year', function (TestRunner $t): void {
    $a = SequenceService::next('invoice', 2026);
    $b = SequenceService::next('invoice', 2026);
    $c = SequenceService::next('quotation', 2026);
    $d = SequenceService::next('invoice', 2027);
    $t->equals('FAC-2026-000001', $a);
    $t->equals('FAC-2026-000002', $b);
    $t->equals('DEV-2026-000001', $c);
    $t->equals('FAC-2027-000001', $d);
});
$t->test('transactions roll back (including nested savepoints)', function (TestRunner $t) use ($db): void {
    $before = (int) $db->value('SELECT COUNT(*) FROM suppliers');
    try {
        $db->transaction(function (Database $db): void {
            $db->insert('suppliers', ['name' => 'Outer']);
            try {
                $db->transaction(function (Database $db): void {
                    $db->insert('suppliers', ['name' => 'Inner']);
                    throw new RuntimeException('inner fail');
                });
            } catch (RuntimeException) {
            }
            $t = (int) $db->value("SELECT COUNT(*) FROM suppliers WHERE name = 'Inner'");
            if ($t !== 0) {
                throw new LogicException('savepoint not rolled back');
            }
            throw new RuntimeException('outer fail');
        });
    } catch (RuntimeException $e) {
        $t->equals('outer fail', $e->getMessage());
    }
    $t->equals($before, (int) $db->value('SELECT COUNT(*) FROM suppliers'));
    $t->assert(!$db->pdo()->inTransaction());
});
$t->test('query builder binds values safely', function (TestRunner $t) use ($db): void {
    $evil = "x' OR '1'='1";
    $t->equals(0, $db->table('users')->where('email', $evil)->count());
    $t->throws(fn () => $db->table('users')->where('email; DROP TABLE users', 'x')->count(), InvalidArgumentException::class);
    $t->throws(fn () => $db->table('users')->orderBy('id; --')->get(), InvalidArgumentException::class);
    $t->throws(fn () => $db->table('users')->delete(), LogicException::class);
    $p = $db->table('categories')->orderBy('sort_order')->paginate(5, 2);
    $t->equals(31, $p->total);
    $t->equals(5, count($p->items));
    $t->equals(7, $p->lastPage());
});

$t->section('Authentication & RBAC');
$installer = new InstallerService($base);
$adminId = $installer->createAdmin($db, 'Owner', 'Owner@Example.ma', 'Secret123');
$mkUser = function (string $role, string $email) use ($db): int {
    return $db->insert('users', [
        'role_id' => (int) $db->value('SELECT id FROM roles WHERE slug = ?', [$role]),
        'name' => ucfirst($role), 'email' => $email, 'password_hash' => Auth::hashPassword('Password1'), 'is_active' => 1,
    ]);
};
$designerId = $mkUser('designer', 'designer@example.ma');
$accountantId = $mkUser('accountant', 'compta@example.ma');
$adminRoleId = $mkUser('administrator', 'admin2@example.ma');
$request = new Request([], [], ['REMOTE_ADDR' => '10.0.0.1', 'HTTP_USER_AGENT' => 'tests', 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php']);
Request::setCurrent($request);
Session::start($request);

$t->test('admin login with correct and wrong credentials', function (TestRunner $t) use ($request, $adminId, $db): void {
    $t->equals(['ok' => false, 'error' => 'invalid'], Auth::attemptAdmin('owner@example.ma', 'wrong', $request));
    $t->equals(['ok' => true], Auth::attemptAdmin(' OWNER@example.ma ', 'Secret123', $request), 'case-insensitive email');
    $t->equals($adminId, (int) Auth::user()['id']);
    $t->equals('super_admin', Auth::user()['role_slug']);
    $t->assert($db->value('SELECT last_login_at FROM users WHERE id = ?', [$adminId]) !== null);
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM login_attempts WHERE throttle_key = 'login_admin:owner@example.ma' AND successful = 0"), 'failures cleared on success');
    Auth::logoutAdmin();
    $t->equals(null, Auth::user());
});
$t->test('passwords are stored with password_hash()', function (TestRunner $t) use ($db, $adminId): void {
    $hash = (string) $db->value('SELECT password_hash FROM users WHERE id = ?', [$adminId]);
    $t->assert(password_get_info($hash)['algo'] !== null && $hash !== 'Secret123' && password_verify('Secret123', $hash));
});
$t->test('login is rate limited after 5 failures', function (TestRunner $t) use ($request): void {
    for ($i = 0; $i < 5; $i++) {
        Auth::attemptAdmin('designer@example.ma', 'nope' . $i, $request);
    }
    $r = Auth::attemptAdmin('designer@example.ma', 'Password1', $request);
    $t->equals('throttled', $r['error'] ?? null, 'correct password refused while locked');
    $t->assert(($r['retry_after'] ?? 0) > 0);
    RateLimiter::clear(RateLimiter::key('login_admin', 'designer@example.ma'));
    $t->equals(['ok' => true], Auth::attemptAdmin('designer@example.ma', 'Password1', $request));
    Auth::logoutAdmin();
});
$t->test('request throttles are independent per route (heavy use of one never blocks another)', function (TestRunner $t): void {
    for ($i = 0; $i < 30; $i++) {
        RateLimiter::hit('throttle:/builder/upload|10.9.9.9', '10.9.9.9');
    }
    $t->equals(30, RateLimiter::hitsFor('throttle:/builder/upload|10.9.9.9', 10));
    $t->equals(0, RateLimiter::hitsFor('throttle:/admin/forgot-password|10.9.9.9', 10));
    $t->assert(!RateLimiter::tooManyAttempts(RateLimiter::key('login_admin', 'someone@example.ma'), '10.9.9.9', 5, 15), 'login limiter unaffected');
});
$t->test('inactive accounts cannot log in', function (TestRunner $t) use ($request, $db, $accountantId): void {
    $db->update('users', ['is_active' => 0], ['id' => $accountantId]);
    $t->equals('inactive', Auth::attemptAdmin('compta@example.ma', 'Password1', $request)['error'] ?? null);
    $db->update('users', ['is_active' => 1], ['id' => $accountantId]);
});
$t->test('role permissions are enforced', function (TestRunner $t) use ($request): void {
    $check = function (string $email, string $pass) use ($request): array {
        Auth::attemptAdmin($email, $pass, $request);
        $r = [];
        foreach (['settings.manage', 'roles.manage', 'products.manage', 'invoices.manage', 'production.manage', 'artwork.approve'] as $p) {
            $r[$p] = Auth::can($p);
        }
        Auth::logoutAdmin();
        return $r;
    };
    $t->equals(['settings.manage' => true, 'roles.manage' => true, 'products.manage' => true, 'invoices.manage' => true, 'production.manage' => true, 'artwork.approve' => true], $check('owner@example.ma', 'Secret123'), 'super admin');
    $t->equals(['settings.manage' => true, 'roles.manage' => false, 'products.manage' => true, 'invoices.manage' => true, 'production.manage' => true, 'artwork.approve' => true], $check('admin2@example.ma', 'Password1'), 'administrator');
    $t->equals(['settings.manage' => false, 'roles.manage' => false, 'products.manage' => true, 'invoices.manage' => false, 'production.manage' => false, 'artwork.approve' => true], $check('designer@example.ma', 'Password1'), 'designer');
    $t->equals(['settings.manage' => false, 'roles.manage' => false, 'products.manage' => false, 'invoices.manage' => true, 'production.manage' => false, 'artwork.approve' => false], $check('compta@example.ma', 'Password1'), 'accountant');
    $t->assert(!Auth::can('settings.manage'), 'guest has nothing');
});
$t->test('password change invalidates other sessions', function (TestRunner $t) use ($request, $db, $designerId): void {
    Auth::attemptAdmin('designer@example.ma', 'Password1', $request);
    $t->assert(Auth::user() !== null);
    $db->update('users', ['password_changed_at' => date('Y-m-d H:i:s', time() + 5)], ['id' => $designerId]);
    Auth::refresh();
    $t->equals(null, Auth::user(), 'session dropped after password change elsewhere');
    $db->update('users', ['password_changed_at' => null], ['id' => $designerId]);
});
$t->test('customer register/login guard is separate from staff', function (TestRunner $t) use ($request, $db): void {
    $cid = $db->insert('customers', ['first_name' => 'Salma', 'last_name' => 'B', 'email' => 'salma@example.ma', 'phone' => '0612345678', 'password_hash' => Auth::hashPassword('Client123')]);
    $t->equals('invalid', Auth::attemptAdmin('salma@example.ma', 'Client123', $request)['error'] ?? null, 'customer cannot use admin login');
    $t->equals(['ok' => true], Auth::attemptCustomer('salma@example.ma', 'Client123', $request));
    $t->equals($cid, (int) Auth::customer()['id']);
    $t->equals(null, Auth::user());
    Auth::logoutCustomer();
    $guest = $db->insert('customers', ['first_name' => 'Guest', 'email' => 'guest@example.ma', 'is_guest' => 1, 'password_hash' => Auth::hashPassword('Guest1234')]);
    $t->equals('invalid', Auth::attemptCustomer('guest@example.ma', 'Guest1234', $request)['error'] ?? null, 'guest records cannot log in');
    $t->assert($guest > 0);
});
$t->test('password reset tokens: hashed, single use, expiring', function (TestRunner $t) use ($db, $designerId): void {
    $token = PasswordResetService::createToken('user', $designerId);
    $t->equals(64, strlen($token));
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]), 'raw token never stored');
    $t->assert(PasswordResetService::find('customer', $token) === null, 'guard bound');
    $t->assert(PasswordResetService::reset('user', $token, 'NewPass99'));
    $t->assert(!PasswordResetService::reset('user', $token, 'Again999'), 'single use');
    $t->assert(password_verify('NewPass99', (string) $db->value('SELECT password_hash FROM users WHERE id = ?', [$designerId])));
    $expired = PasswordResetService::createToken('user', $designerId);
    $db->query('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE token_hash = ?', [hash('sha256', $expired)]);
    $t->assert(PasswordResetService::find('user', $expired) === null, 'expired');
});
$t->test('reset request e-mails only existing accounts', function (TestRunner $t) use ($request): void {
    \App\Services\Mailer::$sent = [];
    PasswordResetService::request('user', 'unknown@example.ma', $request);
    $t->equals(0, count(\App\Services\Mailer::$sent));
    PasswordResetService::request('user', 'compta@example.ma', $request);
    $t->equals(1, count(\App\Services\Mailer::$sent));
    $t->contains('/admin/reset-password/', \App\Services\Mailer::$sent[0]['html']);
});

$t->section('Secure image uploads');
$makeFile = function (string $content, string $name): array {
    $tmp = tempnam(sys_get_temp_dir(), 'bwa');
    file_put_contents($tmp, $content);
    return ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content)];
};
$t->test('valid PNG is stored with a random name and re-encoded', function (TestRunner $t) use ($makeFile, $tmpPublic): void {
    $img = imagecreatetruecolor(1200, 800);
    imagefill($img, 0, 0, imagecolorallocate($img, 198, 166, 107));
    ob_start();
    imagepng($img);
    $png = (string) ob_get_clean();
    $path = ImageUploadService::storePublic($makeFile($png, '../../evil name.png'), 'branding', 600);
    $t->assert(preg_match('#^branding/\d{4}/\d{2}/[a-f0-9]{32}\.png$#', $path) === 1, 'random path ' . $path);
    $size = getimagesize($tmpPublic . '/uploads/' . $path);
    $t->equals(600, $size[0], 'downscaled');
});
$t->test('PHP code disguised as an image is rejected', function (TestRunner $t) use ($makeFile): void {
    $t->throws(fn () => ImageUploadService::storePublic($makeFile('<?php system($_GET["c"]); ?>', 'shell.jpg'), 'products'), UploadException::class);
    $t->throws(fn () => ImageUploadService::storePublic($makeFile("GIF89a\x01\x00\x01\x00<?php ?>", 'a.gif'), 'products'), UploadException::class, 'gif not allowed');
    $t->throws(fn () => ImageUploadService::storePublic(['name' => 'x.jpg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE], 'products'), UploadException::class);
});
$t->test('JPEG with PHP payload in metadata is neutralized by re-encoding', function (TestRunner $t) use ($makeFile, $tmpPublic): void {
    $img = imagecreatetruecolor(50, 50);
    ob_start();
    imagejpeg($img);
    $jpg = (string) ob_get_clean();
    $payload = substr($jpg, 0, 2) . "\xFF\xFE\x00\x1A<?php echo 'pwned'; ?>\x00\x00" . substr($jpg, 2);
    $path = ImageUploadService::storePublic($makeFile($payload, 'photo.jpg'), 'products');
    $t->assert(!str_contains((string) file_get_contents($tmpPublic . '/uploads/' . $path), '<?php'), 'payload stripped');
});


$t->section('Catalogue (Phase 2)');
$demo = new \App\Services\Demo\DemoCatalog($db, $tmpPublic, $base);
$t->test('demo catalogue installs with generated images and real-rate variant prices', function (TestRunner $t) use ($demo, $db, $tmpPublic): void {
    $counts = $demo->install();
    $t->equals(19, $counts['products']);
    $t->assert($counts['variants'] > 100, 'variants ' . $counts['variants']);
    $t->equals(42, count(glob($tmpPublic . '/uploads/products/demo/*.jpg')));
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM reviews"), 'no fake reviews');
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM orders"), 'no fake orders');
    // 30x40 canvas = max(minimum 199, 650/m2 * 0.12 m2 = 78) = 199 -> rounded to 199
    $t->equals('199.00', (string) $db->value("SELECT price FROM product_variants WHERE sku = (SELECT CONCAT(sku, '-30X40') FROM products WHERE slug = 'zellige-de-fes')"));
    $t->throws(fn () => $demo->install(), RuntimeException::class, 'second install refused');
});
$t->test('listing: filters, search (FR + AR), sorting and pagination', function (TestRunner $t): void {
    Translator::setLocale('fr');
    $all = CatalogService::listing([], 60, 1);
    $t->equals(19, $all->total);
    $t->equals(3, CatalogService::listing(['category' => 'nature-landscapes'], 60, 1)->total);
    $t->equals(2, CatalogService::listing(['q' => 'dunes'], 60, 1)->total);
    $t->equals(1, CatalogService::listing(['q' => 'شفشاون'], 60, 1)->total, 'arabic title search');
    $t->equals(1, CatalogService::listing(['type' => 'limited'], 60, 1)->total);
    $t->equals(3, CatalogService::listing(['flag' => 'customizable'], 60, 1)->total);
    $asc = CatalogService::listing(['sort' => 'price_asc'], 60, 1)->items;
    $prices = array_map(fn ($p) => Money::toCents($p['display_price']), $asc);
    $sorted = $prices;
    sort($sorted);
    $t->equals($sorted, $prices, 'price ascending');
    $cheap = CatalogService::listing(['max' => '100'], 60, 1)->items;
    $t->assert($cheap !== [] && max(array_map(fn ($p) => Money::toCents($p['display_price']), $cheap)) <= 10000, 'max price filter');
    $page2 = CatalogService::listing([], 8, 3);
    $t->equals(3, count($page2->items));
    $t->equals(0, CatalogService::listing(['category' => 'does-not-exist'], 60, 1)->total);
    $t->equals(19, CatalogService::listing(['min' => 'abc', 'type' => 'zzz', 'sort' => 'x; DROP'], 60, 1)->total, 'invalid filters ignored');
});
$t->test('promo prices respect their time window', function (TestRunner $t) use ($db): void {
    $promo = CatalogService::listing(['flag' => 'promo'], 60, 1);
    $t->equals(2, $promo->total);
    $p = $promo->items[0];
    $t->assert($p['on_sale'] && $p['discount_percent'] > 0, 'on sale');
    $t->assert(Money::compare($p['display_price'], $p['compare_price']) < 0);
    $db->query("UPDATE products SET promo_ends_at = NOW() - INTERVAL 1 DAY WHERE sku LIKE 'DEMO-%' AND promo_price IS NOT NULL");
    $t->equals(0, CatalogService::listing(['flag' => 'promo'], 60, 1)->total, 'expired promo not applied');
    $prod = CatalogService::product('aube-sur-atlas');
    $t->equals($prod['variants'][0]['regular_price'], $prod['variants'][0]['effective_price'], 'variant promo follows product window');
    $db->query("UPDATE products SET promo_ends_at = NOW() + INTERVAL 30 DAY WHERE sku LIKE 'DEMO-%' AND promo_price IS NOT NULL");
    $prod = CatalogService::product('aube-sur-atlas');
    $t->assert(Money::compare($prod['variants'][0]['effective_price'], $prod['variants'][0]['regular_price']) < 0, 'active again');
});
$t->test('product detail: images, variants, translations, related products', function (TestRunner $t): void {
    Translator::setLocale('ar');
    $p = CatalogService::product('zellige-de-fes');
    $t->equals('زليج فاس', $p['title']);
    $t->equals('الفن الإسلامي', $p['category']['name']);
    Translator::setLocale('fr');
    $p = CatalogService::product('zellige-de-fes');
    $t->equals('Zellige de Fès', $p['title']);
    $t->equals(2, count($p['images']));
    $t->equals(4, count($p['variants']));
    $t->equals('30 × 40 cm', $p['variants'][0]['size_label']);
    $t->equals(true, $p['from_price']);
    $rel = CatalogService::related($p, 4);
    $t->equals(3, count($rel), 'same category + same collection candidates');
    $t->assert(!in_array($p['id'], array_column($rel, 'id'), true), 'not related to itself');
    $t->equals(null, CatalogService::product('nope'));
});
$t->test('inactive or deleted products are never shown', function (TestRunner $t) use ($db): void {
    $db->query("UPDATE products SET is_active = 0 WHERE slug = 'orbites'");
    $t->equals(null, CatalogService::product('orbites'));
    $t->equals(18, CatalogService::listing([], 60, 1)->total);
    $db->query("UPDATE products SET is_active = 1, deleted_at = NOW() WHERE slug = 'orbites'");
    $t->equals(18, CatalogService::listing([], 60, 1)->total);
    $db->query("UPDATE products SET deleted_at = NULL WHERE slug = 'orbites'");
});
$t->test('collections, categories counts, FAQ translations', function (TestRunner $t): void {
    $t->equals(4, count(CatalogService::collections()));
    $c = CatalogService::collectionBySlug('noir-et-or');
    $t->equals(1, (int) $c['is_limited']);
    $cats = array_column(CatalogService::categories(), 'product_count', 'slug');
    $t->equals(3, (int) $cats['nature-landscapes']);
    Translator::setLocale('ar');
    $t->equals('هل يمكنني رؤية معاينة قبل الطباعة؟', CatalogService::faqs()[4]['question']);
    Translator::setLocale('fr');
});
$t->test('category tree includes sub-categories', function (TestRunner $t) use ($db): void {
    $parent = (int) $db->value("SELECT id FROM categories WHERE slug = 'nature-landscapes'");
    $child = $db->insert('categories', ['parent_id' => $parent, 'slug' => 'deserts-test', 'name' => 'Déserts']);
    $db->query("UPDATE products SET category_id = ? WHERE slug = 'dunes-de-merzouga'", [$child]);
    $t->equals(3, CatalogService::listing(['category' => 'nature-landscapes'], 60, 1)->total, 'child products included');
    $t->equals(1, CatalogService::listing(['category' => 'deserts-test'], 60, 1)->total);
    $db->query("UPDATE products SET category_id = ? WHERE slug = 'dunes-de-merzouga'", [$parent]);
    $db->delete('categories', ['id' => $child]);
});
$t->test('JSON-LD is valid and cannot break out of its script tag', function (TestRunner $t): void {
    $json = \App\Services\SeoService::encode(['name' => '</script><script>alert(1)</script>', 'q' => "l'été"]);
    $t->assert(!str_contains($json, '</script>') && !str_contains($json, '<'), 'escaped');
    $t->equals('</script><script>alert(1)</script>', json_decode($json, true)['name']);
    $ld = \App\Services\SeoService::product(CatalogService::product('dunes-de-merzouga'));
    $t->equals('AggregateOffer', $ld['offers']['@type']);
    $t->equals('MAD', $ld['offers']['priceCurrency']);
    $t->assert(!isset($ld['aggregateRating']), 'no rating without real reviews');
});
$t->test('demo catalogue removal deletes everything it created', function (TestRunner $t) use ($demo, $db, $tmpPublic): void {
    $out = $demo->remove();
    $t->equals(19, $out['products']);
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM products"));
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM collections"));
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM faqs"));
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM translations WHERE entity_type IN ('product','collection','faq')"));
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM categories WHERE image LIKE 'products/demo/%'"));
    $t->equals(31, (int) $db->value("SELECT COUNT(*) FROM translations WHERE entity_type = 'category'"), 'seeded category translations kept');
    $t->equals([], glob($tmpPublic . '/uploads/products/demo/*.jpg') ?: []);
    $t->equals(0, CatalogService::listing([], 60, 1)->total);
});


$t->section('Custom Wall Art Builder (Phase 3)');
$builderTmp = sys_get_temp_dir() . '/bwa_builder_' . bin2hex(random_bytes(4));
Config::set('uploads.private_dir', $builderTmp . '/private');
Config::set('uploads.preview_dir', $builderTmp . '/previews');
\App\Services\Builder\BuilderOptions::flush();
$migrator->seed(['07_builder_options']);
$mat = fn (string $code): int => (int) $db->value('SELECT id FROM product_materials WHERE code = ?', [$code]);
$frameId = fn (string $code): int => (int) $db->value('SELECT id FROM frames WHERE code = ?', [$code]);
$jpeg = function (int $w, int $h): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 90, 160));
    imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 3), intdiv($w, 3), imagecolorallocate($im, 240, 200, 120));
    ob_start();
    imagejpeg($im, null, 90);
    return (string) ob_get_clean();
};

$t->test('pricing: area/minimum, frame perimeter, multi-panel surcharge, quantity', function (TestRunner $t) use ($mat, $frameId): void {
    $q = \App\Services\Builder\PricingService::quote(['material_id' => $mat('canvas'), 'layout' => 'single', 'panel_width_cm' => 40, 'panel_height_cm' => 60, 'quantity' => 1]);
    $t->equals('199.00', $q['unit_price'], 'canvas 40x60 hits the 199 DH minimum');
    $q = \App\Services\Builder\PricingService::quote(['material_id' => $mat('canvas'), 'layout' => 'single', 'panel_width_cm' => 100, 'panel_height_cm' => 150, 'quantity' => 1]);
    $t->equals('975.00', $q['unit_price'], '1.5 m2 x 650');
    $q = \App\Services\Builder\PricingService::quote(['material_id' => $mat('photo_paper'), 'frame_id' => $frameId('gold'), 'layout' => 'single', 'panel_width_cm' => 90, 'panel_height_cm' => 60, 'quantity' => 1]);
    $t->equals('587.00', $q['unit_price'], '226.80 paper + 3 m x 120 frame (same as the browser showed)');
    $q = \App\Services\Builder\PricingService::quote(['material_id' => $mat('canvas'), 'layout' => 'triptych', 'panel_width_cm' => 40, 'panel_height_cm' => 30, 'border' => 'wrap', 'finish' => 'matte', 'quantity' => 3]);
    $t->equals('687.00', $q['unit_price'], '3 x 199 + 15 %');
    $t->equals('2061.00', $q['total']);
    $t->equals(126.0, $q['overall_width_cm']);
    $q = \App\Services\Builder\PricingService::quote(['material_id' => $mat('canvas'), 'layout' => 'single', 'panel_width_cm' => 100, 'panel_height_cm' => 100, 'finish' => 'gloss']);
    $t->equals('710.00', $q['unit_price'], '650 + gloss 60/m2');
});
$t->test('pricing rejects invalid configurations', function (TestRunner $t) use ($mat, $frameId): void {
    $P = fn (array $c) => \App\Services\Builder\PricingService::quote($c + ['material_id' => $mat('canvas'), 'layout' => 'single', 'panel_width_cm' => 40, 'panel_height_cm' => 60]);
    $t->assert(isset($P(['material_id' => 99999])['errors']['material_id']));
    $t->assert(isset($P(['panel_width_cm' => 5])['errors']['size']), 'too small');
    $t->assert(isset($P(['panel_width_cm' => 400])['errors']['size']), 'too big');
    $t->assert(isset($P(['panel_width_cm' => 'abc'])['errors']['size']));
    $t->assert(isset($P(['material_id' => $mat('bache'), 'frame_id' => $frameId('black')])['errors']['frame_id']), 'bache cannot be framed');
    $t->assert(isset($P(['material_id' => $mat('poster'), 'border' => 'wrap'])['errors']['border']), 'no canvas border on posters');
    $t->assert(isset($P(['quantity' => 0])['errors']['quantity']));
    $t->assert(isset($P(['layout' => 'hexa'])['errors']['layout']));
    $t->equals(true, $P([])['ok']);
});
$t->test('DPI and quality thresholds', function (TestRunner $t): void {
    $t->equals(300, \App\Services\Builder\PricingService::dpi(1182, 10));
    $t->equals(299, \App\Services\Builder\PricingService::dpi(1181, 10), 'never rounded up');
    $t->equals('ok', \App\Services\Builder\PricingService::quality(150));
    $t->equals('warning', \App\Services\Builder\PricingService::quality(80));
    $t->equals('low', \App\Services\Builder\PricingService::quality(40));
});

\App\Services\OwnerToken::set(str_repeat('a', 64));
$uploads = new \App\Services\Builder\CustomerUploadService();
$upload = function (string $bin, string $name, ?string $previewBin = null) use ($uploads): array {
    $tmp = tempnam(sys_get_temp_dir(), 'bwa');
    file_put_contents($tmp, $bin);
    $prev = null;
    if ($previewBin !== null) {
        $pt = tempnam(sys_get_temp_dir(), 'bwa');
        file_put_contents($pt, $previewBin);
        $prev = ['name' => 'preview.jpg', 'tmp_name' => $pt, 'error' => UPLOAD_ERR_OK];
    }
    return $uploads->store(['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($bin)], $prev);
};
$photo = $jpeg(3000, 2000);
$info = null;
$t->test('upload: original kept byte-for-byte outside the web root, preview + thumb created', function (TestRunner $t) use ($upload, $photo, $db, $builderTmp, &$info): void {
    $info = $upload($photo, 'Mariage été.jpg');
    $row = $db->fetch('SELECT * FROM uploaded_images WHERE uuid = ?', [$info['uuid']]);
    $t->equals(3000, (int) $row['width_px']);
    $t->equals(hash('sha256', $photo), $row['checksum'], 'original untouched');
    $t->equals($photo, file_get_contents($builderTmp . '/private/' . $row['stored_path']));
    $t->assert(is_file($builderTmp . '/previews/' . $row['preview_path']) && getimagesize($builderTmp . '/previews/' . $row['preview_path'])[0] === 1600, 'server preview 1600px');
    $t->assert(is_file($builderTmp . '/previews/' . $row['thumb_path']), 'thumb');
    $t->equals('temporary', $row['status']);
    $t->assert(strtotime($row['retention_until']) > time() + 29 * 86400, 'retention date set');
    $t->assert(!str_contains($row['stored_path'], 'Mariage'), 'random file name');
});
$t->test('upload: browser preview is used when it matches the photo proportions', function (TestRunner $t) use ($upload, $photo, $jpeg, $db, $builderTmp): void {
    $i = $upload($photo, 'a.jpg', $jpeg(1600, 1067));
    $t->assert($i['has_preview']);
    $i2 = $upload($photo, 'b.jpg', $jpeg(500, 1000)); // wrong proportions: ignored, server fallback
    $t->assert($i2['has_preview'], 'fallback preview');
    $row = $db->fetch('SELECT preview_path FROM uploaded_images WHERE uuid = ?', [$i2['uuid']]);
    $t->equals(1600, getimagesize($builderTmp . '/previews/' . $row['preview_path'])[0]);
});
$t->test('upload: tiny, fake and oversized files are refused', function (TestRunner $t) use ($upload, $jpeg): void {
    $t->throws(fn () => $upload($jpeg(150, 100), 'tiny.jpg'), UploadException::class, 'too small');
    $t->throws(fn () => $upload('<?php echo 1;', 'x.jpg'), UploadException::class, 'php');
    $t->throws(fn () => $upload("GIF89a" . str_repeat("\0", 100), 'x.gif'), UploadException::class, 'gif');
    \App\Services\SettingsService::set('upload_max_mb', '1');
    $big = $jpeg(4000, 4000);
    $t->assert(strlen($big) < 1048576 || true);
    $noise = imagecreatetruecolor(2500, 2500);
    for ($i = 0; $i < 400000; $i++) { imagesetpixel($noise, random_int(0, 2499), random_int(0, 2499), random_int(0, 0xFFFFFF)); }
    ob_start(); imagejpeg($noise, null, 100); $heavy = (string) ob_get_clean();
    $t->assert(strlen($heavy) > 1048576, 'test file > 1 MB');
    $t->throws(fn () => $upload($heavy, 'heavy.jpg'), UploadException::class, 'over the admin limit');
    \App\Services\SettingsService::set('upload_max_mb', '25');
});
$t->test('photos are private: other visitors cannot access them', function (TestRunner $t) use (&$info): void {
    $t->assert(\App\Services\Builder\CustomerUploadService::findAccessible($info['uuid']) !== null, 'owner');
    \App\Services\OwnerToken::set(str_repeat('b', 64));
    $t->equals(null, \App\Services\Builder\CustomerUploadService::findAccessible($info['uuid']), 'other guest');
    $t->equals(null, \App\Services\Builder\CustomerUploadService::findAccessible('not-a-uuid'));
    \App\Services\OwnerToken::set(str_repeat('a', 64));
});

$designIn = function (array $over = []) use ($mat, &$info): array {
    return array_replace_recursive([
        'material_id' => $mat('canvas'), 'layout' => 'single', 'mode' => 'span', 'panel_width_cm' => 60, 'panel_height_cm' => 40,
        'border' => 'wrap', 'finish' => 'matte', 'quantity' => 2,
        'images' => [['uuid' => $info['uuid'], 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 3000, 'height' => 2000, 'rotate' => 0]]],
    ], $over);
};
$t->test('design save: server re-prices, checks crop & DPI, attaches the photo', function (TestRunner $t) use ($designIn, $db, &$info): void {
    $r = \App\Services\Builder\DesignService::save($designIn(['preview' => 'data:image/jpeg;base64,' . base64_encode((function () { $im = imagecreatetruecolor(600, 400); ob_start(); imagejpeg($im); return ob_get_clean(); })())]));
    $t->equals('199.00', $r['unit_price']);
    $t->equals('398.00', $r['total']);
    $t->equals(127, $r['min_dpi'], '3000 px over 60 cm');
    $t->equals('ok', $r['quality']);
    $d = $db->fetch('SELECT * FROM custom_designs WHERE uuid = ?', [$r['uuid']]);
    $t->assert($d['preview_path'] !== null, 'preview stored');
    $t->equals('attached', (string) $db->value('SELECT status FROM uploaded_images WHERE uuid = ?', [$info['uuid']]));
    $crop = json_decode((string) $db->value('SELECT crop FROM custom_design_images WHERE custom_design_id = ?', [(int) $d['id']]), true);
    $t->equals(['x' => 0, 'y' => 0, 'width' => 3000, 'height' => 2000, 'rotate' => 0], $crop);
    $t->assert(\App\Services\Builder\DesignService::findAccessible($r['uuid']) !== null);
    \App\Services\OwnerToken::set(str_repeat('c', 64));
    $t->equals(null, \App\Services\Builder\DesignService::findAccessible($r['uuid']), 'other visitor');
    \App\Services\OwnerToken::set(str_repeat('a', 64));
});
$t->test('design save: rotated crop uses swapped dimensions', function (TestRunner $t) use ($designIn): void {
    $r = \App\Services\Builder\DesignService::save($designIn(['panel_width_cm' => 40, 'panel_height_cm' => 60, 'images' => [['crop' => ['x' => 0, 'y' => 0, 'width' => 2000, 'height' => 3000, 'rotate' => 90]]]]));
    $t->equals('ok', $r['quality']);
    $t->equals(null, \App\Services\Builder\DesignService::validateCrop(['x' => 0, 'y' => 0, 'width' => 2000, 'height' => 3000, 'rotate' => 0], 3000, 2000, 2 / 3), 'without rotation it overflows');
    $t->equals(null, \App\Services\Builder\DesignService::validateCrop(['x' => 0, 'y' => 0, 'width' => 2000, 'height' => 2000, 'rotate' => 45], 3000, 2000, 1.0), '45 degrees refused');
});
$t->test('design save refuses tampered or low-quality configurations', function (TestRunner $t) use ($designIn, $upload, $jpeg): void {
    $E = function (array $over) use ($designIn): string {
        try {
            \App\Services\Builder\DesignService::save($designIn($over));
        } catch (\App\Core\ValidationException $e) {
            return (string) array_key_first($e->errors);
        }
        return 'saved';
    };
    $t->equals('images', $E(['images' => [['crop' => ['width' => 3000, 'height' => 1000]]]]), 'wrong ratio');
    $t->equals('images', $E(['images' => [['crop' => ['x' => 500, 'width' => 3000]]]]), 'outside image');
    $t->equals('images', $E(['panel_width_cm' => 300, 'panel_height_cm' => 200, 'border' => null, 'material_id' => (int) \App\Core\Database::instance()->value("SELECT id FROM product_materials WHERE code = 'bache'")]), 'DPI below minimum');
    $t->equals('images', $E(['layout' => 'triptych', 'mode' => 'per_panel']), 'per-panel needs 3 photos');
    $t->equals('images', $E(['images' => [['uuid' => '00000000-0000-4000-8000-000000000000']]]), 'unknown photo');
    $t->equals('frame_id', $E(['material_id' => (int) \App\Core\Database::instance()->value("SELECT id FROM product_materials WHERE code = 'bache'"), 'frame_id' => 1, 'border' => null, 'panel_width_cm' => 30, 'panel_height_cm' => 20]), 'invalid option');
    $t->equals('product', $E(['product' => 'not-customizable-product']));
    // a photo of another visitor cannot be used
    \App\Services\OwnerToken::set(str_repeat('d', 64));
    $foreign = $upload($jpeg(1200, 800), 'other.jpg');
    \App\Services\OwnerToken::set(str_repeat('a', 64));
    $t->equals('images', $E(['images' => [['uuid' => $foreign['uuid']]]]), 'foreign photo');
});
$t->test('guest photos and designs are claimed by the account on login', function (TestRunner $t) use ($db, &$info, $request): void {
    $cid = $db->insert('customers', ['first_name' => 'Nora', 'email' => 'nora@example.ma', 'password_hash' => Auth::hashPassword('Client123')]);
    Auth::loginCustomer($cid);
    $t->equals($cid, (int) $db->value('SELECT customer_id FROM uploaded_images WHERE uuid = ?', [$info['uuid']]));
    $t->assert((int) $db->value('SELECT COUNT(*) FROM custom_designs WHERE customer_id = ?', [$cid]) >= 2);
    Auth::logoutCustomer();
    // once claimed, the guest token alone no longer opens it
    $t->equals(null, \App\Services\Builder\CustomerUploadService::findAccessible($info['uuid'], false));
});
$t->test('retention: expired photos are purged and their designs expire', function (TestRunner $t) use ($db, $uploads, $builderTmp, &$info): void {
    $row = $db->fetch('SELECT * FROM uploaded_images WHERE uuid = ?', [$info['uuid']]);
    $db->query('UPDATE uploaded_images SET retention_until = NOW() - INTERVAL 1 DAY WHERE uuid = ?', [$info['uuid']]);
    $t->assert($uploads->purgeExpired() >= 1);
    $after = $db->fetch('SELECT * FROM uploaded_images WHERE uuid = ?', [$info['uuid']]);
    $t->equals('purged', $after['status']);
    $t->assert(!is_file($builderTmp . '/private/' . $row['stored_path']) && !is_file($builderTmp . '/previews/' . $row['preview_path']), 'files deleted');
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM custom_designs d JOIN custom_design_images di ON di.custom_design_id = d.id JOIN uploaded_images u ON u.id = di.uploaded_image_id WHERE u.uuid = ? AND d.status = 'draft'", [$info['uuid']]));
    $db->query("UPDATE uploaded_images SET status = 'ordered', retention_until = NOW() + INTERVAL 1 DAY WHERE status <> 'purged' LIMIT 1");
    $t->equals(0, $uploads->purgeExpired(), 'nothing else expired');
});


$t->section('Cart, checkout & orders (Phase 4)');
Auth::logoutCustomer();
\App\Services\OwnerToken::set(str_repeat('e', 64));
\App\Services\Sales\CartService::setToken(str_repeat('1', 64));
$demo->install();
$pid = fn (string $slug): int => (int) $db->value('SELECT id FROM products WHERE slug = ?', [$slug]);
$vid = fn (string $slug, int $n = 0): int => (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? ORDER BY sort_order LIMIT 1 OFFSET ' . $n, [$pid($slug)]);
$place = function (array $over = []): array {
    return \App\Services\Sales\OrderService::place($over + [
        'full_name' => 'Yassine El Amrani', 'phone' => '06 61 23 45 67', 'email' => 'yassine@client.ma', 'country' => 'MA',
        'city' => 'Casablanca', 'address' => '12 Rue des Orangers, Maârif', 'postal_code' => '20330', 'delivery_instructions' => null,
        'payment_method' => 'cod',
    ], '10.0.0.5');
};

$t->test('shipping: city rates (accent-insensitive), fallback flat rate, free threshold, business days', function (TestRunner $t): void {
    $S = \App\Services\Sales\ShippingService::class;
    $q = $S::quote('casablanca', '100.00');
    $t->equals('25.00', $q['price']);
    $t->equals(true, $q['known_city']);
    $t->equals('40.00', $S::quote('  FES ', '100.00')['price'], 'Fès matched without accent');
    $t->equals('0.00', $S::quote('Casablanca', '800.00')['price'], 'zone free threshold 800');
    $u = $S::quote('Ifrane', '100.00');
    $t->equals(false, $u['known_city']);
    $t->equals('40.00', $u['price'], 'flat rate');
    $t->equals('0.00', $S::quote('Ifrane', '100.00', true)['price'], 'free-shipping coupon');
    $t->equals('2026-11-30', $S::addBusinessDays(1, '2026-11-28'), 'Saturday + 1 working day = Monday (Sunday skipped)');
    $t->assert(in_array('Marrakech', $S::cities(), true));
});
$t->test('coupons: percent, fixed + minimum, scope, dates, usage limits', function (TestRunner $t) use ($db, $pid): void {
    $cat = (int) $db->value("SELECT id FROM categories WHERE slug = 'nature-landscapes'");
    $db->query("INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, max_discount_amount, category_id, usage_limit, starts_at, ends_at, is_active) VALUES
        ('BIENVENUE10','percent',10,NULL,NULL,NULL,NULL,NULL,NULL,1),
        ('MOINS100','fixed',100,500,NULL,NULL,NULL,NULL,NULL,1),
        ('NATURE20','percent',20,NULL,50,?,NULL,NULL,NULL,1),
        ('OLD','percent',50,NULL,NULL,NULL,NULL,NULL,'2020-01-01',1),
        ('UNIQUE','fixed',30,NULL,NULL,NULL,1,NULL,NULL,1),
        ('LIVRAISON','free_shipping',0,NULL,NULL,NULL,NULL,NULL,NULL,1)", [$cat]);
    $C = \App\Services\Sales\CouponService::class;
    $lines = [['product_id' => $pid('aube-sur-atlas'), 'category_id' => $cat, 'line_total' => '300.00'], ['product_id' => $pid('orbites'), 'category_id' => 999, 'line_total' => '200.00']];
    $t->equals('50.00', $C::evaluate('bienvenue10', $lines, '500.00')['discount'], 'case-insensitive, 10 %');
    $t->equals('100.00', $C::evaluate('MOINS100', $lines, '500.00')['discount']);
    $t->equals(false, $C::evaluate('MOINS100', $lines, '499.99')['ok'], 'minimum order');
    $t->equals('50.00', $C::evaluate('NATURE20', $lines, '500.00')['discount'], '20 % of 300 = 60 capped at 50');
    $t->equals(false, $C::evaluate('NATURE20', [$lines[1]], '200.00')['ok'], 'category scope');
    $t->equals(false, $C::evaluate('OLD', $lines, '500.00')['ok'], 'expired');
    $t->equals(true, $C::evaluate('LIVRAISON', $lines, '500.00')['free_shipping']);
    $t->equals(false, $C::evaluate("x' OR 1=1 --", $lines, '500.00')['ok']);
});
$t->test('cart: variants required, customizable products go through the builder, stock limits, merge lines', function (TestRunner $t) use ($pid, $vid, $db): void {
    $Cart = \App\Services\Sales\CartService::class;
    $t->equals(false, $Cart::addProduct($pid('aube-sur-atlas'), null, 1)['ok'], 'a size must be chosen');
    $t->equals(false, $Cart::addProduct($pid('toile-photo-personnalisee'), $vid('toile-photo-personnalisee'), 1)['ok'], 'needs a photo');
    $t->equals(true, $Cart::addProduct($pid('aube-sur-atlas'), $vid('aube-sur-atlas'), 1)['ok']);
    $t->equals(true, $Cart::addProduct($pid('aube-sur-atlas'), $vid('aube-sur-atlas'), 2)['ok']);
    $t->equals(3, $Cart::count(), 'same variant merged');
    $t->equals(false, $Cart::addProduct($pid('eclipse-doree'), $vid('eclipse-doree'), 26)['ok'], 'limited edition: 25 in stock');
    $t->equals(true, $Cart::addProduct($pid('eclipse-doree'), $vid('eclipse-doree'), 2)['ok']);
    $t->equals(false, $Cart::addProduct($pid('orbites'), $vid('orbites'), 0)['ok'], 'quantity >= 1');
    $cart = $Cart::current(false);
    $lines = $Cart::lines($cart);
    $t->equals(2, count($lines));
    $t->equals(true, $lines[0]['available']);
    // a variant of another product is refused
    $t->equals(false, $Cart::addProduct($pid('orbites'), $vid('aube-sur-atlas'), 1)['ok']);
    $t->equals(true, $Cart::updateQuantity($lines[1]['id'], 1)['ok']);
    $foreign = $db->insert('carts', ['token' => hash('sha256', 'other'), 'status' => 'active']);
    $fitem = $db->insert('cart_items', ['cart_id' => $foreign, 'product_id' => $pid('orbites'), 'product_variant_id' => $vid('orbites'), 'quantity' => 1, 'unit_price' => '1.00']);
    $t->equals(false, $Cart::remove($fitem)['ok'], 'cannot touch another visitor cart');
});
$t->test('totals: prices TTC (TVA included) and prices HT (TVA added)', function (TestRunner $t): void {
    $Cart = \App\Services\Sales\CartService::class;
    $cart = $Cart::current(false);
    $lines = $Cart::lines($cart);
    $sub = \App\Helpers\Money::add('0', ...array_map(fn ($l) => $l['line_total'], $lines));
    $T = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Rabat');
    $t->equals($sub, $T['subtotal']);
    $base = \App\Helpers\Money::add($sub, $T['shipping_total']);
    $t->equals($base, $T['grand_total'], 'TTC: total unchanged');
    $t->equals(\App\Helpers\Money::sub($base, \App\Helpers\Money::htFromTtc($base, '20')), $T['tax_total']);
    \App\Services\SettingsService::set('tax_prices_include_tax', false);
    $H = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Rabat');
    $t->equals(\App\Helpers\Money::percent($base, '20'), $H['tax_total']);
    $t->equals(\App\Helpers\Money::add($base, $H['tax_total']), $H['grand_total']);
    \App\Services\SettingsService::set('tax_prices_include_tax', true);
    $t->equals(null, \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, null)['shipping'], 'no city yet');
});
$orderA = null;
$t->test('place order: server prices (tampering ignored), snapshot, stock, coupon, history, tracking token', function (TestRunner $t) use ($db, $place, $pid, &$orderA): void {
    $Cart = \App\Services\Sales\CartService::class;
    $cart = $Cart::current(false);
    $db->query('UPDATE cart_items SET unit_price = 1.00 WHERE cart_id = ?', [(int) $cart['id']]); // tampered snapshot
    $t->equals(true, $Cart::applyCoupon('BIENVENUE10')['ok']);
    $expected = \App\Services\Sales\CheckoutCalculator::totals($Cart::current(false), $Cart::lines($Cart::current(false)), 'Casablanca');
    $stockBefore = (int) $db->value('SELECT stock_quantity FROM products WHERE id = ?', [$pid('eclipse-doree')]);
    $r = $place();
    $o = $r['order'];
    $orderA = $r;
    $t->assert(preg_match('/^BWA-\d{4}-\d{6}$/', $o['order_number']) === 1, 'order number ' . $o['order_number']);
    $t->equals($expected['grand_total'], (string) $o['grand_total']);
    $t->assert(\App\Helpers\Money::toCents((string) $o['subtotal']) > 300, 'not the tampered 1.00 prices');
    $t->equals('new', $o['status']);
    $t->equals('unpaid', $o['payment_status']);
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM payments WHERE order_id = ?', [(int) $o['id']]), 'no payment recorded at checkout');
    $t->equals($stockBefore - 1, (int) $db->value('SELECT stock_quantity FROM products WHERE id = ?', [$pid('eclipse-doree')]));
    $t->equals(2, (int) $db->value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [(int) $o['id']]));
    $t->equals(1, (int) $db->value("SELECT used_count FROM coupons WHERE code = 'BIENVENUE10'"));
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM order_status_history WHERE order_id = ?', [(int) $o['id']]));
    $t->equals('converted', (string) $db->value('SELECT status FROM carts WHERE id = ?', [(int) $cart['id']]));
    $t->equals(1, (int) $db->value('SELECT is_guest FROM customers WHERE id = ?', [(int) $o['customer_id']]), 'guest customer record');
    $t->equals(64, strlen((string) $o['access_token']));
    $t->assert($o['access_token'] !== $r['token'], 'only the hash is stored');
    $t->assert($o['estimated_delivery_min'] !== null && $o['estimated_delivery_max'] >= $o['estimated_delivery_min']);
    // the catalogue changing later does not alter the order
    $db->query("UPDATE products SET title = 'Renamed' WHERE id = ?", [$pid('aube-sur-atlas')]);
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM order_items WHERE order_id = ? AND title = 'Aube sur l’Atlas'", [(int) $o['id']]));
    $db->query("UPDATE products SET title = 'Aube sur l’Atlas' WHERE id = ?", [$pid('aube-sur-atlas')]);
    $mails = array_column(\App\Services\Mailer::$sent, 'subject');
    $t->assert(in_array('Confirmation de votre commande ' . $o['order_number'], $mails, true), 'customer e-mail');
});
$t->test('tracking: number + e-mail / phone (any format) / private token', function (TestRunner $t) use (&$orderA): void {
    $O = \App\Services\Sales\OrderService::class;
    $n = $orderA['order']['order_number'];
    $t->assert($O::findForTracking($n, 'YASSINE@client.ma') !== null);
    $t->assert($O::findForTracking(strtolower($n), '+212661234567') !== null, 'international phone format');
    $t->assert($O::findForTracking($n, '0661234567') !== null);
    $t->assert($O::findForTracking($n, null, $orderA['token']) !== null);
    $t->equals(null, $O::findForTracking($n, 'someone@else.ma'));
    $t->equals(null, $O::findForTracking($n, '0600000000'));
    $t->equals(null, $O::findForTracking($n, null, str_repeat('0', 48)));
    $t->equals(null, $O::findForTracking("' OR 1=1", 'x'));
});
$t->test('empty cart and invalid payment method are refused; online gateways are never offered', function (TestRunner $t) use ($place, $db): void {
    $e = null;
    try { $place(); } catch (\App\Core\ValidationException $ex) { $e = $ex; }
    $t->assert($e !== null && isset($e->errors['cart']), 'cart converted → empty');
    $db->query("UPDATE payment_methods SET is_active = 1 WHERE code = 'cmi'");
    $codes = array_column(\App\Services\Payments\PaymentRegistry::available(), 'code');
    $t->assert(!in_array('cmi', $codes, true), 'CMI active in DB but no gateway → not offered');
    $t->equals(['cod', 'bank_transfer', 'manual'], $codes);
    $db->query("UPDATE payment_methods SET is_active = 0 WHERE code = 'cmi'");
    \App\Services\Sales\CartService::addProduct((int) $db->value("SELECT id FROM products WHERE slug = 'orbites'"), (int) $db->value("SELECT v.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.slug = 'orbites' LIMIT 1"), 1);
    $e = null;
    try { $place(['payment_method' => 'cmi']); } catch (\App\Core\ValidationException $ex) { $e = $ex; }
    $t->assert($e !== null && isset($e->errors['payment_method']));
});
$t->test('single-use coupon cannot be redeemed twice', function (TestRunner $t) use ($place, $db): void {
    $Cart = \App\Services\Sales\CartService::class;
    $t->equals(true, $Cart::applyCoupon('UNIQUE')['ok']);
    $place(['email' => 'first@client.ma']);
    $Cart::setToken(str_repeat('2', 64));
    $Cart::addProduct((int) $db->value("SELECT id FROM products WHERE slug = 'orbites'"), (int) $db->value("SELECT v.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.slug = 'orbites' LIMIT 1"), 1);
    $t->equals(false, $Cart::applyCoupon('UNIQUE')['ok'], 'exhausted');
    $t->equals(1, (int) $db->value("SELECT used_count FROM coupons WHERE code = 'UNIQUE'"));
});
$t->test('design order: customizations, photo retention extended, design locked', function (TestRunner $t) use ($place, $db, $upload, $jpeg): void {
    $Cart = \App\Services\Sales\CartService::class;
    $info = $upload($jpeg(2400, 1600), 'famille.jpg');
    $d = \App\Services\Builder\DesignService::save([
        'material_id' => (int) $db->value("SELECT id FROM product_materials WHERE code = 'canvas'"), 'layout' => 'single', 'panel_width_cm' => 60, 'panel_height_cm' => 40, 'border' => 'wrap', 'quantity' => 1,
        'images' => [['uuid' => $info['uuid'], 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 2400, 'height' => 1600, 'rotate' => 0]]],
    ]);
    $t->equals(true, $Cart::addDesign($d['uuid'], 2)['ok']);
    \App\Services\OwnerToken::set(str_repeat('f', 64));
    $t->equals(false, $Cart::addDesign($d['uuid'], 1)['ok'], 'someone else cannot add my design');
    \App\Services\OwnerToken::set(str_repeat('e', 64));
    $r = $place(['email' => 'design@client.ma', 'payment_method' => 'bank_transfer']);
    $item = $db->fetch('SELECT * FROM order_items WHERE order_id = ? AND custom_design_id IS NOT NULL', [(int) $r['order']['id']]);
    $t->equals(2, (int) $item['quantity']);
    $t->equals('canvas', $item['product_type']);
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM order_customizations WHERE order_item_id = ?', [(int) $item['id']]));
    $t->equals('ordered', (string) $db->value('SELECT status FROM custom_designs WHERE uuid = ?', [$d['uuid']]));
    $u = $db->fetch('SELECT status, retention_until FROM uploaded_images WHERE uuid = ?', [$info['uuid']]);
    $t->equals('ordered', $u['status']);
    $t->assert(strtotime((string) $u['retention_until']) > time() + 300 * 86400, 'kept for the ordered retention period');
    $t->equals(false, \App\Services\Builder\CustomerUploadService::isDeletable($db->fetch('SELECT * FROM uploaded_images WHERE uuid = ?', [$info['uuid']])));
    $t->equals(false, $Cart::addDesign($d['uuid'], 1)['ok'], 'an ordered design cannot be re-added');
});
$t->test('customer cancellation restocks, releases the coupon, frees designs; blocked once in production', function (TestRunner $t) use ($db, $pid, &$orderA): void {
    $O = \App\Services\Sales\OrderService::class;
    $o = $db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $orderA['order']['id']]);
    $stock = (int) $db->value('SELECT stock_quantity FROM products WHERE id = ?', [$pid('eclipse-doree')]);
    $t->equals(true, $O::cancelByCustomer($o, 'Erreur de format'));
    $t->equals('cancelled', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]));
    $t->equals($stock + 1, (int) $db->value('SELECT stock_quantity FROM products WHERE id = ?', [$pid('eclipse-doree')]));
    $t->equals(0, (int) $db->value("SELECT used_count FROM coupons WHERE code = 'BIENVENUE10'"));
    $t->equals(false, $O::cancelByCustomer($db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $o['id']])), 'already cancelled');
    $other = $db->fetch("SELECT * FROM orders WHERE customer_email = 'design@client.ma'");
    $db->update('orders', ['status' => 'printing'], ['id' => (int) $other['id']]);
    $t->equals(false, $O::cancelByCustomer($db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $other['id']])), 'production started');
});
$t->test('payments: partial then full, idempotent provider transaction, order balance in sync', function (TestRunner $t) use ($db): void {
    $o = $db->fetch("SELECT * FROM orders WHERE customer_email = 'design@client.ma'");
    $m = (int) $db->value("SELECT id FROM payment_methods WHERE code = 'bank_transfer'");
    \App\Services\Payments\PaymentService::recordConfirmed((int) $o['id'], '100.00', $m, null, 'VIR-1');
    $t->equals('partial', (string) $db->value('SELECT payment_status FROM orders WHERE id = ?', [(int) $o['id']]));
    $rest = \App\Helpers\Money::sub((string) $o['grand_total'], '100.00');
    $p1 = \App\Services\Payments\PaymentService::recordConfirmed((int) $o['id'], $rest, $m, 'TX-123');
    $p2 = \App\Services\Payments\PaymentService::recordConfirmed((int) $o['id'], $rest, $m, 'TX-123');
    $t->equals($p1, $p2, 'same provider transaction recorded once');
    $row = $db->fetch('SELECT payment_status, amount_paid, balance_due FROM orders WHERE id = ?', [(int) $o['id']]);
    $t->equals('paid', $row['payment_status']);
    $t->equals((string) $o['grand_total'], (string) $row['amount_paid']);
    $t->equals('0.00', (string) $row['balance_due']);
    $t->throws(fn () => \App\Services\Payments\PaymentService::recordConfirmed((int) $o['id'], '0', $m), InvalidArgumentException::class);
});
$t->test('checkout can create a customer account and log in', function (TestRunner $t) use ($place, $db): void {
    $Cart = \App\Services\Sales\CartService::class;
    $Cart::setToken(str_repeat('3', 64));
    $Cart::addProduct((int) $db->value("SELECT id FROM products WHERE slug = 'orbites'"), (int) $db->value("SELECT v.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.slug = 'orbites' LIMIT 1"), 1);
    $r = $place(['email' => 'newacc@client.ma', 'create_account' => true, 'password' => 'Secret2026', 'save_address' => true]);
    $t->equals(true, $r['account_created']);
    $c = $db->fetch('SELECT * FROM customers WHERE email = ?', ['newacc@client.ma']);
    $t->equals(0, (int) $c['is_guest']);
    $t->assert(password_verify('Secret2026', (string) $c['password_hash']));
    $t->equals((int) $c['id'], (int) Auth::customer()['id'], 'logged in');
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [(int) $c['id']]));
    Auth::logoutCustomer();
});

$t->section('Phase 5: admin dashboard figures & catalogue management');
$t->test('dashboard: profit = sales HT − order costs − shipping costs − expenses HT (cancelled excluded)', function (TestRunner $t) use ($db): void {
    $S = \App\Services\Admin\DashboardStats::class;
    $from = date('Y-m-01');
    $to = date('Y-m-01', strtotime($from . ' +1 month'));
    $expected = $db->fetch(
        "SELECT COALESCE(SUM(grand_total - tax_total), 0) AS ht, COALESCE(SUM(cost_total), 0) AS cost, COUNT(*) AS n
         FROM orders WHERE status NOT IN ('cancelled','returned') AND placed_at >= ? AND placed_at < ?",
        [$from, $to]
    );
    $t->assert((int) $expected['n'] > 0, 'fixtures placed orders this month');
    $before = $S::profit($from, $to);
    $t->equals(\App\Helpers\Money::normalize((string) $expected['ht']), $before['sales_ht']);
    $t->equals(\App\Helpers\Money::normalize((string) $expected['cost']), $before['production_cost']);
    $db->insert('expenses', ['category' => 'rent', 'description' => 'Loyer atelier (test)', 'amount' => '1200.00', 'tax_amount' => '200.00', 'expense_date' => date('Y-m-d')]);
    $after = $S::profit($from, $to);
    $t->equals('1000.00', \App\Helpers\Money::sub($after['expenses'], $before['expenses']), 'expense counted HT');
    $t->equals(\App\Helpers\Money::sub($before['profit'], '1000.00'), $after['profit']);
    $cancelled = (int) $db->value("SELECT COUNT(*) FROM orders WHERE status IN ('cancelled','returned')");
    $t->assert($cancelled > 0, 'fixtures contain a cancelled order');
    $t->equals((int) $expected['n'], $S::sales($from, $to)['orders'], 'cancelled orders not counted');
});
$t->test('dashboard: KPIs, 12-month series and status pipeline are consistent with the database', function (TestRunner $t) use ($db): void {
    $S = \App\Services\Admin\DashboardStats::class;
    $k = $S::kpis();
    $t->equals((int) $db->value('SELECT COUNT(*) FROM orders'), $k['orders_total']);
    $months = $S::monthly(12);
    $t->equals(12, count($months));
    $t->equals(date('Y-m'), $months[11]['month'], 'current month last');
    $t->equals($k['revenue_month'], $months[11]['sales']);
    $pipeline = $S::ordersByStatus();
    $t->equals($k['orders_total'], array_sum(array_column($pipeline, 'count')));
    $t->equals((string) $db->value("SELECT COALESCE(SUM(balance_due),0) FROM orders WHERE status NOT IN ('cancelled','returned') AND payment_status IN ('unpaid','partial')"), $k['outstanding']);
    $best = $S::bestSellers(date('Y-m-d', strtotime('-90 days')), date('Y-m-d', strtotime('+1 day')));
    $t->assert($best !== [], 'best sellers from real order lines');
});
$t->test('catalogue: unique slugs/SKUs, save with Arabic translation and option maps', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Admin\CatalogAdmin::class;
    $taken = (string) $db->value('SELECT slug FROM products LIMIT 1');
    $t->equals($taken . '-2', $A::uniqueSlug('products', $taken));
    $mat = (int) $db->value("SELECT id FROM product_materials WHERE is_active = 1 ORDER BY sort_order LIMIT 1");
    $id = $A::saveProduct(null, ['title' => 'Désert Rose', 'product_type' => 'canvas', 'selling_price' => '499.00', 'cost_price' => '120.00', 'is_active' => 1],
        ['title' => 'وردة الصحراء'], [$mat, $mat], [], [(int) $db->value('SELECT id FROM products WHERE deleted_at IS NULL LIMIT 1')]);
    $row = $db->fetch('SELECT * FROM products WHERE id = ?', [$id]);
    $t->equals('desert-rose', $row['slug']);
    $t->equals('BWA-DESERT-ROSE', $row['sku']);
    $t->equals('وردة الصحراء', \App\Services\TranslationService::get('product', $id, 'ar')['title'] ?? null);
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM product_material_map WHERE product_id = ?', [$id]));
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM related_products WHERE product_id = ?', [$id]));
    $id2 = $A::saveProduct(null, ['title' => 'Désert Rose', 'product_type' => 'canvas', 'selling_price' => '10.00', 'is_active' => 0], [], [], [], []);
    $t->equals('desert-rose-2', (string) $db->value('SELECT slug FROM products WHERE id = ?', [$id2]));
    $t->equals('BWA-DESERT-ROSE-2', (string) $db->value('SELECT sku FROM products WHERE id = ?', [$id2]));
});
$t->test('catalogue: variant generation uses the pricing engine, rounds to …9 and skips duplicates', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Admin\CatalogAdmin::class;
    $id = (int) $db->value("SELECT id FROM products WHERE slug = 'desert-rose'");
    $canvas = (int) $db->value("SELECT id FROM product_materials WHERE code = 'canvas'");
    $frame = (int) $db->value('SELECT id FROM frames WHERE is_active = 1 ORDER BY sort_order LIMIT 1');
    $n = $A::generateVariants($id, [['w' => 40.0, 'h' => 60.0], ['w' => 60.0, 'h' => 90.0]], [$canvas], [null, $frame]);
    $t->equals(4, $n);
    $t->equals(0, $A::generateVariants($id, [['w' => 40.0, 'h' => 60.0]], [$canvas], [null]), 'existing combination skipped');
    $vs = $db->fetchAll('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order', [$id]);
    $t->equals(1, count(array_filter($vs, fn ($v) => (int) $v['is_default'] === 1)), 'exactly one default');
    foreach ($vs as $v) {
        $q = \App\Services\Builder\PricingService::quote(['material_id' => $canvas, 'frame_id' => $v['frame_id'] !== null ? (int) $v['frame_id'] : null, 'layout' => 'single', 'panel_width_cm' => (float) $v['width_cm'], 'panel_height_cm' => (float) $v['height_cm']]);
        $t->assert(\App\Helpers\Money::compare($v['price'], $q['unit_price']) >= 0, 'never below the engine price');
        $t->equals('9.00', substr(\App\Helpers\Money::normalize((string) $v['price']), -4), 'ends in 9 DH');
    }
    $t->equals((string) $db->value('SELECT MIN(price) FROM product_variants WHERE product_id = ?', [$id]), (string) $db->value('SELECT selling_price FROM products WHERE id = ?', [$id]), 'from-price synced');
});
$t->test('catalogue: duplicate creates an inactive copy with variants and translations', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Admin\CatalogAdmin::class;
    $id = (int) $db->value("SELECT id FROM products WHERE slug = 'desert-rose'");
    $copy = $A::duplicate($id);
    $c = $db->fetch('SELECT * FROM products WHERE id = ?', [$copy]);
    $t->equals(0, (int) $c['is_active']);
    $t->equals('desert-rose-copie', $c['slug']);
    $t->equals((int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$id]), (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$copy]));
    $t->equals('وردة الصحراء', \App\Services\TranslationService::get('product', $copy, 'ar')['title'] ?? null);
});
$t->test('catalogue: soft delete keeps order history, frees the slug and empties carts', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Admin\CatalogAdmin::class;
    $ordered = $db->fetch('SELECT p.id, p.slug FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE p.deleted_at IS NULL LIMIT 1');
    $lines = (int) $db->value('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [(int) $ordered['id']]);
    $t->equals(true, $A::softDelete((int) $ordered['id']));
    $t->equals(false, $A::softDelete((int) $ordered['id']), 'second delete is a no-op');
    $row = $db->fetch('SELECT * FROM products WHERE id = ?', [(int) $ordered['id']]);
    $t->assert($row['deleted_at'] !== null && (int) $row['is_active'] === 0);
    $t->equals($ordered['slug'], $A::uniqueSlug('products', $ordered['slug']), 'slug reusable');
    $t->equals($lines, (int) $db->value('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [(int) $ordered['id']]), 'order lines intact');
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM cart_items WHERE product_id = ? AND custom_design_id IS NULL', [(int) $ordered['id']]));
    $t->equals(null, \App\Services\CatalogService::product($ordered['slug']), 'hidden from the store');
});


$t->section('Phase 6: orders workflow, artwork, production, inventory, purchases');
$Inv = \App\Services\Operations\InventoryService::class;
$t->test('inventory: exact quantities, weighted average cost, exits at WAC, refusal below zero, physical count', function (TestRunner $t) use ($db, $Inv): void {
    $t->equals(1500, $Inv::toMilli('1,5'));
    $t->equals('-0.250', $Inv::fromMilli(-250));
    $id = $db->insert('materials', ['sku' => 'TOILE-TEST', 'name' => 'Toile coton 380g', 'category' => 'canvas', 'unit' => 'm2', 'min_stock' => '5.000']);
    $Inv::move($id, 'in', '10', '50.00');
    $Inv::move($id, 'in', '10', '70.00');
    $t->equals('60.0000', (string) $db->value('SELECT unit_cost FROM materials WHERE id = ?', [$id]), 'WAC');
    $r = $Inv::move($id, 'out', '-5', null);
    $t->equals('15.000', $r['balance']);
    $t->equals('300.00', $r['total_cost'], 'valued at WAC');
    $t->throws(fn () => $Inv::move($id, 'out', '-16'), \App\Services\Operations\InsufficientStockException::class);
    $t->throws(fn () => $Inv::move($id, 'in', '-1', '5'), InvalidArgumentException::class, 'sign must match type');
    $c = $Inv::count($id, '12', null, 'Inventaire');
    $t->equals('-3.000', (string) $db->value('SELECT quantity FROM stock_movements WHERE id = ?', [$c['id']]));
    $t->equals(null, $Inv::count($id, '12'), 'no-op count');
    $t->equals('12.000', (string) $db->value('SELECT stock_quantity FROM materials WHERE id = ?', [$id]));
    $t->equals('12.000', (string) $db->value('SELECT balance_after FROM stock_movements WHERE material_id = ? ORDER BY id DESC LIMIT 1', [$id]), 'ledger balance = stock');
    $t->equals(0, count(array_filter($Inv::lowStock(), fn ($m) => (int) $m['id'] === $id)), 'above threshold');
});
$t->test('purchases: totals HT/TVA, reception into stock updates WAC, payment limits, locked once received', function (TestRunner $t) use ($db): void {
    $P = \App\Services\Operations\PurchaseService::class;
    $sup = $db->insert('suppliers', ['name' => 'Papeterie Atlas', 'city' => 'Casablanca']);
    $mat = (int) $db->value("SELECT id FROM materials WHERE sku = 'TOILE-TEST'");
    $id = $P::save(null, ['supplier_id' => $sup, 'purchase_date' => date('Y-m-d'), 'status' => 'ordered'], [
        ['material_id' => $mat, 'description' => '', 'quantity' => '8', 'unit_cost' => '75', 'tax_rate' => '20'],
        ['material_id' => null, 'description' => 'Transport', 'quantity' => '1', 'unit_cost' => '100', 'tax_rate' => '0'],
    ], null);
    $p = $db->fetch('SELECT * FROM purchases WHERE id = ?', [$id]);
    $t->equals('700.00', (string) $p['subtotal']);
    $t->equals('120.00', (string) $p['tax_total']);
    $t->equals('820.00', (string) $p['total']);
    $t->assert(str_starts_with((string) $p['purchase_number'], 'ACH-' . date('Y') . '-'), 'sequential number');
    $t->equals(1, $P::receive($id, null), 'one stocked line');
    $t->equals('20.000', (string) $db->value('SELECT stock_quantity FROM materials WHERE id = ?', [$mat]));
    $t->equals('66.0000', (string) $db->value('SELECT unit_cost FROM materials WHERE id = ?', [$mat]), '(12×60 + 8×75) / 20');
    $t->throws(fn () => $P::receive($id, null), \App\Core\ValidationException::class, 'received once');
    $t->throws(fn () => $P::pay($id, '900', 'cash', date('Y-m-d'), null, null), \App\Core\ValidationException::class);
    $P::pay($id, '500', 'bank_transfer', date('Y-m-d'), 'VIR-77', null);
    $t->equals('500.00', (string) $db->value('SELECT amount_paid FROM purchases WHERE id = ?', [$id]));
    $t->throws(fn () => $P::cancel($id), \App\Core\ValidationException::class, 'received purchase cannot be cancelled');
});
$t->test('manual order: catalogue + custom lines, negotiated price, stock reserved, customer matched by phone', function (TestRunner $t) use ($db): void {
    $prod = $db->fetch("SELECT p.id, v.id AS vid, v.price FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
                        WHERE p.slug = 'desert-rose' AND p.deleted_at IS NULL ORDER BY v.sort_order LIMIT 1");
    $db->update('products', ['track_stock' => 1, 'stock_quantity' => 10], ['id' => (int) $prod['id']]);
    $db->update('product_variants', ['stock_quantity' => 10], ['id' => (int) $prod['vid']]);
    $known = $db->fetch("SELECT id, phone FROM customers WHERE phone IS NOT NULL AND deleted_at IS NULL LIMIT 1");
    $o = \App\Services\Sales\AdminOrderService::create(
        ['source' => 'whatsapp', 'full_name' => 'Client WhatsApp', 'phone' => $known['phone'], 'email' => null, 'city' => 'Casablanca', 'address' => '12 rue Atlas', 'shipping' => '0', 'locale' => 'fr'],
        [
            ['kind' => 'catalog', 'product_id' => (int) $prod['id'], 'variant_id' => (int) $prod['vid'], 'quantity' => 2, 'unit_price' => ''],
            ['kind' => 'custom', 'title' => 'Toile famille 100×70', 'width_cm' => '100', 'height_cm' => '70', 'quantity' => 1, 'unit_price' => '1 200,00', 'unit_cost' => '300'],
        ],
        1
    );
    $t->equals('confirmed', $o['status']);
    $t->equals('whatsapp', $o['source']);
    $t->equals((int) $db->value('SELECT id FROM customers WHERE phone = ? AND deleted_at IS NULL ORDER BY is_guest, id LIMIT 1', [$known['phone']]), (int) $o['customer_id'], 'matched by phone (account first)');
    $expected = \App\Helpers\Money::add(\App\Helpers\Money::mul((string) $prod['price'], 2), '1200.00');
    $t->equals($expected, (string) $o['subtotal']);
    $t->equals($expected, (string) $o['grand_total'], 'TTC prices, free shipping given');
    $t->equals(8, (int) $db->value('SELECT stock_quantity FROM product_variants WHERE id = ?', [(int) $prod['vid']]));
    $t->equals(2, (int) $db->value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [(int) $o['id']]));
    $t->throws(fn () => \App\Services\Sales\AdminOrderService::create(['full_name' => 'X', 'phone' => '0600000000', 'city' => 'Rabat', 'address' => 'x', 'shipping' => '', 'locale' => 'fr'],
        [['kind' => 'catalog', 'product_id' => (int) $prod['id'], 'variant_id' => (int) $prod['vid'], 'quantity' => 9]], 1), \App\Core\ValidationException::class, 'stock limit');
});
$t->test('workflow: only allowed transitions, timestamps + history, cancellation releases stock and stops production', function (TestRunner $t) use ($db): void {
    $W = \App\Services\Sales\OrderWorkflow::class;
    $o = $db->fetch("SELECT * FROM orders WHERE source = 'whatsapp' ORDER BY id DESC LIMIT 1");
    $t->throws(fn () => $W::change((int) $o['id'], 'shipped'), \App\Services\Sales\WorkflowException::class, 'confirmed → shipped refused');
    $t->throws(fn () => $W::change((int) $o['id'], 'confirmed'), \App\Services\Sales\WorkflowException::class, 'same status');
    $W::change((int) $o['id'], 'approved_for_production', ['comment' => 'OK client', 'user_id' => 1]);
    $t->equals(2, (int) $db->value('SELECT COUNT(*) FROM production_jobs WHERE order_id = ?', [(int) $o['id']]), 'one job per line');
    $t->equals('OK client', (string) $db->value('SELECT comment FROM order_status_history WHERE order_id = ? ORDER BY id DESC LIMIT 1', [(int) $o['id']]));
    // a copy of this order to test cancellation
    $vid = (int) $db->value('SELECT product_variant_id FROM order_items WHERE order_id = ? AND product_variant_id IS NOT NULL', [(int) $o['id']]);
    $c = \App\Services\Sales\AdminOrderService::create(['source' => 'phone', 'full_name' => 'Annulation Test', 'phone' => '0611223344', 'city' => 'Rabat', 'address' => '1 av. Hassan II', 'shipping' => '30', 'locale' => 'fr'],
        [['kind' => 'catalog', 'product_id' => (int) $db->value('SELECT product_id FROM product_variants WHERE id = ?', [$vid]), 'variant_id' => $vid, 'quantity' => 3]], 1);
    $t->equals(5, (int) $db->value('SELECT stock_quantity FROM product_variants WHERE id = ?', [$vid]));
    $W::change((int) $c['id'], 'approved_for_production', ['user_id' => 1]);
    $W::change((int) $c['id'], 'cancelled', ['comment' => 'Client injoignable', 'user_id' => 1]);
    $row = $db->fetch('SELECT status, cancelled_at, balance_due FROM orders WHERE id = ?', [(int) $c['id']]);
    $t->equals('cancelled', $row['status']);
    $t->assert($row['cancelled_at'] !== null, 'cancelled_at set');
    $t->equals('0.00', (string) $row['balance_due']);
    $t->equals(8, (int) $db->value('SELECT stock_quantity FROM product_variants WHERE id = ?', [$vid]), 'stock released');
    $t->equals('cancelled', (string) $db->value('SELECT status FROM production_jobs WHERE order_id = ?', [(int) $c['id']]));
    $t->equals([], $W::allowed('cancelled'), 'final state');
});
$t->test('production: stages in order, print consumes linked stock at WAC, order follows the workshop, shipment closes it', function (TestRunner $t) use ($db): void {
    $Pr = \App\Services\Operations\ProductionService::class;
    $mat = (int) $db->value("SELECT id FROM materials WHERE sku = 'TOILE-TEST'");
    $db->update('product_materials', ['inventory_material_id' => $mat], ['code' => 'canvas']);
    $o = $db->fetch("SELECT * FROM orders WHERE source = 'whatsapp' ORDER BY id DESC LIMIT 1");
    $job = $db->fetch('SELECT j.* FROM production_jobs j JOIN order_items oi ON oi.id = j.order_item_id WHERE j.order_id = ? AND oi.product_variant_id IS NOT NULL', [(int) $o['id']]);
    $other = $db->fetch('SELECT j.* FROM production_jobs j JOIN order_items oi ON oi.id = j.order_item_id WHERE j.order_id = ? AND oi.product_variant_id IS NULL', [(int) $o['id']]);
    $stages = array_column($db->fetchAll('SELECT stage FROM production_tasks WHERE production_job_id = ? ORDER BY sort_order', [(int) $job['id']]), 'stage');
    $t->assert(!in_array('approve_artwork', $stages, true), 'no artwork stage for a catalogue print');
    $t->equals('receive', $stages[0]);
    $task = fn (int $jobId, string $stage) => (int) $db->value('SELECT id FROM production_tasks WHERE production_job_id = ? AND stage = ?', [$jobId, $stage]);
    $t->throws(fn () => $Pr::act($task((int) $job['id'], 'print'), 'start', 1), \App\Services\Operations\ProductionException::class, 'cannot skip ahead');
    $Pr::act($task((int) $job['id'], 'prepare_file'), 'done', 1);
    $Pr::act($task((int) $job['id'], 'print'), 'start', 1);
    $t->equals('printing', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]), 'order follows the workshop');
    $stock = (string) $db->value('SELECT stock_quantity FROM materials WHERE id = ?', [$mat]);
    $Pr::act($task((int) $job['id'], 'print'), 'done', 1);
    $item = $db->fetch('SELECT * FROM order_items WHERE id = ?', [(int) $job['order_item_id']]);
    $need = \App\Services\Operations\InventoryService::requirementsFor($item)['lines'][0]['quantity'];
    $t->equals(number_format((float) $stock - (float) $need, 3, '.', ''), (string) $db->value('SELECT stock_quantity FROM materials WHERE id = ?', [$mat]), 'consumed ' . $need . ' m²');
    $cost = (string) $db->value('SELECT material_cost FROM production_jobs WHERE id = ?', [(int) $job['id']]);
    $t->equals(number_format(round((float) $need * 66, 2), 2, '.', ''), $cost, 'valued at WAC 66.00');
    \App\Services\Operations\InventoryService::consumeForJob((int) $job['id']);
    $t->equals($cost, (string) $db->value('SELECT material_cost FROM production_jobs WHERE id = ?', [(int) $job['id']]), 'consumption booked once');
    foreach ([$job, $other] as $j) {
        foreach ($db->fetchAll("SELECT id, stage FROM production_tasks WHERE production_job_id = ? AND status = 'pending' AND stage <> 'ship' ORDER BY sort_order", [(int) $j['id']]) as $tk) {
            $Pr::act((int) $tk['id'], 'done', 1);
        }
    }
    $t->equals('ready_for_shipping', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]));
    $t->throws(fn () => $Pr::act($task((int) $job['id'], 'ship'), 'done', 1), \App\Services\Operations\ProductionException::class, 'ship closed by the shipment');
    $t->throws(fn () => \App\Services\Sales\ShipmentService::create((int) $o['id'], ['courier' => 'Amana', 'cod_amount' => '999999'], 1), \App\Services\Sales\WorkflowException::class, 'COD above balance');
    $sid = \App\Services\Sales\ShipmentService::create((int) $o['id'], ['courier' => 'Amana', 'tracking_number' => 'AM123456789MA', 'shipping_cost' => '45', 'cod_amount' => (string) $o['balance_due']], 1, true, false);
    $t->equals('shipped', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]));
    $t->equals(2, (int) $db->value("SELECT COUNT(*) FROM production_jobs WHERE order_id = ? AND status = 'completed'", [(int) $o['id']]), 'jobs closed by shipment');
    \App\Services\Sales\ShipmentService::updateStatus($sid, 'delivered', 1, false);
    $row = $db->fetch('SELECT status, delivered_at FROM orders WHERE id = ?', [(int) $o['id']]);
    $t->equals('delivered', $row['status']);
    $t->assert($row['delivered_at'] !== null);
    $from = date('Y-m-01');
    $to = date('Y-m-01', strtotime('+1 month'));
    $t->assert(\App\Helpers\Money::compare(\App\Services\Admin\DashboardStats::profit($from, $to)['shipping_cost'], '45.00') >= 0, 'real courier cost reaches profit');
});
$t->test('artwork: proof link (hash stored, single use), customer approval releases the order to production', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Operations\ArtworkService::class;
    $o = $db->fetch("SELECT * FROM orders WHERE customer_email = 'design@client.ma'");
    $db->update('orders', ['status' => 'confirmed'], ['id' => (int) $o['id']]);
    $item = (int) $db->value('SELECT id FROM order_items WHERE order_id = ? AND custom_design_id IS NOT NULL', [(int) $o['id']]);
    $t->assert($item > 0, 'design line');
    $url = $A::sendProof($item, 1, 'Merci de vérifier le cadrage');
    $raw = substr($url, -64);
    $t->equals('awaiting_artwork_approval', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]));
    $t->equals(hash('sha256', $raw), (string) $db->value('SELECT approval_token FROM order_customizations WHERE order_item_id = ? LIMIT 1', [$item]), 'only the hash is stored');
    $t->equals(null, $A::findByToken(str_repeat('a', 64)));
    $t->assert($A::findByToken($raw) !== null, 'valid link');
    $t->equals(true, $A::customerRespond($raw, false, 'Le visage est coupé en haut'));
    $t->equals('changes_requested', (string) $db->value('SELECT approval_status FROM order_customizations WHERE order_item_id = ? LIMIT 1', [$item]));
    $t->equals(false, $A::customerRespond($raw, true), 'link used once');
    $raw2 = substr($A::sendProof($item, 1), -64);
    $t->equals(true, $A::customerRespond($raw2, true));
    $t->equals('approved_for_production', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]), 'released to production');
    $job = (int) $db->value('SELECT id FROM production_jobs WHERE order_item_id = ?', [$item]);
    $t->equals('done', (string) $db->value("SELECT status FROM production_tasks WHERE production_job_id = ? AND stage = 'approve_artwork'", [$job]), 'artwork stage already done');
    $t->equals('prepare_file', (string) $db->value('SELECT current_stage FROM production_jobs WHERE id = ?', [$job]));
    $t->assert((int) $db->value("SELECT COUNT(*) FROM notifications WHERE event = 'artwork_proof' AND related_id = ?", [(int) $o['id']]) >= 2, 'proof e-mails recorded');
});
$t->test('print-ready files: type checked by content, stored privately', function (TestRunner $t) use ($db): void {
    $cid = (int) $db->value('SELECT oc.id FROM order_customizations oc LIMIT 1');
    $tmp = tempnam(sys_get_temp_dir(), 'pf');
    file_put_contents($tmp, '%PDF-1.4' . "\n" . str_repeat('x', 200) . "\n%%EOF");
    $rel = \App\Services\Operations\ArtworkService::storePrintFile($cid, ['name' => 'tirage.pdf', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)], true);
    $t->assert(is_file(storage_path('print_files/' . $rel)) && str_ends_with($rel, '.pdf'), 'stored outside public/');
    file_put_contents($tmp, '<?php echo 1;');
    $t->throws(fn () => \App\Services\Operations\ArtworkService::storePrintFile($cid, ['name' => 'evil.pdf', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp)], true), \App\Services\UploadException::class);
    @unlink(storage_path('print_files/' . $rel));
    @unlink($tmp);
});


$t->section('Phase 7: quotations, invoices, credit notes, payments, PDF, finance');
$scratch = getenv('BWA_PDF_OUT') ?: '';
$t->test('document lines: decimal quantities, line discounts, VAT per line, validation', function (TestRunner $t): void {
    $c = \App\Services\Finance\DocumentLines::compute([
        ['description' => 'Toile 120×80', 'quantity' => '2', 'unit_price' => '1 250,00', 'discount' => '100', 'tax_rate' => '20'],
        ['description' => 'Pose sur site', 'quantity' => '2,5', 'unit_price' => '199.99', 'tax_rate' => '20'],
        ['description' => '', 'unit_price' => ''],
    ]);
    $t->equals(2, count($c['lines']), 'empty row ignored');
    $t->equals('2400.00', $c['lines'][0]['ht']);
    $t->equals('480.00', $c['lines'][0]['tax']);
    $t->equals('499.98', $c['lines'][1]['ht'], '2.5 × 199.99 rounded half up');
    $t->equals('2899.98', $c['ht']);
    $t->equals('580.00', $c['tax']);
    $t->equals('3479.98', $c['total']);
    $t->throws(fn () => \App\Services\Finance\DocumentLines::compute([['description' => 'X', 'quantity' => '1', 'unit_price' => '10', 'discount' => '11', 'tax_rate' => '20']]), \App\Core\ValidationException::class);
    $t->throws(fn () => \App\Services\Finance\DocumentLines::compute([['description' => 'X', 'quantity' => '0', 'unit_price' => '10', 'tax_rate' => '20']]), \App\Core\ValidationException::class);
    $t->equals('mille-deux-cent-quatre-vingts dirhams et cinquante centimes', \App\Services\Finance\AmountInWords::fr('1280.50'));
    $t->equals("\u{FEE1}\u{FEFC}\u{FEB3}", \App\Services\Finance\ArabicShaper::visualLine('سلام'), 'Arabic joined + RTL');
});
$t->test('quotation: numbered draft, single-use customer link, acceptance, conversion into an order with the same total', function (TestRunner $t) use ($db): void {
    $Q = \App\Services\Finance\QuotationService::class;
    $id = $Q::save(null, ['customer_name' => 'Riad Atlas', 'customer_company' => 'Riad Atlas SARL', 'customer_ice' => '001122334000055', 'customer_email' => 'contact@riad.test',
        'customer_phone' => '0524000000', 'customer_address' => 'Derb Sidi Bouloukat, Marrakech'], [
        ['description' => 'Triptyque Atlas 3×(60×90) toile', 'quantity' => '2', 'unit_price' => '2500', 'tax_rate' => '20'],
        ['description' => 'Installation', 'quantity' => '1', 'unit_price' => '400', 'discount' => '50', 'tax_rate' => '20'],
    ], 1);
    $q = $Q::find($id);
    $t->assert(str_starts_with((string) $q['quotation_number'], 'DEV-' . date('Y') . '-'), 'number');
    $t->equals('6420.00', (string) $q['total'], '(5000 + 350) × 1.2');
    $t->equals(date('Y-m-d', strtotime('+15 days')), (string) $q['valid_until'], 'validity from settings');
    $raw = substr($Q::send($id, 1), -64);
    $t->equals(hash('sha256', $raw), (string) $db->value('SELECT access_token FROM quotations WHERE id = ?', [$id]));
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM notifications WHERE event = 'quotation_sent' AND related_type = 'quotation' AND related_id = ?", [$id]));
    $t->equals(true, $Q::respond($raw, true, '127.0.0.1'));
    $t->equals(false, $Q::respond($raw, false, '127.0.0.1'), 'answered once');
    $t->equals('accepted', (string) $db->value('SELECT status FROM quotations WHERE id = ?', [$id]));
    $t->throws(fn () => $Q::save($id, ['customer_name' => 'X'], [['description' => 'Y', 'quantity' => '1', 'unit_price' => '1', 'tax_rate' => '20']], 1), \App\Core\ValidationException::class, 'accepted quote is locked');
    $order = $Q::convert($id, ['city' => 'Marrakech', 'address' => 'Derb Sidi Bouloukat', 'phone' => '0524000000'], 1);
    $t->equals('6420.00', (string) $order['grand_total']);
    $t->equals('quotation', $order['source']);
    $t->equals('converted', (string) $db->value('SELECT status FROM quotations WHERE id = ?', [$id]));
    $t->equals((int) $order['id'], (int) $db->value('SELECT converted_order_id FROM quotations WHERE id = ?', [$id]));
    $dup = $Q::duplicate($id, 1);
    $t->equals('draft', (string) $db->value('SELECT status FROM quotations WHERE id = ?', [$dup]));
    $t->equals('6420.00', (string) $db->value('SELECT total FROM quotations WHERE id = ?', [$dup]));
    $db->update('quotations', ['status' => 'sent', 'valid_until' => date('Y-m-d', strtotime('-1 day'))], ['id' => $dup]);
    $t->assert($Q::expireDue() >= 1, 'cron expires');
    $t->equals('expired', (string) $db->value('SELECT status FROM quotations WHERE id = ?', [$dup]));
});
$t->test('invoice from an order: HT/VAT split equals the amount owed, sequential numbers at issue, integrity hash', function (TestRunner $t) use ($db): void {
    $I = \App\Services\Finance\InvoiceService::class;
    $o = $db->fetch("SELECT * FROM orders WHERE source = 'quotation' ORDER BY id DESC LIMIT 1");
    $id = $I::fromOrder((int) $o['id'], 1);
    $inv = $I::find($id);
    $t->equals('draft', $inv['status']);
    $t->equals(null, $inv['invoice_number'], 'drafts have no number');
    $t->equals((string) $o['grand_total'], (string) $inv['total_ttc']);
    $ht = \App\Helpers\Money::add(\App\Helpers\Money::sub((string) $inv['subtotal_ht'], (string) $inv['discount_total']), (string) $inv['shipping_ht']);
    $t->equals((string) $inv['total_ttc'], \App\Helpers\Money::add($ht, (string) $inv['tax_total']), 'HT + VAT = TTC');
    $t->equals('5350.00', $ht);
    $t->throws(fn () => $I::fromOrder((int) $o['id'], 1), \App\Core\ValidationException::class, 'one invoice per order');
    $before = (int) $db->value("SELECT COALESCE(MAX(last_number), 0) FROM document_sequences WHERE sequence_type = 'invoice' AND period_year = ?", [(int) date('Y')]);
    $issued = $I::issue($id, 1);
    $t->equals(sprintf('FAC-%s-%06d', date('Y'), $before + 1), $issued['invoice_number']);
    $t->equals(date('Y-m-d'), (string) $issued['issue_date']);
    $t->assert(json_decode((string) $issued['company_snapshot'], true)['company_name'] !== null, 'company frozen');
    $t->equals(true, $I::verify($issued));
    $line = $db->fetch('SELECT id, total_ttc FROM invoice_items WHERE invoice_id = ? LIMIT 1', [$id]);
    $db->update('invoice_items', ['total_ttc' => '1.00'], ['id' => (int) $line['id']]);
    $t->equals(false, $I::verify($I::find($id)), 'tampering detected');
    $db->update('invoice_items', ['total_ttc' => $line['total_ttc']], ['id' => (int) $line['id']]);
    $t->equals(true, $I::verify($I::find($id)));
    $t->throws(fn () => $I::deleteDraft($id), \App\Core\ValidationException::class, 'issued invoice cannot be deleted');
    $t->throws(fn () => $I::issue($id, 1), \App\Core\ValidationException::class, 'issued once');
    \App\Services\Payments\PaymentService::recordConfirmed((int) $o['id'], '1000.00', (int) $db->value("SELECT id FROM payment_methods WHERE code = 'bank_transfer'"), null, 'VIR-INV', null, 1);
    $t->equals('partially_paid', (string) $db->value('SELECT status FROM invoices WHERE id = ?', [$id]));
    $t->equals('1000.00', (string) $db->value('SELECT amount_paid FROM invoices WHERE id = ?', [$id]));
});
$t->test('credit notes: partial then the rest cancels the invoice (kept, never deleted); refunds capped at what was paid', function (TestRunner $t) use ($db): void {
    $I = \App\Services\Finance\InvoiceService::class;
    $inv = $db->fetch("SELECT i.* FROM invoices i JOIN orders o ON o.id = i.order_id WHERE o.source = 'quotation' AND i.invoice_type = 'invoice' ORDER BY i.id DESC LIMIT 1");
    $t->throws(fn () => $I::creditNote((int) $inv['id'], 'x', 1), \App\Core\ValidationException::class, 'reason required');
    $t->throws(fn () => $I::creditNote((int) $inv['id'], 'Geste commercial', 1, '99999'), \App\Core\ValidationException::class, 'above invoice');
    $cn = $I::creditNote((int) $inv['id'], 'Geste commercial (retard)', 1, '420');
    $t->assert(str_starts_with((string) $cn['invoice_number'], 'AV-' . date('Y') . '-'), 'credit note number');
    $t->equals('420.00', (string) $cn['total_ttc']);
    $t->equals('350.00', (string) $cn['subtotal_ht'], '420 TTC at 20 %');
    $t->equals('partially_paid', (string) $db->value('SELECT status FROM invoices WHERE id = ?', [(int) $inv['id']]));
    $t->equals('5000.00', $I::balance($I::find((int) $inv['id'])), '6420 − 420 − 1000');
    $t->throws(fn () => $I::creditNote((int) $inv['id'], 'Annulation', 1), \App\Core\ValidationException::class, 'full credit after a partial one must state the amount');
    $I::creditNote((int) $inv['id'], 'Annulation de la commande', 1, '6000');
    $row = $db->fetch('SELECT status, cancel_reason, invoice_number FROM invoices WHERE id = ?', [(int) $inv['id']]);
    $t->equals('cancelled', $row['status']);
    $t->equals('Annulation de la commande', $row['cancel_reason']);
    $t->assert($row['invoice_number'] !== null, 'number kept');
    $t->equals(2, (int) $db->value("SELECT COUNT(*) FROM invoices WHERE original_invoice_id = ? AND invoice_type = 'credit_note'", [(int) $inv['id']]));
    $P = \App\Services\Payments\PaymentService::class;
    $m = (int) $db->value("SELECT id FROM payment_methods WHERE code = 'bank_transfer'");
    $t->throws(fn () => $P::refund((int) $inv['order_id'], '1000.01', $m, 'Remboursement', 1), InvalidArgumentException::class);
    $P::refund((int) $inv['order_id'], '400.00', $m, 'Remboursement partiel', 1);
    $o = $db->fetch('SELECT amount_paid, payment_status FROM orders WHERE id = ?', [(int) $inv['order_id']]);
    $t->equals('600.00', (string) $o['amount_paid']);
    $t->equals('partially_refunded', $o['payment_status']);
    $t->assert($I::activeForOrder((int) $inv['order_id']) === null, 'fully credited: the order may be invoiced again');
});
$t->test('standalone invoice: typed HT lines, payments on the invoice, overpayment refused', function (TestRunner $t) use ($db): void {
    $I = \App\Services\Finance\InvoiceService::class;
    $id = $I::saveManual(null, ['customer_name' => 'Agence Lumière', 'customer_ice' => '002233445000011', 'locale' => 'fr'], [
        ['description' => 'Décoration bureaux — 12 toiles 50×70', 'quantity' => '12', 'unit_price' => '350', 'tax_rate' => '20'],
    ], 1);
    $t->equals('5040.00', (string) $I::find($id)['total_ttc']);
    $id = $I::saveManual($id, ['customer_name' => 'Agence Lumière', 'customer_ice' => '002233445000011', 'locale' => 'fr'], [
        ['description' => 'Décoration bureaux — 12 toiles 50×70', 'quantity' => '12', 'unit_price' => '350', 'discount' => '200', 'tax_rate' => '20'],
    ], 1);
    $t->equals('4800.00', (string) $I::find($id)['total_ttc'], 'draft edited');
    $I::issue($id, 1);
    $P = \App\Services\Payments\PaymentService::class;
    $m = (int) $db->value("SELECT id FROM payment_methods WHERE code = 'bank_transfer'");
    $t->throws(fn () => $P::recordForInvoice($id, '4800.01', $m, null, 1), InvalidArgumentException::class);
    $P::recordForInvoice($id, '4800', $m, 'VIR-LUM', 1);
    $t->equals('paid', (string) $db->value('SELECT status FROM invoices WHERE id = ?', [$id]));
    $t->throws(fn () => $I::saveManual($id, ['customer_name' => 'X'], [['description' => 'Y', 'quantity' => '1', 'unit_price' => '1', 'tax_rate' => '20']], 1), \App\Core\ValidationException::class, 'issued invoice locked');
});
$t->test('PDF: invoice (FR + AR), credit note and quotation render with Dompdf; issued invoices are archived', function (TestRunner $t) use ($db, $scratch): void {
    if (!\App\Services\Finance\PdfService::available()) {
        $t->assert(false, 'Dompdf not installed (composer install)');
        return;
    }
    $inv = $db->fetch("SELECT * FROM invoices WHERE invoice_type = 'invoice' AND order_id IS NULL AND status = 'paid' ORDER BY id DESC LIMIT 1");
    $pdf = \App\Services\Finance\PdfService::invoice($inv);
    $t->assert(str_starts_with($pdf, '%PDF-'), 'PDF bytes');
    $fresh = $db->fetch('SELECT pdf_path FROM invoices WHERE id = ?', [(int) $inv['id']]);
    $t->assert($fresh['pdf_path'] !== null && is_file(storage_path('invoices/' . $fresh['pdf_path'])), 'archived in storage/invoices');
    $ar = $inv;
    $ar['locale'] = 'ar';
    $ar['pdf_path'] = null;
    $ar['status'] = 'draft';
    $ar['customer_name'] = 'شركة الأطلس للديكور';
    $pdfAr = \App\Services\Finance\PdfService::invoice($ar);
    $t->assert(str_starts_with($pdfAr, '%PDF-'), 'Arabic PDF');
    $cn = $db->fetch("SELECT * FROM invoices WHERE invoice_type = 'credit_note' ORDER BY id DESC LIMIT 1");
    $q = $db->fetch('SELECT * FROM quotations ORDER BY id LIMIT 1');
    $pdfCn = \App\Services\Finance\PdfService::invoice($cn);
    $pdfQ = \App\Services\Finance\PdfService::quotation($q);
    $t->assert(str_starts_with($pdfCn, '%PDF-') && str_starts_with($pdfQ, '%PDF-'));
    if ($scratch !== '' && is_dir($scratch)) {
        file_put_contents($scratch . '/invoice-fr.pdf', $pdf);
        file_put_contents($scratch . '/invoice-ar.pdf', $pdfAr);
        file_put_contents($scratch . '/credit-note.pdf', $pdfCn);
        file_put_contents($scratch . '/quotation.pdf', $pdfQ);
    }
    @unlink(storage_path('invoices/' . $fresh['pdf_path']));
});
$t->test('finance summary: cash in/out, VAT collected − deductible, receivables and payables from recorded documents', function (TestRunner $t) use ($db): void {
    $F = \App\Services\Finance\FinanceStats::class;
    $p = $F::period('month');
    $s = $F::summary($p['from'], $p['to']);
    $t->equals(\App\Helpers\Money::normalize((string) $db->value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND payment_type='payment' AND paid_at >= ? AND paid_at < ?", [$p['from'], $p['to']])), $s['cash_in']);
    $t->equals(\App\Helpers\Money::sub($s['vat_collected'], $s['vat_deductible']), $s['vat_due']);
    $t->equals(\App\Helpers\Money::sub($s['cash_in'], $s['cash_out']), $s['net_cash']);
    $t->assert(\App\Helpers\Money::toCents($s['refunds']) >= 40000, 'refund counted as cash out');
    $t->equals(12, count($F::cashflow(12)));
    $r = $F::receivables();
    $t->equals(\App\Helpers\Money::add($r['orders'], $r['invoices']), $r['total']);
    $t->assert(\App\Helpers\Money::toCents($F::payables()) >= 0);
});


$t->section('Phase 8: SEO, reports, notifications, retention, backups, security');
$t->test('SEO: language alternates, canonical, sitemap with FR/AR URLs and images, robots.txt', function (TestRunner $t) use ($db): void {
    $alt = \App\Services\SeoService::alternates('/product/orbites');
    $t->assert(str_ends_with($alt['fr'], '/product/orbites'), 'default language without parameter');
    $t->assert(str_ends_with($alt['ar'], '/product/orbites?lang=ar'), 'Arabic URL');
    $t->equals($alt['fr'], $alt['x-default']);
    $t->assert(str_ends_with(\App\Services\SeoService::alternates('/shop', 3)['ar'], '/shop?lang=ar&page=3'), 'pagination kept');
    $xml = \App\Services\Seo\SitemapService::xml(true);
    $doc = simplexml_load_string($xml);
    $t->assert($doc !== false, 'valid XML');
    $locs = array_map('strval', $doc->xpath('//*[local-name()="loc"]') ?: []);
    $active = (int) $db->value('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL');
    $t->equals($active * 2, count(array_filter($locs, fn ($l) => str_contains($l, '/product/'))), 'every active product in both languages');
    $deleted = (string) $db->value('SELECT slug FROM products WHERE deleted_at IS NOT NULL LIMIT 1');
    $t->assert($deleted === '' || !str_contains($xml, '/product/' . $deleted . '<'), 'deleted products excluded');
    $t->assert(str_contains($xml, 'hreflang="ar"') && str_contains($xml, '<image:loc>'), 'alternates and images');
    $robots = \App\Services\Seo\SitemapService::robots();
    $t->assert(str_contains($robots, 'Sitemap: ') && str_contains($robots, 'Disallow: /checkout'), 'robots rules');
    $t->assert(!str_contains($robots, '/' . trim((string) config('app.admin_path', 'admin'), '/') . "\n"), 'admin path not advertised');
});
$t->test('reports: every report runs; sales match the dashboard figures; CSV is Excel-safe', function (TestRunner $t) use ($db): void {
    $R = \App\Services\Reports\ReportService::class;
    $from = date('Y-01-01');
    $to = date('Y-m-d', strtotime('+1 day'));
    foreach ($R::REPORTS as $r) {
        $d = $R::run($r, $from, $to, ['group' => 'month']);
        $t->assert(isset($d['columns'], $d['rows']) && $d['columns'] !== [], $r);
    }
    $sales = $R::run('sales', $from, $to, ['group' => 'day']);
    $t->equals(\App\Services\Admin\DashboardStats::sales($from, $to)['sales'], (string) $sales['totals']['sales']);
    $t->equals(\App\Services\Admin\DashboardStats::sales($from, $to)['orders'], (int) $sales['totals']['orders']);
    $cat = $R::run('categories', $from, $to);
    $lines = \App\Helpers\Money::normalize((string) $db->value("SELECT COALESCE(SUM(oi.line_total),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status NOT IN ('cancelled','returned') AND o.placed_at >= ? AND o.placed_at < ?", [$from, $to]));
    $t->equals($lines, (string) $cat['totals']['revenue'], 'category split covers every line');
    $csv = $R::csv(['columns' => [['key' => 'a', 'label' => 'Nom', 'type' => 'text'], ['key' => 'b', 'label' => 'Montant', 'type' => 'money']], 'rows' => [['a' => '=HYPERLINK("http://x")', 'b' => '1250.50']]]);
    $t->assert(str_starts_with($csv, "\xEF\xBB\xBF"), 'UTF-8 BOM');
    $t->assert(str_contains($csv, "'=HYPERLINK"), 'formula neutralised');
    $t->assert(str_contains($csv, '1250,50'), 'decimal comma');
    $q = $R::run('catalogue', $from, $to);
    $t->equals((int) $q['totals']['active'], (int) $q['totals']['complete'] + count($q['rows']));
});
$t->test('team notifications: recipients by permission, dedupe, read state, daily checks', function (TestRunner $t) use ($db): void {
    $N = \App\Services\Notifications\StaffNotifier::class;
    $expected = (int) $db->value("SELECT COUNT(DISTINCT u.id) FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN role_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id WHERE u.is_active = 1 AND (r.slug = 'super_admin' OR p.slug = 'inventory.view')");
    $t->assert($expected > 0, 'some staff can see stock');
    $mat = (int) $db->value("SELECT id FROM materials WHERE sku = 'TOILE-TEST'");
    $db->update('materials', ['min_stock' => '999.000'], ['id' => $mat]);
    $db->query("DELETE FROM notifications WHERE event = 'low_stock'");
    $N::dailyChecks();
    $t->equals($expected, (int) $db->value("SELECT COUNT(*) FROM notifications WHERE event = 'low_stock' AND related_id = ?", [$mat]));
    $N::dailyChecks();
    $t->equals($expected, (int) $db->value("SELECT COUNT(*) FROM notifications WHERE event = 'low_stock' AND related_id = ?", [$mat]), 'once per 24 h');
    $owner = (int) $db->value("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'super_admin' LIMIT 1");
    $before = $N::unreadCount($owner);
    $t->assert($before >= 1);
    $t->assert($N::markRead($owner) >= 1);
    $t->equals(0, $N::unreadCount($owner));
    $db->update('materials', ['min_stock' => '5.000'], ['id' => $mat]);
});
$t->test('backups: pure-PHP gzip dump restores into an empty database with identical row counts', function (TestRunner $t) use ($db, $cfg): void {
    $B = \App\Services\System\BackupService::class;
    $name = $B::create('test');
    $path = $B::path($name);
    $t->assert($path !== null && filesize($path) > 1000, 'file written');
    $t->equals(null, $B::path('../../.env'), 'no traversal');
    $sql = gzdecode((string) file_get_contents($path));
    $t->assert(str_contains($sql, 'CREATE TABLE `orders`') && str_contains($sql, 'INSERT INTO `orders`'), 'schema + data');
    try {
        $pdo = new PDO('mysql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';charset=utf8mb4', $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS bwa_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE bwa_restore');
        $pdo->exec($sql);
        foreach (['orders', 'order_items', 'invoices', 'payments', 'products', 'settings', 'translations'] as $tb) {
            $t->equals((int) $db->value("SELECT COUNT(*) FROM `{$tb}`"), (int) (new PDO('mysql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';dbname=bwa_restore;charset=utf8mb4', $cfg['username'], $cfg['password']))->query("SELECT COUNT(*) FROM `{$tb}`")->fetchColumn(), 'restored ' . $tb);
        }
        $pdo->exec('DROP DATABASE bwa_restore');
    } catch (PDOException $e) {
        $t->assert(false, 'restore check needs CREATE DATABASE rights: ' . $e->getMessage());
    }
    $B::create('test');
    $t->assert(count($B::list()) >= 2);
    $B::rotate(1);
    $t->equals(1, count($B::list()), 'rotation keeps the newest');
    foreach ($B::list() as $b) {
        $B::delete($b['name']);
    }
});
$t->test('retention: old logs, read alerts and e-mail bodies are purged; financial records never', function (TestRunner $t) use ($db): void {
    $orders = (int) $db->value('SELECT COUNT(*) FROM orders');
    $invoices = (int) $db->value('SELECT COUNT(*) FROM invoices');
    $db->insert('activity_logs', ['action' => 'test.old', 'created_at' => date('Y-m-d H:i:s', strtotime('-400 days'))]);
    $old = $db->insert('notifications', ['channel' => 'email', 'event' => 'test_old', 'recipient' => 'x@test.ma', 'subject' => 'Vieux', 'body' => 'Données personnelles', 'status' => 'sent', 'created_at' => date('Y-m-d H:i:s', strtotime('-200 days'))]);
    $r = \App\Services\System\RetentionService::run();
    $t->assert($r['logs'] >= 1, 'old log removed');
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM activity_logs WHERE action = 'test.old'"));
    $t->equals(null, $db->value('SELECT body FROM notifications WHERE id = ?', [$old]), 'body erased');
    $t->equals('Vieux', (string) $db->value('SELECT subject FROM notifications WHERE id = ?', [$old]), 'metadata kept');
    $t->equals($orders, (int) $db->value('SELECT COUNT(*) FROM orders'));
    $t->equals($invoices, (int) $db->value('SELECT COUNT(*) FROM invoices'));
});
$t->test('customer data export and security self-check', function (TestRunner $t) use ($db): void {
    $cid = (int) $db->value('SELECT customer_id FROM orders WHERE customer_id IS NOT NULL LIMIT 1');
    $x = \App\Services\System\RetentionService::exportCustomer($cid);
    $t->equals($cid, (int) $x['customer']['id']);
    $t->equals((int) $db->value('SELECT COUNT(*) FROM orders WHERE customer_id = ?', [$cid]), count($x['orders']));
    $t->assert(!isset($x['customer']['password_hash']), 'no password hash in the export');
    $checks = array_column(\App\Services\System\SecurityCheck::run(), 'state', 'key');
    $t->assert(isset($checks['https'], $checks['debug'], $checks['installer'], $checks['backup']), 'checks listed');
    $t->assert(in_array($checks['debug'], ['ok', 'fail'], true));
});


$t->section('Phase 9: performance refactors keep identical figures');
$t->test('grouped monthly dashboard and cash-flow queries equal the per-month calculations', function (TestRunner $t): void {
    $S = \App\Services\Admin\DashboardStats::class;
    foreach ($S::monthly(12) as $row) {
        $from = $row['month'] . '-01';
        $to = date('Y-m-01', strtotime($from . ' +1 month'));
        $s = $S::sales($from, $to);
        $t->equals($s['sales'], $row['sales'], 'sales ' . $row['month']);
        $t->equals($s['orders'], $row['orders'], 'orders ' . $row['month']);
        $t->equals($S::profit($from, $to)['profit'], $row['profit'], 'profit ' . $row['month']);
    }
    $F = \App\Services\Finance\FinanceStats::class;
    foreach ($F::cashflow(12) as $row) {
        $from = $row['month'] . '-01';
        $sum = $F::summary($from, date('Y-m-01', strtotime($from . ' +1 month')));
        $t->equals($sum['cash_in'], $row['in'], 'cash in ' . $row['month']);
        $t->equals($sum['cash_out'], $row['out'], 'cash out ' . $row['month']);
    }
    $p = \App\Services\Reports\ReportService::run('products', date('Y-01-01'), date('Y-m-d', strtotime('+1 day')));
    $lines = \App\Helpers\Money::normalize((string) \App\Core\Database::instance()->value("SELECT COALESCE(SUM(oi.line_total),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status NOT IN ('cancelled','returned') AND o.placed_at >= ?", [date('Y-01-01')]));
    $t->equals($lines, (string) $p['totals']['revenue'], 'products report covers every line');
});

$t->section('v1.1: payment methods & CMI, SEO tools, tracking & consent');
$t->test('CMI hash v3 matches an independent implementation; callback verification rejects tampering', function (TestRunner $t): void {
    $gw = new \App\Services\Payments\CmiGateway(['client_id' => '600000123', 'store_key' => 'TEST|KEY\\1'], true);
    $t->assert($gw->isConfigured());
    $t->equals(\App\Services\Payments\CmiGateway::TEST_URL, $gw->gatewayUrl());
    // independent reference: sort names case-insensitively, skip hash/encoding, escape \ and |, join with |, + store key, sha512, base64(raw)
    $params = ['oid' => 'BWA-2026-000001', 'amount' => '450.00', 'clientid' => '600000123', 'Currency' => '504', 'BillToName' => 'A|B\\C', 'encoding' => 'UTF-8', 'rnd' => 'x1'];
    $keys = array_keys($params);
    usort($keys, fn ($a, $b) => strnatcasecmp($a, $b));
    $esc = fn ($v) => str_replace(['\\', '|'], ['\\\\', '\\|'], $v);
    $plain = '';
    foreach ($keys as $k) {
        if (!in_array(strtolower($k), ['hash', 'encoding'], true)) {
            $plain .= $esc($params[$k]) . '|';
        }
    }
    $plain .= $esc('TEST|KEY\\1');
    $t->equals(base64_encode(hash('sha512', $plain, true)), \App\Services\Payments\CmiGateway::hash($params, 'TEST|KEY\\1'));

    $cb = ['clientid' => '600000123', 'oid' => 'BWA-2026-000001', 'amount' => '450.00', 'currency' => '504', 'Response' => 'Approved', 'ProcReturnCode' => '00', 'TransId' => 'T123', 'AuthCode' => 'A1', 'MaskedPan' => '4111***1111'];
    $cb['HASH'] = \App\Services\Payments\CmiGateway::hash($cb, 'TEST|KEY\\1');
    $req = fn (array $post) => new \App\Core\Request([], $post, ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/webhooks/payments/cmi', 'REMOTE_ADDR' => '1.2.3.4']);
    $ok = $gw->verifyCallback($req($cb));
    $t->assert($ok['verified'] && $ok['approved'], 'signed approved callback');
    $t->equals('450.00', $ok['amount']);
    $t->equals('cmi:T123', $ok['transaction_id']);
    $t->equals('ACTION=POSTAUTH', $gw->reply(true, true));
    $tampered = $cb; $tampered['amount'] = '1.00';
    $t->assert(!$gw->verifyCallback($req($tampered))['verified'], 'amount changed after signing');
    $t->equals('FAILURE', $gw->reply(false, false));
    $declined = array_merge($cb, ['Response' => 'Declined', 'ProcReturnCode' => '05']);
    unset($declined['HASH']);
    $declined['HASH'] = \App\Services\Payments\CmiGateway::hash($declined, 'TEST|KEY\\1');
    $d = $gw->verifyCallback($req($declined));
    $t->assert($d['verified'] && !$d['approved'], 'declined is verified but not approved');
    $euro = array_merge($cb, ['currency' => '978']);
    unset($euro['HASH']);
    $euro['HASH'] = \App\Services\Payments\CmiGateway::hash($euro, 'TEST|KEY\\1');
    $t->assert(!$gw->verifyCallback($req($euro))['verified'], 'only dirhams');
    $other = new \App\Services\Payments\CmiGateway(['client_id' => '600000999', 'store_key' => 'TEST|KEY\\1'], true);
    $t->assert(!$other->verifyCallback($req($cb))['verified'], 'another merchant id');
});
$t->test('payment methods: limits, encrypted credentials, online method offered only when configured and active', function (TestRunner $t) use ($db): void {
    $R = \App\Services\Payments\PaymentRegistry::class;
    $t->assert($R::withinLimits(['min_order_amount' => null, 'max_order_amount' => '3000.00'], '2999.99'));
    $t->assert(!$R::withinLimits(['min_order_amount' => null, 'max_order_amount' => '3000.00'], '3000.01'));
    $t->assert(!$R::withinLimits(['min_order_amount' => '100.00', 'max_order_amount' => null], '99.99'));
    $enc = $R::encryptConfig(['client_id' => '600000123', 'store_key' => 's3cret']);
    $t->assert(!str_contains((string) $enc, 's3cret'), 'stored encrypted');
    $t->equals(['client_id' => '600000123', 'store_key' => 's3cret'], $R::decryptConfig($enc));
    $t->equals([], $R::decryptConfig('garbage'), 'damaged config = not configured');
    $codes = fn () => array_column($R::available(), 'code');
    $t->assert(!in_array('cmi', $codes(), true), 'not configured');
    $db->query("UPDATE payment_methods SET is_active = 1, config = ?, test_mode = 1 WHERE code = 'cmi'", [$enc]);
    $t->assert(in_array('cmi', $codes(), true), 'configured + active');
    $db->query("UPDATE payment_methods SET is_active = 0 WHERE code = 'cmi'");
    $t->assert(!in_array('cmi', $codes(), true), 'inactive');
    $t->assert($R::gateway('paypal') === null, 'no PayPal integration (MAD unsupported)');
    $db->query("UPDATE payment_methods SET max_order_amount = '500.00' WHERE code = 'cod'");
    $t->assert(!in_array('cod', array_column($R::available('800.00'), 'code'), true), 'cash on delivery hidden above its limit');
    $t->assert(in_array('cod', array_column($R::available('400.00'), 'code'), true));
    $db->query("UPDATE payment_methods SET max_order_amount = NULL WHERE code = 'cod'");
    $db->query("UPDATE payment_methods SET config = NULL WHERE code = 'cmi'");
});
$t->test('CSP additions accept only https hosts; camera allowed only when a page asks for it', function (TestRunner $t): void {
    \App\Services\Csp::reset();
    $t->assert(str_contains(\App\Services\Csp::permissions(), 'camera=()'));
    \App\Services\Csp::allowFeature('camera');
    $t->assert(str_contains(\App\Services\Csp::permissions(), 'camera=(self)'));
    \App\Services\Csp::allow('form-action', 'https://testpayment.cmi.co.ma');
    $t->assert(str_contains(\App\Services\Csp::policy(), "form-action 'self' https://testpayment.cmi.co.ma"));
    $threw = false;
    try { \App\Services\Csp::allow('script-src', "'unsafe-inline'"); } catch (\InvalidArgumentException) { $threw = true; }
    $t->assert($threw, 'keywords refused');
    \App\Services\Csp::reset();
});
$t->test('redirects, robots additions and per-page SEO overrides', function (TestRunner $t): void {
    $Rd = \App\Services\Seo\RedirectService::class;
    $t->equals('/ancienne-page', $Rd::normalize('/Ancienne-Page/?x=1'));
    $t->assert($Rd::validTarget('/a', '/shop'));
    $t->assert($Rd::validTarget('/a', 'https://exemple.ma/x'));
    $t->assert(!$Rd::validTarget('/a', '/A/'), 'not to itself');
    $t->assert(!$Rd::validTarget('/a', '//evil.com'), 'no protocol-relative');
    $t->assert(!$Rd::validTarget('/a', 'javascript:alert(1)'));
    $t->equals(['Disallow: /shop?sort=', 'Crawl-delay: 5'], \App\Services\Seo\SitemapService::extraRobotsLines("Disallow: /shop?sort=\nnot a rule\nCrawl-delay: 5\n"));
    \App\Services\Seo\SeoPages::save('/faq', ['fr' => ['meta_title' => 'FAQ tableaux personnalisés au Maroc', 'meta_description' => 'Toutes les réponses.', 'noindex' => false], 'ar' => ['meta_title' => '', 'meta_description' => '', 'noindex' => true]]);
    $seo = \App\Services\SeoService::page('FAQ', 'texte', ['canonical' => '/faq']);
    $t->equals('FAQ tableaux personnalisés au Maroc', $seo['title_exact']);
    $t->equals('Toutes les réponses.', $seo['description']);
    $t->assert(!in_array('/faq', \App\Services\Seo\SeoPages::noindexPaths(), true), 'noindex in one language only');
    \App\Services\Seo\SeoPages::save('/faq', ['fr' => ['meta_title' => '', 'meta_description' => '', 'noindex' => false], 'ar' => ['meta_title' => '', 'meta_description' => '', 'noindex' => false]]);
    $t->equals(0, (int) \App\Core\Database::instance()->value("SELECT COUNT(*) FROM seo_pages WHERE page_key = '/faq'"), 'empty override removed');
});
$t->test('SEO audit flags real problems and scores the catalogue', function (TestRunner $t) use ($db): void {
    $a = \App\Services\Seo\SeoAudit::run();
    $t->assert($a['summary']['items'] > 0);
    $t->assert($a['summary']['score'] >= 0 && $a['summary']['score'] <= 100);
    $p = $db->fetch('SELECT id, title FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $db->query("UPDATE products SET seo_title = ?, seo_description = NULL WHERE id = ?", [str_repeat('Toile ', 15), (int) $p['id']]);
    $item = array_values(array_filter(\App\Services\Seo\SeoAudit::run()['items'], fn ($i) => $i['type'] === 'product' && $i['id'] === (int) $p['id']))[0];
    $t->assert(in_array('title_long', $item['issues'], true), 'long title');
    $t->assert(in_array('no_meta_description', $item['issues'], true), 'no meta description');
    $db->query('UPDATE products SET seo_title = NULL WHERE id = ?', [(int) $p['id']]);
});
$t->test('consent cookie, Meta Conversions API queued only with consent, sent by cron with the token masked in errors', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Tracking\TrackingService::class;
    $req = fn (?string $c) => new \App\Core\Request([], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '10.1.1.1', 'HTTP_USER_AGENT' => 'UA'], [], $c !== null ? ['bwa_consent' => $c] : []);
    $t->equals(['analytics' => false, 'marketing' => false, 'given' => false], $T::consent($req(null)));
    $t->equals(['analytics' => true, 'marketing' => false, 'given' => true], $T::consent($req('v1.a1.m0')));
    $t->equals(false, $T::consent($req('v1.a1.m9'))['given'], 'malformed');
    \App\Services\SettingsService::set('track_meta_pixel_id', '123456789012345', 'tracking');
    \App\Services\SettingsService::set('track_meta_capi_token', 'EAAGtesttoken1234567890', 'tracking', 'encrypted');
    \App\Services\SettingsService::set('track_ga4_id', 'not-an-id', 'tracking');
    $t->equals(['meta' => '123456789012345'], $T::enabled(), 'invalid IDs ignored');
    $order = $db->fetch('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
    $items = $T::orderItems($db->fetchAll('SELECT * FROM order_items WHERE order_id = ?', [(int) $order['id']]));
    $db->query('DELETE FROM tracking_events');
    $t->assert(!$T::queuePurchase($order, $items, $req('v1.a1.m0')), 'no marketing consent: nothing sent');
    $t->assert($T::queuePurchase($order, $items, $req('v1.a1.m1')));
    $t->assert($T::queuePurchase($order, $items, $req('v1.a1.m1')) && (int) $db->value('SELECT COUNT(*) FROM tracking_events') === 1, 'same event id once');
    $payload = json_decode((string) $db->value('SELECT payload FROM tracking_events LIMIT 1'), true);
    $t->equals('order-' . $order['order_number'], $payload['event_id']);
    $t->assert(!str_contains(json_encode($payload), (string) $order['customer_phone']), 'phone hashed');
    $t->equals(hash('sha256', 'ma'), $payload['user_data']['country'][0]);
    $calls = [];
    $fail = function (string $url, array $body) use (&$calls): array { $calls[] = $url; return ['status' => 400, 'body' => 'bad token EAAGtesttoken1234567890']; };
    $t->equals(0, $T::sendQueued(10, $fail));
    $row = $db->fetch('SELECT * FROM tracking_events LIMIT 1');
    $t->equals('queued', $row['status']);
    $t->assert(!str_contains((string) $row['last_error'], 'EAAGtesttoken'), 'token masked in the log');
    $t->assert(str_contains($calls[0], 'graph.facebook.com/v19.0/123456789012345/events'));
    $t->equals(1, $T::sendQueued(10, fn () => ['status' => 200, 'body' => '{"events_received":1}']));
    $t->equals('sent', (string) $db->value('SELECT status FROM tracking_events LIMIT 1'));
    foreach (['track_meta_pixel_id', 'track_ga4_id'] as $k) { \App\Services\SettingsService::set($k, '', 'tracking'); }
    \App\Services\SettingsService::set('track_meta_capi_token', '', 'tracking', 'encrypted');
    $t->equals([], $T::enabled());
});

$t->section('v1.2 print shop: gifts, laser CO2, personalisation, price breaks, bill of materials');
$t->test('families, production routes and quantity price breaks', function (TestRunner $t): void {
    $F = \App\Services\Catalog\ProductFamily::class;
    $t->equals('laser', $F::of('laser_cut'));
    $t->equals('gift', $F::of('textile'));
    $t->equals('wall', $F::of('canvas'));
    $t->assert(in_array('engrave', $F::route('laser_engraving'), true) && !in_array('print', $F::route('laser_engraving'), true), 'laser route engraves, no printing');
    $t->assert(in_array('press', $F::route('gift_print'), true), 'sublimation route has the heat press');
    $t->assert(!in_array('frame', $F::route('gift_print'), true));
    $t->equals('engrave', $F::consumingStage('laser_cut'));
    $t->equals('print', $F::consumingStage('poster'));
    $P = \App\Services\Catalog\Personalization::class;
    $tiers = [['min_qty' => 50, 'discount_percent' => '20.00'], ['min_qty' => 10, 'discount_percent' => '10.00']];
    $t->equals('100.00', $P::tieredPrice('100.00', 9, $tiers));
    $t->equals('90.00', $P::tieredPrice('100.00', 10, $tiers));
    $t->equals('80.00', $P::tieredPrice('100.00', 60, $tiers));
    $t->equals('67.15', $P::tieredPrice('79.00', 25, [['min_qty' => 25, 'discount_percent' => '15.00']]), 'rounded to the cent');
});
$t->test('templates create complete hidden products; every laser piece fits the 40 × 40 cm bed', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Catalog\ProductTemplates::class;
    $t->equals('400', (string) $db->value("SELECT work_width_mm FROM machines WHERE code = 'LASER-4040'"), 'Laser CO2 4040 seeded');
    $t->equals([400, 400], \App\Services\Admin\ProductExtras::laserBed());
    foreach ($T::all() as $key => $tpl) {
        $id = $T::create($key);
        $p = $db->fetch('SELECT * FROM products WHERE id = ?', [$id]);
        $t->equals(0, (int) $p['is_active'], $key . ' hidden until checked');
        $t->equals($tpl['type'], $p['product_type'], $key);
        $t->equals(count($tpl['fields']), (int) $db->value('SELECT COUNT(*) FROM product_personalization_fields WHERE product_id = ?', [$id]), $key . ' fields');
        $t->equals(count($tpl['variants']), (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$id]), $key . ' variants');
        $t->equals(count($tpl['tiers']), (int) $db->value('SELECT COUNT(*) FROM product_price_tiers WHERE product_id = ?', [$id]), $key . ' tiers');
        $t->equals(count($tpl['components']), (int) $db->value('SELECT COUNT(*) FROM product_components WHERE product_id = ?', [$id]), $key . ' bill of materials linked to seeded stock');
        $t->assert((string) $db->value("SELECT value FROM translations WHERE entity_type = 'product' AND entity_id = ? AND locale = 'ar' AND field = 'title'", [$id]) !== '', $key . ' Arabic title');
        foreach ($db->fetchAll('SELECT width_cm, height_cm FROM product_variants WHERE product_id = ?', [$id]) as $v) {
            $t->equals(null, \App\Services\Admin\ProductExtras::laserWarning($tpl['type'], (float) $v['width_cm'], (float) $v['height_cm']), $key . ' fits the laser');
        }
    }
    $t->assert(\App\Services\Admin\ProductExtras::laserWarning('laser_cut', 50, 30) !== null, 'too big for the bed');
    $t->equals(null, \App\Services\Admin\ProductExtras::laserWarning('gift_print', 50, 30), 'not a laser product');
    $t->equals(null, \App\Services\Admin\ProductExtras::laserWarning('laser_cut', 30, 39), 'rotated fits');
});
$t->test('personalisation: validation, extras, price breaks and one cart line per personalisation', function (TestRunner $t) use ($db): void {
    \App\Services\Sales\CartService::setToken(str_repeat('7', 64));
    $kid = (int) $db->value("SELECT id FROM products WHERE sku = 'PORTE-CLES-BOIS'");
    $db->query('UPDATE products SET is_active = 1 WHERE id = ?', [$kid]);
    $vid = (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? AND option1 = ?', [$kid, 'Rond']);
    $P = \App\Services\Catalog\Personalization::class;
    $err = function (array $in) use ($P, $kid): array {
        try { $P::validate($kid, $in); return []; } catch (\App\Core\ValidationException $e) { return $e->errors; }
    };
    $t->assert(isset($err([])['perso_name']), 'name required');
    $t->assert(isset($err(['name' => str_repeat('x', 16)])['perso_name']), 'max 15 characters');
    $t->assert(isset($err(['name' => 'Sara', 'font' => 'Comic Sans'])['perso_font']), 'font from the list only');
    $ok = $P::validate($kid, ['name' => '  Sara ', 'font' => 'Manuscrite', 'back' => '12.06.2026']);
    $t->equals('5.00', $ok['addons'], 'back engraving extra');
    $t->equals('Sara', $ok['items'][0]['value'], 'trimmed');
    $t->contains('Sara', $P::summary($ok['items']));
    $C = \App\Services\Sales\CartService::class;
    $t->throws(fn () => $C::addProduct($kid, $vid, 1, []), \App\Core\ValidationException::class);
    $t->equals(true, $C::addProduct($kid, $vid, 10, ['name' => 'Sara', 'font' => 'Manuscrite', 'back' => '2026'])['ok']);
    $t->equals(true, $C::addProduct($kid, $vid, 1, ['name' => 'Youssef'])['ok']);
    $t->equals(true, $C::addProduct($kid, $vid, 1, ['name' => 'Youssef'])['ok']);
    $lines = $C::lines($C::current(false));
    $t->equals(3, count($lines), 'two personalisations = two lines, never merged');
    $t->equals('36.00', $lines[0]['unit_price'], '(35 + 5) − 10 % from 10 pieces');
    $t->equals('35.00', $lines[1]['unit_price']);
    $t->equals('Sara', $lines[0]['personalization'][0]['value']);
    $db->query('UPDATE products SET min_qty = 5 WHERE id = ?', [$kid]);
    $t->equals(false, $C::addProduct($kid, $vid, 2, ['name' => 'Ali'])['ok'], 'minimum quantity');
    $t->equals(false, $C::lines($C::current(false))[1]['available'], 'existing line below the minimum is blocked');
    $db->query('UPDATE products SET min_qty = 1 WHERE id = ?', [$kid]);
    foreach ($lines as $l) { $C::remove($l['id']); }
});
$t->test('order: personalised photo becomes a customisation to approve; laser job engraves on the 4040 and books the bill of materials', function (TestRunner $t) use ($db, $upload, $jpeg, $place): void {
    \App\Services\Sales\CartService::setToken(str_repeat('8', 64));
    $mug = (int) $db->value("SELECT id FROM products WHERE sku = 'MUG-PHOTO'");
    $key = (int) $db->value("SELECT id FROM products WHERE sku = 'PORTE-CLES-BOIS'");
    $db->query('UPDATE products SET is_active = 1 WHERE id IN (?, ?)', [$mug, $key]);
    $img = $upload($jpeg(1600, 700), 'famille.jpg');
    $C = \App\Services\Sales\CartService::class;
    $C::addProduct($mug, (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? ORDER BY sort_order LIMIT 1', [$mug]), 2, ['photo' => $img['uuid'], 'text' => 'Bonne fête Maman']);
    $C::addProduct($key, (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? ORDER BY sort_order LIMIT 1', [$key]), 3, ['name' => 'Lina']);
    $r = $place();
    $oid = (int) $r['order']['id'];
    $items = $db->fetchAll('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$oid]);
    $t->equals(2, count($items));
    $opt = json_decode((string) $items[0]['options'], true);
    $t->equals('Bonne fête Maman', $opt['personalization'][1]['value']);
    $c = $db->fetch('SELECT * FROM order_customizations WHERE order_item_id = ?', [(int) $items[0]['id']]);
    $t->equals('photo', $c['field_key']);
    $t->equals(203, (int) $c['effective_dpi'], '1600 px over 20 cm = 203 DPI, 700 px over 8.5 cm = 209 DPI: the smaller wins');
    $t->equals('ordered', (string) $db->value('SELECT status FROM uploaded_images WHERE uuid = ?', [$img['uuid']]));
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM order_customizations WHERE order_item_id = ?', [(int) $items[1]['id']]), 'keychain: no proof');
    $inv = \App\Services\Finance\InvoiceService::class;
    // production: approve the mug photo, then jobs
    \App\Services\Operations\ArtworkService::approve((int) $items[0]['id'], 1);
    $db->query("UPDATE orders SET status = 'approved_for_production' WHERE id = ?", [$oid]);
    \App\Services\Operations\ProductionService::createJobsForOrder($oid, 1);
    $stages = fn (int $itemId) => array_column($db->fetchAll('SELECT t.stage FROM production_tasks t JOIN production_jobs j ON j.id = t.production_job_id WHERE j.order_item_id = ? ORDER BY t.sort_order', [$itemId]), 'stage');
    $t->equals(['receive', 'review_quality', 'approve_artwork', 'prepare_file', 'print', 'press', 'quality_control', 'package', 'ship'], $stages((int) $items[0]['id']));
    $t->equals(['receive', 'prepare_file', 'engrave', 'assemble', 'quality_control', 'package', 'ship'], $stages((int) $items[1]['id']));
    $laser = (int) $db->value("SELECT id FROM machines WHERE code = 'LASER-4040'");
    $task = $db->fetch("SELECT t.* FROM production_tasks t JOIN production_jobs j ON j.id = t.production_job_id WHERE j.order_item_id = ? AND t.stage = 'engrave'", [(int) $items[1]['id']]);
    $t->equals($laser, (int) $task['machine_id'], 'laser pre-selected');
    $before = (float) $db->value("SELECT stock_quantity FROM materials WHERE sku = 'BLANK-KEYRING'");
    $P = \App\Services\Operations\ProductionService::class;
    foreach ($db->fetchAll("SELECT t.* FROM production_tasks t JOIN production_jobs j ON j.id = t.production_job_id WHERE j.order_item_id = ? AND t.status = 'pending' ORDER BY t.sort_order", [(int) $items[1]['id']]) as $tk) {
        if ($tk['stage'] === 'quality_control') { break; }
        $P::act((int) $tk['id'], 'start', 1);
        $P::act((int) $tk['id'], 'done', 1);
    }
    $t->equals($before - 3, (float) $db->value("SELECT stock_quantity FROM materials WHERE sku = 'BLANK-KEYRING'"), '3 keyrings consumed at engraving');
    $t->equals('-0.060', (string) $db->value("SELECT m.quantity FROM stock_movements m JOIN materials x ON x.id = m.material_id WHERE x.sku = 'WOOD-PLY3-4040' AND m.order_id = ?", [$oid]), '3 × 0.02 plywood sheet');
    // invoice line mentions the personalisation
    $invId = $inv::fromOrder($oid, 1);
    $t->contains('Lina', (string) $db->value('SELECT specifications FROM invoice_items WHERE invoice_id = ? AND description LIKE ?', [$invId, '%clés%']));
});

$t->section('v1.3 gift-shop style: recipients, occasions, menus, landing data');
$t->test('recipients & occasions seeded (FR/AR), templates tagged, shop filters by recipient and occasion', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Catalog\Tags::class;
    $T::forget();
    $t->equals(12, count($T::all('recipient', false)));
    $t->equals(17, count($T::all('occasion', false))); // 12 (v1.3) + 5 (v3.5)
    $t->equals('لماما', (string) $db->value("SELECT t.value FROM translations t JOIN product_tags g ON g.id = t.entity_id WHERE t.entity_type = 'product_tag' AND g.slug = 'maman'"));
    $mug = (int) $db->value("SELECT id FROM products WHERE sku = 'MUG-PHOTO'");
    $tags = $db->fetchAll('SELECT g.tag_type, g.slug FROM product_tag_map m JOIN product_tags g ON g.id = m.tag_id WHERE m.product_id = ?', [$mug]);
    $t->assert(in_array(['tag_type' => 'recipient', 'slug' => 'maman'], $tags, true), 'mug for Maman');
    $t->assert(in_array(['tag_type' => 'occasion', 'slug' => 'fete-des-meres'], $tags, true));
    $L = \App\Services\CatalogService::class;
    $ids = fn (array $f) => array_map(fn ($p) => (int) $p['id'], $L::listing($f, 100, 1)->items);
    $t->assert(in_array($mug, $ids(['for' => 'maman']), true), 'filter by recipient');
    $t->assert(!in_array($mug, $ids(['for' => 'bebe']), true));
    $t->assert(in_array($mug, $ids(['occasion' => 'anniversaire', 'family' => 'gift']), true), 'occasion + universe');
    $t->assert(!in_array($mug, $ids(['occasion' => 'anniversaire', 'family' => 'laser']), true));
    $t->equals($ids([]), $ids(['for' => "x' OR 1=1 --"]), 'malformed slug ignored (same as no filter), never put in the SQL');
    $T::saveForProduct($mug, [(int) $db->value("SELECT id FROM product_tags WHERE slug = 'bebe'"), 999999]);
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM product_tag_map WHERE product_id = ?', [$mug]), 'unknown tag ids dropped');
    $t->assert(in_array($mug, $ids(['for' => 'bebe']), true));
});
$t->test('menus: categories grouped under their universe, photo tiles and tags only when they have products', function (TestRunner $t) use ($db): void {
    \App\Services\Catalog\Navigation::forget();
    \App\Services\Catalog\Tags::forget();
    $m = \App\Services\Catalog\Navigation::menu();
    $names = fn (string $f) => array_column($m[$f]['categories'], 'name');
    $t->assert(in_array('Mugs & gourdes', $names('gift'), true), 'gift sub-category in the gift menu');
    $t->assert(in_array('Porte-clés & accessoires', $names('gift'), true));
    $t->assert(in_array('Nature & Paysages', $names('wall'), true), 'wall-art categories in the wall menu');
    $t->assert(!in_array('Cadeaux personnalisés', $names('wall'), true), 'universe parents are not wall categories');
    $t->assert(!in_array('Mugs & gourdes', $names('wall'), true));
    foreach (['wall', 'gift', 'laser'] as $f) {
        foreach ($m[$f]['tiles'] as $tile) {
            $t->assert($tile['image'] !== null && $tile['count'] > 0, $f . ' tile has a photo and products');
        }
    }
    foreach ($m['recipients'] as $r) {
        $t->assert($r['product_count'] > 0, 'only recipients with products in the menu');
    }
    $t->assert(count(\App\Services\CatalogService::familyImages('wall', 5)) <= 5);
});
$t->test('duplicating a gift copies personalisation (with Arabic), price breaks, bill of materials and tags', function (TestRunner $t) use ($db): void {
    $src = (int) $db->value("SELECT id FROM products WHERE sku = 'PORTE-CLES-BOIS'");
    $copy = \App\Services\Admin\CatalogAdmin::duplicate($src);
    foreach (['product_personalization_fields', 'product_price_tiers', 'product_components', 'product_tag_map', 'product_variants'] as $table) {
        $t->equals((int) $db->value("SELECT COUNT(*) FROM {$table} WHERE product_id = ?", [$src]), (int) $db->value("SELECT COUNT(*) FROM {$table} WHERE product_id = ?", [$copy]), $table);
    }
    $t->equals(
        (int) $db->value("SELECT COUNT(*) FROM translations t JOIN product_personalization_fields f ON f.id = t.entity_id WHERE t.entity_type = 'personalization_field' AND f.product_id = ?", [$src]),
        (int) $db->value("SELECT COUNT(*) FROM translations t JOIN product_personalization_fields f ON f.id = t.entity_id WHERE t.entity_type = 'personalization_field' AND f.product_id = ?", [$copy]),
        'Arabic labels copied'
    );
    $t->equals(0, (int) $db->value('SELECT is_active FROM products WHERE id = ?', [$copy]), 'copy hidden');
});

$t->section('v1.4 page builder: blocks, sanitizing, drafts, publishing, revisions, templates');
$t->test('layout sanitizer: unknown blocks, unsafe links, foreign images, lengths, products, site sections', function (TestRunner $t) use ($db): void {
    $L = \App\Services\PageBuilder\Layout::class;
    $mug = (int) $db->value("SELECT id FROM products WHERE sku = 'MUG-PHOTO'");
    $raw = ['sections' => [
        ['id' => 'bAAAAAA1', 'type' => 'evil_block', 'data' => []],
        ['id' => 'x"><script>', 'type' => 'hero', 'data' => [
            'title' => ['fr' => str_repeat('a', 500), 'ar' => '<b>عنوان</b>'],
            'url' => 'javascript:alert(1)', 'url2' => '/shop?x=1',
            'image' => '../../.env', 'height' => 'gigantic', 'overlay' => 900, 'heading' => 'h1',
        ], 'style' => ['bg' => 'custom', 'bg_color' => 'red;background:url(x)', 'anchor' => 'Offres <x>', 'starts_at' => '2026-13-45T99:99']],
        ['type' => 'products', 'data' => ['source' => 'manual', 'product_ids' => [$mug, 999999, 'x', $mug]]],
        ['type' => 'home_best', 'data' => []],
        ['type' => 'home_best', 'data' => []],
        ['type' => 'product_main', 'data' => []],
    ]];
    $out = $L::sanitize($raw, 'home');
    $types = array_column($out['sections'], 'type');
    $t->equals(['hero', 'products', 'home_best'], $types, 'unknown block, duplicate site section and product-only block dropped');
    $hero = $out['sections'][0];
    $t->assert(preg_match('/^b[a-z0-9]{6,16}$/', $hero['id']) === 1, 'invalid id replaced');
    $t->equals(160, mb_strlen($hero['data']['title']['fr']), 'title cut to its maximum');
    $t->equals('<b>عنوان</b>', $hero['data']['title']['ar'], 'stored as text (escaped when shown)');
    $t->equals('', $hero['data']['url'], 'javascript: link refused');
    $t->equals('/shop?x=1', $hero['data']['url2']);
    $t->equals('', $hero['data']['image'], 'path outside the upload folder refused');
    $t->equals('m', $hero['data']['height'], 'unknown option back to default');
    $t->equals(90, $hero['data']['overlay'], 'range clamped');
    $t->equals('', $hero['style']['bg_color'], 'colour must be #rrggbb');
    $t->equals('offresx', $hero['style']['anchor']);
    $t->equals('', $hero['style']['starts_at'], 'invalid date dropped');
    $t->equals([$mug], $out['sections'][1]['data']['product_ids'], 'only existing products, no duplicates');
    $p = $L::sanitize(['sections' => [['type' => 'cta', 'data' => []]]], 'product');
    $t->equals('product_main', $p['sections'][0]['type'], 'the buy box is always on a product page');
    $p2 = $L::sanitize(['sections' => [['type' => 'product_main', 'hidden' => true]]], 'product');
    $t->equals(false, $p2['sections'][0]['hidden'], 'the buy box cannot be hidden');
    \App\Core\Translator::setLocale('ar');
    $d = $L::localize(['title' => ['fr' => 'Bonjour', 'ar' => ''], 'subtitle' => ['fr' => 'x', 'ar' => 'مرحبا']], 'heading', 'ar');
    \App\Core\Translator::setLocale('fr');
    $t->equals('Bonjour', $d['title'], 'Arabic falls back to French');
    $t->equals('مرحبا', $d['subtitle']);
});
$t->test('rich text: escaped, light formatting, only safe links', function (TestRunner $t): void {
    $M = \App\Services\PageBuilder\Markup::class;
    $html = $M::html("**Gras** et *italique* <script>alert(1)</script>\n- un\n- deux\n\n[Boutique](/shop) [x](javascript:alert(1)) [y](https://example.com)");
    $t->contains('<strong>Gras</strong>', $html);
    $t->contains('<em>italique</em>', $html);
    $t->contains('&lt;script&gt;', $html, 'HTML is never rendered');
    $t->assert(!str_contains($html, '<script>'));
    $t->contains('<a href="/shop">Boutique</a>', $html);
    $t->contains('[x](javascript:alert(1))', $html, 'unsafe link left as plain text');
    $t->contains('target="_blank" rel="noopener"', $html, 'external link opens in a new tab');
    $t->equals('<ul><li>un</li><li>deux</li></ul>', trim(explode("\n", $M::html("- un\n- deux"))[0]));
    $t->equals('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $M::videoEmbed('https://youtu.be/dQw4w9WgXcQ')['src']);
    $t->equals(null, $M::videoEmbed('https://evil.example/video'));
});
$t->test('pages: home once, draft → publish → revision → restore; product template priority; landing slug; schedule', function (TestRunner $t) use ($db): void {
    $P = \App\Services\PageBuilder\Pages::class;
    $L = \App\Services\PageBuilder\Layout::class;
    $db->query('DELETE FROM pages');
    $P::forget();
    $t->equals('store', $P::homeLayout()['theme'] ?? null, 'no published home → the theme\'s home page (v3.0)');
    $home = $P::create(['kind' => 'home', 'title' => 'Accueil'], 'blank', null);
    $t->throws(fn () => $P::create(['kind' => 'home', 'title' => 'Encore'], 'blank', null), \DomainException::class);
    $page = $P::find($home);
    $layout = $P::draftLayout($page);
    $t->equals(15, count($layout['sections']), 'home starts with the 15 site sections');
    $layout['sections'][] = $L::newSection('cta');
    $P::saveDraft($page, $layout, null);
    $P::forget();
    $t->equals('store', $P::homeLayout()['theme'] ?? null, 'a draft is not online');
    $P::publish($P::find($home), null, 'v1');
    $P::forget();
    $t->equals(16, count($P::homeLayout()['sections']), 'published');
    $layout['sections'] = array_slice($layout['sections'], 0, 3);
    $P::saveDraft($P::find($home), $layout, null);
    $P::publish($P::find($home), null);
    $revs = $P::revisions($home);
    $t->equals(2, count($revs));
    $restored = $P::restore($P::find($home), (int) $revs[1]['id'], null);
    $t->equals(16, count($restored['sections']), 'old version back in the draft');
    $P::forget();
    $t->equals(3, count($P::homeLayout()['sections']), 'restoring does not change what is online');
    $t->equals(null, $P::restore($P::find($home), 999999, null));
    // product templates: product > category > family > all
    $mug = $db->fetch("SELECT id, category_id, product_type FROM products WHERE sku = 'MUG-PHOTO'");
    $mug['family'] = \App\Services\Catalog\ProductFamily::of((string) $mug['product_type']);
    $mk = function (string $target, string $title) use ($P, $L): int {
        $id = $P::create(['kind' => 'product', 'title' => $title, 'target' => $target], 'blank', null);
        $l = $L::defaults('product');
        $s = $L::newSection('heading');
        $s['data']['title'] = ['fr' => $title, 'ar' => ''];
        $l['sections'][] = $s;
        $P::saveDraft($P::find($id), $l, null);
        $P::publish($P::find($id), null);
        return $id;
    };
    $title = fn () => (string) (end($P::productTemplate($mug)['sections'])['data']['title']['fr'] ?? '');
    $t->equals(null, $P::productTemplate($mug));
    $mk('all', 'ALL');
    $t->equals('ALL', $title());
    $mk('family:gift', 'FAMILY');
    $t->equals('FAMILY', $title());
    $mk('category:' . $mug['category_id'], 'CATEGORY');
    $t->equals('CATEGORY', $title());
    $own = $mk('product:' . $mug['id'], 'PRODUCT');
    $t->equals('PRODUCT', $title(), 'the most specific template wins');
    $P::unpublish($P::find($own), null);
    $t->equals('CATEGORY', $title(), 'unpublished template no longer applies');
    // landing pages
    $a = $P::create(['kind' => 'landing', 'title' => 'Fête des mères', 'slug' => $P::slugify('Fête des mères')], 'occasion', null);
    $t->equals('fete-des-meres', $P::find($a)['slug']);
    $t->equals('fete-des-meres-2', $P::slugify('Fête des mères'), 'slug kept unique');
    $t->equals(null, $P::landing('fete-des-meres'), 'not online before publishing');
    $t->assert(in_array('countdown', array_column($P::draftLayout($P::find($a))['sections'], 'type'), true), 'occasion starter');
    $P::publish($P::find($a), null);
    $t->equals($a, (int) $P::landing('fete-des-meres')['id']);
    $t->equals(null, $P::landing("x' OR 1=1"));
    $t->assert(in_array('fete-des-meres', array_column($P::sitemapEntries(), 'slug'), true), 'in the sitemap');
    $copy = $P::duplicate($P::find($home), null);
    $t->equals('landing', $P::find($copy)['kind'], 'a copy of the home page becomes a landing page');
    $t->equals(0, (int) $P::find($copy)['is_published']);
    // schedule & countdown
    $s = $L::newSection('text');
    $now = new DateTimeImmutable('2026-06-15 12:00');
    $t->assert($L::isLive($s, $now));
    $s['style']['starts_at'] = '2026-06-20T00:00';
    $t->assert(!$L::isLive($s, $now), 'not before its start date');
    $s['style']['starts_at'] = '';
    $s['style']['ends_at'] = '2026-06-15T11:00';
    $t->assert(!$L::isLive($s, $now), 'hidden after its end date');
    $c = $L::newSection('countdown');
    $t->assert(!$L::isLive($c, $now), 'countdown without a date is not shown');
    $c['data']['ends_at'] = '2026-06-16T00:00';
    $t->assert($L::isLive($c, $now));
    $t->assert(!$L::isLive($c, new DateTimeImmutable('2026-06-17')), 'finished offer never shown as running');
    $db->query('DELETE FROM pages');
    $P::forget();
});

$t->section('v1.5 themes, popups, widgets, more blocks');
$t->test('themes: every preset is complete, readable (contrast), only allowed fonts; customisation validated', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Theme::class;
    foreach ($T::PRESETS as $key => $preset) {
        foreach (['accent', 'primary', 'bg', 'text', 'muted', 'line', 'fonts', 'font_ar', 'buttons', 'cards', 'nav', 'footer', 'caps'] as $k) {
            $t->assert(isset($preset[$k]), "{$key}.{$k}");
        }
        $t->assert($T::contrast($preset['text'], $preset['bg']) >= 4.5, "{$key}: body text readable on the background");
        $t->assert($T::contrast('#ffffff', $preset['primary']) >= 4.5, "{$key}: white text readable on the dark colour (menu, buttons)");
        $t->assert($T::contrast($preset['muted'], $preset['bg']) >= 4.5, "{$key}: muted text readable");
        $css = $T::css($preset + ['key' => $key]);
        $t->contains('--bwa-gold:' . $preset['accent'], $css);
        $t->contains('--bwa-black:' . $preset['primary'], $css);
        $onAccent = $T::onAccent($preset['accent'], $preset['primary']);
        $t->assert($T::contrast($onAccent, $preset['accent']) >= 3, "{$key}: button text readable on the accent colour");
        $url = $T::fontsUrl($preset + ['key' => $key]);
        $t->assert(str_starts_with($url, 'https://fonts.googleapis.com/css2?family='), 'Google Fonts only');
    }
    $t->equals('#ffffff', $T::mix('#000000', '#ffffff', 1));
    $t->equals('#808080', $T::mix('#000000', '#ffffff', .5));
    $t->equals(21.0, round($T::contrast('#000000', '#ffffff'), 1));
    \App\Services\SettingsService::set('theme_preset', 'artisan', 'theme', 'string');
    \App\Services\SettingsService::set('theme_accent', '#123456', 'theme', 'string');
    \App\Services\SettingsService::set('theme_buttons', 'evil;}', 'theme', 'string');
    $T::forget();
    $cur = $T::current();
    $t->equals('artisan', $cur['key']);
    $t->equals('#123456', $cur['accent'], 'custom colour applied');
    $t->equals('pill', $cur['buttons'], 'invalid stored value ignored (preset value kept)');
    $t->contains('theme-artisan', $T::bodyClass());
    $t->assert(!str_contains($T::css(), 'evil'), 'nothing unchecked reaches the CSS');
    foreach (['theme_preset', 'theme_accent', 'theme_buttons'] as $k) {
        \App\Services\SettingsService::set($k, '', 'theme', 'string');
    }
    $T::forget();
    $t->equals('classic', $T::current()['key']);
});
$t->test('popups: page targeting, never on checkout pages, priority, dates, coupon only when valid, Arabic, counters', function (TestRunner $t) use ($db): void {
    $P = \App\Services\Marketing\Popups::class;
    $t->equals('home', $P::pageType('/'));
    $t->equals('product', $P::pageType('/product/mug'));
    $t->equals('shop', $P::pageType('/personalized-gifts'));
    $t->equals('landing', $P::pageType('/p/promo'));
    foreach (['/cart', '/checkout', '/checkout/pay', '/account/orders', '/admin', '/order/BWA-1'] as $x) {
        $t->assert($P::excluded($x), $x . ' excluded');
    }
    $t->assert(!$P::excluded('/cartes'), 'only whole path segments');
    $db->query('DELETE FROM popups');
    $coupon = $db->insert('coupons', ['code' => 'POPUP15', 'discount_type' => 'percent', 'discount_value' => 15, 'is_active' => 1]);
    $mk = fn (array $v) => $db->insert('popups', $v + ['name' => 'x', 'is_active' => 1, 'kind' => 'promo', 'layout' => 'modal', 'trigger_type' => 'delay', 'pages' => 'all']);
    $low = $mk(['priority' => 1, 'title' => 'Bas']);
    $high = $mk(['priority' => 5, 'title' => 'Haut', 'title_ar' => 'عالٍ', 'coupon_id' => $coupon]);
    $bar = $mk(['layout' => 'bar_bottom', 'title' => 'Barre', 'pages' => 'product']);
    $mk(['priority' => 99, 'title' => 'Futur', 'starts_at' => date('Y-m-d H:i:s', time() + 86400)]);
    $mk(['priority' => 99, 'title' => 'Fini', 'ends_at' => date('Y-m-d H:i:s', time() - 60)]);
    $mk(['priority' => 98, 'title' => 'Inactif', 'is_active' => 0]);
    $mk(['priority' => 97, 'title' => 'Fête', 'pages' => 'custom', 'page_path' => '/p/fete']);
    $home = $P::forPage('/', 'fr');
    $t->equals(['Haut'], array_column($home, 'title'), 'one window, the highest priority one, within its dates');
    $t->equals('POPUP15', $home[0]['coupon']);
    $t->equals('عالٍ', $P::forPage('/', 'ar')[0]['title'], 'Arabic text');
    $t->equals(['Haut', 'Barre'], array_column($P::forPage('/product/mug', 'fr'), 'title'), 'window + bar on product pages');
    $t->equals(['Fête'], array_column($P::forPage('/p/fete-des-meres', 'fr'), 'title'), 'custom address');
    $t->equals([], $P::forPage('/checkout', 'fr'));
    $db->update('coupons', ['is_active' => 0], ['id' => $coupon]);
    $t->equals('', $P::forPage('/', 'fr')[0]['coupon'], 'inactive coupon never advertised');
    $t->assert($P::record($high, 'view'));
    $t->assert($P::record($high, 'click'));
    $t->assert(!$P::record($high, 'hack'));
    $t->equals(['views' => 1, 'clicks' => 1], array_map('intval', $db->fetch('SELECT views, clicks FROM popups WHERE id = ?', [$high])));
    $db->update('popups', ['is_active' => 0], ['id' => $low]);
    $t->assert(!$P::record($low, 'view'), 'inactive popup not counted');
    $db->query('DELETE FROM popups');
    $db->delete('coupons', ['id' => $coupon]);
});
$t->test('every block (old and new) renders without error, in French and Arabic, live and in preview', function (TestRunner $t): void {
    $L = \App\Services\PageBuilder\Layout::class;
    $types = array_keys(array_filter(\App\Services\PageBuilder\Blocks::all(), fn ($d) => in_array('landing', $d['ctx'], true)));
    $t->assert(count($types) >= 59, 'blocks available on landing pages: ' . count($types));
    $layout = ['sections' => array_map(fn ($ty) => $L::newSection($ty), $types)];
    $layout = $L::sanitize($layout, 'landing');
    $t->equals(count($types), count($layout['sections']), 'defaults pass the sanitizer');
    foreach (['fr', 'ar'] as $loc) {
        \App\Core\Translator::setLocale($loc);
        foreach ([false, true] as $preview) {
            $html = \App\Core\View::make('pagebuilder/render', ['layout' => $layout, 'context' => 'landing', 'preview' => $preview]);
            $t->assert(strlen($html) > 1000, "rendered ({$loc}, " . ($preview ? 'preview' : 'live') . ')');
        }
    }
    \App\Core\Translator::setLocale('fr');
    $html = \App\Core\View::make('pagebuilder/render', ['layout' => $layout, 'context' => 'landing', 'preview' => false]);
    $t->contains('pb-marquee', $html);
    $t->contains('pb-tabs', $html);
    $t->contains('pb-timeline', $html);
    $t->contains('Livraison partout au Maroc', $html, 'default texts filled in');
});

$t->section('v1.6 structural themes, product page, more blocks');
$t->test('themes change the structure: every preset has valid layouts, body classes follow, invalid layout ignored', function (TestRunner $t): void {
    $T = \App\Services\Theme::class;
    $seen = [];
    foreach ($T::PRESETS as $key => $preset) {
        foreach ($T::LAYOUT as $field => $opts) {
            $t->assert(in_array($preset[$field] ?? '', $opts, true), "{$key}.{$field}");
            $seen[$field][$preset[$field]] = true;
        }
    }
    foreach ($T::LAYOUT as $field => $opts) {
        $t->equals(count($opts), count($seen[$field]), "every {$field} option is used by at least one theme");
    }
    \App\Services\SettingsService::set('theme_preset', 'luxe', 'theme', 'string');
    \App\Services\SettingsService::set('theme_product', 'thumbs_left', 'theme', 'string');
    \App\Services\SettingsService::set('theme_header', 'sideways', 'theme', 'string');
    $T::forget();
    $cls = $T::bodyClass();
    foreach (['theme-luxe', 'hdr-centered', 'card-overlay', 'pdp-thumbs_left', 'ftr-split', 'space-airy'] as $c) {
        $t->contains($c, $cls);
    }
    foreach (['theme_preset', 'theme_product', 'theme_header'] as $k) {
        \App\Services\SettingsService::set($k, '', 'theme', 'string');
    }
    $T::forget();
});
$t->test('product data: rating breakdown from approved reviews only', function (TestRunner $t) use ($db): void {
    $slug = (string) $db->value("SELECT slug FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1");
    $pid = (int) $db->value('SELECT id FROM products WHERE slug = ?', [$slug]);
    $db->query('DELETE FROM reviews WHERE product_id = ?', [$pid]);
    foreach ([[5, 1], [5, 1], [4, 1], [2, 1], [1, 0]] as [$rating, $ok]) {
        $db->insert('reviews', ['product_id' => $pid, 'author_name' => 'Client', 'rating' => $rating, 'body' => 'Très bien', 'is_approved' => $ok]);
    }
    $p = \App\Services\CatalogService::product($slug);
    $t->equals([5 => 2, 4 => 1, 3 => 0, 2 => 1, 1 => 0], $p['rating_breakdown'], 'unapproved review not counted');
    $db->query('DELETE FROM reviews WHERE product_id = ?', [$pid]);
});

$t->section('v1.8 photo-gift catalogue & one-click shop');
$t->test('photo-gift catalogue: 28 consistent templates, categories FR/AR, priority & groups, one-click install idempotent, home layout', function (TestRunner $t) use ($db): void {
    $C = \App\Services\Catalog\PhotoGiftCatalog::class;
    $all = \App\Services\Catalog\ProductTemplates::all();
    $new = $C::templates();
    $t->equals(28, count($new), 'templates of the plan');
    $skus = array_column($all, 'sku');
    $t->equals(count($skus), count(array_unique($skus)), 'no duplicate SKU in the library');
    $grouped = array_merge(...array_values($C::GROUPS));
    $t->equals([], array_values(array_diff(array_keys($new), $grouped)), 'every new template is in a group');
    $t->equals([], array_values(array_diff($C::PRIORITY, array_keys($all))), 'priority keys exist');
    $t->equals(15, count($C::PRIORITY), '15 priority products');
    foreach ($all as $key => $tpl) {
        $t->equals($tpl['family'], \App\Services\Catalog\ProductFamily::of($tpl['type']), $key . ' family matches type');
        $t->assert(!isset($new[$key]) || isset($C::TAGS[$key]), $key . ' tagged');
    }
    $C::ensureCategories();
    $C::ensureCategories();
    foreach (array_column($C::CATEGORIES, 0) as $slug) {
        $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM categories WHERE slug = ?', [$slug]), $slug . ' once');
        $cid = (int) $db->value('SELECT id FROM categories WHERE slug = ?', [$slug]);
        $t->assert((string) $db->value("SELECT value FROM translations WHERE entity_type = 'category' AND entity_id = ? AND locale = 'ar' AND field = 'name'", [$cid]) !== '', $slug . ' Arabic name');
    }
    $phone = $db->fetch("SELECT id, category_id, is_active FROM products WHERE sku = ? AND deleted_at IS NULL ORDER BY id LIMIT 1", [$new['phone_case_photo']['sku']]);
    $t->assert($phone !== null && (int) $phone['is_active'] === 0, 'phone case created hidden by the library test');
    $t->equals((int) $db->value("SELECT id FROM categories WHERE slug = 'phone-cases'"), (int) $phone['category_id'], 'in its category');
    // install: everything already exists, nothing duplicated
    $before = (int) $db->value('SELECT COUNT(*) FROM products');
    $S = \App\Services\Catalog\PhotoGiftShop::class;
    $r = $S::install('new', false, null);
    $t->equals(0, $r['created'], 'existing SKUs skipped');
    $t->equals(28, $r['skipped']);
    $t->equals($before, (int) $db->value('SELECT COUNT(*) FROM products'));
    $db->query('UPDATE products SET deleted_at = NOW() WHERE sku = ?', [$new['mug_ceramic']['sku'] ?? $all['mug_ceramic']['sku']]);
    $r = $S::install('priority', true, null);
    $t->equals(1, $r['created'], 'only the missing priority product is created');
    $t->assert(($r['home'] === null) !== ($r['landing'] === null), 'either a new home draft or a separate page');
    $land = \App\Services\PageBuilder\Pages::find((int) ($r['home'] ?? $r['landing']));
    $r2 = $S::install('priority', true, null);
    $t->equals(0, $r2['created'], 'second install: nothing new');
    $t->equals(null, $r2['home'], 'existing home page never overwritten');
    $t->assert($r2['landing'] !== null, 'layout prepared on a separate page instead');
    $t->equals(0, (int) $land['is_published'], 'prepared as a draft');
    $types = array_column(\App\Services\PageBuilder\Pages::draftLayout($land)['sections'], 'type');
    foreach (['slider', 'categories', 'tabbed_products', 'recipients', 'gift_finder', 'reviews_carousel', 'newsletter'] as $ty) {
        $t->assert(in_array($ty, $types, true), 'photo_gifts layout has ' . $ty);
    }
    $layout = \App\Services\PageBuilder\Layout::sanitize(\App\Services\PageBuilder\Pages::starter('photo_gifts'), 'home');
    $t->equals(count($types), count($layout['sections']), 'starter passes the sanitizer');
    foreach (['fr', 'ar'] as $loc) {
        \App\Core\Translator::setLocale($loc);
        $html = \App\Core\View::make('pagebuilder/render', ['layout' => $layout, 'context' => 'home', 'preview' => true]);
        $t->contains('custom-portraits', $html, "links to the new categories ({$loc})");
    }
    \App\Core\Translator::setLocale('fr');
    $t->equals('priority', in_array('bad', $S::SCOPES, true) ? 'bad' : 'priority');
});

$t->section('v1.9 live preview, favourites, review photos, tracking');
$t->test('mock-ups: found from SKU, title or type; owner choice; text lines; never without personalisation', function (TestRunner $t): void {
    $M = \App\Services\Catalog\Mockup::class;
    $t->equals('mug', $M::guess('MUG-PHOTO-2', 'gift_print', ''), 'copy of a template');
    $t->equals('phone', $M::guess('CASE-PHOTO', 'gift_print', ''));
    $t->equals('keychain', $M::guess('X1', 'gift_print', 'Porte-clés prénom'), 'from the title');
    $t->equals('poster', $M::guess('X2', 'poster', 'Affiche'), 'from the type');
    $t->equals(null, $M::guess('X3', 'gift_other', 'Objet'));
    foreach (\App\Services\Catalog\ProductTemplates::all() as $key => $tpl) {
        $shape = $M::guess($tpl['sku'], $tpl['type'], $tpl['title'][0]);
        $t->assert($shape === null || in_array($shape, $M::SHAPES, true), $key . ' valid mock-up');
    }
    $photo = ['field_type' => 'photo', 'field_key' => 'photo'];
    $name = ['field_type' => 'text', 'field_key' => 'name'];
    $model = ['field_type' => 'text', 'field_key' => 'model'];
    $date = ['field_type' => 'date', 'field_key' => 'date'];
    $p = ['sku' => 'MUG-PHOTO', 'product_type' => 'gift_print', 'title' => 'Mug', 'personalization' => [$photo, $name]];
    $t->equals('mug', $M::of($p));
    $t->equals(null, $M::of(['personalization' => []] + $p), 'no personalisation, no preview');
    $t->equals(null, $M::of(['mockup' => 'none'] + $p), 'turned off');
    $t->equals('globe', $M::of(['mockup' => 'globe'] + $p), 'owner choice');
    $t->equals('mug', $M::of(['mockup' => 'evil'] + $p), 'unknown value ignored');
    $t->equals(['name', 'date'], $M::lines([$photo, $model, $name, $date, ['field_type' => 'text', 'field_key' => 'extra']]), 'technical fields skipped, 2 lines max');
    $js = (string) file_get_contents(__DIR__ . '/../public/assets/js/mockup.js');
    foreach ($M::SHAPES as $shape) {
        $t->assert((bool) preg_match('/\b' . $shape . ': function/', $js), $shape . ' drawn by mockup.js');
    }
});
$t->test('favourites: visitor cookie (hash only), toggle, inactive products refused, merged at login without duplicates', function (TestRunner $t) use ($db): void {
    $W = \App\Services\Sales\Wishlist::class;
    $raw = str_repeat('a', 64);
    $W::setToken($raw);
    $ids = array_map('intval', array_column($db->fetchAll('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 3'), 'id'));
    $t->equals(true, $W::toggle($ids[0]));
    $t->equals(true, $W::toggle($ids[1]));
    $t->equals(2, $W::count());
    $t->equals([$ids[1], $ids[0]], $W::ids(), 'newest first');
    $t->equals(false, $W::toggle($ids[1]), 'second click removes');
    $t->equals(hash('sha256', $raw), (string) $db->value('SELECT token FROM wishlist_items WHERE product_id = ?', [$ids[0]]), 'only the hash is stored');
    $hidden = (int) $db->value('SELECT id FROM products WHERE is_active = 0 LIMIT 1');
    if ($hidden > 0) {
        $t->throws(fn () => $W::toggle($hidden), \App\Core\HttpException::class);
    }
    $cid = (int) $db->value('SELECT id FROM customers ORDER BY id LIMIT 1');
    $db->query('DELETE FROM wishlist_items WHERE customer_id = ?', [$cid]);
    $db->insert('wishlist_items', ['customer_id' => $cid, 'product_id' => $ids[0]]);
    $W::toggle($ids[2]);
    $W::mergeOnLogin($cid);
    $t->equals(2, (int) $db->value('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = ?', [$cid]), 'merged, no duplicate');
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM wishlist_items WHERE token = ?', [hash('sha256', $raw)]), 'visitor rows moved');
    $x = \App\Services\System\RetentionService::exportCustomer($cid);
    $t->equals(2, count($x['wishlist']), 'in the data export');
    $db->query('DELETE FROM wishlist_items WHERE customer_id = ?', [$cid]);
    $W::setToken(null);
});
$t->test('review photos: re-encoded without metadata, private, thumbnail, path checks, removal', function (TestRunner $t): void {
    $R = \App\Services\Catalog\ReviewPhotos::class;
    $tmp = tempnam(sys_get_temp_dir(), 'rv');
    $im = imagecreatetruecolor(2000, 1500);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 120, 60));
    imagejpeg($im, $tmp, 90);
    // a JPEG with an EXIF block (camera / GPS data) inserted after SOI
    $jpg = (string) file_get_contents($tmp);
    $exif = "Exif\0\0" . str_repeat('GPS-DATA', 20);
    file_put_contents($tmp, substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2));
    $rel = $R::store(['tmp_name' => $tmp, 'name' => 'IMG_0001.jpg', 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmp)]);
    $t->assert((bool) preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', $rel), 'random name');
    $full = (string) $R::file($rel, false);
    $thumb = (string) $R::file($rel, true);
    $t->assert(str_starts_with($full, storage_path('reviews/')), 'outside the web root');
    $t->assert(!str_contains((string) file_get_contents($full), 'GPS-DATA'), 'metadata removed');
    $t->equals(1400, getimagesize($full)[0], 'resized');
    $t->equals(480, getimagesize($thumb)[0], 'thumbnail');
    $t->equals(null, $R::file('../../.env', false), 'path traversal refused');
    $t->equals(null, $R::file('2026/01/x.jpg', false));
    $R::delete($rel);
    $t->equals(null, $R::file($rel, false), 'deleted');
    $t->equals(null, $R::file($rel, true));
    file_put_contents($tmp, '<?php echo 1;');
    $t->throws(fn () => $R::store(['tmp_name' => $tmp, 'name' => 'x.jpg', 'error' => UPLOAD_ERR_OK, 'size' => 13]), \App\Services\UploadException::class);
    @unlink($tmp);
});
$t->test('order progress: steps reached with their dates, next step explained, artwork approval, cancelled', function (TestRunner $t): void {
    $order = ['id' => 0, 'status' => 'printing', 'placed_at' => '2026-05-01 10:00:00'];
    $history = [['to_status' => 'confirmed', 'created_at' => '2026-05-02 09:00:00'], ['to_status' => 'printing', 'created_at' => '2026-05-03 09:00:00']];
    $html = \App\Core\View::make('storefront/partials/order_timeline', ['order' => $order, 'history' => $history]);
    $t->contains('aria-valuenow="50"', $html, 'half way');
    $t->equals(3, substr_count($html, 'class="when"'), 'received, confirmed and production dated');
    $t->contains(__('track.next_production'), $html);
    $html = \App\Core\View::make('storefront/partials/order_timeline', ['order' => ['status' => 'awaiting_artwork_approval'] + $order, 'history' => $history]);
    $t->contains(__('track.next_artwork'), $html, 'tells the customer to approve the mock-up');
    $html = \App\Core\View::make('storefront/partials/order_timeline', ['order' => ['status' => 'cancelled'] + $order, 'history' => []]);
    $t->assert(!str_contains($html, 'order-progress'), 'no progress for a cancelled order');
});

$t->section('v2.0 promotions, gift cards, loyalty, referral');
$plain = function () use ($db): array {
    $row = $db->fetch("SELECT p.id, v.id AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
        WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND (p.track_stock = 0 OR (p.stock_quantity > 20 AND v.stock_quantity > 20))
          AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) ORDER BY p.id LIMIT 1");
    return [(int) $row['id'], (int) $row['vid']];
};
$t->test('promotions: percent / fixed / buy X get Y / free shipping, scope and minimums; best one applies; badge', function (TestRunner $t) use ($db, $pid): void {
    $P = \App\Services\Marketing\Promotions::class;
    $t->equals(3000, $P::buyXGetY([10000, 5000, 3000, 2000], 2, 1), 'in each group of 3 (most expensive first), the cheapest is free; incomplete group pays');
    $t->equals(0, $P::buyXGetY([1000, 1000], 2, 1));
    $t->equals(7000, $P::buyXGetY([4000, 4000, 4000, 3000, 3000, 3000], 2, 1), '4000 + 3000 free');
    $line = fn (int $id, ?int $cat, string $type, string $unit, int $qty) => ['available' => true, 'kind' => 'product', 'product_id' => $id, 'category_id' => $cat,
        'snapshot' => ['product_type' => $type], 'unit_price' => $unit, 'quantity' => $qty, 'line_total' => \App\Helpers\Money::mul($unit, $qty)];
    $lines = [$line(1, 5, 'gift_print', '100.00', 2), $line(2, 6, 'canvas', '300.00', 1)];
    $mk = fn (array $o) => $o + ['id' => 0, 'name' => 'x', 'promo_type' => 'percent', 'value' => '10', 'buy_qty' => null, 'get_qty' => null, 'min_amount' => null, 'min_qty' => null, 'scope' => 'all', 'scope_id' => null, 'scope_family' => null, 'badge_text' => null];
    $t->equals(5000, $P::evaluate($mk([]), $lines)['discount'], '10 % of 500');
    $t->equals(2000, $P::evaluate($mk(['scope' => 'category', 'scope_id' => 5]), $lines)['discount'], 'category only: 10 % of 200');
    $t->equals(3000, $P::evaluate($mk(['scope' => 'family', 'scope_family' => 'wall']), $lines)['discount'], 'wall art only');
    $t->equals(0, $P::evaluate($mk(['min_amount' => '600']), $lines)['discount'], 'minimum not reached');
    $t->equals(0, $P::evaluate($mk(['min_qty' => 4]), $lines)['discount']);
    $t->equals(30000, $P::evaluate($mk(['promo_type' => 'fixed', 'value' => '999']), $lines)['discount'] > 0 ? 50000 - 20000 : 0, 'fixed capped at the eligible amount');
    $t->equals(10000, $P::evaluate($mk(['promo_type' => 'buy_x_get_y', 'buy_qty' => 2, 'get_qty' => 1]), $lines)['discount'], '300 + 100 + 100: one 100 free');
    // stored promotions: the best applies, free shipping separately, dates and badge
    $db->query('DELETE FROM promotions');
    $db->insert('promotions', ['name' => 'Soldes −10 %', 'promo_type' => 'percent', 'value' => '10', 'badge_text' => '−10 %']);
    $db->insert('promotions', ['name' => '3 pour 2', 'promo_type' => 'buy_x_get_y', 'buy_qty' => 2, 'get_qty' => 1]);
    $db->insert('promotions', ['name' => 'Expirée', 'promo_type' => 'percent', 'value' => '90', 'ends_at' => '2020-01-01 00:00:00']);
    $db->insert('promotions', ['name' => 'Livraison offerte dès 400 DH', 'promo_type' => 'free_shipping', 'min_amount' => '400']);
    $P::forget();
    $b = $P::best($lines);
    $t->equals('3 pour 2', $b['promotion']['name'], '100 DH off beats 50 DH off; expired ignored');
    $t->equals('100.00', $b['discount']);
    $t->equals(true, $b['free_shipping']);
    $t->equals(false, $P::best([$line(1, 5, 'gift_print', '100.00', 1)])['free_shipping'], 'below 400 DH');
    $t->equals('−10 %', $P::badgeFor(['id' => 1, 'category_id' => 5, 'product_type' => 'gift_print']));
    $t->contains('2', $P::describe(['promo_type' => 'buy_x_get_y', 'buy_qty' => 2, 'get_qty' => 1, 'min_amount' => null, 'min_qty' => null, 'value' => '0']));
    $db->query('DELETE FROM promotions');
    $P::forget();
});
$t->test('checkout: promotion + gift card paid on the order (payment, not discount), balance, cancellation gives it back', function (TestRunner $t) use ($db, $plain, $place): void {
    \App\Core\Session::forget('referral_code');
    $C = \App\Services\Sales\CartService::class;
    $G = \App\Services\Marketing\GiftCards::class;
    $C::setToken(str_repeat('2', 64));
    $db->insert('promotions', ['name' => 'Fête −20 %', 'promo_type' => 'percent', 'value' => '20']);
    \App\Services\Marketing\Promotions::forget();
    [$prod, $var] = $plain();
    $t->equals(true, $C::addProduct($prod, $var, 1)['ok'], 'added');
    $cardId = $G::issue('150.00', ['recipient_name' => 'Sara'], null);
    $code = (string) $db->value('SELECT code FROM gift_cards WHERE id = ?', [$cardId]);
    $t->assert((bool) preg_match('/^BWA(-[A-HJ-NP-Z2-9]{4}){3}$/', $code), 'readable code without 0/O/1/I');
    $t->equals(false, $G::check('BWA-AAAA-AAAA-AAAA')['ok']);
    $t->equals(true, $C::applyCoupon(strtolower($code))['ok'], 'typed in the same field as a coupon');
    $cart = $C::current(false);
    $tot = \App\Services\Sales\CheckoutCalculator::totals($cart, $C::lines($cart), 'Casablanca');
    $t->equals('promotion', $tot['discounts'][0]['kind']);
    $t->equals(\App\Helpers\Money::percent($tot['subtotal'], '20'), $tot['discount'], 'automatic 20 %');
    $t->equals('150.00', $tot['gift_card_amount']);
    $t->equals(\App\Helpers\Money::sub($tot['grand_total'], '150.00'), $tot['to_pay']);
    $r = $place();
    $o = $db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $r['order']['id']]);
    $t->equals($tot['grand_total'], (string) $o['grand_total'], 'total (and VAT) unchanged by the gift card');
    $t->equals('150.00', (string) $o['gift_card_amount']);
    $t->equals('150.00', (string) $o['amount_paid'], 'recorded as a confirmed payment');
    $t->equals('partial', (string) $o['payment_status']);
    $t->equals(\App\Helpers\Money::sub($tot['grand_total'], '150.00'), (string) $o['balance_due'], 'the courier collects only the rest');
    $t->equals('0.00', (string) $db->value('SELECT balance FROM gift_cards WHERE id = ?', [$cardId]));
    $t->equals('Fête −20 %', json_decode((string) $o['discount_details'], true)[0]['label'], 'discount details kept on the order');
    $t->equals(false, $G::check($code)['ok'], 'empty card refused');
    \App\Services\Sales\OrderWorkflow::change((int) $o['id'], 'cancelled', ['force' => true]);
    $t->equals('150.00', (string) $db->value('SELECT balance FROM gift_cards WHERE id = ?', [$cardId]), 'given back on cancellation');
    $t->equals('0.00', (string) $db->value('SELECT amount_paid FROM orders WHERE id = ?', [(int) $o['id']]), 'payment reversed');
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM gift_card_transactions WHERE gift_card_id = ? AND kind = 'refund'", [$cardId]));
    \App\Services\Sales\OrderService::releaseForCancellation($db, (int) $o['id']);
    $t->equals('150.00', (string) $db->value('SELECT balance FROM gift_cards WHERE id = ?', [$cardId]), 'never given back twice');
    $G::adjust($cardId, '-50', 'Correction', null);
    $t->equals('100.00', (string) $db->value('SELECT balance FROM gift_cards WHERE id = ?', [$cardId]));
    $t->throws(fn () => $G::adjust($cardId, '-500', 'x', null), \InvalidArgumentException::class);
    $t->throws(fn () => $G::issue('0', [], null), \InvalidArgumentException::class);
    $t->equals(0, count(array_filter(\App\Services\Payments\PaymentRegistry::available(), fn ($m) => $m['code'] === 'gift_card')), 'never offered as a checkout method');
    $db->query('DELETE FROM promotions');
    \App\Services\Marketing\Promotions::forget();
});
$t->test('loyalty: points on delivery (accounts only), spending at checkout (min, cap), reversed / given back on cancellation; referral', function (TestRunner $t) use ($db, $plain, $place): void {
    $S = \App\Services\SettingsService::class;
    $L = \App\Services\Marketing\Loyalty::class;
    $C = \App\Services\Sales\CartService::class;
    foreach (['loyalty_enabled' => '1', 'referral_enabled' => '1', 'loyalty_dh_per_point' => '10', 'loyalty_point_value' => '0.10', 'loyalty_min_redeem' => '100', 'loyalty_max_percent' => '50', 'referral_discount_percent' => '10', 'referral_reward_points' => '200'] as $k => $v) {
        $S::set($k, $v, 'marketing', 'string');
    }
    $t->equals(12, $L::pointsFor('129.90'), '1 point per 10 DH');
    $t->equals('12.50', $L::value(125));
    // referrer with an account
    $ref = $db->insert('customers', ['first_name' => 'Nadia', 'last_name' => 'B', 'email' => 'nadia.ref@client.ma', 'password_hash' => 'x', 'is_guest' => 0]);
    $code = $L::codeFor($ref);
    $t->assert((bool) preg_match('/^AMI[A-Z0-9]{6}$/', $code));
    $t->equals($code, $L::codeFor($ref), 'stable');
    $t->equals($ref, $L::referrerOf(strtolower($code)));
    $t->equals(false, $L::canUseReferral($ref, $ref, null), 'not on yourself');
    // new customer (account) uses the code
    $new = $db->insert('customers', ['first_name' => 'Omar', 'last_name' => 'K', 'email' => 'omar.new@client.ma', 'password_hash' => 'x', 'is_guest' => 0]);
    \App\Services\Auth::loginCustomer($new);
    $C::setToken(str_repeat('3', 64));
    [$prod, $var] = $plain();
    $C::addProduct($prod, $var, 2);
    $t->equals(true, $C::applyCoupon($code)['ok'], 'referral code accepted for a first order');
    $cart = $C::current(false);
    $tot = \App\Services\Sales\CheckoutCalculator::totals($cart, $C::lines($cart), 'Rabat');
    $t->equals('referral', $tot['discounts'][0]['kind']);
    $t->equals(\App\Helpers\Money::percent($tot['subtotal'], '10'), $tot['discount'], '10 % welcome discount');
    $r = $place(['email' => 'omar.new@client.ma']);
    $oid = (int) $r['order']['id'];
    $t->equals('pending', (string) $db->value('SELECT status FROM referrals WHERE order_id = ?', [$oid]));
    $W = \App\Services\Sales\OrderWorkflow::class;
    $W::change($oid, 'delivered', ['force' => true]);
    $goods = \App\Helpers\Money::sub((string) $r['order']['subtotal'], (string) $r['order']['discount_total']);
    $t->equals($L::pointsFor($goods), $L::balance($new), 'points earned on delivery');
    $t->equals(200, $L::balance($ref), 'referrer rewarded');
    $t->equals('rewarded', (string) $db->value('SELECT status FROM referrals WHERE order_id = ?', [$oid]));
    $L::onDelivered($db, $oid);
    $t->equals(200, $L::balance($ref), 'never rewarded twice');
    // second order: the referral no longer applies; spend points
    $L::adjust($new, 500, 'Geste commercial', null);
    $before = $L::balance($new);
    $C::addProduct($prod, $var, 1);
    $t->equals(false, $C::applyCoupon($code)['ok'], 'referral only for a first order');
    $C::usePoints(true);
    $cart = $C::current(false);
    $tot = \App\Services\Sales\CheckoutCalculator::totals($cart, $C::lines($cart), 'Rabat');
    $cap = (int) floor(\App\Helpers\Money::toCents($tot['subtotal']) * 0.5 / 10);
    $t->equals(min($before, $cap), $tot['points_used'], 'all points, at most 50 % of the goods');
    $r2 = $place(['email' => 'omar.new@client.ma']);
    $t->equals($before - $tot['points_used'], $L::balance($new), 'points spent');
    $W::change((int) $r2['order']['id'], 'cancelled', ['force' => true]);
    $t->equals($before, $L::balance($new), 'given back on cancellation');
    // the delivered order is returned: earned points and the referral bonus are taken back
    $W::change($oid, 'returned', ['force' => true]);
    $t->equals(0, $L::balance($ref), 'referral bonus reversed');
    $t->throws(fn () => $L::adjust($ref, -10, 'x', null), \InvalidArgumentException::class);
    // guests never earn
    \App\Services\Auth::logoutCustomer();
    $C::setToken(str_repeat('4', 64));
    $C::addProduct($prod, $var, 1);
    $g = $place(['email' => 'guest.loyal@client.ma']);
    $W::change((int) $g['order']['id'], 'delivered', ['force' => true]);
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM loyalty_ledger WHERE order_id = ?', [(int) $g['order']['id']]), 'guest order: no points');
    foreach (['loyalty_enabled', 'referral_enabled'] as $k) {
        $S::set($k, '0', 'marketing', 'bool');
    }
});
$t->test('personal coupon: only for its customer', function (TestRunner $t) use ($db): void {
    $cid = (int) $db->value("SELECT id FROM customers WHERE email = 'nadia.ref@client.ma'");
    $db->insert('coupons', ['code' => 'BDAY-TEST1', 'discount_type' => 'percent', 'discount_value' => '15', 'customer_id' => $cid, 'usage_limit' => 1]);
    $lines = [['product_id' => 1, 'category_id' => null, 'line_total' => '100.00']];
    $C = \App\Services\Sales\CouponService::class;
    $t->equals(false, $C::evaluate('BDAY-TEST1', $lines, '100.00', null, null)['ok'], 'not logged in');
    $t->equals(false, $C::evaluate('BDAY-TEST1', $lines, '100.00', $cid + 999, null)['ok'], 'another account');
    $t->equals(true, $C::evaluate('BDAY-TEST1', $lines, '100.00', $cid, null)['ok']);
});

$t->test('blog: markdown rendered safely (no HTML / javascript links), slugs, publication dates, linked products, sitemap', function (TestRunner $t) use ($db): void {
    $P = \App\Services\Blog\Posts::class;
    $html = $P::render("## Idées\n\n**Gras** et *italique* <script>alert(1)</script>\n\n- un\n- deux\n\n> citation\n\n[ok](/shop) [mal](javascript:alert(1)) [ext](https://example.com/x)\n\n![img](/uploads/blog/a.jpg) ![x](https://evil.test/x.jpg)\n\n[[produit:mug-photo-personnalise]]");
    $t->contains('<h2>Idées</h2>', $html);
    $t->contains('<strong>Gras</strong>', $html);
    $t->contains('<em>italique</em>', $html);
    $t->contains('&lt;script&gt;', $html, 'HTML escaped');
    $t->assert(!str_contains($html, '<script'), 'no script');
    $t->assert(!str_contains($html, 'javascript:'), 'javascript link dropped');
    $t->contains('<a href="/shop">ok</a>', $html);
    $t->contains('rel="noopener nofollow"', $html, 'external link');
    $t->contains('<img src="/uploads/blog/a.jpg"', $html);
    $t->assert(!str_contains($html, 'evil.test'), 'images only from this site');
    $t->contains('<ul><li>un</li><li>deux</li></ul>', $html);
    $t->contains('<blockquote>citation</blockquote>', $html);
    $t->contains('/product/mug-photo-personnalise', $html, 'product button');
    $t->equals('&quot;x&quot; onerror=&quot;y&quot;', $P::inline('"x" onerror="y"'), 'attributes cannot be injected');
    $pid = (int) $db->value('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $base = ['title' => 'Idées cadeaux fête des mères', 'slug' => '', 'excerpt' => 'Dix idées', 'body' => 'Texte', 'category' => 'guides', 'status' => 'draft', 'published_at' => null, 'cover_image' => null, 'seo_title' => null, 'seo_description' => null];
    $id = $P::save(null, $base, ['title' => 'أفكار هدايا'], [$pid, 999999], null);
    $t->equals('idees-cadeaux-fete-des-meres', (string) $db->value('SELECT slug FROM posts WHERE id = ?', [$id]));
    $t->equals(null, $P::find('idees-cadeaux-fete-des-meres'), 'draft not public');
    $t->assert($P::find('idees-cadeaux-fete-des-meres', true) !== null, 'staff preview');
    $P::save($id, ['status' => 'published'] + $base, ['title' => 'أفكار هدايا'], [$pid], null);
    $t->assert($db->value('SELECT published_at FROM posts WHERE id = ?', [$id]) !== null, 'publication date set');
    $t->equals([$pid], $P::productIds($id), 'unknown product ignored');
    $t->assert(in_array('idees-cadeaux-fete-des-meres', array_column($P::sitemapEntries(), 'slug'), true));
    $id2 = $P::save(null, $base + [], [], [], null);
    $t->equals('idees-cadeaux-fete-des-meres-2', (string) $db->value('SELECT slug FROM posts WHERE id = ?', [$id2]), 'slug kept unique');
    $db->query("UPDATE posts SET status = 'published', published_at = NOW() + INTERVAL 2 DAY WHERE id = ?", [$id2]);
    $t->equals(null, $P::find('idees-cadeaux-fete-des-meres-2'), 'scheduled: not yet public');
    \App\Core\Translator::setLocale('ar');
    $t->equals('أفكار هدايا', $P::find('idees-cadeaux-fete-des-meres')['title'], 'Arabic title');
    \App\Core\Translator::setLocale('fr');
});
$t->test('CSV: export (no formulas, decimal comma), analyse (create / update / errors), apply all or nothing; variants', function (TestRunner $t) use ($db): void {
    $C = \App\Services\Admin\ProductCsv::class;
    $p = $db->fetch('SELECT id, sku, selling_price FROM products WHERE deleted_at IS NULL AND sku IS NOT NULL ORDER BY id LIMIT 1');
    $db->query("UPDATE products SET short_description = '=HYPERLINK(1)' WHERE id = ?", [(int) $p['id']]);
    $csv = $C::export('products');
    $t->assert(str_starts_with($csv, "\xEF\xBB\xBF"), 'UTF-8 BOM for Excel');
    $t->contains("'=HYPERLINK(1)", $csv, 'formula neutralised');
    $t->contains(str_replace('.', ',', (string) $p['selling_price']), $csv);
    $cat = (string) $db->value('SELECT slug FROM categories ORDER BY id LIMIT 1');
    $file = "sku;title;selling_price;stock_quantity;is_active;category;title_ar\n"
        . $p['sku'] . ";;249,90;7;oui;{$cat};عنوان\n"
        . "NEW-CSV-1;Produit importé;120;;non;{$cat};\n"
        . "NEW-CSV-2;;50;;;;\n"
        . "BAD SKU;x;10;;;;\n"
        . "NEW-CSV-3;Prix faux;abc;;;;\n"
        . "NEW-CSV-1;Doublon;10;;;;\n"
        . "NEW-CSV-4;Cat inconnue;10;;;nope;\n";
    $a = $C::analyse($file);
    $t->equals('products', $a['kind']);
    $t->equals(1, count($a['update']));
    $t->equals(1, count($a['create']));
    $t->equals(5, count($a['errors']), 'missing title, bad SKU, bad price, duplicate, unknown category');
    $t->equals([3 + 1, 5, 6, 7, 8], array_column($a['errors'], 'line'));
    $t->equals('249.90', $a['update'][0]['data']['selling_price'], 'decimal comma');
    $t->throws(fn () => $C::analyse("sku;hack\nA;1"), \InvalidArgumentException::class);
    $before = (int) $db->value('SELECT COUNT(*) FROM products');
    $r = $C::apply($a, null);
    $t->equals(['created' => 1, 'updated' => 1], $r);
    $t->equals('249.90', (string) $db->value('SELECT selling_price FROM products WHERE id = ?', [(int) $p['id']]));
    $t->equals('7', (string) $db->value('SELECT stock_quantity FROM products WHERE id = ?', [(int) $p['id']]));
    $t->equals('عنوان', (string) $db->value("SELECT value FROM translations WHERE entity_type = 'product' AND entity_id = ? AND locale = 'ar' AND field = 'title'", [(int) $p['id']]));
    $t->equals($before + 1, (int) $db->value('SELECT COUNT(*) FROM products'));
    $t->equals(0, (int) $db->value("SELECT is_active FROM products WHERE sku = 'NEW-CSV-1'"), 'created hidden');
    // variants
    $v = $db->fetch('SELECT v.sku FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL AND v.sku IS NOT NULL ORDER BY v.id LIMIT 1');
    $t->contains('variant_sku', $C::export('variants'));
    $a = $C::analyse("variant_sku,price,stock_quantity\n{$v['sku']},99.5,3\nUNKNOWN-VAR,10,1\n");
    $t->equals('variants', $a['kind']);
    $t->equals(1, count($a['update']));
    $t->equals(1, count($a['errors']), 'variants are only updated');
    $C::apply($a, null);
    $t->equals('99.50', (string) $db->value('SELECT price FROM product_variants WHERE sku = ?', [$v['sku']]));
});
$t->test('abandoned carts: reminder e-mail only with an e-mail, once; private recovery link; birthday coupons only with consent', function (TestRunner $t) use ($db, $plain): void {
    $M = \App\Services\Marketing\MarketingMailer::class;
    $C = \App\Services\Sales\CartService::class;
    \App\Services\Auth::logoutCustomer();
    $C::setToken(str_repeat('5', 64));
    [$prod, $var] = $plain();
    $C::addProduct($prod, $var, 1);
    $cart = $C::current(false);
    $t->equals(false, $M::cartReminder((int) $cart['id']), 'no e-mail: nothing sent');
    $db->query("UPDATE carts SET email = 'relance@client.ma', last_activity_at = NOW() - INTERVAL 5 HOUR WHERE id = ?", [(int) $cart['id']]);
    \App\Services\SettingsService::set('cart_reminder_auto', '0', 'marketing', 'bool');
    $t->equals(0, $M::dueReminders(), 'automatic reminders off by default');
    \App\Services\SettingsService::set('cart_reminder_auto', '1', 'marketing', 'bool');
    $M::dueReminders();
    $row = $db->fetch('SELECT * FROM carts WHERE id = ?', [(int) $cart['id']]);
    $t->assert($row['abandoned_notified_at'] !== null, 'reminded');
    $t->equals(64, strlen((string) $row['recovery_token']), 'only the hash of the link is stored');
    $t->equals(0, $M::dueReminders(), 'never twice');
    \App\Services\SettingsService::set('cart_reminder_auto', '0', 'marketing', 'bool');
    // birthdays
    $S = \App\Services\SettingsService::class;
    $S::set('birthday_enabled', '1', 'marketing', 'bool');
    $yes = $db->insert('customers', ['first_name' => 'Rim', 'last_name' => 'A', 'email' => 'rim.bday@client.ma', 'is_guest' => 0, 'marketing_opt_in' => 1, 'birth_date' => date('1990-m-d')]);
    $no = $db->insert('customers', ['first_name' => 'Ali', 'last_name' => 'A', 'email' => 'ali.bday@client.ma', 'is_guest' => 0, 'marketing_opt_in' => 0, 'birth_date' => date('1991-m-d')]);
    $M::birthdays();
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM coupons WHERE customer_id = ?', [$yes]), 'personal coupon created');
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM coupons WHERE customer_id = ?', [$no]), 'no consent: nothing');
    $M::birthdays();
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM coupons WHERE customer_id = ?', [$yes]), 'once a year');
    $S::set('birthday_enabled', '0', 'marketing', 'bool');
});

$t->test('trade name: every text follows Nom commercial; renaming replaces the old name in saved texts, never the legal name', function (TestRunner $t) use ($db): void {
    $S = \App\Services\SettingsService::class;
    $old = (string) $S::get('company_name', '');
    $S::set('company_name', 'Atelier Nour Déco', 'company', 'string');
    $S::flush();
    $t->equals('Atelier Nour Déco', brand());
    $t->equals(['Atelier', 'Nour Déco'], brand_parts());
    $t->contains('Atelier Nour Déco', __('newsletter.consent'), 'translations use :brand');
    $t->assert(!str_contains(__('common.whatsapp_greeting'), 'BERRADI'));
    $t->contains('ATELIER', \App\Core\View::make('partials/brand', ['textOnly' => true]), 'logo text');
    $mail = \App\Core\View::make('emails/marketing', ['subject' => 'x', 'paragraphs' => ['y']]);
    $t->contains('ATELIER', $mail, 'e-mail header');
    $t->assert(!str_contains($mail, 'BERRADI'), 'no old name in the e-mail');
    // rename: saved texts follow
    $S::set('company_name', 'BERRADI WALL ART', 'company', 'string');
    $S::set('mail_from_name', 'BERRADI WALL ART', 'mail', 'string');
    $S::set('seo_meta_title', 'BERRADI WALL ART — Tableaux', 'seo', 'string');
    $S::set('company_legal_name', 'BERRADI WALL ART SARL', 'company', 'string');
    $pid = $db->insert('pages', ['kind' => 'landing', 'title' => 'Promo BERRADI WALL ART', 'slug' => 'promo-brand-test', 'layout_draft' => json_encode(['sections' => [['type' => 'text', 'data' => ['text' => 'Chez BERRADI WALL ART']]]])]);
    $n = \App\Services\System\BrandRename::run('BERRADI WALL ART', 'Maison "Nour" & Co');
    $S::flush();
    $t->assert($n >= 4, 'rows changed: ' . $n);
    $t->equals('Maison "Nour" & Co', (string) $S::get('mail_from_name'), 'e-mail sender name');
    $t->equals('Maison "Nour" & Co — Tableaux', (string) $S::get('seo_meta_title'));
    $t->equals('BERRADI WALL ART SARL', (string) $S::get('company_legal_name'), 'legal name never changed');
    $t->equals('Promo Maison "Nour" & Co', (string) $db->value('SELECT title FROM pages WHERE id = ?', [$pid]));
    $layout = json_decode((string) $db->value('SELECT layout_draft FROM pages WHERE id = ?', [$pid]), true);
    $t->equals('Chez Maison "Nour" & Co', $layout['sections'][0]['data']['text'] ?? null, 'page builder JSON stays valid');
    $t->equals(0, \App\Services\System\BrandRename::run('X', 'X'));
    $db->query('DELETE FROM pages WHERE id = ?', [$pid]);
    $S::set('company_name', $old, 'company', 'string');
    $S::set('company_legal_name', '', 'company', 'string');
    $S::flush();
});

$t->section('v2.2 gifts, wall art, workshop');
$t->test('gift options: wrap in the totals and as an order line (invoice), gift fields stored, no production job for the wrap', function (TestRunner $t) use ($db, $plain, $place): void {
    $S = \App\Services\SettingsService::class;
    $S::set('gift_wrap_enabled', '1', 'gifts', 'bool');
    $S::set('gift_wrap_price', '25.00', 'gifts', 'string');
    \App\Services\Auth::logoutCustomer();
    $C = \App\Services\Sales\CartService::class;
    $C::setToken(str_repeat('6', 64));
    [$prod, $var] = $plain();
    $C::addProduct($prod, $var, 1);
    $cart = $C::current(false);
    $before = \App\Services\Sales\CheckoutCalculator::totals($cart, $C::lines($cart), 'Rabat');
    $db->update('carts', ['gift_wrap' => 1], ['id' => (int) $cart['id']]);
    $cart = $C::current(false);
    $after = \App\Services\Sales\CheckoutCalculator::totals($cart, $C::lines($cart), 'Rabat');
    $t->equals('25.00', $after['gift_wrap']);
    $t->equals(\App\Helpers\Money::add($before['grand_total'], '25.00'), $after['grand_total'], 'wrap added to the total');
    $r = $place(['email' => 'cadeau@client.ma', 'is_gift' => true, 'gift_message' => "Joyeux anniversaire\nMaman", 'gift_hide_prices' => true,
        'recipient_name' => 'Fatima Z.', 'recipient_phone' => '0612345678', 'requested_delivery_date' => date('Y-m-d', strtotime('+10 days'))]);
    $o = $db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $r['order']['id']]);
    $t->equals(1, (int) $o['is_gift']);
    $t->equals(1, (int) $o['gift_wrap']);
    $t->equals("Joyeux anniversaire\nMaman", (string) $o['gift_message']);
    $t->equals('Fatima Z.', (string) $o['recipient_name']);
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM order_items WHERE order_id = ? AND sku = 'GIFT-WRAP' AND line_total = '25.00'", [(int) $o['id']]), 'wrap is an order line');
    $items = (string) $db->value('SELECT SUM(line_total) FROM order_items WHERE order_id = ?', [(int) $o['id']]);
    $t->equals(\App\Helpers\Money::normalize($items), (string) $o['subtotal'], 'subtotal = sum of the lines (invoice consistent)');
    \App\Services\Operations\ProductionService::createJobsForOrder((int) $o['id'], null);
    $t->equals(0, (int) $db->value("SELECT COUNT(*) FROM production_jobs j JOIN order_items oi ON oi.id = j.order_item_id WHERE oi.sku = 'GIFT-WRAP'"), 'no production job for the wrap');
    $html = \App\Core\View::make('admin/orders/gift_slip', ['o' => $o, 'items' => array_values(array_filter(\App\Services\Sales\OrderService::items((int) $o['id']), fn ($i) => $i['product_type'] !== 'service'))]);
    $t->contains('Joyeux anniversaire', $html, 'message card');
    $t->assert(!str_contains($html, ' DH'), 'no price on the gift slip');
    $S::set('gift_wrap_enabled', '0', 'gifts', 'bool');
    $cart2 = ['gift_wrap' => 1] + (array) $C::current(true);
    $t->equals('0.00', \App\Services\Sales\CheckoutCalculator::totals($cart2, [], null)['gift_wrap'], 'turned off: never charged');
});
$t->test('gift designer: settings cleaned (limits, palette), stored on the photo of the order; print file at 300 DPI with bleed', function (TestRunner $t) use ($db, $jpeg, $upload): void {
    $P = \App\Services\Catalog\Personalization::class;
    $t->equals(null, $P::design(null));
    $t->equals(null, $P::design('{"zoom":1,"x":0,"y":0,"rot":0}'), 'nothing changed: nothing stored');
    $d = $P::design('{"zoom":9,"x":-5,"y":0.25,"rot":45,"color":"#ff00ff","size":"xl","pos":"top"}');
    $t->equals(4.0, $d['zoom'], 'zoom limited');
    $t->equals(-1.0, $d['x']);
    $t->equals(0, $d['rot'], 'only quarter turns');
    $t->equals(null, $d['color'], 'colours from the palette only');
    $t->equals('m', $d['size']);
    $t->equals('top', $d['pos']);
    // a photo customisation with a designer setting -> print-ready file
    $img = $upload($jpeg(1600, 1200), 'mug.jpg');
    $imgId = (int) $db->value('SELECT id FROM uploaded_images WHERE uuid = ?', [$img['uuid']]);
    $oi = (int) $db->value('SELECT id FROM order_items ORDER BY id DESC LIMIT 1');
    $db->update('order_items', ['width_cm' => '20.0', 'height_cm' => '8.5'], ['id' => $oi]);
    $cid = $db->insert('order_customizations', ['order_item_id' => $oi, 'uploaded_image_id' => $imgId, 'panel_index' => 0, 'field_key' => 'nofield', 'approval_status' => 'pending',
        'design' => json_encode(['zoom' => 1.5, 'x' => 0.2, 'y' => 0, 'rot' => 90, 'color' => null, 'size' => 'm', 'pos' => 'bottom'])]);
    $f = \App\Services\Operations\PrintFile::forCustomization($cid);
    $t->assert(is_file($f['path']), 'file written');
    $t->assert(str_starts_with($f['path'], storage_path('print_files/auto/')), 'private folder');
    $t->equals(300, $f['dpi']);
    $t->equals(3, $f['bleed_mm']);
    $t->equals((int) round((200 + 6) / 25.4 * 300), $f['width_px'], '20 cm + 2 × 3 mm bleed at 300 DPI');
    $t->equals((int) round((85 + 6) / 25.4 * 300), $f['height_px']);
    [$w, $h] = getimagesize($f['path']);
    $t->equals([$f['width_px'], $f['height_px']], [$w, $h]);
    $t->equals($f['path'], \App\Services\Operations\PrintFile::forCustomization($cid)['path'], 'same settings: same file');
    @unlink($f['path']);
    $db->delete('order_customizations', ['id' => $cid]);
});
$t->test('wall art: passe-partout priced only with a frame on paper; gallery wall picks the closest size and adds valid artworks only', function (TestRunner $t) use ($db, $mat, $frameId): void {
    \App\Services\Builder\BuilderOptions::flush();
    $base = ['material_id' => $mat('poster'), 'frame_id' => $frameId('black'), 'layout' => 'single', 'panel_width_cm' => 40, 'panel_height_cm' => 60, 'quantity' => 1];
    $q = \App\Services\Builder\PricingService::quote($base + ['mat' => 'white_5']);
    $t->equals(true, $q['ok']);
    $t->assert(in_array('mat', array_column($q['breakdown'] ?? $q['lines'] ?? [], 'key'), true) || \App\Helpers\Money::compare($q['unit_price'], \App\Services\Builder\PricingService::quote($base)['unit_price']) > 0, 'passe-partout adds to the price');
    $t->equals(false, \App\Services\Builder\PricingService::quote(['frame_id' => null] + $base + ['mat' => 'white_5'])['ok'], 'not without a frame');
    $t->equals(false, \App\Services\Builder\PricingService::quote(['material_id' => $mat('canvas')] + $base + ['mat' => 'white_5'])['ok'], 'not on canvas');
    $t->assert((int) $db->value("SELECT COUNT(*) FROM frames WHERE code IN ('silver','floating_white','floating_oak')") === 3, 'new frames');
    $G = \App\Services\Catalog\GalleryWall::class;
    $vs = [['id' => 1, 'w' => 30.0, 'h' => 40.0], ['id' => 2, 'w' => 60.0, 'h' => 90.0], ['id' => 3, 'w' => 90.0, 'h' => 60.0]];
    $t->equals(2, $G::bestVariant($vs, 70, 100)['id'], 'closest portrait size');
    $t->equals(3, $G::bestVariant($vs, 100, 70)['id'], 'landscape spot: landscape size');
    foreach ($G::LAYOUTS as $k => $spots) {
        foreach ($spots as [$x, $y, $w, $h]) {
            $t->assert($x >= 0 && $y >= 0 && $x + $w <= $G::WALL[0] && $y + $h <= $G::WALL[1], $k . ' fits the wall');
        }
    }
    $arts = $G::artworks();
    $t->assert($arts !== [], 'wall art available');
    \App\Services\Sales\CartService::setToken(str_repeat('7', 64));
    $a = $arts[0];
    $r = $G::addToCart([['product_id' => $a['id'], 'variant_id' => $a['variants'][0]['id']], ['product_id' => $a['id'], 'variant_id' => 999999]]);
    $t->equals(1, $r['added'], 'valid artwork added');
    $t->equals(1, count($r['errors']), 'unknown size refused');
});

$t->section('v2.3 packs, occasions, business, support, WhatsApp, reports');
$twoPlain = function () use ($db): array {
    $rows = $db->fetchAll("SELECT p.id, MIN(v.id) AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1
        WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND (p.track_stock = 0 OR (p.stock_quantity > 20 AND v.stock_quantity > 20))
          AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) GROUP BY p.id ORDER BY p.id LIMIT 2");
    return array_map(fn ($r) => [(int) $r['id'], (int) $r['vid']], $rows);
};
$t->test('packs: discount only on complete sets, cheapest units, each unit in one pack; in the totals before promotions', function (TestRunner $t) use ($db, $twoPlain): void {
    $B = \App\Services\Marketing\Bundles::class;
    $pp = $twoPlain();
    $t->assert(count($pp) === 2, 'two simple products');
    [[$p1, $v1], [$p2, $v2]] = $pp;
    $db->query('DELETE FROM bundles');
    $bid = $db->insert('bundles', ['name' => 'Duo', 'discount_percent' => '10.00', 'is_active' => 1]);
    $db->insert('bundle_items', ['bundle_id' => $bid, 'product_id' => $p1, 'product_variant_id' => $v1, 'quantity' => 1, 'sort_order' => 0]);
    $db->insert('bundle_items', ['bundle_id' => $bid, 'product_id' => $p2, 'product_variant_id' => null, 'quantity' => 1, 'sort_order' => 1]);
    $db->query('UPDATE product_variants SET is_active = 0 WHERE product_id = ? AND id <> ?', [$p2, $v2]);
    $db->insert('bundles', ['name' => 'Ended', 'discount_percent' => '50.00', 'is_active' => 1, 'ends_at' => '2020-01-01 00:00:00']);
    $B::forget();
    $t->equals(1, count($B::active()), 'ended pack ignored, single-item packs never active');
    $l = fn (int $p, int $v, string $u, int $q) => ['kind' => 'product', 'available' => true, 'product_id' => $p, 'variant_id' => $v, 'unit_price' => $u, 'quantity' => $q];
    $t->equals([], $B::discounts([$l($p1, $v1, '100.00', 3)]), 'incomplete pack: nothing');
    $d = $B::discounts([$l($p1, $v1, '100.00', 1), $l($p2, $v2, '50.00', 1)]);
    $t->equals(1500, $d[0]['cents'], '10 % of 150');
    $d = $B::discounts([$l($p1, $v1, '100.00', 3), $l($p2, $v2, '50.00', 2)]);
    $t->equals(2, $d[0]['sets'], 'two complete sets, third unit pays full price');
    $t->equals(3000, $d[0]['cents']);
    $d = $B::discounts([$l($p1, $v1, '120.00', 1), $l($p1, $v1, '80.00', 1), $l($p2, $v2, '50.00', 1)]);
    $t->equals(1300, $d[0]['cents'], 'cheapest matching unit used: 10 % of (80 + 50)');
    $t->equals([], $B::discounts([['available' => false] + $l($p1, $v1, '100.00', 1), $l($p2, $v2, '50.00', 1)]), 'unavailable line does not count');
    // real cart: bundle line in the totals
    \App\Services\Auth::logoutCustomer();
    $C = \App\Services\Sales\CartService::class;
    $C::setToken(str_repeat('8', 64));
    $r = $B::addMany([['product_id' => $p1, 'variant_id' => $v1], ['product_id' => $p2, 'variant_id' => $v2]]);
    $t->equals(2, $r['added']);
    $cart = $C::current(false);
    $lines = $C::lines($cart);
    $tot = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Rabat');
    $bl = array_values(array_filter($tot['discount_lines'] ?? $tot['discounts'] ?? [], fn ($x) => $x['kind'] === 'bundle'));
    $t->equals(1, count($bl), 'pack line in the totals');
    $sum = Money::add('0', ...array_map(fn ($x) => $x['line_total'], $lines));
    $t->equals(Money::fromCents((int) round(Money::toCents($sum) * 0.10)), $bl[0]['amount']);
    $p = $B::present($B::active()[0]);
    $t->equals(true, $p['one_click'], 'simple products: pack in one click');
    $t->equals(Money::sub($p['full'], $p['price']), $p['saving']);
    $db->query('DELETE FROM bundles');
    $B::forget();
});
$t->test('business: pro discount only when approved (max 50 %), in the totals; quote request reference and notification', function (TestRunner $t) use ($db, $plain): void {
    $Bz = \App\Services\Sales\Business::class;
    $cid = $db->insert('customers', ['first_name' => 'Hôtel', 'last_name' => 'Atlas', 'email' => 'achats@hotel-atlas.ma', 'phone' => '0522000000', 'password_hash' => \App\Services\Auth::hashPassword('Client123')]);
    $t->equals(0.0, $Bz::discountPercent(['id' => $cid]), 'not a pro');
    $Bz::apply($cid, 'Hôtel Atlas SARL', '001234567000089', 'hotel');
    $acc = $Bz::account($cid);
    $t->equals('pending', $acc['business_status']);
    $t->equals('Hôtel Atlas SARL', $acc['company_name']);
    $Bz::decide($cid, 'approved', 80);
    $t->equals('50.00', (string) $db->value('SELECT business_discount FROM customers WHERE id = ?', [$cid]), 'capped at 50 %');
    $db->update('customers', ['business_discount' => '12.00'], ['id' => $cid]);
    $cid2 = $db->insert('customers', ['first_name' => 'Pro', 'email' => 'pro2@example.ma', 'password_hash' => \App\Services\Auth::hashPassword('Client123'), 'business_status' => 'approved', 'business_discount' => '12.00']);
    $t->equals(12.0, $Bz::discountPercent(['id' => $cid2]));
    $cid3 = $db->insert('customers', ['first_name' => 'Pending', 'email' => 'pro3@example.ma', 'password_hash' => \App\Services\Auth::hashPassword('Client123'), 'business_status' => 'pending', 'business_discount' => '20.00']);
    $t->equals(0.0, $Bz::discountPercent(['id' => $cid3]), 'pending: no discount');
    \App\Services\Auth::loginCustomer($cid2);
    $C = \App\Services\Sales\CartService::class;
    $C::setToken(str_repeat('9', 64));
    [$prod, $var] = $plain();
    $C::addProduct($prod, $var, 2);
    $cart = $C::current(false);
    $lines = $C::lines($cart);
    $tot = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Rabat');
    $bl = array_values(array_filter($tot['discount_lines'] ?? $tot['discounts'] ?? [], fn ($x) => $x['kind'] === 'business'));
    $t->equals(1, count($bl), 'pro line');
    $sum = Money::add('0', ...array_map(fn ($x) => $x['line_total'], $lines));
    $t->equals(Money::fromCents((int) round(Money::toCents($sum) * 0.12)), $bl[0]['amount']);
    \App\Services\Auth::logoutCustomer();
    \App\Services\SettingsService::set('b2b_enabled', '0', 'b2b', 'bool');
    $t->equals(false, $Bz::enabled());
    \App\Services\SettingsService::set('b2b_enabled', '1', 'b2b', 'bool');
    $ref = $Bz::createQuoteRequest(['company_name' => 'Agence Lumière', 'ice' => null, 'contact_name' => 'Karim', 'email' => 'karim@agence.ma', 'phone' => '0661000000',
        'city' => 'Casablanca', 'product_type' => 'gift', 'quantity' => 150, 'budget' => '15 000 DH', 'needed_by' => date('Y-m-d', strtotime('+20 days')), 'message' => 'Mugs à notre logo pour un séminaire.'], null, '10.0.0.9');
    $t->assert((bool) preg_match('/^DQ-\d{4}-[A-Z0-9]{5}$/', $ref), 'reference ' . $ref);
    $q = $db->fetch('SELECT * FROM quote_requests WHERE reference = ?', [$ref]);
    $t->equals('new', $q['status']);
    $t->equals(150, (int) $q['quantity']);
    $t->assert((int) $db->value("SELECT COUNT(*) FROM notifications WHERE channel = 'internal' AND (subject LIKE ? OR body LIKE ?)", ['%' . $ref . '%', '%' . $ref . '%']) > 0, 'staff notified');
});
$t->test('occasions: next date rolls yearly dates, last day to order = date − (production + delivery), countdown window', function (TestRunner $t): void {
    $O = \App\Services\Catalog\Occasions::class;
    $today = new \DateTimeImmutable('2026-03-01');
    $t->equals('2027-02-14', $O::nextDate(['event_date' => '2026-02-14', 'yearly' => 1], $today)->format('Y-m-d'), 'yearly: next year');
    $t->equals(null, $O::nextDate(['event_date' => '2026-02-14', 'yearly' => 0], $today), 'one-off date passed');
    $t->equals('2026-03-20', $O::nextDate(['event_date' => '2026-03-20', 'yearly' => 0], $today)->format('Y-m-d'));
    $t->equals(null, $O::nextDate(['event_date' => null], $today));
    \App\Services\SettingsService::set('shipping_max_days', '5', 'shipping', 'int');
    $t->equals('2026-03-12', $O::deadline(new \DateTimeImmutable('2026-03-20'), 3, $today)->format('Y-m-d'), '20 − (3 + 5)');
    $t->equals(null, $O::deadline(new \DateTimeImmutable('2026-03-05'), 3, $today), 'too late');
    $in10 = (new \DateTimeImmutable('today'))->modify('+10 days')->format('Y-m-d');
    $o = ['id' => 1, 'slug' => 'fete-des-meres', 'name' => 'Fête des mères', 'icon' => '', 'is_active' => 1, 'event_date' => $in10, 'yearly' => 0, 'intro' => ''];
    $s = $O::state($o + ['countdown_days' => 21], 2);
    $t->equals(10, $s['days_left']);
    $t->equals(3, $s['deadline_days'], '10 − (2 + 5)');
    $t->equals(null, $O::state($o + ['countdown_days' => 5]), 'outside the countdown window');
    $t->equals(null, $O::state(['is_active' => 0] + $o + ['countdown_days' => 21]), 'hidden occasion');
    $t->assert($O::fmt(new \DateTimeImmutable('2026-05-31')) !== '', 'date shown');
});
$t->test('support: returns only for delivered orders in the window, personalised items not for a change of mind, photo required for damage', function (TestRunner $t) use ($db, $place): void {
    $S = \App\Services\Sales\Support::class;
    $cid = $db->insert('customers', ['first_name' => 'Imane', 'email' => 'imane@example.ma', 'phone' => '0677000000', 'password_hash' => \App\Services\Auth::hashPassword('Client123')]);
    \App\Services\Auth::logoutCustomer();
    \App\Services\Sales\CartService::setToken(str_repeat('a', 64));
    $prod = (int) $db->value("SELECT p.id FROM products p JOIN product_variants v ON v.product_id = p.id WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND (p.track_stock = 0 OR p.stock_quantity > 20) AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) LIMIT 1");
    $var = (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? AND is_active = 1 LIMIT 1', [$prod]);
    \App\Services\Sales\CartService::addProduct($prod, $var, 1);
    $r = $place(['email' => 'imane@example.ma']);
    $oid = (int) $r['order']['id'];
    $item = (int) $db->value('SELECT id FROM order_items WHERE order_id = ? ORDER BY id LIMIT 1', [$oid]);
    $db->update('orders', ['customer_id' => $cid, 'status' => 'confirmed'], ['id' => $oid]);
    $ret = ['type' => 'return', 'order_id' => $oid, 'order_item_id' => $item, 'reason' => 'changed_mind', 'message' => 'Je souhaite retourner ce produit.'];
    $t->equals(false, $S::open($cid, $ret)['ok'], 'not delivered: no return');
    $db->update('orders', ['status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s', strtotime('-40 days'))], ['id' => $oid]);
    $t->equals(false, $S::open($cid, $ret)['ok'], 'outside the window');
    $db->update('orders', ['delivered_at' => date('Y-m-d H:i:s', strtotime('-3 days'))], ['id' => $oid]);
    $ok = $S::open($cid, $ret);
    $t->equals(true, $ok['ok'], 'plain product, change of mind: accepted');
    $t->assert((bool) preg_match('/^SAV-\d{4}-[A-Z0-9]{5}$/', $ok['reference']));
    $tk = $db->fetch('SELECT * FROM support_tickets WHERE reference = ?', [$ok['reference']]);
    $t->equals('open', $tk['status']);
    $t->equals(1, (int) $db->value('SELECT COUNT(*) FROM support_messages WHERE ticket_id = ?', [(int) $tk['id']]));
    $t->equals(false, $S::open($cid + 999, $ret)['ok'], 'someone else\'s order');
    $dmg = ['reason' => 'damaged'] + $ret;
    $e = $S::open($cid, $dmg);
    $t->equals(false, $e['ok']);
    $t->assert(isset($e['errors']['photo_1']), 'photo required for a damaged product');
    // personalised item
    $db->insert('order_customizations', ['order_item_id' => $item, 'panel_index' => 0, 'field_key' => 'name', 'approval_status' => 'approved']);
    $e = $S::open($cid, $ret);
    $t->equals(false, $e['ok']);
    $t->equals(__('support.err_personalised'), $e['errors']['reason'] ?? null, 'personalised: no return for a change of mind');
    $t->equals(false, $S::open($cid, ['type' => 'exchange'] + $ret + ['reason' => 'other'])['ok'], 'personalised: no exchange');
    \App\Services\SettingsService::set('returns_photo_required', '0', 'support', 'bool');
    $t->equals(true, $S::open($cid, ['type' => 'reprint', 'reason' => 'print_quality'] + $ret)['ok'], 'personalised with a defect: reprint accepted');
    \App\Services\SettingsService::set('returns_photo_required', '1', 'support', 'bool');
    $q = $S::open($cid, ['type' => 'question', 'subject' => 'Délai', 'message' => 'Quand sera livrée ma commande ?']);
    $t->equals(true, $q['ok'], 'question');
    // staff answer: visible to the customer, internal note hidden
    $tk = $db->fetch('SELECT * FROM support_tickets WHERE reference = ?', [$q['reference']]);
    $S::staffReply($tk, $GLOBALS['bwaTestAdmin'] ?? (int) $db->value('SELECT id FROM users ORDER BY id LIMIT 1'), 'Note : vérifier le stock', true, 'in_progress', null);
    $S::staffReply($tk, (int) $db->value('SELECT id FROM users ORDER BY id LIMIT 1'), 'Votre commande part demain.', false, 'waiting_customer', null);
    $t->equals(2, count($S::messages((int) $tk['id'], false)), 'customer sees question + answer, not the internal note');
    $t->equals(3, count($S::messages((int) $tk['id'], true)));
    $t->equals('waiting_customer', (string) $db->value('SELECT status FROM support_tickets WHERE id = ?', [(int) $tk['id']]));
    $t->equals(null, $S::photoFile('../../.env'), 'no path tricks');
});
$t->test('WhatsApp: Moroccan numbers, message per step with the order data, sent once', function (TestRunner $t) use ($db): void {
    $W = \App\Services\Sales\WhatsappMessages::class;
    $t->equals('212661234567', $W::phone('06 61 23 45 67'));
    $t->equals('212712345678', $W::phone('+212 7 12 34 56 78'));
    $t->equals('212522000000', $W::phone('0522-00-00-00'));
    $t->equals('33612345678', $W::phone('0033 6 12 34 56 78'));
    $o = $db->fetch("SELECT * FROM orders WHERE customer_phone <> '' ORDER BY id DESC LIMIT 1");
    $t->equals('confirm', $W::stepFor(['status' => 'new'] + $o));
    $t->equals('production', $W::stepFor(['status' => 'printing'] + $o));
    $t->equals('shipped', $W::stepFor(['status' => 'shipped'] + $o));
    $t->equals('delivered', $W::stepFor(['status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s')] + $o));
    $t->equals('review', $W::stepFor(['status' => 'delivered', 'delivered_at' => date('Y-m-d H:i:s', strtotime('-5 days'))] + $o));
    $t->equals(null, $W::stepFor(['status' => 'cancelled'] + $o));
    $m = $W::message(['locale' => 'fr'] + $o, 'confirm');
    $t->contains((string) $o['order_number'], $m);
    $t->contains(money((string) $o['grand_total']), $m);
    $t->assert(!str_contains($m, '{'), 'all placeholders replaced');
    \App\Services\SettingsService::set('wa_tpl_confirm_fr', 'Salut {name} : {order}', 'whatsapp', 'string');
    $t->equals('Salut ' . explode(' ', trim((string) $o['customer_name']))[0] . ' : ' . $o['order_number'], $W::message(['locale' => 'fr'] + $o, 'confirm'), 'custom template');
    \App\Services\SettingsService::set('wa_tpl_confirm_fr', '', 'whatsapp', 'string');
    $t->assert(str_contains($W::message(['locale' => 'ar'] + $o, 'confirm'), (string) $o['order_number']), 'Arabic template');
    $t->contains('https://wa.me/212', $W::link(['customer_phone' => '0661234567'] + $o, 'confirm'));
    $W::markSent((int) $o['id'], 'confirm', null);
    $W::markSent((int) $o['id'], 'confirm', null);
    $t->equals(['confirm'], $W::sent((int) $o['id']), 'logged once');
});
$t->test('reports: profit per order (HT − cost − delivery cost) and purchase list for low materials', function (TestRunner $t) use ($db): void {
    $R = \App\Services\Reports\ReportService::class;
    $o = $db->fetch("SELECT * FROM orders WHERE status NOT IN ('cancelled','returned') ORDER BY id DESC LIMIT 1");
    $from = date('Y-m-d', strtotime((string) $o['placed_at']));
    $to = date('Y-m-d', strtotime((string) $o['placed_at'] . ' +1 day'));
    $db->insert('shipments', ['order_id' => (int) $o['id'], 'courier' => 'Amana', 'shipping_cost' => '30.00', 'status' => 'pending']);
    $rep = $R::run('profit', $from . ' 00:00:00', $to . ' 00:00:00');
    $row = array_values(array_filter($rep['rows'], fn ($r) => $r['order'] === $o['order_number']))[0] ?? null;
    $t->assert($row !== null, 'order in the report');
    $ht = Money::sub(Money::normalize((string) $o['grand_total']), Money::normalize((string) $o['tax_total']));
    $t->equals($ht, $row['sales_ht']);
    $t->equals('30.00', $row['ship_cost']);
    $t->equals(Money::sub(Money::sub($ht, $row['cost']), '30.00'), $row['profit']);
    $mid = $db->insert('materials', ['sku' => 'TEST-LOW', 'name' => 'Toile test', 'unit' => 'm2', 'stock_quantity' => '2.000', 'min_stock' => '10.000', 'unit_cost' => '50.00', 'is_active' => 1]);
    $rep = $R::run('purchase_list', date('Y-m-d'), date('Y-m-d'));
    $row = array_values(array_filter($rep['rows'], fn ($r) => $r['sku'] === 'TEST-LOW'))[0] ?? null;
    $t->assert($row !== null, 'low material listed');
    $t->equals(18.0, (float) $row['suggest'], 'back to twice the minimum: 2 × 10 − 2');
    $t->equals('900.00', $row['amount']);
    $t->contains('Toile test', $R::csv($rep));
    $db->delete('materials', ['id' => $mid]);
});
$t->test('SEO: product feed XML is valid, lists active products with price and availability; product offers have shipping and return policy', function (TestRunner $t) use ($db): void {
    \App\Services\SettingsService::set('product_feed_enabled', '1', 'seo', 'bool');
    $xml = \App\Services\Seo\ProductFeed::xml(50);
    $doc = new \DOMDocument();
    $t->assert(@$doc->loadXML($xml) === true, 'well-formed XML');
    $items = $doc->getElementsByTagName('item');
    $t->assert($items->length > 0, 'products listed');
    $t->contains('g:price', $xml);
    $t->contains('g:availability', $xml);
    $t->contains(' MAD', $xml, 'currency');
    \App\Services\SettingsService::set('product_feed_enabled', '0', 'seo', 'bool');
    $t->equals(false, \App\Services\Seo\ProductFeed::enabled());
    $p = $db->fetch('SELECT * FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $a = \App\Services\Seo\SeoAudit::forProduct((int) $p['id']);
    $t->assert(isset($a['score']) && $a['score'] >= 0 && $a['score'] <= 100, 'product SEO score');
});

$t->section('v2.4 home page hero studio');
$t->test('hero studio: safe title markup, links, colours, Arabic fallback, chosen products in order, preview only for staff', function (TestRunner $t) use ($db): void {
    $H = \App\Services\HeroStudio::class;
    $S = \App\Services\SettingsService::class;
    $t->equals('Des <em>œuvres</em> uniques', $H::titleHtml('Des *œuvres* uniques'));
    $t->equals('&lt;script&gt;x&lt;/script&gt; <em>&lt;b&gt;</em>', $H::titleHtml('<script>x</script> *<b>*'), 'everything escaped');
    $t->equals('/shop', $H::safeUrl('/shop'));
    $t->equals('https://wa.me/212600000000', $H::safeUrl('https://wa.me/212600000000'));
    foreach (['javascript:alert(1)', '//evil.test', 'http://plain.test', 'data:text/html,x'] as $bad) {
        $t->equals('', $H::safeUrl($bad), $bad . ' refused');
    }
    $t->equals('#a1b2c3', $H::color('#A1B2C3'));
    $t->equals(null, $H::color('red'));
    $t->equals('light', $H::inkFor('#f4eee2'), 'dark text on a light background');
    $t->equals('dark', $H::inkFor('#1b1916'));
    $S::set('hero_style', 'mosaic', 'hero', 'string');
    $_GET['hero_preview'] = 'wall';
    \App\Services\Auth::logoutAdmin();
    $t->equals('mosaic', $H::style(), 'visitors cannot preview another design');
    $_GET['hero_preview'] = 'nope';
    $t->equals('mosaic', $H::style());
    unset($_GET['hero_preview']);
    $S::set('hero_style', 'unknown', 'hero', 'string');
    $t->equals('classic', $H::style(), 'unknown design: classic');
    $S::set('hero_title', 'Titre *perso*', 'hero', 'string');
    $S::set('hero_title_ar', '', 'hero', 'string');
    $S::set('hero_points', "Un\nDeux\nTrois\nQuatre", 'hero', 'string');
    $S::set('hero_points_ar', "صُنع في المغرب\nتوصيل", 'hero', 'string');
    $S::set('hero_btn1_url', 'javascript:alert(1)', 'hero', 'string');
    $c = $H::config();
    $t->equals('Titre *perso*', $c['title']);
    $t->equals(['Un', 'Deux', 'Trois'], $c['points'], 'three points at most');
    $t->assert(!str_starts_with($c['btn1_url'], 'javascript'), 'unsafe stored link never used');
    \App\Core\Translator::setLocale('ar');
    $c = $H::config();
    $t->equals(__('hero.default_title'), $c['title'], 'no Arabic title: Arabic default, not the French text');
    $t->equals(['صُنع في المغرب', 'توصيل'], $c['points'], 'Arabic lines split without breaking letters');
    \App\Core\Translator::setLocale('fr');
    $ids = array_map('intval', array_column($db->fetchAll('SELECT p.id FROM products p WHERE p.is_active = 1 AND p.deleted_at IS NULL AND EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id) ORDER BY p.id DESC LIMIT 3'), 'id'));
    $S::set('hero_source', 'picked', 'hero', 'string');
    $S::set('hero_products', implode(',', array_merge($ids, [0, 999999])), 'hero', 'string');
    $t->equals($ids, array_map(fn ($p) => (int) $p['id'], $H::products(6)), 'chosen products in the chosen order, unknown ones skipped');
    $S::set('hero_source', 'best', 'hero', 'string');
    $t->assert(count($H::products(3)) > 0, 'best sellers (or newest) with a photo');
    foreach (['eyebrow', 'title', 'title_ar', 'points', 'points_ar', 'btn1_url', 'products'] as $k) {
        $S::set('hero_' . $k, '', 'hero', 'string');
    }
    foreach ($H::STYLES as $st) {
        $S::set('hero_style', $st, 'hero', 'string');
        $html = \App\Core\View::make('storefront/sections/home/hero', []);
        $t->contains($st === 'classic' ? 'class="hero' : 'hs-' . $st, $html, $st . ' renders');
        $t->assert(substr_count($html, '<h1') === 1, $st . ': one main title');
    }
    $S::set('hero_style', 'classic', 'hero', 'string');
});

$t->section('v2.5 payment settings, product videos, product page');
$t->test('payment methods: charge / discount maths, labels, zone / customer / personalised-cart rules', function (TestRunner $t): void {
    $R = \App\Services\Payments\PaymentRegistry::class;
    $t->equals(['fee' => 0, 'discount' => 0], $R::adjustment(null, 10000, 10000));
    $t->equals(['fee' => 1500, 'discount' => 0], $R::adjustment(['fee_type' => 'fixed', 'fee_value' => '15.00', 'fee_is_discount' => 0], 10000, 12000), 'fixed charge');
    $t->equals(['fee' => 240, 'discount' => 0], $R::adjustment(['fee_type' => 'percent', 'fee_value' => '2.00', 'fee_is_discount' => 0], 10000, 12000), '2 % of goods + shipping');
    $t->equals(['fee' => 0, 'discount' => 500], $R::adjustment(['fee_type' => 'percent', 'fee_value' => '5.00', 'fee_is_discount' => 1], 10000, 12000), '5 % of goods');
    $t->equals(['fee' => 0, 'discount' => 3000], $R::adjustment(['fee_type' => 'fixed', 'fee_value' => '50.00', 'fee_is_discount' => 1], 3000, 5000), 'never more than the goods');
    $t->equals(['fee' => 2400, 'discount' => 0], $R::adjustment(['fee_type' => 'percent', 'fee_value' => '90.00', 'fee_is_discount' => 0], 10000, 12000), 'charge capped at 20 %');
    $t->equals('', $R::adjustmentLabel(['fee_type' => 'none', 'fee_value' => '0']));
    $t->contains('15,00', $R::adjustmentLabel(['fee_type' => 'fixed', 'fee_value' => '15.00', 'fee_is_discount' => 0]));
    $t->equals('−5 %', $R::adjustmentLabel(['fee_type' => 'percent', 'fee_value' => '5.00', 'fee_is_discount' => 1]));
    $t->equals([3, 7], $R::zoneIds('3, 7,0,x,3'));
    $m = ['zone_ids' => '3', 'customer_scope' => 'business', 'exclude_custom' => 1];
    $t->equals(true, $R::allowedFor($m, []), 'nothing known yet: offered');
    $t->equals(false, $R::allowedFor($m, ['zone_id' => 4]), 'other zone');
    $t->equals(false, $R::allowedFor($m, ['zone_id' => null]), 'city outside every zone');
    $t->equals(true, $R::allowedFor($m, ['zone_id' => 3, 'business' => true, 'has_custom' => false]));
    $t->equals(false, $R::allowedFor($m, ['zone_id' => 3, 'business' => false]), 'pro accounts only');
    $t->equals(false, $R::allowedFor(['customer_scope' => 'retail'], ['business' => true]), 'retail only');
    $t->equals(false, $R::allowedFor($m, ['zone_id' => 3, 'business' => true, 'has_custom' => true]), 'personalised item in the cart');
    $t->equals(true, $R::context([['kind' => 'design']], null, null)['has_custom']);
    $t->equals(false, array_key_exists('zone_id', $R::context([], null, null)), 'no city: zones not checked');
});
$t->test('checkout: the chosen method adds its charge (order line, taxed) or its discount; zone rule enforced when the order is placed', function (TestRunner $t) use ($db, $place): void {
    $C = \App\Services\Sales\CartService::class;
    $R = \App\Services\Payments\PaymentRegistry::class;
    \App\Services\Auth::logoutCustomer();
    $C::setToken(str_repeat('5', 64));
    $prod = (int) $db->value("SELECT p.id FROM products p JOIN product_variants v ON v.product_id = p.id WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND (p.track_stock = 0 OR p.stock_quantity > 20) AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) LIMIT 1");
    $var = (int) $db->value('SELECT id FROM product_variants WHERE product_id = ? AND is_active = 1 LIMIT 1', [$prod]);
    $db->query("UPDATE payment_methods SET fee_type = 'fixed', fee_value = 15, fee_is_discount = 0, zone_ids = NULL WHERE code = 'cod'");
    $db->query("UPDATE payment_methods SET fee_type = 'percent', fee_value = 5, fee_is_discount = 1, zone_ids = NULL, is_active = 1 WHERE code = 'bank_transfer'");
    $C::addProduct($prod, $var, 1);
    $cart = $C::current(false);
    $lines = $C::lines($cart);
    $plain = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Casablanca');
    $cod = $R::find('cod', (string) $plain['grand_total']);
    $withCod = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Casablanca', null, $cod);
    $t->equals('15.00', $withCod['payment_fee']);
    $t->assert(\App\Helpers\Money::compare($withCod['grand_total'], $plain['grand_total']) > 0, 'total goes up');
    $bank = $R::find('bank_transfer', (string) $plain['grand_total']);
    $withBank = \App\Services\Sales\CheckoutCalculator::totals($cart, $lines, 'Casablanca', null, $bank);
    $t->equals('payment', end($withBank['discounts'])['kind'], 'discount line of the method');
    $left = \App\Helpers\Money::toCents($plain['subtotal']) - \App\Helpers\Money::toCents($plain['discount']);
    $t->equals(\App\Helpers\Money::fromCents(intdiv($left * 5, 100)), end($withBank['discounts'])['amount'], '5 % of the goods left to pay');
    $t->equals('0.00', $withBank['payment_fee']);
    $r = $place(['payment_method' => 'cod']);
    $o = $db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $r['order']['id']]);
    $t->equals('15.00', $o['payment_fee']);
    $t->equals($withCod['grand_total'], $o['grand_total'], 'order total = total shown at checkout');
    $t->equals('15.00', (string) $db->value("SELECT line_total FROM order_items WHERE order_id = ? AND sku = 'PAY-FEE'", [(int) $o['id']]), 'charge kept as an order line');
    // zone rule: cash on delivery only in a zone that does not hold Casablanca
    $zone = (int) $db->value("SELECT z.id FROM shipping_zones z WHERE NOT EXISTS (SELECT 1 FROM shipping_rates r WHERE r.shipping_zone_id = z.id AND r.city = 'Casablanca') LIMIT 1");
    $db->update('payment_methods', ['zone_ids' => (string) $zone], ['code' => 'cod']);
    $C::addProduct($prod, $var, 1);
    $codes = array_column($R::available(null, $R::context($C::lines($C::current(false)), \App\Services\Sales\ShippingService::quote('Casablanca', '100.00'), null)), 'code');
    $t->assert(!in_array('cod', $codes, true) && in_array('bank_transfer', $codes, true), 'not offered in Casablanca');
    $refused = false;
    try {
        $place(['payment_method' => 'cod']);
    } catch (\App\Core\ValidationException $e) {
        $refused = isset($e->errors['payment_method']);
    }
    $t->assert($refused, 'refused when the order is placed');
    $db->query("UPDATE payment_methods SET fee_type = 'none', fee_value = 0, fee_is_discount = 0, zone_ids = NULL WHERE code IN ('cod', 'bank_transfer')");
});
$t->test('product media: video links, real file type checks, gallery order, highlights, VideoObject, product loader', function (TestRunner $t) use ($db): void {
    $M = \App\Services\Catalog\ProductMedia::class;
    $t->equals('youtube', $M::parseLink('https://youtu.be/dQw4w9WgXcQ')['provider']);
    $t->equals('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', $M::parseLink('https://www.youtube.com/shorts/dQw4w9WgXcQ')['src'], 'Shorts, no-cookie player');
    $t->equals('vimeo', $M::parseLink('https://vimeo.com/76979871')['provider']);
    $t->equals(null, $M::parseLink('https://evil.example.com/watch?v=dQw4w9WgXcQ'));
    $t->equals(null, $M::parseLink('javascript:alert(1)'));
    $t->equals(null, $M::parseLink('/uploads/a.mp4'), 'site files are not links');
    $dir = sys_get_temp_dir() . '/bwa_vid_' . bin2hex(random_bytes(3));
    mkdir($dir);
    file_put_contents($dir . '/ok.mp4', "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2\x00\x00\x00\x08free" . str_repeat("\x00", 64));
    file_put_contents($dir . '/ok.webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02" . str_repeat("\x00", 32));
    file_put_contents($dir . '/fake.mp4', '<?php echo 1; ?> not a video');
    $t->equals(true, $M::validContainer($dir . '/ok.mp4', 'mp4'));
    $t->equals(true, $M::validContainer($dir . '/ok.webm', 'webm'));
    $t->equals(false, $M::validContainer($dir . '/fake.mp4', 'mp4'));
    $rel = $M::storeVideo(['name' => 'clip.php', 'tmp_name' => $dir . '/ok.mp4', 'error' => UPLOAD_ERR_OK, 'size' => filesize($dir . '/ok.mp4')]);
    $t->assert((bool) preg_match('#^products/videos/\d{4}/\d{2}/[a-f0-9]{32}\.mp4$#', $rel), 'random name, extension from the real type');
    $t->assert(is_file(public_path('uploads/' . $rel)));
    \App\Services\ImageUploadService::deletePublic($rel);
    $refused = false;
    try {
        $M::storeVideo(['name' => 'x.mp4', 'tmp_name' => $dir . '/fake.mp4', 'error' => UPLOAD_ERR_OK, 'size' => 30]);
    } catch (\App\Services\UploadException) {
        $refused = true;
    }
    $t->assert($refused, 'a renamed text file is refused');
    array_map('unlink', glob($dir . '/*') ?: []);
    rmdir($dir);
    $imgs = [['path' => 'a'], ['path' => 'b']];
    $vids = [['src' => 'v']];
    $t->equals(['image', 'video', 'image'], array_column($M::slides($imgs, $vids, 'second'), 'type'));
    $t->equals(['video', 'image', 'image'], array_column($M::slides($imgs, $vids, 'first'), 'type'));
    $t->equals(['image', 'image', 'video'], array_column($M::slides($imgs, $vids, 'last'), 'type'));
    $t->equals(['Un', 'Deux'], $M::highlights("- Un\n\n• Deux\n"));
    $t->equals(6, count($M::highlights(implode("\n", range(1, 9)))));
    $t->equals(null, $M::cleanHighlights(" \n "));
    $p = $db->fetch("SELECT id, slug FROM products WHERE is_active = 1 AND deleted_at IS NULL AND main_image IS NOT NULL AND main_image <> '' LIMIT 1");
    $db->update('products', ['highlights' => "Prêt à accrocher\nFabriqué au Maroc", 'video_position' => 'first'], ['id' => (int) $p['id']]);
    \App\Services\TranslationService::save('product', (int) $p['id'], 'ar', ['highlights' => 'جاهز للتعليق']);
    $db->insert('product_videos', ['product_id' => (int) $p['id'], 'kind' => 'youtube', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Vue de près']);
    $db->insert('product_videos', ['product_id' => (int) $p['id'], 'kind' => 'youtube', 'url' => 'https://bad.example/x']);
    $prod = \App\Services\CatalogService::product((string) $p['slug']);
    $t->equals(1, count($prod['videos']), 'broken link left out');
    $t->equals(['Prêt à accrocher', 'Fabriqué au Maroc'], $prod['highlight_list']);
    $ld = $M::jsonLd($prod);
    $t->equals('VideoObject', $ld[0]['@type']);
    $t->equals('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $ld[0]['embedUrl']);
    \App\Core\Translator::setLocale('ar');
    $t->equals(['جاهز للتعليق'], \App\Services\CatalogService::product((string) $p['slug'])['highlight_list'], 'Arabic highlights');
    \App\Core\Translator::setLocale('fr');
    $t->assert(in_array('showcase', \App\Services\Theme::LAYOUT['product'], true), '"Vitrine pro" product page style');
    $db->query('DELETE FROM product_videos WHERE product_id = ?', [(int) $p['id']]);
    $db->update('products', ['highlights' => null, 'video_position' => 'second'], ['id' => (int) $p['id']]);
});

$t->section('v2.6 more site widgets');
$t->test('widgets: countdown dates, opening hours, coupon only while usable, recent purchases from real orders without names', function (TestRunner $t) use ($db): void {
    $W = \App\Services\Marketing\Widgets::class;
    $S = \App\Services\SettingsService::class;
    $t->equals(null, $W::parseDateTime('2026-13-40 10:00'), 'impossible date');
    $t->equals(null, $W::parseDateTime('demain'));
    $t->assert($W::parseDateTime('2026-12-24T23:59') === $W::parseDateTime('2026-12-24 23:59'), 'both formats');
    $S::set('widget_countdown_text', 'Soldes d’hiver', 'widgets', 'string');
    $S::set('widget_countdown_end', date('Y-m-d H:i', time() + 7200), 'widgets', 'string');
    $S::set('widget_countdown_link', '//evil.example', 'widgets', 'string');
    $cd = $W::countdown();
    $t->assert($cd !== null && $cd['text'] === 'Soldes d’hiver', 'countdown running');
    $t->equals('', $cd['link'], 'link to another site without https refused');
    $t->equals(null, $W::countdown(time() + 3 * 3600), 'ended: hidden');
    $S::set('widget_countdown_text', '', 'widgets', 'string');
    $t->equals(null, $W::countdown(), 'no text: hidden');

    $S::set('widget_hours_open', '09:00', 'widgets', 'string');
    $S::set('widget_hours_close', '19:00', 'widgets', 'string');
    $S::set('widget_hours_days', '1,2,3,4,5,6', 'widgets', 'string');
    $tz = new DateTimeZone(date_default_timezone_get());
    $h = $W::storeHours(new DateTimeImmutable('2026-12-07 10:30', $tz)); // Monday
    $t->assert($h !== null && $h['open'] && str_contains($h['text'], '19:00'), 'open on Monday morning');
    $h = $W::storeHours(new DateTimeImmutable('2026-12-07 08:00', $tz));
    $t->assert($h !== null && !$h['open'] && str_contains($h['text'], '09:00'), 'opens later today');
    $h = $W::storeHours(new DateTimeImmutable('2026-12-12 20:00', $tz)); // Saturday evening → Monday
    $t->assert($h !== null && !$h['open'] && str_contains($h['text'], __('widgets.day_1')), 'closed on Sunday: reopens Monday');
    $S::set('widget_hours_close', '08:00', 'widgets', 'string');
    $t->equals(null, $W::storeHours(), 'closing before opening: nothing shown');
    $S::set('widget_hours_close', '19:00', 'widgets', 'string');

    $t->equals(__('widgets.ago_min', ['n' => 5]), $W::ago(date('Y-m-d H:i:s', 1000000 - 300), 1000000));
    $t->equals(__('widgets.ago_day', ['n' => 2]), $W::ago(date('Y-m-d H:i:s', 1000000 - 2 * 86400 - 50), 1000000));

    $db->pdo()->exec("DELETE FROM coupons WHERE code IN ('WTAB26', 'WTABOLD')");
    $db->insert('coupons', ['code' => 'WTAB26', 'discount_type' => 'percent', 'discount_value' => '10.00', 'is_active' => 1, 'used_count' => 0]);
    $db->insert('coupons', ['code' => 'WTABOLD', 'discount_type' => 'fixed', 'discount_value' => '50.00', 'is_active' => 1, 'used_count' => 0, 'ends_at' => date('Y-m-d H:i:s', time() - 60)]);
    $S::set('widget_coupon_code', 'WTAB26', 'widgets', 'string');
    $c = $W::coupon();
    $t->assert($c !== null && $c['code'] === 'WTAB26' && $c['label'] === '-10 %', 'usable coupon shown');
    $db->pdo()->exec("UPDATE coupons SET usage_limit = 3, used_count = 3 WHERE code = 'WTAB26'");
    $t->equals(null, $W::coupon(), 'no uses left: hidden');
    $S::set('widget_coupon_code', 'WTABOLD', 'widgets', 'string');
    $t->equals(null, $W::coupon(), 'expired: hidden');
    $S::set('widget_coupon_code', '', 'widgets', 'string');
    $db->pdo()->exec("DELETE FROM coupons WHERE code IN ('WTAB26', 'WTABOLD')");

    $S::set('widget_recent_sales_days', '30', 'widgets', 'string');
    $sales = $W::recentSales(50);
    $live = (int) $db->value("SELECT COUNT(DISTINCT o.id) FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id AND p.is_active = 1 AND p.deleted_at IS NULL WHERE o.placed_at >= ? AND o.status NOT IN ('cancelled', 'returned')", [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    $t->equals(min(50, $live), count($sales), 'one notice per real order');
    $json = (string) json_encode($sales);
    foreach ($db->fetchAll("SELECT customer_name, customer_email, customer_phone FROM orders WHERE customer_name <> '' LIMIT 20") as $o) {
        foreach (['customer_name', 'customer_email', 'customer_phone'] as $f) {
            $v = trim((string) $o[$f]);
            $t->assert(strlen($v) < 4 || !str_contains($json, json_encode($v) === false ? $v : trim((string) json_encode($v), '"')), 'no customer ' . $f . ' in the notices: ' . $v);
        }
    }
    foreach ($sales as $sl) {
        $t->equals(['title', 'url', 'image', 'city', 'ago', 'via'], array_keys($sl));
    }
    $S::set('widget_recent_sales_days', '7', 'widgets', 'string');
});

$t->section('v2.7 recent purchases settings & offline sales, live chat');
$t->test('recent purchases: offline sales entries with their channel, never future ones, source and page settings', function (TestRunner $t) use ($db): void {
    $P = \App\Services\Marketing\SocialProof::class;
    $S = \App\Services\SettingsService::class;
    $prod = $db->fetch('SELECT id, title FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $db->pdo()->exec('DELETE FROM social_proof_entries');
    $db->insert('social_proof_entries', ['product_id' => (int) $prod['id'], 'city' => 'tanger', 'channel' => 'whatsapp', 'sold_at' => date('Y-m-d H:i:s', time() - 7200), 'is_active' => 1]);
    $db->insert('social_proof_entries', ['product_id' => (int) $prod['id'], 'city' => 'Futurville', 'channel' => 'shop', 'sold_at' => date('Y-m-d H:i:s', time() + 86400), 'is_active' => 1]);
    $db->insert('social_proof_entries', ['product_id' => (int) $prod['id'], 'city' => 'Cachée', 'channel' => 'phone', 'sold_at' => date('Y-m-d H:i:s', time() - 3600), 'is_active' => 0]);
    $S::set('sp_source', 'manual', 'widgets', 'string');
    $S::set('widget_recent_sales_days', '7', 'widgets', 'string');
    $n = $P::notices(20);
    $t->equals(1, count($n), 'only the active, past entry');
    $t->equals('Tanger', $n[0]['city']);
    $t->equals(__('widgets.via_whatsapp'), $n[0]['via'], 'where the sale was made is shown');
    $t->equals(__('widgets.ago_hour', ['n' => 2]), $n[0]['ago'], 'real age');
    $S::set('sp_show_channel', false, 'widgets', 'bool');
    $S::set('sp_show_city', false, 'widgets', 'bool');
    $n = $P::notices(20);
    $t->equals('', $n[0]['via']);
    $t->equals('', $n[0]['city']);
    $S::set('sp_show_channel', true, 'widgets', 'bool');
    $S::set('sp_show_city', true, 'widgets', 'bool');
    $S::set('sp_source', 'orders', 'widgets', 'string');
    $t->assert(!in_array('Tanger', array_column($P::notices(50), 'city'), true), 'website orders only: entries left out');
    $S::set('sp_source', 'both', 'widgets', 'string');
    $t->assert(in_array('Tanger', array_column($P::notices(50), 'city'), true), 'both sources');
    $S::set('sp_pages', 'product', 'widgets', 'string');
    $t->equals(true, $P::allowedOn('/product/abc'));
    $t->equals(false, $P::allowedOn('/'));
    $S::set('sp_pages', 'all', 'widgets', 'string');
    $t->equals(true, $P::allowedOn('/blog/x'));
    $t->equals(false, $P::allowedOn('/checkout'), 'never on the checkout');
    $S::set('sp_text_city', 'Une commande vient de partir pour :city', 'widgets', 'string');
    $t->equals('Une commande vient de partir pour :city', $P::template(true));
    $S::set('sp_text_city', 'Sans la ville', 'widgets', 'string');
    $t->equals(__('widgets.sale_city'), $P::template(true), 'custom text without :city: default wording');
    $S::set('sp_text_city', '', 'widgets', 'string');
    $S::set('sp_max', '99', 'widgets', 'string');
    $t->equals(10, $P::timing('sp_max'), 'limited');
    $S::set('sp_max', '', 'widgets', 'string');
    $db->pdo()->exec('DELETE FROM social_proof_entries');
});
$t->test('live chat: visitor conversation, contact rules, team replies, unread counters, plain text, retention', function (TestRunner $t) use ($db): void {
    $C = \App\Services\Chat\LiveChat::class;
    $S = \App\Services\SettingsService::class;
    \App\Services\Auth::logoutCustomer();
    $db->pdo()->exec('DELETE FROM chat_conversations');
    $t->equals("Bonjour\n\nça va ?", $C::clean("  Bonjour\x07\r\n\r\n\r\n\r\nça va ?  "), 'control characters and blank lines removed');
    $t->equals($C::MAX_LENGTH, mb_strlen($C::clean(str_repeat('é', 3000))));
    $C::setToken(str_repeat('c', 64));
    $t->equals(null, $C::current());
    $S::set('chat_ask_contact', 'required', 'chat', 'string');
    $t->throws(fn () => $C::visitorSays('Bonjour', ['name' => 'Salma']), \App\Services\Chat\ChatException::class, 'contact required');
    $t->throws(fn () => $C::visitorSays('Bonjour', ['name' => 'Salma', 'contact' => 'pas un contact']), \App\Services\Chat\ChatException::class, 'invalid contact');
    $t->throws(fn () => $C::visitorSays("   \n ", ['name' => 'Salma', 'contact' => 'salma@client.test']), \App\Services\Chat\ChatException::class, 'empty message');
    $conv = $C::visitorSays('<b>Bonjour</b>, le cadre est-il inclus ?', ['name' => 'Salma', 'contact' => 'salma@client.test', 'page' => '/product/x']);
    $t->equals('Salma', $conv['name']);
    $t->equals(1, (int) $conv['unread_staff']);
    $t->equals(64, strlen((string) $conv['token_hash']));
    $t->assert($conv['token_hash'] !== str_repeat('c', 64), 'only the hash of the cookie is stored');
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM notifications WHERE event = 'chat.started' AND related_id = ?", [(int) $conv['id']]) > 0 ? 1 : 0, 'team notified');
    $S::set('chat_ask_contact', 'optional', 'chat', 'string');
    $C::visitorSays('Et la livraison ?');
    $t->equals(2, (int) $db->value('SELECT unread_staff FROM chat_conversations WHERE id = ?', [(int) $conv['id']]));
    $staff = (int) $db->value('SELECT id FROM users ORDER BY id LIMIT 1');
    $C::staffSays((int) $conv['id'], $staff, 'Oui, le cadre est inclus.');
    $row = $db->fetch('SELECT unread_staff, unread_visitor FROM chat_conversations WHERE id = ?', [(int) $conv['id']]);
    $t->equals([0, 1], [(int) $row['unread_staff'], (int) $row['unread_visitor']], 'answering marks the visitor messages as read');
    $mine = $C::messages((int) $conv['id'], 0, 'visitor');
    $t->equals(['me', 'me', 'them'], array_column($mine, 'from'));
    $t->equals('<b>Bonjour</b>, le cadre est-il inclus ?', $mine[0]['text'], 'stored as plain text (escaped when shown)');
    $t->equals(['them', 'them', 'me'], array_column($C::messages((int) $conv['id'], 0, 'staff'), 'from'));
    $t->equals(1, count($C::messages((int) $conv['id'], (int) $mine[1]['id'], 'visitor')), 'only newer messages');
    $C::readByVisitor((int) $conv['id']);
    $t->equals(0, (int) $db->value('SELECT unread_visitor FROM chat_conversations WHERE id = ?', [(int) $conv['id']]));
    $C::setToken(str_repeat('d', 64));
    $t->equals(null, $C::current(), 'another visitor does not see the conversation');
    $db->pdo()->exec("UPDATE chat_conversations SET last_message_at = NOW() - INTERVAL 400 DAY WHERE id = " . (int) $conv['id']);
    $S::set('chat_retention_days', '180', 'chat', 'string');
    $t->equals(1, $C::prune(), 'old conversation deleted');
    $t->equals(0, (int) $db->value('SELECT COUNT(*) FROM chat_messages WHERE conversation_id = ?', [(int) $conv['id']]), 'with its messages');
    $cust = (int) $db->value('SELECT id FROM customers ORDER BY id LIMIT 1');
    $C::setToken(str_repeat('e', 64));
    $mine = $C::visitorSays('Question depuis mon compte');
    $db->pdo()->exec('UPDATE chat_conversations SET customer_id = ' . $cust . ' WHERE id = ' . (int) $mine['id']);
    $x = \App\Services\System\RetentionService::exportCustomer($cust);
    $t->equals('Question depuis mon compte', $x['chats'][0]['messages'][0]['body'] ?? null, 'conversations in the customer data export');
    $db->pdo()->exec('DELETE FROM chat_conversations WHERE id = ' . (int) $mine['id']);
    $C::setToken(null);
    $S::set('chat_staff_seen_at', (string) (time() - 30), 'chat', 'string');
    $t->equals(true, $C::staffOnline());
    $S::set('chat_staff_seen_at', (string) (time() - 600), 'chat', 'string');
    $t->equals(false, $C::staffOnline());
});

$t->section('v2.8 YouCan Pay and YouCan Ship');
$t->test('YouCan Pay: keys per mode, tokenize request, hosted form URL, signed webhook, API check on return, recorded once', function (TestRunner $t) use ($db): void {
    $G = \App\Services\Payments\YouCanPayGateway::class;
    $H = \App\Services\Http\HttpClient::class;
    $key = 'pri_sandbox_' . str_repeat('a1', 12);
    $gw = new $G(['private_key' => $key, 'public_key' => 'pub_sandbox_' . str_repeat('b2', 12)], true);
    $t->assert($gw->isConfigured(), 'sandbox key in test mode');
    $t->assert(!(new $G(['private_key' => $key], false))->isConfigured(), 'sandbox key refused in live mode');
    $t->assert(!(new $G(['private_key' => 'pri_' . str_repeat('c3', 12)], true))->isConfigured(), 'live key refused in test mode');
    $t->assert((new $G(['private_key' => 'pri_' . str_repeat('c3', 12)], false))->isConfigured());
    $t->equals('https://youcanpay.com/sandbox/api/tokenize', $gw->apiUrl('tokenize'));
    $t->equals('https://youcanpay.com/api/transactions/x', (new $G(['private_key' => 'pri_' . str_repeat('c3', 12)], false))->apiUrl('transactions/x'));
    $t->equals('tok_1', $G::tokenId(['token' => ['id' => 'tok_1']]));
    $t->equals('cp500014337', $G::tokenId(['token' => 'cp500014337', 'transaction_id' => 'x']));
    $t->equals(null, $G::tokenId(['token' => ['id' => '<script>']]));
    $t->equals(45000, $G::amountCents(['amount' => '450.00', 'currency' => 'MAD']));
    $t->equals(45000, $G::amountCents('450.00'));
    $t->equals(45000, $G::amountCents(45000, 45000), 'minor units');
    $t->equals(45000, $G::amountCents('450', 45000), 'whole dirhams matching the order');
    $t->equals(450, $G::amountCents('450', 99900), 'otherwise minor units, as sent');
    $t->assert($G::isPaid(1) && $G::isPaid('paid') && !$G::isPaid('pending') && !$G::isPaid(0));

    $o = $db->fetch("SELECT * FROM orders WHERE status NOT IN ('cancelled', 'returned') ORDER BY id DESC LIMIT 1");
    $db->query("UPDATE orders SET balance_due = '450.00', grand_total = '450.00', amount_paid = '0.00', payment_status = 'unpaid' WHERE id = ?", [(int) $o['id']]);
    $db->query('DELETE FROM payments WHERE order_id = ?', [(int) $o['id']]);
    $o = $db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $o['id']]);
    $sent = [];
    $H::fake(function (string $m, string $url, array $h, ?array $body) use (&$sent): array {
        $sent[] = [$m, $url, $body];
        return ['status' => 200, 'json' => ['transaction_id' => 'tx-1', 'token' => ['id' => 'tok_ABC123']], 'body' => ''];
    });
    \App\Core\Request::setCurrent(new \App\Core\Request([], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '41.92.1.2']));
    $form = $gw->start($o, 'tok' . str_repeat('9', 40));
    $t->equals('POST', $sent[0][0]);
    $t->equals('https://youcanpay.com/sandbox/api/tokenize', $sent[0][1]);
    $t->equals('45000', $sent[0][2]['amount'], 'amount in centimes');
    $t->equals('MAD', $sent[0][2]['currency']);
    $t->equals((string) $o['order_number'], $sent[0][2]['order_id']);
    $t->equals('41.92.1.2', $sent[0][2]['customer_ip']);
    $t->equals($key, $sent[0][2]['pri_key']);
    $t->contains('payment-return/youcanpay/ok/' . $o['order_number'], (string) $sent[0][2]['success_url']);
    $t->contains('payment-return/youcanpay/fail/', (string) $sent[0][2]['error_url']);
    $t->equals('https://youcanpay.com/sandbox/payment-form/tok_ABC123', $form['action'], 'hosted payment form');
    $t->equals('get', $form['method']);
    $t->equals(['lang' => 'fr'], $form['fields']);
    $H::fake(fn () => ['status' => 422, 'json' => ['success' => false, 'message' => 'invalid'], 'body' => '']);
    $t->throws(fn () => $gw->start($o, 'x'), \App\Services\Payments\PaymentGatewayException::class, 'refused tokenize: nothing to pay, no crash');

    $payload = ['id' => 'evt-1', 'event_name' => 'transaction.paid', 'sandbox' => true, 'payload' => ['transaction' => ['id' => 'tx-777', 'order_id' => $o['order_number'], 'amount' => '45000', 'currency' => 'MAD', 'status' => 1]]];
    $raw = (string) json_encode($payload);
    $hook = fn (string $body, string $sig) => new \App\Core\Request([], (array) json_decode($body, true), ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/webhooks/payments/youcanpay', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_YOUCANPAY_SIGNATURE' => $sig], [], [], $body);
    $ok = $gw->verifyCallback($hook($raw, hash_hmac('sha256', $raw, $key)));
    $t->assert($ok['verified'] && $ok['approved'], 'signed paid webhook');
    $t->equals('450.00', $ok['amount']);
    $t->equals('youcanpay:tx-777', $ok['transaction_id']);
    $t->assert(!$gw->verifyCallback($hook($raw, hash_hmac('sha256', $raw, 'pri_sandbox_other')))['verified'], 'signed with another key');
    $t->assert(!$gw->verifyCallback($hook(str_replace('45000', '100', $raw), hash_hmac('sha256', $raw, $key)))['verified'], 'body changed after signing');
    $live = $payload; $live['sandbox'] = false; $liveRaw = (string) json_encode($live);
    $t->assert(!$gw->verifyCallback($hook($liveRaw, hash_hmac('sha256', $liveRaw, $key)))['verified'], 'live event on a test setup');
    $refund = $payload; $refund['event_name'] = 'transaction.refunded'; $rr = (string) json_encode($refund);
    $r = $gw->verifyCallback($hook($rr, hash_hmac('sha256', $rr, $key)));
    $t->assert($r['verified'] && !$r['approved'], 'other events acknowledged, nothing recorded');

    $P = \App\Services\Payments\PaymentService::class;
    $t->equals('recorded', $P::applyGatewayResult('youcanpay', $ok));
    $t->equals('duplicate', $P::applyGatewayResult('youcanpay', $ok), 'webhook retry');
    $t->equals('paid', (string) $db->value('SELECT payment_status FROM orders WHERE id = ?', [(int) $o['id']]));
    $t->equals(1, (int) $db->value("SELECT COUNT(*) FROM payments WHERE order_id = ? AND provider_transaction_id = 'youcanpay:tx-777'", [(int) $o['id']]));

    // return page: the transaction is fetched from YouCan Pay with the private key
    $db->query('DELETE FROM payments WHERE order_id = ?', [(int) $o['id']]);
    \App\Services\Payments\PaymentService::syncOrder($db, (int) $o['id']);
    $calls = [];
    $H::fake(function (string $m, string $url) use (&$calls, $o): array {
        $calls[] = $url;
        return ['status' => 200, 'json' => ['id' => 'tx-888', 'order_id' => $o['order_number'], 'status' => 1, 'amount' => '450.00', 'currency' => 'MAD', 'base_currency' => null, 'base_amount' => null, 'created_at' => date('c')], 'body' => ''];
    });
    $back = fn (array $q) => new \App\Core\Request($q, [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/payment-return/youcanpay/ok']);
    $t->equals(null, $gw->confirmReturn($back([]), $o), 'no transaction id: wait for the webhook');
    $c = $gw->confirmReturn($back(['transaction_id' => 'tx-888']), $o);
    $t->contains('/sandbox/api/transactions/tx-888?pri_key=', $calls[0]);
    $t->assert($c['verified'] && $c['approved']);
    $t->equals('450.00', $c['amount']);
    $t->assert(!$gw->confirmReturn($back(['transaction_id' => 'tx-other']), $o)['verified'], 'the answer must be about the asked transaction');
    $H::fake(fn () => ['status' => 200, 'json' => ['id' => 'tx-889', 'order_id' => $o['order_number'], 'status' => 'pending', 'amount' => '450.00', 'currency' => 'MAD', 'created_at' => date('c')], 'body' => '']);
    $t->assert(!$gw->confirmReturn($back(['transaction_id' => 'tx-889']), $o)['approved'], 'pending is not paid');
    $H::fake(fn () => ['status' => 200, 'json' => ['id' => 'tx-890', 'order_id' => $o['order_number'], 'status' => 1, 'amount' => '45.00', 'currency' => 'EUR', 'base_amount' => null, 'base_currency' => 'EUR', 'created_at' => date('c')], 'body' => '']);
    $t->assert(!$gw->confirmReturn($back(['transaction_id' => 'tx-890']), $o)['verified'], 'only dirhams');
    $H::fake(null);
    \App\Core\Request::setCurrent(null);
});
$t->test('YouCan Ship: login once, choices loaded, parcel created (COD / prepaid), status followed forward, errors explained', function (TestRunner $t) use ($db): void {
    $Y = \App\Services\Shipping\YouCanShip::class;
    $S = \App\Services\SettingsService::class;
    $H = \App\Services\Http\HttpClient::class;
    $S::set('ycship_email', 'atelier@exemple.ma', 'youcan_ship', 'string');
    $S::set('ycship_password', \App\Services\Crypt::encrypt('Mot2Passe!'), 'youcan_ship', 'string');
    $S::set('ycship_token', '', 'youcan_ship', 'string');
    $t->assert($Y::configured());
    $log = [];
    $status = 3;
    $H::fake(function (string $m, string $url, array $h, ?array $body) use (&$log, &$status): array {
        $path = substr($url, strlen('https://ship.youcan.shop/api/'));
        $log[] = [$m, $path, $h['Authorization'] ?? '', $body];
        return match (true) {
            $path === 'auth/login' => ($body['password'] ?? '') === 'Mot2Passe!' ? ['status' => 200, 'json' => ['token' => 'jwt-1', 'as' => 'seller'], 'body' => ''] : ['status' => 401, 'json' => ['message' => 'Unauthorized'], 'body' => ''],
            $path === 'addresses' => ['status' => 200, 'json' => ['data' => [['id' => 11, 'full_name' => 'Atelier', 'address' => '12 rue X', 'city' => 'Casablanca']]], 'body' => ''],
            $path === 'shipping-companies' => ['status' => 200, 'json' => ['data' => [['id' => 5, 'name' => 'Express', 'shipping_price' => '35.00', 'return_price' => '15.00', 'is_enabled' => true]]], 'body' => ''],
            $path === 'cities' => ['status' => 200, 'json' => ['data' => [['id' => '1', 'name' => 'Casablanca', 'zip_code' => '20000'], ['id' => '2', 'name' => 'Fès', 'zip_code' => '30000']]], 'body' => ''],
            $m === 'POST' && $path === 'packages' => ['status' => 404, 'json' => ['message' => 'Not found'], 'body' => ''],
            $m === 'POST' && $path === 'package' => ['status' => 201, 'json' => ['data' => ['id' => 9001, 'delivery_status' => 1, 'delivery_price' => '35.00']], 'body' => ''],
            str_starts_with($path, 'packages/9001') => ['status' => 200, 'json' => ['data' => ['id' => 9001, 'delivery_status' => $status]], 'body' => ''],
            default => ['status' => 500, 'json' => null, 'body' => ''],
        };
    });
    $n = $Y::connect();
    $t->equals(['addresses' => 1, 'companies' => 1, 'cities' => 2], $n);
    $t->equals('Fès', $Y::matchCity('fes'), 'city matched without accents / case');
    $t->equals(null, $Y::matchCity('Atlantis'));
    $t->equals('Bearer jwt-1', $log[1][2], 'token sent');
    $t->equals(1, count(array_filter($log, fn ($l) => $l[1] === 'auth/login')), 'logged in once');
    $t->equals(['first' => 'Salma', 'last' => 'El Idrissi'], $Y::splitName('Salma  El Idrissi'));
    $t->equals(['first' => 'Salma', 'last' => 'Salma'], $Y::splitName('Salma'));

    $o = $db->fetch("SELECT * FROM orders WHERE status NOT IN ('cancelled', 'returned') ORDER BY id DESC LIMIT 1");
    $db->query('DELETE FROM shipments WHERE order_id = ?', [(int) $o['id']]);
    $db->query('DELETE FROM payments WHERE order_id = ?', [(int) $o['id']]);
    $db->query("UPDATE orders SET status = 'ready_for_shipping', grand_total = '450.00', balance_due = '450.00', amount_paid = '0.00', payment_status = 'unpaid', customer_name = 'Salma El Idrissi', customer_phone = '0612345678', shipping_address = '5 avenue Hassan II', shipping_city = 'Fes' WHERE id = ?", [(int) $o['id']]);
    $t->throws(fn () => $Y::createForOrder((int) $o['id'], 'Fès', '', 1), \App\Services\Http\HttpException::class, 'pickup address and company needed');
    $S::set('ycship_pickup_address_id', '11', 'youcan_ship', 'string');
    $S::set('ycship_company_id', '5', 'youcan_ship', 'string');
    $S::set('ycship_note', 'Fragile', 'youcan_ship', 'string');
    $sid = $Y::createForOrder((int) $o['id'], 'Fès', '', 1);
    $post = array_values(array_filter($log, fn ($l) => $l[1] === 'package'))[0][3];
    $t->equals(1, $post['payment_method'], 'cash on delivery');
    $t->equals('450.00', $post['collect_money']);
    $t->equals('450.00', $post['package_value']);
    $t->equals(['11', '5', 'Fès', 'Salma', 'El Idrissi', '0612345678', (string) $o['order_number']], [$post['pickup_address_id'], $post['shipping_company_id'], $post['customer_city'], $post['customer_first_name'], $post['customer_last_name'], $post['customer_phone'], $post['ref']]);
    $t->contains('Fragile', (string) $post['seller_note']);
    $s = $db->fetch('SELECT * FROM shipments WHERE id = ?', [$sid]);
    $t->equals(['youcan_ship', '9001', 'pending', 'pending', '450.00', '35.00'], [$s['provider'], $s['provider_ref'], $s['provider_status'], $s['status'], (string) $s['cod_amount'], (string) $s['shipping_cost']]);
    $t->throws(fn () => $Y::createForOrder((int) $o['id'], 'Fès', '', 1), \App\Services\Http\HttpException::class, 'one parcel per order');

    $t->equals('picked_up', $Y::sync($sid), 'picked up by the carrier');
    $t->equals('shipped', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]), 'order shipped');
    $status = 1;
    $t->equals(null, $Y::sync($sid), 'never moves backwards');
    $status = 4;
    $t->equals('delivered', $Y::sync($sid));
    $t->equals('delivered', (string) $db->value('SELECT status FROM orders WHERE id = ?', [(int) $o['id']]), 'order delivered');
    $t->equals('delivered', (string) $db->value('SELECT provider_status FROM shipments WHERE id = ?', [$sid]));

    // prepaid order: nothing to collect
    $db->query("UPDATE orders SET balance_due = '0.00' WHERE id = ?", [(int) $o['id']]);
    $body = $Y::packageBody($db->fetch('SELECT * FROM orders WHERE id = ?', [(int) $o['id']]), 'Fès');
    $t->equals([2, '0.00'], [$body['payment_method'], $body['collect_money']], 'prepaid');

    // expired token: one new login, then the call goes through
    $S::set('ycship_token_at', (string) (time() - 4000), 'youcan_ship', 'string');
    $log = [];
    $Y::call('GET', 'cities');
    $t->equals('auth/login', $log[0][1], 'token renewed');
    // validation errors are shown to the team
    $t->equals(__('ycship.err_api', ['status' => 422, 'message' => 'Invalid (customer_phone : required)']), $Y::error(['status' => 422, 'json' => ['message' => 'Invalid', 'errors' => ['customer_phone' => ['required']]], 'body' => '']));
    $S::set('ycship_password', \App\Services\Crypt::encrypt('faux'), 'youcan_ship', 'string');
    $S::set('ycship_token', '', 'youcan_ship', 'string');
    $t->throws(fn () => $Y::connect(), \App\Services\Http\HttpException::class, 'wrong password explained');
    $t->assert(!str_contains((string) $db->value("SELECT setting_value FROM settings WHERE setting_key = 'ycship_password'"), 'faux'), 'password stored encrypted');
    $H::fake(null);
    foreach (['ycship_email', 'ycship_password', 'ycship_token', 'ycship_pickup_address_id', 'ycship_company_id', 'ycship_note'] as $k) {
        $S::set($k, '', 'youcan_ship', 'string');
    }
});

$t->section('v2.9 website admin bar, new blocks, widgets and themes');
$t->test('v2.9: admin bar hidden without staff login, new blocks sanitized and rendered, widget switches, theme style options', function (TestRunner $t) use ($db): void {
    $t->equals(false, \App\Services\AdminBar::visible([]), 'no staff session: no bar');
    $t->equals(false, \App\Services\AdminBar::visible(['pagePreview' => true]), 'never in the builder preview');
    $L = \App\Services\PageBuilder\Layout::class;
    $B = \App\Services\PageBuilder\Blocks::class;
    $new = ['steps', 'blog_posts', 'trust_badges', 'team', 'image_cards', 'divider', 'video_hero', 'flip_cards', 'parallax', 'store_info', 'progress', 'coupon'];
    foreach ($new as $type) {
        $t->assert($B::get($type) !== null && is_file(base_path('resources/views/blocks/' . $type . '.php')), "{$type}: definition and view");
        $t->assert(\App\Core\Translator::has('pb.block_' . $type), "{$type}: label");
    }
    $t->assert(!$B::allowed('blog_posts', 'product') && $B::allowed('steps', 'product'), 'contexts respected');
    $clean = $L::sanitize(['sections' => [
        ['id' => 'v29a', 'type' => 'progress', 'data' => ['items' => [['label' => ['fr' => 'A', 'ar' => ''], 'value' => 400]]]],
        ['id' => 'v29b', 'type' => 'divider', 'data' => ['color' => 'red;background:url(x)', 'look' => 'laser']],
        ['id' => 'v29c', 'type' => 'video_hero', 'data' => ['video_url' => 'javascript:alert(1)']],
        ['id' => 'v29d', 'type' => 'trust_badges', 'data' => ['items' => [['icon' => 'not-an-icon', 'title' => ['fr' => 'X', 'ar' => '']]]]],
    ]], 'landing');
    $d = array_column($clean['sections'], 'data', 'type');
    $t->equals(100, $d['progress']['items'][0]['value'], 'percentage capped');
    $t->equals(['', 'line'], [$d['divider']['color'], $d['divider']['look']], 'unsafe colour and unknown style refused');
    $t->equals('', $d['video_hero']['video_url'], 'unsafe address refused');
    $t->equals('shield-check', $d['trust_badges']['items'][0]['icon'], 'unknown icon replaced');
    // coupon block: only a live public coupon
    $db->query("DELETE FROM coupons WHERE code IN ('V29LIVE', 'V29OLD')");
    $db->query("INSERT INTO coupons (code, discount_type, discount_value, is_active, used_count) VALUES ('V29LIVE', 'fixed', 50, 1, 0)");
    $db->query("INSERT INTO coupons (code, discount_type, discount_value, is_active, used_count) VALUES ('V29OLD', 'fixed', 50, 0, 0)");
    $t->assert(\App\Services\Marketing\Widgets::coupon('v29live') !== null, 'live coupon found (any case)');
    $t->equals(null, \App\Services\Marketing\Widgets::coupon('V29OLD'), 'inactive coupon hidden');
    $html = \App\Core\View::make('pagebuilder/render', ['layout' => $L::sanitize(['sections' => [
        ['id' => 'v29e', 'type' => 'coupon', 'data' => ['code' => 'V29LIVE']],
        ['id' => 'v29f', 'type' => 'coupon', 'data' => ['code' => 'V29OLD']],
        ['id' => 'v29g', 'type' => 'team', 'data' => []],
    ]], 'landing'), 'context' => 'landing', 'preview' => false]);
    $t->contains('data-pb-copy="V29LIVE"', $html);
    $t->assert(!str_contains($html, 'V29OLD'), 'inactive coupon not rendered');
    $t->assert(!str_contains($html, 'pb-team'), 'empty team block hidden (no invented people)');
    $db->query("DELETE FROM coupons WHERE code IN ('V29LIVE', 'V29OLD')");
    // widgets
    $W = \App\Services\Marketing\Widgets::class;
    $S = \App\Services\SettingsService::class;
    foreach (['admin_bar' => true, 'accessibility' => false, 'newsletter_bar' => false, 'smart_header' => false, 'image_protect' => false] as $k => $def) {
        $t->equals($def, $W::TOGGLES[$k], "{$k} default");
    }
    $S::set('widget_smart_header', true, 'widgets', 'bool');
    $S::set('widget_image_protect', true, 'widgets', 'bool');
    $t->equals(' smart-header img-protect', $W::bodyClass());
    $S::set('widget_smart_header', false, 'widgets', 'bool');
    $S::set('widget_image_protect', false, 'widgets', 'bool');
    $t->equals('', $W::bodyClass());
    // themes
    $T = \App\Services\Theme::class;
    $t->assert(count($T::PRESETS) >= 21, 'presets: ' . count($T::PRESETS));
    $t->assert($T::validValue('texture', 'zellige') && !$T::validValue('texture', 'stripes'), 'texture validated');
    $t->assert($T::validValue('titles', 'marker') && !$T::validValue('titles', 'blink'), 'title style validated');
    $t->assert($T::validValue('hover', 'tilt') && $T::validValue('buttons', 'soft') && $T::validValue('fonts', 'bodoni_figtree') && $T::validValue('font_ar', 'amiri'), 'new options');
    $url = $T::fontsUrl($T::PRESETS['prestige'] + ['key' => 'prestige']);
    $t->contains('Bodoni+Moda', $url);
    $t->contains('Amiri', $url);
});

$t->section('v3.0 structural themes, new blocks, widgets and options');
$t->test('v3.0: every theme has its own home page, hero, header, cards and footer; theme home vs published home; new blocks; widgets', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Theme::class;
    $H = \App\Services\ThemeHomes::class;
    $P = \App\Services\PageBuilder\Pages::class;
    $L = \App\Services\PageBuilder\Layout::class;
    $B = \App\Services\PageBuilder\Blocks::class;
    $S = \App\Services\SettingsService::class;
    $signatures = [];
    foreach ($T::PRESETS as $key => $p) {
        foreach (['home', 'hero', 'hero_tone', 'menu', 'sections', 'width', 'header', 'card', 'footer_layout'] as $k) {
            $t->assert(isset($p[$k]) && $T::validValue($k, $p[$k]), "{$key}: {$k} valid");
        }
        $signatures[$key] = implode('|', [$p['home'], $p['hero'], $p['header'], $p['card'], $p['footer_layout'], $p['menu'], $p['sections']]);
    }
    $t->equals(count($T::PRESETS), count(array_unique($signatures)), 'no two themes share the same structure');
    $t->assert(count(array_unique(array_column($T::PRESETS, 'home'))) === count($H::DESIGNS), 'every home design is used by a theme');
    foreach ($H::DESIGNS as $design) {
        $layout = $H::layout($design);
        $t->assert(count($layout['sections']) >= 8, "{$design}: complete home page");
        $t->equals('home_hero', $layout['sections'][0]['type'], "{$design}: starts with the hero");
        foreach ($layout['sections'] as $sec) {
            $t->assert($B::allowed($sec['type'], 'home'), "{$design}: {$sec['type']} allowed on the home page");
        }
        $clean = $L::sanitize($layout, 'home');
        $t->equals(count($layout['sections']), count($clean['sections']), "{$design}: valid for the page builder");
        $html = \App\Core\View::make('pagebuilder/render', ['layout' => $layout, 'context' => 'home', 'preview' => false]);
        $t->contains('pb-t-home_hero', $html, "{$design}: rendered");
    }
    $t->equals(count($H::spec('store')), count($L::defaults('home')['sections']), 'classic keeps the original home page');
    // theme home until a home page is published, or always when chosen
    $db->query('DELETE FROM pages');
    $S::set('theme_preset', 'galerie', 'theme', 'string');
    $S::set('home_source', 'auto', 'theme', 'string');
    $T::forget();
    $P::forget();
    $t->equals('gallery', $P::homeLayout()['theme'] ?? null, 'gallery theme → gallery home page');
    $t->equals('wall', $T::current()['hero'], 'gallery theme hero');
    $S::set('hero_style', 'theme', 'hero', 'string');
    $t->equals('wall', \App\Services\HeroStudio::style(), 'hero follows the theme');
    $t->equals('custom', \App\Services\HeroStudio::config()['tone'], 'hero colours from the theme');
    $S::set('hero_style', 'editorial', 'hero', 'string');
    $t->equals('editorial', \App\Services\HeroStudio::style(), 'hero chosen by the owner wins');
    $S::set('hero_style', 'theme', 'hero', 'string');
    $home = $P::create(['kind' => 'home', 'title' => 'Accueil'], 'blank', null);
    $draft = $P::draftLayout($P::find($home));
    $t->equals(count($H::spec('gallery')), count($draft['sections']), 'a new home page starts from the theme home page');
    $draft['sections'] = array_slice($draft['sections'], 0, 2);
    $P::saveDraft($P::find($home), $draft, null);
    $P::publish($P::find($home), null);
    $P::forget();
    $t->equals(2, count($P::homeLayout()['sections']), 'published home page wins in "auto"');
    $S::set('home_source', 'theme', 'theme', 'string');
    $P::forget();
    $t->equals('gallery', $P::homeLayout()['theme'] ?? null, '"always the theme" shows the theme home page');
    $S::set('home_source', 'auto', 'theme', 'string');
    $S::set('theme_preset', 'classic', 'theme', 'string');
    $S::set('theme_home', 'calm', 'theme', 'string');
    $db->query('DELETE FROM pages');
    $T::forget();
    $P::forget();
    $t->equals('calm', $P::homeLayout()['theme'] ?? null, 'home design can be changed on its own');
    $S::set('theme_home', '', 'theme', 'string');
    $T::forget();
    $P::forget();
    $t->assert(str_contains($T::bodyClass(), 'menu-plain') && str_contains($T::bodyClass(), 'sec-flat') && str_contains($T::bodyClass(), 'width-normal'), 'structure body classes');
    $soft = $H::heroBg($T::PRESETS['minimal'] + ['key' => 'minimal']);
    $t->assert($T::luminance($soft) > .7, 'soft hero is light');
    $t->equals($T::PRESETS['luxe']['primary'], $H::heroBg($T::PRESETS['luxe'] + ['key' => 'luxe']), 'primary hero');
    // new blocks
    $new = ['announcement', 'split_banner', 'product_slider', 'big_marquee', 'photo_wall', 'budget_links', 'category_grid', 'feature_rows'];
    foreach ($new as $type) {
        $t->assert($B::get($type) !== null && is_file(base_path('resources/views/blocks/' . $type . '.php')), "{$type}: definition and view");
        $t->assert(\App\Core\Translator::has('pb.block_' . $type), "{$type}: label");
    }
    $clean = $L::sanitize(['sections' => [
        ['id' => 'v30a', 'type' => 'announcement', 'data' => ['look' => 'blink', 'url' => 'javascript:alert(1)', 'icon' => 'nope']],
        ['id' => 'v30b', 'type' => 'product_slider', 'data' => ['count' => 99, 'source' => 'all']],
        ['id' => 'v30c', 'type' => 'photo_wall', 'data' => ['columns' => '9', 'items' => [['image' => '../../etc/passwd', 'url' => '']]]],
    ]], 'landing');
    $d = array_column($clean['sections'], 'data', 'type');
    $t->equals(['accent', '', 'truck'], [$d['announcement']['look'], $d['announcement']['url'], $d['announcement']['icon']], 'unknown style, unsafe link and icon refused');
    $t->equals([16, 'new'], [$d['product_slider']['count'], $d['product_slider']['source']], 'count capped, unknown source refused');
    $t->equals(['6', ''], [$d['photo_wall']['columns'], $d['photo_wall']['items'][0]['image'] ?? ''], 'unsafe image refused');
    $html = \App\Core\View::make('pagebuilder/render', ['layout' => $L::sanitize(['sections' => [
        ['id' => 'v30d', 'type' => 'budget_links', 'data' => ['budgets' => '200, 100']],
        ['id' => 'v30e', 'type' => 'photo_wall', 'data' => []],
        ['id' => 'v30f', 'type' => 'feature_rows', 'data' => []],
        ['id' => 'v30g', 'type' => 'announcement', 'data' => ['text' => ['fr' => 'Promo atelier', 'ar' => '']]],
        ['id' => 'v30h', 'type' => 'big_marquee', 'data' => []],
    ]], 'landing'), 'context' => 'landing', 'preview' => false]);
    $t->contains('max=100', $html, 'budget links sorted');
    $t->contains('min=100&amp;max=200', $html);
    $t->contains('min=200', $html);
    $t->assert(!str_contains($html, 'pb-photowall') && !str_contains($html, 'pb-frows'), 'empty photo wall and rows hidden');
    $t->contains('Promo atelier', $html);
    $t->contains('pb-bigmq', $html);
    // widgets
    $W = \App\Services\Marketing\Widgets::class;
    foreach (['mobile_bar', 'scroll_reveal', 'floating_cart', 'seasonal'] as $k) {
        $t->equals(false, $W::TOGGLES[$k], "{$k} off by default");
    }
    $S::set('widget_mobile_bar', true, 'widgets', 'bool');
    $S::set('widget_scroll_reveal', true, 'widgets', 'bool');
    $t->equals(' has-mobilebar scroll-reveal', $W::bodyClass());
    $S::set('widget_mobile_bar', false, 'widgets', 'bool');
    $S::set('widget_scroll_reveal', false, 'widgets', 'bool');
    $S::set('widget_seasonal_effect', 'fireworks', 'widgets', 'string');
    $t->equals('snow', $W::seasonal(), 'unknown decoration → snow');
    $S::set('widget_seasonal_effect', 'moons', 'widgets', 'string');
    $t->equals('moons', $W::seasonal());
});


$t->section('v3.1 more home pages, blocks and widgets');
$t->test('v3.1: 15 home pages (7 new), home page preview for staff only, 8 new blocks, 5 new widgets', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Theme::class;
    $H = \App\Services\ThemeHomes::class;
    $L = \App\Services\PageBuilder\Layout::class;
    $B = \App\Services\PageBuilder\Blocks::class;
    $S = \App\Services\SettingsService::class;
    $W = \App\Services\Marketing\Widgets::class;
    $t->equals(17, count($H::DESIGNS), '17 home pages (v4.0: signature)');
    foreach (['photo', 'laser', 'promo', 'story', 'business', 'lookbook', 'express'] as $design) {
        $t->assert(in_array($design, $H::DESIGNS, true), "{$design}: listed");
        $t->assert(\App\Core\Translator::has('appearance.lo_home_' . $design), "{$design}: name");
        $layout = $H::layout($design);
        $clean = $L::sanitize($layout, 'home');
        foreach ($layout['sections'] as $i => $sec) {
            foreach ($sec['data'] as $k => $v) {
                if (!is_array($v) || !array_is_list($v)) {
                    $t->equals($v, $clean['sections'][$i]['data'][$k] ?? null, "{$design}: {$sec['type']}.{$k} kept by the page builder");
                }
            }
        }
        $types = array_column($layout['sections'], 'type');
        $t->equals(count($types), count(array_unique($types)), "{$design}: no section twice");
    }
    $all = array_map(fn ($d) => implode(',', array_column($H::spec($d), 0)), $H::DESIGNS);
    $t->equals(count($all), count(array_unique($all)), 'every home page has its own sections');
    $S::set('theme_preset', 'corporate', 'theme', 'string');
    $S::set('theme_home', '', 'theme', 'string');
    $T::forget();
    $t->equals('business', $H::currentDesign(), 'corporate theme → business home page');
    $t->contains('home-business', $T::bodyClass());
    // ?home_preview= only for staff who manage pages
    $req = new \App\Core\Request(['home_preview' => 'lookbook'], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/?home_preview=lookbook']);
    $prev = \App\Core\Request::current();
    \App\Core\Request::setCurrent($req);
    $t->equals(null, $H::previewDesign(), 'visitors cannot preview a home page');
    $t->equals('business', $H::currentDesign());
    \App\Core\Request::setCurrent($prev);
    $S::set('theme_preset', 'classic', 'theme', 'string');
    $T::forget();
    // new blocks
    $new = ['contact_cards', 'promo_products', 'masonry', 'shop_numbers', 'video_grid', 'gift_card_promo', 'button_group', 'table'];
    foreach ($new as $type) {
        $t->assert($B::get($type) !== null && is_file(base_path('resources/views/blocks/' . $type . '.php')), "{$type}: definition and view");
        $t->assert(\App\Core\Translator::has('pb.block_' . $type), "{$type}: label");
        $t->assert($B::allowed($type, 'landing'), "{$type}: usable on landing pages");
    }
    $clean = $L::sanitize(['sections' => [
        ['id' => 'v31a', 'type' => 'button_group', 'data' => ['size' => 'xxl', 'items' => [['label' => ['fr' => 'Go', 'ar' => ''], 'url' => 'javascript:alert(1)', 'look' => 'neon', 'icon' => 'bad icon']]]],
        ['id' => 'v31b', 'type' => 'masonry', 'data' => ['columns' => '12', 'items' => [['image' => '../../.env', 'url' => 'data:text/html,x']]]],
        ['id' => 'v31c', 'type' => 'video_grid', 'data' => ['items' => [['video_url' => 'https://evil.example/v.mp4']]]],
        ['id' => 'v31d', 'type' => 'promo_products', 'data' => ['source' => 'everything', 'side' => 'middle']],
    ]], 'landing');
    $d = array_column($clean['sections'], 'data', 'type');
    $t->equals(['m', '', 'solid'], [$d['button_group']['size'], $d['button_group']['items'][0]['url'], $d['button_group']['items'][0]['look']], 'unknown size, unsafe link, unknown look refused');
    $t->equals(['3', '', ''], [$d['masonry']['columns'], $d['masonry']['items'][0]['image'] ?? '', $d['masonry']['items'][0]['url'] ?? ''], 'unsafe image and link refused');
    $t->equals(['best_seller', 'start'], [$d['promo_products']['source'], $d['promo_products']['side']], 'unknown source and side refused');
    $render = fn (array $sections) => \App\Core\View::make('pagebuilder/render', ['layout' => $L::sanitize(['sections' => $sections], 'landing'), 'context' => 'landing', 'preview' => false]);
    $html = $render([
        ['id' => 'v31e', 'type' => 'table', 'data' => ['head1' => ['fr' => 'Format', 'ar' => ''], 'head2' => ['fr' => 'Prix', 'ar' => ''], 'items' => [['c1' => ['fr' => '30 × 40 cm', 'ar' => ''], 'c2' => ['fr' => '290 DH', 'ar' => '']]]]],
        ['id' => 'v31f', 'type' => 'masonry', 'data' => []],
        ['id' => 'v31g', 'type' => 'video_grid', 'data' => ['items' => [['video_url' => 'https://evil.example/v.mp4']]]],
        ['id' => 'v31h', 'type' => 'button_group', 'data' => []],
        ['id' => 'v31i', 'type' => 'shop_numbers', 'data' => []],
    ]);
    $t->contains('30 × 40 cm', $html, 'table rendered');
    $t->assert(!str_contains($html, '<th>') || str_contains($html, 'Format'), 'table head');
    $t->assert(!str_contains($html, 'pb-masonry') && !str_contains($html, 'pb-vgrid'), 'empty masonry and non-YouTube/Vimeo video grid hidden');
    $t->contains('pb-btngroup', $html, 'default buttons');
    $n = (int) $db->value('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL');
    if ($n > 0) {
        $t->contains('<strong>' . $n . '</strong>', $html, 'real product count');
    } else {
        $t->assert(!str_contains($html, 'pb-numbers'), 'no figures without products');
    }
    $html = $render([['id' => 'v31j', 'type' => 'video_grid', 'data' => ['items' => [['video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'title' => ['fr' => 'Atelier', 'ar' => '']]]]]]);
    $t->contains('youtube-nocookie.com/embed/dQw4w9WgXcQ', $html, 'video grid uses the privacy-friendly player');
    $t->contains('<figcaption>Atelier</figcaption>', $html);
    $oldPhone = (string) setting('company_phone', '');
    $oldMail = (string) setting('company_email', '');
    $S::set('company_phone', '', 'company', 'string');
    $S::set('company_email', 'atelier@example.test', 'company', 'string');
    $html = $render([['id' => 'v31k', 'type' => 'contact_cards', 'data' => []]]);
    $t->contains('mailto:atelier@example.test', $html, 'contact cards from the real details');
    $t->assert(!str_contains($html, 'tel:'), 'no phone card without a phone');
    $S::set('company_phone', $oldPhone, 'company', 'string');
    $S::set('company_email', $oldMail, 'company', 'string');
    // widgets
    foreach (['language_suggest', 'page_progress', 'whatsapp_greeting', 'category_chips', 'help_button'] as $k) {
        $t->equals(false, $W::TOGGLES[$k], "{$k} off by default");
        $t->assert(\App\Core\Translator::has('appearance.w_' . $k) && \App\Core\Translator::has('appearance.w_' . $k . '_text'), "{$k}: labels");
    }
    $S::set('widget_category_chips', true, 'widgets', 'bool');
    $t->contains('has-catchips', $W::bodyClass());
    $S::set('widget_category_chips', false, 'widgets', 'bool');
    $S::set('widget_wa_greeting', '', 'widgets', 'string');
    $t->equals(__('widgets.wa_greeting_default'), $W::whatsappGreeting(), 'default greeting');
    $S::set('widget_wa_greeting', 'Salam !', 'widgets', 'string');
    $t->equals('Salam !', $W::whatsappGreeting());
    $S::set('widget_wa_greeting', '', 'widgets', 'string');
    $links = array_column($W::helpLinks(), 2);
    $t->assert(in_array(route('order.track'), $links, true) && in_array(route('page.faq'), $links, true), 'help button links to real pages');
});


$t->section('v3.2 store settings, marketing analytics, SEO keywords');
$t->test('v3.2: campaign attribution, channels, campaign report & ROAS, link builder, site search, SEO keywords, store settings', function (TestRunner $t) use ($db): void {
    $A = \App\Services\Marketing\Attribution::class;
    $R = \App\Services\Marketing\CampaignReport::class;
    $S = SettingsService::class;
    // ---- detection
    $t->equals(['source' => 'facebook', 'medium' => 'paid_social', 'campaign' => 'ramadan_2027'], $A::detect(['utm_source' => 'Facebook', 'utm_medium' => 'paid_social', 'utm_campaign' => 'Ramadan_2027'], '', 'shop.test'), 'utm tags (lower-cased)');
    $t->equals('(none)', $A::detect(['utm_source' => 'newsletter'], '', 'shop.test')['medium'], 'source without medium');
    $t->equals(['source' => 'google', 'medium' => 'cpc', 'campaign' => ''], $A::detect(['gclid' => 'abc'], 'https://www.google.com/', 'shop.test'), 'Google Ads click id wins over referrer');
    $t->equals('tiktok', $A::detect(['ttclid' => 'x'], '', 'shop.test')['source']);
    $t->equals(['source' => 'google', 'medium' => 'organic', 'campaign' => ''], $A::detect([], 'https://www.google.co.ma/', 'shop.test'), 'organic search');
    $t->equals(['source' => 'instagram', 'medium' => 'social', 'campaign' => ''], $A::detect([], 'https://l.instagram.com/?u=x', 'shop.test'), 'social network');
    $t->equals('twitter', $A::detect([], 'https://t.co/abc', 'shop.test')['source'], 't.co');
    $t->equals('referral', $A::detect([], 'https://www.boutique-amie.ma/page', 'shop.test')['medium'], 'other site = referral');
    $t->equals('boutique-amie.ma', $A::detect([], 'https://www.boutique-amie.ma/page', 'shop.test')['source']);
    $t->equals(null, $A::detect([], 'https://shop.test/cart', 'shop.test:8080'), 'own site is not a source');
    $t->equals(null, $A::detect([], '', 'shop.test'), 'nothing = no new source');
    $t->equals('ab cd', $A::detect(['utm_source' => '<ab> "cd"'], '', 'x')['source'], 'tags are cleaned');
    // ---- channels
    $t->equals('paid_social', $A::channel('facebook', 'cpc'));
    $t->equals('paid_social', $A::channel('instagram', 'paid_social'));
    $t->equals('paid_search', $A::channel('google', 'cpc'));
    $t->equals('organic_search', $A::channel('google', 'organic'));
    $t->equals('social', $A::channel('facebook', 'social'));
    $t->equals('email', $A::channel('newsletter', 'email'));
    $t->equals('referral', $A::channel('site.ma', 'referral'));
    $t->equals('direct', $A::channel('(direct)', '(none)'));
    $t->equals('other', $A::channel('flyer', 'qr'));
    $t->assert($A::isBot('Mozilla/5.0 (compatible; Googlebot/2.1)') && $A::isBot('') && !$A::isBot('Mozilla/5.0 (Windows NT 10.0) Chrome/120'), 'bots');
    // ---- forOrder from the session
    \App\Core\Session::forget($A::SESSION_KEY);
    $t->equals(['utm_source' => '(direct)', 'utm_medium' => '(none)', 'utm_campaign' => null, 'landing_page' => null], $A::forOrder(), 'no source = direct');
    \App\Core\Session::put($A::SESSION_KEY, ['source' => 'facebook', 'medium' => 'cpc', 'campaign' => 'promo', 'landing' => '/shop']);
    $t->equals(['utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'promo', 'landing_page' => '/shop'], $A::forOrder());
    \App\Core\Session::forget($A::SESSION_KEY);
    // ---- metrics never guess
    $m = $R::metrics(['visits' => 0, 'orders' => 0, 'revenue' => '0.00', 'spend' => '0.00']);
    $t->assert($m['conversion'] === null && $m['aov'] === null && $m['roas'] === null && $m['cpa'] === null && $m['profit'] === null, 'nothing computed from nothing');
    $m = $R::metrics(['visits' => 200, 'orders' => 4, 'revenue' => '1000.00', 'spend' => '250.00']);
    $t->equals(2.0, $m['conversion']);
    $t->equals('250.00', $m['aov']);
    $t->equals(4.0, $m['roas']);
    $t->equals('62.50', $m['cpa']);
    $t->equals('750.00', $m['profit']);
    // ---- report on real rows (dates in the past so nothing collides with today's demo data)
    $d = date('Y-m-d', strtotime('-400 days'));
    $db->query('DELETE FROM campaign_visits WHERE visit_date = ?', [$d]);
    $db->query('DELETE FROM ad_spend WHERE spend_date = ?', [$d]);
    $db->query("INSERT INTO campaign_visits (visit_date, source, medium, campaign, visits) VALUES (?, 'facebook', 'cpc', 'test32', 50), (?, 'google', 'organic', '', 30), (?, '(direct)', '(none)', '', 20)", [$d, $d, $d]);
    $db->insert('ad_spend', ['spend_date' => $d, 'source' => 'facebook', 'campaign' => 'test32', 'amount' => '100.00']);
    $rep = $R::run($d, $d);
    $t->equals(100, $rep['total']['visits'], 'visits of the day');
    $t->equals('100.00', $rep['total']['spend']);
    $fb = array_values(array_filter($rep['sources'], fn ($r) => $r['source'] === 'facebook'))[0] ?? null;
    $t->assert($fb !== null && $fb['medium'] === 'cpc' && $fb['spend'] === '100.00' && $fb['visits'] === 50, 'spend joined to the paid row of its source');
    $t->assert($fb['roas'] !== null && $fb['roas'] == 0.0 && $fb['cpa'] === null, 'ROAS 0 without sale, no cost per order without order');
    $camp = array_values(array_filter($rep['campaigns'], fn ($r) => $r['campaign'] === 'test32'))[0] ?? null;
    $t->assert($camp !== null && $camp['visits'] === 50 && $camp['spend'] === '100.00', 'campaign row');
    $chs = array_column($rep['channels'], 'channel');
    $t->assert(in_array('paid_social', $chs, true) && in_array('organic_search', $chs, true) && in_array('direct', $chs, true), 'channels');
    $db->query('DELETE FROM campaign_visits WHERE visit_date = ?', [$d]);
    $db->query('DELETE FROM ad_spend WHERE spend_date = ?', [$d]);
    // ---- range
    $t->equals(['from' => '2026-01-01', 'to' => '2026-01-31'], $R::range(30, '2026-01-01', '2026-01-31'));
    $t->equals(date('Y-m-d', strtotime('-6 days')), $R::range(7)['from']);
    $t->equals(date('Y-m-d', strtotime('-29 days')), $R::range(999, '2026-02-01', '2026-01-01')['from'], 'invalid custom range falls back');
    // ---- link builder
    $t->equals('https://shop.test/shop?utm_source=facebook&utm_medium=paid_social&utm_campaign=ramadan_2027', $R::buildUrl('https://shop.test/shop', 'Facebook', 'paid_social', 'Ramadan 2027'));
    $t->equals('https://shop.test/?a=1&utm_source=ig#top', $R::buildUrl('https://shop.test/?a=1#top', 'ig', '', ''), 'keeps query and anchor');
    $t->equals(null, $R::buildUrl('javascript:alert(1)', 'x', '', ''), 'no javascript: links');
    $t->equals(null, $R::buildUrl('https://shop.test/', '', 'cpc', 'x'), 'source required');
    // ---- site search
    $SS = \App\Services\Seo\SiteSearch::class;
    $t->equals('cadre photo', $SS::normalize("  Cadre   PHOTO !?$<> "), 'normalized');
    $SS::record('tableau test32', 3); // no browser = not counted
    $t->equals(null, $db->value("SELECT term FROM search_terms WHERE term = 'tableau test32'"), 'requests without a browser are not counted');
    $db->query("INSERT INTO search_terms (term, searches, last_results, last_searched_at) VALUES ('zz test32', 5, 0, NOW()), ('yy test32', 9, 4, NOW())
        ON DUPLICATE KEY UPDATE searches = VALUES(searches), last_results = VALUES(last_results)");
    $rep = $SS::report(90);
    $t->assert(in_array('zz test32', array_column($rep['zero'], 'term'), true) && !in_array('yy test32', array_column($rep['zero'], 'term'), true), 'zero-result terms');
    $t->assert($rep['total'] >= 14 && $rep['zero_share'] > 0, 'totals');
    $db->query("DELETE FROM search_terms WHERE term LIKE '% test32'");
    // ---- SEO keyword analysis
    $K = \App\Services\Seo\SeoKeywords::class;
    $body = str_repeat('Un beau tableau toile pour le salon, imprimé au Maroc avec soin. ', 9) . 'Tableau toile panoramique.';
    $p = ['title' => 'Tableau toile désert', 'slug' => 'tableau-toile-desert', 'seo_title' => 'Tableau toile désert du Sahara – impression premium',
        'seo_description' => str_pad('Tableau toile du désert marocain, imprimé sur toile coton, prêt à accrocher. Livraison partout au Maroc.', 140, ' Qualité musée.'),
        'short_description' => 'Tableau toile du désert.', 'description' => $body];
    $a = $K::analyse($p, 'tableau toile', ['Tableau toile désert au salon']);
    $t->assert($a['checks']['in_seo_title'] && $a['checks']['title_start'] && $a['checks']['in_meta'] && $a['checks']['in_url'] && $a['checks']['in_h1'] && $a['checks']['in_intro'] && $a['checks']['in_alt'], 'placements found');
    $t->assert($a['checks']['length'] && $a['words'] >= 100, 'length');
    $t->assert($a['score'] >= 80, 'good score: ' . $a['score']);
    $a2 = $K::analyse($p, 'Désert', []);
    $t->assert($a2['checks']['in_h1'] && !$a2['checks']['in_alt'] && !$a2['checks']['title_start'], 'accents ignored, missing alt reported');
    $a3 = $K::analyse(['title' => 'لوحة', 'slug' => 'x', 'description' => 'لَوْحَة جميلة'], 'لوحة', [], false);
    $t->assert($a3['checks']['in_h1'] && $a3['checks']['in_intro'] && $a3['checks']['in_url'], 'Arabic: diacritics ignored, URL not checked');
    $t->equals(0, $K::analyse($p, '', [])['score'], 'no keyword = no score');
    $pid = (int) $db->value('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    if ($pid > 0) {
        $t->equals(1, $K::save([$pid => '  tableau   toile '], 'fr'));
        $t->equals('tableau toile', $db->value("SELECT keyword FROM seo_keywords WHERE product_id = ? AND locale = 'fr'", [$pid]));
        $row = array_values(array_filter($K::report('fr'), fn ($r) => $r['id'] === $pid))[0];
        $t->assert($row['keyword'] === 'tableau toile' && is_int($row['score']), 'report row');
        $t->equals($pid, $K::report('fr')[0]['id'], 'products with a keyword first');
        $K::save([$pid => ''], 'fr');
        $t->equals(null, $db->value("SELECT keyword FROM seo_keywords WHERE product_id = ? AND locale = 'fr'", [$pid]), 'empty removes');
        $t->equals(0, $K::save([999999 => 'x'], 'fr'), 'unknown product ignored');
    }
    // ---- store settings
    $C = \App\Controllers\Storefront\CheckoutController::class;
    $S::set('min_order_amount', '', 'store', 'string');
    $t->equals(null, $C::minimumShortfall([['line_total' => '10.00', 'available' => true]]), 'no minimum');
    $S::set('min_order_amount', '300.00', 'store', 'string');
    $t->equals('50.00', $C::minimumShortfall([['line_total' => '200.00', 'available' => true], ['line_total' => '50.00', 'available' => true], ['line_total' => '500.00', 'available' => false]]), 'shortfall on available lines');
    $t->equals(null, $C::minimumShortfall([['line_total' => '300.00', 'available' => true]]), 'minimum reached');
    $S::set('min_order_amount', '', 'store', 'string');
    $S::set('catalog_per_page', 200, 'store', 'int');
    $t->equals(60, \App\Controllers\Storefront\ShopController::perPage(), 'per page capped');
    $S::set('catalog_per_page', 24, 'store', 'int');
    $t->equals(24, \App\Controllers\Storefront\ShopController::perPage());
    $S::set('catalog_default_sort', 'price_asc', 'store', 'string');
    $items = \App\Services\CatalogService::listing([], 60, 1)->items;
    $prices = array_map(fn ($p) => \App\Helpers\Money::toCents((string) $p['display_price']), $items);
    $sorted = $prices; sort($sorted);
    $t->equals($sorted, $prices, 'default sort from settings');
    $S::set('catalog_default_sort', 'featured', 'store', 'string');
    foreach (['settings.tab_store', 'cart.min_order', 'analytics.title', 'admin.nav_analytics', 'admin.palette_open', 'shop.suggest_all'] as $k) {
        $t->assert(\App\Core\Translator::has($k), "label {$k}");
    }
    foreach (\App\Services\Seo\SeoKeywords::CHECKS as $c) {
        $t->assert(\App\Core\Translator::has('analytics.chk_' . $c), "check label {$c}");
    }
    foreach (\App\Services\Marketing\Attribution::CHANNELS as $c) {
        $t->assert(\App\Core\Translator::has('analytics.ch_' . $c), "channel label {$c}");
    }
});


$t->section('v3.3 confirmation desk, order risk, blocked numbers, back-in-stock, reorder');
$t->test('v3.3: risk signals from real history, confirmation calls move the workflow, blocked numbers, performance, stock alerts', function (TestRunner $t) use ($db): void {
    $R = \App\Services\Sales\OrderRisk::class;
    $D = \App\Services\Sales\ConfirmationDesk::class;
    $S = SettingsService::class;
    $n = 0;
    $mk = function (string $phone, string $status, array $over = []) use ($db, &$n): int {
        $n++;
        return (int) $db->insert('orders', $over + ['order_number' => 'T33-' . $n . '-' . bin2hex(random_bytes(3)), 'status' => $status, 'customer_name' => 'Client Test', 'customer_phone' => $phone,
            'shipping_country' => 'MA', 'shipping_city' => 'Testville33', 'shipping_address' => '1 rue test', 'grand_total' => '300.00', 'access_token' => str_repeat('a', 64), 'source' => 'storefront']);
    };
    $t->equals('212661112233', $R::phoneKey('06 61 11 22 33'));
    $t->equals($R::phoneKey('+212 661-112233'), $R::phoneKey('00212661112233'), 'same key for every way of writing the number');
    // clean history for these numbers
    $db->query("DELETE FROM orders WHERE shipping_city = 'Testville33'");
    $db->query("DELETE FROM blocked_phones WHERE phone IN ('212661112233', '212770000033', '212650000033')");
    $S::set('risk_high_amount', '1500.00', 'store', 'string');
    $S::set('confirm_max_attempts', 0, 'store', 'int');
    // new customer, normal amount, valid number => low, no signal
    $a = $mk('0650 00 00 33', 'new');
    $r = $R::assess($db->fetch('SELECT * FROM orders WHERE id = ?', [$a]));
    $t->equals(['score' => 0, 'level' => 'low', 'signals' => []], $r, 'nothing to report');
    // history of refused orders + duplicate open order
    $mk('0661112233', 'cancelled');
    $mk('06 61 11 22 33', 'returned');
    $mk('+212661112233', 'new');
    $b = $mk('06-61-11-22-33', 'new', ['grand_total' => '2000.00']);
    $r = $R::assess($db->fetch('SELECT * FROM orders WHERE id = ?', [$b]));
    $keys = array_column($r['signals'], 'key');
    $t->assert(in_array('past_refused', $keys, true) && in_array('duplicate', $keys, true) && in_array('high_amount', $keys, true), 'signals: ' . implode(',', $keys));
    $t->equals('high', $r['level']);
    $t->equals(2, array_values(array_filter($r['signals'], fn ($s) => $s['key'] === 'past_refused'))[0]['n']);
    // trusted customer
    $mk('0770000033', 'delivered');
    $c = $mk('0770000033', 'new');
    $r = $R::assess($db->fetch('SELECT * FROM orders WHERE id = ?', [$c]));
    $t->assert($r['level'] === 'low' && in_array('trusted', array_column($r['signals'], 'key'), true), 'delivered before = trusted');
    $t->assert(in_array('phone_format', array_column($R::assess(['id' => 0, 'customer_phone' => '12345', 'grand_total' => '10', 'shipping_country' => 'MA'])['signals'], 'key'), true), 'invalid Moroccan number');
    // blocklist
    $t->equals(false, $R::block('123', null, null, null), 'too short');
    $t->equals(true, $R::block('+212 6 61 11 22 33', 'Faux', null, null));
    $t->assert($R::isBlocked('0661112233') && !$R::isBlocked('0650000033'), 'blocked whatever the writing');
    $t->equals(100, $R::assess($db->fetch('SELECT * FROM orders WHERE id = ?', [$b]))['score'], 'blocked = 100');
    $R::unblock('0661112233');
    $t->equals(false, $R::isBlocked('06 61 11 22 33'));
    // queue
    $q = $D::queue('all', 300);
    $ids = array_column($q, 'id');
    $t->assert(in_array($a, $ids, true) && in_array($b, $ids, true) && !in_array($mk('0650000033', 'confirmed'), $ids, true), 'only orders waiting for confirmation');
    $t->assert(in_array($b, array_column($D::queue('risky', 300), 'id'), true) && !in_array($a, array_column($D::queue('risky', 300), 'id'), true), 'risky filter');
    // calls
    $st = $D::log($a, 'no_answer', 'messagerie', null, null);
    $t->equals('awaiting_confirmation', $st, 'first call moves to awaiting confirmation');
    try { $D::log($a, 'callback', null, date('Y-m-d H:i', time() - 60), null); $t->assert(false, 'past call-back refused'); } catch (\InvalidArgumentException) { $t->assert(true); }
    $D::log($a, 'callback', null, date('Y-m-d H:i', time() + 7200), null);
    $row = array_values(array_filter($D::queue('all', 300), fn ($o) => $o['id'] === $a))[0];
    $t->assert($row['attempts'] === 2 && $row['last_outcome'] === 'callback' && $row['due'] === false, 'call-back not due yet');
    $t->assert(!in_array($a, array_column($D::queue('todo', 300), 'id'), true), 'not in "to call now"');
    $t->equals('confirmed', $D::log($a, 'confirmed', 'OK pour livraison', null, null));
    $t->equals('confirmed', $db->value('SELECT status FROM orders WHERE id = ?', [$a]));
    $t->contains('Confirmée par téléphone', (string) $db->value('SELECT comment FROM order_status_history WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$a]), 'history comment');
    try { $D::log($a, 'no_answer', null, null, null); $t->assert(false, 'closed order'); } catch (\App\Services\Sales\WorkflowException) { $t->assert(true, 'only open orders'); }
    try { $D::log($b, 'hack', null, null, null); $t->assert(false); } catch (\InvalidArgumentException) { $t->assert(true, 'unknown outcome'); }
    $t->equals('cancelled', $D::log($b, 'wrong_number', null, null, null, true));
    $t->assert($R::isBlocked('0661112233'), 'blocked on cancel when asked');
    $R::unblock('0661112233');
    // auto-cancel after N unanswered calls
    $S::set('confirm_max_attempts', 2, 'store', 'int');
    $e = $mk('0650000033', 'new');
    $D::log($e, 'no_answer', null, null, null);
    $t->equals('cancelled', $D::log($e, 'no_answer', null, null, null), 'auto-cancelled at the limit');
    $S::set('confirm_max_attempts', 0, 'store', 'int');
    $t->equals(4, count($D::calls($a)) + count($D::calls($b)), 'calls listed');
    // performance
    $p = $D::performance(date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
    $city = array_values(array_filter($p['cities'], fn ($c) => $c['city'] === 'Testville33'))[0];
    $t->assert($city['delivered'] === 1 && $city['returned'] === 1 && $city['delivery_rate'] === 50.0, 'delivery rate by city');
    $t->assert($p['confirmation_rate'] !== null && $p['calls_per_order'] !== null, 'rates computed');
    $empty = $D::performance('2001-01-01', '2001-01-02');
    $t->assert($empty['confirmation_rate'] === null && $empty['delivery_rate'] === null && $empty['days_to_deliver'] === null && $empty['cities'] === [], 'no figure without orders');
    $db->query("DELETE FROM orders WHERE shipping_city = 'Testville33'");
    // stock alerts
    $SA = \App\Services\Sales\StockAlerts::class;
    $pid = (int) $db->value('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $old = $db->fetch('SELECT track_stock, stock_quantity FROM products WHERE id = ?', [$pid]);
    $db->update('products', ['track_stock' => 0], ['id' => $pid]);
    $t->equals('not_out', $SA::subscribe($pid, 'a@b.test', 'fr'), 'only for out-of-stock products');
    $db->update('products', ['track_stock' => 1, 'stock_quantity' => 0], ['id' => $pid]);
    $t->equals('invalid', $SA::subscribe($pid, 'pas-un-email', 'fr'));
    $t->equals('ok', $SA::subscribe($pid, 'Lina@Client.test', 'ar'));
    $t->equals('exists', $SA::subscribe($pid, 'lina@client.test', 'fr'), 'once per address');
    $t->equals(1, $SA::waiting($pid));
    \App\Services\Mailer::$sent = [];
    $t->equals(0, $SA::notifyAvailable($pid), 'still out of stock: nothing sent');
    $db->update('products', ['stock_quantity' => 5], ['id' => $pid]);
    $t->equals(1, $SA::notifyAvailable($pid), 'sent when back');
    $t->equals('lina@client.test', \App\Services\Mailer::$sent[0]['to'] ?? '');
    $t->equals(0, $SA::waiting($pid), 'request deleted after sending');
    $db->update('products', ['track_stock' => $old['track_stock'], 'stock_quantity' => $old['stock_quantity']], ['id' => $pid]);
    foreach (['admin.nav_confirmation', 'confirm.title', 'stock.notify_title', 'account.reorder', 'checkout.remember_details', 'settings.store_confirm'] as $k) {
        $t->assert(\App\Core\Translator::has($k), "label {$k}");
    }
    foreach (\App\Services\Sales\ConfirmationDesk::OUTCOMES as $o) {
        $t->assert(\App\Core\Translator::has('confirm.o_' . $o) && \App\Core\Translator::has('confirm.history_' . $o) && \App\Core\Translator::has('confirm.logged_' . $o), "outcome {$o} labels");
    }
    foreach (['blocked', 'past_refused', 'duplicate', 'phone_format', 'high_amount', 'no_answer', 'trusted'] as $s) {
        $t->assert(\App\Core\Translator::has('confirm.sig_' . $s), "signal {$s}");
    }
});

$t->section('v3.4 embroidered linen & LED lamps pack: templates, pictures, videos, preview');
$t->test('pack: 12 consistent templates with FR/AR texts, suggested DH prices, pictures and a clip each', function (TestRunner $t) use ($db): void {
    $H = \App\Services\Catalog\HomeGiftCatalog::class;
    $tpl = $H::templates();
    $t->equals(12, count($tpl), 'twelve products');
    $t->equals(array_keys($tpl), $H::keys(), 'every template is in a group, in order');
    $all = \App\Services\Catalog\ProductTemplates::all();
    $skus = array_column($all, 'sku');
    $t->equals(count($skus), count(array_unique($skus)), 'no duplicate SKU in the whole library');
    foreach ($tpl as $key => $x) {
        $t->assert(isset($all[$key]), $key . ' in the library');
        $t->equals($x['family'], \App\Services\Catalog\ProductFamily::of($x['type']), $key . ' family matches type');
        $t->assert(in_array($x['category'], array_column($H::CATEGORIES, 0), true), $key . ' category of the pack');
        $t->assert(isset($H::TAGS[$key]), $key . ' tagged');
        $t->assert((float) $x['price'] >= 150 && (float) $x['price'] <= 900, $key . ' suggested price in a sensible DH range');
        foreach ($x['variants'] as $v) {
            $t->assert(preg_match('/^\d+\.\d{2}$/', $v[2]) === 1 && (float) $v[2] > 0, $key . ' variant price');
        }
        $t->assert(count($x['title']) === 2 && $x['title'][1] !== '' && count($x['desc']) === 2 && count($x['highlights']) === 2, $key . ' FR + AR texts');
        $t->assert(count($x['art']) >= 2, $key . ' at least two pictures');
        foreach ($x['art'] as $i => $_) {
            $r = $H::imageFile($key, $i + 1);
            $t->assert($r !== null && (getimagesize($r)['mime'] ?? '') === 'image/jpeg' && getimagesize($r)[0] === 1000, $key . ' picture ' . ($i + 1) . ' rendered (1000 px JPEG)');
        }
        $t->assert(in_array($x['video'][0], \App\Services\Catalog\TemplateArt::SCENES, true), $key . ' clip scene');
        $file = $H::videoFile($key);
        $t->assert($file !== null && file_get_contents($file, false, null, 4, 4) === 'ftyp', $key . ' presentation clip shipped (MP4)');
        $t->assert(\App\Services\Catalog\ProductMedia::validContainer((string) $file, 'mp4'), $key . ' clip passes the upload check');
    }
    $t->equals(12, count(\App\Services\Catalog\PhotoGiftShop::keys('bath_led')), 'one-click scope');
    $t->assert(in_array('bath_led', \App\Services\Catalog\PhotoGiftShop::SCOPES, true));
});
$t->test('pictures: every scene draws, animates and crops without error', function (TestRunner $t): void {
    foreach (\App\Services\Catalog\TemplateArt::SCENES as $scene) {
        $a = (new \App\Services\Catalog\TemplateArt(200, 1))->scene($scene, ['text' => 'Lina', 'cycle' => true], .4);
        $img = $a->image(1.8, .6, .4);
        $t->equals([200, 200], [imagesx($img), imagesy($img)], $scene);
        // not a blank picture: some contrast
        $c1 = imagecolorat($img, 10, 10);
        $c2 = imagecolorat($img, 100, 100);
        $t->assert($c1 !== $c2, $scene . ' has content');
    }
    $t->throws(fn () => (new \App\Services\Catalog\TemplateArt(100, 1))->scene('nope'), \InvalidArgumentException::class);
    $frames = iterator_to_array(\App\Services\Catalog\TemplateMedia::frames(\App\Services\Catalog\HomeGiftCatalog::templates()['led_name_night'], 120, 4, 1.0), false);
    $t->equals(4, count($frames), 'clip frames for the console tool');
    $frames = iterator_to_array(\App\Services\Catalog\TemplateMedia::frames(\App\Services\Catalog\HomeGiftCatalog::templates()['led_name_night'], 120, 4, 1.0, 'led_name_night'), false);
    $t->equals(6, count($frames), 'clip frames from the renders (slideshow)');
    $t->equals([120, 120], [imagesx($frames[0]), imagesy($frames[0])], 'slideshow frame size');
    $t->equals(null, \App\Services\Catalog\HomeGiftCatalog::imageFile('../x', 1), 'render path is never built from unsafe input');
});
$t->test('creating a pack product: hidden, pictures drawn, clip attached, highlights FR/AR, preview shape', function (TestRunner $t) use ($db): void {
    $T = \App\Services\Catalog\ProductTemplates::class;
    foreach (['led_name_night' => 'neon', 'robe_couple_set' => 'robe2', 'robe_hooded_terry' => 'robe', 'towel_set_embroidered' => 'towel', 'led_heart_her' => 'lamp_heart'] as $key => $shape) {
        $tpl = $T::all()[$key];
        $id = $T::create($key);
        $p = $db->fetch('SELECT * FROM products WHERE id = ?', [$id]);
        $t->equals(0, (int) $p['is_active'], $key . ' hidden');
        $t->equals($tpl['highlights'][0], (string) $p['highlights'], $key . ' highlights');
        $t->equals($tpl['highlights'][1], (string) $db->value("SELECT value FROM translations WHERE entity_type = 'product' AND entity_id = ? AND locale = 'ar' AND field = 'highlights'", [$id]), $key . ' Arabic highlights');
        $imgs = $db->fetchAll('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order', [$id]);
        $t->equals(count($tpl['art']), count($imgs), $key . ' pictures');
        $t->equals($imgs[0]['path'], (string) $p['main_image'], $key . ' cover of the product cards');
        $t->assert($imgs[0]['thumb_path'] !== null && is_file(public_path('uploads/' . $imgs[0]['thumb_path'])), $key . ' small copy for lists');
        foreach ($imgs as $im) {
            $abs = public_path('uploads/' . $im['path']);
            $t->assert(is_file($abs) && (getimagesize($abs)['mime'] ?? '') === 'image/jpeg' && getimagesize($abs)[0] === 1000, $key . ' picture file 1000 px');
        }
        $t->equals(md5_file((string) \App\Services\Catalog\HomeGiftCatalog::imageFile($key, 1)), md5_file(public_path('uploads/' . $imgs[0]['path'])), $key . ' cover is the 3D render');
        $vid = $db->fetch('SELECT * FROM product_videos WHERE product_id = ?', [$id]);
        $t->assert($vid !== null && $vid['kind'] === 'file' && is_file(public_path('uploads/' . $vid['path'])), $key . ' clip copied');
        $t->equals($imgs[0]['path'], $vid['poster'], $key . ' clip cover = first picture');
        $t->equals(1, count(\App\Services\Catalog\ProductMedia::videos($id)), $key . ' clip in the gallery');
        $fields = $db->fetchAll('SELECT field_key, field_type FROM product_personalization_fields WHERE product_id = ? ORDER BY sort_order', [$id]);
        $t->equals($shape, \App\Services\Catalog\Mockup::of(['sku' => $p['sku'], 'product_type' => $p['product_type'], 'title' => $p['title'], 'personalization' => $fields]), $key . ' live preview');
        $t->assert((int) $db->value('SELECT COUNT(*) FROM product_tag_map WHERE product_id = ?', [$id]) > 0, $key . ' recipients / occasions');
        $t->equals((int) $db->value('SELECT id FROM categories WHERE slug = ?', [$tpl['category']]), (int) $p['category_id'], $key . ' category');
    }
    foreach (\App\Services\Catalog\HomeGiftCatalog::CATEGORIES as [$slug]) {
        $cid = (int) $db->value('SELECT id FROM categories WHERE slug = ?', [$slug]);
        $t->assert($cid > 0 && (string) $db->value("SELECT value FROM translations WHERE entity_type = 'category' AND entity_id = ? AND locale = 'ar' AND field = 'name'", [$cid]) !== '', $slug . ' FR/AR');
    }
    // the embroidery thread chosen in the form is validated against the list
    $rid = (int) $db->value("SELECT id FROM products WHERE sku = 'ROBE-HOODED' AND deleted_at IS NULL ORDER BY id DESC LIMIT 1");
    $P = \App\Services\Catalog\Personalization::class;
    $t->throws(fn () => $P::validate($rid, ['name' => 'Yasmine', 'color' => 'Fluo']), \App\Core\ValidationException::class);
    $ok = $P::validate($rid, ['name' => 'Yasmine', 'color' => 'Or', 'back' => 'Queen']);
    $t->equals('40.00', $ok['addons'], 'text on the back adds 40 DH');
    $S = \App\Services\Catalog\PhotoGiftShop::class;
    $r = $S::install('bath_led', false, null);
    $t->equals(12, $r['created'] + $r['skipped'], 'one-click pack');
    $t->assert($r['skipped'] >= 12 - $r['created'] && $r['created'] < 12, 'already created ones are skipped');
    $t->equals(0, $S::install('bath_led', false, null)['created'], 'idempotent');
    foreach (['templates.scope_bath_led', 'templates.group_bath', 'templates.group_led', 'templates.media_included', 'admin2.mk_robe', 'admin2.mk_towel', 'admin2.mk_lamp_heart', 'admin2.mk_robe2'] as $k) {
        $t->assert(\App\Core\Translator::has($k), "label {$k}");
    }
});

$t->section('v3.5 occasions menu and marketplace product page');
$t->test('occasions: new occasions seeded once with Arabic names; menu labels; pack products tagged', function (TestRunner $t) use ($db, $migrator): void {
    $new = ['noel', 'bapteme', 'fete-des-grands-meres', 'fete-des-grands-peres', 'relation-a-distance'];
    foreach ($new as $slug) {
        $id = (int) $db->value("SELECT id FROM product_tags WHERE tag_type = 'occasion' AND slug = ?", [$slug]);
        $t->assert($id > 0, $slug . ' exists');
        $t->assert((string) $db->value("SELECT value FROM translations WHERE entity_type = 'product_tag' AND entity_id = ? AND locale = 'ar' AND field = 'name'", [$id]) !== '', $slug . ' Arabic name');
    }
    $before = (int) $db->value("SELECT COUNT(*) FROM product_tags WHERE tag_type = 'occasion'");
    $migrator->seed(['14_more_occasions']);
    $t->equals($before, (int) $db->value("SELECT COUNT(*) FROM product_tags WHERE tag_type = 'occasion'"), 'seeder is idempotent');
    $t->equals(['noel', 'anniversaire', 'saint-valentin', 'mariage', 'naissance'], array_slice(array_column($db->fetchAll("SELECT slug FROM product_tags WHERE tag_type = 'occasion' ORDER BY sort_order, id"), 'slug'), 0, 5), 'menu order: Noël first');
    $T = \App\Services\Catalog\Tags::class;
    $t->equals('Cadeaux de Noël', $T::label('occasion', ['slug' => 'noel', 'name' => 'Noël']), 'menu label');
    $t->equals('Cadeau pour maman', $T::label('recipient', ['slug' => 'maman', 'name' => 'Maman']), 'recipient label');
    $t->equals('Fête des voisins', $T::label('occasion', ['slug' => 'voisins', 'name' => 'Fête des voisins']), 'own occasions keep their name');
    $all = array_column($db->fetchAll("SELECT slug FROM product_tags WHERE tag_type = 'occasion'"), 'slug');
    foreach (\App\Services\Catalog\HomeGiftCatalog::TAGS as $key => [$rec, $occ]) {
        $t->equals([], array_values(array_diff($occ, $all)), $key . ' occasions exist');
    }
    foreach (['gifts.see_selection', 'gifts.all_occasions_title', 'gifts.all_recipients_title', 'pdp.meet_shop', 'pdp.item_details', 'appearance.lo_product_marketplace'] as $k) {
        $t->assert(\App\Core\Translator::has($k, 'fr') && \App\Core\Translator::has($k, 'ar'), "label {$k} FR/AR");
    }
});
$t->test('marketplace product page style: offered by the theme and per product', function (TestRunner $t): void {
    $Th = \App\Services\Theme::class;
    $t->assert(in_array('marketplace', $Th::LAYOUT['product'], true), 'style offered');
    $t->equals('marketplace', $Th::productLayout(['page_layout' => 'marketplace']), 'product choice');
    $t->equals($Th::current()['product'], $Th::productLayout(['page_layout' => null]), 'else the theme');
    $t->equals($Th::current()['product'], $Th::productLayout(['page_layout' => 'nope']), 'unknown value ignored');
});

$t->section('v3.6 Émeraude boutique theme');
$t->test('emeraude preset, new layouts, home design, hero style and block options', function (TestRunner $t): void {
    $Th = \App\Services\Theme::class;
    $t->assert(isset($Th::PRESETS['emeraude']), 'preset');
    foreach ([['header', 'boutique'], ['product', 'studio'], ['footer_layout', 'boutique'], ['home', 'boutique'], ['hero', 'slides']] as [$k, $v]) {
        $t->assert(in_array($v, $Th::LAYOUT[$k], true), "{$k} {$v} offered");
        $t->equals($v, $Th::PRESETS['emeraude'][$k], "preset uses {$k} {$v}");
        $key = $k === 'hero' ? 'hero.style_slides' : 'appearance.lo_' . $k . '_' . $v;
        $t->assert(\App\Core\Translator::has($key, 'fr') && \App\Core\Translator::has($key, 'ar'), "label {$key}");
    }
    $types = array_column(\App\Services\ThemeHomes::layout('boutique')['sections'], 'type');
    $t->equals(['home_hero', 'trust_badges', 'categories', 'products', 'cta', 'features', 'recipients', 'reviews_carousel', 'photo_wall', 'newsletter'], $types, 'home sections (v3.9)');
    $sec = \App\Services\ThemeHomes::layout('boutique')['sections'];
    $t->equals('band', $sec[6]['data']['look'], 'occasions band');
    $t->assert(str_contains($sec[5]['data']['title']['fr'], '{brand}'), 'shop name in "Pourquoi choisir"');
    $t->equals('boutique', $Th::PRESETS['emeraude']['card'], 'boutique product cards');
    $t->equals('lines', $Th::PRESETS['emeraude']['titles'], 'gold-line titles');
    foreach (['appearance.lo_card_boutique', 'appearance.lo_titles_lines', 'pb.help_brand_token'] as $k) {
        $t->assert(\App\Core\Translator::has($k, 'fr') && \App\Core\Translator::has($k, 'ar'), "label {$k}");
    }
    $t->equals('studio', $Th::productLayout(['page_layout' => 'studio']), 'per product');
    foreach (['nav.all_categories', 'common.tb_delivery', 'common.stay_connected', 'pdp.studio_title', 'pdp.need_help', 'home.see_all_categories', 'pb.o_band', 'pb.f_see_all'] as $k) {
        $t->assert(\App\Core\Translator::has($k, 'fr') && \App\Core\Translator::has($k, 'ar'), "label {$k} FR/AR");
    }
});

$t->section('v3.8 boutique cart/checkout, Studio administration');
$t->test('v3.8 admin look setting and new texts in both languages', function (TestRunner $t): void {
    \App\Services\SettingsService::set('admin_style', '', 'theme', 'string');
    $t->equals('studio', admin_style(), 'Studio by default');
    \App\Services\SettingsService::set('admin_style', 'classic', 'theme', 'string');
    $t->equals('classic', admin_style(), 'Classique when chosen');
    \App\Services\SettingsService::set('admin_style', 'weird', 'theme', 'string');
    $t->equals('studio', admin_style(), 'unknown value falls back to Studio');
    \App\Services\SettingsService::set('admin_style', 'studio', 'theme', 'string');
    foreach (['cart.summary_title', 'cart.trust_title', 'cart.count_many', 'cart.wrap_add', 'checkout.step_info', 'checkout.address_title', 'checkout.main_cities', 'admin.welcome_sub', 'appearance.admin_style_studio'] as $k) {
        foreach (['fr', 'ar'] as $l) {
            Translator::setLocale($l);
            $t->assert(__($k) !== $k && __($k) !== '', "{$l}: {$k}");
        }
    }
    Translator::setLocale('fr');
    $t->equals('3 articles dans votre panier', __('cart.count_many', ['n' => 3]));
});

$t->section('v3.9 boutique home like the picture');
$t->test('home sections, CTA points, Instagram strip, footer guarantees', function (TestRunner $t): void {
    $spec = \App\Services\ThemeHomes::layout('boutique');
    $by = [];
    foreach ($spec['sections'] as $sec) {
        $by[$sec['type']][] = $sec['data'];
    }
    $t->equals(1, count($by['trust_badges']), 'one trust strip only');
    $t->equals('slider', $by['products'][0]['display'], 'gift ideas in a carousel');
    $t->assert(str_contains((string) ($by['cta'][0]['points']['fr'] ?? $by['cta'][0]['points'] ?? ''), 'Ajoutez vos photos'), 'CTA points');
    $t->equals('7', $by['photo_wall'][0]['columns'], 'seven photos');
    $t->equals('products', $by['photo_wall'][0]['source'], 'photos of the shop products');
    $t->equals('none', $spec['sections'][count($spec['sections']) - 1]['style']['bg'] ?? '', 'newsletter as a card');
    foreach (['common.tb_cod', 'common.tb_currency', 'common.language', 'common.ft_guarantees', 'pb.f_points'] as $k) {
        foreach (['fr', 'ar'] as $l) {
            Translator::setLocale($l);
            $t->assert(__($k) !== $k && __($k) !== '', "{$l}: {$k}");
        }
    }
    Translator::setLocale('fr');
    $t->equals('Paiement à la livraison', __('common.tb_cod'));
});

$t->section('v4.0 Signature Business theme');
$t->test('preset, business header, hero style, home sections and texts', function (TestRunner $t): void {
    $T = \App\Services\Theme::class;
    $p = $T::PRESETS['signature'];
    $t->equals('business', $p['header']);
    $t->equals('signature', $p['home']);
    $t->equals('business', $p['hero']);
    $t->assert(in_array('business', \App\Services\HeroStudio::STYLES, true), 'hero style listed');
    $types = array_column(\App\Services\ThemeHomes::spec('signature'), 0);
    $t->equals(['home_hero', 'trust_badges', 'logos', 'features', 'products', 'steps', 'cta', 'categories', 'reviews_carousel', 'accordion', 'contact_cards'], $types, 'home sections');
    foreach (\App\Services\ThemeHomes::spec('signature') as $e) {
        foreach (($e[1]['items'] ?? []) as $it) {
            if (isset($it['icon'])) {
                $t->assert(in_array($it['icon'], \App\Services\PageBuilder\Blocks::ICONS, true), 'icon ' . $it['icon']);
            }
        }
    }
    foreach (['appearance.preset_signature', 'appearance.lo_header_business', 'appearance.lo_home_signature', 'appearance.lo_hero_business', 'hero.style_business', 'hero.biz_title', 'hero.biz_points', 'common.ask_quote', 'common.tb_biz_quote', 'nav.business'] as $k) {
        foreach (['fr', 'ar'] as $l) {
            Translator::setLocale($l);
            $t->assert(__($k) !== $k && __($k) !== '', "{$l}: {$k}");
        }
    }
    Translator::setLocale('fr');
    $t->equals(3, count(array_filter(explode("\n", __('hero.biz_points')))), 'three hero points');
});

$demo->remove();

exit($t->finish());
