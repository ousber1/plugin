<?php

namespace Tests\Feature;

use App\Mail\AdminNotice;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Support\MailSettings;
use App\Support\Settings;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    private function save(array $over = [])
    {
        return $this->put(route('admin.settings.update', 'mail'), array_merge([
            'mail_enabled' => 1, 'mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => 465, 'mail_encryption' => 'ssl',
            'mail_username' => 'no-reply@example.com', 'mail_password' => 'S3cret-pass', 'mail_from_address' => 'no-reply@example.com',
            'mail_from_name' => 'Académie', 'mail_admin_to' => 'boss@example.com, team@example.com', 'mail_notify' => ['contact' => 1],
        ], $over));
    }

    public function test_admin_configures_smtp_and_password_is_encrypted(): void
    {
        $this->actingAs($this->admin())->get(route('admin.settings.edit', 'mail'))->assertOk()->assertSee('خادم SMTP')->assertSee('smtp.gmail.com');
        $this->save(['mail_host' => 'https://bad host'])->assertSessionHasErrors('mail_host');
        $this->save(['mail_admin_to' => 'boss@example.com, nope'])->assertSessionHasErrors('mail_admin_to');
        $this->save()->assertSessionHas('success');

        $this->assertSame('S3cret-pass', Settings::get('mail_password'));
        $this->assertStringNotContainsString('S3cret-pass', Setting::where('key', 'mail_password')->value('value'));
        $this->assertSame(['boss@example.com', 'team@example.com'], MailSettings::adminRecipients());

        MailSettings::apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.com', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('S3cret-pass', config('mail.mailers.smtp.password'));
        $this->assertSame('no-reply@example.com', config('mail.from.address'));

        // Leaving the password empty keeps it; it is never echoed back in the page.
        $this->save(['mail_password' => '', 'mail_port' => 587, 'mail_encryption' => 'tls'])->assertSessionHas('success');
        $this->assertSame('S3cret-pass', Settings::get('mail_password'));
        $this->get(route('admin.settings.edit', 'mail'))->assertOk()->assertDontSee('S3cret-pass');
        $this->save(['mail_password' => '', 'remove_mail_password' => 1]);
        $this->assertNull(Settings::get('mail_password'));
    }

    public function test_test_email_and_admin_notifications(): void
    {
        Mail::fake();
        $this->actingAs($this->admin());
        $this->save()->assertSessionHas('success');
        $this->post(route('admin.settings.mail.test'), ['to' => 'me@example.com'])->assertSessionHas('success');
        Mail::assertSent(AdminNotice::class, fn ($m) => $m->hasTo('me@example.com') && $m->title === 'رسالة تجريبية');

        ContactMessage::create(['name' => 'Ali', 'email' => 'ali@example.com', 'body' => 'Bonjour, une question.']);
        app()->terminate();
        Mail::assertSent(AdminNotice::class, fn ($m) => $m->hasTo('boss@example.com') && $m->hasTo('team@example.com') && str_contains($m->title, 'رسالة تواصل'));

        // Disabled event or disabled mail = no email.
        $this->assertFalse(MailSettings::wants('order'));
        Settings::set(['mail_enabled' => false]);
        $this->assertFalse(MailSettings::wants('contact'));
    }

    public function test_mail_settings_are_admin_only(): void
    {
        $this->actingAs($this->student())->get(route('admin.settings.edit', 'mail'))->assertForbidden();
        $this->post(route('admin.settings.mail.test'), ['to' => 'x@example.com'])->assertForbidden();
    }
}
