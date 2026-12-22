<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Services\NotificationService;
use App\Services\StockService;

/**
 * Stock de puces NFC suivi à l'UID, adossé au stock POS :
 * - un lot reçu crée une entrée de stock POS (`purchase`) sur la matière de la puce (ou de la carte NFC vierge) ;
 * - chaque puce est enregistrée par son UID (import, saisie ou lecture réelle par le pont) dans un lot ;
 * - une puce vérifiée sur une carte sort du stock POS (`consumption`) une seule fois ; une puce défectueuse
 *   sort en `damaged` ; les cartes de démonstration ne touchent jamais au stock.
 * L'UID n'est qu'un identifiant de traçabilité, jamais un secret d'authentification.
 */
final class NfcInventory
{
    public const STATUSES = ['available', 'reserved', 'assigned', 'programmed', 'verified', 'defective', 'blocked'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function tx(string $kind, int $modelId, ?int $batchId, ?int $chipId, ?int $jobId, int $qty, ?int $movement, string $note = ''): void
    {
        self::db()->insert('nfc_inventory_transactions', ['kind' => $kind, 'chip_model_id' => $modelId, 'batch_id' => $batchId, 'chip_id' => $chipId,
            'card_job_id' => $jobId, 'quantity' => $qty, 'stock_movement_id' => $movement, 'user_id' => Auth::id(), 'note' => mb_substr($note, 0, 255) ?: null]);
    }

    /** Matière POS dont le stock représente ce lot (matière de carte NFC vierge, sinon matière de la puce). */
    public static function stockMaterial(?int $batchId, int $modelId): ?int
    {
        $db = self::db();
        if ($batchId) {
            $cm = $db->fetchColumn('SELECT m.material_id FROM nfc_chip_batches b JOIN nfc_card_materials m ON m.id = b.card_material_id WHERE b.id = ?', [$batchId]);
            if ($cm) {
                return (int) $cm;
            }
        }
        return (int) $db->fetchColumn('SELECT material_id FROM nfc_chip_models WHERE id = ?', [$modelId]) ?: null;
    }

    /* ================================================================== Lots */

    public static function batches(int $limit = 100): array
    {
        return self::db()->fetchAll('SELECT b.*, c.code AS chip_code, s.name AS supplier_name, cm.name AS card_material_name,
                (SELECT COUNT(*) FROM nfc_chips ch WHERE ch.batch_id = b.id) AS registered,
                (SELECT COUNT(*) FROM nfc_chips ch WHERE ch.batch_id = b.id AND ch.status = \'available\') AS available,
                (SELECT COUNT(*) FROM nfc_chips ch WHERE ch.batch_id = b.id AND ch.status = \'defective\') AS defective
            FROM nfc_chip_batches b JOIN nfc_chip_models c ON c.id = b.chip_model_id
            LEFT JOIN nfc_suppliers ns ON ns.id = b.nfc_supplier_id LEFT JOIN suppliers s ON s.id = ns.supplier_id
            LEFT JOIN nfc_card_materials cm ON cm.id = b.card_material_id ORDER BY b.id DESC LIMIT ' . max(1, $limit));
    }

    public static function batch(int $id): array
    {
        $b = self::db()->fetch('SELECT b.*, c.code AS chip_code, c.ic_type FROM nfc_chip_batches b JOIN nfc_chip_models c ON c.id = b.chip_model_id WHERE b.id = ?', [$id]);
        if (!$b) {
            throw new \DomainException(t('nfc.err.not_found'));
        }
        $b['registered'] = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ?', [$id]);
        return $b;
    }

    /** Réception d'un lot : entrée de stock POS valorisée, UID facultatifs (un par ligne). */
    public static function receiveBatch(array $in): int
    {
        $db = self::db();
        $model = $db->fetch('SELECT * FROM nfc_chip_models WHERE id = ?', [(int) ($in['chip_model_id'] ?? 0)]);
        if (!$model) {
            throw new \DomainException(t('nfc.err.chip_model'));
        }
        $qty = (int) ($in['quantity_received'] ?? 0);
        if ($qty < 1 || $qty > 100000) {
            throw new \DomainException(t('nfc.err.quantity'));
        }
        $form = in_array($in['form_factor'] ?? '', ['inlay', 'sticker', 'blank_card', 'coin', 'other'], true) ? $in['form_factor'] : 'inlay';
        $cardMat = null;
        if ($form === 'blank_card') {
            $cardMat = (int) $db->fetchColumn('SELECT id FROM nfc_card_materials WHERE id = ? AND is_blank_card = 1', [(int) ($in['card_material_id'] ?? 0)]) ?: null;
            if (!$cardMat) {
                throw new \DomainException(t('nfc.err.blank_material'));
            }
        }
        $supplier = (int) ($in['nfc_supplier_id'] ?? 0) ?: null;
        if ($supplier && !$db->fetchColumn('SELECT id FROM nfc_suppliers WHERE id = ?', [$supplier])) {
            $supplier = null;
        }
        $cost = round(max(0, (float) str_replace(',', '.', (string) ($in['unit_cost'] ?? $model['unit_cost']))), 4);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['received_at'] ?? '')) ? $in['received_at'] : date('Y-m-d');
        $uids = self::parseUids((string) ($in['uids'] ?? ''));
        if (count($uids['valid']) > $qty) {
            throw new \DomainException(t('nfc.err.uids_exceed'));
        }
        $id = $db->transaction(static function (Database $db) use ($model, $qty, $form, $cardMat, $supplier, $cost, $date, $in): int {
            $number = DocumentNumber::next('nfc_batch');
            $id = (int) $db->insert('nfc_chip_batches', ['number' => $number, 'chip_model_id' => $model['id'], 'nfc_supplier_id' => $supplier,
                'supplier_lot' => mb_substr(trim((string) ($in['supplier_lot'] ?? '')), 0, 80) ?: null, 'form_factor' => $form, 'card_material_id' => $cardMat,
                'quantity_received' => $qty, 'unit_cost' => $cost, 'received_at' => $date, 'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null,
                'created_by' => Auth::id()]);
            $mat = self::stockMaterial($id, (int) $model['id']);
            $mv = $mat ? StockService::move('material', $mat, $qty, 'purchase', $cost, 'nfc_batch', $id, 'Lot NFC ' . $number . ' (' . $model['code'] . ')') : null;
            $db->update('nfc_chip_batches', ['stock_movement_id' => $mv], 'id = :id', ['id' => $id]);
            self::tx('receive', (int) $model['id'], $id, null, null, $qty, $mv, 'Réception ' . $number);
            return $id;
        });
        if ($uids['valid']) {
            self::registerUids($id, implode("\n", $uids['valid']), 'import');
        }
        AuditLog::log('create', 'nfc', 'nfc_chip_batch', $id, 'Réception lot NFC (' . $qty . ' × ' . $model['code'] . ')');
        return $id;
    }

    /** @return array{valid: string[], invalid: string[]} */
    public static function parseUids(string $text): array
    {
        $valid = [];
        $invalid = [];
        foreach (preg_split('/[\r\n,;]+/', $text) ?: [] as $l) {
            $l = trim($l);
            if ($l === '') {
                continue;
            }
            $u = NfcNdef::normalizeUid($l);
            if ($u === null) {
                $invalid[] = mb_substr($l, 0, 40);
            } else {
                $valid[$u] = $u;
            }
        }
        return ['valid' => array_values($valid), 'invalid' => $invalid];
    }

    /**
     * Enregistre des UID dans un lot (doublons et dépassement de la quantité reçue refusés).
     * @return array{added: int, duplicates: string[], invalid: string[]}
     */
    public static function registerUids(int $batchId, string $text, string $via = 'manual'): array
    {
        $b = self::batch($batchId);
        $p = self::parseUids($text);
        $db = self::db();
        $dups = [];
        $added = 0;
        $db->transaction(static function (Database $db) use ($b, $p, $via, &$dups, &$added): void {
            $room = (int) $b['quantity_received'] - (int) $db->fetchColumn('SELECT COUNT(*) FROM nfc_chips WHERE batch_id = ? FOR UPDATE', [$b['id']]);
            foreach ($p['valid'] as $u) {
                if ($db->fetchColumn('SELECT id FROM nfc_chips WHERE uid = ?', [$u])) {
                    $dups[] = $u;
                    continue;
                }
                if ($added >= $room) {
                    throw new \DomainException(t('nfc.err.batch_full', ['n' => $b['number']]));
                }
                $db->insert('nfc_chips', ['uid' => $u, 'chip_model_id' => $b['chip_model_id'], 'batch_id' => $b['id'], 'status' => 'available',
                    'registered_via' => in_array($via, ['import', 'bridge', 'manual'], true) ? $via : 'manual']);
                $added++;
            }
            if ($added) {
                self::tx('register', (int) $b['chip_model_id'], (int) $b['id'], null, null, $added, null, $added . ' UID enregistré(s)');
            }
        });
        return ['added' => $added, 'duplicates' => $dups, 'invalid' => $p['invalid']];
    }

    /**
     * Puce lue par un lecteur : renvoie la fiche, en l'enregistrant si besoin dans le plus ancien lot ouvert du
     * modèle détecté qui a encore de la place (si l'enregistrement automatique est activé).
     */
    public static function chipForUid(string $uid, int $modelId, bool $autoRegister, bool $demo, ?int $preferredBatch = null): array
    {
        $db = self::db();
        $c = $db->fetch('SELECT * FROM nfc_chips WHERE uid = ?', [$uid]);
        if ($c) {
            if ((int) $c['chip_model_id'] !== $modelId) {
                throw new NfcHardwareException('model_mismatch', t('nfc.err.uid_model'));
            }
            return $c;
        }
        if ($demo) {
            $id = (int) $db->insert('nfc_chips', ['uid' => $uid, 'chip_model_id' => $modelId, 'status' => 'available', 'registered_via' => 'bridge', 'is_demo' => 1,
                'notes' => 'Lecteur de démonstration']);
            return $db->fetch('SELECT * FROM nfc_chips WHERE id = ?', [$id]);
        }
        if (!$autoRegister) {
            throw new NfcHardwareException('unknown_uid', t('nfc.err.unknown_uid'));
        }
        $batch = $db->fetchColumn("SELECT b.id FROM nfc_chip_batches b WHERE b.chip_model_id = ? AND b.status = 'open'
            AND b.quantity_received > (SELECT COUNT(*) FROM nfc_chips c WHERE c.batch_id = b.id) ORDER BY b.id = ? DESC, b.received_at, b.id LIMIT 1", [$modelId, (int) $preferredBatch]);
        if (!$batch) {
            throw new NfcHardwareException('no_batch', t('nfc.err.no_batch'));
        }
        $id = (int) $db->insert('nfc_chips', ['uid' => $uid, 'chip_model_id' => $modelId, 'batch_id' => $batch, 'status' => 'available', 'registered_via' => 'bridge']);
        self::tx('register', $modelId, (int) $batch, $id, null, 1, null, 'UID ' . $uid . ' lu par le lecteur');
        return $db->fetch('SELECT * FROM nfc_chips WHERE id = ?', [$id]);
    }

    /** Sortie de stock POS d'une puce (une seule fois). */
    public static function consume(array $chip, ?int $jobId, string $type = 'consumption', string $note = ''): ?int
    {
        if ((int) $chip['is_demo'] || $chip['stock_consumed_at']) {
            return null;
        }
        $mat = self::stockMaterial($chip['batch_id'] ? (int) $chip['batch_id'] : null, (int) $chip['chip_model_id']);
        $mv = $mat ? StockService::move('material', $mat, -1, $type, null, 'nfc_job', $jobId, ($note ?: 'Puce NFC ' . $chip['uid']), null, true) : null;
        self::db()->update('nfc_chips', ['stock_consumed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $chip['id']]);
        self::tx($type === 'consumption' ? 'consume' : 'defective', (int) $chip['chip_model_id'], $chip['batch_id'] ? (int) $chip['batch_id'] : null, (int) $chip['id'], $jobId, 1, $mv, $note);
        self::lowStockAlerts();
        return $mv;
    }

    /** Changement manuel de statut (bloquer, débloquer, déclarer défectueuse). */
    public static function setStatus(int $chipId, string $to, string $note = ''): void
    {
        $db = self::db();
        $c = $db->fetch('SELECT * FROM nfc_chips WHERE id = ?', [$chipId]) ?? throw new \DomainException(t('nfc.err.not_found'));
        $allowed = ['blocked' => ['available', 'reserved'], 'available' => ['blocked'], 'defective' => ['available', 'reserved', 'blocked', 'assigned', 'programmed', 'verified']];
        if (!isset($allowed[$to]) || !in_array($c['status'], $allowed[$to], true)) {
            throw new \DomainException(t('nfc.err.chip_transition'));
        }
        $db->transaction(static function (Database $db) use ($c, $to, $note): void {
            $db->update('nfc_chips', ['status' => $to, 'notes' => mb_substr($note, 0, 255) ?: $c['notes']], 'id = :id', ['id' => $c['id']]);
            if ($to === 'defective') {
                $unit = $db->fetch('SELECT id, card_job_id FROM nfc_chip_assignments WHERE chip_id = ?', [$c['id']]);
                self::consume($c, $unit ? (int) $unit['card_job_id'] : null, 'damaged', 'Puce défectueuse ' . $c['uid'] . ($note ? ' — ' . $note : ''));
                if (!$c['stock_consumed_at'] && (int) $c['is_demo']) {
                    self::tx('defective', (int) $c['chip_model_id'], $c['batch_id'] ? (int) $c['batch_id'] : null, (int) $c['id'], null, 1, null, $note);
                }
            } else {
                self::tx($to === 'blocked' ? 'block' : 'unblock', (int) $c['chip_model_id'], $c['batch_id'] ? (int) $c['batch_id'] : null, (int) $c['id'], null, 1, null, $note);
            }
        });
        AuditLog::log('status', 'nfc', 'nfc_chip', $chipId, 'Puce ' . $c['uid'] . ' : ' . $c['status'] . ' → ' . $to);
    }

    public static function chips(array $f, int $limit = 200): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['status']) && in_array($f['status'], self::STATUSES, true)) {
            $w[] = 'ch.status = ?';
            $p[] = $f['status'];
        }
        if (!empty($f['batch_id'])) {
            $w[] = 'ch.batch_id = ?';
            $p[] = (int) $f['batch_id'];
        }
        if (!empty($f['q'])) {
            $w[] = 'ch.uid LIKE ?';
            $p[] = '%' . strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $f['q'])) . '%';
        }
        if (empty($f['demo'])) {
            $w[] = 'ch.is_demo = 0';
        }
        return self::db()->fetchAll('SELECT ch.*, c.code AS chip_code, b.number AS batch_number, a.id AS unit_id, a.unit_no, j.id AS job_id, j.number AS job_number
            FROM nfc_chips ch JOIN nfc_chip_models c ON c.id = ch.chip_model_id LEFT JOIN nfc_chip_batches b ON b.id = ch.batch_id
            LEFT JOIN nfc_chip_assignments a ON a.chip_id = ch.id LEFT JOIN nfc_card_production_jobs j ON j.id = a.card_job_id
            WHERE ' . implode(' AND ', $w) . ' ORDER BY ch.id DESC LIMIT ' . max(1, $limit), $p);
    }

    public static function transactions(int $limit = 100): array
    {
        return self::db()->fetchAll('SELECT t.*, c.code AS chip_code, ch.uid, b.number AS batch_number, j.number AS job_number, u.full_name
            FROM nfc_inventory_transactions t JOIN nfc_chip_models c ON c.id = t.chip_model_id LEFT JOIN nfc_chips ch ON ch.id = t.chip_id
            LEFT JOIN nfc_chip_batches b ON b.id = t.batch_id LEFT JOIN nfc_card_production_jobs j ON j.id = t.card_job_id LEFT JOIN users u ON u.id = t.user_id
            ORDER BY t.id DESC LIMIT ' . max(1, $limit));
    }

    /** Synthèse par modèle : stock POS, puces enregistrées par statut, besoin des commandes en cours. */
    public static function summary(): array
    {
        $db = self::db();
        $rows = [];
        foreach (NfcCatalog::chipModels() as $m) {
            $st = [];
            foreach ($db->fetchAll('SELECT status, COUNT(*) AS n FROM nfc_chips WHERE chip_model_id = ? AND is_demo = 0 GROUP BY status', [$m['id']]) as $r) {
                $st[$r['status']] = (int) $r['n'];
            }
            $need = (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_chip_assignments a JOIN nfc_card_production_jobs j ON j.id = a.card_job_id
                JOIN nfc_card_products p ON p.id = j.card_product_id WHERE p.chip_model_id = ? AND p.route = 'custom' AND a.status = 'pending' AND j.status = 'open'", [$m['id']]);
            $rows[] = $m + ['by_status' => $st, 'pending_need' => $need, 'low' => (float) $m['stock_quantity'] < (int) $m['min_stock']];
        }
        return $rows;
    }

    public static function lowStockAlerts(): int
    {
        $n = 0;
        foreach (self::db()->fetchAll('SELECT c.code, c.min_stock, m.id AS mid, m.stock_quantity FROM nfc_chip_models c JOIN materials m ON m.id = c.material_id
            WHERE c.is_active = 1 AND m.stock_quantity < c.min_stock
            UNION ALL SELECT cm.code, m.min_stock, m.id, m.stock_quantity FROM nfc_card_materials cm JOIN materials m ON m.id = cm.material_id
            WHERE cm.is_active = 1 AND cm.is_blank_card = 1 AND m.stock_quantity < m.min_stock') as $r) {
            NotificationService::create('low_stock', t('nfc.stock.low_title', ['c' => $r['code']]), t('nfc.stock.low_body', ['q' => (float) $r['stock_quantity'], 'min' => (int) $r['min_stock']]),
                'nfc/inventory', 'warning', null, null, 'nfc_low_' . $r['mid'] . '_' . date('Ymd'));
            $n++;
        }
        return $n;
    }
}
