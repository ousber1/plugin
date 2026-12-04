<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Core\Database;
use App\Core\Request;
use App\Services\Auth;
use App\Services\Notifications\StaffNotifier;
use App\Services\SettingsService;

/**
 * v2.7 live chat: visitors write from the bubble on the website, the team answers from Ventes → Chat en direct.
 * Works on shared hosting (short polling, no websocket). The visitor is recognised by a random cookie (only its hash
 * is stored). Messages are plain text, escaped when shown. Old conversations are deleted by the retention task.
 */
final class LiveChat
{
    public const COOKIE = 'bwa_chat';
    public const MAX_LENGTH = 1000;
    public const CONTACT_MODES = ['none', 'optional', 'required'];
    /** staff seen within this many seconds = "online" */
    public const ONLINE_SECONDS = 120;
    /** new conversations allowed per visitor address per day */
    public const MAX_NEW_PER_DAY = 5;

    private static ?string $raw = null;

    public static function enabled(): bool
    {
        return in_array(setting('chat_enabled', false), [true, 1, '1', 'true'], true);
    }

    /** Setting text in the visitor's language; empty = default translation. */
    public static function text(string $key): string
    {
        $own = trim((string) setting('chat_' . $key . (locale() === 'ar' ? '_ar' : ''), ''));
        return $own !== '' ? $own : __('chat.default_' . $key);
    }

    public static function contactMode(): string
    {
        $v = (string) setting('chat_ask_contact', 'optional');
        return in_array($v, self::CONTACT_MODES, true) ? $v : 'optional';
    }

    public static function retentionDays(): int
    {
        return max(30, min(730, (int) setting('chat_retention_days', 180)));
    }

    /** @return list<string> */
    public static function quickReplies(): array
    {
        $lines = preg_split('/\R/u', (string) setting('chat_quick_replies', '')) ?: [];
        return array_values(array_slice(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 300), $lines), fn ($l) => $l !== ''), 0, 12));
    }

    // ------------------------------------------------------------------ visitor identity

    /** Tests only. */
    public static function setToken(?string $raw): void
    {
        self::$raw = $raw;
    }

    private static function rawToken(bool $create): ?string
    {
        if (self::$raw !== null) {
            return self::$raw;
        }
        $c = Request::current()?->cookie(self::COOKIE);
        if (is_string($c) && preg_match('/^[a-f0-9]{64}$/', $c)) {
            return self::$raw = $c;
        }
        if (!$create) {
            return null;
        }
        self::$raw = bin2hex(random_bytes(32));
        $req = Request::current();
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            setcookie(self::COOKIE, self::$raw, [
                'expires' => time() + 60 * 86400, 'path' => (($req?->basePath() ?: '') . '/'),
                'secure' => (bool) $req?->isSecure(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        return self::$raw;
    }

    /** @return array<string,mixed>|null the visitor's conversation */
    public static function current(): ?array
    {
        $raw = self::rawToken(false);
        if ($raw === null) {
            return null;
        }
        return Database::instance()->fetch('SELECT * FROM chat_conversations WHERE token_hash = ?', [hash('sha256', $raw)]);
    }

    // ------------------------------------------------------------------ messages

    /** Plain text, without control characters, at most MAX_LENGTH characters. */
    public static function clean(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = (string) preg_replace('/[^\P{C}\n]+/u', '', $body);
        $body = (string) preg_replace("/\n{3,}/", "\n\n", $body);
        return mb_substr(trim($body), 0, self::MAX_LENGTH);
    }

    /**
     * Visitor message (starts the conversation when needed).
     *
     * @param array{name?:string,contact?:string,page?:string} $about
     * @return array<string,mixed> the conversation
     */
    public static function visitorSays(string $body, array $about = []): array
    {
        $body = self::clean($body);
        if ($body === '') {
            throw new ChatException(__('chat.err_empty'));
        }
        $db = Database::instance();
        $conv = self::current();
        $ipHash = hash('sha256', (string) (Request::current()?->ip() ?? '') . '|' . (string) \App\Core\Config::get('app.key', 'bwa'));
        if ($conv === null) {
            if ((int) $db->value('SELECT COUNT(*) FROM chat_conversations WHERE ip_hash = ? AND created_at > NOW() - INTERVAL 1 DAY', [$ipHash]) >= self::MAX_NEW_PER_DAY) {
                throw new ChatException(__('chat.err_too_many'));
            }
            $name = mb_substr(trim((string) ($about['name'] ?? '')), 0, 80);
            $contact = mb_substr(trim((string) ($about['contact'] ?? '')), 0, 120);
            $customer = Auth::customer();
            if ($customer !== null) {
                $name = $name !== '' ? $name : trim((string) ($customer['first_name'] ?? '') . ' ' . (string) ($customer['last_name'] ?? ''));
                $contact = $contact !== '' ? $contact : (string) ($customer['email'] ?? '');
            }
            if (self::contactMode() === 'required' && ($name === '' || $contact === '')) {
                throw new ChatException(__('chat.err_contact'));
            }
            if ($contact !== '' && !filter_var($contact, FILTER_VALIDATE_EMAIL) && !preg_match('/^\+?[0-9 .\-]{8,20}$/', $contact)) {
                throw new ChatException(__('chat.err_contact_format'));
            }
            $raw = self::rawToken(true);
            $id = $db->insert('chat_conversations', [
                'token_hash' => hash('sha256', (string) $raw),
                'customer_id' => $customer !== null ? (int) $customer['id'] : null,
                'name' => $name !== '' ? $name : null,
                'contact' => $contact !== '' ? $contact : null,
                'locale' => locale(),
                'page' => mb_substr((string) ($about['page'] ?? ''), 0, 255) ?: null,
                'status' => 'open',
                'ip_hash' => $ipHash,
                'last_message_at' => date('Y-m-d H:i:s'),
            ]);
            $conv = $db->fetch('SELECT * FROM chat_conversations WHERE id = ?', [$id]);
            StaffNotifier::notify('chat.started', 'chat.manage', __('chat.notify_new', ['name' => $name !== '' ? $name : __('chat.visitor')]), 'chat?id=' . $id, 'chat', $id);
        } elseif (!self::staffOnline()) {
            StaffNotifier::notify('chat.message', 'chat.manage', __('chat.notify_message', ['name' => (string) ($conv['name'] ?: __('chat.visitor'))]), 'chat?id=' . (int) $conv['id'], 'chat', (int) $conv['id'], 1);
        }
        $db->insert('chat_messages', ['conversation_id' => (int) $conv['id'], 'sender' => 'visitor', 'body' => $body]);
        $db->query("UPDATE chat_conversations SET unread_staff = unread_staff + 1, status = 'open', last_message_at = NOW() WHERE id = ?", [(int) $conv['id']]);
        return $db->fetch('SELECT * FROM chat_conversations WHERE id = ?', [(int) $conv['id']]) ?? $conv;
    }

    public static function staffSays(int $conversationId, int $userId, string $body): int
    {
        $body = self::clean($body);
        if ($body === '') {
            throw new ChatException(__('chat.err_empty'));
        }
        $db = Database::instance();
        $id = $db->insert('chat_messages', ['conversation_id' => $conversationId, 'sender' => 'staff', 'user_id' => $userId, 'body' => $body]);
        $db->query("UPDATE chat_conversations SET unread_visitor = unread_visitor + 1, unread_staff = 0, status = 'open', last_message_at = NOW() WHERE id = ?", [$conversationId]);
        self::seen();
        return $id;
    }

    /**
     * @param 'visitor'|'staff' $viewer
     * @return list<array{id:int,from:string,text:string,time:string,author:string}>
     */
    public static function messages(int $conversationId, int $after = 0, string $viewer = 'visitor'): array
    {
        $rows = Database::instance()->fetchAll(
            'SELECT m.id, m.sender, m.body, m.created_at, u.name AS author FROM chat_messages m LEFT JOIN users u ON u.id = m.user_id
              WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id LIMIT 200',
            [$conversationId, max(0, $after)]
        );
        $out = [];
        foreach ($rows as $r) {
            $mine = ($viewer === 'visitor' && $r['sender'] === 'visitor') || ($viewer === 'staff' && $r['sender'] === 'staff');
            $out[] = [
                'id' => (int) $r['id'],
                'from' => $r['sender'] === 'system' ? 'system' : ($mine ? 'me' : 'them'),
                'text' => (string) $r['body'],
                'time' => date('H:i', (int) strtotime((string) $r['created_at'])),
                'author' => $r['sender'] === 'staff' && $viewer === 'staff' ? (string) ($r['author'] ?? '') : '',
            ];
        }
        return $out;
    }

    public static function readByVisitor(int $conversationId): void
    {
        Database::instance()->query('UPDATE chat_conversations SET unread_visitor = 0 WHERE id = ? AND unread_visitor > 0', [$conversationId]);
    }

    public static function readByStaff(int $conversationId): void
    {
        Database::instance()->query('UPDATE chat_conversations SET unread_staff = 0 WHERE id = ? AND unread_staff > 0', [$conversationId]);
    }

    // ------------------------------------------------------------------ team presence

    /** Called while a team member has the chat inbox open. */
    public static function seen(): void
    {
        $last = (int) setting('chat_staff_seen_at', 0);
        if (time() - $last >= 30) {
            SettingsService::set('chat_staff_seen_at', (string) time(), 'chat', 'string');
        }
    }

    public static function staffOnline(): bool
    {
        return time() - (int) setting('chat_staff_seen_at', 0) <= self::ONLINE_SECONDS;
    }

    public static function unreadConversations(): int
    {
        try {
            return (int) Database::instance()->value("SELECT COUNT(*) FROM chat_conversations WHERE unread_staff > 0 AND status = 'open'");
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Retention: conversations without a message for longer than the chosen delay. */
    public static function prune(): int
    {
        return Database::instance()->query('DELETE FROM chat_conversations WHERE COALESCE(last_message_at, created_at) < NOW() - INTERVAL ? DAY', [self::retentionDays()])->rowCount();
    }
}
