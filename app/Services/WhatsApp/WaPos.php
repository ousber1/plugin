<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Auth;
use App\Core\Database;
use App\Services\CustomerService;
use App\Services\DocumentRenderer;
use App\Services\QuotationService;
use App\Services\TrackingService;

/**
 * Actions du POS depuis une conversation : fiche client, historique d'achats, devis, commandes,
 * production, factures et paiements — avec les services et tables existants.
 */
final class WaPos
{
    /** Panneau de droite. */
    public static function panel(int $convId): array
    {
        $db = Database::instance();
        $conv = WaInbox::require($convId);
        $cid = $conv['customer_id'] ? (int) $conv['customer_id'] : null;
        $out = [
            'conversation' => [
                'id' => (int) $conv['id'], 'name' => WaInbox::displayName($conv), 'phone' => WaPhone::format((string) $conv['wa_id']), 'wa_id' => $conv['wa_id'],
                'profile_name' => $conv['profile_name'], 'status' => $conv['status'], 'priority' => $conv['priority'], 'assigned_to' => $conv['assigned_to'] ? (int) $conv['assigned_to'] : null,
                'agent_name' => $conv['agent_name'], 'consent' => $conv['consent'], 'in_window' => WaInbox::inWindow($conv),
                'window_ends' => $conv['last_inbound_at'] ? date('Y-m-d H:i:s', strtotime((string) $conv['last_inbound_at']) + 86400) : null,
                'account' => $conv['account_name'],
            ],
            'tags' => WaInbox::tagsFor([$convId])[$convId] ?? [],
            'notes' => $db->fetchAll('SELECT n.id, n.body, n.created_at, n.user_id, u.full_name FROM wa_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.conversation_id = ? ORDER BY n.id DESC LIMIT 30', [$convId]),
            'followups' => $db->fetchAll("SELECT f.id, f.due_at, f.note, u.full_name FROM wa_followups f LEFT JOIN users u ON u.id = f.user_id WHERE f.conversation_id = ? AND f.status = 'pending' ORDER BY f.due_at", [$convId]),
            'customer' => null,
        ];
        if (!$cid) {
            return $out;
        }
        $c = $db->fetch('SELECT id, code, type, full_name, company_name, phone, whatsapp, email, city, ice, credit_limit, loyalty_points FROM customers WHERE id = ?', [$cid]);
        if (!$c) {
            return $out;
        }
        $out['customer'] = $c + ['display' => CustomerService::displayName($c), 'stats' => Auth::can('customers.view') ? CustomerService::stats($cid) : null];
        if (Auth::can('quotations.view')) {
            $out['quotations'] = $db->fetchAll('SELECT id, number, status, total, issue_date, valid_until FROM quotations WHERE customer_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 8', [$cid]);
            $out['orders'] = $db->fetchAll("SELECT id, number, status, total, order_date, due_date FROM sales_orders WHERE customer_id = ? AND status NOT IN ('completed','cancelled') ORDER BY id DESC LIMIT 8", [$cid]);
        }
        if (Auth::can('invoices.view')) {
            $out['invoices'] = $db->fetchAll("SELECT id, number, status, total, balance_due, due_date FROM invoices WHERE customer_id = ? AND status NOT IN ('draft','cancelled') ORDER BY (balance_due > 0) DESC, id DESC LIMIT 8", [$cid]);
        }
        if (Auth::can('production.view')) {
            $out['production'] = $db->fetchAll("SELECT id, number, title, status, deadline FROM production_orders WHERE customer_id = ? AND status NOT IN ('completed','cancelled') ORDER BY id DESC LIMIT 8", [$cid]);
        }
        if (Auth::can('pos.access') || Auth::can('invoices.view')) {
            $out['sales'] = $db->fetchAll("SELECT id, number, total, sale_date, status FROM sales WHERE customer_id = ? AND status IN ('completed','partially_refunded','refunded') ORDER BY id DESC LIMIT 6", [$cid]);
        }
        return $out;
    }

    private static function owned(array $conv, string $table, int $id): array
    {
        Database::assertIdentifier($table);
        $row = Database::instance()->fetch("SELECT * FROM `{$table}` WHERE id = ?", [$id]);
        if (!$row || (int) $row['customer_id'] !== (int) $conv['customer_id'] || !$conv['customer_id']) {
            throw new \DomainException('Ce document n\'appartient pas au client de la conversation.');
        }
        return $row;
    }

    /** Envoie le PDF d'un devis, d'une facture ou d'un bon de commande. */
    public static function sendDocument(int $convId, string $type, int $id): array
    {
        $map = ['quotation' => ['quotations', 'quotations.view', 'Devis'], 'invoice' => ['invoices', 'invoices.view', 'Facture'], 'sales_order' => ['sales_orders', 'quotations.view', 'Bon de commande']];
        if (!isset($map[$type])) {
            throw new \DomainException('Document non pris en charge.');
        }
        [$table, $perm, $label] = $map[$type];
        if (!Auth::can($perm)) {
            throw new \DomainException('Permission insuffisante.');
        }
        $conv = WaInbox::require($convId);
        $doc = self::owned($conv, $table, $id);
        if ($type === 'invoice' && in_array($doc['status'], ['draft', 'cancelled'], true)) {
            throw new \DomainException('Seule une facture validée peut être envoyée.');
        }
        if ($type === 'quotation' && ($doc['deleted_at'] ?? null)) {
            throw new \DomainException('Devis supprimé.');
        }
        $pdf = DocumentRenderer::pdf($type, $id);
        $caption = $label . ' ' . $doc['number'] . ' — ' . money((float) $doc['total']) . ($type === 'invoice' && (float) $doc['balance_due'] > 0 ? ' (reste à payer : ' . money((float) $doc['balance_due']) . ')' : '');
        $msg = WaSender::sendFile($convId, $pdf['content'], 'application/pdf', $pdf['filename'], $caption);
        WaInbox::linkDocument($convId, $type, $id);
        if ($msg['status'] !== 'failed') {
            if ($type === 'quotation' && $doc['status'] === 'draft') {
                QuotationService::setStatus($id, 'sent', 'Envoyé par WhatsApp');
            }
            WaInbox::event($convId, 'document', $label . ' ' . $doc['number'] . ' envoyé');
        }
        return $msg;
    }

    /** Devis → bon de commande (QuotationService existant). */
    public static function convertQuotation(int $convId, int $quotationId): int
    {
        if (!Auth::can('quotations.convert')) {
            throw new \DomainException('Permission insuffisante pour convertir un devis.');
        }
        $conv = WaInbox::require($convId);
        self::owned($conv, 'quotations', $quotationId);
        $soId = QuotationService::toSalesOrder($quotationId);
        WaInbox::linkDocument($convId, 'quotation', $quotationId);
        WaInbox::linkDocument($convId, 'sales_order', $soId);
        WaInbox::event($convId, 'order', 'Devis converti en bon de commande');
        return $soId;
    }

    /** Texte prêt à envoyer (l'agent le relit dans le champ de saisie) : avancement de production ou situation de paiement. */
    public static function draftText(int $convId, string $kind, int $id): string
    {
        $db = Database::instance();
        $conv = WaInbox::require($convId);
        $name = WaInbox::displayName($conv);
        if ($kind === 'production') {
            $po = self::owned($conv, 'production_orders', $id);
            return "Bonjour {$name},\nVotre commande {$po['number']} est actuellement : " . (status_map('production')[$po['status']][0] ?? $po['status']) . ".\n"
                . 'Suivez son avancement ici : ' . TrackingService::productionUrl($id);
        }
        if ($kind === 'payment') {
            $inv = self::owned($conv, 'invoices', $id);
            $txt = "Bonjour {$name},\nFacture {$inv['number']} : total " . money((float) $inv['total']) . ', ';
            return $txt . ((float) $inv['balance_due'] > 0
                ? 'reste à payer ' . money((float) $inv['balance_due']) . ($inv['due_date'] ? ' (échéance le ' . date('d/m/Y', strtotime((string) $inv['due_date'])) . ')' : '') . '.'
                : 'entièrement réglée. Merci !');
        }
        if ($kind === 'order') {
            $so = self::owned($conv, 'sales_orders', $id);
            return "Bonjour {$name},\nVotre commande {$so['number']} (" . money((float) $so['total']) . ') est : ' . (status_map('sales_order')[$so['status']][0] ?? $so['status']) . '.';
        }
        throw new \DomainException('Type inconnu.');
    }
}
