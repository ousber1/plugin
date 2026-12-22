<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Services\Ai\AiCrypto;

/**
 * Station de programmation : postes (lecteurs) authentifiés, tâches de programmation, et rapports du pont local.
 *
 * Le serveur PHP n'accède jamais au matériel USB. Le pont NFC (tools/nfc-bridge) tourne sur le poste, parle au
 * lecteur PC/SC et signe chaque requête (HMAC-SHA256, horodatage, nonce à usage unique).
 * Le serveur ne croit pas le pont sur parole : il refait lui-même la détection du modèle (GET_VERSION / CC),
 * le contrôle des verrous et le décodage NDEF des octets relus, et compare l'URL octet par octet.
 * Une carte n'est « vérifiée » que si la relecture réelle correspond exactement. Aucune puce n'est verrouillée.
 */
final class NfcProgramming
{
    public const PROTOCOL = 'v1';

    private static function db(): Database
    {
        return Database::instance();
    }

    /* ================================================================== Postes */

    public static function readers(): array
    {
        return self::db()->fetchAll('SELECT r.id, r.name, r.location, r.key_id, r.is_demo, r.status, r.device_name, r.bridge_version, r.last_seen_at, r.last_ip, r.created_at,
                (SELECT COUNT(*) FROM nfc_programming_logs l WHERE l.reader_id = r.id AND l.result = \'success\' AND l.step = \'verify\') AS verified,
                (SELECT COUNT(*) FROM nfc_programming_logs l WHERE l.reader_id = r.id AND l.result = \'failure\') AS failures
            FROM nfc_readers r ORDER BY r.status = \'disabled\', r.name');
    }

    public static function reader(int $id): array
    {
        return self::db()->fetch('SELECT * FROM nfc_readers WHERE id = ?', [$id]) ?? throw new \DomainException(t('nfc.err.not_found'));
    }

    /** Nouveau poste : la clé secrète n'est affichée qu'une fois (stockée chiffrée). */
    public static function createReader(string $name, string $location = '', bool $demo = false): array
    {
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') {
            throw new \DomainException(t('nfc.err.name_required'));
        }
        if ($demo && !Settings::get('nfc_allow_demo', false)) {
            throw new \DomainException(t('nfc.err.demo_disabled'));
        }
        $key = bin2hex(random_bytes(8));
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $id = (int) self::db()->insert('nfc_readers', ['name' => $name, 'location' => mb_substr(trim($location), 0, 120) ?: null, 'key_id' => $key,
            'secret_enc' => AiCrypto::encrypt($secret), 'is_demo' => $demo ? 1 : 0, 'status' => 'pending', 'created_by' => Auth::id()]);
        AuditLog::log('create', 'nfc', 'nfc_reader', $id, 'Poste NFC ' . $name . ($demo ? ' (DÉMO)' : ''));
        return ['id' => $id, 'key_id' => $key, 'secret' => $secret];
    }

    public static function regenerate(int $id): array
    {
        $r = self::reader($id);
        $secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        self::db()->update('nfc_readers', ['secret_enc' => AiCrypto::encrypt($secret), 'status' => 'pending'], 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'nfc', 'nfc_reader', $id, 'Poste NFC ' . $r['name'] . ' : nouvelle clé');
        return ['id' => $id, 'key_id' => $r['key_id'], 'secret' => $secret];
    }

    public static function setReaderStatus(int $id, bool $enabled): void
    {
        $r = self::reader($id);
        self::db()->update('nfc_readers', ['status' => $enabled ? ($r['last_seen_at'] ? 'active' : 'pending') : 'disabled'], 'id = :id', ['id' => $id]);
        if (!$enabled) {
            self::db()->query("UPDATE nfc_programming_jobs SET status = 'cancelled' WHERE reader_id = ? AND status = 'open'", [$id]);
        }
        AuditLog::log('status', 'nfc', 'nfc_reader', $id, 'Poste NFC ' . $r['name'] . ($enabled ? ' activé' : ' désactivé'));
    }

    /* ================================================================== Authentification du pont */

    public static function canonical(string $method, string $path, string $time, string $nonce, string $body): string
    {
        return self::PROTOCOL . "\n" . strtoupper($method) . "\n" . '/' . ltrim($path, '/') . "\n" . $time . "\n" . $nonce . "\n" . hash('sha256', $body);
    }

    public static function sign(string $secret, string $method, string $path, string $time, string $nonce, string $body): string
    {
        return hash_hmac('sha256', self::canonical($method, $path, $time, $nonce, $body), $secret);
    }

    /**
     * Vérifie une requête du pont. $h : en-têtes X-NFC-Key / X-NFC-Time / X-NFC-Nonce / X-NFC-Signature.
     * @throws NfcHardwareException
     */
    public static function authenticate(string $method, string $path, array $h, string $body, string $ip, bool $https): array
    {
        $loopback = in_array($ip, ['127.0.0.1', '::1'], true);
        if (Settings::get('nfc_require_https', true) && !$https && !$loopback) {
            throw new NfcHardwareException('https_required', 'HTTPS obligatoire');
        }
        $key = (string) ($h['key'] ?? '');
        $time = (string) ($h['time'] ?? '');
        $nonce = strtolower((string) ($h['nonce'] ?? ''));
        $sig = strtolower((string) ($h['signature'] ?? ''));
        if (!preg_match('/^[0-9a-f]{16}$/', $key) || !ctype_digit($time) || !preg_match('/^[0-9a-f]{32}$/', $nonce) || !preg_match('/^[0-9a-f]{64}$/', $sig)) {
            throw new NfcHardwareException('bad_headers', 'En-têtes d\'authentification invalides');
        }
        $r = self::db()->fetch('SELECT * FROM nfc_readers WHERE key_id = ?', [$key]);
        if (!$r || $r['status'] === 'disabled') {
            throw new NfcHardwareException('unknown_reader', 'Poste inconnu ou désactivé');
        }
        $window = max(30, (int) Settings::get('nfc_signature_window', 300));
        if (abs(time() - (int) $time) > $window) {
            throw new NfcHardwareException('clock_skew', 'Horloge du poste décalée (fenêtre ' . $window . ' s)');
        }
        $secret = AiCrypto::decrypt($r['secret_enc']);
        if (!$secret || !hash_equals(self::sign($secret, $method, $path, $time, $nonce, $body), $sig)) {
            self::hw((int) $r['id'], 'auth_failed', null, $ip, 'Signature invalide');
            throw new NfcHardwareException('bad_signature', 'Signature invalide');
        }
        try {
            self::hw((int) $r['id'], 'request', $nonce, $ip, strtoupper($method) . ' ' . $path);
        } catch (\PDOException) {
            throw new NfcHardwareException('replay', 'Requête rejouée (nonce déjà utilisé)');
        }
        if ((int) $r['is_demo'] && !Settings::get('nfc_allow_demo', false)) {
            throw new NfcHardwareException('demo_disabled', 'Lecteur de démonstration refusé (mode démo désactivé)');
        }
        self::db()->update('nfc_readers', ['last_seen_at' => date('Y-m-d H:i:s'), 'last_ip' => mb_substr($ip, 0, 45)], 'id = :id', ['id' => $r['id']]);
        if (random_int(1, 200) === 1) {
            self::db()->query('DELETE FROM nfc_hardware_logs WHERE event = \'request\' AND created_at < NOW() - INTERVAL 30 DAY');
        }
        return $r;
    }

    public static function hw(?int $readerId, string $event, ?string $nonce, string $ip, string $details): void
    {
        self::db()->insert('nfc_hardware_logs', ['reader_id' => $readerId, 'event' => mb_substr($event, 0, 40), 'nonce' => $nonce, 'ip' => mb_substr($ip, 0, 45),
            'details' => mb_substr($details, 0, 1000)]);
    }

    /** Premier contact du pont : nom du lecteur PC/SC et version ; le poste devient actif. */
    public static function hello(array $r, array $in): array
    {
        $dev = mb_substr(trim((string) ($in['device_name'] ?? '')), 0, 190);
        $ver = mb_substr(trim((string) ($in['bridge_version'] ?? '')), 0, 20);
        $mode = (string) ($in['mode'] ?? 'pcsc');
        if ($mode === 'demo' && !(int) $r['is_demo']) {
            // Un pont en mode démo ne peut pas se présenter avec la clé d'un poste de production
            throw new NfcHardwareException('demo_on_production_reader', 'Le pont est en mode DÉMO mais ce poste est un poste de production');
        }
        if ($mode !== 'demo' && (int) $r['is_demo']) {
            throw new NfcHardwareException('production_on_demo_reader', 'Ce poste est déclaré DÉMO : utilisez le mode démo du pont');
        }
        self::db()->update('nfc_readers', ['device_name' => $dev ?: null, 'bridge_version' => $ver ?: null, 'status' => 'active'], 'id = :id', ['id' => $r['id']]);
        self::hw((int) $r['id'], 'hello', null, (string) ($in['_ip'] ?? ''), 'Pont ' . $ver . ' — ' . ($dev ?: 'lecteur ?') . ' (' . $mode . ')');
        return ['ok' => true, 'reader' => ['id' => (int) $r['id'], 'name' => $r['name'], 'demo' => (bool) (int) $r['is_demo']], 'server_time' => time(),
            'protocol' => self::PROTOCOL, 'max_attempts' => self::maxAttempts(), 'public_base' => NfcSetup::publicBase(), 'lock_chips' => false];
    }

    private static function maxAttempts(): int
    {
        return max(1, min(10, (int) Settings::get('nfc_max_attempts', 3)));
    }

    /* ================================================================== Tâches */

    public static function jobs(array $f = [], int $limit = 100): array
    {
        $w = ['1=1'];
        $a = [];
        if (!empty($f['card_job_id'])) {
            $w[] = 'p.card_job_id = ?';
            $a[] = (int) $f['card_job_id'];
        }
        if (!empty($f['status'])) {
            $w[] = 'p.status = ?';
            $a[] = (string) $f['status'];
        }
        return self::db()->fetchAll('SELECT p.*, r.name AS reader_name, r.is_demo, j.number AS job_number, b.number AS batch_number, u.full_name
            FROM nfc_programming_jobs p JOIN nfc_readers r ON r.id = p.reader_id LEFT JOIN nfc_card_production_jobs j ON j.id = p.card_job_id
            LEFT JOIN nfc_chip_batches b ON b.id = p.register_batch_id LEFT JOIN users u ON u.id = p.created_by WHERE ' . implode(' AND ', $w) . ' ORDER BY p.id DESC LIMIT ' . max(1, $limit), $a);
    }

    /**
     * Lance une tâche sur un poste : programmer (cartes en attente), revérifier (cartes écrites), ou enregistrer des UID (lot).
     * Une seule tâche ouverte par poste.
     */
    public static function createJob(int $readerId, string $mode, ?int $cardJobId, ?int $batchId = null): int
    {
        $r = self::reader($readerId);
        if ($r['status'] === 'disabled') {
            throw new \DomainException(t('nfc.err.reader_disabled'));
        }
        if ((int) $r['is_demo'] && !Settings::get('nfc_allow_demo', false)) {
            throw new \DomainException(t('nfc.err.demo_disabled'));
        }
        if (!in_array($mode, ['program', 'verify', 'register'], true)) {
            throw new \DomainException(t('nfc.err.invalid'));
        }
        $db = self::db();
        if ($db->fetchColumn("SELECT id FROM nfc_programming_jobs WHERE reader_id = ? AND status = 'open'", [$readerId])) {
            throw new \DomainException(t('nfc.err.reader_busy'));
        }
        $total = 0;
        if ($mode === 'register') {
            $b = NfcInventory::batch((int) $batchId);
            if ((int) $r['is_demo']) {
                throw new \DomainException(t('nfc.err.demo_register'));
            }
            $total = max(0, (int) $b['quantity_received'] - (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ?', [$b['id']]));
            $cardJobId = null;
        } else {
            $j = NfcJobs::get((int) $cardJobId);
            if ($j['status'] !== 'open') {
                throw new \DomainException(t('nfc.err.job_closed'));
            }
            if ($mode === 'program' && $j['stage'] !== 'programming') {
                throw new \DomainException(t('nfc.err.not_programming_stage'));
            }
            $total = (int) $db->fetchColumn($mode === 'program'
                ? "SELECT COUNT(*) FROM nfc_chip_assignments WHERE card_job_id = ? AND status = 'pending'"
                : "SELECT COUNT(*) FROM nfc_chip_assignments WHERE card_job_id = ? AND status IN ('programmed','verified','qc_failed')", [$cardJobId]);
            if ($total === 0) {
                throw new \DomainException(t('nfc.err.nothing_to_program'));
            }
            $batchId = null;
        }
        $id = (int) $db->insert('nfc_programming_jobs', ['card_job_id' => $cardJobId, 'reader_id' => $readerId, 'mode' => $mode, 'register_batch_id' => $batchId,
            'status' => 'open', 'total' => $total, 'created_by' => Auth::id()]);
        AuditLog::log('create', 'nfc', 'nfc_programming_job', $id, 'Tâche ' . $mode . ' sur le poste ' . $r['name']);
        return $id;
    }

    public static function cancelJob(int $id): void
    {
        self::db()->query("UPDATE nfc_programming_jobs SET status = 'cancelled', completed_at = NOW() WHERE id = ? AND status = 'open'", [$id]);
    }

    private static function unitTask(array $p, array $u, ?string $uid = null): array
    {
        $enc = NfcNdef::encodeUri((string) $u['url']);
        $model = self::db()->fetch('SELECT m.code, m.ic_type, m.user_memory_bytes FROM nfc_card_production_jobs j JOIN nfc_card_products cp ON cp.id = j.card_product_id
            JOIN nfc_chip_models m ON m.id = cp.chip_model_id WHERE j.id = ?', [$p['card_job_id']]);
        return ['task' => $p['mode'], 'programming_job_id' => (int) $p['id'], 'unit_id' => (int) $u['id'], 'unit_no' => (int) $u['unit_no'], 'url' => $u['url'],
            'ndef_hex' => $enc['hex'], 'ndef_length' => $enc['length'], 'ndef_sha256' => $enc['sha256'], 'start_page' => 4,
            'expected_model' => $model['ic_type'], 'expected_uid' => $uid, 'attempt' => (int) $u['attempts'] + 1, 'max_attempts' => self::maxAttempts(), 'lock' => false,
            'progress' => ['done' => (int) $p['done_count'], 'failed' => (int) $p['failed_count'], 'total' => (int) $p['total']]];
    }

    /** Prochaine opération du poste (ou « idle »). */
    public static function next(array $r): array
    {
        $db = self::db();
        $p = $db->fetch("SELECT * FROM nfc_programming_jobs WHERE reader_id = ? AND status = 'open' ORDER BY id LIMIT 1", [$r['id']]);
        if (!$p) {
            return ['task' => 'idle'];
        }
        $max = self::maxAttempts();
        if ($p['mode'] === 'register') {
            $b = NfcInventory::batch((int) $p['register_batch_id']);
            $left = (int) $b['quantity_received'] - (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ?', [$b['id']]);
            if ($left <= 0) {
                self::complete((int) $p['id']);
                return ['task' => 'idle', 'completed' => (int) $p['id']];
            }
            $model = $db->fetchColumn('SELECT ic_type FROM nfc_chip_models WHERE id = ?', [$b['chip_model_id']]);
            return ['task' => 'register', 'programming_job_id' => (int) $p['id'], 'batch' => $b['number'], 'expected_model' => $model, 'remaining' => $left,
                'progress' => ['done' => (int) $p['done_count'], 'failed' => (int) $p['failed_count'], 'total' => (int) $p['total']]];
        }
        $states = $p['mode'] === 'program' ? "('pending')" : "('programmed','verified','qc_failed')";
        $sql = "SELECT a.*, ch.uid FROM nfc_chip_assignments a LEFT JOIN nfc_chips ch ON ch.id = a.chip_id WHERE a.card_job_id = ? AND a.status IN $states";
        $u = $p['current_unit_id'] ? $db->fetch($sql . ' AND a.id = ? AND a.attempts < ?', [$p['card_job_id'], $p['current_unit_id'], $max]) : null;
        if ($p['mode'] === 'verify' && $u && (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_programming_logs WHERE programming_job_id = ? AND unit_id = ? AND step = \'verify\'', [$p['id'], $u['id']])) {
            $u = null;
        }
        if (!$u) {
            $u = $db->fetch($sql . ' AND a.attempts < ?' . ($p['mode'] === 'verify'
                    ? ' AND NOT EXISTS (SELECT 1 FROM nfc_programming_logs l WHERE l.programming_job_id = ' . (int) $p['id'] . ' AND l.unit_id = a.id AND l.step = \'verify\')' : '')
                . ' ORDER BY a.unit_no LIMIT 1', [$p['card_job_id'], $max]);
        }
        if (!$u) {
            self::complete((int) $p['id']);
            return ['task' => 'idle', 'completed' => (int) $p['id']];
        }
        $db->update('nfc_programming_jobs', ['current_unit_id' => $u['id']], 'id = :id', ['id' => $p['id']]);
        return self::unitTask($p, $u, $u['uid'] ?? null);
    }

    private static function complete(int $id): void
    {
        self::db()->query("UPDATE nfc_programming_jobs SET status = 'completed', completed_at = NOW(), current_unit_id = NULL WHERE id = ? AND status = 'open'", [$id]);
    }

    /* ================================================================== Rapports du pont */

    private static function logStep(array $ctx, string $step, bool $ok, ?string $code = null, string $msg = '', ?string $readback = null): int
    {
        return (int) self::db()->insert('nfc_programming_logs', ['programming_job_id' => $ctx['pj'] ?? null, 'unit_id' => $ctx['unit'] ?? null, 'reader_id' => $ctx['reader'],
            'chip_id' => $ctx['chip'] ?? null, 'uid' => $ctx['uid'] ?? null, 'detected_model' => $ctx['model'] ?? null, 'step' => $step, 'result' => $ok ? 'success' : 'failure',
            'error_code' => $code ? mb_substr($code, 0, 40) : null, 'message' => mb_substr($msg, 0, 500) ?: null, 'expected_url' => isset($ctx['url']) ? mb_substr($ctx['url'], 0, 255) : null,
            'readback_url' => $readback !== null ? mb_substr($readback, 0, 255) : null, 'attempt_no' => (int) ($ctx['attempt'] ?? 1), 'duration_ms' => $ctx['ms'] ?? null,
            'is_demo' => (int) ($ctx['demo'] ?? 0)]);
    }

    /** Détection du modèle : GET_VERSION si fourni (le plus fiable), sinon le conteneur de capacité. */
    private static function detect(array $in): array
    {
        $cc = NfcNdef::bin($in['cc_hex'] ?? null);
        $ver = NfcNdef::bin($in['version_hex'] ?? null);
        $lock = NfcNdef::bin($in['lock_hex'] ?? null);
        $ccInfo = $cc !== null ? NfcNdef::parseCc($cc) : ['model' => null, 'data_bytes' => 0, 'writable' => false, 'ndef' => false];
        $model = $ver !== null ? NfcNdef::modelFromVersion($ver) : null;
        $model ??= $ccInfo['model'];
        return ['model' => $model, 'cc' => $ccInfo, 'locked' => $lock !== null && NfcNdef::staticLocked($lock), 'cc_raw' => $cc !== null];
    }

    /**
     * Rapport d'une opération. Champs : programming_job_id, unit_id, task, uid, version_hex, cc_hex, lock_hex,
     * write_ok, readback_hex, error {code, message}, duration_ms.
     * Renvoie ['ok' => bool, 'status' => …, 'code' => …, 'message' => …, 'retry' => bool].
     */
    public static function report(array $r, array $in): array
    {
        $db = self::db();
        $p = $db->fetch("SELECT * FROM nfc_programming_jobs WHERE id = ? AND reader_id = ? AND status = 'open'", [(int) ($in['programming_job_id'] ?? 0), $r['id']]);
        if (!$p) {
            throw new NfcHardwareException('no_task', 'Aucune tâche ouverte correspondante pour ce poste');
        }
        $demo = (bool) (int) $r['is_demo'];
        $uid = NfcNdef::normalizeUid((string) ($in['uid'] ?? ''));
        $ctx = ['pj' => (int) $p['id'], 'reader' => (int) $r['id'], 'uid' => $uid, 'demo' => $demo ? 1 : 0, 'ms' => isset($in['duration_ms']) ? max(0, min(600000, (int) $in['duration_ms'])) : null];
        if ($p['mode'] === 'register') {
            return self::reportRegister($p, $in, $ctx);
        }
        $u = $db->fetch('SELECT * FROM nfc_chip_assignments WHERE id = ? AND card_job_id = ?', [(int) ($in['unit_id'] ?? 0), $p['card_job_id']]);
        if (!$u) {
            throw new NfcHardwareException('unit_mismatch', 'Carte inconnue pour cette tâche');
        }
        $ctx += ['unit' => (int) $u['id'], 'url' => $u['url'], 'attempt' => (int) $u['attempts'] + 1];
        $expected = $db->fetch('SELECT m.id, m.ic_type, m.user_memory_bytes FROM nfc_card_production_jobs j JOIN nfc_card_products cp ON cp.id = j.card_product_id
            JOIN nfc_chip_models m ON m.id = cp.chip_model_id WHERE j.id = ?', [$p['card_job_id']]);
        $fail = function (string $code, string $msg, ?string $readback = null, ?int $chipId = null) use ($p, $u, &$ctx, $db): array {
            $ctx['chip'] = $chipId;
            $step = in_array($code, ['readback_mismatch', 'readback_invalid', 'uid_changed'], true) ? 'readback' : (in_array($code, ['write_failed'], true) ? 'write' : 'detect');
            if ($p['mode'] === 'verify') {
                $step = 'verify';
            }
            $this_ = self::logStep($ctx, $step, false, $code, $msg, $readback);
            $db->query('UPDATE nfc_chip_assignments SET attempts = attempts + 1 WHERE id = ?', [$u['id']]);
            $db->query('UPDATE nfc_programming_jobs SET failed_count = failed_count + 1 WHERE id = ?', [$p['id']]);
            $max = self::maxAttempts();
            // Même puce en échec répété : déclarée défectueuse (jamais verrouillée)
            if ($chipId && in_array($code, ['write_failed', 'readback_mismatch', 'readback_invalid'], true)
                && (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_programming_logs WHERE chip_id = ? AND result = 'failure'", [$chipId]) >= $max) {
                $c = $db->fetch('SELECT * FROM nfc_chips WHERE id = ?', [$chipId]);
                if ($c && !in_array($c['status'], ['defective'], true)) {
                    if ((int) ($u['chip_id'] ?? 0) === $chipId) {
                        $db->update('nfc_chip_assignments', ['chip_id' => null], 'id = :id', ['id' => $u['id']]);
                    }
                    NfcInventory::setStatus($chipId, 'defective', 'Échecs répétés d\'écriture / relecture');
                }
            }
            if ($p['mode'] === 'verify') {
                NfcQuality::log((int) $p['card_job_id'], (int) $u['id'], 'ndef_verify', false, true, $code . ' : ' . $msg);
            }
            $attempts = (int) $u['attempts'] + 1;
            return ['ok' => false, 'status' => 'failed', 'code' => $code, 'message' => $msg, 'retry' => $attempts < $max, 'attempt' => $attempts, 'log_id' => $this_];
        };
        if (!empty($in['error']['code'])) {
            return $fail(preg_replace('/[^a-z0-9_]/', '', strtolower((string) $in['error']['code'])) ?: 'bridge_error', mb_substr((string) ($in['error']['message'] ?? ''), 0, 400));
        }
        if (!$uid) {
            return $fail('no_uid', 'UID absent ou invalide');
        }
        $det = self::detect($in);
        $ctx['model'] = $det['model'];
        if (!$det['model']) {
            return $fail('unknown_model', 'Modèle de puce non reconnu (NTAG213/215/216 attendu)');
        }
        if ($det['model'] !== $expected['ic_type']) {
            return $fail('model_mismatch', 'Puce ' . strtoupper($det['model']) . ' lue, ' . strtoupper($expected['ic_type']) . ' attendue');
        }
        try {
            $chip = NfcInventory::chipForUid($uid, (int) $expected['id'], (bool) Settings::get('nfc_auto_register_uid', true), $demo);
        } catch (NfcHardwareException $e) {
            return $fail($e->codeName, $e->getMessage());
        }
        if ((int) $chip['is_demo'] !== ($demo ? 1 : 0)) {
            return $fail('demo_mix', 'Puce de démonstration et poste de production mélangés', null, (int) $chip['id']);
        }
        if (in_array($chip['status'], ['defective', 'blocked'], true)) {
            return $fail('chip_' . $chip['status'], 'Puce ' . $uid . ' : ' . $chip['status'], null, (int) $chip['id']);
        }
        $other = $db->fetch('SELECT a.id, a.unit_no, j.number FROM nfc_chip_assignments a JOIN nfc_card_production_jobs j ON j.id = a.card_job_id WHERE a.chip_id = ? AND a.id <> ?', [$chip['id'], $u['id']]);
        if ($other) {
            return $fail('chip_in_use', 'Puce déjà liée à la carte ' . $other['unit_no'] . ' de ' . $other['number'], null, (int) $chip['id']);
        }
        if ($p['mode'] === 'verify' && $u['chip_id'] && (int) $u['chip_id'] !== (int) $chip['id']) {
            return $fail('uid_changed', 'Ce n\'est pas la puce programmée pour cette carte', null, (int) $chip['id']);
        }
        if ($det['locked'] || !$det['cc']['writable']) {
            if ($det['locked'] && $chip['status'] === 'available') {
                NfcInventory::setStatus((int) $chip['id'], 'blocked', 'Puce verrouillée en lecture seule');
            }
            if ($p['mode'] === 'program') {
                return $fail('chip_locked', 'Puce en lecture seule (verrous ou CC) : inutilisable', null, (int) $chip['id']);
            }
        }
        $enc = NfcNdef::encodeUri((string) $u['url']);
        if ($enc['length'] > min((int) $expected['user_memory_bytes'], (int) $det['cc']['data_bytes'] ?: (int) $expected['user_memory_bytes'])) {
            return $fail('capacity', 'URL trop longue pour la puce (' . $enc['length'] . ' octets)', null, (int) $chip['id']);
        }
        $ctx['chip'] = (int) $chip['id'];
        if ($p['mode'] === 'program') {
            if (empty($in['write_ok'])) {
                return $fail('write_failed', 'Écriture non confirmée par le lecteur', null, (int) $chip['id']);
            }
        }
        $rb = NfcNdef::bin($in['readback_hex'] ?? null);
        if ($rb === null) {
            return $fail('readback_invalid', 'Relecture absente', null, (int) $chip['id']);
        }
        $dec = NfcNdef::decodeUri($rb);
        if ($dec['uri'] === null) {
            return $fail('readback_invalid', 'NDEF illisible à la relecture (' . $dec['error'] . ')', null, (int) $chip['id']);
        }
        if ($dec['uri'] !== $u['url'] || ($p['mode'] === 'program' && substr($rb, 0, $enc['length']) !== $enc['bytes'])) {
            return $fail('readback_mismatch', 'URL relue différente de l\'URL attendue', $dec['uri'], (int) $chip['id']);
        }
        // Succès vérifié par relecture réelle
        $res = $db->transaction(function (Database $db) use ($p, $u, $chip, $ctx, $enc, $dec, $demo): array {
            if ($p['mode'] === 'program') {
                self::logStep($ctx, 'detect', true, null, 'UID ' . $ctx['uid'] . ' — ' . strtoupper((string) $ctx['model']));
                self::logStep($ctx, 'write', true, null, $enc['length'] . ' octets écrits à partir de la page 4 (sans verrouillage)');
                self::logStep($ctx, 'readback', true, null, 'Relecture conforme', $dec['uri']);
            }
            $lid = self::logStep($ctx, 'verify', true, null, 'URL vérifiée octet par octet', $dec['uri']);
            $now = date('Y-m-d H:i:s');
            if ($p['mode'] === 'program') {
                $db->update('nfc_chip_assignments', ['chip_id' => $chip['id'], 'status' => 'verified', 'programmed_at' => $now, 'verified_at' => $now, 'is_demo' => $demo ? 1 : 0,
                    'attempts' => (int) $u['attempts'] + 1], 'id = :id', ['id' => $u['id']]);
                $db->insert('nfc_ndef_records', ['unit_id' => $u['id'], 'chip_id' => $chip['id'], 'programming_log_id' => $lid, 'record_type' => 'U', 'uri_prefix' => $enc['prefix'],
                    'payload' => mb_substr($enc['payload'], 0, 255), 'bytes_hex' => $enc['hex'], 'bytes_len' => $enc['length'], 'sha256' => $enc['sha256'], 'verified' => 1]);
                $db->update('nfc_chips', ['status' => 'verified', 'detected_model' => $ctx['model'], 'last_seen_at' => $now], 'id = :id', ['id' => $chip['id']]);
                $fresh = $db->fetch('SELECT * FROM nfc_chips WHERE id = ?', [$chip['id']]);
                NfcInventory::consume($fresh, (int) $p['card_job_id'], 'consumption', 'Puce ' . $chip['uid'] . ' programmée (carte ' . $u['unit_no'] . ')');
                NfcInventory::tx('assign', (int) $chip['chip_model_id'], $chip['batch_id'] ? (int) $chip['batch_id'] : null, (int) $chip['id'], (int) $p['card_job_id'], 1, null,
                    'Carte ' . $u['unit_no']);
                self::consumeBlank($p, $u, $demo, NfcInventory::stockMaterial($chip['batch_id'] ? (int) $chip['batch_id'] : null, (int) $chip['chip_model_id']));
            } else {
                $db->update('nfc_chips', ['last_seen_at' => $now], 'id = :id', ['id' => $chip['id']]);
                if ($u['status'] === 'programmed') {
                    $db->update('nfc_chip_assignments', ['status' => 'verified', 'verified_at' => $now], 'id = :id', ['id' => $u['id']]);
                }
                $db->query('UPDATE nfc_ndef_records SET verified = 1 WHERE unit_id = ? AND chip_id = ?', [$u['id'], $chip['id']]);
            }
            NfcQuality::log((int) $p['card_job_id'], (int) $u['id'], 'chip_detect', true, true, 'UID ' . $ctx['uid'] . ' ' . strtoupper((string) $ctx['model']) . ($demo ? ' (DÉMO)' : ''));
            NfcQuality::log((int) $p['card_job_id'], (int) $u['id'], 'ndef_verify', true, true, 'Relu : ' . $dec['uri'] . ($demo ? ' (DÉMO)' : ''));
            $db->query('UPDATE nfc_programming_jobs SET done_count = done_count + 1, current_unit_id = NULL WHERE id = ?', [$p['id']]);
            return ['log_id' => $lid];
        });
        return ['ok' => true, 'status' => 'verified', 'code' => null, 'message' => 'Carte ' . $u['unit_no'] . ' vérifiée', 'retry' => false, 'demo' => $demo, 'log_id' => $res['log_id']];
    }

    /**
     * Parcours A : la carte NFC vierge (matière POS) sort du stock quand sa puce est vérifiée — sauf si la puce vient
     * d'un lot « cartes vierges » : puce et carte sont alors un seul article, déjà sorti avec la puce.
     */
    private static function consumeBlank(array $p, array $u, bool $demo, ?int $chipStockMaterial): ?int
    {
        if ($demo) {
            return null;
        }
        $j = NfcJobs::get((int) $p['card_job_id']);
        if ($j['route'] !== 'ready_made') {
            return null;
        }
        $prod = NfcCatalog::product((int) $j['card_product_id']);
        if (!$prod['card_stock_material_id'] || (int) $prod['card_stock_material_id'] === (int) $chipStockMaterial) {
            return null;
        }
        return \App\Services\StockService::move('material', (int) $prod['card_stock_material_id'], -1, 'consumption', null, 'nfc_job', (int) $j['id'],
            'NFC ' . $j['number'] . ' — carte ' . $u['unit_no'], null, true);
    }

    private static function reportRegister(array $p, array $in, array $ctx): array
    {
        $db = self::db();
        $b = NfcInventory::batch((int) $p['register_batch_id']);
        $expected = $db->fetchColumn('SELECT ic_type FROM nfc_chip_models WHERE id = ?', [$b['chip_model_id']]);
        $bad = function (string $code, string $msg) use ($ctx, $p, $db): array {
            self::logStep($ctx, 'register', false, $code, $msg);
            $db->query('UPDATE nfc_programming_jobs SET failed_count = failed_count + 1 WHERE id = ?', [$p['id']]);
            return ['ok' => false, 'status' => 'failed', 'code' => $code, 'message' => $msg, 'retry' => true];
        };
        if (!empty($in['error']['code'])) {
            return $bad(preg_replace('/[^a-z0-9_]/', '', strtolower((string) $in['error']['code'])) ?: 'bridge_error', mb_substr((string) ($in['error']['message'] ?? ''), 0, 400));
        }
        if (!$ctx['uid']) {
            return $bad('no_uid', 'UID absent ou invalide');
        }
        $det = self::detect($in);
        $ctx['model'] = $det['model'];
        if ($det['model'] !== $expected) {
            return $bad('model_mismatch', 'Puce ' . strtoupper((string) $det['model']) . ' lue, ' . strtoupper((string) $expected) . ' attendue');
        }
        try {
            $res = NfcInventory::registerUids((int) $b['id'], $ctx['uid'], 'bridge');
        } catch (\DomainException $e) {
            return $bad('batch_full', $e->getMessage());
        }
        if ($res['duplicates']) {
            return $bad('duplicate', 'UID déjà enregistré');
        }
        $ctx['chip'] = (int) $db->fetchColumn('SELECT id FROM nfc_chips WHERE uid = ?', [$ctx['uid']]) ?: null;
        if ($det['locked']) {
            NfcInventory::setStatus((int) $ctx['chip'], 'blocked', 'Puce verrouillée en lecture seule à la réception');
        }
        self::logStep($ctx, 'register', true, null, 'UID enregistré dans le lot ' . $b['number'] . ($det['locked'] ? ' (verrouillée : bloquée)' : ''));
        $db->query('UPDATE nfc_programming_jobs SET done_count = done_count + 1 WHERE id = ?', [$p['id']]);
        return ['ok' => true, 'status' => 'registered', 'code' => null, 'message' => 'UID ' . $ctx['uid'] . ' enregistré', 'retry' => false];
    }

    public static function logs(array $f = [], int $limit = 200): array
    {
        $w = ['1=1'];
        $a = [];
        foreach (['programming_job_id' => 'l.programming_job_id', 'reader_id' => 'l.reader_id', 'unit_id' => 'l.unit_id'] as $k => $col) {
            if (!empty($f[$k])) {
                $w[] = "$col = ?";
                $a[] = (int) $f[$k];
            }
        }
        if (!empty($f['card_job_id'])) {
            $w[] = 'a.card_job_id = ?';
            $a[] = (int) $f['card_job_id'];
        }
        if (!empty($f['result'])) {
            $w[] = 'l.result = ?';
            $a[] = (string) $f['result'];
        }
        return self::db()->fetchAll('SELECT l.*, r.name AS reader_name, a.unit_no, j.number AS job_number FROM nfc_programming_logs l JOIN nfc_readers r ON r.id = l.reader_id
            LEFT JOIN nfc_chip_assignments a ON a.id = l.unit_id LEFT JOIN nfc_card_production_jobs j ON j.id = a.card_job_id WHERE ' . implode(' AND ', $w)
            . ' ORDER BY l.id DESC LIMIT ' . max(1, $limit), $a);
    }

    public static function hardwareLogs(int $limit = 100): array
    {
        return self::db()->fetchAll("SELECT h.*, r.name AS reader_name FROM nfc_hardware_logs h LEFT JOIN nfc_readers r ON r.id = h.reader_id
            WHERE h.event <> 'request' ORDER BY h.id DESC LIMIT " . max(1, $limit));
    }
}
