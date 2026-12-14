<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\Http;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * Contrôle des fichiers (preflight) par HTTP : dépôt réel en multipart (XHR JSON), page de résultat,
 * correction automatique, décision, rapport PDF, permissions par rôle, CSRF, fichiers refusés et
 * accès aux fichiers d'un autre dossier.
 */
final class PreflightHttpTest extends TestCase
{
    private function profileId(string $code): int
    {
        return (int) $this->db()->fetchColumn('SELECT id FROM preflight_profiles WHERE code = ?', [$code]);
    }

    public function testUploadCorrectDecideAndReport(): void
    {
        $pdf = PdfFixture::file(['w' => 90, 'h' => 55, 'bg' => 'cmyk']);
        $before = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM preflight_jobs');
        $h = new Http();
        $h->login('t_cashier');
        $h->get('preflight');
        $this->assertSame(200, $h->status);
        $this->assertContains('id="pfUpload"', $h->body);

        // Sans jeton CSRF : rien n'est créé
        $h->upload('preflight', ['_csrf' => 'x', 'profile_id' => $this->profileId('cards_flyers')], ['file' => [$pdf, 'application/pdf', 'carte.pdf']]);
        $this->assertSame($before, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM preflight_jobs'), 'CSRF');

        $h->get('preflight');
        $h->upload('preflight', ['profile_id' => $this->profileId('cards_flyers'), 'expected_w_mm' => '90', 'expected_h_mm' => '55', 'title' => 'Carte test'],
            ['file' => [$pdf, 'application/pdf', 'carte.pdf']]);
        $this->assertSame(302, $h->status);
        $this->assertMatches('#preflight/(\d+)#', $h->location());
        preg_match('#preflight/(\d+)#', $h->location(), $m);
        $id = (int) $m[1];
        $job = $this->db()->fetch('SELECT * FROM preflight_jobs WHERE id = ?', [$id]);
        $this->assertSame('inspected', $job['status']);
        $r = $this->db()->fetch('SELECT * FROM preflight_results WHERE id = ?', [(int) $job['current_result_id']]);
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM preflight_issues WHERE result_id = ? AND code = 'bleed_missing'", [(int) $r['id']]) === 1, 'Fond perdu manquant détecté');

        $h->get('preflight/' . $id);
        $this->assertSame(200, $h->status);
        $this->assertContains($job['number'], $h->body);
        $this->assertContains('data-config=', $h->body);

        // Le fichier est servi en ligne avec une CSP sandbox ; le téléchargement en pièce jointe
        $h->get('preflight/' . $id . '/file/' . $r['id']);
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));
        $this->assertContains('sandbox', $h->headers['content-security-policy'] ?? '');
        $h->get('preflight/' . $id . '/file/' . $r['id'] . '?dl=1');
        $this->assertContains('attachment', $h->headers['content-disposition'] ?? '');
        // Une version d'un autre dossier n'est pas servie par ce dossier
        $h->get('preflight/' . ($id + 1000) . '/file/' . $r['id']);
        $this->assertSame(404, $h->status);
        // Accès direct au stockage : interdit
        $h->get('storage/preflight/tests/' . $r['file_path']);
        $this->assertTrue($h->status === 403 || $h->status === 404, 'Stockage non public');

        // Le caissier ne valide pas, ne règle pas les profils
        $h->post('preflight/' . $id . '/decide', ['action' => 'approve', 'note' => 'ok']);
        $this->assertSame(403, $h->status);
        $h->get('preflight/profiles');
        $this->assertSame(403, $h->status);

        // Correction (fond perdu miroir) : nouvelle version, original inchangé
        $sha = hash_file('sha256', \App\Services\Preflight\PreflightService::path($r['file_path']));
        $h->post('preflight/' . $id . '/correct', ['type' => 'bleed_mirror', 'bleed_mm' => '3']);
        $this->assertSame(302, $h->status);
        $cur = (int) $this->db()->fetchColumn('SELECT current_result_id FROM preflight_jobs WHERE id = ?', [$id]);
        $this->assertTrue($cur !== (int) $r['id'], 'Nouvelle version');
        $this->assertSame('correction', $this->db()->fetchColumn('SELECT origin FROM preflight_results WHERE id = ?', [$cur]));
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM preflight_issues WHERE result_id = ? AND code = 'bleed_missing'", [$cur]));
        $this->assertSame($sha, hash_file('sha256', \App\Services\Preflight\PreflightService::path($r['file_path'])), 'Original intact');
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM preflight_corrections WHERE job_id = ?', [$id]));

        // Rapport PDF
        $h->get('preflight/' . $id . '/report');
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4));

        // Validation par la production
        $p = new Http();
        $p->login('t_production');
        $p->get('preflight/' . $id);
        $p->post('preflight/' . $id . '/decide', ['action' => 'approve', 'note' => '']);
        $j = $this->db()->fetch('SELECT * FROM preflight_jobs WHERE id = ?', [$id]);
        $this->assertSame('approved', $j['status']);
        $this->assertSame(Fixtures::userId('production'), (int) $j['approved_by']);
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM preflight_history WHERE job_id = ? AND action = 'approved'", [$id]) === 1, 'Historique');
    }

    public function testRejectedFilesAndStockRole(): void
    {
        $dir = sys_get_temp_dir();
        $exe = $dir . '/pf_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($exe, "MZ\x90\x00 not a pdf");
        $php = $dir . '/pf_' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($php, "<?php echo 'x';");
        $before = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM preflight_jobs');
        $h = new Http();
        $h->login('t_designer');
        foreach ([[$exe, 'application/pdf', 'facture.pdf'], [$php, 'image/png', 'logo.png'], [$exe, 'application/x-msdownload', 'virus.exe']] as $f) {
            $h->get('preflight');
            $h->upload('preflight', [], ['file' => $f]);
            $this->assertTrue($h->status >= 300, 'Refusé : ' . $f[2]);
        }
        $this->assertSame($before, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM preflight_jobs'));
        @unlink($exe);
        @unlink($php);

        $s = new Http();
        $s->login('t_stock');
        $s->get('preflight');
        $this->assertSame(403, $s->status);

        $a = new Http();
        $a->login('t_admin');
        $a->get('preflight/profiles');
        $this->assertSame(200, $a->status);
        $this->assertContains('DTF', $a->body);
    }
}
