<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Seo, View};

/** Sign in, sign up, password reset, sign out. */
final class AuthC
{
    public static function login(): void
    {
        if (Auth::user()) {
            redirect(Auth::isAdmin() ? 'admin' : 'account');
        }
        Seo::set('Sign In', 'Sign in to manage your streaming subscription.', ['robots' => 'noindex,follow']);
        View::render('auth/login', ['next' => query('next')], 'auth');
    }

    public static function loginPost(): void
    {
        $r = Auth::login(post('email'), (string) ($_POST['password'] ?? ''));
        if ($r !== true) {
            flash('error', (string) $r);
            redirect('login' . (post('next') !== '' ? '?next=' . rawurlencode(post('next')) : ''));
        }
        redirect(Auth::safeNext(post('next'), Auth::isAdmin() ? base_path() . '/admin' : base_path() . '/account'));
    }

    public static function register(): void
    {
        if (Auth::user()) {
            redirect('account');
        }
        if (query('ref') !== '') {
            $_SESSION['ref'] = preg_replace('/[^A-Z0-9]/', '', strtoupper(query('ref')));
        }
        Seo::set('Create Account', 'Create your account to choose a plan and activate instantly.', ['robots' => 'noindex,follow']);
        View::render('auth/register', ['next' => query('next'), 'ref' => $_SESSION['ref'] ?? ''], 'auth');
    }

    public static function registerPost(): void
    {
        if (empty($_POST['terms'])) {
            flash('error', 'Please accept the Terms of Service.');
            redirect('register');
        }
        $id = Auth::register(post('name'), post('email'), (string) ($_POST['password'] ?? ''), post('ref'));
        if (!is_int($id)) {
            flash('error', $id);
            redirect('register');
        }
        Auth::start($id);
        flash('success', 'Welcome! Your account is ready. Choose a plan to get started.');
        redirect(Auth::safeNext(post('next'), base_path() . '/account'));
    }

    public static function forgot(): void
    {
        Seo::set('Forgot Password', '', ['robots' => 'noindex,follow']);
        View::render('auth/forgot', [], 'auth');
    }

    public static function forgotPost(): void
    {
        Auth::sendReset(post('email'));
        flash('success', 'If an account exists for that email, a reset link is on its way.');
        redirect('login');
    }

    public static function reset(): void
    {
        Seo::noindex('Choose a New Password');
        View::render('auth/reset', ['token' => query('token')], 'auth');
    }

    public static function resetPost(): void
    {
        $r = Auth::resetPassword(post('token'), (string) ($_POST['password'] ?? ''));
        if ($r !== true) {
            flash('error', (string) $r);
            redirect('reset?token=' . rawurlencode(post('token')));
        }
        flash('success', 'Password updated. Sign in with your new password.');
        redirect('login');
    }

    public static function logout(): void
    {
        Auth::logout();
        redirect('');
    }
}
