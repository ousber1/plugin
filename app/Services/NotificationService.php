<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Notifications internes.
 * Une notification cible un utilisateur (user_id), un rôle (role_id) ou tout
 * le monde (les deux à NULL). La lecture des notifications partagées est
 * suivie par utilisateur dans notification_reads.
 */
final class NotificationService
{
    /**
     * Crée une notification si son type est activé dans les paramètres.
     * $dedupKey évite les doublons non lus (ex. "low_stock:material:12").
     */
    public static function create(
        string $type,
        string $title,
        ?string $message = null,
        ?string $link = null,
        string $severity = 'info',
        ?int $userId = null,
        ?int $roleId = null,
        ?string $dedupKey = null,
        ?string $entityType = null,
        ?int $entityId = null
    ): ?int {
        $db = Database::instance();
        $setting = $db->fetch('SELECT is_enabled, send_email, notify_role_id FROM notification_settings WHERE type = ?', [$type]);
        if ($setting && (int) $setting['is_enabled'] !== 1) {
            return null;
        }
        if ($userId === null && $roleId === null && $setting && $setting['notify_role_id'] !== null) {
            $roleId = (int) $setting['notify_role_id'];
        }
        if ($dedupKey !== null) {
            $exists = $db->fetchColumn(
                'SELECT id FROM notifications WHERE dedup_key = ? AND read_at IS NULL AND created_at > (NOW() - INTERVAL 7 DAY) LIMIT 1',
                [$dedupKey]
            );
            if ($exists) {
                return null;
            }
        }
        return $db->insert('notifications', [
            'user_id'     => $userId,
            'role_id'     => $roleId,
            'type'        => $type,
            'severity'    => in_array($severity, ['info', 'success', 'warning', 'danger'], true) ? $severity : 'info',
            'title'       => mb_substr($title, 0, 190),
            'message'     => $message !== null ? mb_substr($message, 0, 500) : null,
            'link'        => $link,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'dedup_key'   => $dedupKey,
            // Envoi par e-mail différé (tâches planifiées) : la page n'attend pas le serveur SMTP
            'email_pending' => $setting && (int) ($setting['send_email'] ?? 0) === 1 ? 1 : 0,
        ]);
    }

    /**
     * Envoie par e-mail les notifications en attente (type configuré « aussi par e-mail »).
     * Destinataires : l'utilisateur ciblé, sinon les utilisateurs actifs du rôle, sinon les administrateurs.
     */
    public static function sendPendingEmails(int $limit = 50): int
    {
        $db = Database::instance();
        $rows = $db->fetchAll('SELECT * FROM notifications WHERE email_pending = 1 ORDER BY id LIMIT ' . (int) $limit);
        if (!$rows) {
            return 0;
        }
        $mailer = new \App\Core\Mailer();
        $sent = 0;
        foreach ($rows as $n) {
            if ($n['user_id'] !== null) {
                $to = $db->fetchAll('SELECT email FROM users WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [(int) $n['user_id']]);
            } elseif ($n['role_id'] !== null) {
                // Le rôle visé + les administrateurs (qui voient toutes les alertes dans le logiciel)
                $to = $db->fetchAll('SELECT email FROM users WHERE role_id IN (?, 1) AND is_active = 1 AND deleted_at IS NULL', [(int) $n['role_id']]);
            } else {
                $to = $db->fetchAll('SELECT email FROM users WHERE role_id = 1 AND is_active = 1 AND deleted_at IS NULL');
            }
            $emails = array_values(array_unique(array_filter(array_column($to, 'email'), static fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
            $body = '<p style="font-size:15px;line-height:1.5">' . nl2br(htmlspecialchars((string) $n['message'], ENT_QUOTES, 'UTF-8')) . '</p>'
                . ($n['link'] ? '<p><a href="' . htmlspecialchars(url((string) $n['link']), ENT_QUOTES, 'UTF-8')
                    . '" style="display:inline-block;background:#0b0b0c;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Ouvrir dans le logiciel</a></p>' : '');
            $html = \App\Core\Mailer::template((string) $n['title'], $body);
            foreach ($emails as $email) {
                if ($mailer->send($email, (string) $n['title'], $html)) {
                    $sent++;
                } else {
                    \App\Core\Logger::error('Notification e-mail non envoyée à ' . $email . ' : ' . $mailer->lastError());
                }
            }
            // Une seule tentative : une erreur SMTP ne doit pas renvoyer la même alerte à chaque passage
            $db->query('UPDATE notifications SET email_pending = 0 WHERE id = ?', [(int) $n['id']]);
        }
        return $sent;
    }

    /** Condition SQL des notifications visibles par l'utilisateur courant. */
    private static function visibility(): array
    {
        $user = Auth::user();
        $sql = '(n.user_id = :uid OR (n.user_id IS NULL AND (n.role_id IS NULL OR n.role_id = :rid)))';
        $params = ['uid' => (int) ($user['id'] ?? 0), 'rid' => (int) ($user['role_id'] ?? 0)];
        // L'administrateur voit aussi les notifications adressées aux autres rôles
        if (Auth::isAdmin()) {
            $sql = '(n.user_id = :uid OR n.user_id IS NULL)';
            unset($params['rid']);
        }
        return [$sql, $params];
    }

    private const READ_EXPR = '(n.read_at IS NOT NULL OR nr.notification_id IS NOT NULL)';

    public static function unreadCount(): int
    {
        [$where, $params] = self::visibility();
        return (int) Database::instance()->fetchColumn(
            "SELECT COUNT(*) FROM notifications n
               LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :reader
              WHERE {$where} AND NOT " . self::READ_EXPR,
            $params + ['reader' => Auth::id()]
        );
    }

    public static function latest(int $limit = 8): array
    {
        return self::list(false, $limit, 0);
    }

    public static function count(bool $unreadOnly): int
    {
        [$where, $params] = self::visibility();
        return (int) Database::instance()->fetchColumn(
            "SELECT COUNT(*) FROM notifications n
               LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :reader
              WHERE {$where}" . ($unreadOnly ? ' AND NOT ' . self::READ_EXPR : ''),
            $params + ['reader' => Auth::id()]
        );
    }

    public static function list(bool $unreadOnly, int $limit, int $offset): array
    {
        [$where, $params] = self::visibility();
        return Database::instance()->fetchAll(
            "SELECT n.*, " . self::READ_EXPR . " AS is_read
               FROM notifications n
               LEFT JOIN notification_reads nr ON nr.notification_id = n.id AND nr.user_id = :reader
              WHERE {$where}" . ($unreadOnly ? ' AND NOT ' . self::READ_EXPR : '') . "
              ORDER BY n.id DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset,
            $params + ['reader' => Auth::id()]
        );
    }

    /** Marque comme lue une notification visible par l'utilisateur. */
    public static function markRead(int $id): bool
    {
        [$where, $params] = self::visibility();
        $n = Database::instance()->fetch("SELECT n.id, n.user_id FROM notifications n WHERE n.id = :id AND {$where}", $params + ['id' => $id]);
        if (!$n) {
            return false;
        }
        if ($n['user_id'] !== null) {
            Database::instance()->query('UPDATE notifications SET read_at = NOW() WHERE id = ? AND read_at IS NULL', [$id]);
        } else {
            Database::instance()->query('INSERT IGNORE INTO notification_reads (notification_id, user_id) VALUES (?, ?)', [$id, Auth::id()]);
        }
        return true;
    }

    public static function markAllRead(): int
    {
        $count = 0;
        foreach (self::list(true, 1000, 0) as $n) {
            $count += self::markRead((int) $n['id']) ? 1 : 0;
        }
        return $count;
    }
}
