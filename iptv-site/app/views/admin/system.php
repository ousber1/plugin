<?php defined('APP') || exit; ?>
<div class="a-title"><div><h1>System status</h1><p>Server checks for your cPanel hosting.</p></div></div>
<div class="a-grid">
    <section class="a-card span2">
        <div class="a-card-head"><h2>Health checks</h2></div>
        <ul class="checklist"><?php foreach ($checks as [$label, $value, $ok]) : ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><span class="ck"><?= $ok ? icon('check', 15) : '!' ?></span><strong><?= e($label) ?></strong><span><?= e($value) ?></span></li><?php endforeach; ?></ul>
    </section>
    <section class="a-card">
        <div class="a-card-head"><h2>Records</h2></div>
        <dl class="dl compact"><?php foreach ($counts as $t => $n) : ?><div><dt><?= e(ucfirst($t)) ?></dt><dd><?= number_format($n) ?></dd></div><?php endforeach; ?></dl>
    </section>
</div>
<section class="a-card">
    <div class="a-card-head"><h2>Recent log lines</h2><span class="muted small">storage/logs — secrets are redacted before writing</span></div>
    <?php if (!$logs) : ?><p class="muted">No log files.</p><?php endif; ?>
    <?php foreach ($logs as $f => $lines) : ?><h3 class="small"><?= e($f) ?></h3><pre class="logbox"><?= e(implode("\n", $lines)) ?></pre><?php endforeach; ?>
</section>
