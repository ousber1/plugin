<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;

/**
 * Contrôle qualité des cartes NFC.
 * Contrôles automatiques (jamais saisis à la main) : détection de la puce et vérification NDEF, enregistrés par la
 * station de programmation après relecture réelle ; validité de l'URL, calculée par le serveur.
 * Contrôles manuels : test au téléphone NFC et scan du QR (au moins une fois par profil et par commande),
 * contrôle physique (impression, découpe, position de la puce) carte par carte.
 * Une carte d'un lecteur de démonstration ne peut jamais passer le contrôle.
 */
final class NfcQuality
{
    public const AUTOMATIC = ['chip_detect', 'ndef_verify', 'url_valid'];
    public const MANUAL = ['nfc_tap', 'qr_scan', 'physical', 'print'];
    /** Contrôles exigés une fois par profil (échantillon), et carte par carte. */
    public const PER_PROFILE = ['nfc_tap', 'qr_scan'];
    public const PER_UNIT = ['chip_detect', 'ndef_verify', 'url_valid', 'physical'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function log(int $jobId, ?int $unitId, string $type, bool $pass, bool $auto, string $evidence = ''): int
    {
        return (int) self::db()->insert('nfc_quality_checks', ['card_job_id' => $jobId, 'unit_id' => $unitId, 'check_type' => $type, 'result' => $pass ? 'pass' : 'fail',
            'is_automatic' => $auto ? 1 : 0, 'evidence' => mb_substr($evidence, 0, 500) ?: null, 'operator_id' => $auto ? null : Auth::id()]);
    }

    /** URL de la carte : HTTPS, domaine public configuré, profil existant et non révoqué. */
    public static function urlValid(array $unit): array
    {
        $url = (string) $unit['url'];
        $base = NfcSetup::publicBase();
        $p = self::db()->fetch('SELECT slug, status FROM nfc_digital_profiles WHERE id = ?', [$unit['profile_id']]);
        if (!$p) {
            return [false, 'profil introuvable'];
        }
        if ($url !== $base . '/p/' . $p['slug']) {
            return [false, 'URL différente du profil (' . $url . ')'];
        }
        if (!str_starts_with($url, 'https://')) {
            return [false, 'URL non HTTPS'];
        }
        if (in_array($p['status'], ['revoked', 'suspended'], true)) {
            return [false, 'profil ' . $p['status']];
        }
        return [true, $url];
    }

    /** Contrôle manuel enregistré par un opérateur (les contrôles automatiques sont refusés ici). */
    public static function record(int $jobId, ?int $unitId, string $type, bool $pass, string $evidence = ''): int
    {
        if (!in_array($type, self::MANUAL, true)) {
            throw new \DomainException(t('nfc.err.qc_automatic'));
        }
        $j = NfcJobs::get($jobId);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        $u = null;
        if ($unitId) {
            $u = self::db()->fetch('SELECT * FROM nfc_chip_assignments WHERE id = ? AND card_job_id = ?', [$unitId, $jobId]) ?? throw new \DomainException(t('nfc.err.not_found'));
            if ((int) $u['is_demo']) {
                throw new \DomainException(t('nfc.err.demo_unit'));
            }
            if (!in_array($u['status'], ['verified', 'qc_passed', 'qc_failed'], true)) {
                throw new \DomainException(t('nfc.err.unit_not_verified'));
            }
        } elseif ($type === 'physical') {
            throw new \DomainException(t('nfc.err.unit_required'));
        }
        if (!$pass && trim($evidence) === '') {
            throw new \DomainException(t('nfc.err.reason_required'));
        }
        $id = self::log($jobId, $unitId, $type, $pass, false, $evidence);
        if ($u && !$pass) {
            self::db()->update('nfc_chip_assignments', ['status' => 'qc_failed', 'qc_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $u['id']]);
        }
        AuditLog::log('qc', 'nfc', 'nfc_card_job', $jobId, $j['number'] . ' : ' . $type . ' ' . ($pass ? 'OK' : 'ÉCHEC') . ($u ? ' (carte ' . $u['unit_no'] . ')' : '') . ($evidence ? ' — ' . $evidence : ''));
        return $id;
    }

    /** Dernier résultat de chaque contrôle par carte, et contrôles par profil. */
    public static function state(int $jobId): array
    {
        $rows = self::db()->fetchAll('SELECT q.*, a.profile_id AS unit_profile FROM nfc_quality_checks q LEFT JOIN nfc_chip_assignments a ON a.id = q.unit_id
            WHERE q.card_job_id = ? ORDER BY q.id', [$jobId]);
        $unit = [];
        $profile = [];
        foreach ($rows as $r) {
            if ($r['unit_id']) {
                $unit[(int) $r['unit_id']][$r['check_type']] = $r['result'];
                if (in_array($r['check_type'], self::PER_PROFILE, true) && $r['result'] === 'pass') {
                    $profile[(int) $r['unit_profile']][$r['check_type']] = 'pass';
                }
            }
        }
        // Contrôle par profil sans carte précise : rattaché au profil de la commande
        $jp = (int) self::db()->fetchColumn('SELECT profile_id FROM nfc_card_production_jobs WHERE id = ?', [$jobId]);
        foreach ($rows as $r) {
            if (!$r['unit_id'] && in_array($r['check_type'], self::PER_PROFILE, true)) {
                $profile[$jp][$r['check_type']] = $r['result'];
            }
        }
        return ['unit' => $unit, 'profile' => $profile];
    }

    /** Ce qu'il manque à une carte pour passer le contrôle. */
    public static function missing(array $u, array $state): array
    {
        $m = [];
        if ((int) $u['is_demo']) {
            return ['demo'];
        }
        if (!in_array($u['status'], ['verified', 'qc_failed', 'qc_passed'], true)) {
            return ['not_verified'];
        }
        $c = $state['unit'][(int) $u['id']] ?? [];
        foreach (self::PER_UNIT as $t) {
            if (($c[$t] ?? null) !== 'pass') {
                $m[] = $t;
            }
        }
        foreach (self::PER_PROFILE as $t) {
            if (($state['profile'][(int) $u['profile_id']][$t] ?? null) !== 'pass') {
                $m[] = $t;
            }
        }
        return $m;
    }

    /**
     * Valide un lot de cartes : contrôle physique (et URL recalculée) enregistré pour chacune,
     * puis passage en « contrôle OK » des cartes qui ont tous les contrôles requis.
     * @return array{passed: int, blocked: array<int, string[]>}
     */
    public static function passUnits(int $jobId, array $unitIds, bool $physicalOk, string $evidence = ''): array
    {
        $j = NfcJobs::get($jobId);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $unitIds))));
        if (!$ids) {
            throw new \DomainException(t('nfc.err.select_units'));
        }
        $db = self::db();
        $in = implode(',', array_fill(0, count($ids), '?'));
        $units = $db->fetchAll("SELECT * FROM nfc_chip_assignments WHERE card_job_id = ? AND id IN ($in)", array_merge([$jobId], $ids));
        $passed = 0;
        $blocked = [];
        $db->transaction(static function () use ($units, $jobId, $physicalOk, $evidence, &$passed, &$blocked): void {
            foreach ($units as $u) {
                if ((int) $u['is_demo'] || !in_array($u['status'], ['verified', 'qc_failed'], true)) {
                    $blocked[(int) $u['unit_no']] = [(int) $u['is_demo'] ? 'demo' : 'not_verified'];
                    continue;
                }
                [$ok, $why] = self::urlValid($u);
                self::log($jobId, (int) $u['id'], 'url_valid', $ok, true, $why);
                if ($physicalOk) {
                    self::log($jobId, (int) $u['id'], 'physical', true, false, $evidence ?: 'Contrôle visuel : impression, découpe, position de la puce');
                }
            }
            $state = self::state($jobId);
            foreach ($units as $u) {
                if (isset($blocked[(int) $u['unit_no']])) {
                    continue;
                }
                $miss = self::missing($u, $state);
                if ($miss) {
                    $blocked[(int) $u['unit_no']] = $miss;
                    continue;
                }
                Database::instance()->update('nfc_chip_assignments', ['status' => 'qc_passed', 'qc_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $u['id']]);
                $passed++;
            }
        });
        AuditLog::log('qc', 'nfc', 'nfc_card_job', $jobId, $j['number'] . ' : ' . $passed . ' carte(s) validée(s), ' . count($blocked) . ' en attente');
        return ['passed' => $passed, 'blocked' => $blocked];
    }

    public static function checks(int $jobId, int $limit = 300): array
    {
        return self::db()->fetchAll('SELECT q.*, a.unit_no, u.full_name FROM nfc_quality_checks q LEFT JOIN nfc_chip_assignments a ON a.id = q.unit_id
            LEFT JOIN users u ON u.id = q.operator_id WHERE q.card_job_id = ? ORDER BY q.id DESC LIMIT ' . max(1, $limit), [$jobId]);
    }
}
