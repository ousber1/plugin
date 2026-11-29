<?php
/**
 * Site-wide widgets (Apparence → Widgets) and marketing popups (Apparence → Popups).
 * Vars: $pagePreview (bool) — nothing intrusive in the page-builder preview.
 */
use App\Services\Marketing\Popups;
use App\Services\Marketing\Widgets;

if (!\App\Core\App::instance()->isInstalled()) {
    return;
}
$preview = !empty($pagePreview);
$wa = whatsapp_link(null, __('common.whatsapp_greeting'));
$path = \App\Core\Request::current()?->path() ?? '/';
$popups = $preview ? [] : Popups::forPage($path, locale());
$socials = Widgets::socials();
?>
<?php if (Widgets::on('whatsapp') && $wa !== ''): $label = Widgets::whatsappLabel(); ?>
    <a class="whatsapp-fab side-<?= e(Widgets::whatsappSide()) ?><?= $label !== '' ? ' has-label' : '' ?>" href="<?= e($wa) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i><?php if ($label !== ''): ?><span><?= e($label) ?></span><?php endif; ?></a>
<?php endif; ?>
<?php if (Widgets::on('social_float') && $socials !== []): ?>
    <nav class="social-float side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" aria-label="<?= e(__('widgets.follow_us')) ?>">
        <?php foreach ($socials as $n => $u): ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" aria-label="<?= e(ucfirst($n)) ?>"><i class="bi bi-<?= e($n) ?>"></i></a><?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php if (Widgets::on('back_to_top')): ?>
    <button type="button" class="back-to-top side-<?= e(Widgets::whatsappSide() === 'end' ? 'start' : 'end') ?>" data-back-to-top aria-label="<?= e(__('widgets.back_to_top')) ?>" hidden><i class="bi bi-arrow-up"></i></button>
<?php endif; ?>
<?php foreach ($popups as $pp): ?>
    <div class="bwa-popup is-<?= e($pp['layout']) ?> kind-<?= e($pp['kind']) ?>" data-popup='<?= e((string) json_encode(['id' => $pp['id'], 'v' => $pp['version'], 'trigger' => $pp['trigger'], 'value' => $pp['value'], 'device' => $pp['device'], 'frequency' => $pp['frequency'], 'days' => $pp['days']])) ?>'
         <?= $pp['layout'] === 'modal' ? 'role="dialog" aria-modal="true"' : 'role="region"' ?> aria-label="<?= e($pp['title'] !== '' ? $pp['title'] : __('widgets.offer')) ?>" data-event-url="<?= e(url('popup/' . $pp['id'])) ?>" hidden>
        <?php if ($pp['layout'] === 'modal'): ?><div class="bwa-popup-backdrop" data-popup-close></div><?php endif; ?>
        <div class="bwa-popup-box<?= $pp['image'] !== '' && !str_starts_with($pp['layout'], 'bar_') ? ' has-image' : '' ?>">
            <button type="button" class="bwa-popup-close" data-popup-close aria-label="<?= e(__('widgets.close')) ?>"><i class="bi bi-x-lg"></i></button>
            <?php if ($pp['image'] !== '' && !str_starts_with($pp['layout'], 'bar_')): ?><div class="bwa-popup-img"><img src="<?= e(upload_url($pp['image'])) ?>" alt="" loading="lazy"></div><?php endif; ?>
            <div class="bwa-popup-content">
                <?php if ($pp['title'] !== ''): ?><p class="bwa-popup-title"><?= e($pp['title']) ?></p><?php endif; ?>
                <?php if ($pp['body'] !== '' && $pp['kind'] !== 'whatsapp'): ?><p class="bwa-popup-text"><?= nl2br(e($pp['body'])) ?></p><?php endif; ?>
                <?php if ($pp['coupon'] !== ''): ?>
                    <button type="button" class="pb-code bwa-popup-code" data-pb-copy="<?= e($pp['coupon']) ?>"><i class="bi bi-ticket-perforated"></i> <?= e($pp['coupon']) ?> <small><?= e(__('pb.copy_code')) ?></small></button>
                <?php endif; ?>
                <?php if ($pp['kind'] === 'newsletter'): ?>
                    <form method="post" action="<?= e(route('newsletter.subscribe')) ?>" class="newsletter-form bwa-popup-form" data-newsletter novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="source" value="popup">
                        <div class="input-group">
                            <input type="email" name="email" class="form-control" placeholder="<?= e(__('newsletter.placeholder')) ?>" required autocomplete="email" aria-label="<?= e(__('auth.email')) ?>">
                            <button class="btn btn-gold" type="submit" data-popup-click><?= e($pp['button'] !== '' ? $pp['button'] : __('newsletter.subscribe')) ?></button>
                        </div>
                        <label class="form-check mt-2 small"><input class="form-check-input" type="checkbox" name="consent" value="1" required><span class="form-check-label"><?= e(__('newsletter.consent')) ?></span></label>
                        <div class="newsletter-feedback small mt-1" data-feedback role="status"></div>
                    </form>
                <?php elseif ($pp['url'] !== ''): ?>
                    <a class="btn <?= $pp['kind'] === 'whatsapp' ? 'btn-whatsapp' : 'btn-gold' ?>" href="<?= e(\App\Services\PageBuilder\Markup::href($pp['url'])) ?>" data-popup-click<?= str_starts_with($pp['url'], 'https://') ? ' target="_blank" rel="noopener"' : '' ?>><?php if ($pp['kind'] === 'whatsapp'): ?><i class="bi bi-whatsapp me-2"></i><?php endif; ?><?= e($pp['button'] !== '' ? $pp['button'] : ($pp['kind'] === 'whatsapp' ? 'WhatsApp' : __('home.discover'))) ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
