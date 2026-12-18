<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;
use App\Services\CustomerMailService;
use App\Services\NotificationService;
use App\Services\WhatsApp\WaAutomation;

/**
 * Avis et relances des épreuves.
 *  - Client : automatisations WhatsApp existantes (proof_ready, proof_new_version, proof_reminder, proof_deadline,
 *    proof_changes, proof_approved, proof_rejected — texte dans la fenêtre de 24 h, sinon modèle approuvé par Meta,
 *    jamais sans consentement) et e-mails clients (file existante).
 *  - Équipe : notifications internes (designer, créateur, responsables).
 * Chaque avis est enregistré une seule fois par épreuve, canal et référence : aucune relance en double.
 */
final class ProofNotifier
{
    public const CUSTOMER_EVENTS = [
        'ready' => 'proof_ready', 'new_version' => 'proof_new_version', 'reminder' => 'proof_reminder', 'deadline' => 'proof_deadline',
        'changes' => 'proof_changes', 'approved' => 'proof_approved', 'rejected' => 'proof_rejected',
    ];

    private static function db(): Database
    {
        return Database::instance();
    }

    /** Enregistre un avis ; false si déjà enregistré pour cette référence (doublon). */
    private static function record(int $proofId, ?int $versionId, string $event, string $channel, string $ref, ?string $recipient, string $status, ?string $detail): bool
    {
        self::db()->query('INSERT IGNORE INTO client_proof_notifications (proof_id, version_id, event, channel, ref, recipient, status, detail) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$proofId, $versionId, $event, $channel, mb_substr($ref, 0, 80), $recipient !== null ? mb_substr($recipient, 0, 190) : null, $status, $detail !== null ? mb_substr($detail, 0, 255) : null]);
        return (int) self::db()->pdo()->lastInsertId() > 0;
    }

    private static function sent(int $proofId, string $channel, string $ref): bool
    {
        return (bool) self::db()->fetchColumn('SELECT id FROM client_proof_notifications WHERE proof_id = ? AND channel = ? AND ref = ?', [$proofId, $channel, mb_substr($ref, 0, 80)]);
    }

    public static function history(int $proofId): array
    {
        return self::db()->fetchAll('SELECT n.*, v.version_no FROM client_proof_notifications n LEFT JOIN client_proof_versions v ON v.id = n.version_id
            WHERE n.proof_id = ? ORDER BY n.id DESC', [$proofId]);
    }

    /**
     * Avis au client (WhatsApp + e-mail). $suffix distingue plusieurs relances d'une même version.
     * @return array<string,string> canal => résultat
     */
    public static function customer(int $proofId, string $event, ?int $versionId, string $suffix = '', bool $force = false): array
    {
        if (!isset(self::CUSTOMER_EVENTS[$event])) {
            return [];
        }
        $p = ProofService::find($proofId);
        if (!$p) {
            return [];
        }
        $v = $versionId ? self::db()->fetch('SELECT id, version_no FROM client_proof_versions WHERE id = ?', [$versionId]) : null;
        $ref = $event . ':' . ($v['id'] ?? 0) . ($suffix !== '' ? ':' . $suffix : '') . ($force ? ':' . date('YmdHis') : '');
        $url = in_array($event, ['ready', 'new_version', 'reminder', 'deadline'], true) ? ProofPortal::activeUrl($proofId) : null;
        if (in_array($event, ['ready', 'new_version', 'reminder', 'deadline'], true) && $url === null) {
            self::record($proofId, $v['id'] ?? null, $event, 'whatsapp', $ref, null, 'skipped', 'aucun lien actif');
            return ['whatsapp' => 'aucun lien actif'];
        }
        $vars = ['number' => $p['number'], 'proof_url' => $url ?? '', 'version' => $v ? 'V' . $v['version_no'] : '',
            'deadline' => $p['deadline'] ? date('d/m/Y H:i', strtotime((string) $p['deadline'])) : '-', 'status' => t('cp.status.' . $p['status'])];
        $out = [];
        // WhatsApp
        if (!self::sent($proofId, 'whatsapp', $ref)) {
            $r = 'inactive';
            try {
                $r = WaAutomation::fire(self::CUSTOMER_EVENTS[$event], (int) $p['customer_id'], 'proof:' . $proofId . ':' . $ref, $vars);
            } catch (\Throwable $e) {
                $r = 'erreur : ' . $e->getMessage();
                Logger::error('Avis WhatsApp BAT ' . $p['number'] . ' : ' . $e->getMessage());
            }
            self::record($proofId, $v['id'] ?? null, $event, 'whatsapp', $ref, $p['customer_whatsapp'] ?: $p['customer_phone'], $r === 'envoyé' ? 'queued' : 'skipped', $r);
            $out['whatsapp'] = $r;
        } else {
            $out['whatsapp'] = 'déjà envoyé';
        }
        // E-mail
        if (!self::sent($proofId, 'email', $ref)) {
            $subject = t('cp.mail.subject.' . $event, ['n' => $p['number']]);
            $mid = null;
            try {
                $mid = CustomerMailService::queue((int) $p['customer_id'], mb_substr('proof_' . str_replace(':', '_', $ref), 0, 50), 'client_proof', $proofId, $subject);
            } catch (\Throwable $e) {
                Logger::error('E-mail BAT ' . $p['number'] . ' : ' . $e->getMessage());
            }
            $email = CustomerMailService::customerEmail((int) $p['customer_id']);
            self::record($proofId, $v['id'] ?? null, $event, 'email', $ref, $email, $mid ? 'queued' : 'skipped',
                $mid ? null : (!CustomerMailService::enabled() ? 'e-mails clients désactivés' : ($email ? 'déjà envoyé' : 'pas d\'adresse e-mail')));
            $out['email'] = $mid ? 'en file' : ($email ? 'non envoyé' : 'pas d\'adresse e-mail');
        } else {
            $out['email'] = 'déjà envoyé';
        }
        ProofAudit::log($proofId, 'notify_' . $event, 'WhatsApp : ' . $out['whatsapp'] . ' — e-mail : ' . $out['email'], $v['id'] ?? null, 'system');
        return $out;
    }

    /** Avis interne (cloche) enregistré dans l'historique de l'épreuve. */
    public static function internal(array $p, string $type, string $title, string $msg, string $severity, ?int $userId, ?int $roleId, string $ref): void
    {
        if (!self::record((int) $p['id'], $p['current_version_id'] ? (int) $p['current_version_id'] : null, $type, 'internal', $ref,
            $userId ? 'utilisateur #' . $userId : ($roleId ? 'rôle #' . $roleId : 'défaut'), 'sent', $title)) {
            return;
        }
        NotificationService::create($type, $title, $msg, 'proofs/' . $p['id'], $severity, $userId, $roleId, null, 'client_proof', (int) $p['id']);
    }

    /** Avis après une décision du client. */
    public static function afterDecision(int $proofId, int $versionId, string $decision, string $name, string $comment): void
    {
        $p = ProofService::find($proofId);
        if (!$p) {
            return;
        }
        $who = ProofService::customerLabel($p) . ' (' . $name . ')';
        $ref = $decision . ':' . $versionId;
        try {
            if ($decision === 'approved') {
                $users = array_unique(array_filter([(int) $p['created_by'], (int) $p['designer_id'], (int) $p['production_assignee']]));
                foreach ($users ?: [0] as $u) {
                    self::internal($p, 'proof_approved', t('cp.n.approved', ['n' => $p['number']]), $who . ' — ' . $p['title'], 'success', $u ?: null, null, $ref . ':u' . $u);
                }
                self::customer($proofId, 'approved', $versionId);
            } elseif ($decision === 'rejected') {
                self::internal($p, 'proof_rejected', t('cp.n.rejected', ['n' => $p['number']]), $who . ($comment !== '' ? ' : ' . mb_substr($comment, 0, 200) : ''), 'danger', null, null, $ref . ':mgr');
                if ($p['created_by']) {
                    self::internal($p, 'proof_rejected', t('cp.n.rejected', ['n' => $p['number']]), $who, 'danger', (int) $p['created_by'], null, $ref . ':creator');
                }
                self::customer($proofId, 'rejected', $versionId);
            } else {
                // Le designer assigné est prévenu en priorité ; à défaut le créateur, à défaut le rôle Designer
                $target = (int) ($p['designer_id'] ?: ($p['production_assignee'] ?: $p['created_by']));
                self::internal($p, 'proof_changes', t('cp.n.changes', ['n' => $p['number']]), $who . ($comment !== '' ? ' : ' . mb_substr($comment, 0, 300) : ''), 'warning',
                    $target ?: null, $target ? null : 5, $ref);
                self::customer($proofId, 'changes', $versionId);
            }
        } catch (\Throwable $e) {
            Logger::error('Avis BAT ' . $p['number'] . ' : ' . $e->getMessage());
        }
    }

    /* ================================================================== Relances */

    /** Heures de relance configurées (ex. « 24,48 »). */
    public static function reminderHours(): array
    {
        $out = [];
        foreach (explode(',', (string) Settings::get('proof_reminder_hours', '24,48')) as $h) {
            $h = (int) trim($h);
            if ($h >= 1 && $h <= 720) {
                $out[$h] = $h;
            }
        }
        sort($out);
        return array_slice(array_values($out), 0, 6);
    }

    /**
     * Planifie les relances de la version envoyée (à partir de son envoi). $deadlineOnly : seules les
     * relances liées à l'échéance sont recalculées (échéance modifiée).
     */
    public static function schedule(int $proofId, int $versionId, bool $deadlineOnly = false): void
    {
        $db = self::db();
        $p = ProofService::find($proofId);
        $v = $db->fetch('SELECT * FROM client_proof_versions WHERE id = ?', [$versionId]);
        if (!$p || !$v) {
            return;
        }
        $base = strtotime((string) ($v['sent_at'] ?? 'now'));
        $plan = [];
        if (!$deadlineOnly) {
            foreach (self::reminderHours() as $h) {
                $plan['reminder_' . $h] = $base + $h * 3600;
            }
            $esc = (int) Settings::get('proof_escalate_hours', 72);
            if ($esc > 0) {
                $plan['escalation'] = $base + $esc * 3600;
            }
        }
        $db->query("UPDATE client_proof_reminders SET status = 'cancelled', result = 'échéance modifiée', done_at = NOW() WHERE proof_id = ? AND version_id = ? AND kind IN ('deadline','expire') AND status = 'pending'",
            [$proofId, $versionId]);
        if ($p['deadline']) {
            $dl = strtotime((string) $p['deadline']);
            $warn = (int) Settings::get('proof_deadline_warn_hours', 24);
            if ($warn > 0 && $dl - $warn * 3600 > time()) {
                $plan['deadline'] = $dl - $warn * 3600;
            }
            if ((bool) Settings::get('proof_expire_on_deadline', true)) {
                $plan['expire'] = $dl;
            }
        }
        foreach ($plan as $kind => $ts) {
            $db->query("INSERT INTO client_proof_reminders (proof_id, version_id, kind, due_at, status) VALUES (?, ?, ?, ?, 'pending')
                ON DUPLICATE KEY UPDATE due_at = IF(status IN ('pending','cancelled'), VALUES(due_at), due_at), status = IF(status = 'cancelled', 'pending', status), result = IF(status = 'pending', NULL, result)",
                [$proofId, $versionId, $kind, date('Y-m-d H:i:s', $ts)]);
        }
    }

    public static function cancelReminders(int $proofId, ?int $versionId, string $reason): int
    {
        $sql = "UPDATE client_proof_reminders SET status = 'cancelled', result = ?, done_at = NOW() WHERE proof_id = ? AND status = 'pending'";
        $p = [mb_substr($reason, 0, 255), $proofId];
        if ($versionId !== null) {
            $sql .= ' AND version_id = ?';
            $p[] = $versionId;
        }
        return self::db()->query($sql, $p)->rowCount();
    }

    public static function reminders(int $proofId): array
    {
        return self::db()->fetchAll('SELECT r.*, v.version_no FROM client_proof_reminders r JOIN client_proof_versions v ON v.id = r.version_id WHERE r.proof_id = ? ORDER BY r.due_at', [$proofId]);
    }

    /** Tâche planifiée : relances dues, échéances proches, escalade, expiration. */
    public static function runDue(int $limit = 50): string
    {
        $db = self::db();
        $done = ['reminder' => 0, 'deadline' => 0, 'escalation' => 0, 'expire' => 0, 'skipped' => 0];
        $rows = $db->fetchAll("SELECT r.*, p.status AS p_status, p.current_version_id FROM client_proof_reminders r JOIN client_proofs p ON p.id = r.proof_id
            WHERE r.status = 'pending' AND r.due_at <= NOW() AND p.deleted_at IS NULL ORDER BY r.due_at LIMIT " . max(1, $limit));
        foreach ($rows as $r) {
            // Réservation de la ligne : deux exécutions simultanées n'envoient jamais la même relance
            if ($db->query("UPDATE client_proof_reminders SET status = 'sent', done_at = NOW() WHERE id = ? AND status = 'pending'", [$r['id']])->rowCount() !== 1) {
                continue;
            }
            $result = 'ok';
            try {
                $stillWaiting = in_array($r['p_status'], ProofService::WAITING, true) && (int) $r['current_version_id'] === (int) $r['version_id'];
                if (!$stillWaiting) {
                    $result = 'plus en attente du client';
                    $db->update('client_proof_reminders', ['status' => 'skipped', 'result' => $result], 'id = :id', ['id' => $r['id']]);
                    $done['skipped']++;
                    continue;
                }
                $p = ProofService::get((int) $r['proof_id']);
                if (str_starts_with((string) $r['kind'], 'reminder_')) {
                    $res = self::customer((int) $p['id'], 'reminder', (int) $r['version_id'], (string) $r['kind']);
                    $result = 'WhatsApp : ' . ($res['whatsapp'] ?? '-') . ', e-mail : ' . ($res['email'] ?? '-');
                    $done['reminder']++;
                } elseif ($r['kind'] === 'deadline') {
                    $res = self::customer((int) $p['id'], 'deadline', (int) $r['version_id']);
                    $result = 'WhatsApp : ' . ($res['whatsapp'] ?? '-') . ', e-mail : ' . ($res['email'] ?? '-');
                    if ($p['created_by']) {
                        self::internal($p, 'proof_escalation', t('cp.n.deadline', ['n' => $p['number']]), ProofService::customerLabel($p) . ' — ' . $p['title'], 'warning',
                            (int) $p['created_by'], null, 'deadline_staff:' . $r['version_id']);
                    }
                    $done['deadline']++;
                } elseif ($r['kind'] === 'escalation') {
                    self::internal($p, 'proof_escalation', t('cp.n.escalation', ['n' => $p['number']]), ProofService::customerLabel($p) . ' — ' . $p['title']
                        . ' — ' . t('cp.status.' . $p['status']), 'warning', null, 2, 'escalation:' . $r['version_id']);
                    if ($p['created_by']) {
                        self::internal($p, 'proof_escalation', t('cp.n.escalation', ['n' => $p['number']]), ProofService::customerLabel($p), 'warning', (int) $p['created_by'], null, 'escalation_creator:' . $r['version_id']);
                    }
                    $result = 'responsables avertis';
                    $done['escalation']++;
                } elseif ($r['kind'] === 'expire') {
                    ProofService::expire((int) $p['id'], 'Échéance de validation dépassée (' . date('d/m/Y H:i', strtotime((string) $p['deadline'])) . ')');
                    $result = 'épreuve expirée';
                    $done['expire']++;
                }
            } catch (\Throwable $e) {
                $result = 'erreur : ' . $e->getMessage();
                Logger::error('Relance BAT #' . $r['proof_id'] . ' : ' . $e->getMessage());
            }
            $db->update('client_proof_reminders', ['result' => mb_substr($result, 0, 255)], 'id = :id', ['id' => $r['id']]);
        }
        // Liens arrivés à expiration alors que le client n'a pas répondu : l'épreuve passe « expirée »
        foreach ($db->fetchAll("SELECT p.id FROM client_proofs p WHERE p.deleted_at IS NULL AND p.status IN ('" . implode("','", ProofService::WAITING) . "')
                AND NOT EXISTS (SELECT 1 FROM client_proof_tokens t WHERE t.proof_id = p.id AND t.revoked_at IS NULL AND t.expires_at > NOW())
                AND EXISTS (SELECT 1 FROM client_proof_tokens t2 WHERE t2.proof_id = p.id) LIMIT 50") as $x) {
            ProofService::expire((int) $x['id'], 'Lien de validation expiré sans réponse du client');
            $done['expire']++;
        }
        ProofPortal::purgeAttempts();
        return sprintf('%d relance(s), %d échéance(s), %d escalade(s), %d expiration(s), %d ignorée(s)', $done['reminder'], $done['deadline'], $done['escalation'], $done['expire'], $done['skipped']);
    }
}
