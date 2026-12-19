<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Auth;
use App\Core\AuditLog;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Services\NotificationService;
use App\Services\ProductionService;
use App\Services\QuotationService;

/**
 * Cycle de vie d'une demande en ligne :
 * demande → devis POS (quotations) → accord du client → UN bon de commande POS (sales_orders)
 * → acompte → ordre de production (BAT, fabrication) → prêt / livraison → terminé.
 * Aucune commande parallèle : le portail ne fait que relier et suivre les documents du POS.
 */
final class PortalOrders
{
    /** Événement client envoyé lors d'un passage à ce statut. */
    private const STATUS_EVENTS = [
        'proof_sent' => 'proof_ready', 'approved_production' => 'proof_approved', 'production' => 'production_started',
        'ready' => 'ready', 'out_for_delivery' => 'dispatched', 'completed' => 'completed',
    ];

    public static function find(int $id): ?array
    {
        return Portal::db()->fetch('SELECT r.*, c.full_name, c.company_name, c.phone, c.email AS customer_email, pc.email AS portal_email, pc.lang AS portal_lang,
                u.full_name AS assigned_name
            FROM portal_order_requests r JOIN customers c ON c.id = r.customer_id JOIN portal_customers pc ON pc.id = r.portal_customer_id
            LEFT JOIN users u ON u.id = r.assigned_to WHERE r.id = ?', [$id]) ?: null;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('op.err.not_found'));
    }

    /** Demande d'un client par son jeton (isolation stricte entre clients). */
    public static function forCustomer(string $token, int $pcId): ?array
    {
        $r = Portal::db()->fetch('SELECT id FROM portal_order_requests WHERE tracking_token = ? AND portal_customer_id = ?', [$token, $pcId]);
        return $r ? self::find((int) $r['id']) : null;
    }

    public static function items(int $requestId): array
    {
        $db = Portal::db();
        $items = $db->fetchAll('SELECT i.*, p.slug, p.name_ar, p.requires_artwork, p.artwork_specs_fr, p.artwork_specs_ar FROM portal_order_items i
            LEFT JOIN portal_products p ON p.id = i.portal_product_id WHERE i.request_id = ? ORDER BY i.sort_order, i.id', [$requestId]);
        foreach ($items as &$it) {
            $it['values'] = $db->fetchAll('SELECT * FROM portal_configurator_values WHERE item_id = ? ORDER BY id', [$it['id']]);
        }
        return $items;
    }

    public static function history(int $requestId, bool $customerView): array
    {
        return Portal::db()->fetchAll('SELECT h.*, u.full_name AS user_name FROM portal_order_status_history h LEFT JOIN users u ON u.id = h.user_id
            WHERE h.request_id = ? ORDER BY h.id', [$requestId]);
    }

    // ------------------------------------------------------------------ soumission

    /**
     * Crée une demande à partir du panier. Les prix sont recalculés côté serveur.
     * $cart = [['product_id' => portal_product_id, 'qty', 'width', 'height', 'f' => [...], 'instructions'], ...]
     * $d = delivery_mode, recipient, recipient_phone, delivery_address, delivery_city, delivery_instructions, address_id, notes, desired_date, title
     * Retourne ['id', 'token', 'items' => [index panier => item_id]]
     */
    public static function submit(array $pc, array $cart, array $d): array
    {
        if (!$cart) {
            throw new \DomainException(t('op.err.cart_empty'));
        }
        if (count($cart) > 30) {
            throw new \DomainException(t('op.err.cart_size'));
        }
        if (!Portal::allowed('submit', 20, 60)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        $db = Portal::db();
        $customerId = (int) $pc['customer_id'];
        $lines = [];
        foreach (array_values($cart) as $i => $c) {
            $p = PortalCatalog::productById((int) ($c['product_id'] ?? 0));
            if (!$p || !(int) $p['is_active']) {
                throw new \DomainException(t('op.err.product_unavailable'));
            }
            $e = PortalCatalog::estimate($p, $c, $customerId);
            if (!$e['ok']) {
                throw new \DomainException(Portal::localized($p, 'name') . ' : ' . implode(' ', $e['errors']));
            }
            $lines[] = [$p, $e, mb_substr(trim((string) ($c['instructions'] ?? '')), 0, 2000), $i];
        }
        $mode = in_array($d['delivery_mode'] ?? 'pickup', ['pickup', 'local', 'city'], true) ? $d['delivery_mode'] : 'pickup';
        $addr = ['recipient' => null, 'recipient_phone' => null, 'delivery_address' => null, 'delivery_city' => null, 'delivery_instructions' => null];
        if ($mode !== 'pickup') {
            if (!empty($d['address_id'])) {
                $a = $db->fetch('SELECT * FROM portal_addresses WHERE id = ? AND portal_customer_id = ?', [(int) $d['address_id'], $pc['id']]);
                if ($a) {
                    $d = ['recipient' => $a['recipient'], 'recipient_phone' => $a['phone'], 'delivery_address' => $a['address'], 'delivery_city' => $a['city'],
                        'delivery_instructions' => $a['instructions']] + $d;
                }
            }
            foreach ($addr as $k => $_) {
                $addr[$k] = mb_substr(trim((string) ($d[$k] ?? '')), 0, $k === 'delivery_address' || $k === 'delivery_instructions' ? 255 : 120) ?: null;
            }
            if (!$addr['recipient'] || !$addr['recipient_phone'] || !$addr['delivery_address'] || !$addr['delivery_city']) {
                throw new \DomainException(t('op.err.delivery_address'));
            }
        }
        $fee = match ($mode) {
            'local' => (float) Portal::setting('portal_delivery_fee_local', 30),
            'city' => (float) Portal::setting('portal_delivery_fee_city', 60),
            default => 0.0,
        };
        $ht = array_sum(array_map(static fn($l) => $l[1]['ht'], $lines));
        $tax = array_sum(array_map(static fn($l) => $l[1]['tax'], $lines));
        $title = mb_substr(trim((string) ($d['title'] ?? '')), 0, 190);
        if ($title === '') {
            $title = implode(', ', array_map(static fn($l) => Portal::localized($l[0], 'name'), array_slice($lines, 0, 3))) . (count($lines) > 3 ? '…' : '');
        }
        $desired = isset($d['desired_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['desired_date']) && $d['desired_date'] >= date('Y-m-d') ? $d['desired_date'] : null;
        $out = $db->transaction(function (Database $db) use ($pc, $customerId, $lines, $mode, $addr, $fee, $ht, $tax, $title, $d, $desired): array {
            $token = Portal::token();
            $needsDesign = false;
            $requiresProof = false;
            foreach ($lines as [$p, $e]) {
                $requiresProof = $requiresProof || (int) $p['requires_proof'] === 1;
                foreach ($e['options'] as $o) {
                    $needsDesign = $needsDesign || ($o['option_id'] && $o['effect'] > 0 && stripos($o['label_fr'], 'création') !== false);
                }
            }
            $id = $db->insert('portal_order_requests', [
                'number' => DocumentNumber::next('portal_request'), 'tracking_token' => $token, 'portal_customer_id' => $pc['id'], 'customer_id' => $customerId,
                'status' => 'submitted', 'title' => $title, 'customer_notes' => mb_substr(trim((string) ($d['notes'] ?? '')), 0, 5000) ?: null,
                'needs_design' => $needsDesign ? 1 : 0, 'requires_proof' => $requiresProof ? 1 : 0,
                'estimate_ht' => round($ht + $fee, 2), 'estimate_tax' => round($tax, 2), 'estimate_ttc' => round($ht + $tax + $fee, 2),
                'delivery_mode' => $mode, 'delivery_fee' => $fee, 'desired_date' => $desired, 'ip_address' => \App\Core\Request::ip(),
            ] + $addr);
            $map = [];
            foreach ($lines as $n => [$p, $e, $instr, $idx]) {
                $itemId = $db->insert('portal_order_items', [
                    'request_id' => $id, 'portal_product_id' => $p['id'], 'product_id' => $p['product_id'], 'label' => mb_substr((string) $p['name_fr'], 0, 190),
                    'quantity' => $e['qty'], 'width_cm' => $e['width'], 'height_cm' => $e['height'], 'base_unit_price' => $e['base_unit'],
                    'options_total' => $e['options_total'], 'estimate_ht' => $e['ht'], 'tax_rate' => $e['tax_rate'], 'is_quote_only' => $e['quote_only'] ? 1 : 0,
                    'instructions' => $instr ?: null, 'sort_order' => $n,
                ]);
                foreach ($e['options'] as $o) {
                    $db->insert('portal_configurator_values', ['item_id' => $itemId, 'field_id' => $o['field_id'], 'option_id' => $o['option_id'],
                        'label' => mb_substr($o['label_fr'], 0, 120), 'value_text' => mb_substr($o['value_fr'], 0, 500), 'price_effect' => $o['effect']]);
                }
                $map[$idx] = $itemId;
            }
            self::history_add($id, null, 'submitted', 'customer', null, null, null);
            return ['id' => $id, 'token' => $token, 'items' => $map];
        });
        Portal::log('request', 'demande créée', (int) $pc['id'], $out['id']);
        $r = self::get($out['id']);
        PortalNotifier::event($out['id'], 'request_received');
        NotificationService::create('portal_request', t('op.notif.new_request', ['n' => $r['number']]), $r['title'] . ' — ' . PortalAuth::displayName($r + ['email' => $r['portal_email']]),
            'portal/requests/' . $out['id'], 'info', null, null, 'portal_request:' . $out['id'], 'portal_request', $out['id']);
        return $out;
    }

    // ------------------------------------------------------------------ statuts

    private static function history_add(int $id, ?string $from, string $to, string $actor, ?int $userId, ?string $note, ?string $msg): void
    {
        Portal::db()->insert('portal_order_status_history', ['request_id' => $id, 'from_status' => $from, 'to_status' => $to, 'actor_type' => $actor,
            'user_id' => $userId, 'internal_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
            'customer_message' => $msg !== null && trim($msg) !== '' ? mb_substr(trim($msg), 0, 500) : null]);
    }

    /**
     * Change le statut, enregistre l'historique et prévient le client.
     * $actor = staff | customer | system. Retourne false si rien n'a changé.
     */
    public static function setStatus(int $id, string $to, string $actor = 'staff', ?string $note = null, ?string $customerMessage = null, bool $notify = true): bool
    {
        if (!in_array($to, Portal::STATUSES, true)) {
            throw new \DomainException(t('op.err.status'));
        }
        $db = Portal::db();
        $changed = $db->transaction(function (Database $db) use ($id, $to, $actor, $note, $customerMessage): ?string {
            $r = $db->fetch('SELECT id, status FROM portal_order_requests WHERE id = ? FOR UPDATE', [$id]);
            if (!$r) {
                throw new \DomainException(t('op.err.not_found'));
            }
            if ($r['status'] === $to) {
                return null;
            }
            if (in_array($r['status'], ['completed', 'cancelled'], true) && $actor !== 'staff') {
                return null; // le système ne rouvre jamais une demande close
            }
            if (in_array($r['status'], ['completed', 'cancelled'], true) && !Auth::can('portal.settings')) {
                throw new \DomainException(t('op.err.reopen'));
            }
            if ($to === 'cancelled' && $actor === 'staff' && mb_strlen(trim((string) $note)) < 3) {
                throw new \DomainException(t('op.err.cancel_reason'));
            }
            $upd = ['status' => $to];
            if ($to === 'cancelled') {
                $upd['cancel_reason'] = mb_substr(trim((string) ($customerMessage ?: $note)), 0, 255) ?: null;
            }
            $db->update('portal_order_requests', $upd, 'id = :id', ['id' => $id]);
            self::history_add($id, $r['status'], $to, $actor, $actor === 'staff' ? Auth::id() : null, $note, $customerMessage);
            return $r['status'];
        });
        if ($changed === null) {
            return false;
        }
        if ($actor === 'staff') {
            AuditLog::log('status', 'portal', 'portal_request', $id, 'Demande en ligne : ' . $changed . ' → ' . $to . ($note ? ' (' . $note . ')' : ''));
        }
        if ($notify) {
            $event = self::STATUS_EVENTS[$to] ?? 'status_update';
            PortalNotifier::event($id, $event, ['message' => (string) $customerMessage, 'status' => Portal::label($to)], $event === 'status_update' ? $to : '');
        }
        return true;
    }

    public static function assign(int $id, ?int $userId, ?string $internal): void
    {
        Portal::db()->update('portal_order_requests', ['assigned_to' => $userId ?: null, 'internal_notes' => $internal !== null ? (mb_substr(trim($internal), 0, 5000) ?: null) : null],
            'id = :id', ['id' => $id]);
    }

    // ------------------------------------------------------------------ devis

    /**
     * Prépare le devis POS (brouillon) à partir de la demande. Le personnel l'ajuste ensuite
     * dans l'éditeur de devis existant (remise, validité, frais, notes) avant de l'envoyer.
     */
    public static function createQuotation(int $id): int
    {
        $r = self::get($id);
        if ($r['quotation_id']) {
            return (int) $r['quotation_id'];
        }
        if (in_array($r['status'], ['completed', 'cancelled'], true)) {
            throw new \DomainException(t('op.err.closed'));
        }
        $db = Portal::db();
        $items = [];
        $maxDays = 0;
        foreach (self::items($id) as $it) {
            $maxDays = max($maxDays, (int) $db->fetchColumn('SELECT production_days FROM portal_products WHERE id = ?', [(int) $it['portal_product_id']]));
            $desc = $it['label'];
            $opts = array_map(static fn($v) => $v['label'] . ' : ' . $v['value_text'], $it['values']);
            if ($it['instructions']) {
                $opts[] = 'Consignes : ' . mb_substr((string) $it['instructions'], 0, 120);
            }
            $qty = (int) $it['quantity'];
            $pos = $it['product_id'] ? $db->fetch('SELECT p.id, u.is_area FROM products p LEFT JOIN units u ON u.id = p.unit_id WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL', [$it['product_id']]) : null;
            $areaOk = $pos && ((int) $pos['is_area'] === 0 || ($it['width_cm'] && $it['height_cm']));
            // Ligne produit POS (prix du catalogue) + ligne d'options ; sinon une ligne libre au prix estimé
            if (!(int) $it['is_quote_only'] && $pos && $areaOk && (float) $it['options_total'] >= 0) {
                $pr = \App\Services\PricingService::forProducts([(int) $pos['id']], (int) $r['customer_id'])[(int) $pos['id']];
                $items[] = ['type' => 'product', 'product_id' => (int) $pos['id'], 'quantity' => $qty, 'width' => $it['width_cm'], 'height' => $it['height_cm'],
                    'unit_price' => $pr['price'], 'discount_percent' => $pr['discount_percent'], 'description' => $desc];
                if ((float) $it['options_total'] > 0) {
                    $items[] = ['type' => 'custom', 'description' => mb_substr('Options — ' . $desc . ' : ' . implode(' ; ', $opts), 0, 400), 'quantity' => 1,
                        'unit_price' => (float) $it['options_total'], 'discount_percent' => 0, 'tax_rate' => (float) $it['tax_rate']];
                } elseif ($opts) {
                    $items[count($items) - 1]['description'] = mb_substr($desc . ' — ' . implode(' ; ', $opts), 0, 400);
                }
            } else {
                $dims = $it['width_cm'] && $it['height_cm'] ? ' — ' . rtrim(rtrim((string) $it['width_cm'], '0'), '.') . ' × ' . rtrim(rtrim((string) $it['height_cm'], '0'), '.') . ' cm' : '';
                $unit = $qty > 0 ? round((float) $it['estimate_ht'] / $qty, 4) : 0;
                $items[] = ['type' => 'custom', 'description' => mb_substr($desc . $dims . ($opts ? ' — ' . implode(' ; ', $opts) : '') . ((int) $it['is_quote_only'] ? ' (prix à établir)' : ''), 0, 400),
                    'quantity' => $qty, 'unit_price' => max(0, $unit), 'discount_percent' => 0, 'tax_rate' => (float) $it['tax_rate']];
            }
        }
        $validity = max(1, (int) Portal::setting('portal_quote_validity_days', 15));
        $qid = QuotationService::save(null, [
            'customer_id' => $r['customer_id'], 'items' => $items, 'discount_type' => 'none', 'discount_value' => 0,
            'fees' => ['design_fees' => 0, 'installation_fees' => 0, 'transport_fees' => (float) $r['delivery_fee']],
            'issue_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d', strtotime('+' . $validity . ' days')),
            'delivery_date' => $r['desired_date'], 'production_days' => $maxDays ?: null, 'title' => $r['title'],
            'notes' => $r['customer_notes'], 'internal_notes' => 'Demande en ligne ' . $r['number'],
        ]);
        $db->query('UPDATE portal_order_requests SET quotation_id = ? WHERE id = ? AND quotation_id IS NULL', [$qid, $id]);
        if (in_array($r['status'], ['submitted'], true)) {
            self::setStatus($id, 'awaiting_quote', 'staff', 'Devis ' . $db->fetchColumn('SELECT number FROM quotations WHERE id = ?', [$qid]) . ' en préparation', null, false);
        }
        return $qid;
    }

    /** Envoie le devis au client (statut « Devis envoyé ») avec l'acompte demandé. */
    public static function sendQuote(int $id, float $depositPercent, ?string $message): void
    {
        $r = self::get($id);
        if (!$r['quotation_id']) {
            throw new \DomainException(t('op.err.no_quote'));
        }
        $db = Portal::db();
        $q = $db->fetch('SELECT * FROM quotations WHERE id = ? AND deleted_at IS NULL', [$r['quotation_id']]);
        if (!$q || !in_array($q['status'], ['draft', 'sent', 'pending'], true)) {
            throw new \DomainException(t('op.err.quote_state'));
        }
        if ((float) $q['total'] <= 0) {
            throw new \DomainException(t('op.err.quote_zero'));
        }
        $depositPercent = min(100, max(0, $depositPercent));
        if ($q['status'] === 'draft') {
            QuotationService::setStatus((int) $q['id'], 'sent', 'Envoyé au client via le portail ' . $r['number']);
        }
        $db->update('portal_order_requests', ['deposit_required' => round((float) $q['total'] * $depositPercent / 100, 2), 'quote_reminded_at' => null, 'quote_viewed_at' => null],
            'id = :id', ['id' => $id]);
        if (!self::setStatus($id, 'quote_sent', 'staff', 'Devis ' . $q['number'] . ' envoyé', $message, false)) {
            // Nouvel envoi d'un devis modifié : on prévient quand même (clé distincte)
        }
        PortalNotifier::event($id, 'quote_ready', ['amount' => Portal::money((float) $q['total']), 'message' => (string) $message], $q['number'] . ':' . substr(md5((string) $q['updated_at'] . $q['total']), 0, 8));
    }

    /** Ouverture du devis par le client : « En attente de votre accord ». */
    public static function markQuoteViewed(int $id): void
    {
        $r = self::get($id);
        if ($r['status'] === 'quote_sent') {
            Portal::db()->query('UPDATE portal_order_requests SET quote_viewed_at = NOW() WHERE id = ?', [$id]);
            self::setStatus($id, 'awaiting_approval', 'system', null, null, false);
        }
    }

    public static function quotation(array $r): ?array
    {
        return $r['quotation_id'] ? Portal::db()->fetch('SELECT * FROM quotations WHERE id = ? AND deleted_at IS NULL', [$r['quotation_id']]) : null;
    }

    /**
     * Réponse du client au devis : accept | reject | clarify.
     * L'accord crée UN seul bon de commande POS (verrou + idempotence).
     */
    public static function decideQuote(int $id, int $pcId, string $decision, string $note, string $signer = ''): ?int
    {
        $db = Portal::db();
        $note = mb_substr(trim($note), 0, 1000);
        $result = $db->transaction(function (Database $db) use ($id, $pcId, $decision, $note, $signer): array {
            $r = $db->fetch('SELECT * FROM portal_order_requests WHERE id = ? AND portal_customer_id = ? FOR UPDATE', [$id, $pcId]);
            if (!$r) {
                throw new \DomainException(t('op.err.not_found'));
            }
            if ($decision === 'accept' && $r['sales_order_id']) {
                return ['so' => (int) $r['sales_order_id'], 'new' => false, 'r' => $r]; // double clic : même commande
            }
            if (!in_array($r['status'], ['quote_sent', 'awaiting_approval'], true) || !$r['quotation_id']) {
                throw new \DomainException(t('op.err.quote_state'));
            }
            $q = $db->fetch('SELECT * FROM quotations WHERE id = ? FOR UPDATE', [$r['quotation_id']]);
            if (!$q || !in_array($q['status'], ['sent', 'pending'], true)) {
                throw new \DomainException(t('op.err.quote_state'));
            }
            if ($q['valid_until'] && $q['valid_until'] < date('Y-m-d')) {
                throw new \DomainException(t('op.err.quote_expired'));
            }
            $who = mb_substr(trim($signer), 0, 120) ?: 'client';
            if ($decision === 'accept') {
                if (mb_strlen(trim($signer)) < 3) {
                    throw new \DomainException(t('op.err.signer'));
                }
                QuotationService::setStatus((int) $q['id'], 'accepted', 'Accepté sur le portail client par « ' . $who . ' » (IP ' . \App\Core\Request::ip() . ')');
                $soId = QuotationService::toSalesOrder((int) $q['id']);
                $db->query('UPDATE sales_orders SET deposit_required = ? WHERE id = ?', [$r['deposit_required'], $soId]);
                $db->query('UPDATE portal_order_requests SET sales_order_id = ?, quote_decided_at = NOW() WHERE id = ?', [$soId, $id]);
                $paid = PortalPayments::paid($id);
                $to = (float) $r['deposit_required'] > $paid + 0.004 ? 'awaiting_deposit' : 'confirmed';
                $db->update('portal_order_requests', ['status' => $to], 'id = :id', ['id' => $id]);
                self::history_add($id, $r['status'], $to, 'customer', null, null, 'Devis ' . $q['number'] . ' accepté par ' . $who . ($note !== '' ? ' — ' . $note : ''));
                return ['so' => $soId, 'new' => true, 'r' => $r, 'to' => $to, 'q' => $q];
            }
            if ($decision === 'reject') {
                QuotationService::setStatus((int) $q['id'], 'refused', 'Refusé sur le portail client' . ($note !== '' ? ' : ' . $note : ' (sans motif)'));
                $db->update('portal_order_requests', ['status' => 'cancelled', 'cancel_reason' => mb_substr('Devis refusé par le client' . ($note !== '' ? ' : ' . $note : ''), 0, 255), 'quote_decided_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
                self::history_add($id, $r['status'], 'cancelled', 'customer', null, null, 'Devis ' . $q['number'] . ' refusé' . ($note !== '' ? ' : ' . $note : ''));
                return ['so' => null, 'r' => $r, 'q' => $q];
            }
            if ($decision === 'clarify') {
                if (mb_strlen($note) < 3) {
                    throw new \DomainException(t('op.err.message'));
                }
                $db->insert('portal_messages', ['request_id' => $id, 'author_type' => 'customer', 'body' => $note]);
                $db->update('portal_order_requests', ['status' => 'awaiting_quote'], 'id = :id', ['id' => $id]);
                self::history_add($id, $r['status'], 'awaiting_quote', 'customer', null, null, 'Précisions demandées sur le devis ' . $q['number']);
                return ['so' => null, 'r' => $r, 'q' => $q];
            }
            throw new \DomainException(t('op.err.status'));
        });
        $r = $result['r'];
        $qNum = $result['q']['number'] ?? '';
        Portal::log('quote_' . $decision, $qNum, $pcId, $id);
        NotificationService::create('portal_quote_decision', t('op.notif.quote_' . $decision, ['n' => $r['number'], 'q' => $qNum]), $note !== '' ? $note : (string) $r['title'],
            'portal/requests/' . $id, $decision === 'accept' ? 'success' : 'warning', $r['assigned_to'] ? (int) $r['assigned_to'] : null, $r['assigned_to'] ? null : 2,
            null, 'portal_request', $id);
        if ($decision === 'accept' && !empty($result['new'])) {
            if (($result['to'] ?? '') === 'awaiting_deposit') {
                PortalNotifier::event($id, 'deposit_required', ['deposit' => Portal::money((float) $r['deposit_required'])]);
            } else {
                PortalNotifier::event($id, 'status_update', ['status' => Portal::label('confirmed'), 'message' => ''], 'confirmed');
            }
        }
        return $result['so'];
    }

    // ------------------------------------------------------------------ production

    /** Lance la fabrication : ordre de production POS + copie des fichiers du client. */
    public static function startProduction(int $id, bool $overrideDeposit = false): int
    {
        $r = self::get($id);
        if ($r['production_order_id']) {
            return (int) $r['production_order_id'];
        }
        if (!$r['sales_order_id']) {
            throw new \DomainException(t('op.err.no_order'));
        }
        if (in_array($r['status'], ['cancelled', 'completed'], true)) {
            throw new \DomainException(t('op.err.closed'));
        }
        $paid = PortalPayments::paid($id);
        if ((bool) Portal::setting('portal_block_without_deposit', true) && (float) $r['deposit_required'] > $paid + 0.004) {
            if (!$overrideDeposit || !Auth::can('portal.settings')) {
                throw new \DomainException(t('op.err.deposit_missing', ['amount' => Portal::money((float) $r['deposit_required'] - $paid)]));
            }
            AuditLog::log('override', 'portal', 'portal_request', $id, 'Production lancée sans acompte complet (dérogation)');
        }
        $poId = ProductionService::fromSalesOrder((int) $r['sales_order_id']);
        $db = Portal::db();
        $db->query('UPDATE portal_order_requests SET production_order_id = ? WHERE id = ?', [$poId, $id]);
        $files = PortalFiles::copyToProduction($id, $poId);
        $instr = trim(implode("\n", array_filter(array_map(static fn($it) => $it['instructions'] ? $it['label'] . ' : ' . $it['instructions'] : '', self::items($id)))));
        if ($instr !== '' || $r['customer_notes']) {
            $db->query("UPDATE production_orders SET instructions = CONCAT(COALESCE(instructions, ''), ?) WHERE id = ?",
                ["\n[Portail " . $r['number'] . "]\n" . trim($instr . "\n" . (string) $r['customer_notes']), $poId]);
        }
        self::setStatus($id, (int) $r['requires_proof'] === 1 || (int) $r['needs_design'] === 1 ? 'design' : 'approved_production', 'staff',
            'Ordre de production créé (' . $files . ' fichier(s) transmis)', null);
        return $poId;
    }

    // ------------------------------------------------------------------ livraison & messages

    public static function updateDelivery(int $id, array $in): void
    {
        $status = in_array($in['delivery_status'] ?? '', ['none', 'preparing', 'shipped', 'delivered', 'failed'], true) ? $in['delivery_status'] : 'none';
        $r = self::get($id);
        Portal::db()->update('portal_order_requests', [
            'delivery_status' => $status, 'carrier' => mb_substr(trim((string) ($in['carrier'] ?? '')), 0, 80) ?: null,
            'carrier_reference' => mb_substr(trim((string) ($in['carrier_reference'] ?? '')), 0, 80) ?: null,
        ], 'id = :id', ['id' => $id]);
        if ($status === 'shipped' && $r['delivery_status'] !== 'shipped') {
            $ref = trim((string) ($in['carrier'] ?? '') . ' ' . (string) ($in['carrier_reference'] ?? ''));
            self::setStatus($id, 'out_for_delivery', 'staff', null, $ref !== '' ? t('op.msg.carrier', ['ref' => $ref]) : null);
        } elseif ($status === 'delivered' && $r['delivery_status'] !== 'delivered') {
            self::setStatus($id, 'completed', 'staff', 'Livré', null);
        }
    }

    public static function message(int $id, string $author, string $body, ?int $userId = null): int
    {
        $body = trim($body);
        if (mb_strlen($body) < 2) {
            throw new \DomainException(t('op.err.message'));
        }
        $r = self::get($id);
        if ($author === 'customer' && !Portal::allowed('message', 30, 60)) {
            throw new \DomainException(t('op.err.too_many'));
        }
        $mid = Portal::db()->insert('portal_messages', ['request_id' => $id, 'author_type' => $author === 'staff' ? 'staff' : 'customer',
            'user_id' => $author === 'staff' ? $userId : null, 'body' => mb_substr($body, 0, 4000)]);
        if ($author === 'staff') {
            PortalNotifier::event($id, 'message', ['message' => mb_strimwidth($body, 0, 300, '…')], 'm' . $mid);
        } else {
            NotificationService::create('portal_message', t('op.notif.message', ['n' => $r['number']]), mb_strimwidth($body, 0, 200, '…'), 'portal/requests/' . $id, 'info',
                $r['assigned_to'] ? (int) $r['assigned_to'] : null, null, 'portal_message:' . $mid, 'portal_request', $id);
        }
        return $mid;
    }

    public static function messages(int $id): array
    {
        return Portal::db()->fetchAll('SELECT m.*, u.full_name AS user_name FROM portal_messages m LEFT JOIN users u ON u.id = m.user_id WHERE m.request_id = ? ORDER BY m.id', [$id]);
    }

    public static function markMessagesRead(int $id, string $readerSide): void
    {
        Portal::db()->query('UPDATE portal_messages SET read_at = NOW() WHERE request_id = ? AND author_type = ? AND read_at IS NULL',
            [$id, $readerSide === 'customer' ? 'staff' : 'customer']);
    }

    /** Annulation par le client : seulement avant l'accord sur le devis. */
    public static function cancelByCustomer(int $id, int $pcId, string $reason): void
    {
        $r = self::forCustomerById($id, $pcId);
        if (!in_array($r['status'], ['submitted', 'awaiting_quote', 'quote_sent', 'awaiting_approval'], true)) {
            throw new \DomainException(t('op.err.cancel_late'));
        }
        if ($r['quotation_id']) {
            $q = Portal::db()->fetch('SELECT status FROM quotations WHERE id = ?', [$r['quotation_id']]);
            if ($q && in_array($q['status'], ['sent', 'pending'], true)) {
                QuotationService::setStatus((int) $r['quotation_id'], 'refused', 'Demande annulée par le client' . (trim($reason) !== '' ? ' : ' . $reason : ''));
            }
        }
        self::setStatus($id, 'cancelled', 'customer', null, trim($reason) !== '' ? $reason : t('op.msg.cancelled_by_customer'), false);
    }

    private static function forCustomerById(int $id, int $pcId): array
    {
        $r = Portal::db()->fetch('SELECT * FROM portal_order_requests WHERE id = ? AND portal_customer_id = ?', [$id, $pcId]);
        return $r ?: throw new \DomainException(t('op.err.not_found'));
    }

    // ------------------------------------------------------------------ documents

    /** Documents que le client peut télécharger (jamais de brouillon ni de document interne). */
    public static function documents(array $r): array
    {
        $db = Portal::db();
        $docs = [];
        if ($r['quotation_id']) {
            $q = $db->fetch("SELECT id, number, status, total, issue_date FROM quotations WHERE id = ? AND deleted_at IS NULL AND status <> 'draft'", [$r['quotation_id']]);
            if ($q) {
                $docs[] = ['type' => 'quotation', 'id' => (int) $q['id'], 'number' => $q['number'], 'date' => $q['issue_date'], 'amount' => (float) $q['total']];
            }
        }
        if ($r['sales_order_id']) {
            $so = $db->fetch('SELECT id, number, order_date, total FROM sales_orders WHERE id = ? AND deleted_at IS NULL', [$r['sales_order_id']]);
            if ($so) {
                $docs[] = ['type' => 'sales_order', 'id' => (int) $so['id'], 'number' => $so['number'], 'date' => $so['order_date'], 'amount' => (float) $so['total']];
            }
            foreach ($db->fetchAll("SELECT id, number, issue_date, total FROM invoices WHERE (sales_order_id = ? OR quotation_id = ?) AND customer_id = ? AND status NOT IN ('draft','cancelled') ORDER BY id",
                [$r['sales_order_id'], (int) $r['quotation_id'], $r['customer_id']]) as $inv) {
                $docs[] = ['type' => 'invoice', 'id' => (int) $inv['id'], 'number' => $inv['number'], 'date' => $inv['issue_date'], 'amount' => (float) $inv['total']];
            }
        }
        foreach ($db->fetchAll("SELECT p.id, p.number, p.payment_date, p.amount FROM portal_payments pp JOIN payments p ON p.id = pp.payment_id
            WHERE pp.request_id = ? AND pp.status = 'confirmed' AND p.status = 'valid' ORDER BY p.id", [$r['id']]) as $p) {
            $docs[] = ['type' => 'payment', 'id' => (int) $p['id'], 'number' => $p['number'], 'date' => substr((string) $p['payment_date'], 0, 10), 'amount' => (float) $p['amount']];
        }
        return $docs;
    }

    public static function canDownload(array $r, string $type, int $docId): bool
    {
        foreach (self::documents($r) as $d) {
            if ($d['type'] === $type && $d['id'] === $docId) {
                return true;
            }
        }
        return false;
    }

    /** Épreuves (BAT) liées à la demande, avec le lien sécurisé du module de validation. */
    public static function proofs(array $r): array
    {
        if (!$r['production_order_id'] && !$r['sales_order_id']) {
            return [];
        }
        $db = Portal::db();
        $rows = $db->fetchAll("SELECT id, number, title, status, current_version_id, approved_version_id, deadline FROM client_proofs
            WHERE deleted_at IS NULL AND status NOT IN ('draft','cancelled') AND customer_id = ? AND (production_order_id = ? OR sales_order_id = ?) ORDER BY id",
            [$r['customer_id'], (int) $r['production_order_id'], (int) $r['sales_order_id']]);
        foreach ($rows as &$p) {
            try {
                $p['url'] = \App\Services\Proof\ProofPortal::activeUrl((int) $p['id']);
            } catch (\Throwable) {
                $p['url'] = null;
            }
        }
        return $rows;
    }

    // ------------------------------------------------------------------ listes et indicateurs

    public static function forPortalCustomer(int $pcId, ?string $filter = null): array
    {
        $where = 'r.portal_customer_id = ?';
        if ($filter === 'active') {
            $where .= " AND r.status NOT IN ('completed','cancelled')";
        } elseif ($filter === 'done') {
            $where .= " AND r.status IN ('completed','cancelled')";
        }
        return Portal::db()->fetchAll("SELECT r.*, q.total AS quote_total, q.number AS quote_number FROM portal_order_requests r
            LEFT JOIN quotations q ON q.id = r.quotation_id WHERE {$where} ORDER BY r.id DESC", [$pcId]);
    }

    public static function customerStats(int $pcId): array
    {
        $db = Portal::db();
        $c = $db->fetch("SELECT COUNT(*) AS total,
                SUM(status IN ('submitted','awaiting_quote','quote_sent','awaiting_approval')) AS pending_quotes,
                SUM(status IN ('confirmed','design','proof_sent','awaiting_proof','approved_production','production','quality_control')) AS in_production,
                SUM(status IN ('ready','out_for_delivery')) AS ready,
                SUM(status = 'completed') AS completed
            FROM portal_order_requests WHERE portal_customer_id = ?", [$pcId]);
        $out = 0.0;
        foreach ($db->fetchAll("SELECT id FROM portal_order_requests WHERE portal_customer_id = ? AND sales_order_id IS NOT NULL AND status <> 'cancelled'", [$pcId]) as $r) {
            $out += max(0, PortalPayments::summary((int) $r['id'])['balance']);
        }
        return array_map('intval', $c) + ['outstanding' => round($out, 2)];
    }

    /** Indicateurs du tableau de bord du personnel. */
    public static function kpis(int $days = 30): array
    {
        $db = Portal::db();
        $since = date('Y-m-d', strtotime('-' . $days . ' days'));
        $k = $db->fetch("SELECT
                SUM(created_at >= ?) AS new_orders,
                SUM(status IN ('submitted','awaiting_quote')) AS pending_requests,
                SUM(status IN ('quote_sent','awaiting_approval','proof_sent','awaiting_proof')) AS awaiting_approval,
                SUM(status = 'awaiting_deposit') AS awaiting_payment,
                SUM(status IN ('confirmed','design','approved_production','production','quality_control')) AS in_production,
                SUM(status IN ('ready','out_for_delivery')) AS ready,
                SUM(created_at >= ? AND quotation_id IS NOT NULL) AS quoted,
                SUM(created_at >= ? AND sales_order_id IS NOT NULL) AS converted
            FROM portal_order_requests", [$since, $since, $since]);
        $sales = $db->fetch("SELECT COALESCE(SUM(so.total), 0) AS total, COUNT(*) AS n FROM portal_order_requests r JOIN sales_orders so ON so.id = r.sales_order_id
            WHERE so.order_date >= ? AND so.status <> 'cancelled' AND so.deleted_at IS NULL", [$since]);
        $k = array_map('intval', $k);
        $k['online_sales'] = round((float) $sales['total'], 2);
        $k['avg_order'] = (int) $sales['n'] > 0 ? round((float) $sales['total'] / (int) $sales['n'], 2) : 0.0;
        $k['conversion'] = $k['quoted'] > 0 ? round($k['converted'] / $k['quoted'] * 100, 1) : 0.0;
        $k['payments_to_verify'] = (int) $db->fetchColumn("SELECT COUNT(*) FROM portal_payments WHERE status = 'declared'");
        $k['unread_messages'] = (int) $db->fetchColumn("SELECT COUNT(*) FROM portal_messages WHERE author_type = 'customer' AND read_at IS NULL");
        $k['accounts'] = (int) $db->fetchColumn("SELECT COUNT(*) FROM portal_customers WHERE status = 'active'");
        $k['days'] = $days;
        return $k;
    }
}
