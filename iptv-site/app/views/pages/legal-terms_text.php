<?php defined('APP') || exit; $n = e(setting('site_name')); ?>
<p class="muted">Template text — the site owner should review it with a legal adviser and replace it in Admin → Settings → Legal.</p>
<h2>1. The service</h2><p><?= $n ?> sells time-limited access to a streaming subscription. Each plan lasts for the number of months shown at purchase and does not renew automatically.</p>
<h2>2. Your account</h2><p>You must give a valid email address and keep your password and streaming login details private. Each plan allows the number of simultaneous connections shown at purchase. Sharing an account beyond that limit may lead to suspension.</p>
<h2>3. Payments</h2><p>Prices are shown in <?= e(setting('currency', 'USD')) ?>. Payments are made in cryptocurrency through the payment methods shown at checkout. Your subscription is activated only after the payment is confirmed. Network fees are paid by the sender.</p>
<h2>4. Acceptable use</h2><p>You agree to use the service for personal, lawful viewing only and not to resell, redistribute or record content.</p>
<h2>5. Availability</h2><p>We aim for continuous service but do not guarantee that any channel or programme will be available at all times. Content line-ups can change.</p>
<h2>6. Changes</h2><p>We may update these terms. The version published on this page applies to new purchases.</p>
<h2>7. Contact</h2><p>Questions? Use our <a href="<?= e(url('contact')) ?>">contact page</a>.</p>
