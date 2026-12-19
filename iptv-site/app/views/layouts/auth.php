<?php defined('APP') || exit; ?>
<!doctype html>
<html lang="en">
<head>
    <?php include __DIR__ . '/../partials/head.php'; ?>
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body class="site auth-page">
<main class="auth-wrap" id="main">
    <div class="auth-card">
        <div class="auth-brand"><?php include __DIR__ . '/../partials/brand.php'; ?></div>
        <?php include __DIR__ . '/../partials/flash.php'; ?>
        <?= $content ?>
    </div>
    <p class="auth-foot muted"><a href="<?= e(url('')) ?>">← Back to <?= e(setting('site_name')) ?></a></p>
</main>
<?php include __DIR__ . "/../partials/beacon.php"; ?>
</body>
</html>
