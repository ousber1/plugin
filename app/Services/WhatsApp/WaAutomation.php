<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;
use App\Services\CustomerService;
use App\Services\NotificationService;
use App\Services\TrackingService;

/**
 * Automatisations WhatsApp, conformes aux règles de Meta :
 *  - réponses au client (bienvenue, hors horaires) : seulement quand le client vient d'écrire (fenêtre de 24 h) et s'il n'a pas dit STOP ;
 *  - notifications à l'initiative de l'agence (commande, production, rappel…) : seulement si le contact a donné son consentement
 *    (consent = opted_in) ; texte libre dans la fenêtre de 24 h, sinon modèle approuvé par Meta ; sinon rien n'est envoyé.
 *  - chaque évènement n'est envoyé qu'une fois (clé unique automation_code + automation_ref).
 */
final class WaAutomation
{
    public const VARIABLES = [
        'customer_name' => 'Nom du client', 'number' => 'Numéro du document', 'total' => 'Montant TTC', 'status' => 'Statut',
        'tracking_url' => 'Lien de suivi', 'balance' => 'Reste à payer', 'due_date' => 'Échéance', 'company' => 'Nom de l\'agence',
        'proof_url' => 'Lien de validation (BAT)', 'version' => 'Version de la maquette', 'deadline' => 'Date limite de validation',
    ];

    public static function all(): array
    {
        return Database::instance()->fetchAll('SELECT * FROM wa_automations ORDER BY id');
    }

    public static function get(string $code): ?array
    {
        return Database::instance()->fetch('SELECT * FROM wa_automations WHERE code = ?', [$code]) ?: null;
    }

    public static function save(string $code, array $in, int $userId): void
    {
        $a = self::get($code) ?? throw new \DomainException('Automatisation inconnue.');
        $params = implode(',', array_values(array_filter(array_map('trim', explode(',', (string) ($in['template_params'] ?? ''))),
            static fn($p) => isset(self::VARIABLES[$p]))));
        $tpl = trim((string) ($in['template'] ?? ''));
        [$tname, $tlang] = $tpl !== '' && str_contains($tpl, '|') ? explode('|', $tpl, 2) : [null, null];
        Database::instance()->update('wa_automations', [
            'is_enabled' => !empty($in['is_enabled']) ? 1 : 0,
            'message_text' => mb_substr(trim((string) ($in['message_text'] ?? '')), 0, 2000) ?: null,
            'template_name' => $tname ? mb_substr($tname, 0, 100) : null, 'template_language' => $tlang ? mb_substr($tlang, 0, 15) : null,
            'template_params' => $params ?: null, 'delay_days' => max(0, min(60, (int) ($in['delay_days'] ?? $a['delay_days']))), 'updated_by' => $userId,
        ], 'code = :c', ['c' => $code]);
    }

    /* ------------------------------------------------------------------ Réponses aux messages entrants */

    public static function onInbound(int $convId, bool $newContact, int $messageId): void
    {
        $conv = WaInbox::find($convId);
        if (!$conv) {
            return;
        }
        if ($newContact && !$conv['customer_id'] && ($a = self::get('new_customer')) && $a['is_enabled']) {
            NotificationService::create('wa_new_contact', 'Nouveau contact WhatsApp', WaPhone::format((string) $conv['wa_id']) . ($conv['profile_name'] ? ' — ' . $conv['profile_name'] : '')
                . ' n\'est rattaché à aucune fiche client.', 'whatsapp?c=' . $convId, 'info', null, null, 'wa_new_' . $convId, 'wa_conversation', $convId);
        }
        if ($conv['consent'] === 'opted_out') {
            return;
        }
        if (!self::isOpen()) {
            $a = self::get('business_hours');
            if ($a && $a['is_enabled'] && $a['message_text']) {
                self::reply($conv, $a, 'conv:' . $convId . ':' . date('Y-m-d'));
                return;
            }
        }
        if ($newContact && ($a = self::get('welcome')) && $a['is_enabled'] && $a['message_text']) {
            self::reply($conv, $a, 'conv:' . $convId);
        }
    }

    private static function reply(array $conv, array $a, string $ref): void
    {
        try {
            WaSender::sendText((int) $conv['id'], self::fill((string) $a['message_text'], self::baseVars($conv)),
                ['automation_code' => $a['code'], 'automation_ref' => $ref, 'defer' => true]);
            Database::instance()->query('UPDATE wa_automations SET last_run_at = NOW() WHERE id = ?', [$a['id']]);
        } catch (\DomainException) {
            // déjà envoyé pour cette référence
        }
    }

    /** L'agence est-elle ouverte maintenant ? (réglage wa_business_hours, jours ISO 1 = lundi) */
    public static function isOpen(?int $ts = null): bool
    {
        $ts ??= time();
        $hours = Settings::get('wa_business_hours', []);
        $day = $hours[(string) date('N', $ts)] ?? null;
        if (!is_array($day) || count($day) !== 2) {
            return false;
        }
        $now = date('H:i', $ts);
        return $now >= (string) $day[0] && $now < (string) $day[1];
    }

    /* ------------------------------------------------------------------ Notifications à l'initiative de l'agence */

    /**
     * Déclenche une automatisation pour un client. Retourne le résultat (« envoyé », ou la raison de l'absence d'envoi).
     * $ref identifie l'évènement (ex. « production:12:ready ») : jamais deux fois le même.
     */
    public static function fire(string $code, int $customerId, string $ref, array $vars, ?string $text = null): string
    {
        $a = self::get($code);
        if (!$a || !$a['is_enabled'] || !WaAccounts::default()) {
            return 'inactive';
        }
        $conv = WaInbox::conversationForCustomer($customerId);
        if (!$conv) {
            return 'pas de numéro WhatsApp';
        }
        $conv = WaInbox::find((int) $conv['id']);
        if ($conv['consent'] !== 'opted_in') {
            return 'pas de consentement';
        }
        $vars += self::baseVars($conv);
        $opt = ['automation_code' => $code, 'automation_ref' => mb_substr($ref, 0, 80), 'defer' => true];
        try {
            // $text : message déjà rédigé par l'appelant (ex. modèles du portail client en français / darija)
            if (WaInbox::inWindow($conv) && ($text !== null || $a['message_text'])) {
                WaSender::sendText((int) $conv['id'], $text ?? self::fill((string) $a['message_text'], $vars), $opt);
            } elseif ($a['template_name']) {
                $tpl = Database::instance()->fetch("SELECT id FROM wa_templates WHERE account_id = ? AND name = ? AND language = ? AND status = 'APPROVED'",
                    [$conv['account_id'], $a['template_name'], $a['template_language']]);
                if (!$tpl) {
                    return 'modèle non approuvé';
                }
                $params = [];
                foreach (array_filter(explode(',', (string) $a['template_params'])) as $k) {
                    $params[] = (string) ($vars[$k] ?? '-') ?: '-';
                }
                WaSender::sendTemplate((int) $conv['id'], (int) $tpl['id'], $params, $opt);
            } else {
                return 'hors fenêtre de 24 h et aucun modèle';
            }
        } catch (\DomainException $e) {
            return $e->getMessage();
        }
        Database::instance()->query('UPDATE wa_automations SET last_run_at = NOW() WHERE id = ?', [$a['id']]);
        return 'envoyé';
    }

    private static function baseVars(array $conv): array
    {
        return ['customer_name' => WaInbox::displayName($conv), 'company' => (string) Settings::get('company_name', 'HO CREATIVE')];
    }

    public static function fill(string $text, array $vars): string
    {
        return (string) preg_replace_callback('/\{(\w+)\}/', static fn($m) => array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0], $text);
    }

    private static function safe(callable $fn, string $what): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Logger::error('Automatisation WhatsApp (' . $what . ') : ' . $e->getMessage());
        }
    }

    /** Ordre de production : avancement / prête à retirer. */
    public static function productionStatus(int $poId, string $status): void
    {
        self::safe(static function () use ($poId, $status): void {
            $po = Database::instance()->fetch('SELECT id, number, customer_id FROM production_orders WHERE id = ?', [$poId]);
            if (!$po || !$po['customer_id']) {
                return;
            }
            $vars = ['number' => $po['number'], 'status' => status_map('production')[$status][0] ?? $status, 'tracking_url' => TrackingService::productionUrl($poId)];
            if ($status === 'ready') {
                self::fire('ready_pickup', (int) $po['customer_id'], 'production:' . $poId . ':ready', $vars);
            } elseif (in_array($status, ['production', 'delivery', 'completed'], true)) {
                self::fire('production_status', (int) $po['customer_id'], 'production:' . $poId . ':' . $status, $vars);
            }
        }, 'production ' . $poId);
    }

    /** Bon de commande créé (devis converti). */
    public static function orderConfirmation(int $salesOrderId): void
    {
        self::safe(static function () use ($salesOrderId): void {
            $so = Database::instance()->fetch('SELECT id, number, customer_id, total FROM sales_orders WHERE id = ?', [$salesOrderId]);
            if ($so) {
                self::fire('order_confirmation', (int) $so['customer_id'], 'sales_order:' . $so['id'], ['number' => $so['number'], 'total' => money((float) $so['total'])]);
            }
        }, 'commande ' . $salesOrderId);
    }

    /** Tâche planifiée : relances de devis, rappels de paiement, demandes d'avis, relances agents. */
    public static function runScheduled(): string
    {
        $db = Database::instance();
        $out = [];
        if (($a = self::get('quotation_followup')) && $a['is_enabled']) {
            $n = 0;
            foreach ($db->fetchAll("SELECT id, number, customer_id, total FROM quotations WHERE deleted_at IS NULL AND status IN ('sent','pending')
                    AND issue_date <= CURDATE() - INTERVAL ? DAY AND (valid_until IS NULL OR valid_until >= CURDATE()) LIMIT 100", [(int) $a['delay_days']]) as $q) {
                $n += self::fire('quotation_followup', (int) $q['customer_id'], 'quotation:' . $q['id'], ['number' => $q['number'], 'total' => money((float) $q['total'])]) === 'envoyé' ? 1 : 0;
            }
            $out[] = $n . ' relance(s) de devis';
        }
        if (($a = self::get('payment_reminder')) && $a['is_enabled']) {
            $n = 0;
            foreach ($db->fetchAll("SELECT id, number, customer_id, balance_due, due_date FROM invoices WHERE status IN ('unpaid','partial','overdue') AND balance_due > 0
                    AND due_date IS NOT NULL AND due_date <= CURDATE() - INTERVAL ? DAY LIMIT 100", [(int) $a['delay_days']]) as $i) {
                // Un rappel par facture et par semaine au plus
                $n += self::fire('payment_reminder', (int) $i['customer_id'], 'invoice:' . $i['id'] . ':' . date('o-W'),
                    ['number' => $i['number'], 'balance' => money((float) $i['balance_due']), 'due_date' => date('d/m/Y', strtotime((string) $i['due_date']))]) === 'envoyé' ? 1 : 0;
            }
            $out[] = $n . ' rappel(s) de paiement';
        }
        if (($a = self::get('feedback')) && $a['is_enabled']) {
            $n = 0;
            foreach ($db->fetchAll("SELECT id, number, customer_id FROM deliveries WHERE status = 'delivered' AND delivered_at IS NOT NULL
                    AND delivered_at <= NOW() - INTERVAL ? DAY AND delivered_at > NOW() - INTERVAL ? DAY LIMIT 100", [(int) $a['delay_days'], (int) $a['delay_days'] + 7]) as $d) {
                $n += self::fire('feedback', (int) $d['customer_id'], 'delivery:' . $d['id'], ['number' => $d['number']]) === 'envoyé' ? 1 : 0;
            }
            $out[] = $n . ' demande(s) d\'avis';
        }
        $out[] = WaInbox::notifyDueFollowups();
        return implode(', ', $out);
    }
}
