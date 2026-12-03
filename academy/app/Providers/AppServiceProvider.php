<?php

namespace App\Providers;

use App\Models\CertificateRequest;
use App\Models\ContactMessage;
use App\Models\Course;
use App\Models\Order;
use App\Models\User;
use App\Services\ProgressService;
use App\Support\CacheGuard;
use App\Support\Locales;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProgressService::class);
    }

    public function boot(): void
    {
        // Caches built from the command line are fingerprinted too.
        Event::listen(CommandFinished::class, function ($e) {
            if (in_array($e->command, ['optimize', 'config:cache', 'route:cache', 'event:cache'], true) && $e->exitCode === 0) {
                CacheGuard::stamp(base_path());
            }
        });
        Paginator::defaultView('partials.pagination');

        Gate::define('admin', fn (User $user) => $user->isAdmin());
        Gate::define('manage-course', fn (User $user, Course $course) => $user->canManageCourse($course));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
        // Shopping: adding to cart / coupons is frequent; placing orders is limited separately.
        RateLimiter::for('shop', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('checkout', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute(6)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(600)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->id ?: $request->ip()));

        MailSettings::apply();
        $this->adminEmailNotifications();

        View::composer('*', function ($view) {
            $view->with([
                'siteName' => Settings::siteName(),
                'dir' => Locales::dir(),
            ]);
        });
    }

    /** Optional emails to the admins (Settings → البريد الإلكتروني). */
    private function adminEmailNotifications(): void
    {
        $n = MailSettings::class;
        CertificateRequest::created(function ($r) use ($n) {
            $r->loadMissing(['user', 'course']);
            $n::notify('certificate_request', 'طلب شهادة جديد '.$r->reference, [
                'المرجع' => $r->reference, 'الاسم' => $r->user?->name ?? 'زائر (واتساب)', 'الدورة' => (string) ($r->course?->tr('title') ?? ''),
                'الاستلام' => $r->delivery_method === 'pickup' ? 'من المركز' : 'بالتوصيل',
            ], route('admin.certificate-requests.show', $r));
        });
        Order::created(fn ($o) => $n::notify('order', 'طلب جديد في المتجر '.$o->reference, [
            'المرجع' => $o->reference, 'الاسم' => (string) $o->name, 'الهاتف' => (string) $o->phone, 'البريد' => (string) $o->email,
            'المبلغ' => $o->totalLabel(), 'طريقة الدفع' => (string) $o->payment_method,
        ], route('admin.orders.show', $o)));
        ContactMessage::created(fn ($m) => $n::notify('contact', 'رسالة تواصل جديدة', [
            'الاسم' => (string) $m->name, 'البريد' => (string) $m->email, 'الهاتف' => (string) ($m->phone ?: '—'),
            'الموضوع' => (string) ($m->subject ?: '—'), 'الرسالة' => Str::limit((string) $m->body, 600),
        ], route('admin.messages.show', $m)));
        User::created(fn ($u) => $n::notify('register', 'تسجيل مستخدم جديد', [
            'الاسم' => (string) $u->name, 'البريد' => (string) $u->email,
        ], route('admin.users.edit', $u)));
    }
}
