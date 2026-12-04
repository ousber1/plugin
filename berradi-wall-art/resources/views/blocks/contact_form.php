<?php
/** Block: contact form (same handling as the contact page: validation, anti-spam field, e-mail to the shop). */
if (!app()->router()->has('page.contact.send')) {
    return;
}
$c = auth_customer();
?>
<div class="pb-contact">
    <?php if ($d['title'] !== ''): ?><h2 class="section-title mb-2"><?= e($d['title']) ?></h2><?php endif; ?>
    <?php if ($d['text'] !== ''): ?><p class="pb-lead mb-4"><?= nl2br(e($d['text'])) ?></p><?php endif; ?>
    <form method="post" action="<?= e(route('page.contact.send')) ?>" class="row g-3 text-start" novalidate data-once>
        <?= csrf_field() ?>
        <input type="hidden" name="subject" value="<?= e($d['subject']) ?>">
        <div class="hp-field" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="col-md-6"><label class="form-label small" for="<?= e($id) ?>-name"><?= e(__('pages.your_name')) ?></label><input class="form-control" id="<?= e($id) ?>-name" name="name" required maxlength="120" autocomplete="name" value="<?= e($c ? trim($c['first_name'] . ' ' . $c['last_name']) : '') ?>"></div>
        <div class="col-md-6"><label class="form-label small" for="<?= e($id) ?>-email"><?= e(__('auth.email')) ?></label><input class="form-control" id="<?= e($id) ?>-email" type="email" name="email" required autocomplete="email" value="<?= e((string) ($c['email'] ?? '')) ?>"></div>
        <div class="col-12"><label class="form-label small" for="<?= e($id) ?>-phone"><?= e(__('auth.phone')) ?></label><input class="form-control" id="<?= e($id) ?>-phone" type="tel" name="phone" autocomplete="tel" value="<?= e((string) ($c['phone'] ?? '')) ?>"></div>
        <div class="col-12"><label class="form-label small" for="<?= e($id) ?>-msg"><?= e(__('pages.message')) ?></label><textarea class="form-control" id="<?= e($id) ?>-msg" name="message" rows="4" required minlength="10" maxlength="3000"></textarea></div>
        <div class="col-12"><button type="submit" class="btn btn-bwa btn-lg"><?= e(__('pages.send')) ?></button></div>
    </form>
</div>
