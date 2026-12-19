<?php defined('APP') || exit; ?>
<h1>Welcome back</h1>
<p class="muted">Sign in to manage your subscription.</p>
<form method="post" action="<?= e(url('login')) ?>" class="form">
    <?= App\Csrf::field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Email<input type="email" name="email" required autocomplete="email" autofocus></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <p class="right"><a href="<?= e(url('forgot')) ?>">Forgot password?</a></p>
    <button class="btn btn-primary btn-block">Sign in</button>
</form>
<p class="auth-alt">New here? <a href="<?= e(url('register' . ($next ? '?next=' . rawurlencode($next) : ''))) ?>">Create an account</a></p>
