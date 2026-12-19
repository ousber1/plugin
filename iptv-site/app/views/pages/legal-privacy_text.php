<?php defined('APP') || exit; $n = e(setting('site_name')); ?>
<p class="muted">Template text — the site owner should review it and replace it in Admin → Settings → Legal.</p>
<h2>What we collect</h2><p><?= $n ?> stores your name, email address, a hashed password, your orders, payment references (such as invoice IDs or transaction IDs) and the streaming accounts linked to you. We log IP addresses for security and abuse prevention.</p>
<h2>How we use it</h2><p>To create and renew your subscription, process payments, send service emails (activation, expiry reminders, password resets) and answer support requests. We do not sell your data.</p>
<h2>Payment processors</h2><p>Crypto payments are handled by the payment provider shown at checkout, which receives the order amount and reference. Blockchain transactions are public by nature.</p>
<h2>Cookies</h2><p>We use one essential session cookie to keep you signed in. If analytics is enabled, it is described here by the site owner.</p>
<h2>Retention and your rights</h2><p>You can ask us to access, correct or delete your data through the <a href="<?= e(url('contact')) ?>">contact page</a>. Order records may be kept as required for accounting.</p>
<h2>Security</h2><p>Passwords are hashed, sensitive settings are encrypted, and the site is served over HTTPS.</p>
