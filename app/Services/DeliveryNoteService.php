<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;

/**
 * Bons de livraison (BL-AAAA-NNNN).
 * Créés depuis une facture, un ticket, un bon de commande, un ordre de production, ou à la main.
 * Les quantités se calculent ligne par ligne : livraisons partielles possibles, jamais plus
 * que la quantité commandée. Chaque bon a un QR code de suivi public.
 */
final class DeliveryNoteService
{
    /** source => [table, table des lignes, colonne parent des lignes, colonne du BL, libellé, route] */
    public const SOURCES = [
        'invoice'     => ['invoices', 'invoice_items', 'invoice_id', 'invoice_id', 'Facture', 'invoices'],
        'sale'        => ['sales', 'sale_items', 'sale_id', 'sale_id', 'Ticket', 'sales'],
        'sales_order' => ['sales_orders', 'sales_order_items', 'sales_order_id', 'sales_order_id', 'Bon de commande', 'sales-orders'],
        'production'  => ['production_orders', 'production_order_items', 'production_order_id', 'production_order_id', 'Ordre de production', 'production'],
    ];

    /** Document d'origine + lignes avec quantités déjà livrées et restantes. */
    public static function source(string $type, int $id): array
    {
        if (!isset(self::SOURCES[$type])) {
            throw new \DomainException('Type de document d\'origine inconnu.');
        }
        [$table, $itemTable, $fk, $dnCol, $label] = self::SOURCES[$type];
        $db = Database::instance();
        $doc = $db->fetch("SELECT * FROM {$table} WHERE id = ?", [$id]);
        if (!$doc || !empty($doc['deleted_at'])) {
            throw new \DomainException($label . ' introuvable.');
        }
        if (in_array($doc['status'] ?? '', ['cancelled', 'draft', 'suspended'], true) || ($type !== 'production' && empty($doc['number']))) {
            throw new \DomainException($label . ' annulé(e) ou non validé(e) : bon de livraison impossible.');
        }
        $qtyExpr = $type === 'sale' ? '(it.quantity - it.returned_quantity)' : 'it.quantity';
        $items = $db->fetchAll(
            "SELECT it.id, it.product_id, it.description, it.width, it.height, it.dimension_unit, {$qtyExpr} AS ordered, un.symbol AS unit,
                    COALESCE((SELECT SUM(di.quantity) FROM delivery_items di JOIN deliveries dn ON dn.id = di.delivery_id
                               WHERE dn.{$dnCol} = ? AND dn.status <> 'cancelled' AND di.source_item_id = it.id), 0) AS delivered
               FROM {$itemTable} it LEFT JOIN units un ON un.id = it.unit_id
              WHERE it.{$fk} = ? ORDER BY it.sort_order, it.id",
            [$id, $id]
        );
        foreach ($items as &$it) {
            $it['remaining'] = max(0.0, round((float) $it['ordered'] - (float) $it['delivered'], 3));
            $it['dimensions'] = self::dims($it);
        }
        unset($it);
        $customer = $db->fetch('SELECT * FROM customers WHERE id = ?', [$doc['customer_id']]);
        return ['type' => $type, 'doc' => $doc, 'label' => $label . ' ' . ($doc['number'] ?? ''), 'items' => $items, 'customer' => $customer];
    }

    public static function dims(array $it): ?string
    {
        if (empty($it['width']) || empty($it['height'])) {
            return null;
        }
        $d = (float) $it['width'] == (int) $it['width'] && (float) $it['height'] == (int) $it['height'] ? 0 : 1;
        return number_fr($it['width'], $d) . ' × ' . number_fr($it['height'], $d) . ' ' . ($it['dimension_unit'] ?: 'cm');
    }

    /**
     * Crée un bon. $in : customer_id, source_type, source_id, delivery_date, address, contact_name,
     * contact_phone, driver_name, notes. $items : [source_item_id?, product_id?, description, dimensions, unit, quantity].
     */
    public static function create(array $in, array $items): int
    {
        $db = Database::instance();
        $src = null;
        $links = ['invoice_id' => null, 'sale_id' => null, 'sales_order_id' => null, 'production_order_id' => null];
        if (!empty($in['source_type']) && !empty($in['source_id'])) {
            $src = self::source((string) $in['source_type'], (int) $in['source_id']);
            $links[self::SOURCES[$src['type']][3]] = (int) $src['doc']['id'];
            $customerId = (int) $src['doc']['customer_id'];
            // Lien vers l'ordre de production qui vient de ce document
            if ($src['type'] !== 'production') {
                $links['production_order_id'] = $db->fetchColumn(
                    'SELECT id FROM production_orders WHERE ' . self::SOURCES[$src['type']][3] . " = ? AND deleted_at IS NULL AND status <> 'cancelled' ORDER BY id DESC LIMIT 1",
                    [$src['doc']['id']]) ?: null;
            }
        } else {
            $customerId = (int) ($in['customer_id'] ?? 0);
        }
        $customer = $db->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [$customerId]);
        if (!$customer) {
            throw new \DomainException('Choisissez le client.');
        }
        $contact = trim((string) ($in['contact_name'] ?? ''));
        if ((int) $customer['is_walk_in'] === 1 && $contact === '') {
            throw new \DomainException('Client comptoir : indiquez le nom du destinataire.');
        }
        $date = (string) ($in['delivery_date'] ?? '') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new \DomainException('Date de livraison invalide.');
        }

        // Lignes : contrôle des quantités restantes (livraisons partielles)
        $remaining = [];
        $ordered = [];
        foreach ($src['items'] ?? [] as $it) {
            $remaining[(int) $it['id']] = (float) $it['remaining'];
            $ordered[(int) $it['id']] = (float) $it['ordered'];
        }
        $lines = [];
        foreach ($items as $it) {
            $qty = round((float) str_replace(',', '.', (string) ($it['quantity'] ?? 0)), 3);
            $desc = trim((string) ($it['description'] ?? ''));
            if ($qty <= 0 || $desc === '') {
                continue;
            }
            $sid = $src && !empty($it['source_item_id']) ? (int) $it['source_item_id'] : null;
            if ($sid !== null) {
                if (!isset($remaining[$sid])) {
                    throw new \DomainException('Ligne inconnue dans le document d\'origine.');
                }
                if ($qty > $remaining[$sid] + 0.0005) {
                    throw new \DomainException('« ' . mb_strimwidth($desc, 0, 60, '…') . ' » : ' . number_fr($qty, 3) . ' demandé(s), il reste '
                        . number_fr($remaining[$sid], 3) . ' à livrer.');
                }
                $remaining[$sid] -= $qty;
            }
            $lines[] = [
                'source_item_id' => $sid, 'product_id' => !empty($it['product_id']) ? (int) $it['product_id'] : null,
                'description' => mb_substr($desc, 0, 2000), 'dimensions' => mb_substr(trim((string) ($it['dimensions'] ?? '')), 0, 60) ?: null,
                'unit' => mb_substr(trim((string) ($it['unit'] ?? '')), 0, 20) ?: null,
                'ordered_quantity' => $sid !== null ? $ordered[$sid] : null, 'quantity' => $qty,
            ];
        }
        if (!$lines) {
            throw new \DomainException('Ajoutez au moins une ligne avec une quantité à livrer.');
        }
        $address = trim((string) ($in['address'] ?? ''));
        if ($address === '') {
            $address = trim(implode(', ', array_filter([$customer['address'] ?? '', $customer['city'] ?? ''])));
        }

        $isProd = ($src['type'] ?? '') === 'production';
        $id = $db->transaction(function (Database $db) use ($customer, $links, $date, $address, $contact, $in, $lines, $isProd): int {
            $id = $db->insert('deliveries', $links + [
                'number' => DocumentNumber::next('delivery'), 'tracking_token' => bin2hex(random_bytes(16)), 'status' => 'ready',
                'customer_id' => $customer['id'], 'delivery_date' => $date,
                'address' => mb_substr($address, 0, 255) ?: null,
                'contact_name' => mb_substr($contact, 0, 150) ?: null,
                'contact_phone' => mb_substr(trim((string) ($in['contact_phone'] ?? '')) ?: (string) ($customer['phone'] ?? ''), 0, 30) ?: null,
                'driver_name' => mb_substr(trim((string) ($in['driver_name'] ?? '')), 0, 150) ?: null,
                'notes' => trim((string) ($in['notes'] ?? '')) ?: null,
                'created_by' => Auth::id(),
            ]);
            foreach ($lines as $i => $l) {
                $db->insert('delivery_items', $l + ['delivery_id' => $id, 'sort_order' => $i,
                    'production_order_item_id' => $links['production_order_id'] && $l['source_item_id'] && $isProd ? $l['source_item_id'] : null]);
            }
            self::history($id, null, 'ready', 'Bon créé');
            $n = $db->fetchColumn('SELECT number FROM deliveries WHERE id = ?', [$id]);
            AuditLog::log('create', 'delivery', 'delivery', $id, 'Bon de livraison ' . $n . ' créé (' . count($lines) . ' ligne(s))');
            return $id;
        });
        return (int) $id;
    }

    public static function find(int $id): array
    {
        $dn = Database::instance()->fetch('SELECT * FROM deliveries WHERE id = ?', [$id]);
        if (!$dn) {
            throw new \DomainException('Bon de livraison introuvable.');
        }
        return $dn;
    }

    /** Départ en livraison : statut « En livraison », l'ordre de production lié passe en « Livraison ». */
    public static function ship(int $id, string $driver = ''): void
    {
        $dn = self::find($id);
        if (!in_array($dn['status'], ['to_prepare', 'ready'], true)) {
            throw new \DomainException('Seul un bon « Préparé » peut partir en livraison.');
        }
        $db = Database::instance();
        $db->update('deliveries', ['status' => 'in_delivery', 'shipped_at' => date('Y-m-d H:i:s'),
            'driver_name' => trim($driver) !== '' ? mb_substr(trim($driver), 0, 150) : $dn['driver_name']], 'id = :id', ['id' => $id]);
        self::history($id, $dn['status'], 'in_delivery', trim($driver) !== '' ? 'Livreur : ' . trim($driver) : null);
        AuditLog::log('status', 'delivery', 'delivery', $id, 'Bon ' . $dn['number'] . ' parti en livraison');
        self::advanceProduction($dn, 'delivery');
        CustomerMailService::delivery($id, 'delivery_shipped');
        \App\Services\Portal\PortalSync::delivery($id, 'shipped');
    }

    /** Livraison confirmée : nom de la personne qui réceptionne obligatoire. */
    public static function deliver(int $id, string $receivedBy, ?string $at = null): void
    {
        $dn = self::find($id);
        if (!in_array($dn['status'], ['to_prepare', 'ready', 'in_delivery'], true)) {
            throw new \DomainException('Ce bon est déjà livré ou annulé.');
        }
        $receivedBy = trim($receivedBy);
        if (mb_strlen($receivedBy) < 2) {
            throw new \DomainException('Indiquez le nom de la personne qui a réceptionné la marchandise.');
        }
        $when = $at && strtotime($at) ? date('Y-m-d H:i:s', strtotime($at)) : date('Y-m-d H:i:s');
        if (strtotime($when) > time() + 300) {
            throw new \DomainException('La date de réception ne peut pas être dans le futur.');
        }
        $db = Database::instance();
        $db->update('deliveries', ['status' => 'delivered', 'delivered_at' => $when, 'recipient_name' => mb_substr($receivedBy, 0, 150),
            'delivered_by' => Auth::id(), 'shipped_at' => $dn['shipped_at'] ?: $when], 'id = :id', ['id' => $id]);
        self::history($id, $dn['status'], 'delivered', 'Réceptionné par ' . $receivedBy);
        AuditLog::log('status', 'delivery', 'delivery', $id, 'Bon ' . $dn['number'] . ' livré, réceptionné par ' . $receivedBy);
        NotificationService::create('delivery_done', 'Livré : ' . $dn['number'], 'Réceptionné par ' . $receivedBy, 'deliveries/' . $id, 'success',
            null, null, null, 'delivery', $id);
        // Ordre de production : terminé quand tout est livré
        if ($dn['production_order_id'] && self::fullyDelivered('production', (int) $dn['production_order_id'])) {
            self::advanceProduction($dn, 'completed');
        }
        if ($dn['sales_order_id'] && self::fullyDelivered('sales_order', (int) $dn['sales_order_id'])) {
            $db->query("UPDATE sales_orders SET status = 'delivered' WHERE id = ? AND status NOT IN ('delivered','completed','cancelled')", [$dn['sales_order_id']]);
        }
        CustomerMailService::delivery($id, 'delivery_delivered');
        \App\Services\Portal\PortalSync::delivery($id, 'delivered');
    }

    public static function cancel(int $id, string $reason): void
    {
        $dn = self::find($id);
        if ($dn['status'] === 'cancelled') {
            throw new \DomainException('Bon déjà annulé.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        if ($dn['status'] === 'delivered' && !Auth::isAdmin()) {
            throw new \DomainException('Un bon livré ne peut être annulé que par un administrateur.');
        }
        Database::instance()->update('deliveries', ['status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 255)], 'id = :id', ['id' => $id]);
        self::history($id, $dn['status'], 'cancelled', $reason);
        AuditLog::log('cancel', 'delivery', 'delivery', $id, 'Bon ' . $dn['number'] . ' annulé : ' . $reason);
    }

    public static function history(int $id, ?string $from, string $to, ?string $note): void
    {
        Database::instance()->insert('delivery_status_history', [
            'delivery_id' => $id, 'from_status' => $from, 'to_status' => $to,
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null, 'user_id' => Auth::id(),
        ]);
    }

    /** Toutes les lignes du document livrées (bons non annulés, statut livré). */
    public static function fullyDelivered(string $type, int $docId): bool
    {
        [, $itemTable, $fk, $dnCol] = self::SOURCES[$type];
        $qtyExpr = $type === 'sale' ? '(it.quantity - it.returned_quantity)' : 'it.quantity';
        $db = Database::instance();
        $short = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM {$itemTable} it WHERE it.{$fk} = ? AND {$qtyExpr} > 0.0005 + COALESCE((SELECT SUM(di.quantity) FROM delivery_items di
               JOIN deliveries dn ON dn.id = di.delivery_id WHERE dn.{$dnCol} = ? AND dn.status = 'delivered' AND di.source_item_id = it.id), 0)",
            [$docId, $docId]
        );
        if ($short === 0) {
            return true;
        }
        if ($type !== 'production') {
            return false;
        }
        // Ordre de production livré par des bons faits depuis la facture / le ticket / le bon de commande :
        // terminé quand au moins un bon est livré et qu'aucun n'est encore en préparation ou en route.
        $own = (int) $db->fetchColumn(
            "SELECT COUNT(*) FROM deliveries dn WHERE dn.production_order_id = ? AND dn.status <> 'cancelled'
               AND dn.invoice_id IS NULL AND dn.sale_id IS NULL AND dn.sales_order_id IS NULL
               AND EXISTS (SELECT 1 FROM delivery_items di WHERE di.delivery_id = dn.id AND di.source_item_id IS NOT NULL)", [$docId]);
        if ($own > 0) {
            return false;
        }
        return (int) $db->fetchColumn("SELECT COUNT(*) FROM deliveries WHERE production_order_id = ? AND status IN ('to_prepare','ready','in_delivery')", [$docId]) === 0
            && (int) $db->fetchColumn("SELECT COUNT(*) FROM deliveries WHERE production_order_id = ? AND status = 'delivered'", [$docId]) > 0;
    }

    /** Avance l'ordre de production lié sans jamais le faire reculer. */
    private static function advanceProduction(array $dn, string $to): void
    {
        if (!$dn['production_order_id']) {
            return;
        }
        $po = Database::instance()->fetch('SELECT id, status FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$dn['production_order_id']]);
        if (!$po || in_array($po['status'], ['cancelled', 'completed'], true)) {
            return;
        }
        $flow = ProductionService::FLOW;
        if (array_search($po['status'], $flow, true) >= array_search($to, $flow, true)) {
            return;
        }
        ProductionService::setStatus((int) $po['id'], $to, 'Bon de livraison ' . $dn['number']);
    }

    /** Données d'impression (A4 / A5 / PDF). */
    public static function printData(int $id): array
    {
        $db = Database::instance();
        $dn = self::find($id);
        $refs = [];
        foreach (self::SOURCES as $type => [$table, , , $col, $label]) {
            if ($dn[$col]) {
                $n = $db->fetchColumn("SELECT number FROM {$table} WHERE id = ?", [$dn[$col]]);
                if ($n) {
                    $refs[] = $label . ' ' . $n;
                }
            }
        }
        return [
            'dn' => $dn, 'customer' => $db->fetch('SELECT * FROM customers WHERE id = ?', [$dn['customer_id']]),
            'items' => $db->fetchAll('SELECT * FROM delivery_items WHERE delivery_id = ? ORDER BY sort_order, id', [$id]),
            'refs' => $refs, 'trackUrl' => TrackingService::url((string) $dn['tracking_token']),
            'qr' => DocumentRenderer::qr(TrackingService::url((string) $dn['tracking_token'])),
            'creator' => $db->fetchColumn('SELECT full_name FROM users WHERE id = ?', [$dn['created_by']]),
            'terms' => (string) Settings::get('delivery_terms', ''),
        ];
    }

    public static function pdf(int $id, string $format = 'a4'): string
    {
        $data = self::printData($id) + ['forPdf' => true, 'format' => $format === 'a5' ? 'a5' : 'a4', 'title' => 'Bon de livraison'];
        return DocumentRenderer::pdfFromHtml(\App\Core\View::render('delivery_notes/print', $data, null), 'portrait', $data['format'] === 'a5' ? 'A5' : 'A4');
    }
}
