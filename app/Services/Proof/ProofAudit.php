<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;

/**
 * Journal d'audit des épreuves, en ajout seul et chaîné : chaque ligne contient l'empreinte de la ligne
 * précédente de la même épreuve. Une modification ou suppression directe en base casse la chaîne et
 * se détecte avec verifyChain(). Le code n'expose aucune mise à jour ni suppression de ces lignes.
 */
final class ProofAudit
{
    public static function log(int $proofId, string $action, string $details = '', ?int $versionId = null, string $actorType = 'staff', ?string $actorName = null): void
    {
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($proofId, $action, $details, $versionId, $actorType, $actorName): void {
            // Verrou de l'épreuve : deux écritures simultanées ne lisent pas la même « dernière empreinte »
            $db->fetch('SELECT id FROM client_proofs WHERE id = ? FOR UPDATE', [$proofId]);
            $prev = $db->fetchColumn('SELECT hash FROM client_proof_audit_logs WHERE proof_id = ? ORDER BY id DESC LIMIT 1', [$proofId]) ?: null;
            $userId = $actorType === 'staff' ? Auth::id() : null;
            if ($actorType === 'staff' && $actorName === null) {
                $u = Auth::user();
                $actorName = $u ? (string) ($u['full_name'] ?? $u['username'] ?? '') : null;
            }
            $row = [
                'proof_id' => $proofId, 'version_id' => $versionId, 'action' => mb_substr($action, 0, 40), 'actor_type' => $actorType,
                'user_id' => $userId, 'actor_name' => $actorName !== null ? mb_substr($actorName, 0, 120) : null,
                'ip_address' => PHP_SAPI === 'cli' ? null : Request::ip(), 'details' => $details !== '' ? mb_substr($details, 0, 4000) : null,
                'prev_hash' => $prev, 'created_at' => date('Y-m-d H:i:s'),
            ];
            $row['hash'] = self::hash($row);
            $db->insert('client_proof_audit_logs', $row);
        });
    }

    public static function hash(array $r): string
    {
        return hash('sha256', implode('|', [
            $r['proof_id'], $r['version_id'] ?? '', $r['action'], $r['actor_type'], $r['user_id'] ?? '', $r['actor_name'] ?? '',
            $r['ip_address'] ?? '', $r['details'] ?? '', $r['prev_hash'] ?? '', $r['created_at'],
        ]));
    }

    public static function rows(int $proofId): array
    {
        return Database::instance()->fetchAll('SELECT a.*, u.full_name AS user_name FROM client_proof_audit_logs a
            LEFT JOIN users u ON u.id = a.user_id WHERE a.proof_id = ? ORDER BY a.id', [$proofId]);
    }

    /** ['ok' => bool, 'count' => n, 'broken_at' => id|null] */
    public static function verifyChain(int $proofId): array
    {
        $prev = null;
        $rows = Database::instance()->fetchAll('SELECT * FROM client_proof_audit_logs WHERE proof_id = ? ORDER BY id', [$proofId]);
        foreach ($rows as $r) {
            if (($r['prev_hash'] ?? null) !== $prev || !hash_equals((string) $r['hash'], self::hash($r))) {
                return ['ok' => false, 'count' => count($rows), 'broken_at' => (int) $r['id']];
            }
            $prev = $r['hash'];
        }
        return ['ok' => true, 'count' => count($rows), 'broken_at' => null];
    }
}
