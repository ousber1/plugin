<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Lang;
use App\Core\Settings;
use App\Services\BonDesigner\BonGenerator;
use App\Services\BonDesigner\BonPresets;
use App\Services\BonDesigner\BonRenderer;
use App\Services\BonDesigner\BonSeriesService;
use App\Services\BonDesigner\BonTemplateService;
use App\Services\BonDesigner\Pdf\Code128;
use App\Services\BonDesigner\Pdf\PdfWriter;
use App\Services\BonDesigner\Pdf\TextShaper;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * BON DESIGNER PRO — les 15 tests d'acceptation du cahier des charges :
 * modèle A5, logo, champs, pages indépendantes, synchronisation, 100 bons, 2 pages par bon, même numéro,
 * ordre des pages, dimensions A5 exactes, typographie FR/AR, rien de coupé, impression, continuité, réédition.
 */
final class BonDesignerTest extends TestCase
{
    private static ?bool $poppler = null;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
    }

    private static function poppler(): bool
    {
        return self::$poppler ??= trim((string) shell_exec('command -v pdfinfo')) !== '' && trim((string) shell_exec('command -v pdftotext')) !== '';
    }

    private function tmpPdf(string $bytes): string
    {
        $f = tempnam(sys_get_temp_dir(), 'bon') . '.pdf';
        file_put_contents($f, $bytes);
        return $f;
    }

    /** Texte de chaque page (pdftotext, page par page). */
    private function pagesText(string $file, int $from, int $to): array
    {
        $out = [];
        for ($p = $from; $p <= $to; $p++) {
            $out[$p] = (string) shell_exec('pdftotext -q -f ' . $p . ' -l ' . $p . ' -layout ' . escapeshellarg($file) . ' - 2>/dev/null');
        }
        return $out;
    }

    private function series(array $o = []): int
    {
        $prefix = $o['prefix'] ?? ('T' . strtoupper(substr(md5(uniqid('', true)), 0, 5)) . '-');
        return BonSeriesService::save(null, ['name' => 'Série test ' . $prefix, 'prefix' => $prefix, 'suffix' => '', 'digits' => $o['digits'] ?? 4,
            'next_number' => $o['next'] ?? 1, 'template_id' => null, 'is_active' => 1]);
    }

    private function template(string $preset = 'commande'): int
    {
        return BonTemplateService::createFromPreset($preset, 'Test ' . $preset . ' ' . uniqid());
    }

    // ------------------------------------------------------------------ 1. Nouveau modèle A5

    public function testCreateA5TwoPageTemplate(): void
    {
        $id = $this->template();
        $tpl = BonTemplateService::load($id);
        $this->assertCount(2, $tpl['pages'], 'Toujours deux pages');
        $this->assertSame([1, 'original'], [$tpl['pages'][0]['page_no'], $tpl['pages'][0]['copy']]);
        $this->assertSame([2, 'duplicate'], [$tpl['pages'][1]['page_no'], $tpl['pages'][1]['copy']]);
        $this->assertContains('ORIGINAL', $tpl['pages'][0]['label']);
        $this->assertContains('DUPLICATA', $tpl['pages'][1]['label']);
        $this->assertSame(148.0, BonRenderer::W);
        $this->assertSame(210.0, BonRenderer::H);
        // La structure refuse une page seule ou trois pages
        $one = $tpl;
        array_pop($one['pages']);
        $this->assertThrows(fn() => BonTemplateService::save($id, $one), \DomainException::class, 'exactement deux pages');
        $three = $tpl;
        $three['pages'][] = $tpl['pages'][1];
        $this->assertThrows(fn() => BonTemplateService::save($id, $three), \DomainException::class, 'exactement deux pages');
        // En base : contrainte page_no ∈ {1, 2}
        $this->assertThrows(fn() => $this->db()->insert('bon_template_pages', ['template_id' => $id, 'page_no' => 3, 'copy_type' => 'duplicate', 'label' => 'x', 'accent' => '#000000']));
        // Les 9 types de bons de la bibliothèque respectent la même structure, sans erreur de mise en page
        foreach (array_keys(BonPresets::TYPES) as $code) {
            $p = BonTemplateService::normalize(BonPresets::build($code));
            $this->assertCount(2, $p['pages'], $code);
            $errors = array_filter(BonTemplateService::check($p), static fn($i) => $i['level'] === 'error');
            $this->assertCount(0, $errors, 'Modèle ' . $code . ' : ' . json_encode(array_values($errors), JSON_UNESCAPED_UNICODE));
        }
    }

    // ------------------------------------------------------------------ 2. Logo du profil société

    public function testCompanyLogoAppearsAutomatically(): void
    {
        $dir = BASE_PATH . '/assets/uploads/branding';
        @mkdir($dir, 0775, true);
        $name = 'uploads/branding/' . bin2hex(random_bytes(12)) . '.png';
        $img = imagecreatetruecolor(600, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 31, 58, 147));
        imagepng($img, BASE_PATH . '/assets/' . $name);
        $old = (string) Settings::get('business_logo', '');
        Settings::set('business_logo', $name, 'business', 'string');
        try {
            $tid = $this->template();
            $sid = $this->series();
            $log = BonGenerator::batch($sid, $tid, null, 2);
            // Le logo a été figé avec le lot (le fichier d'origine peut changer ensuite)
            $snap = json_decode((string) $this->db()->fetchColumn('SELECT snapshot FROM bon_generation_logs WHERE id = ?', [$log]), true);
            $this->assertMatches('/^[a-f0-9]{40}\.png$/', (string) $snap['company']['logo_snap']);
            [$pdf, $pages] = BonGenerator::pdf(BonGenerator::select(['log' => $log]));
            $this->assertSame(4, $pages);
            $this->assertSame(1, preg_match_all('#/Subtype\s*/Image#', $pdf), 'Logo intégré une seule fois pour toutes les pages');
            // Sans logo : le nom de la société le remplace, pas d'image
            Settings::set('business_logo', '', 'business', 'string');
            $log2 = BonGenerator::batch($sid, $tid, null, 1);
            [$pdf2] = BonGenerator::pdf(BonGenerator::select(['log' => $log2]));
            $this->assertSame(0, preg_match_all('#/Subtype\s*/Image#', $pdf2));
        } finally {
            Settings::set('business_logo', $old, 'business', 'string');
            @unlink(BASE_PATH . '/assets/' . $name);
        }
    }

    // ------------------------------------------------------------------ 3. Champs personnalisés

    public function testCustomFieldsAddCustomizeValidate(): void
    {
        $id = $this->template();
        $tpl = BonTemplateService::load($id);
        $tpl['fields']['finition'] = ['key' => 'finition', 'type' => 'dropdown', 'label' => 'Finition / التشطيب', 'required' => true, 'visible' => true,
            'default' => '', 'options' => ['Mat', 'Brillant', 'Soft touch'], 'show_on' => 'original'];
        $tpl['fields']['urgent'] = ['key' => 'urgent', 'type' => 'checkbox', 'label' => 'Urgent', 'required' => false, 'visible' => true, 'default' => '', 'options' => [], 'show_on' => 'both'];
        $tpl['fields']['suivi'] = ['key' => 'suivi', 'type' => 'qrcode', 'label' => 'Suivi', 'content' => 'https://hoc.ma/s/{number}', 'show_on' => 'both'];
        foreach ([['finition', 8, 150, 60, 7], ['urgent', 80, 150, 40, 5], ['suivi', 120, 140, 18, 18]] as [$k, $x, $y, $w, $h]) {
            $tpl['pages'][0]['elements'][] = ['id' => 'f_' . $k, 'type' => 'field', 'name' => $k, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
                'props' => ['key' => $k, 'style' => 'box', 'label_pos' => 'top', 'value_size' => 10, 'color' => '#c0392b', 'show_options' => true]];
        }
        BonTemplateService::save($id, $tpl, $tpl['version']);
        $re = BonTemplateService::load($id);
        $this->assertSame(['Mat', 'Brillant', 'Soft touch'], $re['fields']['finition']['options']);
        $this->assertTrue($re['fields']['finition']['required']);
        $this->assertSame('original', $re['fields']['finition']['show_on']);
        $this->assertSame('https://hoc.ma/s/{number}', $re['fields']['suivi']['content']);
        $el = array_values(array_filter($re['pages'][0]['elements'], static fn($e) => $e['id'] === 'f_finition'))[0];
        $this->assertSame(['box', 'top', 10.0, '#c0392b'], [$el['props']['style'], $el['props']['label_pos'], (float) $el['props']['value_size'], $el['props']['color']]);
        // Champ visible uniquement sur la page 1
        $r = new BonRenderer(new PdfWriter('t'));
        $ids2 = array_column($r->visibleElements($re, $re['pages'][1], 'duplicate'), 'id');
        $ids1 = array_column($r->visibleElements($re, $re['pages'][0], 'original'), 'id');
        $this->assertTrue(in_array('f_finition', $ids1, true));
        // Validation
        $bad = $re;
        $bad['fields']['Bad Key'] = ['type' => 'text', 'label' => 'x'];
        $this->assertThrows(fn() => BonTemplateService::normalize($bad), \DomainException::class, 'Identifiant de champ invalide');
        $bad = $re;
        $bad['fields']['finition']['options'] = [];
        $this->assertThrows(fn() => BonTemplateService::normalize($bad), \DomainException::class, 'au moins un choix');
        // Champ obligatoire : un bon rempli sans valeur est refusé, un choix hors liste aussi
        $sid = $this->series();
        $this->assertThrows(fn() => BonGenerator::single($sid, $id, ['customer' => ['name' => 'X']]), \DomainException::class, 'Finition');
        $this->assertThrows(fn() => BonGenerator::single($sid, $id, ['fields' => ['finition' => 'Doré']]), \DomainException::class, 'Choix invalide');
        $doc = BonGenerator::single($sid, $id, ['fields' => ['finition' => 'Brillant', 'urgent' => '1']]);
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ? AND id <> ?', [$sid, $doc]), 'Les bons refusés ne consomment aucun numéro');
        if (self::poppler()) {
            [$pdf] = BonGenerator::pdf(BonGenerator::select(['ids' => [$doc]]));
            $t = $this->pagesText($this->tmpPdf($pdf), 1, 2);
            $this->assertContains('Brillant', $t[1]);
            $this->assertNotContains('Finition', $t[2], 'Champ réservé à la page 1');
        }
    }

    // ------------------------------------------------------------------ 4 & 5. Pages indépendantes + synchronisation

    public function testIndependentPagesAndSynchronizeLayout(): void
    {
        $id = $this->template();
        $tpl = BonTemplateService::load($id);
        $tpl['pages'][1]['label'] = 'COPIE CLIENT — À CONSERVER';
        $tpl['pages'][1]['accent'] = '#16a085';
        $tpl['pages'][1]['footer'] = 'Merci pour votre confiance';
        $tpl['pages'][1]['settings']['watermark_text'] = 'COPIE';
        $tpl['pages'][1]['elements'][] = ['id' => 'only2', 'type' => 'text', 'x' => 10, 'y' => 180, 'w' => 80, 'h' => 6, 'copy_specific' => true, 'props' => ['text' => 'Garantie 6 mois', 'size' => 8]];
        // Un élément de la page 1 est déplacé et un nouveau est ajouté
        $mi = array_key_first(array_filter($tpl['pages'][0]['elements'], static fn($e) => $e['type'] === 'text' && !$e['copy_specific'] && $e['w'] < 100));
        $tpl['pages'][0]['elements'][$mi]['x'] = 6.5;
        $tpl['pages'][0]['elements'][] = ['id' => 'newp1', 'type' => 'text', 'x' => 10, 'y' => 172, 'w' => 80, 'h' => 6, 'props' => ['text' => 'Nouveau texte page 1']];
        $firstId = $tpl['pages'][0]['elements'][$mi]['id'];
        // Visibilité propre à la page 2 conservée lors de la synchronisation
        foreach ($tpl['pages'][1]['elements'] as &$e) {
            if ($e['id'] === $tpl['pages'][0]['elements'][1]['id']) {
                $e['hidden'] = true;
            }
        }
        unset($e);
        $hiddenId = $tpl['pages'][0]['elements'][1]['id'];
        BonTemplateService::save($id, $tpl);
        $tpl = BonTemplateService::load($id);

        // Avant synchronisation : la page 2 n'a pas l'élément ajouté en page 1
        $ids2 = array_column($tpl['pages'][1]['elements'], 'id');
        $this->assertFalse(in_array('newp1', $ids2, true));
        $sync = BonTemplateService::syncLayout($tpl);
        BonTemplateService::save($id, $sync);
        $tpl = BonTemplateService::load($id);
        $byId = array_column($tpl['pages'][1]['elements'], null, 'id');
        $this->assertTrue(isset($byId['newp1']), 'Élément de la page 1 copié');
        $this->assertSame(6.5, (float) $byId[$firstId]['x'], 'Position reprise de la page 1');
        $this->assertTrue(isset($byId['only2']), 'Élément propre à la copie conservé');
        $this->assertTrue($byId[$hiddenId]['hidden'], 'Masquage propre à la page 2 conservé');
        $this->assertSame('COPIE CLIENT — À CONSERVER', $tpl['pages'][1]['label'], 'Libellé de copie non écrasé');
        $this->assertSame('#16a085', $tpl['pages'][1]['accent']);
        $this->assertSame('Merci pour votre confiance', $tpl['pages'][1]['footer']);
        // Les éléments copy_specific de la page 1 ne sont pas copiés (pas de libellé ORIGINAL en double sur la page 2)
        foreach ($tpl['pages'][0]['elements'] as $e) {
            if ($e['copy_specific']) {
                $this->assertFalse(in_array($e['id'], array_column(array_filter($tpl['pages'][1]['elements'], static fn($x) => !$x['copy_specific']), 'id'), true));
            }
        }
        if (self::poppler()) {
            $sid = $this->series();
            $log = BonGenerator::batch($sid, $id, null, 1);
            [$pdf] = BonGenerator::pdf(BonGenerator::select(['log' => $log]));
            $t = $this->pagesText($this->tmpPdf($pdf), 1, 2);
            $this->assertContains('ORIGINAL', $t[1]);
            $this->assertContains('COPIE CLIENT', $t[2]);
            $this->assertContains('Merci pour votre confiance', $t[2]);
            $this->assertNotContains('Merci pour votre confiance', $t[1]);
            $this->assertContains('Garantie 6 mois', $t[2]);
            $this->assertNotContains('Garantie 6 mois', $t[1]);
        }
    }

    // ------------------------------------------------------------------ 6 à 10. 100 bons, 2 pages, même numéro, ordre, A5

    public function testBatchOfHundredFormsTwoPagesEachInOrder(): void
    {
        $tid = $this->template();
        $sid = $this->series(['prefix' => 'BCT' . random_int(100, 999) . '-']);
        $s = BonSeriesService::get($sid);
        $t0 = microtime(true);
        $log = BonGenerator::batch($sid, $tid, null, 100);
        $docs = $this->db()->fetchAll('SELECT * FROM bon_generated_documents WHERE log_id = ? ORDER BY seq_no', [$log]);
        $this->assertCount(100, $docs, '100 bons');
        $this->assertSame(BonSeriesService::format($s, 1), $docs[0]['number']);
        $this->assertSame(BonSeriesService::format($s, 100), $docs[99]['number']);
        $this->assertSame(100, count(array_unique(array_column($docs, 'number'))), 'Numéros uniques');
        // Exactement deux pages par bon, même numéro
        $pages = $this->db()->fetchAll('SELECT document_id, COUNT(*) n, SUM(page_no = 1 AND copy_type = \'original\') o, SUM(page_no = 2 AND copy_type = \'duplicate\') d
            FROM bon_generated_pages WHERE document_id IN (SELECT id FROM bon_generated_documents WHERE log_id = ?) GROUP BY document_id', [$log]);
        $this->assertCount(100, $pages);
        foreach ($pages as $p) {
            $this->assertSame([2, 1, 1], [(int) $p['n'], (int) $p['o'], (int) $p['d']], 'Bon ' . $p['document_id']);
        }
        $this->assertSame(200, (int) $this->db()->fetchColumn('SELECT pages FROM bon_generation_logs WHERE id = ?', [$log]));
        $this->assertSame(101, (int) BonSeriesService::get($sid)['next_number']);

        [$pdf, $n] = BonGenerator::pdf(BonGenerator::select(['log' => $log]));
        $this->assertSame(200, $n);
        $this->assertTrue(microtime(true) - $t0 < 20, 'Génération + PDF de 100 bons en moins de 20 s');
        $this->assertMatches('#/PrintScaling\s*/None#', $pdf, 'Impression sans mise à l\'échelle');
        $this->assertSame(200, preg_match_all('#/MediaBox\s*\[0 0 419\.528 595\.276\]#', $pdf), 'MediaBox A5 exacte sur chaque page');
        if (!self::poppler()) {
            return;
        }
        $file = $this->tmpPdf($pdf);
        $info = (string) shell_exec('pdfinfo -f 1 -l 200 ' . escapeshellarg($file));
        $this->assertMatches('/Pages:\s+200/', $info);
        $this->assertSame(200, preg_match_all('/Page\s+\d+ size:\s+419\.5\d* x 595\.2\d* pts/', $info), 'A5 = 148 × 210 mm sur les 200 pages');
        // Ordre : BC-0001 original, BC-0001 duplicata, BC-0002 original… (contrôle sur les premières, du milieu et dernières pages)
        foreach ([1, 2, 3, 50, 99, 100] as $k) {
            $t = $this->pagesText($file, 2 * $k - 1, 2 * $k);
            $num = BonSeriesService::format($s, $k);
            $this->assertContains('N° ' . $num, $t[2 * $k - 1], 'Page ' . (2 * $k - 1));
            $this->assertContains('ORIGINAL', $t[2 * $k - 1]);
            $this->assertNotContains('DUPLICATA', $t[2 * $k - 1]);
            $this->assertContains('N° ' . $num, $t[2 * $k], 'Page ' . (2 * $k));
            $this->assertContains('DUPLICATA', $t[2 * $k]);
            $this->assertContains('Page 1/2', $t[2 * $k - 1]);
            $this->assertContains('Page 2/2', $t[2 * $k]);
        }
    }

    // ------------------------------------------------------------------ 11. Typographie française et arabe

    public function testFrenchAndArabicTypography(): void
    {
        // Mise en forme arabe : formes de présentation contextuelles + ligature lam-alef
        $shaped = array_column(TextShaper::shape('مرحبا'), 0);
        $this->assertSame([0xFEE3, 0xFEAE, 0xFEA3, 0xFE92, 0xFE8E], $shaped, 'Formes initiale / finale (ر ne se lie pas à gauche) / initiale / médiane / finale');
        $this->assertSame([0xFEFB], array_column(TextShaper::shape('لا'), 0), 'Ligature lam-alef');
        $this->assertSame('rtl', TextShaper::direction('وصل الطلبية 2026'));
        $this->assertSame('ltr', TextShaper::direction('Bon de commande / وصل'));
        // Ordre visuel : les mots arabes sont inversés, les nombres gardent leur sens
        $vis = TextShaper::visual(TextShaper::shape('رقم 125'), 'rtl');
        $this->assertSame('125', implode('', array_map('mb_chr', array_slice(array_column($vis, 0), 0, 3))));

        $id = $this->template();
        $sid = $this->series();
        $doc = BonGenerator::single($sid, $id, ['customer' => ['name' => 'شركة الأطلس للطباعة', 'address' => '12, rue Ibn Battouta — Casablanca'],
            'items' => [['designation' => 'Étiquettes « crème » 5×5 cm — ملصقات', 'qty' => '2000', 'unit_price' => '0,15']]]);
        [$pdf] = BonGenerator::pdf(BonGenerator::select(['ids' => [$doc]]));
        $this->assertContains('/FontFile2', $pdf, 'Police TrueType embarquée');
        $this->assertContains('/ToUnicode', $pdf, 'Texte copiable / recherchable');
        $this->assertContains('/Identity-H', $pdf);
        if (self::poppler()) {
            $file = $this->tmpPdf($pdf);
            $fonts = (string) shell_exec('pdffonts ' . escapeshellarg($file) . ' 2>/dev/null');
            if ($fonts !== '') {
                foreach (array_slice(explode("\n", trim($fonts)), 2) as $line) {
                    $this->assertMatches('/\byes\s+yes\s+yes\b/', $line, 'Police embarquée en sous-ensemble : ' . $line);
                }
            }
            $txt = (string) shell_exec('pdftotext -q ' . escapeshellarg($file) . ' -');
            $this->assertContains('Étiquettes « crème » 5×5 cm', $txt, 'Accents et guillemets français');
            $this->assertContains('Ibn Battouta', $txt);
            $norm = \Normalizer::normalize($txt, \Normalizer::FORM_KC) ?: $txt;
            $this->assertContains('الأطلس', $norm, 'Texte arabe extrait');
            $this->assertContains('300,00', $txt, 'Total ligne 2000 × 0,15');
        }
    }

    // ------------------------------------------------------------------ 12. Rien de manquant ni de coupé

    public function testNoCroppedOrMissingElements(): void
    {
        foreach (array_keys(BonPresets::TYPES) as $code) {
            $tpl = BonTemplateService::normalize(BonPresets::build($code));
            $r = new BonRenderer(new PdfWriter('t'));
            foreach ([0, 1] as $pi) {
                foreach ($r->visibleElements($tpl, $tpl['pages'][$pi], $pi ? 'duplicate' : 'original') as $e) {
                    $this->assertTrue($e['x'] >= 0 && $e['y'] >= 0 && $e['x'] + $e['w'] <= 148.01 && $e['y'] + $e['h'] <= 210.01, $code . ' : ' . $e['id'] . ' hors page');
                }
            }
            $over = array_filter(BonTemplateService::check($tpl), static fn($i) => str_contains($i['message'], 'déborde'));
            $this->assertCount(0, $over, $code . ' : texte qui déborde ' . json_encode(array_values($over), JSON_UNESCAPED_UNICODE));
        }
        // Un élément hors de la page bloque la génération ; un numéro absent aussi
        $id = $this->template();
        $tpl = BonTemplateService::load($id);
        $tpl['pages'][1]['elements'][] = ['id' => 'out', 'type' => 'text', 'name' => 'Débord', 'x' => 120, 'y' => 205, 'w' => 40, 'h' => 10, 'props' => ['text' => 'Hors page']];
        BonTemplateService::save($id, $tpl);
        $issues = BonTemplateService::check(BonTemplateService::load($id));
        $this->assertTrue((bool) array_filter($issues, static fn($i) => $i['level'] === 'error' && $i['id'] === 'out'));
        $sid = $this->series();
        $this->assertThrows(fn() => BonGenerator::batch($sid, $id, null, 5), \DomainException::class, 'corrigé avant génération');
        $this->assertSame(1, (int) BonSeriesService::get($sid)['next_number'], 'Aucun numéro consommé');
        $tpl = BonTemplateService::load($id);
        foreach ($tpl['pages'] as &$p) {
            $p['elements'] = array_values(array_filter($p['elements'], static fn($e) => $e['id'] !== 'out' && !str_contains(json_encode($e['props']), '{number}')));
        }
        unset($p);
        $issues = BonTemplateService::check(BonTemplateService::normalize($tpl));
        $this->assertCount(2, array_filter($issues, static fn($i) => $i['level'] === 'error' && str_contains($i['message'], '{number}')), 'Numéro absent signalé sur les deux pages');
    }

    // ------------------------------------------------------------------ 13. Impression

    public function testPrintModesImpositionAndHistory(): void
    {
        $tid = $this->template('livraison');
        $sid = $this->series();
        $log = BonGenerator::batch($sid, $tid, null, 10);
        $docs = BonGenerator::select(['log' => $log]);
        [$both, $nb] = BonGenerator::pdf($docs, 'both');
        [$orig, $no] = BonGenerator::pdf($docs, 'original');
        [$dup, $nd] = BonGenerator::pdf($docs, 'duplicate');
        [$a4, $na] = BonGenerator::pdf($docs, 'both', 'a4_2up');
        $this->assertSame([20, 10, 10, 20], [$nb, $no, $nd, $na]);
        $this->assertSame(10, preg_match_all('#/MediaBox\s*\[0 0 839\.05\d 595\.276\]#', $a4), 'Imposition A4 paysage seulement sur demande');
        $this->assertSame(0, preg_match_all('#/MediaBox\s*\[0 0 839#', $both), 'Par défaut : aucune imposition');
        if (self::poppler()) {
            $t = $this->pagesText($this->tmpPdf($dup), 1, 1);
            $this->assertContains('DUPLICATA', $t[1]);
            $t = $this->pagesText($this->tmpPdf($orig), 10, 10);
            $this->assertContains('ORIGINAL', $t[10]);
        }
        // Sélection par plage et par identifiants, bons annulés exclus
        BonGenerator::cancel((int) $docs[4]['id'], 'Erreur de saisie');
        $range = BonGenerator::select(['series' => $sid, 'from' => 3, 'to' => 7]);
        $this->assertSame([3, 4, 6, 7], array_map('intval', array_column($range, 'seq_no')));
        $this->assertCount(2, BonGenerator::select(['ids' => [$docs[0]['id'], $docs[9]['id']]]));
        $this->assertThrows(fn() => BonGenerator::cancel((int) $docs[1]['id'], ''), \DomainException::class, 'motif');
        BonGenerator::recordPrint($range, 'range', 'both', 'none', 8, 'pdf');
        $h = $this->db()->fetch('SELECT * FROM bon_print_history WHERE series_id = ? ORDER BY id DESC LIMIT 1', [$sid]);
        $this->assertSame([8, 4, 'both', 'pdf'], [(int) $h['pages'], (int) $h['documents'], $h['mode'], $h['output']]);
        $this->assertSame('printed', $this->db()->fetchColumn('SELECT status FROM bon_generated_documents WHERE id = ?', [(int) $range[0]['id']]));
        $this->assertSame('cancelled', $this->db()->fetchColumn('SELECT status FROM bon_generated_documents WHERE id = ?', [(int) $docs[4]['id']]));
    }

    // ------------------------------------------------------------------ 14. Continuité de la numérotation

    public function testNumberingContinuityNoDuplicates(): void
    {
        $tid = $this->template();
        $sid = $this->series(['digits' => 5, 'next' => 41]);
        $s = BonSeriesService::get($sid);
        $p = BonSeriesService::preview($sid, null, 10);
        $this->assertSame([BonSeriesService::format($s, 41), BonSeriesService::format($s, 50), 20], [$p['first'], $p['last'], $p['pages']]);
        BonGenerator::batch($sid, $tid, null, 10);
        // « Fermeture » : nouvelle connexion, caches vidés, puis reprise
        Settings::flush();
        Fixtures::actingAs('manager');
        $this->assertSame(51, (int) BonSeriesService::get($sid)['next_number'], 'Compteur persistant en base');
        $log = BonGenerator::batch($sid, $tid, null, 5);
        $this->assertSame(BonSeriesService::format($s, 51), $this->db()->fetchColumn('SELECT first_number FROM bon_generation_logs WHERE id = ?', [$log]));
        // Chevauchement refusé (aucun doublon possible) et rien n'est consommé
        $this->assertThrows(fn() => BonGenerator::batch($sid, $tid, 48, 5), \DomainException::class, 'existent déjà');
        $this->assertSame(56, (int) BonSeriesService::get($sid)['next_number']);
        $this->assertSame(5, BonSeriesService::preview($sid, 48, 5)['conflicts'], '48, 49, 50, 51, 52 déjà pris');
        // Saut volontaire puis retour dans le trou : autorisé, le compteur ne recule jamais
        BonGenerator::batch($sid, $tid, 100, 2);
        $this->assertSame(102, (int) BonSeriesService::get($sid)['next_number']);
        BonGenerator::batch($sid, $tid, 60, 3);
        $this->assertSame(102, (int) BonSeriesService::get($sid)['next_number']);
        // Contrainte unique en base, même en contournant le service
        $d = $this->db()->fetch('SELECT * FROM bon_generated_documents WHERE series_id = ? LIMIT 1', [$sid]);
        $this->assertThrows(fn() => $this->db()->insert('bon_generated_documents', ['series_id' => $sid, 'seq_no' => $d['seq_no'], 'number' => 'X' . uniqid(), 'log_id' => $d['log_id']]));
        $this->assertThrows(fn() => $this->db()->insert('bon_generated_documents', ['series_id' => $sid, 'seq_no' => 999, 'number' => $d['number'], 'log_id' => $d['log_id']]));
        // Format verrouillé une fois utilisé ; le compteur ne peut pas revenir en arrière
        $this->assertThrows(fn() => BonSeriesService::save($sid, ['name' => 'x', 'prefix' => 'ZZ-', 'suffix' => '', 'digits' => 5, 'next_number' => 102, 'is_active' => 1]), \DomainException::class);
        $this->assertThrows(fn() => BonSeriesService::save($sid, ['name' => 'x', 'prefix' => $s['prefix'], 'suffix' => '', 'digits' => 5, 'next_number' => 30, 'is_active' => 1]), \DomainException::class);
        $this->assertThrows(fn() => BonSeriesService::delete($sid), \DomainException::class);
        // Préfixe identique à une autre série : refusé
        $this->assertThrows(fn() => $this->series(['prefix' => $s['prefix'], 'digits' => 5]), \DomainException::class);
    }

    // ------------------------------------------------------------------ 15. Réouverture et modification d'un modèle

    public function testReopenAndEditSavedTemplate(): void
    {
        $id = $this->template('reparation');
        $tpl = BonTemplateService::load($id);
        $v = $tpl['version'];
        $tpl['name'] = 'Bon de réparation — atelier';
        $tpl['pages'][0]['elements'][0]['props']['fill'] = '#8e44ad';
        BonTemplateService::save($id, $tpl, $v);
        // Réouverture « à froid »
        $re = BonTemplateService::load($id);
        $this->assertSame('Bon de réparation — atelier', $re['name']);
        $this->assertSame($v + 1, $re['version']);
        $this->assertSame('#8e44ad', $re['pages'][0]['elements'][0]['props']['fill'] ?? null);
        // Enregistrement concurrent avec une version périmée : refusé
        $this->assertThrows(fn() => BonTemplateService::save($id, $tpl, $v), \DomainException::class, 'modifié entre-temps');
        // Les bons déjà générés gardent la mise en page de leur génération
        $sid = $this->series();
        $log = BonGenerator::batch($sid, $id, null, 1);
        $re['pages'][0]['label'] = 'NOUVEAU LIBELLÉ';
        BonTemplateService::save($id, $re);
        $snap = json_decode((string) $this->db()->fetchColumn('SELECT snapshot FROM bon_generation_logs WHERE id = ?', [$log]), true);
        $this->assertContains('ORIGINAL', $snap['template']['pages'][0]['label']);
        // Export / import et duplication
        $json = json_encode(BonTemplateService::export($id), JSON_UNESCAPED_UNICODE);
        $imp = BonTemplateService::import($json);
        $this->assertSame('NOUVEAU LIBELLÉ', BonTemplateService::load($imp)['pages'][0]['label']);
        $this->assertThrows(fn() => BonTemplateService::import('{"format":"autre"}'), \DomainException::class);
        $dup = BonTemplateService::duplicate($id);
        $this->assertCount(count($re['pages'][0]['elements']), BonTemplateService::load($dup)['pages'][0]['elements']);
        // Suppression refusée si des bons existent ; archivage possible
        $this->assertThrows(fn() => BonTemplateService::delete($id), \DomainException::class, 'archivez');
        BonTemplateService::archive($id, true);
        $this->assertTrue(BonTemplateService::load($id)['is_archived']);
        $this->assertThrows(fn() => BonGenerator::batch($sid, $id, null, 1), \DomainException::class, 'archivé');
    }

    // ------------------------------------------------------------------ Bon rempli, calculs, import POS

    public function testFilledFormTotalsWordsAndBarcodes(): void
    {
        $id = $this->template();
        $sid = $this->series();
        $doc = BonGenerator::single($sid, $id, ['customer' => ['name' => 'Atlas Média', 'ice' => '001525874000045'],
            'items' => [['code' => 'CV', 'designation' => 'Cartes de visite', 'qty' => '500', 'unit_price' => '0,80'], ['designation' => 'Flyers A5', 'qty' => '1 000', 'unit_price' => '0.45'], ['designation' => '', 'qty' => '']],
            'discount' => '50', 'tax_rate' => '20', 'deposit' => '300']);
        $data = json_decode((string) $this->db()->fetchColumn('SELECT data FROM bon_generated_documents WHERE id = ?', [$doc]), true);
        $this->assertCount(2, $data['items'], 'Lignes vides ignorées');
        $r = new BonRenderer(new PdfWriter('t'));
        $tot = $r->totals(['data' => $data], ['totals' => ['tax_rate' => 20]]);
        // 500 × 0,80 + 1000 × 0,45 = 850 ; − 50 = 800 ; TVA 160 ; TTC 960 ; reste 660
        $this->assertSame([850.0, 50.0, 160.0, 960.0, 660.0], [$tot['subtotal'], $tot['discount'], $tot['tax'], $tot['total'], $tot['balance']]);
        $this->assertThrows(fn() => BonGenerator::single($sid, $id, ['items' => [['designation' => 'x', 'qty' => 'abc']]]), \DomainException::class);
        $tooMany = array_fill(0, 30, ['designation' => 'x', 'qty' => 1, 'unit_price' => 1]);
        $this->assertThrows(fn() => BonGenerator::single($sid, $id, ['items' => $tooMany]), \DomainException::class, 'lignes');
        // Modification des valeurs : le numéro ne change pas
        $num = $this->db()->fetchColumn('SELECT number FROM bon_generated_documents WHERE id = ?', [$doc]);
        BonGenerator::updateData($doc, ['customer' => ['name' => 'Atlas Média SARL'], 'items' => [['designation' => 'Bâche', 'qty' => 1, 'unit_price' => 240]]]);
        $this->assertSame($num, $this->db()->fetchColumn('SELECT number FROM bon_generated_documents WHERE id = ?', [$doc]));
        if (self::poppler()) {
            [$pdf] = BonGenerator::pdf(BonGenerator::select(['ids' => [$doc]]));
            $t = $this->pagesText($this->tmpPdf($pdf), 1, 2);
            $this->assertContains('Atlas Média SARL', $t[1]);
            $this->assertContains('Atlas Média SARL', $t[2], 'Mêmes informations sur le duplicata');
            $this->assertContains('288,00', $t[1], 'TTC 240 + 20 %');
            $this->assertContains('Deux cent quatre-vingt-huit dirhams', $t[1], 'Montant en lettres');
        }
        // Code 128 : motifs de référence (START B + données + contrôle + STOP)
        $w = Code128::widths('BC-0001');
        $this->assertSame((7 + 3) * 11 + 2, array_sum($w), 'Largeur en modules');
    }

    public function testImportFromPosQuotation(): void
    {
        $customer = Fixtures::customer(['full_name' => 'Client Devis Bon']);
        $q = $this->db()->insert('quotations', ['number' => Fixtures::unique('DV-BON'), 'customer_id' => $customer, 'status' => 'draft', 'issue_date' => date('Y-m-d'),
            'subtotal' => 100, 'tax_total' => 20, 'total' => 120, 'user_id' => Fixtures::userId('admin')]);
        $this->db()->insert('quotation_items', ['quotation_id' => $q, 'description' => 'Roll-up 85 × 200', 'quantity' => 2, 'unit_price' => 50, 'tax_rate' => 20, 'discount_percent' => 0,
            'line_subtotal' => 100, 'line_tax' => 20, 'line_total' => 120, 'unit_cost' => 0, 'sort_order' => 1]);
        $src = BonGenerator::importSource('quotation', $q);
        $this->assertSame('Client Devis Bon', $src['customer']['name']);
        $this->assertSame([['code' => '', 'designation' => 'Roll-up 85 × 200', 'qty' => 2.0, 'unit_price' => 50.0]], $src['items']);
        $doc = BonGenerator::single($this->series(), $this->template(), $src, 'quotation', $q);
        $row = $this->db()->fetch('SELECT * FROM bon_generated_documents WHERE id = ?', [$doc]);
        $this->assertSame(['quotation', $q, $customer], [$row['source_type'], (int) $row['source_id'], (int) $row['customer_id']]);
    }
}
