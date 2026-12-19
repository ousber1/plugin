<?php
/**
 * One-page web installer for cPanel shared hosting.
 * Refuses to run once app/config.php exists. Delete the /install folder after installing.
 */
declare(strict_types=1);

$root   = dirname(__DIR__);
$config = $root . '/app/config.php';

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

session_start();
if (empty($_SESSION['inst_csrf'])) {
    $_SESSION['inst_csrf'] = bin2hex(random_bytes(16));
}

$checks = [
    'PHP 8.1 or newer'           => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO MySQL extension'        => extension_loaded('pdo_mysql'),
    'Sodium extension'           => extension_loaded('sodium'),
    'cURL extension'             => extension_loaded('curl'),
    'mbstring extension'         => extension_loaded('mbstring'),
    'app/ folder is writable'    => is_writable($root . '/app'),
    'storage/ folder is writable'=> is_writable($root . '/storage') && is_writable($root . '/storage/logs'),
];
$ok      = !in_array(false, $checks, true);
$errors  = [];
$done    = false;
$manual  = '';
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$guessed = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))), '/');

if (is_file($config)) {
    $done = true;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $ok) {
    $in = static fn(string $k): string => trim((string) ($_POST[$k] ?? ''));
    if (!hash_equals($_SESSION['inst_csrf'], $in('csrf'))) {
        $errors[] = 'Session expired, please submit again.';
    }
    $db = ['host' => $in('db_host') ?: 'localhost', 'port' => (int) ($in('db_port') ?: 3306), 'name' => $in('db_name'), 'user' => $in('db_user'), 'pass' => (string) ($_POST['db_pass'] ?? '')];
    $url = rtrim($in('site_url'), '/');
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        $errors[] = 'Enter a valid site URL (e.g. https://example.com).';
    }
    if ($in('site_name') === '') {
        $errors[] = 'Enter your site name.';
    }
    if (!filter_var($in('admin_email'), FILTER_VALIDATE_EMAIL) || strlen((string) ($_POST['admin_pass'] ?? '')) < 10) {
        $errors[] = 'Enter a valid admin email and a password of at least 10 characters.';
    }
    if (!$errors) {
        try {
            $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            foreach (array_filter(array_map('trim', explode(';', (string) preg_replace('/^--.*$/m', '', (string) file_get_contents(__DIR__ . '/schema.sql'))))) as $sql) {
                $pdo->exec($sql);
            }
            if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                throw new RuntimeException('This database already contains users. Use an empty database.');
            }
            $now = gmdate('Y-m-d H:i:s');
            $set = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
            foreach (['site_name' => $in('site_name'), 'currency' => strtoupper($in('currency') ?: 'USD'), 'support_email' => $in('admin_email'), 'mail_from' => ''] as $k => $v) {
                $set->execute([$k, $v]);
            }
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status, ref_code, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$in('admin_name') ?: 'Admin', strtolower($in('admin_email')), password_hash((string) $_POST['admin_pass'], PASSWORD_DEFAULT), 'admin', 'active', 'ADMIN' . strtoupper(bin2hex(random_bytes(3))), $now]);
            if (!empty($_POST['demo'])) {
                $plan = $pdo->prepare('INSERT INTO plans (name, slug, months, price, baseline_monthly, connections, features, badge, featured, sort, active) VALUES (?,?,?,?,?,?,?,?,?,?,1)');
                $feat = "Full channel line-up\nMovies & series library\nHD / 4K where available\nAll devices supported";
                foreach ([['Starter', 'starter', 1, '15.00', 0, '', 0, 10], ['Standard', 'standard', 3, '39.00', 1, '', 0, 20], ['Plus', 'plus', 6, '69.00', 1, '', 0, 30], ['Premium', 'premium', 12, '119.00', 1, 'Best value', 1, 40]] as $p) {
                    $plan->execute([$p[0], $p[1], $p[2], $p[3], '15.00', 1, $feat, $p[5], $p[6], $p[7]]);
                }
                $pdo->prepare('INSERT INTO posts (slug, title, excerpt, body, published, published_at, updated_at) VALUES (?,?,?,?,1,?,?)')
                    ->execute(['how-to-set-up-your-subscription', 'How to set up your subscription on any device', 'A quick guide to installing a player and adding your account details.', "After your payment is confirmed, open **My subscriptions** in your dashboard to see your server URL, username, password and M3U address.\n\n## Smart TV and Fire TV\n\n1. Install a compatible IPTV player from your TV's app store.\n2. Choose the **Xtream Codes** login option.\n3. Enter the server URL, username and password from your dashboard.\n\n## Phone and tablet\n\nInstall a compatible player from Google Play or the App Store and paste your details or the M3U link.\n\n## Computer\n\nUse a desktop IPTV player and paste your M3U address.\n\nNeed help? Contact our support team from your dashboard.", $now, $now]);
            }
            $php = "<?php\n// Generated by the installer on {$now} UTC. Keep this file private.\nreturn " . var_export([
                'db'       => $db,
                'base_url' => $url,
                'app_key'  => base64_encode(random_bytes(32)),
                'cron_key' => bin2hex(random_bytes(16)),
                'debug'    => false,
            ], true) . ";\n";
            if (@file_put_contents($config, $php, LOCK_EX) === false) {
                $manual = $php;
            } else {
                @chmod($config, 0640);
            }
            $done = true;
        } catch (Throwable $e) {
            $errors[] = 'Installation failed: ' . $e->getMessage();
        }
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Install</title>
<style>
*{box-sizing:border-box}body{margin:0;font:15px/1.55 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#0a0e17;color:#e8ecf3;display:grid;place-items:center;min-height:100vh;padding:24px}
.card{width:100%;max-width:640px;background:#161d2b;border:1px solid rgba(148,163,184,.15);border-radius:16px;padding:28px}
h1{margin:0 0 4px;font-size:22px}p.m{color:#8c96a8;margin:0 0 18px}h2{font-size:15px;margin:22px 0 10px;color:#93c5fd}
label{display:block;font-size:13px;color:#8c96a8;margin:10px 0 4px}input{width:100%;padding:10px 12px;border-radius:10px;border:1px solid rgba(148,163,184,.2);background:#1d2636;color:#e8ecf3;font:inherit}
.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}button{margin-top:20px;width:100%;padding:13px;border:0;border-radius:10px;background:#3b82f6;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
ul.c{list-style:none;padding:0;margin:0}ul.c li{padding:4px 0}.ok{color:#22c55e}.bad{color:#f87171}.err{background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.4);padding:10px 12px;border-radius:10px;margin-bottom:12px}
pre{background:#0a0e17;padding:12px;border-radius:10px;overflow:auto;font-size:12px}a{color:#60a5fa}.chk{display:flex;gap:8px;align-items:center;margin-top:12px;color:#e8ecf3}.chk input{width:auto}
</style></head><body><div class="card">
<?php if ($done) : ?>
    <h1>Installation complete ✅</h1>
    <?php if ($manual) : ?>
        <p class="err">The installer could not write <code>app/config.php</code>. Create that file in cPanel → File Manager with this content:</p>
        <pre><?= h($manual) ?></pre>
    <?php endif; ?>
    <p class="m">Next steps:</p>
    <ol>
        <li><strong>Delete the <code>install</code> folder</strong> in cPanel → File Manager.</li>
        <li>Add a cron job (every minute) — see the README for the exact command.</li>
        <li>Sign in at <a href="../admin">/admin</a>, then open <strong>Settings</strong> to add your crypto payment keys, MegaOTT token, logo and SEO texts.</li>
    </ol>
<?php else : ?>
    <h1>Install your streaming site</h1>
    <p class="m">Create a MySQL database and user in cPanel → MySQL® Databases first, then fill in this form.</p>
    <ul class="c"><?php foreach ($checks as $label => $pass) : ?><li class="<?= $pass ? 'ok' : 'bad' ?>"><?= $pass ? '✔' : '✘' ?> <?= h($label) ?></li><?php endforeach; ?></ul>
    <?php foreach ($errors as $er) : ?><div class="err"><?= h($er) ?></div><?php endforeach; ?>
    <?php if ($ok) : ?>
    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= h($_SESSION['inst_csrf']) ?>">
        <h2>Database</h2>
        <div class="row"><div><label>Host</label><input name="db_host" value="<?= h($_POST['db_host'] ?? 'localhost') ?>"></div><div><label>Port</label><input name="db_port" value="<?= h($_POST['db_port'] ?? '3306') ?>"></div></div>
        <label>Database name (e.g. cpuser_iptv)</label><input name="db_name" required value="<?= h($_POST['db_name'] ?? '') ?>">
        <div class="row"><div><label>Database user</label><input name="db_user" required value="<?= h($_POST['db_user'] ?? '') ?>"></div><div><label>Database password</label><input type="password" name="db_pass"></div></div>
        <h2>Website</h2>
        <label>Site URL</label><input name="site_url" required value="<?= h($_POST['site_url'] ?? $guessed) ?>">
        <div class="row"><div><label>Site name (your brand)</label><input name="site_name" required value="<?= h($_POST['site_name'] ?? '') ?>" placeholder="Your brand name"></div><div><label>Currency (ISO code)</label><input name="currency" value="<?= h($_POST['currency'] ?? 'USD') ?>" maxlength="3"></div></div>
        <h2>Administrator</h2>
        <label>Name</label><input name="admin_name" value="<?= h($_POST['admin_name'] ?? 'Admin') ?>">
        <div class="row"><div><label>Email</label><input type="email" name="admin_email" required value="<?= h($_POST['admin_email'] ?? '') ?>"></div><div><label>Password (10+ characters)</label><input type="password" name="admin_pass" required minlength="10"></div></div>
        <label class="chk"><input type="checkbox" name="demo" value="1" checked> Add 4 demo plans and a sample blog post (edit prices before going live)</label>
        <button type="submit">Install</button>
    </form>
    <?php else : ?>
        <p class="err">Fix the requirements above (cPanel → Select PHP Version → Extensions, and folder permissions 755), then reload this page.</p>
    <?php endif; ?>
<?php endif; ?>
</div></body></html>
