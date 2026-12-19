<?php defined('APP') || exit; ?>
<h1>Choose a new password</h1>
<form method="post" action="<?= e(url('reset')) ?>" class="form">
    <?= App\Csrf::field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
    <label>New password<input type="password" name="password" required minlength="8" autocomplete="new-password" autofocus></label>
    <button class="btn btn-primary btn-block">Save password</button>
</form>
