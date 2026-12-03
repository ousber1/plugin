<?php

namespace Tests\Feature;

use App\Models\GradeReport;
use App\Models\IssuedCertificate;
use App\Models\User;
use App\Support\Transcript;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranscriptTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseSeeder::class);
    }

    private function cert(): IssuedCertificate
    {
        return IssuedCertificate::create(['code' => IssuedCertificate::generateCode(), 'holder_name' => 'Driss El Karrad', 'course_title' => 'Électromécanique', 'issued_on' => now()->toDateString()]);
    }

    public function test_admin_customizes_template_and_enters_grades(): void
    {
        $cert = $this->cert();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.transcripts.template'))->assertOk()->assertSee('قالب كشف النقط');
        $this->put(route('admin.transcripts.template.update'), [
            'title' => 'Relevé de Notes', 'heading' => 'Académie Test', 'labels' => ['nom' => 'Nom :', 'total' => 'Moyenne'],
            'columns' => "S1\nS2", 'rows' => "Présence\nExamen écrit\nOral", 'max' => 20, 'decimals' => 2,
            'passMark' => 10, 'passLabel' => 'Acquis', 'failLabel' => 'Non acquis', 'mentions' => "16=Très bien\n12=Bien\n0=Faible",
            'color' => '#1f2a44', 'color2' => '#b8902f', 'font' => 'serif', 'wm' => 10, 'showComments' => 1, 'showTotal' => 1,
        ])->assertSessionHas('success');
        $t = Transcript::get();
        $this->assertSame(['S1', 'S2'], $t['columns']);
        $this->assertSame('Moyenne', $t['labels']['total']);
        $this->assertSame([[16.0, 'Très bien'], [12.0, 'Bien'], [0.0, 'Faible']], Transcript::mentions());

        // Opening the transcript from the certificate creates one linked to it, from the template.
        $this->get(route('admin.transcripts.certificate', $cert))->assertRedirect();
        $report = GradeReport::where('issued_certificate_id', $cert->id)->firstOrFail();
        $this->get(route('admin.transcripts.certificate', $cert))->assertRedirect(route('admin.transcripts.edit', $report));
        $this->assertSame(1, GradeReport::count());
        $data = Transcript::data($report);
        $this->assertSame('Driss', $data['prenom']);
        $this->assertSame('El Karrad', $data['nom']);
        $this->assertCount(3, $data['rows']);
        $this->get(route('admin.transcripts.edit', $report))->assertOk()->assertSee('js/transcript.js', false)->assertSee(trim(json_encode('Présence'), '"'), false);

        $payload = fn (array $grades) => ['transcript' => json_encode([
            'nom' => 'El Karrad', 'prenom' => 'Driss', 'spec' => 'Électromécanique', 'columns' => ['S1', 'S2'],
            'rows' => [['label' => 'Présence', 'grades' => $grades, 'comment' => ''], ['label' => 'Oral', 'grades' => ['16', '18'], 'comment' => 'Excellent']],
        ])];
        $this->put(route('admin.transcripts.update', $report), $payload(['25', '12']))->assertSessionHasErrors('transcript');
        $this->put(route('admin.transcripts.update', $report), $payload(['14,5', '12']))->assertSessionHas('success');
        $report->refresh();
        $this->assertSame('14.5', $report->data['rows'][0]['grades'][0]);
        $this->assertSame(15.13, $report->average); // (15.25 + 15) / 2
        $this->put(route('admin.transcripts.update', $report), $payload(['14,5', '12']) + ['then' => 'pdf'])->assertRedirect(route('admin.transcripts.edit', [$report, 'download' => 1]));

        $this->post(route('admin.transcripts.reset', $report))->assertSessionHas('success');
        $this->assertNull($report->fresh()->data);
    }

    public function test_admin_creates_lists_downloads_and_exports_transcripts(): void
    {
        $admin = $this->admin();
        $student = $this->student();
        $cert = $this->cert();
        $this->actingAs($admin)->get(route('admin.transcripts.create'))->assertOk()->assertSee('إنشاء كشف نقط')->assertSee($cert->code);

        // For any person, by name.
        $this->post(route('admin.transcripts.store'), ['source' => 'manual', 'holder_name' => ''])->assertSessionHasErrors('holder_name');
        $r = $this->post(route('admin.transcripts.store'), ['source' => 'manual', 'holder_name' => 'Salma Idrissi', 'specialty' => 'Comptabilité']);
        $manual = GradeReport::where('holder_name', 'Salma Idrissi')->firstOrFail();
        $r->assertRedirect(route('admin.transcripts.edit', $manual));
        $this->assertMatchesRegularExpression('/^RN-\d{4}-0001$/', $manual->reference);
        $this->assertNull($manual->issued_certificate_id);

        // For a student account.
        $this->post(route('admin.transcripts.store'), ['source' => 'student', 'student_id' => $student->id, 'holder_name' => $student->name])->assertRedirect();
        $this->assertSame($student->id, GradeReport::latest('id')->first()->user_id);

        // For a registered certificate (by code); a second time reopens the same transcript.
        $this->post(route('admin.transcripts.store'), ['source' => 'certificate', 'certificate' => 'NB-NOPE-0000'])->assertSessionHasErrors('certificate');
        $this->post(route('admin.transcripts.store'), ['source' => 'certificate', 'certificate' => strtolower($cert->code)])->assertRedirect();
        $linked = GradeReport::where('issued_certificate_id', $cert->id)->firstOrFail();
        $this->assertSame('Driss El Karrad', $linked->holder_name);
        $this->assertSame('Électromécanique', $linked->specialty);
        $this->post(route('admin.transcripts.store'), ['source' => 'certificate', 'certificate' => $cert->code])->assertRedirect(route('admin.transcripts.edit', $linked));
        $this->assertSame(3, GradeReport::count());

        // Grades, then copy the competences of an existing transcript (grades cleared).
        $this->put(route('admin.transcripts.update', $manual), ['transcript' => json_encode([
            'nom' => 'Idrissi', 'prenom' => 'Salma', 'spec' => 'Comptabilité', 'columns' => ['S1'],
            'rows' => [['label' => 'Bilan', 'grades' => ['17'], 'comment' => ''], ['label' => 'Fiscalité', 'grades' => ['15'], 'comment' => '']],
        ])])->assertSessionHas('success');
        $this->assertSame(16.0, $manual->fresh()->average);
        $this->post(route('admin.transcripts.store'), ['source' => 'manual', 'holder_name' => 'Omar Tazi', 'copy_from' => $manual->id]);
        $copy = GradeReport::where('holder_name', 'Omar Tazi')->firstOrFail();
        $this->assertSame(['Bilan', 'Fiscalité'], array_column(Transcript::data($copy)['rows'], 'label'));
        $this->assertSame([''], Transcript::data($copy)['rows'][0]['grades']);

        // List, filters, bulk PDF page and Excel.
        $this->get(route('admin.transcripts.index'))->assertOk()->assertSee('Salma Idrissi')->assertSee($manual->reference)->assertSee('16.00');
        $this->get(route('admin.transcripts.index', ['result' => 'pass']))->assertOk()->assertSee('Salma Idrissi')->assertDontSee('Omar Tazi');
        $this->get(route('admin.transcripts.index', ['q' => $cert->code]))->assertOk()->assertSee('Driss El Karrad')->assertDontSee('Salma Idrissi');
        $this->get(route('admin.transcripts.pdf', ['ids' => $manual->id.','.$linked->id]))->assertOk()->assertSee('js/transcript.js', false)->assertSee('releves-de-notes', false);
        $x = $this->get(route('admin.transcripts.export'))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $x->headers->get('Content-Type'));

        $this->delete(route('admin.transcripts.destroy', $copy))->assertRedirect(route('admin.transcripts.index'));
        $this->assertSame(3, GradeReport::count());
    }

    public function test_transcript_is_admin_only_and_never_public(): void
    {
        $cert = $this->cert();
        $report = GradeReport::create(['reference' => 'RN-2026-0001', 'issued_certificate_id' => $cert->id, 'holder_name' => $cert->holder_name,
            'data' => ['nom' => 'X', 'prenom' => 'Y', 'spec' => 'Z', 'columns' => ['S1'], 'rows' => [['label' => 'Présence', 'grades' => ['17.25'], 'comment' => '']]]]);

        $html = $this->get(route('verify.show', $cert->code))->assertOk()->getContent();
        $this->assertStringNotContainsString('17.25', $html);
        $this->assertStringNotContainsString('transcript', $html);
        $this->assertStringNotContainsString('RN-2026-0001', $html);
        foreach ([route('admin.transcripts.edit', $report), route('admin.transcripts.index'), route('admin.transcripts.export'), route('admin.transcripts.pdf', ['ids' => $report->id])] as $url) {
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($this->student())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->instructor()->create())->get($url)->assertForbidden();
            auth()->logout();
        }
    }
}
