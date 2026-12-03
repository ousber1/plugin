<?php

namespace Tests\Feature;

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

        // A new transcript starts from the template, name split into prénom / nom.
        $data = Transcript::data($cert);
        $this->assertSame('Driss', $data['prenom']);
        $this->assertSame('El Karrad', $data['nom']);
        $this->assertCount(3, $data['rows']);
        $this->get(route('admin.transcripts.edit', $cert))->assertOk()->assertSee('js/transcript.js', false)->assertSee(trim(json_encode('Présence'), '"'), false);

        $payload = fn (array $grades) => ['transcript' => json_encode([
            'nom' => 'El Karrad', 'prenom' => 'Driss', 'spec' => 'Électromécanique', 'columns' => ['S1', 'S2'],
            'rows' => [['label' => 'Présence', 'grades' => $grades, 'comment' => ''], ['label' => 'Oral', 'grades' => ['16', '18'], 'comment' => 'Excellent']],
        ])];
        $this->put(route('admin.transcripts.update', $cert), $payload(['25', '12']))->assertSessionHasErrors('transcript');
        $this->put(route('admin.transcripts.update', $cert), $payload(['14,5', '12']))->assertSessionHas('success');
        $cert->refresh();
        $this->assertSame('14.5', $cert->transcript['rows'][0]['grades'][0]);
        $this->assertSame(15.13, Transcript::average($cert)); // (15.25 + 15) / 2

        $this->post(route('admin.transcripts.reset', $cert))->assertSessionHas('success');
        $this->assertNull($cert->fresh()->transcript);
    }

    public function test_transcript_is_admin_only_and_never_public(): void
    {
        $cert = $this->cert();
        $cert->forceFill(['transcript' => ['nom' => 'X', 'prenom' => 'Y', 'spec' => 'Z', 'columns' => ['S1'], 'rows' => [['label' => 'Présence', 'grades' => ['17.25'], 'comment' => '']]]])->save();

        $html = $this->get(route('verify.show', $cert->code))->assertOk()->getContent();
        $this->assertStringNotContainsString('17.25', $html);
        $this->assertStringNotContainsString('transcript', $html);
        $this->get(route('admin.transcripts.edit', $cert))->assertRedirect(route('login'));
        $this->actingAs($this->student())->get(route('admin.transcripts.edit', $cert))->assertForbidden();
        $this->actingAs(User::factory()->instructor()->create())->get(route('admin.transcripts.edit', $cert))->assertForbidden();
    }
}
