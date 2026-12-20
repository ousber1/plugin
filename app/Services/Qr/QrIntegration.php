<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;
use App\Services\ProductionService;
use App\Services\Stationery\StationeryDesigns;

/**
 * Liens avec le POS : produit, client, commande (ligne de commande), création papeterie (éditeur visuel),
 * ordre de production avec fichiers d'impression. Toutes ces actions exigent un QR validé par le test de lecture,
 * sauf le simple rattachement client / produit / commande.
 */
final class QrIntegration
{
    private static function db(): Database
    {
        return Database::instance();
    }

    /** Rattache le QR à un client, un produit, une commande et / ou une ligne de commande. */
    public static function link(int $id, array $in): void
    {
        $q = QrCodes::find($id);
        $row = [];
        foreach (['customer_id', 'product_id', 'sales_order_id', 'sales_order_item_id', 'campaign_id'] as $k) {
            if (array_key_exists($k, $in)) {
                $row[$k] = (int) $in[$k] ?: null;
            }
        }
        if (!$row) {
            return;
        }
        if (!empty($row['sales_order_id']) && empty($row['customer_id']) && !array_key_exists('customer_id', $in)) {
            $row['customer_id'] = (int) self::db()->fetchColumn('SELECT customer_id FROM sales_orders WHERE id = ?', [$row['sales_order_id']]) ?: $q['customer_id'];
        }
        QrCodes::checkLinks($row + ['customer_id' => $q['customer_id'], 'sales_order_id' => $row['sales_order_id'] ?? $q['sales_order_id']]);
        $row['updated_by'] = Auth::id();
        self::db()->update('qr_codes', $row, 'id = :id', ['id' => $id]);
        QrLog::log('link', 'Liens POS mis à jour (' . implode(', ', array_map(static fn($k, $v) => $k . '=' . ($v ?? '—'), array_keys($row), $row)) . ')', $id);
    }

    public static function forCustomer(int $customerId): array
    {
        return QrCodes::list(['customer_id' => $customerId], 50);
    }

    public static function forProduct(int $productId): array
    {
        return QrCodes::list(['product_id' => $productId], 50);
    }

    public static function forOrder(int $orderId): array
    {
        return QrCodes::list(['sales_order_id' => $orderId], 50);
    }

    /** Créations papeterie modifiables où le QR peut être inséré. */
    public static function stationeryTargets(?int $customerId): array
    {
        $p = [];
        $w = "d.deleted_at IS NULL AND d.status IN ('draft','design','waiting_approval','approved')";
        if ($customerId) {
            $w .= ' AND d.customer_id = ?';
            $p[] = $customerId;
        }
        try {
            return self::db()->fetchAll("SELECT d.id, d.number, d.title, d.status FROM stationery_designs d WHERE $w ORDER BY d.id DESC LIMIT 50", $p);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Insère le QR dans une création de l'éditeur visuel (papeterie) : élément QR carré, au coin bas-droit
     * de la zone de sécurité de la première face. Le contenu exact du QR est repris ; l'éditeur le dessine en
     * modules carrés de la couleur du QR, sans déformation (élément toujours carré).
     */
    public static function insertIntoStationery(int $id, int $designId): array
    {
        $q = QrCodes::find($id);
        QrCodes::requireReady($q);
        if (mb_strlen((string) $q['payload']) > 500) {
            throw new \DomainException(t('qr.err.payload_editor'));
        }
        $d = StationeryDesigns::get($designId);
        if ($q['customer_id'] && (int) $d['customer_id'] !== (int) $q['customer_id']) {
            throw new \DomainException(t('qr.err.other_customer'));
        }
        $layout = $d['layout'];
        $pg = $layout['page'];
        $safe = (float) ($pg['safe'] ?? 3);
        $size = round(min((float) $q['design']['size_mm'], (float) $pg['w'] * 0.4, (float) $pg['h'] * 0.4), 1);
        $min = QrEngine::matrix((string) $q['payload'], $q['design']['ecc']);
        $minMm = $min ? count($min) * QrSettings::num('min_module_mm') : 0;
        $layout['pages'][0]['elements'][] = ['id' => 'q' . bin2hex(random_bytes(4)), 'type' => 'qrcode', 'name' => 'QR ' . $q['number'],
            'x' => round((float) $pg['w'] - $safe - $size, 2), 'y' => round((float) $pg['h'] - $safe - $size, 2), 'w' => $size, 'h' => $size, 'rot' => 0,
            'locked' => false, 'hidden' => false, 'group' => null, 'props' => ['content' => (string) $q['payload'], 'color' => $q['design']['fg']]];
        $v = StationeryDesigns::saveLayout($designId, $layout, null);
        QrLog::log('insert_design', 'Inséré dans la création papeterie ' . $d['number'] . ' (' . $size . ' mm)', $id);
        return ['design_id' => $designId, 'number' => $d['number'], 'version' => $v, 'size_mm' => $size, 'small' => $size < $minMm];
    }

    /**
     * Envoi en production : rattache à l'ordre de production de la commande liée (créé si besoin) ou crée
     * un ordre dédié, puis joint le PDF d'impression (traits de coupe) et le SVG vectoriel. Une seule fois par QR.
     */
    public static function sendToProduction(int $id, array $in): array
    {
        $q = QrCodes::find($id);
        QrCodes::requireReady($q);
        $db = self::db();
        if ($q['production_order_id'] && $db->fetchColumn("SELECT id FROM production_orders WHERE id = ? AND deleted_at IS NULL AND status <> 'cancelled'", [$q['production_order_id']])) {
            throw new \DomainException(t('qr.err.already_production', ['n' => $q['production_number']]));
        }
        $qty = max(1, min(1000000, (int) ($in['quantity'] ?? 1)));
        $poId = null;
        if ($q['sales_order_id']) {
            $poId = (int) $db->fetchColumn("SELECT id FROM production_orders WHERE sales_order_id = ? AND deleted_at IS NULL AND status <> 'cancelled' ORDER BY id LIMIT 1", [$q['sales_order_id']]) ?: null;
            $poId ??= ProductionService::fromSalesOrder((int) $q['sales_order_id']);
        } else {
            if (!$q['customer_id']) {
                throw new QrValidationException(['customer_id' => 'customer_required']);
            }
            $g = QrCodes::geometry($q)[0];
            $mm = $q['design']['size_mm'] / $g['n'];
            $poId = ProductionService::save(null, ['customer_id' => $q['customer_id'], 'title' => mb_substr('QR ' . $q['number'] . ' — ' . $q['name'], 0, 190),
                'deadline' => $in['deadline'] ?? null, 'priority' => $in['priority'] ?? 'normal',
                'instructions' => mb_substr(trim((string) ($in['instructions'] ?? '')), 0, 4000) ?: null],
                [['description' => 'QR code ' . $q['number'] . ' — ' . $q['name'] . ' (' . round($g['W'] * $mm, 1) . ' × ' . round($g['H'] * $mm, 1) . ' mm)',
                    'product_id' => $q['product_id'], 'quantity' => $qty, 'width' => round($g['W'] * $mm / 10, 2), 'height' => round($g['H'] * $mm / 10, 2)]]);
        }
        $files = [];
        foreach ([['pdf', ['marks' => true]], ['svg', []]] as [$fmt, $opt]) {
            $x = QrCodes::export($q, $fmt, $opt);
            $folder = 'production/' . $poId;
            $dir = BASE_PATH . '/storage/uploads/' . $folder;
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $name = bin2hex(random_bytes(16)) . '.' . $fmt;
            file_put_contents($dir . '/' . $name, $x['content']);
            $files[] = (int) $db->insert('production_files', ['production_order_id' => $poId, 'file_type' => 'artwork', 'original_name' => $x['name'],
                'stored_name' => $folder . '/' . $name, 'mime_type' => $x['mime'], 'file_size' => strlen($x['content']),
                'description' => mb_substr('QR ' . $q['number'] . ' — ' . ($fmt === 'pdf' ? 'PDF d\'impression (traits de coupe)' : 'SVG vectoriel') . ' — test de lecture réussi le '
                    . date('d/m/Y H:i', strtotime((string) $q['verified_at'])), 0, 255), 'uploaded_by' => Auth::id()]);
        }
        $note = "QR " . $q['number'] . ' (' . $q['qr_type'] . ', ' . ($q['mode'] === 'dynamic' ? 'dynamique → ' . $q['redirect_url'] : 'statique') . ")\n"
            . 'Contenu vérifié par décodage : ' . mb_strimwidth((string) $q['payload'], 0, 300, '…') . "\n"
            . 'Taille du QR : ' . $q['design']['size_mm'] . ' mm (zone de silence ' . $q['design']['quiet'] . ' modules, correction ' . $q['design']['ecc'] . ")\n"
            . 'Ne pas redimensionner de façon non proportionnelle. Imprimer le PDF joint.';
        $db->query("UPDATE production_orders SET instructions = CONCAT(COALESCE(instructions, ''), IF(instructions IS NULL OR instructions = '', '', '\n\n'), ?) WHERE id = ?", [$note, $poId]);
        $db->update('qr_codes', ['production_order_id' => $poId, 'updated_by' => Auth::id()], 'id = :id', ['id' => $id]);
        $num = (string) $db->fetchColumn('SELECT number FROM production_orders WHERE id = ?', [$poId]);
        QrLog::log('production', 'Envoyé en production : ' . $num . ' (' . count($files) . ' fichiers joints)', $id);
        return ['production_order_id' => $poId, 'number' => $num, 'files' => $files];
    }
}
