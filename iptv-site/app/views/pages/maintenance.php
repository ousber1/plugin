<?php defined('APP') || exit; ?>
<div class="center">
    <p class="big404" style="font-size:3.4rem" aria-hidden="true">⚙</p>
    <h1><?= e(setting('maint_title', 'We will be back soon')) ?></h1>
    <p class="muted"><?= nl2br(e(setting('maint_text', 'We are making a few improvements. Your subscription keeps working — please check back in a little while.'))) ?></p>
    <?php if (setting('support_email')) : ?><p class="small muted">Need help now? <a href="mailto:<?= e(setting('support_email')) ?>"><?= e(setting('support_email')) ?></a></p><?php endif; ?>
</div>
