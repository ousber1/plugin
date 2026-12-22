<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Settings;
use App\Services\Nfc\NfcCatalog;
use App\Services\Nfc\NfcDesigns;
use App\Services\Nfc\NfcJobs;
use App\Services\Nfc\NfcProgramming;
use App\Services\Nfc\NfcSetup;
use App\Services\Proof\ProofService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * API du pont NFC par HTTP réel : signature, rejeu, HTTPS / local, puis le vrai programme Python
 * (tools/nfc-bridge/bridge.py) en mode DÉMO contre le serveur de test — de bout en bout, sans matériel.
 * Les cartes de démonstration sont vérifiées par relecture mais restent bloquées au contrôle qualité.
 */
final class NfcBridgeHttpTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        NfcSetup::ensure();
        $this->db()->query('DELETE FROM qr_code_rate_limits');
        Settings::set('nfc_allow_demo', true, 'nfc', 'bool');
        Settings::set('nfc_require_https', true, 'nfc', 'bool');
    }

    private function signed(array $reader, string $action, string $body, ?string $nonce = null, ?string $secret = null): Http
    {
        $path = 'api/nfc/bridge/' . $action;
        $t = (string) time();
        $nonce ??= bin2hex(random_bytes(16));
        $h = new Http();
        return $h->raw($path, $body, ['Content-Type' => 'application/json', 'X-NFC-Key' => $reader['key_id'], 'X-NFC-Time' => $t, 'X-NFC-Nonce' => $nonce,
            'X-NFC-Signature' => NfcProgramming::sign($secret ?? $reader['secret'], 'POST', $path, $t, $nonce, $body)]);
    }

    private function readyJob(int $qty): array
    {
        $p = NfcCatalog::product((int) $this->db()->fetchColumn("SELECT id FROM nfc_card_products WHERE code = 'NFC-PVC'"));
        $id = NfcJobs::create(['customer_id' => Fixtures::customer(), 'card_product_id' => $p['id'], 'quantity' => $qty,
            'profile' => ['full_name' => 'Nadia Tazi', 'company' => 'Tazi Conseil', 'contacts' => [['kind' => 'email', 'value' => 'nadia@example.test']]]]);
        $did = NfcDesigns::createForJob($id, (int) $this->db()->fetchColumn("SELECT id FROM nfc_card_templates WHERE code = 'minimal_white'"));
        $sent = NfcDesigns::sendProof($did, false);
        $pr = ProofService::get($sent['proof_id']);
        ProofService::decide($sent['proof_id'], (int) $pr['current_version_id'], 'approved', ['name' => 'Nadia Tazi', 'confirm' => true,
            'statement_shown' => ProofService::statement('fr'), 'method' => 'portal', 'ip' => '203.0.113.9', 'contact' => 'nadia@example.test']);
        foreach (['printing', 'personalization', 'programming'] as $st) {
            NfcJobs::advance($id, $st);
        }
        return NfcJobs::get($id);
    }

    public function testSignedApiRejectsForgedReplayedAndUnsignedRequests(): void
    {
        $r = NfcProgramming::createReader('Poste HTTP');
        $ok = $this->signed($r, 'hello', '{"device_name":"ACR122U","bridge_version":"1.0.0","mode":"pcsc"}');
        $this->assertSame(200, $ok->status, $ok->body);
        $this->assertTrue($ok->data()['ok'] ?? false);
        $this->assertFalse($ok->data()['lock_chips'] ?? true, 'le serveur n\'ordonne jamais de verrouiller');
        $this->assertSame('idle', $this->signed($r, 'next', '{}')->data()['task'] ?? null);
        $nonce = bin2hex(random_bytes(16));
        $this->assertSame(200, $this->signed($r, 'next', '{}', $nonce)->status);
        $replay = $this->signed($r, 'next', '{}', $nonce);
        $this->assertSame(401, $replay->status);
        $this->assertSame('replay', $replay->data()['code'] ?? null);
        $this->assertSame('bad_signature', $this->signed($r, 'next', '{}', null, 'mauvaise-cle')->data()['code'] ?? null);
        $none = (new Http())->raw('api/nfc/bridge/next', '{}', ['Content-Type' => 'application/json']);
        $this->assertSame(401, $none->status);
        $this->assertSame('bad_headers', $none->data()['code'] ?? null);
        // Pas de session ni de CSRF : une session employé ne donne aucun accès à l'API
        $staff = (new Http())->login('t_manager');
        $this->assertSame(401, $staff->post('api/nfc/bridge/next', [], true)->status);
    }

    public function testPythonBridgeInDemoModeProgramsEndToEnd(): void
    {
        $py = trim((string) shell_exec('command -v python3'));
        $this->assertTrue($py !== '', 'python3 requis pour le pont');
        $j = $this->readyJob(2);
        $r = NfcProgramming::createReader('Poste démo HTTP', 'Test', true);
        $ini = tempnam(sys_get_temp_dir(), 'nfcb') . '.ini';
        file_put_contents($ini, "[server]\nurl = " . Http::$base . "\nkey_id = " . $r['key_id'] . "\nsecret = " . $r['secret'] . "\n[reader]\npoll_seconds = 0.2\ntag_timeout = 5\n");
        NfcProgramming::createJob((int) $r['id'], 'program', (int) $j['id']);
        $cmd = escapeshellarg($py) . ' ' . escapeshellarg(BASE_PATH . '/tools/nfc-bridge/bridge.py') . ' --config ' . escapeshellarg($ini) . ' --demo --demo-fail-first --once 2>&1';
        exec($cmd, $out, $code);
        @unlink($ini);
        $log = implode("\n", $out);
        $this->assertSame(0, $code, $log);
        $this->assertContains('MODE DÉMONSTRATION', $log);
        $this->assertTrue(str_contains($log, 'readback_invalid') || str_contains($log, 'readback_mismatch'), 'écriture corrompue détectée par la relecture côté serveur : ' . $log);
        $units = NfcJobs::units((int) $j['id']);
        $this->assertSame(['verified', 'verified'], array_column($units, 'status'), $log);
        $this->assertSame(['1', '1'], array_map('strval', array_column($units, 'is_demo')));
        $this->assertSame(2, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM nfc_programming_logs l JOIN nfc_chip_assignments a ON a.id = l.unit_id
            WHERE a.card_job_id = ? AND l.step = 'verify' AND l.result = 'success' AND l.is_demo = 1", [$j['id']]));
        $this->assertSame('DÉMO — puce NTAG213 simulée (aucun matériel)', $this->db()->fetchColumn('SELECT device_name FROM nfc_readers WHERE id = ?', [$r['id']]));
        // Démo : jamais de contrôle qualité ni de livraison
        NfcJobs::advance((int) $j['id'], 'qc');
        $this->assertThrows(fn() => NfcJobs::advance((int) $j['id'], 'ready'), \DomainException::class);
        // Mode démo coupé : le même pont est refusé
        Settings::set('nfc_allow_demo', false, 'nfc', 'bool');
        $this->assertSame('demo_disabled', $this->signed($r, 'next', '{}')->data()['code'] ?? null);
    }
}
