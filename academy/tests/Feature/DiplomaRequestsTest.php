<?php

namespace Tests\Feature;

use App\Models\CertificateRequest;
use App\Models\Enrollment;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiplomaRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_diploma_course_creates_diploma_requests_and_admin_can_switch_kind(): void
    {
        Settings::set(['whatsapp_number' => '212611223344', 'certificate_requires_completion' => false]);
        $course = $this->makeCourse(['slug' => 'gestion', 'title' => ['ar' => 'التسيير'], 'requires_quiz_pass' => false]);
        $course->forceFill(['award_kind' => 'diploma'])->save();
        $student = $this->student();
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id]);

        $this->actingAs($student)->post(route('certificates.request', $course))->assertRedirectContains('wa.me');
        $req = CertificateRequest::firstOrFail();
        $this->assertSame('diploma', $req->kind);
        $this->assertStringContainsString(rawurlencode('دبلوم'), app(\App\Services\CertificateRequestService::class)->whatsappUrl($req));

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.certificate-requests.index'))->assertOk()->assertSee('الدبلومات (1)')->assertSee('الشهادات (0)');
        $this->get(route('admin.certificate-requests.index', ['kind' => 'certificate']))->assertOk()->assertDontSee($req->reference);
        $this->get(route('admin.certificate-requests.index', ['kind' => 'diploma']))->assertOk()->assertSee($req->reference)->assertSee('طلبات الدبلومات');
        $this->get(route('admin.certificate-requests.show', $req))->assertOk()->assertSee('نوع الوثيقة المطلوبة')->assertSee('تسجيل دبلوم للتحقق');
        $this->get(route('admin.certificates.create', ['request' => $req->id]))->assertOk()->assertSee('<option value="diploma" selected', false);

        // Admin switches the request to a certificate.
        $this->put(route('admin.certificate-requests.update', $req), ['status' => $req->status->value, 'kind' => 'certificate'])->assertSessionHas('success');
        $this->assertSame('certificate', $req->fresh()->kind);
        $this->get(route('admin.certificate-requests.index', ['kind' => 'certificate']))->assertSee($req->reference);
        // Old forms without the field keep the kind.
        $this->put(route('admin.certificate-requests.update', $req), ['status' => $req->status->value])->assertSessionHas('success');
        $this->assertSame('certificate', $req->fresh()->kind);
    }

    public function test_admin_sets_course_award_kind(): void
    {
        $course = $this->makeCourse(['slug' => 'web']);
        $this->assertSame('certificate', $course->fresh()->award_kind);
        $this->actingAs($this->admin())->get(route('admin.courses.edit', $course))->assertOk()->assertSee('الوثيقة التي تمنحها الدورة');
    }
}
