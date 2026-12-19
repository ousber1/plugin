<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Settings;

/**
 * E-mails automatiques aux clients : avancement de la production, expédition et livraison.
 * Les e-mails sont mis en file (customer_emails, un seul par événement et par document)
 * puis envoyés après l'affichage de la page ou par les tâches planifiées : un serveur
 * SMTP lent ne bloque jamais la caisse ni la production.
 */
final class CustomerMailService
{
    public const DELIVERY_EVENTS = [
        'delivery_shipped'   => 'Votre commande est en route',
        'delivery_delivered' => 'Votre commande a été livrée',
    ];

    private static bool $flushRegistered = false;

    public static function enabled(): bool
    {
        return (bool) Settings::get('customer_email_enabled', true);
    }

    /** Statuts de production qui déclenchent un e-mail au client. */
    public static function productionStatuses(): array
    {
        $v = Settings::get('customer_email_statuses', ['production', 'ready', 'delivery', 'completed']);
        if (is_string($v)) {
            $v = json_decode($v, true);
        }
        return is_array($v) ? array_values(array_intersect($v, array_keys(TrackingService::CUSTOMER_STEPS))) : [];
    }

    /** Adresse e-mail utilisable du client (jamais le client comptoir). */
    public static function customerEmail(int $customerId): ?string
    {
        $c = Database::instance()->fetch('SELECT email, is_walk_in FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]);
        if (!$c || (int) $c['is_walk_in'] === 1) {
            return null;
        }
        $email = trim((string) $c['email']);
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Met un e-mail en file. Retourne l'id, ou null si désactivé / pas d'adresse / déjà envoyé
     * pour cet événement (un client ne reçoit jamais deux fois le même avis).
     */
    public static function queue(int $customerId, string $event, string $entityType, int $entityId, string $subject): ?int
    {
        if (!self::enabled()) {
            return null;
        }
        $email = self::customerEmail($customerId);
        if ($email === null) {
            return null;
        }
        $db = Database::instance();
        $db->query(
            'INSERT IGNORE INTO customer_emails (customer_id, event, entity_type, entity_id, to_email, subject, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$customerId, $event, $entityType, $entityId, $email, mb_substr($subject, 0, 190), Auth::id()]
        );
        $id = (int) $db->pdo()->lastInsertId();
        if ($id > 0) {
            self::flushAfterResponse();
        }
        return $id ?: null;
    }

    /** Avis de changement de statut d'un ordre de production. */
    public static function productionStatus(int $productionId, string $status): ?int
    {
        if (!in_array($status, self::productionStatuses(), true)) {
            return null;
        }
        $po = Database::instance()->fetch('SELECT id, number, customer_id FROM production_orders WHERE id = ?', [$productionId]);
        if (!$po) {
            return null;
        }
        return self::queue((int) $po['customer_id'], 'status_' . $status, 'production_order', $productionId,
            TrackingService::CUSTOMER_STEPS[$status][0] . ' — commande ' . $po['number']);
    }

    /** Avis d'expédition / de livraison d'un bon de livraison. */
    public static function delivery(int $noteId, string $event): ?int
    {
        if (!isset(self::DELIVERY_EVENTS[$event]) || !(bool) Settings::get('customer_email_delivery', true)) {
            return null;
        }
        $dn = Database::instance()->fetch('SELECT id, number, customer_id FROM deliveries WHERE id = ?', [$noteId]);
        return $dn ? self::queue((int) $dn['customer_id'], $event, 'delivery', $noteId, self::DELIVERY_EVENTS[$event] . ' — ' . $dn['number']) : null;
    }

    /** Envoi immédiat demandé depuis la fiche (bouton « Envoyer par e-mail »). */
    public static function sendManual(string $entityType, int $entityId, ?string $to = null): void
    {
        $db = Database::instance();
        $row = $entityType === 'delivery'
            ? $db->fetch('SELECT id, number, customer_id, status FROM deliveries WHERE id = ?', [$entityId])
            : $db->fetch('SELECT id, number, customer_id, status FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$entityId]);
        if (!$row) {
            throw new \DomainException('Document introuvable.');
        }
        $to = trim((string) $to) ?: self::customerEmail((int) $row['customer_id']);
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException('Adresse e-mail du client absente ou invalide : renseignez-la dans la fiche client ou saisissez-la.');
        }
        $event = $entityType === 'delivery' ? 'manual_delivery' : 'manual_status';
        $subject = $entityType === 'delivery' ? 'Bon de livraison ' . $row['number'] : 'Suivi de votre commande ' . $row['number'];
        $id = $db->insert('customer_emails', [
            'customer_id' => $row['customer_id'], 'event' => $event . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(2)),
            'entity_type' => $entityType, 'entity_id' => $entityId, 'to_email' => $to, 'subject' => $subject, 'created_by' => Auth::id(),
        ]);
        if (!self::deliver((int) $id)) {
            throw new \DomainException('Envoi refusé par le serveur e-mail : ' . ($db->fetchColumn('SELECT error FROM customer_emails WHERE id = ?', [$id]) ?: 'erreur inconnue'));
        }
    }

    /** Envoie les e-mails en attente. */
    public static function processPending(int $limit = 30): string
    {
        $db = Database::instance();
        $ids = array_column($db->fetchAll("SELECT id FROM customer_emails WHERE status = 'pending' ORDER BY id LIMIT " . (int) $limit), 'id');
        $ok = 0;
        foreach ($ids as $id) {
            $ok += self::deliver((int) $id) ? 1 : 0;
        }
        return $ok . ' envoyé(s) sur ' . count($ids);
    }

    /** Envoi après la réponse HTTP (une fois par requête). */
    public static function flushAfterResponse(): void
    {
        if (self::$flushRegistered || PHP_SAPI === 'cli') {
            return;
        }
        self::$flushRegistered = true;
        register_shutdown_function(static function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);
            try {
                self::processPending(10);
            } catch (\Throwable $e) {
                Logger::error('E-mails clients : ' . $e->getMessage());
            }
        });
    }

    /** Envoie un e-mail de la file. Une seule tentative (pas de doublon en cas d'erreur SMTP). */
    public static function deliver(int $id): bool
    {
        $db = Database::instance();
        // Réservation : un autre processus ne peut pas envoyer le même e-mail
        if ($db->query("UPDATE customer_emails SET status = 'skipped', error = 'envoi en cours' WHERE id = ? AND status = 'pending'", [$id])->rowCount() !== 1) {
            return false;
        }
        $m = $db->fetch('SELECT * FROM customer_emails WHERE id = ?', [$id]);
        try {
            [$html, $attachments] = self::compose($m);
        } catch (\Throwable $e) {
            $db->query("UPDATE customer_emails SET status = 'skipped', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 255), $id]);
            return false;
        }
        $mailer = new Mailer();
        $replyTo = (string) Settings::get('business_email', '');
        $sent = $mailer->send((string) $m['to_email'], (string) $m['subject'], $html, $attachments, filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : null);
        if ($sent) {
            $db->query("UPDATE customer_emails SET status = 'sent', error = NULL, sent_at = NOW() WHERE id = ?", [$id]);
            return true;
        }
        $err = mb_substr($mailer->lastError() ?: 'erreur inconnue', 0, 255);
        $db->query("UPDATE customer_emails SET status = 'failed', error = ? WHERE id = ?", [$err, $id]);
        Logger::error('E-mail client non envoyé à ' . $m['to_email'] . ' : ' . $err);
        NotificationService::create('customer_email_failed', 'E-mail au client non envoyé', $m['subject'] . ' (' . $m['to_email'] . ') : ' . $err,
            match ($m['entity_type']) { 'delivery' => 'deliveries/', 'client_proof' => 'proofs/', 'portal_request' => 'portal/requests/', default => 'production/' } . $m['entity_id'], 'warning',
            null, null, 'customer_email_failed:' . $id, $m['entity_type'], (int) $m['entity_id']);
        return false;
    }

    /** Corps HTML et pièces jointes d'un e-mail de la file. */
    private static function compose(array $m): array
    {
        $db = Database::instance();
        $customer = $db->fetch('SELECT full_name, company_name FROM customers WHERE id = ?', [$m['customer_id']]);
        $name = trim((string) ($customer['full_name'] ?? '')) ?: (string) ($customer['company_name'] ?? '');
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $attachments = [];
        $p = static fn(string $t) => '<p style="font-size:15px;line-height:1.55;margin:0 0 14px">' . $t . '</p>';
        $body = $p('Bonjour ' . $h($name) . ',');

        if ($m['entity_type'] === 'portal_request') {
            $body .= \App\Services\Portal\PortalNotifier::composeMail($m);
        } elseif ($m['entity_type'] === 'client_proof') {
            [$extra, $attachments] = \App\Services\Proof\ProofMail::compose($m);
            $body .= $extra;
        } elseif ($m['entity_type'] === 'production_order') {
            $po = $db->fetch('SELECT * FROM production_orders WHERE id = ?', [$m['entity_id']]);
            if (!$po) {
                throw new \RuntimeException('Ordre de production supprimé.');
            }
            $status = str_starts_with((string) $m['event'], 'status_') ? substr((string) $m['event'], 7) : (string) $po['status'];
            $step = TrackingService::CUSTOMER_STEPS[$status] ?? ['Suivi', 'Voici l\'état d\'avancement de votre commande.'];
            $body .= $p('<strong>' . $h($step[1]) . '</strong>');
            $rows = [['Commande', $po['number']], ['Travail', $po['title']], ['Étape', $step[0]]];
            if ($po['deadline'] && !in_array($status, ['ready', 'delivery', 'completed'], true)) {
                $rows[] = ['Date prévue', format_date($po['deadline'], true)];
            }
            $body .= self::table($rows);
            $body .= self::button(TrackingService::productionUrl((int) $po['id']), 'Suivre ma commande');
            if ($status === 'ready') {
                $addr = trim(setting('business_address', '') . ' ' . setting('business_city', ''));
                if ($addr !== '') {
                    $body .= $p('Adresse de retrait : ' . $h($addr));
                }
            }
        } else {
            $dn = $db->fetch('SELECT * FROM deliveries WHERE id = ?', [$m['entity_id']]);
            if (!$dn) {
                throw new \RuntimeException('Bon de livraison supprimé.');
            }
            $intro = match (true) {
                str_starts_with((string) $m['event'], 'delivery_shipped') => 'Votre commande a quitté notre atelier et est en cours de livraison.',
                str_starts_with((string) $m['event'], 'delivery_delivered') => 'Votre commande a été livrée. Vous trouverez le bon de livraison en pièce jointe.',
                default => 'Vous trouverez ci-joint le bon de livraison de votre commande.',
            };
            $body .= $p('<strong>' . $h($intro) . '</strong>');
            $rows = [['Bon de livraison', $dn['number']], ['Date', format_date($dn['delivery_date'])], ['Statut', status_map('delivery')[$dn['status']][0] ?? $dn['status']]];
            if ($dn['driver_name']) {
                $rows[] = ['Livreur', $dn['driver_name']];
            }
            if ($dn['status'] === 'delivered' && $dn['recipient_name']) {
                $rows[] = ['Réceptionné par', $dn['recipient_name'] . ' le ' . format_date($dn['delivered_at'], true)];
            }
            $body .= self::table($rows);
            $body .= self::button(TrackingService::url((string) $dn['tracking_token']), 'Suivre la livraison');
            $wantPdf = !str_starts_with((string) $m['event'], 'delivery_shipped') && (bool) Settings::get('customer_email_attach_pdf', true);
            if ($wantPdf) {
                $attachments[] = ['name' => 'bon-livraison-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $dn['number']) . '.pdf',
                    'content' => DeliveryNoteService::pdf((int) $dn['id']), 'mime' => 'application/pdf'];
            }
        }
        $contact = array_filter([setting('business_phone', ''), setting('business_email', '')]);
        $body .= $p('Merci pour votre confiance.<br>' . $h(setting('business_name', 'HO CREATIVE')) . ($contact ? '<br><span style="color:#666">' . $h(implode(' · ', $contact)) . '</span>' : ''));
        return [Mailer::template((string) $m['subject'], $body), $attachments];
    }

    public static function table(array $rows): string
    {
        $h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $out = '<table style="border-collapse:collapse;margin:0 0 16px;font-size:14px">';
        foreach ($rows as [$k, $v]) {
            $out .= '<tr><td style="padding:4px 14px 4px 0;color:#666">' . $h($k) . '</td><td style="padding:4px 0;font-weight:600">' . $h($v) . '</td></tr>';
        }
        return $out . '</table>';
    }

    public static function button(string $href, string $label): string
    {
        return '<p style="margin:0 0 18px"><a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8')
            . '" style="display:inline-block;background:#0b0b0c;color:#fff;padding:11px 20px;border-radius:8px;text-decoration:none;font-weight:600">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></p>';
    }

    /** Historique des e-mails d'un document. */
    public static function history(string $entityType, int $entityId): array
    {
        return Database::instance()->fetchAll('SELECT * FROM customer_emails WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC LIMIT 30', [$entityType, $entityId]);
    }
}
