<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Services\Preflight\Pdf\PdfDocument;
use App\Services\Preflight\Pdf\PdfInspector;
use App\Services\Preflight\PreflightService;
use App\Services\Preflight\RasterInspector;
use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * Smart File Preflight : analyse PDF / PNG / SVG, contrôles par profil, score, corrections (nouvelle version,
 * original intact), décision, blocage de la production, liens client / devis / ordre, sécurité des fichiers.
 */
final class PreflightTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
    }

    private function profileId(string $code): int
    {
        return (int) $this->db()->fetchColumn('SELECT id FROM preflight_profiles WHERE code = ?', [$code]);
    }

    private function codes(int $resultId, ?string $severity = null): array
    {
        $rows = PreflightService::issues($resultId);
        return array_values(array_map(static fn($i) => $i['code'], array_filter($rows, static fn($i) => $severity === null || $i['severity'] === $severity)));
    }

    private function job(array $pdf, string $profile, array $data = [], string $name = 'carte.pdf'): array
    {
        $f = PdfFixture::file($pdf);
        $id = PreflightService::createJob($data + ['profile_id' => $this->profileId($profile)], $f, $name);
        $job = PreflightService::job($id);
        return [$id, $job, PreflightService::result((int) $job['current_result_id'])];
    }

    public function testPdfAnalysisDetectsFormatFontsImagesColors(): void
    {
        $pdf = PdfFixture::make(['w' => 96, 'h' => 61, 'trim' => [3, 3, 90, 55], 'bg' => 'cmyk', 'text' => [10, 20], 'image' => [300, 200, 3, 3, 50.8, 33.87], 'spot' => 'PANTONE 300 C', 'cut' => true]);
        $a = (new PdfInspector($pdf))->analyze();
        $p = $a['pages'][0];
        $this->assertSame(90.0, round($p['w_mm'], 1), 'Format fini lu dans la TrimBox');
        $this->assertSame(55.0, round($p['h_mm'], 1));
        $this->assertSame(96.0, round($p['media_w_mm'], 1));
        $this->assertSame('Helvetica', $a['fonts'][0]['name']);
        $this->assertFalse($a['fonts'][0]['embedded'], 'Helvetica non incorporée');
        $this->assertSame(150.0, round($a['images'][0]['placements'][0]['ppi_x']), '300 px sur 50,8 mm = 150 ppp');
        $this->assertTrue(in_array('cmyk', $a['colors'], true) && in_array('rgb', $a['colors'], true), 'CMJN (aplat) et RVB (image)');
        $names = array_column($a['spots'], 'name');
        $this->assertTrue(in_array('PANTONE 300 C', $names, true) && in_array('CutContour', $names, true), 'Tons directs détectés');
        $this->assertSame([], $a['problems']);
    }

    public function testGoodBusinessCardPassesAndBadOneFails(): void
    {
        // Bonne carte : 90 × 55 + 3 mm de fond perdu, aplat CMJN débordant, texte loin du bord, pas d'image
        [, , $ok] = $this->job(['w' => 96, 'h' => 61, 'trim' => [3, 3, 90, 55], 'bg' => 'cmyk'], 'cards_flyers', ['expected_w_mm' => 90, 'expected_h_mm' => 55]);
        $this->assertSame('pass', $ok['status'], 'Bonne carte : ' . implode(', ', $this->codes((int) $ok['id'], 'error')) . ' / ' . implode(', ', $this->codes((int) $ok['id'], 'warning')));
        $this->assertSame(100, (int) $ok['score']);
        $this->assertContains('bleed_ok', implode(',', $this->codes((int) $ok['id'], 'pass')));

        // Mauvaise carte : pas de fond perdu, image 100 ppp, police non incorporée, texte au bord, mauvais format
        [, , $bad] = $this->job(['w' => 85, 'h' => 55, 'bg' => 'rgb', 'text' => [1, 2], 'image' => [200, 100, 0, 0, 50.8, 25.4]], 'cards_flyers', ['expected_w_mm' => 90, 'expected_h_mm' => 55]);
        $errors = $this->codes((int) $bad['id'], 'error');
        foreach (['size_mismatch', 'bleed_missing', 'low_res_image', 'font_not_embedded', 'text_crosses_trim'] as $code) {
            $this->assertTrue(in_array($code, $errors, true) || ($code === 'text_crosses_trim' && in_array('text_in_safe_zone', $this->codes((int) $bad['id'], 'warning'), true)), "Erreur attendue : {$code} (" . implode(', ', $errors) . ')');
        }
        $this->assertTrue(in_array('rgb_used', $this->codes((int) $bad['id'], 'warning'), true), 'RVB signalé sur profil CMJN');
        $this->assertSame('fail', $bad['status']);
        $this->assertSame(max(0, 100 - 20 * (int) $bad['errors_count'] - 5 * (int) $bad['warnings_count']), (int) $bad['score'], 'Score = 100 − 20 × erreurs − 5 × avertissements');
    }

    public function testToleranceOrientationAndMultiPage(): void
    {
        [, , $r] = $this->job(['w' => 55.4, 'h' => 90.3, 'bg' => null, 'text' => [20, 40], 'pages' => 3], 'cards_flyers', ['expected_w_mm' => 90, 'expected_h_mm' => 55]);
        $codes = $this->codes((int) $r['id']);
        $this->assertTrue(in_array('orientation_swapped', $codes, true), 'Format pivoté accepté dans la tolérance (0,5 mm)');
        $this->assertTrue(in_array('too_many_pages', $this->codes((int) $r['id'], 'error'), true), '3 pages > 2 pages max');
        $this->assertSame(3, (int) $r['page_count']);
    }

    public function testOverprintTransparencyAndCutContour(): void
    {
        [, , $r] = $this->job(['w' => 100, 'h' => 100, 'overprint' => true, 'white_op' => true, 'opacity' => true], 'contour_cut', []);
        $err = $this->codes((int) $r['id'], 'error');
        $this->assertTrue(in_array('white_overprint', $err, true), 'Blanc en surimpression = erreur');
        $this->assertTrue(in_array('cut_path_missing', $err, true), 'Profil découpe sans CutContour = erreur');
        $warn = $this->codes((int) $r['id'], 'warning');
        $this->assertTrue(in_array('overprint_used', $warn, true) && in_array('transparency_used', $warn, true));

        [, , $r2] = $this->job(['w' => 100, 'h' => 100, 'cut' => true, 'bg' => 'cmyk'], 'contour_cut', []);
        $this->assertTrue(in_array('cut_path_found', $this->codes((int) $r2['id'], 'pass'), true), 'Tracé CutContour trouvé');
    }

    public function testCorruptTruncatedAndDangerousFilesAreHandled(): void
    {
        [, , $r] = $this->job(['w' => 90, 'h' => 55, 'bg' => 'cmyk', 'truncate' => true], 'digital', []);
        $this->assertTrue(in_array('file_truncated', $this->codes((int) $r['id'], 'error'), true) || in_array('file_damaged', $this->codes((int) $r['id'], 'error'), true), 'PDF tronqué signalé');

        $php = sys_get_temp_dir() . '/hoc_pf_x.pdf';
        file_put_contents($php, "<?php system('id'); ?>");
        $this->assertThrows(fn() => PreflightService::detect($php, 'devis.pdf'), \DomainException::class, 'Format non accepté');
        $exe = sys_get_temp_dir() . '/hoc_pf_x.png';
        file_put_contents($exe, "MZ\x90\x00" . str_repeat("\0", 100));
        $this->assertThrows(fn() => PreflightService::detect($exe, 'logo.png'), \DomainException::class);
        $png = PdfFixture::png(50, 50, 300);
        $this->assertThrows(fn() => PreflightService::detect($png, 'logo.pdf'), \DomainException::class, 'ne correspond pas');
        $this->assertSame('png', PreflightService::detect($png, 'logo.png'));
        $svg = sys_get_temp_dir() . '/hoc_pf_bad.svg';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="10mm" height="10mm"><script>alert(1)</script></svg>');
        $id = PreflightService::createJob(['profile_id' => $this->profileId('laser_cut')], $svg, 'decoupe.svg');
        $res = PreflightService::result((int) PreflightService::job($id)['current_result_id']);
        $this->assertSame(['svg_unsafe'], $this->codes((int) $res['id'], 'error'), 'SVG avec script refusé');
        $this->assertThrows(fn() => PreflightService::path('../../config/config.php'), \DomainException::class);
    }

    public function testPdfBleedCorrectionCreatesNewVersionAndKeepsOriginal(): void
    {
        [$id, , $r] = $this->job(['w' => 90, 'h' => 55, 'bg' => 'cmyk'], 'cards_flyers', ['expected_w_mm' => 90, 'expected_h_mm' => 55]);
        $this->assertTrue(in_array('bleed_missing', $this->codes((int) $r['id'], 'error'), true));
        $origPath = PreflightService::path($r['file_path']);
        $hash = hash_file('sha256', $origPath);
        $out = PreflightService::correct($id, 'bleed_mirror', false);
        $this->assertSame('done', $out['status'], $out['message']);
        $new = PreflightService::result((int) $out['result_id']);
        $this->assertSame(2, (int) $new['version']);
        $this->assertSame('correction', $new['origin']);
        $this->assertSame((int) $r['id'], (int) $new['parent_result_id']);
        $this->assertSame($hash, hash_file('sha256', $origPath), 'Original jamais modifié');
        $this->assertFalse(in_array('bleed_missing', $this->codes((int) $new['id'], 'error'), true), 'Plus de manque de fond perdu après correction');
        $a = (new PdfInspector((string) file_get_contents(PreflightService::path($new['file_path']))))->analyze();
        $this->assertSame(96.0, round($a['pages'][0]['media_w_mm'], 1), 'Page = 90 + 2 × 3 mm');
        $this->assertSame(90.0, round($a['pages'][0]['w_mm'], 1), 'TrimBox = 90 mm');
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM preflight_corrections WHERE job_id = ? AND type = 'bleed_mirror' AND status = 'done'", [$id]));
        if (trim((string) shell_exec('command -v pdfinfo')) !== '') {
            $info = (string) shell_exec('pdfinfo -box ' . escapeshellarg(PreflightService::path($new['file_path'])) . ' 2>&1');
            $this->assertMatches('/Page size:\s+272\.1\d* x 172\.9\d* pts/', $info, 'pdfinfo lit la page corrigée');
            $this->assertNotContains('Syntax Error', $info);
        }
        // Correction de couleur : confirmation obligatoire
        $this->assertThrows(fn() => PreflightService::correct($id, 'grayscale', false), \DomainException::class, 'confirmez');
        $cm = PreflightService::correct($id, 'convert_cmyk', true);
        $this->assertSame('unavailable', $cm['status'], 'Pas de conversion CMJN approximative');
    }

    public function testSetBoxesWhenPageAlreadyHasBleed(): void
    {
        [$id, , $r] = $this->job(['w' => 96, 'h' => 61, 'bg' => 'cmyk'], 'cards_flyers', ['expected_w_mm' => 90, 'expected_h_mm' => 55]);
        $this->assertTrue(in_array('trimbox_missing', $this->codes((int) $r['id'], 'warning'), true), 'Page = format + fond perdu sans TrimBox');
        $out = PreflightService::correct($id, 'set_boxes', false);
        $this->assertSame('done', $out['status'], $out['message']);
        $new = PreflightService::result((int) $out['result_id']);
        $this->assertSame('pass', $new['status'], implode(', ', $this->codes((int) $new['id'])));
    }

    public function testRasterChecksAndCorrections(): void
    {
        // 90 × 55 mm à 300 ppp = 1063 × 650 px, sans fond perdu, sans dpi enregistré
        $png = PdfFixture::png(1063, 650, null);
        $id = PreflightService::createJob(['profile_id' => $this->profileId('cards_flyers'), 'expected_w_mm' => 90, 'expected_h_mm' => 55], $png, 'carte.png');
        $r = PreflightService::result((int) PreflightService::job($id)['current_result_id']);
        $this->assertTrue(in_array('bleed_missing_raster', $this->codes((int) $r['id'], 'error'), true));
        $this->assertTrue(in_array('resolution_ok_file', $this->codes((int) $r['id'], 'pass'), true), 'Résolution effective calculée depuis le format attendu');
        $out = PreflightService::correct($id, 'bleed_mirror', false);
        $this->assertSame('done', $out['status'], $out['message']);
        $new = PreflightService::result((int) $out['result_id']);
        $info = getimagesize(PreflightService::path($new['file_path']));
        $this->assertSame([1063 + 2 * 35, 650 + 2 * 35], [$info[0], $info[1]], '3 mm à 300 ppp = 35 px de chaque côté');
        $ra = RasterInspector::analyze(PreflightService::path($new['file_path']), 'png');
        $this->assertSame(300.0, round((float) $ra['dpi_x']));
        $this->assertTrue(in_array('bleed_included', $this->codes((int) $new['id'], 'pass'), true), implode(', ', $this->codes((int) $new['id'])));

        // Résolution écrite sans rééchantillonnage
        $png2 = PdfFixture::png(600, 400, 72);
        $id2 = PreflightService::createJob(['profile_id' => $this->profileId('digital')], $png2, 'affiche.png');
        $r2 = PreflightService::result((int) PreflightService::job($id2)['current_result_id']);
        $this->assertTrue(in_array('low_res_file', $this->codes((int) $r2['id'], 'error'), true), '72 ppp < 200');
        $o2 = PreflightService::correct($id2, 'set_dpi', false, ['dpi' => 300]);
        $this->assertSame('done', $o2['status']);
        $n2 = PreflightService::result((int) $o2['result_id']);
        $this->assertSame([600, 400], array_slice(getimagesize(PreflightService::path($n2['file_path'])), 0, 2), 'Pixels inchangés');
        $this->assertSame(300.0, round((float) RasterInspector::analyze(PreflightService::path($n2['file_path']), 'png')['dpi_x']));

        // DTF : fond transparent obligatoire
        $opaque = PdfFixture::png(600, 600, 300);
        $id3 = PreflightService::createJob(['profile_id' => $this->profileId('dtf')], $opaque, 'logo.png');
        $this->assertTrue(in_array('alpha_required', $this->codes((int) PreflightService::job($id3)['current_result_id'], 'error'), true));
        $clear = PdfFixture::png(600, 600, 300, true);
        $id4 = PreflightService::createJob(['profile_id' => $this->profileId('dtf')], $clear, 'logo.png');
        $this->assertTrue(in_array('alpha_ok', $this->codes((int) PreflightService::job($id4)['current_result_id'], 'pass'), true));
    }

    public function testApprovalWorkflowAndProductionBlock(): void
    {
        $customer = Fixtures::customer();
        $order = ProductionService::save(null, ['customer_id' => $customer, 'title' => 'Flyers A5', 'priority' => 'normal'], [['description' => 'Flyer A5', 'width' => 14.8, 'height' => 21, 'quantity' => 500]]);
        $d = PreflightService::defaults($order, null);
        $this->assertSame($customer, $d['customer_id']);
        $this->assertSame(148.0, (float) $d['expected_w_mm'], 'Format repris de l\'ordre de production');
        [$id, , $r] = $this->job(['w' => 148, 'h' => 210, 'bg' => 'rgb', 'image' => [100, 100, 10, 10, 50, 50]], 'digital', $d);
        $this->assertSame($order, (int) PreflightService::job($id)['production_order_id']);
        $this->assertTrue((int) $r['errors_count'] > 0);

        // Fabrication bloquée tant que le fichier a des erreurs
        $this->assertThrows(fn() => ProductionService::setStatus($order, 'production'), \DomainException::class, 'Production bloquée');
        ProductionService::setStatus($order, 'design');

        // Validation refusée sans motif / sans droit, acceptée avec dérogation motivée
        $this->assertThrows(fn() => PreflightService::decide($id, 'approve', null), \DomainException::class, 'erreur');
        $this->assertThrows(fn() => PreflightService::decide($id, 'approve', '', true), \DomainException::class, 'motif');
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => PreflightService::decide($id, 'approve', 'ok pour moi', true), \DomainException::class);
        Fixtures::actingAs('admin');
        PreflightService::decide($id, 'request_correction', 'Merci d\'ajouter 3 mm de fond perdu');
        $this->assertSame('correction_requested', PreflightService::job($id)['status']);

        // Remplacement par le client : nouvelle version, contrôle relancé
        $good = PdfFixture::file(['w' => 154, 'h' => 216, 'trim' => [3, 3, 148, 210], 'bg' => 'cmyk']);
        $rid = PreflightService::replaceFile($id, $good, 'flyer_v2.pdf');
        $v2 = PreflightService::result($rid);
        $this->assertSame(2, (int) $v2['version']);
        $this->assertSame('replacement', $v2['origin']);
        $this->assertSame(0, (int) $v2['errors_count'], implode(', ', $this->codes($rid, 'error')));
        $this->assertSame('inspected', PreflightService::job($id)['status']);
        PreflightService::decide($id, 'approve', 'BAT conforme');
        $job = PreflightService::job($id);
        $this->assertSame('approved', $job['status']);
        $this->assertSame($rid, (int) $job['approved_result_id']);
        $this->assertSame(Fixtures::userId('admin'), (int) $job['approved_by'], 'Employé responsable enregistré');
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM production_files WHERE production_order_id = ? AND file_type = 'artwork' AND description LIKE 'Fichier validé preflight%'", [$order]), 'Fichier validé ajouté à l\'ordre');
        ProductionService::setStatus($order, 'production');
        $this->assertSame('production', $this->db()->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$order]));
        $actions = array_column(PreflightService::historyRows($id), 'action');
        foreach (['created', 'inspected', 'correction_requested', 'replacement', 'approved'] as $a) {
            $this->assertTrue(in_array($a, $actions, true), "Historique : {$a}");
        }
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM activity_logs WHERE module = 'preflight' AND action = 'approve' AND entity_id = ?", [$id]));
    }

    public function testLinksMustBelongToSameCustomer(): void
    {
        $c1 = Fixtures::customer();
        $c2 = Fixtures::customer();
        $order = ProductionService::save(null, ['customer_id' => $c1, 'title' => 'Bâche', 'priority' => 'normal'], [['description' => 'Bâche', 'quantity' => 1]]);
        $f = PdfFixture::file(['w' => 90, 'h' => 55, 'bg' => 'cmyk']);
        $this->assertThrows(fn() => PreflightService::createJob(['profile_id' => $this->profileId('digital'), 'customer_id' => $c2, 'production_order_id' => $order], $f, 'x.pdf'), \DomainException::class, 'autre client');
        $this->assertThrows(fn() => PreflightService::createJob(['profile_id' => $this->profileId('digital'), 'expected_w_mm' => 90], $f, 'x.pdf'), \DomainException::class, 'largeur ET la hauteur');
    }

    public function testProfileSettingsAndReinspection(): void
    {
        // 354 px sur 90 mm = 100 ppp : erreur avec le profil numérique (200 ppp min.)
        [$id, , $r] = $this->job(['w' => 90, 'h' => 55, 'image' => [354, 217, 0, 0, 90, 55]], 'digital', []);
        $this->assertTrue(in_array('low_res_image', $this->codes((int) $r['id'], 'error'), true));
        $pid = PreflightService::saveProfile(['name' => 'Affiche vue de loin', 'code' => 'far_poster', 'min_dpi' => 72, 'recommended_dpi' => 90, 'bleed_mm' => 0,
            'safe_mm' => 0, 'tolerance_mm' => 2, 'color_mode' => 'any', 'rgb_policy' => 'ignore', 'spot_policy' => 'warning', 'font_policy' => 'error',
            'transparency_policy' => 'warning', 'overprint_policy' => 'warning', 'allowed_types' => ['pdf', 'png'], 'max_file_mb' => 50, 'is_active' => 1], null);
        PreflightService::updateJob($id, ['profile_id' => $pid, 'title' => 'Affiche']);
        $after = PreflightService::result($r['id']);
        $this->assertSame((int) $r['id'], (int) $after['id'], 'Même version, contrôles relancés');
        $this->assertTrue(in_array('resolution_ok', $this->codes((int) $after['id'], 'pass'), true), implode(', ', $this->codes((int) $after['id'])));
        $this->assertSame('pass', $after['status']);
        $this->assertSame('Affiche vue de loin', json_decode($after['profile_snapshot'], true)['name'], 'Profil utilisé conservé avec le résultat');
        $this->assertThrows(fn() => PreflightService::saveProfile(['name' => 'X', 'allowed_types' => []], null), \DomainException::class, 'type de fichier');
    }
}
