<?php defined('APP') || exit; ?>
<h1>Create your account</h1>
<p class="muted">It takes less than a minute.</p>
<form method="post" action="<?= e(url('register')) ?>" class="form">
    <?= App\Csrf::field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
    <label>Full name<input name="name" required maxlength="80" autocomplete="name" autofocus></label>
    <label>Email<input type="email" name="email" required autocomplete="email"></label>
    <label>Password <small class="muted">(at least 8 characters)</small><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label>Referral code <small class="muted">(optional)</small><input name="ref" maxlength="16" value="<?= e($ref) ?>"></label>
    <label class="check"><input type="checkbox" name="terms" value="1" required> <span>I agree to the <a href="<?= e(url('terms')) ?>" target="_blank">Terms</a> and <a href="<?= e(url('privacy')) ?>" target="_blank">Privacy Policy</a></span></label>
    <button class="btn btn-primary btn-block">Create account</button>
</form>
<p class="auth-alt">Already have an account? <a href="<?= e(url('login')) ?>">Sign in</a></p>
