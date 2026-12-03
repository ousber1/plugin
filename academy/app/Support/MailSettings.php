<?php

namespace App\Support;

use App\Mail\AdminNotice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Outgoing email configured from the admin panel (Settings → البريد الإلكتروني).
 * When enabled, these values override MAIL_* from .env for every email the site sends:
 * account verification, password reset, test emails and admin notifications.
 */
class MailSettings
{
    /** Ready-made server settings (host, port, encryption). */
    public const PRESETS = [
        'cpanel' => ['label' => 'cPanel / بريد استضافتك', 'host' => 'mail.yourdomain.com', 'port' => 465, 'encryption' => 'ssl', 'hint' => 'استبدل yourdomain.com بنطاقك، واستعمل بريدًا أنشأته في cPanel ← Email Accounts.'],
        'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls', 'hint' => 'فعّل التحقق بخطوتين ثم أنشئ «كلمة مرور التطبيقات» واستعملها هنا بدل كلمة مرورك العادية.'],
        'outlook' => ['label' => 'Outlook / Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'hint' => ''],
        'hostinger' => ['label' => 'Hostinger', 'host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl', 'hint' => ''],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'encryption' => 'ssl', 'hint' => ''],
        'brevo' => ['label' => 'Brevo (Sendinblue)', 'host' => 'smtp-relay.brevo.com', 'port' => 587, 'encryption' => 'tls', 'hint' => 'اسم المستخدم وكلمة المرور من Brevo ← SMTP & API.'],
    ];

    public const EVENTS = [
        'certificate_request' => 'طلب شهادة جديد',
        'order' => 'طلب جديد في المتجر',
        'receipt' => 'رفع وصل دفع',
        'contact' => 'رسالة تواصل جديدة',
        'register' => 'تسجيل مستخدم جديد',
    ];

    public static function enabled(): bool
    {
        return (bool) Settings::get('mail_enabled') && (Settings::get('mail_mailer') !== 'smtp' || trim((string) Settings::get('mail_host')) !== '');
    }

    /** Push the admin settings into Laravel's mail config (called on boot). */
    public static function apply(): void
    {
        try {
            $from = trim((string) Settings::get('mail_from_address'));
            if ($from !== '') {
                config(['mail.from.address' => $from, 'mail.from.name' => trim((string) Settings::get('mail_from_name')) ?: Settings::siteName()]);
            }
            if (! self::enabled()) {
                return;
            }
            $mailer = Settings::get('mail_mailer', 'smtp');
            if ($mailer === 'smtp') {
                $enc = Settings::get('mail_encryption', 'tls');
                config(['mail.mailers.smtp' => array_merge(config('mail.mailers.smtp', []), [
                    'transport' => 'smtp', 'url' => null,
                    'scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
                    'host' => trim((string) Settings::get('mail_host')),
                    'port' => (int) Settings::get('mail_port', 587),
                    'username' => trim((string) Settings::get('mail_username')) ?: null,
                    'password' => Settings::get('mail_password') ?: null,
                    'timeout' => 15,
                    'auto_tls' => $enc !== 'none',
                ])]);
            }
            config(['mail.default' => $mailer]);
            if (app()->resolved('mail.manager')) {
                app('mail.manager')->forgetMailers();
            }
        } catch (\Throwable $e) {
            Log::warning('Mail settings not applied: '.$e->getMessage());
        }
    }

    /** @return string[] */
    public static function adminRecipients(): array
    {
        $list = preg_split('/[\s,;]+/', (string) (Settings::get('mail_admin_to') ?: Settings::get('contact_email')));

        return array_values(array_unique(array_filter($list, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    }

    public static function wants(string $event): bool
    {
        $n = Settings::get('mail_notify');

        return self::enabled() && is_array($n) && ! empty($n[$event]);
    }

    /**
     * Email the admins about an event, after the response is sent (never slows or breaks
     * the visitor's request; failures are only logged).
     *
     * @param  array<string, string>  $lines
     */
    public static function notify(string $event, string $subject, array $lines = [], ?string $url = null): void
    {
        if (! self::wants($event) || ! ($to = self::adminRecipients())) {
            return;
        }
        dispatch(function () use ($to, $subject, $lines, $url) {
            try {
                Mail::to($to)->send(new AdminNotice($subject, $lines, $url));
            } catch (\Throwable $e) {
                Log::warning('Admin notification email failed: '.$e->getMessage());
            }
        })->afterResponse();
    }
}
