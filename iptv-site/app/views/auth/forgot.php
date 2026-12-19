<?php defined('APP') || exit; ?>
<h1>Reset your password</h1>
<p class="muted">Enter your email and we will send you a reset link.</p>
<form method="post" action="<?= e(url('forgot')) ?>" class="form">
    <?= App\Csrf::field() ?>
    <label>Email<input type="email" name="email" required autocomplete="email" autofocus></label>
    <button class="btn btn-primary btn-block">Send reset link</button>
</form>
<p class="auth-alt"><a href="<?= e(url('login')) ?>">Back to sign in</a></p>
