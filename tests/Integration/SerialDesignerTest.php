<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Services\Serial\Barcode;
use App\Services\Serial\SerialData;
use App\Services\Serial\SerialFormat;
use App\Services\Serial\SerialProduction;
use App\Services\Serial\SerialProducts;
use App\Services\Serial\SerialSeries;
use App\Services\Serial\SerialTemplates;
use App\Services\Serial\SerialVerify;
use App\Services\Serial\SheetLayout;
use App\Services\Serial\TableReader;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * SMART NUMBERING & SERIAL DESIGNER PRO — les 16 tests d'acceptation du cahier des charges,
 * plus l'intégrité de la numérotation (annulation, régénération, plages, aléatoire).
 */
final class SerialDesignerTest extends TestCase
{
    private const K = 72 / 25.4;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
    }

    private static function poppler(): bool
    {
        return trim((string) shell_exec('command -v pdfinfo')) !== '' && trim((string) shell_exec('command -v pdftotext')) !== '';
    }

    private function series(array $o = []): int
    {
        $p = $o['prefix'] ?? ('T' . strtoupper(substr(md5(uniqid('', true)), 0, 4)) . '-');
        return SerialSeries::save(null, $o + ['name' => 'Série ' . $p, 'prefix' => $p, 'digits' => 6, 'zero_pad' => 1, 'start_number' => 1, 'step' => 1]);
    }

    /** Modèle personnalisé : numéro, code-barres Code 128, QR de vérification, champs variables. */
    private function customTemplate(array $extra = [], bool $qr = true): int
    {
        $front = [
            ['id' => 'bg', 'type' => 'rect', 'x' => 0, 'y' => 0, 'w' => 90, 'h' => 12, 'props' => ['fill' => '#1f3b73']],
            ['id' => 'title', 'type' => 'text', 'x' => 3, 'y' => 2, 'w' => 60, 'h' => 8, 'props' => ['text' => 'Gala {field.event}', 'size' => 11, 'bold' => true, 'color' => '#ffffff']],
            ['id' => 'name', 'type' => 'field', 'x' => 3, 'y' => 15, 'w' => 50, 'h' => 6, 'props' => ['text' => '{field.name}', 'size' => 9]],
            ['id' => 'num', 'type' => 'serial', 'x' => 3, 'y' => 23, 'w' => 50, 'h' => 7, 'props' => ['text' => 'N° {serial}', 'size' => 11]],
            ['id' => 'bc', 'type' => 'barcode', 'x' => 3, 'y' => 32, 'w' => 52, 'h' => 12, 'props' => ['symbology' => 'code128', 'content' => '{serial}']],
        ];
        if ($qr) {
            $front[] = ['id' => 'qr', 'type' => 'qrcode', 'x' => 64, 'y' => 15, 'w' => 22, 'h' => 22, 'props' => ['content' => '{verify_url}', 'ecc' => 'M']];
        }
        return SerialTemplates::save(null, $extra + [
            'name' => 'Billet personnalisé ' . uniqid(), 'w' => 90, 'h' => 50,
            'settings' => ['bleed' => 2, 'safe' => 2, 'policy' => 'single_use'],
            'fields' => [['key' => 'name', 'label' => 'Nom', 'required' => true, 'sample' => 'Nadia'], ['key' => 'event', 'label' => 'Événement', 'default' => 'HO 2026', 'sample' => 'HO 2026']],
            'sides' => [['elements' => $front], ['elements' => []]],
        ]);
    }

    private function run(int $batchId, int $guard = 400): array
    {
        for ($i = 0; $i < $guard; $i++) {
            $s = SerialProduction::tick($batchId, 20);
            if (!in_array($s['status'], ['queued', 'running'], true)) {
                return $s;
            }
        }
        $this->assertTrue(false, 'lot non terminé');
        return [];
    }

    private function batch(array $in): int
    {
        return SerialProduction::create($in + ['paper_kind' => 'sheet', 'paper_w' => 320, 'paper_h' => 450, 'margin_top' => 10, 'margin_right' => 10, 'margin_bottom' => 10, 'margin_left' => 10,
            'gutter_x' => 4, 'gutter_y' => 4, 'cut' => 'straight', 'marks' => 1]);
    }

    // 1 + 16 ---------------------------------------------------------------------------------------
    public function testCreateCustomTicketDesignAndReopen(): void
    {
        $id = $this->customTemplate();
        $tpl = SerialTemplates::load($id);
        $this->assertSame(90.0, (float) $tpl['w']);
        $this->assertCount(6, $tpl['sides'][0]['elements']);
        $this->assertSame([], array_values(array_filter(SerialTemplates::check($tpl), static fn($i) => $i['level'] === 'error')));
        // Réédition : ajout d'un élément, la version augmente, un enregistrement concurrent est refusé
        $tpl['sides'][0]['elements'][] = ['id' => 'seat', 'type' => 'text', 'x' => 60, 'y' => 40, 'w' => 25, 'h' => 6, 'props' => ['text' => 'Place libre']];
        SerialTemplates::save($id, $tpl, (int) $tpl['version']);
        $again = SerialTemplates::load($id);
        $this->assertCount(7, $again['sides'][0]['elements']);
        $this->assertSame((int) $tpl['version'] + 1, (int) $again['version']);
        $this->assertThrows(fn() => SerialTemplates::save($id, $tpl, (int) $tpl['version']), \DomainException::class);
        // Duplication, export / import
        $dup = SerialTemplates::duplicate($id);
        $this->assertCount(7, SerialTemplates::load($dup)['sides'][0]['elements']);
        $imp = SerialTemplates::import(SerialTemplates::export($id));
        $this->assertSame(7, count(SerialTemplates::load($imp)['sides'][0]['elements']));
    }

    public function testStarterLibraryAndProductTypes(): void
    {
        SerialTemplates::ensureStarter();
        $this->assertTrue(count(SerialTemplates::list()) >= 1);
        $this->assertCount(9, \App\Services\Serial\SerialPresets::PRESETS);
        $this->assertTrue(count(SerialProducts::list()) >= 13);
        $pid = SerialProducts::save(null, ['name' => 'Bracelet festival', 'width_mm' => 250, 'height_mm' => 25, 'bleed_mm' => 1]);
        $this->assertSame('bracelet_festival', Database::instance()->fetchColumn('SELECT code FROM serial_products WHERE id = ?', [$pid]));
        SerialProducts::delete($pid);
        $sys = (int) Database::instance()->fetchColumn("SELECT id FROM serial_products WHERE code = 'raffle'");
        $this->assertThrows(fn() => SerialProducts::delete($sys), \DomainException::class);
        foreach (array_keys(\App\Services\Serial\SerialPresets::PRESETS) as $code) {
            $tpl = SerialTemplates::normalize(\App\Services\Serial\SerialPresets::build($code));
            $errs = array_filter(SerialTemplates::check($tpl), static fn($i) => $i['level'] === 'error');
            $this->assertSame([], array_values($errs), 'préréglage ' . $code);
        }
    }

    // 2 + 3 + 9 + 11 --------------------------------------------------------------------------------
    public function testTenThousandSequentialSerialsWithoutDuplicates(): void
    {
        $sid = $this->series(['prefix' => 'HC10K-', 'digits' => 6]);
        $tpl = $this->customTemplate(['w' => 60, 'h' => 25, 'sides' => [['elements' => [
            ['id' => 'num', 'type' => 'serial', 'x' => 2, 'y' => 2, 'w' => 40, 'h' => 6, 'props' => ['text' => '{serial}', 'size' => 9]],
            ['id' => 'bc', 'type' => 'barcode', 'x' => 2, 'y' => 9, 'w' => 54, 'h' => 13, 'props' => ['symbology' => 'code128', 'content' => '{serial}', 'text' => false]],
        ]], ['elements' => []]], 'fields' => []], false);
        $t = microtime(true);
        $id = $this->batch(['template_id' => $tpl, 'series_id' => $sid, 'quantity' => 10000, 'order' => 'rows']);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $db = Database::instance();
        $this->assertSame(10000, (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ?', [$id]));
        $this->assertSame(10000, (int) $db->fetchColumn('SELECT COUNT(DISTINCT serial) FROM serial_generated_records WHERE batch_id = ?', [$id]));
        $this->assertSame(10000, (int) $db->fetchColumn('SELECT COUNT(DISTINCT token) FROM serial_generated_records WHERE batch_id = ?', [$id]));
        $this->assertSame('HC10K-000001', $db->fetchColumn('SELECT serial FROM serial_generated_records WHERE batch_id = ? AND seq = 1', [$id]));
        $this->assertSame('HC10K-010000', $db->fetchColumn('SELECT serial FROM serial_generated_records WHERE batch_id = ? AND seq = 10000', [$id]));
        // Suite continue : rang n ↔ numéro n
        $this->assertSame(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ? AND number_value <> seq', [$id]));
        $b = SerialProduction::find($id);
        $this->assertTrue((bool) $b['validated'], json_encode($b['validation']));
        $this->assertTrue($b['validation']['checks']['mapping']);
        $this->assertSame(10001, (int) SerialSeries::find($sid)['next_number']);
        // Le lot suivant reprend à 10 001 ; une plage déjà réservée est refusée
        $this->assertThrows(fn() => $this->batch(['template_id' => $tpl, 'series_id' => $sid, 'quantity' => 5, 'start' => 9998]), \DomainException::class);
        $id2 = $this->batch(['template_id' => $tpl, 'series_id' => $sid, 'quantity' => 3]);
        $this->run($id2);
        $this->assertSame('HC10K-010001', $db->fetchColumn('SELECT serial FROM serial_generated_records WHERE batch_id = ? AND seq = 1', [$id2]));
        fwrite(STDOUT, sprintf("      10 000 numéros : %d feuilles, %d fichier(s), %.1f s\n", $b['sheets'], count($b['files']['parts']), microtime(true) - $t));
        if (self::poppler()) {
            $f = SerialProduction::file($b, $b['files']['parts'][0]['name']);
            $info = (string) shell_exec('pdfinfo ' . escapeshellarg($f));
            $this->assertMatches('/Page size:\s+907\.0\d+ x 1275\.5\d+ pts/', $info);
            // Correspondance : la 1re feuille porte les rangs 1…n dans l'ordre des emplacements
            $txt = (string) shell_exec('pdftotext -q -f 1 -l 1 ' . escapeshellarg($f) . ' - ');
            $this->assertContains('HC10K-000001', $txt);
            $this->assertContains('HC10K-' . str_pad((string) $b['per_sheet'], 6, '0', STR_PAD_LEFT), $txt);
            $this->assertNotContains('HC10K-' . str_pad((string) ($b['per_sheet'] + 1), 6, '0', STR_PAD_LEFT), $txt);
        }
    }

    // 4 + 5 + 7 + 14 + 15 --------------------------------------------------------------------------
    public function testExcelImportQrUniquenessPreviewAndVerification(): void
    {
        $file = sys_get_temp_dir() . '/serial-1000-' . uniqid() . '.xlsx';
        $rows = [];
        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = ['Invité ' . $i, $i % 3 ? 'Gala HO' : 'حفل HO', '2026-12-31'];
        }
        TableReader::writeXlsx($file, ['Nom complet', 'Événement', 'Expiration'], $rows);
        $tid = $this->customTemplate(['settings' => ['bleed' => 2, 'safe' => 2, 'policy' => 'single_use', 'expiry_field' => 'expires']]);
        $tpl = SerialTemplates::load($tid);
        $tpl['fields']['expires'] = ['key' => 'expires', 'label' => 'Expiration', 'type' => 'date'];
        SerialTemplates::save($tid, $tpl);
        $imp = SerialData::importFile($file, 'invites.xlsx', filesize($file), $tid, 'Invités gala');
        $data = SerialData::find($imp);
        $this->assertSame(1000, (int) $data['row_count']);
        $this->assertSame(['Nom complet', 'Événement', 'Expiration'], $data['headers']);
        // Correspondance automatique (synonymes) puis manuelle
        $this->assertSame(0, $data['mapping']['name'] ?? null);
        $mapping = ['name' => 0, 'event' => 1, 'expires' => 2];
        $sid = $this->series(['prefix' => 'GALA-', 'digits' => 4]);
        // Aperçu : première, milieu, dernière copie avec les vraies données, sans réserver de numéros
        [$pdf, $labels] = SerialProduction::previewPdf(SerialTemplates::load($tid), SerialSeries::find($sid), 1000, null, $imp, $mapping);
        $this->assertSame(['GALA-0001', 'GALA-0500', 'GALA-1000'], array_column($labels, 'serial'));
        $this->assertSame(1, (int) SerialSeries::find($sid)['next_number']);
        if (self::poppler()) {
            $f = sys_get_temp_dir() . '/serial-prev-' . uniqid() . '.pdf';
            file_put_contents($f, $pdf);
            $this->assertContains('Pages:           3', (string) shell_exec('pdfinfo ' . escapeshellarg($f)));
            $txt = (string) shell_exec('pdftotext -q ' . escapeshellarg($f) . ' -');
            $this->assertContains('Invité 500', $txt);
            $this->assertContains('Invité 1000', $txt);
        }
        $id = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'source' => 'import', 'import_id' => $imp, 'mapping' => $mapping, 'quantity' => 1]);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $db = Database::instance();
        $this->assertSame(1000, (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ?', [$id]));
        $r500 = $db->fetch('SELECT * FROM serial_generated_records WHERE batch_id = ? AND seq = 500', [$id]);
        $d = json_decode($r500['data'], true);
        $this->assertSame('Invité 500', $d['name']);
        $this->assertSame('2026-12-31', $r500['expires_on']);
        // QR codes uniques : 1 000 contenus différents, aucune donnée client dans le QR
        $qr = $db->fetch('SELECT COUNT(*) n, COUNT(DISTINCT payload_hash) d FROM serial_qr_codes q JOIN serial_generated_records r ON r.id = q.record_id WHERE r.batch_id = ?', [$id]);
        $this->assertSame(1000, (int) $qr['n']);
        $this->assertSame(1000, (int) $qr['d']);
        $payload = (string) $db->fetchColumn('SELECT payload FROM serial_qr_codes WHERE record_id = ?', [$r500['id']]);
        $this->assertMatches('#/v/[A-Za-z0-9]{24}$#', $payload);
        $this->assertNotContains('Invité', $payload);
        // Vérification par scan du QR, par numéro, par code-barres
        $found = SerialVerify::lookup($payload);
        $this->assertSame((int) $r500['id'], (int) $found['id']);
        $this->assertSame((int) $r500['id'], (int) SerialVerify::lookup('GALA-0500')['id']);
        $this->assertSame((int) $r500['id'], (int) SerialVerify::lookup($r500['token'])['id']);
        $this->assertSame(null, SerialVerify::lookup('ZZZZZZZZZZZZZZZZZZZZZZZZ'));
        $pub = SerialVerify::publicView($found);
        $this->assertFalse(isset($pub['customer_name']) || isset($pub['data']));
        // Utilisation unique : un second passage est refusé
        $this->assertSame('ok', SerialVerify::act((int) $r500['id'], 'use')['result']);
        $second = SerialVerify::act((int) $r500['id'], 'use');
        $this->assertSame('already_used', $second['result']);
        $this->assertContains('déjà utilisé', $second['message']);
        $this->assertSame('already_used', SerialVerify::act((int) $r500['id'], 'redeem')['result']);
        $this->assertSame(1, (int) $db->fetchColumn('SELECT use_count FROM serial_generated_records WHERE id = ?', [$r500['id']]));
        $this->assertSame(3, (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_verification_logs WHERE record_id = ?', [$r500['id']]));
        // Encaissement d'un coupon : une seule fois
        $r1 = (int) $db->fetchColumn('SELECT id FROM serial_generated_records WHERE batch_id = ? AND seq = 1', [$id]);
        $this->assertSame('ok', SerialVerify::act($r1, 'redeem')['result']);
        $this->assertSame('already_used', SerialVerify::act($r1, 'redeem')['result']);
        // Réactivation : réservée au responsable, avec motif
        $this->assertThrows(fn() => SerialVerify::act($r1, 'reactivate'), \DomainException::class);
        $this->assertSame('ok', SerialVerify::act($r1, 'reactivate', 'staff', 'Erreur de caisse')['result']);
        // Expiration automatique
        $db->query('UPDATE serial_generated_records SET expires_on = ? WHERE batch_id = ? AND seq = 2', [date('Y-m-d', strtotime('-1 day')), $id]);
        $r2 = (int) $db->fetchColumn('SELECT id FROM serial_generated_records WHERE batch_id = ? AND seq = 2', [$id]);
        $this->assertSame('expired', SerialVerify::record($r2)['status']);
        $this->assertSame('expired', SerialVerify::act($r2, 'use')['result']);
        @unlink($file);
    }

    public function testConcurrentRedemptionIsBlocked(): void
    {
        $sid = $this->series();
        $tid = $this->customTemplate();
        $id = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 2]);
        $this->run($id);
        $rid = (int) Database::instance()->fetchColumn('SELECT id FROM serial_generated_records WHERE batch_id = ? AND seq = 1', [$id]);
        // Deux processus PHP essaient d'encaisser au même instant : un seul réussit
        $script = sys_get_temp_dir() . '/serial-race-' . uniqid() . '.php';
        file_put_contents($script, '<?php $db = new PDO($argv[1], $argv[2], $argv[3]); usleep((int) $argv[5]);'
            . ' $n = $db->exec("UPDATE serial_generated_records SET status = \'redeemed\', use_count = use_count + 1 WHERE id = " . (int) $argv[4] . " AND status IN (\'generated\',\'printed\',\'active\')"); echo $n;');
        $cfg = \App\Core\Config::get('db');
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $cfg['host'] ?? '127.0.0.1', $cfg['port'] ?? 3306, Database::instance()->fetchColumn('SELECT DATABASE()'));
        $procs = [];
        for ($i = 0; $i < 6; $i++) {
            $procs[] = popen(sprintf('php %s %s %s %s %d %d', escapeshellarg($script), escapeshellarg($dsn), escapeshellarg((string) $cfg['user']), escapeshellarg((string) $cfg['pass']), $rid, 200000), 'r');
        }
        $won = 0;
        foreach ($procs as $p) {
            $won += (int) stream_get_contents($p);
            pclose($p);
        }
        @unlink($script);
        $this->assertSame(1, $won);
        $this->assertSame(1, (int) Database::instance()->fetchColumn('SELECT use_count FROM serial_generated_records WHERE id = ?', [$rid]));
    }

    // 6 -----------------------------------------------------------------------------------------------
    public function testBarcodesAreValid(): void
    {
        $this->assertSame('5901234123457', Barcode::normalize('ean13', '590123412345'));
        $this->assertThrows(fn() => Barcode::normalize('ean13', '5901234123450'), \DomainException::class);
        $this->assertSame('96385074', Barcode::normalize('ean8', '9638507'));
        $this->assertSame('036000291452', Barcode::normalize('upca', '03600029145'));
        $this->assertSame('15400141288763', Barcode::normalize('itf14', '1540014128876'));
        foreach (['code128' => 'HC-000123', 'code39' => 'HC-000123', 'ean13' => '590123412345', 'ean8' => '9638507', 'upca' => '03600029145', 'itf14' => '1540014128876'] as $type => $v) {
            $enc = Barcode::encode($type, $v);
            $this->assertMatches('/^[01]+$/', $enc['modules'], $type);
            $this->assertTrue(strlen($enc['modules']) > 20, $type);
        }
        // EAN-13 : 95 modules, gardes 101 / 01010 / 101
        $e = Barcode::encode('ean13', '5901234123457')['modules'];
        $this->assertSame(95, strlen($e));
        $this->assertSame('101', substr($e, 0, 3));
        $this->assertSame('01010', substr($e, 45, 5));
        // Code 128 : un seul symbole START, une somme de contrôle, STOP 2331112 → 11 modules ×n + 13
        $c = Barcode::encode('code128', 'HC-000123')['modules'];
        $this->assertSame(0, (strlen($c) - 13) % 11);
        $this->assertTrue(count(Barcode::quality('code128', Barcode::encode('code128', 'HC-000123'), 15, 3, false)) > 0);
        // Lot avec EAN-13 de produits : chaque valeur est contrôlée et enregistrée
        $sid = $this->series();
        $tid = SerialTemplates::save(null, ['name' => 'EAN ' . uniqid(), 'w' => 50, 'h' => 30, 'settings' => ['bleed' => 1, 'safe' => 1, 'verify' => false],
            'fields' => [['key' => 'ean', 'label' => 'EAN', 'required' => true, 'sample' => '590123412345']],
            'sides' => [['elements' => [['id' => 'n', 'type' => 'serial', 'x' => 2, 'y' => 1, 'w' => 40, 'h' => 5], ['id' => 'b', 'type' => 'barcode', 'x' => 3, 'y' => 7, 'w' => 44, 'h' => 20, 'props' => ['symbology' => 'ean13', 'content' => '{field.ean}']]]], []]]);
        $imp = SerialData::importText("EAN\n590123412345\n400638133393\n978020137962");
        $id = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'source' => 'import', 'import_id' => $imp, 'mapping' => ['ean' => 0]]);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $vals = Database::instance()->fetchAll('SELECT b.value FROM serial_barcode_records b JOIN serial_generated_records r ON r.id = b.record_id WHERE r.batch_id = ? ORDER BY r.seq', [$id]);
        $this->assertSame(['5901234123457', '4006381333931', '9780201379624'], array_column($vals, 'value'));
        // Valeur invalide : le lot s'arrête en erreur, sans enregistrement partiel du morceau
        $bad = SerialData::importText("EAN\n59012341234X");
        $id2 = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'source' => 'import', 'import_id' => $bad, 'mapping' => ['ean' => 0]]);
        $s2 = $this->run($id2);
        $this->assertSame('failed', $s2['status']);
        $this->assertContains('code-barres', (string) $s2['error']);
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ?', [$id2]));
    }

    // 8 + 10 + 11 ------------------------------------------------------------------------------------
    public function testSra3ImpositionCutlinesAndPrintReadyPdf(): void
    {
        $tid = SerialTemplates::createFromPreset('event');
        $tpl = SerialTemplates::load($tid);
        $this->assertSame(180.0, (float) $tpl['w']);
        $papers = SerialProduction::papers();
        $sra3 = array_values(array_filter($papers, static fn($p) => str_starts_with($p['name'], 'SRA3')))[0] ?? null;
        $this->assertTrue($sra3 !== null);
        $opt = SerialProduction::options(['paper_id' => $sra3['id'], 'margin_top' => 10, 'margin_right' => 10, 'margin_bottom' => 10, 'margin_left' => 10, 'gutter_x' => 4], $tpl);
        $this->assertSame(8, $opt['layout']['per_sheet']);
        $this->assertTrue($opt['layout']['utilization'] >= 59, 'utilisation ' . $opt['layout']['utilization']);
        // Aucun chevauchement, tout dans la zone imprimable (fond perdu compris)
        $b = $tpl['settings']['bleed'];
        foreach ($opt['layout']['slots'] as $i => $a) {
            $this->assertTrue($a['x'] - $b >= 10 - 0.01 && $a['y'] - $b >= 10 - 0.01 && $a['x'] + $a['w'] + $b <= 310.01 && $a['y'] + $a['h'] + $b <= 440.01);
            foreach ($opt['layout']['slots'] as $j => $c) {
                if ($j > $i) {
                    $this->assertTrue($a['x'] + $a['w'] + $b <= $c['x'] - $b + 0.01 || $c['x'] + $c['w'] + $b <= $a['x'] - $b + 0.01
                        || $a['y'] + $a['h'] + $b <= $c['y'] - $b + 0.01 || $c['y'] + $c['h'] + $b <= $a['y'] - $b + 0.01);
                }
            }
        }
        // Manuel : positions vérifiées (hors feuille refusé)
        $this->assertThrows(fn() => SerialProduction::options(['paper_id' => $sra3['id'], 'manual_slots' => json_encode([['x' => 300, 'y' => 10, 'rot' => 0]])], $tpl), \DomainException::class);
        $sid = $this->series(['prefix' => 'EVT-', 'digits' => 5]);
        $id = SerialProduction::create(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 5000, 'paper_id' => $sra3['id'], 'margin_top' => 10, 'margin_right' => 10,
            'margin_bottom' => 10, 'margin_left' => 10, 'gutter_x' => 4, 'cut' => 'kiss', 'corner_radius' => 2, 'perforation' => 1, 'marks' => 1, 'reg' => 1, 'order' => 'cut_stack',
            'source' => 'import', 'import_id' => SerialData::importText("Événement;Date;Section;Place\n" . implode("\n", array_map(static fn($i) => 'Gala;2026-12-31;A;' . $i, range(1, 5000)))),
            'mapping' => ['event' => 0, 'event_date' => 1, 'section' => 2, 'seat' => 3]]);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $bt = SerialProduction::find($id);
        $this->assertSame(625, (int) $bt['sheets']);
        $this->assertTrue((bool) $bt['validated'], json_encode($bt['validation']));
        $this->assertTrue(isset($bt['files']['cutlines'], $bt['files']['svg']));
        $svg = (string) file_get_contents(SerialProduction::file($bt, $bt['files']['svg']));
        $this->assertMatches('/width="320mm" height="450mm"/', $svg);
        $this->assertContains('CutContour', $svg);
        $this->assertContains('Perf', $svg);
        // Coupe en pile : après massicotage, chaque pile est dans l'ordre (feuille s, emplacement j → rang j×625 + s + 1)
        $db = Database::instance();
        $this->assertSame(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ? AND seq <> (slot_no - 1) * 625 + sheet_no', [$id]));
        $part = SerialProduction::file($bt, $bt['files']['parts'][0]['name']);
        $bytes = (string) file_get_contents($part);
        $this->assertContains('/Separation/CutContour', $bytes);
        $this->assertContains('/OCProperties', $bytes);
        $this->assertContains('/FontFile2', $bytes);
        if (self::poppler()) {
            $this->assertMatches('/Page size:\s+907\.0\d+ x 1275\.5\d+ pts/', (string) shell_exec('pdfinfo ' . escapeshellarg($part)));
            $cut = SerialProduction::file($bt, $bt['files']['cutlines']);
            $this->assertMatches('/Pages:\s+1\b/', (string) shell_exec('pdfinfo ' . escapeshellarg($cut)));
            $txt = (string) shell_exec('pdftotext -q -f 1 -l 1 ' . escapeshellarg($part) . ' -');
            $this->assertContains('EVT-00001', $txt);
            $this->assertContains('EVT-00626', $txt);
        }
        // Approbation : copies marquées imprimées ; CSV des numéros protégé contre les formules
        $this->assertSame(5000, SerialProduction::approve($id));
        $csv = SerialProduction::recordsCsv($id);
        $this->assertSame(5001, substr_count($csv, "\n"));
    }

    // 12 ---------------------------------------------------------------------------------------------
    public function testDoubleSidedProduction(): void
    {
        $tid = SerialTemplates::createFromPreset('membership');
        $tpl = SerialTemplates::load($tid);
        $this->assertTrue($tpl['settings']['double']);
        $this->assertTrue(count($tpl['sides'][1]['elements']) > 0);
        $sid = $this->series(['prefix' => 'MEM-', 'digits' => 5]);
        $id = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 50, 'duplex' => 'long', 'cut' => 'die', 'corner_radius' => 3,
            'source' => 'import', 'import_id' => SerialData::importText("Nom;Niveau;Expiration\n" . implode("\n", array_map(static fn($i) => 'Membre ' . $i . ';Gold;31/12/2027', range(1, 50)))),
            'mapping' => ['name' => 0, 'level' => 1, 'expires' => 2]]);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $b = SerialProduction::find($id);
        $this->assertSame((int) $b['sheets'] * 2, (int) $b['pages']);
        $this->assertTrue((bool) $b['validated'], json_encode($b['validation']));
        // Recto et verso : chaque emplacement du verso est le miroir du recto (retournement bord long)
        $lay = $b['options']['layout'];
        foreach ($lay['slots'] as $slot) {
            $back = SheetLayout::backSlot($slot, $lay['sheet_w'], $lay['sheet_h'], 'long');
            $this->assertTrue(abs(($back['x'] + $back['w']) - ($lay['sheet_w'] - $slot['x'])) < 0.01 && abs($back['y'] - $slot['y']) < 0.01);
        }
        if (self::poppler()) {
            $f = SerialProduction::file($b, $b['files']['parts'][0]['name']);
            $this->assertMatches('/Pages:\s+' . ((int) $b['sheets'] * 2) . '\b/', (string) shell_exec('pdfinfo ' . escapeshellarg($f)));
            $verso = (string) shell_exec('pdftotext -q -f 2 -l 2 ' . escapeshellarg($f) . ' -');
            $this->assertContains('VERSO', $verso);
        }
        $this->assertSame('2027-12-31', Database::instance()->fetchColumn('SELECT expires_on FROM serial_generated_records WHERE batch_id = ? AND seq = 1', [$id]));
        // Fichier d'une copie : recto + verso au format exact (carte + fond perdu)
        [$pdf, $serial, $pages] = SerialProduction::recordPdf((int) Database::instance()->fetchColumn('SELECT id FROM serial_generated_records WHERE batch_id = ? AND seq = 7', [$id]));
        $this->assertSame('MEM-00007', $serial);
        $this->assertSame(2, $pages);
    }

    // 13 ---------------------------------------------------------------------------------------------
    public function testPauseResumeCancelAndRegenerate(): void
    {
        $sid = $this->series(['prefix' => 'PR-', 'digits' => 5]);
        $tid = $this->customTemplate(['fields' => [], 'sides' => [['elements' => [['id' => 'n', 'type' => 'serial', 'x' => 3, 'y' => 3, 'w' => 50, 'h' => 8], ['id' => 'q', 'type' => 'qrcode', 'x' => 60, 'y' => 10, 'w' => 25, 'h' => 25]]], []]]);
        $id = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 3000]);
        SerialProduction::tick($id, 0.5);
        $mid = SerialProduction::snapshot($id);
        $this->assertTrue($mid['records_done'] > 0 && $mid['records_done'] < 3000, 'progression partielle attendue : ' . $mid['records_done']);
        SerialProduction::pause($id);
        $paused = SerialProduction::tick($id, 2);
        $this->assertSame('paused', $paused['status']);
        $this->assertSame($mid['records_done'], $paused['records_done']);
        $this->assertThrows(fn() => SerialProduction::pause($id), \DomainException::class);
        SerialProduction::resume($id);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status'], (string) $s['error']);
        $db = Database::instance();
        $this->assertSame(3000, (int) $db->fetchColumn('SELECT COUNT(DISTINCT serial) FROM serial_generated_records WHERE batch_id = ?', [$id]));
        $before = $db->fetchAll('SELECT seq, serial, token FROM serial_generated_records WHERE batch_id = ? ORDER BY seq', [$id]);
        // Régénération avec une autre imposition : mêmes numéros, mêmes jetons, aucun nouveau numéro réservé
        $next = (int) SerialSeries::find($sid)['next_number'];
        SerialProduction::regenerate($id, ['paper_w' => 297, 'paper_h' => 420, 'margin_top' => 8, 'margin_right' => 8, 'margin_bottom' => 8, 'margin_left' => 8, 'order' => 'columns']);
        $s = $this->run($id);
        $this->assertSame('completed', $s['status']);
        $this->assertSame($before, $db->fetchAll('SELECT seq, serial, token FROM serial_generated_records WHERE batch_id = ? ORDER BY seq', [$id]));
        $this->assertSame($next, (int) SerialSeries::find($sid)['next_number']);
        $b = SerialProduction::find($id);
        $this->assertSame('columns', $b['options']['order']);
        $this->assertSame(1, (int) $b['regenerations']);
        $this->assertTrue((bool) $b['validated']);
        // Annulation en cours de route : numéros jamais réattribués
        $id2 = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 2000]);
        SerialProduction::tick($id2, 0.3);
        $done = SerialProduction::snapshot($id2)['records_done'];
        $this->assertThrows(fn() => SerialProduction::cancel($id2, ''), \DomainException::class);
        SerialProduction::cancel($id2, 'Commande annulée par le client');
        $a = $db->fetch('SELECT * FROM serial_number_allocations WHERE batch_id = ?', [$id2]);
        $this->assertSame(2000 - $done, (int) $a['void_count']);
        $this->assertSame($done, (int) $db->fetchColumn("SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ? AND status = 'cancelled'", [$id2]));
        $this->assertSame('cancelled', SerialProduction::tick($id2, 1)['status']);
        $id3 = $this->batch(['template_id' => $tid, 'series_id' => $sid, 'quantity' => 1]);
        $this->run($id3);
        $this->assertSame('PR-05001', $db->fetchColumn('SELECT serial FROM serial_generated_records WHERE batch_id = ?', [$id3]));
        $rec = (int) $db->fetchColumn('SELECT id FROM serial_generated_records WHERE batch_id = ? LIMIT 1', [$id2]);
        if ($rec) {
            $this->assertSame('cancelled', SerialVerify::act($rec, 'use')['result']);
        }
    }

    public function testSeriesPatternsRandomCodesAndConcurrentAllocation(): void
    {
        $sid = SerialSeries::save(null, ['name' => 'Tickets ' . uniqid(), 'pattern' => '{prefix}{yyyy}{sep}{n}{check}', 'prefix' => 'TKT-', 'separator_char' => '-', 'digits' => 6, 'zero_pad' => 1, 'start_number' => 1]);
        $p = SerialSeries::preview(SerialSeries::find($sid), 20);
        $this->assertCount(20, $p['numbers']);
        $this->assertMatches('/^TKT-' . date('Y') . '-000001\d$/', $p['numbers'][0]);
        $this->assertSame(1, (int) SerialSeries::find($sid)['next_number']);
        $alpha = SerialSeries::save(null, ['name' => 'Alpha ' . uniqid(), 'num_format' => 'alpha', 'digits' => 3, 'zero_pad' => 0, 'start_number' => 1, 'step' => 1]);
        $this->assertSame(['A', 'B'], array_slice(SerialSeries::preview(SerialSeries::find($alpha), 2)['numbers'], 0, 2));
        $this->assertSame('AA', SerialFormat::alpha(27));
        $this->assertThrows(fn() => SerialSeries::save(null, ['name' => 'X', 'pattern' => '{prefix}{foo}']), \DomainException::class);
        // Codes aléatoires : uniques, alphabet sans ambiguïté, refus si l'espace est trop petit
        $rnd = SerialSeries::save(null, ['name' => 'Accès ' . uniqid(), 'mode' => 'random', 'random_length' => 10, 'charset' => 'safe', 'prefix' => 'AC-']);
        $tid = $this->customTemplate(['fields' => [], 'sides' => [['elements' => [['id' => 'n', 'type' => 'serial', 'x' => 3, 'y' => 3, 'w' => 60, 'h' => 8]]], []]], false);
        $id = $this->batch(['template_id' => $tid, 'series_id' => $rnd, 'quantity' => 800]);
        $this->assertSame('completed', $this->run($id)['status']);
        $codes = Database::instance()->fetchAll('SELECT serial FROM serial_generated_records WHERE batch_id = ?', [$id]);
        $this->assertSame(800, count(array_unique(array_column($codes, 'serial'))));
        $this->assertMatches('/^AC-[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{10}$/', $codes[0]['serial']);
        $tiny = SerialSeries::save(null, ['name' => 'Petit ' . uniqid(), 'mode' => 'random', 'random_length' => 4, 'charset' => 'numeric']);
        $this->assertThrows(fn() => $this->batch(['template_id' => $tid, 'series_id' => $tiny, 'quantity' => 5000]), \DomainException::class);
        // Fin de série respectée
        $short = $this->series(['end_number' => 10]);
        $this->assertThrows(fn() => $this->batch(['template_id' => $tid, 'series_id' => $short, 'quantity' => 11]), \DomainException::class);
        // Réservations simultanées (4 processus) : plages disjointes, aucun trou ni chevauchement
        $sid2 = $this->series(['prefix' => 'CC-']);
        $script = sys_get_temp_dir() . '/serial-alloc-' . uniqid() . '.php';
        file_put_contents($script, '<?php define("BASE_PATH", ' . var_export(BASE_PATH, true) . '); define("HOC_TESTING", true);'
            . ' spl_autoload_register(function ($c) { if (str_starts_with($c, "App\\\\")) require BASE_PATH . "/app/" . str_replace("\\\\", "/", substr($c, 4)) . ".php"; });'
            . ' require BASE_PATH . "/vendor/autoload.php"; require BASE_PATH . "/app/helpers.php";'
            . ' \App\Core\Config::load(BASE_PATH . "/config/config.php"); \App\Core\Config::set("db.name", $argv[1]);'
            . ' $r = []; for ($i = 0; $i < 10; $i++) { $r[] = \App\Core\Database::instance()->transaction(fn($db) => \App\Services\Serial\SerialSeries::allocate($db, (int) $argv[2], 25, null, null, "concurrence")); }'
            . ' echo json_encode(array_map(fn($a) => [$a["first"], $a["last"]], $r));');
        $dbName = (string) Database::instance()->fetchColumn('SELECT DATABASE()');
        $procs = [];
        for ($i = 0; $i < 4; $i++) {
            $procs[] = popen('php ' . escapeshellarg($script) . ' ' . escapeshellarg($dbName) . ' ' . $sid2 . ' 2>&1', 'r');
        }
        $ranges = [];
        foreach ($procs as $p) {
            $out = (string) stream_get_contents($p);
            pclose($p);
            $dec = json_decode($out, true);
            $this->assertTrue(is_array($dec), 'sortie : ' . mb_substr($out, 0, 300));
            $ranges = array_merge($ranges, $dec ?? []);
        }
        @unlink($script);
        usort($ranges, static fn($a, $b) => $a[0] <=> $b[0]);
        $this->assertCount(40, $ranges);
        foreach ($ranges as $i => [$a, $z]) {
            $this->assertSame(1 + $i * 25, $a);
            $this->assertSame($a + 24, $z);
        }
    }
}
