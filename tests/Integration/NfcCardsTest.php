<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Settings;
use App\Services\Nfc\NfcAnalytics;
use App\Services\Nfc\NfcCatalog;
use App\Services\Nfc\NfcCosting;
use App\Services\Nfc\NfcDesigns;
use App\Services\Nfc\NfcHardwareException;
use App\Services\Nfc\NfcInventory;
use App\Services\Nfc\NfcJobs;
use App\Services\Nfc\NfcNdef;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcProgramming;
use App\Services\Nfc\NfcQuality;
use App\Services\Nfc\NfcSetup;
use App\Services\Proof\ProofService;
use App\Services\Stationery\StationeryDesigns;
use Tests\Fixtures;
use Tests\NtagFixture;
use Tests\TestCase;

/**
 * SMART NFC BUSINESS CARD STUDIO : encodage NDEF, profil hébergé, chiffrage, conception (studio + BAT réel),
 * programmation par un poste authentifié (HMAC, anti-rejeu) avec relecture vérifiée par le serveur, contrôle qualité,
 * stock POS, livraison et blocage de l'ordre de production. Les octets de puce viennent d'une puce simulée (tests).
 */
final class NfcCardsTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        $this->db = Database::instance();
        NfcSetup::ensure();
        Settings::set('nfc_allow_demo', false, 'nfc', 'bool');
        Settings::set('nfc_require_https', true, 'nfc', 'bool');
        Settings::set('nfc_auto_register_uid', true, 'nfc', 'bool');
        Settings::set('nfc_max_attempts', 3, 'nfc', 'int');
        $_SERVER['REMOTE_ADDR'] = '10.8.' . random_int(0, 250) . '.' . random_int(1, 250);
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Linux; Android 14) Chrome/126 Mobile';
    }

    private function product(string $code): array
    {
        return NfcCatalog::product((int) $this->db->fetchColumn('SELECT id FROM nfc_card_products WHERE code = ?', [$code]));
    }

    private function batch(string $model, int $qty, ?int $blankMaterial = null): int
    {
        $mid = (int) $this->db->fetchColumn('SELECT id FROM nfc_chip_models WHERE code = ?', [$model]);
        return NfcInventory::receiveBatch(['chip_model_id' => $mid, 'quantity_received' => $qty, 'form_factor' => $blankMaterial ? 'blank_card' : 'inlay',
            'card_material_id' => $blankMaterial, 'unit_cost' => 2.5]);
    }

    private function job(string $code, int $qty, array $profile = []): array
    {
        $p = $this->product($code);
        $id = NfcJobs::create(['customer_id' => Fixtures::customer(), 'card_product_id' => $p['id'], 'quantity' => $qty, 'deadline' => date('Y-m-d', strtotime('+5 days')),
            'profile' => $profile + ['full_name' => 'Yassine Alaoui', 'job_title' => 'Directeur commercial', 'company' => 'Atlas Print',
                'contacts' => [['kind' => 'mobile', 'value' => '0661234567'], ['kind' => 'email', 'value' => 'yassine@atlas.example'], ['kind' => 'website', 'value' => 'https://atlas.example']],
                'socials' => [['network' => 'linkedin', 'url' => 'https://www.linkedin.com/in/yassine']]]]);
        return NfcJobs::get($id);
    }

    /** Signe une requête comme le pont. */
    private function auth(array $reader, string $path, string $body, ?string $nonce = null, ?int $time = null, bool $https = true): array
    {
        $time ??= time();
        $nonce ??= bin2hex(random_bytes(16));
        $sig = NfcProgramming::sign($reader['secret'], 'POST', $path, (string) $time, $nonce, $body);
        return NfcProgramming::authenticate('POST', $path, ['key' => $reader['key_id'], 'time' => (string) $time, 'nonce' => $nonce, 'signature' => $sig], $body, '203.0.113.7', $https);
    }

    private function reader(): array
    {
        $r = NfcProgramming::createReader('Poste ' . Fixtures::unique('t'), 'Atelier');
        $row = $this->auth($r, 'api/nfc/bridge/hello', '{}');
        NfcProgramming::hello($row, ['device_name' => 'ACS ACR122U PICC Interface 0', 'bridge_version' => '1.0.0', 'mode' => 'pcsc']);
        return $r + ['row' => $this->db->fetch('SELECT * FROM nfc_readers WHERE id = ?', [$r['id']])];
    }

    /** Commande prête à programmer : création, BAT approuvé, étapes jusqu'à la programmation. */
    private function readyToProgram(string $code = 'NFC-PVC', int $qty = 3): array
    {
        $j = $this->job($code, $qty);
        $tpl = (int) $this->db->fetchColumn("SELECT id FROM nfc_card_templates WHERE code = 'classic_blue'");
        $did = NfcDesigns::createForJob((int) $j['id'], $tpl);
        $chk = NfcDesigns::check($did);
        $this->assertSame(0, $chk['errors'], json_encode(array_column($chk['issues'], 'code')) . json_encode($chk['scan']));
        $sent = NfcDesigns::sendProof($did, false);
        $p = ProofService::get($sent['proof_id']);
        ProofService::decide($sent['proof_id'], (int) $p['current_version_id'], 'approved', ['name' => 'Yassine Alaoui', 'confirm' => true,
            'statement_shown' => ProofService::statement('fr'), 'method' => 'portal', 'ip' => '203.0.113.9', 'contact' => '0661234567']);
        $flow = NfcJobs::ROUTES[$j['route']];
        foreach (array_slice($flow, array_search('approval', $flow, true) + 1) as $st) {
            NfcJobs::advance((int) $j['id'], $st);
            if ($st === 'programming') {
                break;
            }
        }
        return NfcJobs::get((int) $j['id']);
    }

    public function testNdefEncodingRoundTripAndChipParsing(): void
    {
        $url = 'https://card.hocreative.shop/p/AbCdEfGh23456789';
        $e = NfcNdef::encodeUri($url);
        $this->assertSame(0x04, $e['prefix']);
        $this->assertSame('03', substr($e['hex'], 0, 2), 'TLV NDEF');
        $this->assertSame('D101', substr($e['hex'], 4, 4), 'en-tête MB/ME/SR, TNF 1');
        $this->assertSame(0, $e['length'] % 4, 'pages complètes');
        $this->assertTrue($e['length'] <= 144, 'tient dans une NTAG213');
        $this->assertSame($url, NfcNdef::decodeUri($e['bytes'])['uri']);
        // Longue URL (en-tête long, TLV sur 3 octets)
        $long = 'https://example.com/' . str_repeat('a', 300);
        $this->assertSame($long, NfcNdef::decodeUri(NfcNdef::encodeUri($long)['bytes'])['uri']);
        $this->assertSame('no_ndef', NfcNdef::decodeUri("\xFE\x00\x00\x00")['error']);
        $this->assertSame('truncated', NfcNdef::decodeUri(substr($e['bytes'], 0, 8))['error']);
        $this->assertSame('ntag215', NfcNdef::parseCc("\xE1\x10\x3E\x00")['model']);
        $this->assertFalse(NfcNdef::parseCc("\xE1\x10\x12\x0F")['writable'], 'accès en écriture refusé');
        $this->assertSame('ntag216', NfcNdef::modelFromVersion(hex2bin('0004040201001303')));
        $this->assertTrue(NfcNdef::staticLocked(hex2bin('8848F000')));
        $this->assertSame(null, NfcNdef::normalizeUid('12345'));
        $this->assertSame('04A1B2C3D4E5F6', NfcNdef::normalizeUid('04:a1:b2:c3:d4:e5:f6'));
    }

    public function testCostingAndProfileValidation(): void
    {
        $p = $this->product('NFC-PVC');
        $c = NfcCosting::compute($p, 100, ['matte_lamination'], false);
        $this->assertSame(100, $c['quantity']);
        $this->assertSame(104, $c['made'], 'gâche 4 %');
        $this->assertMoney($c['total_cost'], array_sum(array_column($c['lines'], 'amount')));
        $this->assertSame(10.0, (float) $c['discount_percent'], 'remise par quantité');
        $this->assertTrue($c['unit_price'] > $c['unit_cost']);
        $this->assertMoney(round($c['total_price'] - $c['total_cost'], 2), $c['gross_profit']);
        $small = NfcCosting::compute($p, 10, [], false);
        $this->assertTrue($small['unit_cost'] > $c['unit_cost'], 'frais fixes répartis sur moins de cartes');

        $cid = Fixtures::customer();
        $id = NfcProfiles::create($cid, ['full_name' => 'Salma Bennani', 'contacts' => [['kind' => 'mobile', 'value' => '06 12 34 56 78']]]);
        $pr = NfcProfiles::get($id);
        $this->assertSame(16, strlen($pr['slug']));
        $this->assertSame(NfcSetup::publicBase() . '/p/' . $pr['slug'], $pr['url']);
        $this->assertSame('+212612345678', $pr['contacts'][0]['value']);
        $this->assertSame('draft', $pr['status']);
        $this->assertThrows(fn() => NfcProfiles::update($id, ['full_name' => 'X', 'contacts' => [['kind' => 'email', 'value' => 'pas-un-email']]]), \DomainException::class);
        $this->assertThrows(fn() => NfcProfiles::update($id, ['full_name' => 'X', 'socials' => [['network' => 'facebook', 'url' => 'javascript:alert(1)']]]), \DomainException::class);
        NfcProfiles::update($id, ['full_name' => 'Salma Bennani', 'job_title' => 'Architecte', 'contacts' => [['kind' => 'email', 'value' => 'salma@example.test']]]);
        $this->assertSame(2, (int) NfcProfiles::get($id)['version']);
        $this->assertCount(2, NfcProfiles::versions($id));
        $vc = NfcProfiles::vcard(NfcProfiles::get($id));
        $this->assertTrue(str_contains($vc, 'BEGIN:VCARD') && str_contains($vc, 'FN:Salma Bennani') && str_contains($vc, 'salma@example.test'));
        NfcProfiles::activate($id);
        NfcAnalytics::record($id, 'visit');
        NfcAnalytics::record($id, 'vcard');
        $s = NfcAnalytics::stats(['profile_id' => $id], date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
        $this->assertSame(1, $s['visits']);
        $this->assertSame(1, $s['vcards']);
        NfcProfiles::suspend($id, 'Impayé');
        $this->assertSame('suspended', NfcProfiles::get($id)['status']);
    }

    public function testDesignCheckProofAndPrintFile(): void
    {
        $j = $this->job('NFC-PVC', 2);
        $this->assertNotNull($j['production_order_id'], 'ordre de production POS créé');
        $tpl = (int) $this->db->fetchColumn("SELECT id FROM nfc_card_templates WHERE code = 'minimal_white'");
        $did = NfcDesigns::createForJob((int) $j['id'], $tpl);
        $this->assertThrows(fn() => NfcDesigns::createForJob((int) $j['id'], $tpl), \DomainException::class);
        $d = NfcDesigns::get($did);
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        $this->assertSame('Yassine Alaoui', $st['layout']['fields']['custom_field_1']['default']);
        $this->assertSame(NfcProfiles::get((int) $j['profile_id'])['url'], $st['layout']['fields']['custom_field_7']['default']);
        $this->assertSame(2, (int) $st['layout']['page']['sides']);
        $this->assertCount(1, $d['zones']);

        // Profil modifié pendant la conception : les champs suivent
        NfcProfiles::update((int) $j['profile_id'], ['full_name' => 'Yassine El Alaoui', 'job_title' => 'Directeur', 'contacts' => [['kind' => 'mobile', 'value' => '0661234567']]]);
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        $this->assertSame('Yassine El Alaoui', $st['layout']['fields']['custom_field_1']['default']);

        $chk = NfcDesigns::check($did);
        $this->assertSame(0, $chk['errors'], json_encode($chk['issues'], JSON_UNESCAPED_UNICODE));
        $this->assertSame('pass', $chk['scan']['status'], 'QR du BAT décodé : ' . json_encode($chk['scan']));
        $this->assertTrue(in_array(NfcProfiles::get((int) $j['profile_id'])['url'], $chk['scan']['decoded'], true));

        // QR modifié pour une autre URL : contrôle bloquant
        $bad = $st['layout'];
        foreach ($bad['pages'][1]['elements'] as &$e) {
            if ($e['type'] === 'qrcode') {
                $e['props']['content'] = 'https://example.com/autre';
            }
        }
        unset($e);
        StationeryDesigns::saveLayout((int) $st['id'], $bad, null);
        $this->assertThrows(fn() => NfcDesigns::sendProof($did, false), \DomainException::class, 'bloquant');
        StationeryDesigns::saveLayout((int) $st['id'], $st['layout'], null);

        // Avant accord : impossible d'imprimer
        NfcJobs::advance((int) $j['id'], 'design');
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'approval'), \DomainException::class);
        $sent = NfcDesigns::sendProof($did, false);
        $j2 = NfcJobs::get((int) $j['id']);
        $this->assertSame('approval', $j2['stage']);
        $this->assertSame((int) $j['production_order_id'], (int) $this->db->fetchColumn('SELECT production_order_id FROM client_proofs WHERE id = ?', [$sent['proof_id']]));
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'printing'), \DomainException::class, 'BAT');
        $p = ProofService::get($sent['proof_id']);
        ProofService::decide($sent['proof_id'], (int) $p['current_version_id'], 'changes_requested', ['name' => 'Yassine', 'comment' => 'Logo plus grand', 'method' => 'portal']);
        $this->assertSame('changes_requested', NfcDesigns::forJob((int) $j['id'])['status']);
        $sent = NfcDesigns::sendProof($did, false, 'Logo agrandi');
        $this->assertSame(2, $sent['design_version']);
        $p = ProofService::get($sent['proof_id']);
        ProofService::decide($sent['proof_id'], (int) $p['current_version_id'], 'approved', ['name' => 'Yassine Alaoui', 'confirm' => true,
            'statement_shown' => ProofService::statement('fr'), 'method' => 'portal', 'ip' => '203.0.113.9', 'contact' => '0661234567']);
        $this->assertSame('approved', NfcDesigns::forJob((int) $j['id'])['status']);
        $this->assertSame(['sent', 'changes_requested', 'sent', 'approved'], array_reverse(array_column(NfcDesigns::approvals($did), 'decision')));
        NfcJobs::advance((int) $j['id'], 'printing');
        $f = $this->db->fetch('SELECT * FROM production_files WHERE production_order_id = ? AND description LIKE ?', [$j['production_order_id'], 'Cartes NFC%']);
        $this->assertNotNull($f, 'PDF d\'impression joint à l\'ordre de production');
        $pdf = (string) file_get_contents(BASE_PATH . '/storage/uploads/' . $f['stored_name']);
        $this->assertTrue(str_starts_with($pdf, '%PDF'));
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM production_files WHERE production_order_id = ? AND description LIKE ?', [$j['production_order_id'], 'Cartes NFC%']));
    }

    public function testBridgeAuthenticationRejectsReplayBadSignatureSkewAndHttp(): void
    {
        $r = NfcProgramming::createReader('Poste auth');
        $body = '{"a":1}';
        $row = $this->auth($r, 'api/nfc/bridge/next', $body, str_repeat('ab', 16));
        $this->assertSame((int) $r['id'], (int) $row['id']);
        $this->assertThrows(fn() => $this->auth($r, 'api/nfc/bridge/next', $body, str_repeat('ab', 16)), NfcHardwareException::class, 'rejou');
        $this->assertThrows(fn() => $this->auth(array_merge($r, ['secret' => 'x']), 'api/nfc/bridge/next', $body), NfcHardwareException::class, 'Signature');
        $this->assertThrows(fn() => $this->auth($r, 'api/nfc/bridge/next', $body, null, time() - 4000), NfcHardwareException::class, 'Horloge');
        $this->assertThrows(fn() => $this->auth($r, 'api/nfc/bridge/next', $body, null, null, false), NfcHardwareException::class, 'HTTPS');
        // Corps modifié après signature
        $t = (string) time();
        $n = bin2hex(random_bytes(16));
        $sig = NfcProgramming::sign($r['secret'], 'POST', 'api/nfc/bridge/report', $t, $n, '{"ok":1}');
        $this->assertThrows(fn() => NfcProgramming::authenticate('POST', 'api/nfc/bridge/report', ['key' => $r['key_id'], 'time' => $t, 'nonce' => $n, 'signature' => $sig],
            '{"ok":2}', '203.0.113.7', true), NfcHardwareException::class);
        NfcProgramming::setReaderStatus((int) $r['id'], false);
        $this->assertThrows(fn() => $this->auth($r, 'api/nfc/bridge/next', $body), NfcHardwareException::class, 'désactivé');
        // Lecteur de démonstration : refusé tant que le mode démo est désactivé
        $this->assertThrows(fn() => NfcProgramming::createReader('Démo', '', true), \DomainException::class);
        // Le secret est chiffré en base
        $this->assertFalse(str_contains((string) $this->db->fetchColumn('SELECT secret_enc FROM nfc_readers WHERE id = ?', [$r['id']]), $r['secret']));
    }

    public function testProgrammingVerificationQcDeliveryAndStock(): void
    {
        $blank = (int) $this->db->fetchColumn("SELECT id FROM nfc_card_materials WHERE code = 'PVC-NFC-BLANK'");
        $batch = $this->batch('NTAG213', 10, $blank);
        $j = $this->readyToProgram('NFC-PVC', 3);
        $prod = $this->product('NFC-PVC');
        $chipMat = (int) $prod['chip_stock_material_id'];
        $cardMat = (int) $prod['card_stock_material_id'];
        $chipStock0 = Fixtures::stock('material', $chipMat);
        $cardStock0 = Fixtures::stock('material', $cardMat);
        $r = $this->reader();
        $this->assertSame('active', $r['row']['status']);
        $this->assertThrows(fn() => NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id'] + 100000), \DomainException::class);
        $pj = NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id']);
        $this->assertThrows(fn() => NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id']), \DomainException::class, 'tâche');

        $task = NfcProgramming::next($r['row']);
        $this->assertSame('program', $task['task']);
        $this->assertSame(1, $task['unit_no']);
        $this->assertFalse($task['lock'], 'jamais de verrouillage');
        $this->assertSame(NfcNdef::encodeUri($task['url'])['hex'], $task['ndef_hex']);

        // 1) Relecture différente : échec, carte non vérifiée
        $uid1 = NtagFixture::uid();
        $res = NfcProgramming::report($r['row'], NtagFixture::report($task, $uid1, 'ntag213', 'https://evil.example/x'));
        $this->assertFalse($res['ok']);
        $this->assertSame('readback_mismatch', $res['code']);
        $this->assertTrue($res['retry']);
        $this->assertSame('pending', $this->db->fetchColumn('SELECT status FROM nfc_chip_assignments WHERE id = ?', [$task['unit_id']]));
        // 2) Mauvais modèle de puce
        $res = NfcProgramming::report($r['row'], NtagFixture::report($task, NtagFixture::uid(), 'ntag215'));
        $this->assertSame('model_mismatch', $res['code']);
        // 3) Puce verrouillée
        $res = NfcProgramming::report($r['row'], NtagFixture::report($task, NtagFixture::uid(), 'ntag213', null, true));
        $this->assertSame('chip_locked', $res['code']);
        // 4) Écriture non confirmée
        $res = NfcProgramming::report($r['row'], NtagFixture::report($task, NtagFixture::uid(), 'ntag213', null, false, false));
        $this->assertSame('write_failed', $res['code']);
        $this->assertFalse($res['retry'], '3 tentatives atteintes');
        // La carte 1 a épuisé ses tentatives : le poste passe à la carte 2 ; remise à zéro par reprogrammation
        $this->db->update('nfc_chip_assignments', ['attempts' => 0], 'id = :id', ['id' => $task['unit_id']]);

        $uids = [];
        for ($i = 0; $i < 3; $i++) {
            $t = NfcProgramming::next($r['row']);
            $this->assertSame('program', $t['task']);
            $uids[$t['unit_no']] = $u = NtagFixture::uid();
            $res = NfcProgramming::report($r['row'], NtagFixture::report($t, $u));
            $this->assertTrue($res['ok'], json_encode($res));
            $this->assertSame('verified', $res['status']);
        }
        $this->assertSame('idle', NfcProgramming::next($r['row'])['task']);
        $this->assertSame('completed', $this->db->fetchColumn('SELECT status FROM nfc_programming_jobs WHERE id = ?', [$pj]));
        $c = NfcJobs::counts((int) $j['id']);
        $this->assertSame(3, $c['verified']);
        // Puces enregistrées automatiquement dans le lot, sorties du stock une fois chacune
        $this->assertSame(3, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ? AND status = 'verified' AND stock_consumed_at IS NOT NULL", [$batch]));
        // Lot de cartes vierges : la puce EST la carte → une seule sortie, sur la matière « carte vierge »
        $this->assertMoney($chipStock0, Fixtures::stock('material', $chipMat), 'inlay NTAG213 non touché');
        $this->assertMoney($cardStock0 - 3, Fixtures::stock('material', $cardMat), 'carte NFC vierge sortie une fois par carte (parcours A)');
        $this->assertSame(3, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM nfc_ndef_records n JOIN nfc_chip_assignments a ON a.id = n.unit_id WHERE a.card_job_id = ? AND n.verified = 1', [$j['id']]));
        // Une puce déjà liée ne peut pas servir à une autre carte
        $j2 = $this->readyToProgram('NFC-PVC', 1);
        NfcProgramming::createJob((int) $r['id'], 'program', (int) $j2['id']);
        $t = NfcProgramming::next($r['row']);
        $this->assertSame('chip_in_use', NfcProgramming::report($r['row'], NtagFixture::report($t, $uids[1]))['code']);
        NfcProgramming::cancelJob((int) $this->db->fetchColumn("SELECT id FROM nfc_programming_jobs WHERE reader_id = ? AND status = 'open'", [$r['id']]));

        // Revérification (mode verify) : relecture seule
        NfcProgramming::createJob((int) $r['id'], 'verify', (int) $j['id']);
        for ($i = 0; $i < 3; $i++) {
            $t = NfcProgramming::next($r['row']);
            $this->assertSame('verify', $t['task']);
            $this->assertSame($uids[$t['unit_no']], $t['expected_uid']);
            $this->assertTrue(NfcProgramming::report($r['row'], NtagFixture::report($t, $uids[$t['unit_no']]))['ok']);
        }
        $this->assertSame('idle', NfcProgramming::next($r['row'])['task']);

        // Contrôle qualité
        NfcJobs::advance((int) $j['id'], 'qc');
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'ready'), \DomainException::class);
        $this->assertThrows(fn() => \App\Services\ProductionService::setStatus((int) $j['production_order_id'], 'ready'), \DomainException::class, 'NFC');
        $ids = array_map('intval', array_column(NfcJobs::units((int) $j['id']), 'id'));
        $res = NfcQuality::passUnits((int) $j['id'], $ids, true);
        $this->assertSame(0, $res['passed'], 'test téléphone et scan QR manquants');
        $this->assertTrue(in_array('nfc_tap', $res['blocked'][1], true));
        $this->assertThrows(fn() => NfcQuality::record((int) $j['id'], null, 'ndef_verify', true), \DomainException::class);
        NfcQuality::record((int) $j['id'], $ids[0], 'nfc_tap', true, 'Pixel 8 : profil ouvert');
        NfcQuality::record((int) $j['id'], null, 'qr_scan', true, 'iPhone 15 : profil ouvert');
        NfcQuality::record((int) $j['id'], $ids[2], 'physical', false, 'Rayure au recto');
        $this->assertSame('qc_failed', $this->db->fetchColumn('SELECT status FROM nfc_chip_assignments WHERE id = ?', [$ids[2]]));
        $res = NfcQuality::passUnits((int) $j['id'], $ids, false);
        $this->assertSame(2, $res['passed']);
        $this->assertTrue(isset($res['blocked'][3]));
        // Carte rayée : remplacée (nouvelle carte à programmer)
        $new = NfcJobs::markDefective($ids[2], 'Rayure au recto');
        $this->assertSame('defective', $this->db->fetchColumn('SELECT status FROM nfc_chip_assignments WHERE id = ?', [$ids[2]]));
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'ready'), \DomainException::class);
        NfcJobs::advance((int) $j['id'], 'programming', 'Reprise carte 3');
        NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id']);
        $t = NfcProgramming::next($r['row']);
        $this->assertSame($new, $t['unit_id']);
        $this->assertTrue(NfcProgramming::report($r['row'], NtagFixture::report($t, NtagFixture::uid()))['ok']);
        NfcJobs::advance((int) $j['id'], 'qc');
        $this->assertSame(1, NfcQuality::passUnits((int) $j['id'], [$new], true)['passed']);
        NfcJobs::advance((int) $j['id'], 'ready');
        $rid = NfcJobs::deliver((int) $j['id'], ['method' => 'pickup', 'recipient' => 'Yassine', 'delivery_note' => 1, 'activate' => 1]);
        $this->assertTrue($rid > 0);
        $j = NfcJobs::get((int) $j['id']);
        $this->assertSame('completed', $j['status']);
        $this->assertSame('completed', $j['po_status']);
        $this->assertSame('active', $j['profile_status']);
        $this->assertNotNull($this->db->fetchColumn('SELECT delivery_id FROM nfc_card_delivery_records WHERE id = ?', [$rid]));
        $this->assertSame(3, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM nfc_chip_assignments WHERE card_job_id = ? AND status = 'delivered'", [$j['id']]));
        // Journal : chaque échec et chaque succès sont tracés
        $this->assertTrue((int) $this->db->fetchColumn("SELECT COUNT(*) FROM nfc_programming_logs WHERE programming_job_id = ? AND result = 'failure'", [$pj]) >= 4);
        // Révocation du profil : toutes les cartes livrées sont révoquées
        NfcProfiles::revoke((int) $j['profile_id'], 'Départ du salarié');
        $this->assertSame(0, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM nfc_chip_assignments WHERE card_job_id = ? AND status = 'delivered'", [$j['id']]));
    }

    public function testDemoReaderUnitsCanNeverPassQc(): void
    {
        Settings::set('nfc_allow_demo', true, 'nfc', 'bool');
        $j = $this->readyToProgram('NFC-PVC', 1);
        $prod = $this->product('NFC-PVC');
        $stock0 = Fixtures::stock('material', (int) $prod['chip_stock_material_id']);
        $r = NfcProgramming::createReader('Démo atelier', '', true);
        $row = $this->auth($r, 'api/nfc/bridge/hello', '{}');
        $this->assertThrows(fn() => NfcProgramming::hello($row, ['mode' => 'pcsc']), NfcHardwareException::class);
        NfcProgramming::hello($row, ['mode' => 'demo', 'device_name' => 'DEMO', 'bridge_version' => '1.0.0']);
        $row = $this->db->fetch('SELECT * FROM nfc_readers WHERE id = ?', [$r['id']]);
        NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id']);
        $t = NfcProgramming::next($row);
        $res = NfcProgramming::report($row, NtagFixture::report($t, NtagFixture::uid()));
        $this->assertTrue($res['ok'] && $res['demo']);
        $this->assertMoney($stock0, Fixtures::stock('material', (int) $prod['chip_stock_material_id']), 'stock jamais touché en démo');
        NfcJobs::advance((int) $j['id'], 'qc');
        NfcQuality::record((int) $j['id'], null, 'nfc_tap', true, 'x');
        NfcQuality::record((int) $j['id'], null, 'qr_scan', true, 'x');
        $res = NfcQuality::passUnits((int) $j['id'], array_column(NfcJobs::units((int) $j['id']), 'id'), true);
        $this->assertSame(0, $res['passed']);
        $this->assertSame(['demo'], $res['blocked'][1]);
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'ready'), \DomainException::class);
        // Mode démo désactivé : le poste est refusé
        Settings::set('nfc_allow_demo', false, 'nfc', 'bool');
        $this->assertThrows(fn() => $this->auth($r, 'api/nfc/bridge/next', '{}'), NfcHardwareException::class, 'démonstration');
    }

    public function testCustomRouteConsumesMaterialAndRegistersUidsByBatch(): void
    {
        $batch = $this->batch('NTAG215', 4);
        $j = $this->job('NFC-WOOD', 2);
        $this->assertSame('custom', $j['route']);
        $prod = $this->product('NFC-WOOD');
        $wood0 = Fixtures::stock('material', (int) $prod['card_stock_material_id']);
        NfcJobs::recordAssembly((int) $j['id'], ['stage' => 'material_prep', 'qty_done' => 2, 'waste_qty' => 1, 'minutes' => 12]);
        $this->assertMoney($wood0 - 3, Fixtures::stock('material', (int) $prod['card_stock_material_id']));
        // Enregistrement des UID d'un lot par le lecteur
        $r = $this->reader();
        NfcProgramming::createJob((int) $r['id'], 'register', null, $batch);
        $t = NfcProgramming::next($r['row']);
        $this->assertSame('register', $t['task']);
        $u = NtagFixture::uid();
        $this->assertTrue(NfcProgramming::report($r['row'], NtagFixture::report($t, $u, 'ntag215'))['ok']);
        $this->assertSame('duplicate', NfcProgramming::report($r['row'], NtagFixture::report($t, $u, 'ntag215'))['code']);
        $this->assertSame('model_mismatch', NfcProgramming::report($r['row'], NtagFixture::report($t, NtagFixture::uid(), 'ntag213'))['code']);
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ?', [$batch]));
        $res = NfcInventory::registerUids($batch, "04AABBCCDDEE01\n04AABBCCDDEE01\nzz\n" . $u);
        $this->assertSame(1, $res['added']);
        $this->assertCount(1, $res['duplicates'], 'UID déjà en base (les doublons de la saisie sont fusionnés)');
        $this->assertCount(1, $res['invalid']);
        $this->assertThrows(fn() => NfcInventory::registerUids($batch, "04AABBCCDDEE02\n04AABBCCDDEE03\n04AABBCCDDEE04"), \DomainException::class);
    }
}
