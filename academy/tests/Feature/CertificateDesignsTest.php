<?php

namespace Tests\Feature;

use App\Models\IssuedCertificate;
use App\Support\CertStudio;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateDesignsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    public function test_certificates_and_diplomas_have_separate_registers_and_designs(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.certificates.create', ['kind' => 'diploma']))->assertOk()->assertSee('تسجيل دبلوم جديد');

        // A new French "Certificat de formation" design for certificates.
        $this->post(route('admin.certificates.studio.create'), ['name' => 'Certificat FR', 'kind' => 'certificate', 'template' => 'formation'])->assertRedirect();
        $id = collect(CertStudio::designs())->search(fn ($d) => $d['name'] === 'Certificat FR');
        $this->assertNotFalse($id);
        $this->assertSame('formation', CertStudio::get($id)['template']);
        $this->get(route('admin.certificates.studio', ['design' => $id]))->assertOk()->assertSee('Certificat FR')->assertSee('CERTIFICAT DE FORMATION');

        // Edit its texts (French) and choose printed fields.
        $s = CertStudio::get($id);
        $this->put(route('admin.certificates.studio.update'), array_merge($s, [
            'design' => $id, 'design_name' => 'Certificat FR', 'template' => 'formation', 'lang' => 'fr', 'qrSize' => 96,
            'fm' => ['fr' => ['title' => 'CERTIFICAT DE FORMATION', 'attest' => 'La Direction de {org} atteste que Monsieur / Madame :']],
            'fmFields' => ['birth' => 1, 'idNumber' => 1, 'date' => 1],
            'org' => ['fr' => 'OXCIR Academy'], 's1role' => [], 's2role' => [], 'orgDesc' => [], 'issueCity' => [],
        ]))->assertSessionHas('success');
        $this->assertTrue(CertStudio::get($id)['fmFields']['idNumber']);
        $this->assertFalse(CertStudio::get($id)['fmFields']['course']);
        $this->assertSame('main', CertStudio::defaultDesign('certificate')); // not default until chosen
        $this->post(route('admin.certificates.studio.default', $id))->assertSessionHas('success');
        $this->assertSame($id, CertStudio::defaultDesign('certificate'));

        // Register one certificate (uses the default) and one diploma.
        $this->post(route('admin.certificates.store'), ['kind' => 'certificate', 'holder_name' => 'Driss El Karrad', 'course_title' => 'Électromécanique', 'issued_on' => now()->toDateString(), 'id_number' => 'GA229003', 'birth_date' => '1999-09-22'])->assertRedirect();
        $this->post(route('admin.certificates.store'), ['kind' => 'diploma', 'holder_name' => 'Salma Alaoui', 'course_title' => 'Gestion', 'issued_on' => now()->toDateString()])->assertRedirect();
        $cert = IssuedCertificate::where('kind', 'certificate')->firstOrFail();
        $dip = IssuedCertificate::where('kind', 'diploma')->firstOrFail();

        $state = CertStudio::state($cert);
        $this->assertSame('formation', $state['template']);
        $this->assertSame('fr', $state['lang']);
        $this->assertStringContainsString('OXCIR Academy', $state['data']['fm']['attest']);
        $this->assertSame('GA229003', $state['data']['idNumber']);
        $this->assertSame('diploma', CertStudio::state($dip)['template']);

        $this->get(route('admin.certificates.index', ['kind' => 'diploma']))->assertSee('Salma Alaoui')->assertDontSee('Driss El Karrad');
        $this->get(route('admin.certificates.index', ['kind' => 'certificate']))->assertSee('Driss El Karrad')->assertDontSee('Salma Alaoui');

        // Deleting the design falls back to the main design.
        $cert->forceFill(['design_id' => $id])->save();
        $this->delete(route('admin.certificates.studio.destroy', $id))->assertRedirect();
        $this->assertNull($cert->fresh()->design_id);
        $this->assertArrayNotHasKey($id, CertStudio::designs());
        $this->delete(route('admin.certificates.studio.destroy', 'main'))->assertNotFound();
        $this->actingAs($this->student())->post(route('admin.certificates.studio.create'), ['name' => 'x', 'kind' => 'certificate'])->assertForbidden();
    }
}
