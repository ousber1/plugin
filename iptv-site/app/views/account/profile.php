<?php defined('APP') || exit; ?>
<div class="page-title"><div><h1>Profile</h1><p class="muted">Your website login. Your streaming login details are separate and shown in My subscriptions.</p></div></div>
<form class="card form narrow-card" method="post" action="<?= e(url('account/profile')) ?>">
    <?= App\Csrf::field() ?>
    <label>Full name<input name="name" value="<?= e($user['name']) ?>" maxlength="80" autocomplete="name"></label>
    <label>Email<input value="<?= e($user['email']) ?>" disabled></label>
    <h2 class="mt">Change password</h2>
    <label>Current password<input type="password" name="current_password" autocomplete="current-password"></label>
    <label>New password<input type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary">Save changes</button>
</form>
