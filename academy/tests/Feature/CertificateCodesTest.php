<?php

namespace Tests\Feature;

use App\Models\IssuedCertificate;
use App\Support\Settings;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateCodesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    private function issue(string $kind): IssuedCertificate
    {
        $this->actingAs($this->admin())->post(route('admin.certificates.store'), [
            'holder_name' => 'Driss El Karrad', 'course_title' => 'Électromécanique', 'issued_on' => now()->toDateString(), 'kind' => $kind,
        ])->assertRedirect();

        return IssuedCertificate::latest('id')->first();
    }

    public function test_certificates_and_diplomas_get_different_codes(): void
    {
        $cert = $this->issue('certificate');
        $dip = $this->issue('diploma');
        $this->assertMatchesRegularExpression('/^NB-[2-9A-HJ-NP-Z]{4}-[2-9A-HJ-NP-Z]{4}$/', $cert->code);
        $this->assertMatchesRegularExpression('/^DP-'.now()->year.'-[2-9A-HJ-NP-Z]{6}$/', $dip->code);

        // Prefix and shape are configurable; prefixes must differ.
        $base = ['whatsapp_template' => 'Cert {course} {reference}', 'code_format_certificate' => 'long', 'code_format_diploma' => 'year'];
        $this->put(route('admin.settings.update', 'whatsapp'), $base + ['code_prefix_certificate' => 'CRT', 'code_prefix_diploma' => 'crt'])->assertSessionHasErrors('code_prefix_diploma');
        $this->put(route('admin.settings.update', 'whatsapp'), $base + ['code_prefix_certificate' => 'CRT', 'code_prefix_diploma' => 'dip', 'verify_kind_choice' => 1])->assertSessionHas('success');
        $this->assertSame('DIP', Settings::get('code_prefix_diploma'));
        $this->assertMatchesRegularExpression('/^CRT-\w{4}-\w{4}-\w{4}$/', $this->issue('certificate')->code);
        $this->assertStringStartsWith('DIP-', $this->issue('diploma')->code);

        // Older code without the kind's prefix: admin can generate a new one.
        $this->post(route('admin.certificates.regenerate-code', $dip))->assertSessionHas('success');
        $this->assertStringStartsWith('DIP-', $dip->fresh()->code);
        $this->get(route('verify.show', $dip->code))->assertNotFound();
    }

    public function test_verify_page_asks_certificate_or_diploma(): void
    {
        $cert = $this->issue('certificate');
        $dip = $this->issue('diploma');
        auth()->logout();

        $this->get(route('verify.index'))->assertOk()->assertSee('ما نوع الوثيقة؟')->assertSee('name="type"', false)->assertSee('DP-'.now()->year.'-XXXXXX');
        $this->get(route('verify.index', ['code' => strtolower($dip->code), 'type' => 'diploma']))->assertRedirect(route('verify.show', ['code' => $dip->code, 'type' => 'diploma']));

        $this->get(route('verify.show', ['code' => $dip->code, 'type' => 'diploma']))->assertOk()->assertSee('دبلوم صالح');
        $this->get(route('verify.show', ['code' => $cert->code, 'type' => 'certificate']))->assertOk()->assertSee('شهادة صالحة');
        // Wrong type = no match.
        $this->get(route('verify.show', ['code' => $dip->code, 'type' => 'certificate']))->assertNotFound()->assertSee('تأكّد أيضًا من اختيار نوع الوثيقة');
        $this->get(route('verify.show', ['code' => $cert->code, 'type' => 'diploma']))->assertNotFound()->assertSee('لم نجد دبلومًا بهذا الرمز');
        // QR links (no type) keep working for both.
        $this->get(route('verify.show', $dip->code))->assertOk()->assertSee('دبلوم صالح');

        Settings::set(['verify_kind_choice' => false]);
        $this->get(route('verify.index'))->assertOk()->assertDontSee('name="type"', false);
    }
}
