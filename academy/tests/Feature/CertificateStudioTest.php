<?php

namespace Tests\Feature;

use App\Models\IssuedCertificate;
use App\Support\CertStudio;
use App\Support\Settings;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CertificateStudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    private function issue(array $extra = []): IssuedCertificate
    {
        $this->actingAs($this->admin())->post(route('admin.certificates.store'), $extra + [
            'holder_name' => 'سلمى العلوي', 'course_title' => 'التسويق الرقمي', 'issued_on' => now()->toDateString(),
            'city' => 'فاس', 'phone' => '0611223344', 'gender' => 'f', 'duration' => '40 ساعة',
        ])->assertRedirect();

        return IssuedCertificate::latest('id')->firstOrFail();
    }

    public function test_city_and_phone_are_private_and_pdf_page_has_qr_and_code(): void
    {
        $cert = $this->issue();
        $this->assertSame('فاس', $cert->city);
        $this->assertSame('0611223344', $cert->phone);

        $this->get(route('admin.certificates.index'))->assertSee('فاس')->assertSee('0611223344');
        $page = $this->get(route('admin.certificates.show', ['certificate' => $cert, 'pdf' => 1]))->assertOk()
            ->assertSee('تحميل PDF')->assertSee('js/vendor/jspdf.umd.min.js', false)->assertSee('بيانات خاصة');
        $state = CertStudio::state($cert);
        $this->assertSame($cert->code, $state['data']['code']);
        $this->assertStringContainsString('<svg', $state['data']['qr']);
        $this->assertStringNotContainsString('0611223344', json_encode($state, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('فاس', json_encode($state, JSON_UNESCAPED_UNICODE));

        // Public verification never shows them (even with PDF download allowed).
        Settings::set(['cert_studio' => array_merge(CertStudio::get(), ['publicPdf' => true])]);
        auth()->logout();
        $res = $this->get(route('verify.show', $cert->code))->assertOk()->assertSee('سلمى العلوي')->assertSee('تحميل الشهادة PDF');
        $this->assertStringNotContainsString('0611223344', $res->getContent());
        $this->assertStringNotContainsString('فاس', $res->getContent());

        // Edit private fields from the certificate page.
        $this->actingAs($this->admin())->put(route('admin.certificates.update', $cert), [
            'holder_name' => 'سلمى العلوي', 'course_title' => 'التسويق الرقمي', 'issued_on' => now()->toDateString(), 'city' => 'مكناس', 'phone' => '0699',
        ])->assertSessionHas('success');
        $this->assertSame('مكناس', $cert->fresh()->city);
    }

    public function test_excel_export_contains_all_fields_and_respects_filters(): void
    {
        $this->issue();
        $this->issue(['holder_name' => 'Karim Tazi', 'city' => 'Rabat', 'phone' => '0700000000']);
        $res = $this->get(route('admin.certificates.export', ['city' => 'Rabat']))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $res->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);
        $this->assertStringContainsString('Karim Tazi', $sheet);
        $this->assertStringContainsString('0700000000', $sheet);
        $this->assertStringContainsString('المدينة', $sheet);
        $this->assertStringNotContainsString('سلمى العلوي', $sheet);

        $ids = IssuedCertificate::pluck('id')->implode(',');
        $this->get(route('admin.certificates.pdf', ['ids' => $ids]))->assertOk()->assertSee('تحميل 2 شهادة PDF');
        $this->actingAs($this->student())->get(route('admin.certificates.export'))->assertForbidden();
    }

    public function test_studio_saves_design_texts_and_images(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin())->get(route('admin.certificates.studio'))->assertOk()->assertSee('استوديو الشهادات')->assertSee('window.STUDIO', false);
        $this->put(route('admin.certificates.studio.update'), [
            'template' => 'premium', 'type' => 'success', 'lang' => 'fr', 'color' => '#141b34', 'color2' => '#d4af37', 'ink' => '#ffffff',
            'font' => 'serif', 'nameStyle' => 'script', 'qrPos' => 'head', 'qrSize' => 110, 'scale' => 105, 'padX' => 90, 'padY' => 80,
            'prefix' => 1, 'showLogo' => 1, 'showCode' => 1, 's1name' => 'Mohamed', 's1role' => ['fr' => 'Directeur'],
            'org' => ['fr' => 'Académie Test'], 'issueCity' => ['fr' => 'Tanger'],
            'texts' => ['fr' => ['title1' => 'Diplôme', 'body' => 'Pour {course} — code {code}']],
            'upload_s1img' => UploadedFile::fake()->image('sig.png', 300, 100), 'upload_bg' => UploadedFile::fake()->image('bg.jpg', 1200, 850),
        ])->assertSessionHas('success');
        $s = CertStudio::get();
        $this->assertSame('premium', $s['template']);
        $this->assertSame('Diplôme', $s['texts']['fr']['title1']);
        Storage::disk('public')->assertExists($s['s1img']);
        $this->assertNotNull($s['bg']);

        $cert = $this->issue();
        $state = CertStudio::state($cert);
        $this->assertSame('fr', $state['lang']);
        $this->assertSame('premium', $state['template']);
        $this->assertSame('Académie Test', $state['data']['org']);
        $this->assertSame('Tanger', $state['data']['city']);
        $this->assertSame('head', $state['design']['qrPos']);

        $this->put(route('admin.certificates.studio.update'), ['template' => 'nope'] + $s)->assertSessionHasErrors('template');
        $this->actingAs($this->student())->get(route('admin.certificates.studio'))->assertForbidden();
    }

    public function test_id_number_is_printed_on_the_certificate_but_never_shown_on_verification(): void
    {
        $cert = $this->issue(['holder_name_ar' => 'سلمى العلوي', 'id_number' => 'GA229003', 'birth_date' => '1999-09-22', 'period' => '2024/2026', 'serial' => '20235709', 'template' => 'diploma']);
        $this->assertSame('GA229003', $cert->id_number);
        $this->get(route('admin.certificates.show', $cert))->assertSee('GA229003')->assertSee('رقم البطاقة الوطنية');
        $state = CertStudio::state($cert);
        $this->assertSame('GA229003', $state['data']['idNumber']);
        $this->assertSame('22/09/1999', $state['data']['birth']);
        $this->assertSame('20235709', $state['data']['number']);
        $this->assertSame('diploma', $state['template']);
        $this->assertNotEmpty($state['data']['bi']['title']);

        Settings::set(['cert_studio' => array_merge(CertStudio::get(), ['publicPdf' => true])]);
        auth()->logout();
        $html = $this->get(route('verify.show', $cert->code))->assertOk()->assertSee('تحميل الشهادة PDF')->getContent();
        $this->assertStringNotContainsString('GA229003', $html);
        $this->assertStringNotContainsString('1999', $html);

        $this->actingAs($this->admin())->get(route('admin.certificates.index', ['q' => 'GA229003']))->assertSee($cert->code);
    }
}
