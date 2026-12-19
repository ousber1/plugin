<?php defined('APP') || exit;
$wa = preg_replace('/\D/', '', (string) setting('support_whatsapp')); $mail = (string) setting('support_email'); $tg = (string) setting('telegram_url'); ?>
<section<?= $attrs ?>><div class="wrap">
    <div class="support-box">
        <span class="support-ic"><?= icon('support', 34) ?></span>
        <div>
            <?php if ($d['eyebrow'] !== '') : ?><p class="eyebrow"><?= e($d['eyebrow']) ?></p><?php endif; ?>
            <h2><?= e($d['title']) ?></h2>
            <?php if ($d['text'] !== '') : ?><p class="muted"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
            <div class="btn-row">
                <?php if ($d['btn_text'] !== '') : ?><a class="btn btn-primary" href="<?= e(App\Builder::href($d['btn_url'])) ?>"><?= e($d['btn_text']) ?></a><?php endif; ?>
                <?php if (!empty($d['show_contacts'])) : ?>
                    <?php if ($wa) : ?><a class="btn btn-ghost" href="https://wa.me/<?= e($wa) ?>" rel="noopener" target="_blank"><?= icon('chat', 17) ?> WhatsApp</a><?php endif; ?>
                    <?php if ($tg) : ?><a class="btn btn-ghost" href="<?= e($tg) ?>" rel="noopener" target="_blank"><?= icon('chat', 17) ?> Telegram</a><?php endif; ?>
                    <?php if ($mail) : ?><a class="btn btn-ghost" href="mailto:<?= e($mail) ?>"><?= icon('mail', 17) ?> Email</a><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div></section>
