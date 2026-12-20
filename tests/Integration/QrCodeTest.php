<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Services\QuotationService;
use App\Services\Qr\QrAssets;
use App\Services\Qr\QrBulk;
use App\Services\Qr\QrCampaigns;
use App\Services\Qr\QrCodes;
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrEngine;
use App\Services\Qr\QrIntegration;
use App\Services\Qr\QrScans;
use App\Services\Qr\QrSettings;
use App\Services\Qr\QrSheet;
use App\Services\Qr\QrTemplates;
use App\Services\Qr\QrValidationException;
use App\Services\Qr\QrVerify;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryTemplates;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * SMART QR CODE GENERATOR : chaque QR est rendu puis décodé réellement (lecteur ZXing de chillerlan) ; contrôle croisé
 * avec zbarimg quand il est installé. Types URL / WhatsApp / vCard / Wi-Fi / paiement, logo, exports SVG / PNG / PDF,
 * QR dynamique (destination modifiée sans changer l'image, scans, accès), campagnes, lot de 100 QR depuis un CSV,
 * planche d'impression, insertion dans l'éditeur visuel, liens POS et ordre de production.
 */
final class QrCodeTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        $this->db = Database::instance();
        QrSettings::reset();
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';
        $_SERVER['REMOTE_ADDR'] = '10.9.' . random_int(0, 250) . '.' . random_int(1, 250);
        unset($_SERVER['HTTP_REFERER']);
    }

    private function logo(): int
    {
        $im = imagecreatetruecolor(240, 240);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledellipse($im, 120, 120, 230, 230, imagecolorallocate($im, 230, 90, 30));
        imagettftext($im, 70, 0, 45, 155, imagecolorallocate($im, 255, 255, 255), BASE_PATH . '/assets/fonts/bon/DejaVuSans-Bold.ttf', 'HO');
        ob_start();
        imagepng($im);
        return QrAssets::store('logo', (string) ob_get_clean(), 'logo-test.png', 'image/png', null, 240, 240, null);
    }

    /** Décodage indépendant par zbarimg (si présent) d'une image PNG. */
    private function zbar(string $png): ?string
    {
        $bin = trim((string) @shell_exec('command -v zbarimg 2>/dev/null'));
        if ($bin === '') {
            return null;
        }
        $f = tempnam(sys_get_temp_dir(), 'qrz') . '.png';
        file_put_contents($f, $png);
        $out = (string) shell_exec(escapeshellarg($bin) . ' -q --raw ' . escapeshellarg($f) . ' 2>/dev/null');
        @unlink($f);
        return rtrim($out, "\n");
    }

    private function create(string $type, array $data, array $design = [], array $extra = []): array
    {
        $id = QrCodes::save(null, ['qr_type' => $type, 'data' => $data, 'design' => $design] + $extra);
        return QrCodes::find($id);
    }

    public function testStaticTypesAreDecodedAndCrossChecked(): void
    {
        $cases = [
            ['url', ['url' => 'ho-creative.ma/promo?x=1&y=2'], [], 'https://ho-creative.ma/promo?x=1&y=2'],
            ['whatsapp', ['phone' => '06 61 23 45 67', 'message' => 'Bonjour, un devis svp'], ['module' => 'dots', 'eye_outer' => 'circle', 'fg' => '#075e54'],
                'https://wa.me/212661234567?text=Bonjour%2C%20un%20devis%20svp'],
            ['vcard', ['first_name' => 'Nadia', 'last_name' => 'Alaoui', 'org' => 'Riad; Zitoun', 'mobile' => '0661000000', 'email' => 'nadia@riad.test'], ['module' => 'rounded'], null],
            ['wifi', ['ssid' => 'Café; Atlas', 'auth' => 'WPA', 'password' => 'motdepasse:2026'], ['module' => 'extra_rounded', 'eye_outer' => 'leaf'],
                'WIFI:T:WPA;S:Café\; Atlas;P:motdepasse\:2026;;'],
            ['payment', ['name' => 'HO CREATIVE', 'iban' => 'FR76 3000 6000 0112 3456 7890 189', 'bic' => 'AGRIFRPP', 'amount' => '12,50', 'remittance' => 'Facture 12'], [], null],
            ['event', ['title' => 'Salon', 'start' => '2027-03-10T09:00', 'end' => '2027-03-10T18:00', 'location' => 'Casablanca'], ['frame' => 'banner_top', 'caption' => 'ENTRÉE'], null],
        ];
        foreach ($cases as [$type, $data, $design, $expected]) {
            $q = $this->create($type, $data, $design);
            if ($expected !== null) {
                $this->assertSame($expected, $q['payload'], $type . ' : contenu encodé exact');
            }
            $this->assertTrue($q['ready'], $type . ' : prêt après test de lecture');
            $this->assertSame('ready', $q['status']);
            $png = QrCodes::export($q, 'png', ['dpi' => 300])['content'];
            $this->assertSame($q['payload'], QrVerify::decode($png)['text'], $type . ' : PNG exporté décodé');
            $z = $this->zbar($png);
            if ($z !== null) {
                $this->assertSame($q['payload'], $z, $type . ' : contrôle croisé zbarimg');
            }
        }
        $vc = $this->db->fetchColumn("SELECT payload FROM qr_codes WHERE qr_type = 'vcard' ORDER BY id DESC LIMIT 1");
        $this->assertContains("ORG:Riad\\; Zitoun\r\n", (string) $vc, 'vCard : échappement RFC 2426');
        $this->assertContains("TEL;TYPE=CELL:0661000000", (string) $vc);
        $pay = (string) $this->db->fetchColumn("SELECT payload FROM qr_codes WHERE qr_type = 'payment' ORDER BY id DESC LIMIT 1");
        $this->assertSame("BCD\n002\n1\nSCT\nAGRIFRPP\nHO CREATIVE\nFR7630006000011234567890189\nEUR12.50\n\n\nFacture 12", $pay, 'EPC069-12');
    }

    public function testValidationRejectsBadPayloadsAndUnreadableDesigns(): void
    {
        $bad = [
            ['url', ['url' => 'javascript:alert(1)'], 'url'], ['url', ['url' => 'https://user:pw@evil.test'], 'url'], ['whatsapp', ['phone' => '12'], 'phone'],
            ['wifi', ['ssid' => 'x', 'auth' => 'WPA', 'password' => '123'], 'password'], ['email', ['to' => 'pas-un-mail'], 'to'],
            ['payment', ['name' => 'A', 'iban' => 'FR7630006000011234567890188'], 'iban'], ['geo', ['lat' => '95', 'lng' => '2'], 'lat'],
            ['vcard', ['note' => 'x'], 'first_name'], ['text', ['text' => ''], 'text'],
        ];
        foreach ($bad as [$type, $data, $field]) {
            $e = $this->assertThrows(fn() => QrCodes::save(null, ['qr_type' => $type, 'data' => $data]), QrValidationException::class);
            $this->assertTrue(isset($e->errors[$field]), $type . ' : erreur sur ' . $field);
        }
        // Capacité dépassée
        $this->assertThrows(fn() => QrCodes::save(null, ['qr_type' => 'text', 'data' => ['text' => str_repeat('é', 2000)], 'design' => ['ecc' => 'H']]), QrValidationException::class);

        // Combinaisons illisibles : enregistrées comme brouillon, jamais « prêtes », et le décodage réel échoue aussi
        foreach ([['fg' => '#ffffff', 'bg' => '#000000'], ['fg' => '#bbbbbb'], ['ecc' => 'M', 'logo' => ['size' => 0.3]]] as $i => $d) {
            $logo = isset($d['logo']) ? $this->logo() : 0;
            if ($logo) {
                $d['logo']['asset_id'] = $logo;
            }
            $q = $this->create('url', ['url' => 'https://ho-creative.ma/test-' . $i], $d);
            $this->assertFalse($q['ready'], 'combinaison ' . $i . ' refusée');
            $this->assertSame('failed', $q['verify_status']);
            $this->assertTrue((bool) $q['verify']['errors'], 'motif de refus enregistré');
            $this->assertThrows(fn() => QrCodes::export($q, 'pdf') && QrSheet::render([['qr_id' => $q['id']]], []), \DomainException::class);
        }
        $a = QrEngine::analyse('https://ho-creative.ma', QrDesign::normalize(['size_mm' => 6]), false, ['min_module_mm' => 0.4, 'scan_distance_cm' => 30]);
        $this->assertSame(['module_unprintable'], $a['errors']);
        $a = QrEngine::analyse('https://ho-creative.ma', QrDesign::normalize(['size_mm' => 15, 'quiet' => 2]), false, ['min_module_mm' => 0.4, 'scan_distance_cm' => 30]);
        $this->assertTrue(in_array('size_small', $a['warnings'], true) && in_array('quiet_small', $a['warnings'], true));
    }

    public function testLogoExportsAndDesignChangeResetsVerification(): void
    {
        $logo = $this->logo();
        $q = $this->create('url', ['url' => 'https://ho-creative.ma/catalogue'], ['module' => 'rounded', 'eye_outer' => 'rounded', 'gradient' => 'linear', 'fg' => '#1f3a93',
            'fg2' => '#7b241c', 'ecc' => 'H', 'logo' => ['asset_id' => $logo, 'size' => 0.22], 'frame' => 'banner_bottom', 'caption' => 'SCANNEZ-MOI', 'cta' => 'امسح الرمز', 'size_mm' => 40]);
        $this->assertTrue($q['ready'], 'QR avec logo validé');
        $this->assertSame($logo, (int) $q['logo_asset_id']);
        $this->assertTrue($q['verify']['info']['logo_cleared'] > 0, 'modules dégagés sous le logo');

        $svg = QrCodes::export($q, 'svg')['content'];
        $this->assertContains('<svg', $svg);
        $this->assertContains('width="', $svg);
        $this->assertContains('data:image/png;base64,', $svg, 'logo intégré au SVG');
        $this->assertContains('SCANNEZ-MOI', $svg);
        $this->assertNotContains('<script', $svg);
        $png = QrCodes::export($q, 'png', ['dpi' => 300])['content'];
        [$w, $h] = getimagesizefromstring($png);
        [$g] = QrCodes::geometry($q);
        $mm = 40 / $g['n'];
        $this->assertTrue(abs($w / 300 * 25.4 - $g['W'] * $mm) < $mm * 2, 'PNG à la taille physique demandée (300 dpi)');
        $this->assertSame($q['payload'], QrVerify::decode($png)['text']);
        $pdf = QrCodes::export($q, 'pdf')['content'];
        $this->assertSame('%PDF', substr($pdf, 0, 4));
        $this->assertMatches('/\/MediaBox\s*\[0 0 ([\d.]+) ([\d.]+)\]/', $pdf);
        preg_match('/\/MediaBox\s*\[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $mb);
        $this->assertTrue(abs((float) $mb[1] / 72 * 25.4 - $g['W'] * $mm) < 0.1, 'PDF : largeur exacte en mm');
        $this->assertTrue(abs((float) $mb[2] / 72 * 25.4 - $g['H'] * $mm) < 0.1, 'PDF : hauteur exacte en mm');
        // Test de lecture du PDF lui-même (rendu par Poppler s'il est installé)
        if (trim((string) @shell_exec('command -v pdftoppm 2>/dev/null')) !== '') {
            $f = tempnam(sys_get_temp_dir(), 'qrp');
            file_put_contents($f . '.pdf', $pdf);
            shell_exec('pdftoppm -r 200 -png -singlefile ' . escapeshellarg($f . '.pdf') . ' ' . escapeshellarg($f));
            $this->assertSame($q['payload'], QrVerify::decode((string) file_get_contents($f . '.png'))['text'], 'PDF rendu puis décodé');
            @unlink($f . '.pdf');
            @unlink($f . '.png');
            @unlink($f);
        }
        // Toute modification du design invalide le test jusqu'au suivant
        QrCodes::save((int) $q['id'], ['data' => $q['data'], 'design' => ['fg' => '#000000'] + $q['design'], 'logo_asset_id' => $logo], false);
        $q2 = QrCodes::find((int) $q['id']);
        $this->assertFalse($q2['ready']);
        $this->assertSame('draft', $q2['status']);
        QrCodes::verify((int) $q['id']);
        $this->assertTrue(QrCodes::find((int) $q['id'])['ready']);
        $this->assertSame(2, count(QrCodes::versions((int) $q['id'])), 'versions du design');
        $this->assertThrows(fn() => QrAssets::delete($logo), \DomainException::class);
    }

    public function testDynamicQrRedirectsScansAndAccessRules(): void
    {
        $c = Fixtures::customer();
        $camp = QrCampaigns::save(null, ['name' => 'Ramadan', 'customer_id' => $c, 'is_active' => 1, 'campaign_type' => 'marketing']);
        $q = $this->create('url', ['url' => 'https://ho-creative.ma/v1'], [], ['mode' => 'dynamic', 'customer_id' => $c, 'campaign_id' => $camp]);
        $this->assertMatches('/^[A-Za-z0-9]{10}$/', (string) $q['short_code']);
        $this->assertSame(QrSettings::redirectUrl($q['short_code']), $q['payload'], 'le QR encode la redirection');
        $this->assertSame('https://ho-creative.ma/v1', $q['destination']);
        $this->assertTrue($q['ready']);
        $png1 = QrCodes::export($q, 'png')['content'];

        QrCodes::setDestination((int) $q['id'], 'https://ho-creative.ma/v2', 'Nouvelle offre');
        $q2 = QrCodes::find((int) $q['id']);
        $this->assertSame($q['payload'], $q2['payload'], 'image inchangée');
        $this->assertSame($png1, QrCodes::export($q2, 'png')['content'], 'PNG identique octet par octet');
        $this->assertTrue($q2['ready'], 'pas de nouveau test nécessaire');
        $this->assertSame('https://ho-creative.ma/v2', $q2['destination']);
        $this->assertCount(2, QrCodes::redirects((int) $q['id']));

        $r = QrScans::handle((string) $q['short_code']);
        $this->assertSame('redirect', $r['state']);
        $this->assertSame('https://ho-creative.ma/v2', $r['url']);
        QrScans::handle((string) $q['short_code']);
        $_SERVER['HTTP_USER_AGENT'] = 'WhatsApp/2.23.20 A';
        QrScans::handle((string) $q['short_code']);
        $this->assertSame(2, (int) QrCodes::find((int) $q['id'])['scan_count'], 'les robots d\'aperçu ne comptent pas');
        $st = QrScans::stats(['qr_id' => $q['id']], date('Y-m-d', strtotime('-6 days')), date('Y-m-d'));
        $this->assertSame(2, $st['scans']);
        $this->assertSame(1, $st['uniques'], 'même visiteur le même jour');
        $this->assertSame(1, $st['bots']);
        $this->assertSame('mobile', $st['devices'][0]['k']);
        $this->assertSame(7, count($st['series']));
        $this->assertSame(2, QrScans::stats(['campaign_id' => $camp], date('Y-m-d'), date('Y-m-d'))['scans']);
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM qr_code_scans WHERE qr_id = ? AND (visitor_hash IS NULL OR LENGTH(visitor_hash) <> 64)', [$q['id']]));

        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Linux; Android 14) Mobile';
        QrCodes::setActive((int) $q['id'], false);
        $this->assertSame('inactive', QrScans::handle((string) $q['short_code'])['state']);
        QrCodes::setActive((int) $q['id'], true);
        QrCodes::setAccess((int) $q['id'], null, date('Y-m-d H:i', strtotime('-1 hour')), null, false);
        $this->assertSame('expired', QrScans::handle((string) $q['short_code'])['state']);
        QrCodes::setAccess((int) $q['id'], date('Y-m-d H:i', strtotime('+1 day')), null, null, false);
        $this->assertSame('not_started', QrScans::handle((string) $q['short_code'])['state']);
        QrCodes::setAccess((int) $q['id'], null, null, 'secret42', false);
        $this->assertSame('password', QrScans::handle((string) $q['short_code'])['state']);
        $this->assertFalse(QrScans::checkPassword((string) $q['short_code'], 'faux'));
        $this->assertTrue(QrScans::checkPassword((string) $q['short_code'], 'secret42'));
        $this->assertSame('redirect', QrScans::handle((string) $q['short_code'], true)['state']);
        $this->assertSame('not_found', QrScans::handle('abc')['state']);
        $this->assertSame('not_found', QrScans::handle('ZZZZZZZZZZ')['state']);
        // Campagne désactivée : tous ses QR s'arrêtent
        QrCodes::setAccess((int) $q['id'], null, null, null, true);
        QrCampaigns::save($camp, ['name' => 'Ramadan', 'customer_id' => $c, 'is_active' => 0]);
        $this->assertSame('inactive', QrScans::handle((string) $q['short_code'])['state']);
        QrCampaigns::save($camp, ['name' => 'Ramadan', 'customer_id' => $c, 'is_active' => 1, 'default_destination' => 'https://ho-creative.ma/v3']);
        $this->assertSame(1, QrCampaigns::applyDestination($camp));
        $this->assertSame('https://ho-creative.ma/v3', QrScans::handle((string) $q['short_code'])['url']);
        $this->assertCount(1, QrCampaigns::reportRows($camp, date('Y-m-d'), date('Y-m-d')));

        // Limitation de débit
        QrSettings::save(['rate_limit_per_minute' => 5] + QrSettings::all());
        $_SERVER['REMOTE_ADDR'] = '10.250.250.' . random_int(1, 250);
        $states = [];
        for ($i = 0; $i < 7; $i++) {
            $states[] = QrScans::handle((string) $q['short_code'])['state'];
        }
        $this->assertSame('rate_limited', end($states));
        QrSettings::save(['rate_limit_per_minute' => 30] + QrSettings::all());

        // Domaine bloqué, type non web, statique non modifiable
        QrSettings::save(['blocked_domains' => 'interdit.test'] + QrSettings::all());
        $this->assertThrows(fn() => QrCodes::setDestination((int) $q['id'], 'https://www.interdit.test/x'), QrValidationException::class);
        QrSettings::save(['blocked_domains' => ''] + QrSettings::all());
        $this->assertThrows(fn() => QrCodes::save(null, ['qr_type' => 'wifi', 'mode' => 'dynamic', 'data' => ['ssid' => 'a', 'auth' => 'nopass']]), QrValidationException::class);
        $s = $this->create('url', ['url' => 'https://ho-creative.ma/s']);
        $this->assertThrows(fn() => QrCodes::setDestination((int) $s['id'], 'https://ho-creative.ma/t'), \DomainException::class);
        $this->assertThrows(fn() => QrCodes::delete((int) $q['id']), \DomainException::class);
        QrCodes::archive((int) $q['id']);
        $this->assertSame('inactive', QrScans::handle((string) $q['short_code'])['state']);
    }

    public function testBulkGenerationFromCsvWithDuplicatesAndZip(): void
    {
        $lines = ["name;url"];
        for ($i = 1; $i <= 100; $i++) {
            $lines[] = "Article $i;https://ho-creative.ma/p/" . $i . '-' . bin2hex(random_bytes(3));
        }
        $lines[] = 'Doublon;' . explode(';', $lines[5])[1];
        $lines[] = 'Invalide;javascript:void(0)';
        $f = tempnam(sys_get_temp_dir(), 'qrcsv');
        file_put_contents($f, implode("\n", $lines));
        $id = QrBulk::create(['source' => 'csv', 'qr_type' => 'url', 'mode' => 'static', 'name' => 'Catalogue', 'design' => ['module' => 'rounded', 'size_mm' => 25]],
            ['name' => 'catalogue.csv', 'tmp_name' => $f, 'size' => filesize($f), 'error' => UPLOAD_ERR_OK]);
        @unlink($f);
        $b = QrBulk::find($id);
        $this->assertSame(['url' => 'url'], $b['mapping'], 'correspondance automatique');
        $this->assertSame(102, (int) $b['total_rows']);
        $this->assertSame(100, (int) $b['valid_rows']);
        $this->assertSame(1, (int) $b['duplicate_rows']);
        $this->assertSame(1, (int) $b['invalid_rows']);
        $guard = 0;
        do {
            $r = QrBulk::generate($id, 40);
        } while ($r['remaining'] > 0 && ++$guard < 10);
        $this->assertSame(100, $r['generated']);
        $this->assertSame(100, $r['verified'], 'les 100 QR passent le test de lecture');
        $this->assertSame('generated', QrBulk::find($id)['status']);
        $this->assertSame(100, (int) $this->db->fetchColumn("SELECT COUNT(DISTINCT payload) FROM qr_codes WHERE bulk_batch_id = ? AND status = 'ready'", [$id]));
        // Échantillon : contenu exact
        $sample = $this->db->fetch("SELECT r.data_json, q.payload FROM qr_code_bulk_records r JOIN qr_codes q ON q.id = r.qr_id WHERE r.batch_id = ? AND r.row_no = 37", [$id]);
        $this->assertSame(json_decode($sample['data_json'], true)['url'], $sample['payload']);

        $zip = QrBulk::zip($id, ['svg', 'png'], 150, ['preset' => 'sticker_30', 'paper' => 'A4']);
        $z = new \ZipArchive();
        $z->open($zip);
        $names = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $names[] = $z->getNameIndex($i);
        }
        $this->assertSame(100, count(array_filter($names, static fn($n) => str_starts_with($n, 'svg/'))));
        $this->assertSame(100, count(array_filter($names, static fn($n) => str_starts_with($n, 'png/'))));
        $csv = (string) $z->getFromName('rapport-' . QrBulk::find($id)['number'] . '.csv');
        $this->assertSame(103, count(array_filter(explode("\n", trim($csv)))));
        $this->assertContains('Doublon', $csv);
        $sheet = $z->getFromName('planche-' . QrBulk::find($id)['number'] . '.pdf');
        $this->assertSame('%PDF', substr((string) $sheet, 0, 4));
        $png = $z->getFromName(array_values(array_filter($names, static fn($n) => str_starts_with($n, 'png/')))[0]);
        $this->assertNotNull(QrVerify::decode((string) $png)['text']);
        $z->close();
        @unlink($zip);
        // Un lot généré ne se remappe plus
        $this->assertThrows(fn() => QrBulk::saveMapping($id, ['url' => 'name'], null, [], null), \DomainException::class);
    }

    public function testPosSourcesTemplatesSheetsEditorAndProduction(): void
    {
        $c = Fixtures::customer();
        $p = Fixtures::product(['name' => 'Flyer A5 QR', 'selling_price' => 2.5]);
        // Source « produits du POS » : un QR produit par article
        $bid = QrBulk::create(['source' => 'products', 'ids' => (string) $p, 'qr_type' => 'product', 'mode' => 'static'], null);
        $this->assertSame(1, (int) QrBulk::find($bid)['valid_rows']);
        QrBulk::generate($bid, 10);
        $pq = $this->db->fetch('SELECT * FROM qr_codes WHERE bulk_batch_id = ?', [$bid]);
        $this->assertSame($p, (int) $pq['product_id'], 'QR rattaché au produit');
        $this->assertContains('Flyer A5 QR', (string) $pq['payload']);
        $this->assertContains('Prix : 2,50 DH', (string) $pq['payload']);

        // Les 11 modèles système donnent des QR valides
        $tpls = array_values(array_filter(QrTemplates::list(), static fn($t) => (int) $t['is_system'] === 1));
        $this->assertSame(11, count($tpls));
        foreach ($tpls as $t) {
            $q = QrCodes::find(QrCodes::save(null, ['qr_type' => $t['qr_type'], 'mode' => $t['mode'], 'data' => $t['data'], 'design' => $t['design'], 'template_id' => $t['id']]));
            $this->assertTrue($q['ready'], 'modèle ' . $t['code']);
            $this->assertSame([], $q['verify']['errors'], 'modèle ' . $t['code'] . ' sans erreur');
        }
        $qr = $this->create('url', ['url' => 'https://ho-creative.ma/menu'], ['module' => 'dots', 'size_mm' => 30], ['customer_id' => $c]);
        $tid = QrTemplates::saveFromQr((int) $qr['id'], 'Marque client', true);
        $this->assertSame($c, (int) QrTemplates::get($tid)['customer_id']);
        $this->assertThrows(fn() => QrTemplates::delete((int) $tpls[0]['id']), \DomainException::class);

        // Planche : 24 étiquettes 50 × 50 sur A4 (15 par page)
        $sheet = QrSheet::render([['qr_id' => $qr['id'], 'copies' => 24]], ['paper' => 'A4', 'preset' => 'sticker_50', 'gap' => 5]);
        $this->assertSame(15, $sheet['grid']['per_page'], '3 × 5 cases de 50 mm sur A4');
        $this->assertSame(2, $sheet['pages']);
        $this->assertSame(24, $sheet['cells']);

        // Éditeur visuel (papeterie) : élément QR carré, contenu identique
        StationeryTemplates::ensureStarter();
        $did = StationeryDesigns::create(['customer_id' => $c, 'template_id' => (int) $this->db->fetchColumn("SELECT id FROM stationery_templates WHERE code = 'starter_letterhead'")
            ?: (int) $this->db->fetchColumn('SELECT id FROM stationery_templates ORDER BY id LIMIT 1')]);
        $ins = QrIntegration::insertIntoStationery((int) $qr['id'], $did);
        $els = StationeryDesigns::get($did)['layout']['pages'][0]['elements'];
        $el = end($els);
        $this->assertSame('qrcode', $el['type']);
        $this->assertSame($qr['payload'], $el['props']['content']);
        $this->assertSame($el['w'], $el['h'], 'jamais déformé');
        $this->assertSame(30.0, (float) $ins['size_mm']);
        $other = Fixtures::customer();
        $did2 = StationeryDesigns::create(['customer_id' => $other, 'template_id' => (int) $this->db->fetchColumn('SELECT id FROM stationery_templates ORDER BY id LIMIT 1')]);
        $this->assertThrows(fn() => QrIntegration::insertIntoStationery((int) $qr['id'], $did2), \DomainException::class);

        // Produit + client + commande → ordre de production avec les fichiers du QR
        $quote = QuotationService::save(null, ['customer_id' => $c, 'title' => 'Stickers QR', 'items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 200, 'unit_price' => 2.5]]]);
        QuotationService::setStatus($quote, 'accepted');
        $so = QuotationService::toSalesOrder($quote);
        $item = (int) $this->db->fetchColumn('SELECT id FROM sales_order_items WHERE sales_order_id = ?', [$so]);
        QrIntegration::link((int) $qr['id'], ['product_id' => $p, 'sales_order_id' => $so, 'sales_order_item_id' => $item]);
        $l = QrCodes::find((int) $qr['id']);
        $this->assertSame($p, (int) $l['product_id']);
        $this->assertSame($so, (int) $l['sales_order_id']);
        $this->assertSame(1, count(array_filter(QrIntegration::forProduct($p), static fn($r) => (int) $r['id'] === (int) $qr['id'])));
        $this->assertSame(1, count(array_filter(QrIntegration::forCustomer($c), static fn($r) => (int) $r['id'] === (int) $qr['id'])));
        $this->assertThrows(fn() => QrIntegration::link((int) $qr['id'], ['customer_id' => $other, 'sales_order_id' => $so]), QrValidationException::class);
        $res = QrIntegration::sendToProduction((int) $qr['id'], ['quantity' => 200]);
        $this->assertSame((int) $this->db->fetchColumn('SELECT id FROM production_orders WHERE sales_order_id = ?', [$so]), $res['production_order_id']);
        $files = $this->db->fetchAll('SELECT mime_type, stored_name FROM production_files WHERE production_order_id = ? ORDER BY id', [$res['production_order_id']]);
        $this->assertSame(['application/pdf', 'image/svg+xml'], array_column($files, 'mime_type'));
        $this->assertTrue(is_file(BASE_PATH . '/storage/uploads/' . $files[0]['stored_name']));
        $this->assertContains('Contenu vérifié par décodage', (string) $this->db->fetchColumn('SELECT instructions FROM production_orders WHERE id = ?', [$res['production_order_id']]));
        $this->assertThrows(fn() => QrIntegration::sendToProduction((int) $qr['id'], []), \DomainException::class);
        $this->assertThrows(fn() => QrCodes::delete((int) $qr['id']), \DomainException::class);

        // Sans commande : ordre dédié pour le client ; un QR non validé est refusé
        $q3 = $this->create('text', ['text' => 'Lot 2027-A'], [], ['customer_id' => $c]);
        $po = QrIntegration::sendToProduction((int) $q3['id'], ['quantity' => 50]);
        $this->assertSame($c, (int) $this->db->fetchColumn('SELECT customer_id FROM production_orders WHERE id = ?', [$po['production_order_id']]));
        $bad = $this->create('url', ['url' => 'https://ho-creative.ma/x'], ['fg' => '#cccccc'], ['customer_id' => $c]);
        $this->assertThrows(fn() => QrIntegration::sendToProduction((int) $bad['id'], []), \DomainException::class);
    }
}
