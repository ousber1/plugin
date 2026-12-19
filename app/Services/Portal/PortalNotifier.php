<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Settings;
use App\Services\CustomerMailService;
use App\Services\WhatsApp\WaAutomation;

/**
 * Notifications au client du portail : dans l'espace client, par e-mail (file des e-mails clients)
 * et par WhatsApp (automatisation « portal_update », consentement et fenêtre de 24 h respectés).
 * Une clé de dédoublonnage par événement et par canal empêche tout envoi en double ;
 * chaque tentative et son résultat sont journalisés (portal_notifications).
 * Les étapes déjà annoncées par les modules existants (production, livraison) sont marquées « covered ».
 */
final class PortalNotifier
{
    public const EVENTS = ['request_received', 'quote_ready', 'quote_reminder', 'deposit_required', 'payment_received', 'payment_rejected', 'proof_ready',
        'proof_approved', 'production_started', 'ready', 'dispatched', 'completed', 'status_update', 'message', 'account_verify', 'password_reset', 'invitation'];

    /** Événements dont l'e-mail / le WhatsApp sont déjà envoyés par le module de production. */
    private const PRODUCTION_EVENTS = ['production_started' => ['production'], 'ready' => ['ready'], 'dispatched' => ['delivery'], 'completed' => ['completed']];

    public static function template(string $event, string $lang): ?array
    {
        $db = Portal::db();
        $t = $db->fetch('SELECT * FROM portal_message_templates WHERE event = ? AND lang = ?', [$event, $lang])
            ?: $db->fetch("SELECT * FROM portal_message_templates WHERE event = ? AND lang = 'fr'", [$event]);
        return $t ?: null;
    }

    public static function fill(string $text, array $vars): string
    {
        $out = preg_replace_callback('/\{([a-z_]+)\}/', static fn($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text);
        return trim((string) preg_replace('/[ \t]+/', ' ', (string) $out));
    }

    /**
     * Notifie le client d'une demande sur tous ses canaux actifs.
     * $suffix distingue deux occurrences légitimes du même événement (nouveau devis, autre paiement…).
     * Retourne [canal => statut].
     */
    public static function event(int $requestId, string $event, array $vars = [], string $suffix = ''): array
    {
        try {
            return self::dispatch($requestId, $event, $vars, $suffix);
        } catch (\Throwable $e) {
            Logger::error('Portail : notification « ' . $event . ' » (demande ' . $requestId . ') : ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }

    private static function dispatch(int $requestId, string $event, array $vars, string $suffix): array
    {
        $db = Portal::db();
        $r = $db->fetch('SELECT r.*, pc.lang, pc.notify_email, pc.notify_whatsapp, pc.notify_inapp, pc.id AS pc_id, c.full_name, c.company_name
            FROM portal_order_requests r JOIN portal_customers pc ON pc.id = r.portal_customer_id JOIN customers c ON c.id = r.customer_id WHERE r.id = ?', [$requestId]);
        if (!$r) {
            return [];
        }
        $lang = $r['lang'] === 'ar' ? 'darija' : 'fr';
        $tpl = self::template($event, $lang);
        if (!$tpl || !(int) $tpl['is_enabled']) {
            return ['all' => 'disabled'];
        }
        $vars += ['customer_name' => trim((string) $r['full_name']) ?: (string) $r['company_name'], 'number' => $r['number'],
            'status' => Portal::label((string) $r['status']), 'url' => url('client/orders/' . $r['tracking_token']), 'message' => '', 'amount' => '', 'balance' => '', 'deposit' => ''];
        $subject = mb_substr(self::fill((string) $tpl['subject'], $vars), 0, 190);
        $body = self::fill((string) $tpl['body'], $vars);
        $key = mb_substr('r' . $requestId . ':' . $event . ($suffix !== '' ? ':' . $suffix : ''), 0, 120);
        $out = [];
        $log = static function (string $channel, string $status, ?string $result) use ($db, $r, $requestId, $event, $key, $subject, $body): bool {
            $before = (int) $db->fetchColumn('SELECT COUNT(*) FROM portal_notifications WHERE dedup_key = ? AND channel = ?', [$key, $channel]);
            if ($before > 0) {
                return false;
            }
            $db->query('INSERT IGNORE INTO portal_notifications (portal_customer_id, request_id, event, channel, dedup_key, title, body, status, result) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$r['pc_id'], $requestId, $event, $channel, $key, $subject, $body, $status, $result !== null ? mb_substr($result, 0, 255) : null]);
            return true;
        };
        $exists = static fn(string $channel): bool => (bool) $db->fetchColumn('SELECT 1 FROM portal_notifications WHERE dedup_key = ? AND channel = ?', [$key, $channel]);

        // 1. Espace client (toujours journalisé : c'est aussi l'historique visible par le client)
        if (!$exists('inapp')) {
            $log('inapp', (int) $r['notify_inapp'] ? 'sent' : 'skipped', (int) $r['notify_inapp'] ? null : 'désactivé par le client');
            $out['inapp'] = 'sent';
        } else {
            return ['duplicate' => $key];
        }

        // 2. E-mail
        if (!$exists('email')) {
            if (!(int) $r['notify_email']) {
                $log('email', 'skipped', 'désactivé par le client');
                $out['email'] = 'skipped';
            } elseif (self::covered($r, $event, 'email')) {
                $log('email', 'covered', 'avis envoyé par le module de production');
                $out['email'] = 'covered';
            } else {
                $mailId = CustomerMailService::queue((int) $r['customer_id'], mb_substr('portal:' . $event . ($suffix !== '' ? ':' . $suffix : ''), 0, 50), 'portal_request', $requestId, $subject);
                $log('email', $mailId ? 'queued' : 'skipped', $mailId ? 'mail#' . $mailId : 'e-mails clients désactivés ou adresse absente');
                $out['email'] = $mailId ? 'queued' : 'skipped';
            }
        }

        // 3. WhatsApp
        if (!$exists('whatsapp')) {
            if (!(int) $r['notify_whatsapp']) {
                $log('whatsapp', 'skipped', 'désactivé par le client');
                $out['whatsapp'] = 'skipped';
            } elseif (self::covered($r, $event, 'whatsapp')) {
                $log('whatsapp', 'covered', 'avis envoyé par l\'automatisation de production');
                $out['whatsapp'] = 'covered';
            } else {
                try {
                    $res = WaAutomation::fire('portal_update', (int) $r['customer_id'], $r['number'] . ':' . $event, ['message' => $body, 'url' => $vars['url']] + $vars,
                        $body . "\n" . $vars['url']);
                } catch (\Throwable $e) {
                    $res = $e->getMessage();
                }
                $status = $res === 'envoyé' ? 'sent' : ($res === 'inactive' ? 'skipped' : 'failed');
                $log('whatsapp', $status, $res === 'inactive' ? 'automatisation WhatsApp inactive' : $res);
                $out['whatsapp'] = $status;
            }
        }
        return $out;
    }

    private static function covered(array $r, string $event, string $channel): bool
    {
        if (!isset(self::PRODUCTION_EVENTS[$event]) || !$r['production_order_id']) {
            return false;
        }
        $db = Portal::db();
        if ($channel === 'email') {
            foreach (self::PRODUCTION_EVENTS[$event] as $st) {
                if ($db->fetchColumn("SELECT 1 FROM customer_emails WHERE entity_type = 'production_order' AND entity_id = ? AND event = ?", [$r['production_order_id'], 'status_' . $st])) {
                    return true;
                }
            }
            return false;
        }
        $a = WaAutomation::get('production_status');
        return $a && (int) $a['is_enabled'] === 1;
    }

    /** Corps de l'e-mail (appelé par la file des e-mails clients). */
    public static function composeMail(array $m): string
    {
        $db = Portal::db();
        $n = $db->fetch("SELECT * FROM portal_notifications WHERE channel = 'email' AND result = ?", ['mail#' . $m['id']]);
        $r = $db->fetch('SELECT number, tracking_token, title FROM portal_order_requests WHERE id = ?', [$m['entity_id']]);
        if (!$n || !$r) {
            throw new \RuntimeException('Notification du portail introuvable.');
        }
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<p style="font-size:15px;line-height:1.55;margin:0 0 14px"><strong>' . nl2br($h($n['body'])) . '</strong></p>';
        $html .= CustomerMailService::table([['Commande', $r['number']], ['Objet', $r['title']]]);
        $html .= CustomerMailService::button(url('client/orders/' . $r['tracking_token']), 'Ouvrir mon espace client');
        return $html;
    }

    /** E-mails de compte (vérification, mot de passe, invitation) : envoi direct, journalisé. */
    public static function accountMail(int $pcId, string $event, string $link): bool
    {
        $db = Portal::db();
        $pc = $db->fetch('SELECT pc.*, c.full_name FROM portal_customers pc JOIN customers c ON c.id = pc.customer_id WHERE pc.id = ?', [$pcId]);
        if (!$pc) {
            return false;
        }
        $tpl = self::template($event, $pc['lang'] === 'ar' ? 'darija' : 'fr');
        $vars = ['customer_name' => $pc['full_name'], 'url' => $link];
        $subject = self::fill((string) ($tpl['subject'] ?? 'HO CREATIVE'), $vars);
        $body = self::fill((string) ($tpl['body'] ?? ''), $vars);
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $html = '<p style="font-size:15px;line-height:1.55">Bonjour ' . $h($pc['full_name']) . ',</p><p style="font-size:15px;line-height:1.55">' . nl2br($h($body)) . '</p>'
            . CustomerMailService::button($link, $event === 'account_verify' ? 'Confirmer mon adresse' : 'Choisir mon mot de passe')
            . '<p style="color:#777;font-size:12px">Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message.</p>';
        $ok = false;
        $err = null;
        try {
            if (defined('HOC_TESTING')) {
                throw new \RuntimeException('envoi désactivé pendant les tests');
            }
            $mailer = new Mailer();
            $ok = $mailer->send((string) $pc['email'], $subject, Mailer::template($subject, $html));
            $err = $ok ? null : ($mailer->lastError() ?: 'envoi impossible');
        } catch (\Throwable $e) {
            $err = $e->getMessage();
        }
        $db->query('INSERT IGNORE INTO portal_notifications (portal_customer_id, request_id, event, channel, dedup_key, title, body, status, result) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?)',
            [$pcId, $event, 'email', 'acct:' . $pcId . ':' . $event . ':' . bin2hex(random_bytes(4)), $subject, $body, $ok ? 'sent' : 'failed', $err !== null ? mb_substr($err, 0, 255) : null]);
        return $ok;
    }

    public static function inbox(int $pcId, int $limit = 50): array
    {
        return Portal::db()->fetchAll("SELECT n.*, r.tracking_token, r.number FROM portal_notifications n LEFT JOIN portal_order_requests r ON r.id = n.request_id
            WHERE n.portal_customer_id = ? AND n.channel = 'inapp' ORDER BY n.id DESC LIMIT " . max(1, min(200, $limit)), [$pcId]);
    }

    public static function unread(int $pcId): int
    {
        return (int) Portal::db()->fetchColumn("SELECT COUNT(*) FROM portal_notifications WHERE portal_customer_id = ? AND channel = 'inapp' AND status = 'sent' AND read_at IS NULL", [$pcId]);
    }

    public static function markRead(int $pcId): void
    {
        Portal::db()->query("UPDATE portal_notifications SET read_at = NOW() WHERE portal_customer_id = ? AND channel = 'inapp' AND read_at IS NULL", [$pcId]);
    }

    public static function log(int $requestId): array
    {
        return Portal::db()->fetchAll('SELECT * FROM portal_notifications WHERE request_id = ? ORDER BY id DESC LIMIT 200', [$requestId]);
    }

    /** Tâche planifiée : relance des devis sans réponse. */
    public static function runDue(): string
    {
        if (!Portal::tablesExist()) {
            return 'portail non installé';
        }
        $hours = max(1, (int) Settings::get('portal_quote_reminder_hours', 48));
        $rows = Portal::db()->fetchAll("SELECT r.id, q.number, q.total FROM portal_order_requests r JOIN quotations q ON q.id = r.quotation_id
            WHERE r.status IN ('quote_sent','awaiting_approval') AND r.quote_reminded_at IS NULL AND q.status IN ('sent','pending')
              AND (q.valid_until IS NULL OR q.valid_until >= CURDATE())
              AND (SELECT MAX(h.created_at) FROM portal_order_status_history h WHERE h.request_id = r.id AND h.to_status = 'quote_sent') < (NOW() - INTERVAL ? HOUR)
            LIMIT 50", [$hours]);
        foreach ($rows as $r) {
            Portal::db()->query('UPDATE portal_order_requests SET quote_reminded_at = NOW() WHERE id = ?', [$r['id']]);
            self::event((int) $r['id'], 'quote_reminder', ['amount' => Portal::money((float) $r['total'])], (string) $r['number']);
        }
        return count($rows) . ' relance(s)';
    }
}
