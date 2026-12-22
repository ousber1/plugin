<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Logger;
use App\Core\Settings;
use App\Services\DeliveryNoteService;
use App\Services\ProductionService;
use App\Services\QuotationService;
use App\Services\StockService;

/**
 * Commandes de cartes NFC (une par client / produit / quantité) : une ligne par carte physique, devis →
 * bon de commande → ordre de production POS, deux parcours de fabrication, consommations de stock,
 * reprises et livraison. L'ordre de production POS suit les étapes de la commande NFC.
 *
 * Parcours A (carte NFC prête) : conception → BAT → impression → personnalisation → programmation → contrôle → livraison.
 * Parcours B (fabrication)     : conception → BAT → préparation matière → impression → intégration puce → finition
 *                                → programmation → contrôle → livraison.
 */
final class NfcJobs
{
    public const ROUTES = [
        'ready_made' => ['new', 'design', 'approval', 'printing', 'personalization', 'programming', 'qc', 'ready', 'delivered'],
        'custom' => ['new', 'design', 'approval', 'material_prep', 'printing', 'embedding', 'finishing', 'programming', 'qc', 'ready', 'delivered'],
    ];

    /** Étape NFC → statut de l'ordre de production POS. */
    public const PO_STATUS = ['new' => 'order', 'design' => 'design', 'approval' => 'design_validation', 'material_prep' => 'production', 'printing' => 'production',
        'personalization' => 'production', 'embedding' => 'production', 'finishing' => 'finishing', 'programming' => 'production', 'qc' => 'quality_control',
        'ready' => 'ready', 'delivered' => 'completed'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function find(int $id): ?array
    {
        $j = self::db()->fetch('SELECT j.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name, c.phone AS customer_phone,
                p.name AS product_name, p.code AS product_code, so.number AS so_number, po.number AS po_number, po.status AS po_status, u.full_name AS assignee,
                pr.full_name AS profile_name, pr.number AS profile_number, pr.status AS profile_status
            FROM nfc_card_production_jobs j JOIN customers c ON c.id = j.customer_id JOIN nfc_card_products p ON p.id = j.card_product_id
            LEFT JOIN sales_orders so ON so.id = j.sales_order_id LEFT JOIN production_orders po ON po.id = j.production_order_id
            LEFT JOIN users u ON u.id = j.assigned_to LEFT JOIN nfc_digital_profiles pr ON pr.id = j.profile_id WHERE j.id = ?', [$id]);
        if (!$j) {
            return null;
        }
        $j['finishings'] = json_decode((string) ($j['finishings'] ?? '[]'), true) ?: [];
        $j['cost'] = json_decode((string) ($j['cost_snapshot'] ?? 'null'), true);
        $j['stages'] = self::ROUTES[$j['route']];
        $j['counts'] = self::counts($id);
        return $j;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('nfc.err.not_found'));
    }

    public static function counts(int $id): array
    {
        $c = ['pending' => 0, 'programmed' => 0, 'verified' => 0, 'qc_passed' => 0, 'qc_failed' => 0, 'defective' => 0, 'delivered' => 0, 'revoked' => 0, 'demo' => 0];
        foreach (self::db()->fetchAll('SELECT status, is_demo, COUNT(*) AS n FROM nfc_chip_assignments WHERE card_job_id = ? GROUP BY status, is_demo', [$id]) as $r) {
            $c[$r['status']] += (int) $r['n'];
            if ((int) $r['is_demo']) {
                $c['demo'] += (int) $r['n'];
            }
        }
        $c['active'] = $c['pending'] + $c['programmed'] + $c['verified'] + $c['qc_passed'] + $c['qc_failed'] + $c['delivered'];
        return $c;
    }

    public static function list(array $f, int $limit = 200): array
    {
        $w = ['1=1'];
        $a = [];
        foreach (['status', 'stage', 'route'] as $k) {
            if (!empty($f[$k])) {
                $w[] = "j.$k = ?";
                $a[] = (string) $f[$k];
            }
        }
        if (!empty($f['customer_id'])) {
            $w[] = 'j.customer_id = ?';
            $a[] = (int) $f['customer_id'];
        }
        if (!empty($f['q'])) {
            $w[] = '(j.number LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ?)';
            array_push($a, '%' . $f['q'] . '%', '%' . $f['q'] . '%', '%' . $f['q'] . '%');
        }
        return self::db()->fetchAll('SELECT j.*, COALESCE(NULLIF(c.company_name, \'\'), c.full_name) AS customer_name, p.name AS product_name, so.number AS so_number,
                (SELECT COUNT(*) FROM nfc_chip_assignments a WHERE a.card_job_id = j.id AND a.status IN (\'verified\',\'qc_passed\',\'delivered\') AND a.is_demo = 0) AS done_units,
                (SELECT COUNT(*) FROM nfc_chip_assignments a WHERE a.card_job_id = j.id AND a.status NOT IN (\'defective\',\'revoked\')) AS active_units
            FROM nfc_card_production_jobs j JOIN customers c ON c.id = j.customer_id JOIN nfc_card_products p ON p.id = j.card_product_id
            LEFT JOIN sales_orders so ON so.id = j.sales_order_id WHERE ' . implode(' AND ', $w) . ' ORDER BY j.status = \'open\' DESC, j.deadline IS NULL, j.deadline, j.id DESC LIMIT ' . max(1, $limit), $a);
    }

    public static function units(int $id): array
    {
        return self::db()->fetchAll('SELECT a.*, ch.uid, ch.status AS chip_status, p.full_name AS profile_name, p.number AS profile_number, p.status AS profile_status,
                (SELECT GROUP_CONCAT(CONCAT(q.check_type, \':\', q.result) ORDER BY q.id SEPARATOR \',\') FROM nfc_quality_checks q WHERE q.unit_id = a.id) AS checks
            FROM nfc_chip_assignments a JOIN nfc_digital_profiles p ON p.id = a.profile_id LEFT JOIN nfc_chips ch ON ch.id = a.chip_id
            WHERE a.card_job_id = ? ORDER BY a.unit_no', [$id]);
    }

    /* ================================================================== Création */

    /**
     * Nouvelle commande de cartes : profil (existant ou créé), chiffrage, une ligne par carte, et — sauf refus —
     * devis accepté → bon de commande → ordre de production POS.
     */
    public static function create(array $in): int
    {
        $db = self::db();
        $customer = (int) ($in['customer_id'] ?? 0);
        if (!$customer || !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customer])) {
            throw new \DomainException(t('nfc.err.customer'));
        }
        $product = NfcCatalog::product((int) ($in['card_product_id'] ?? 0));
        if (!(int) $product['is_active']) {
            throw new \DomainException(t('nfc.err.product_inactive'));
        }
        $qty = (int) ($in['quantity'] ?? 0);
        if ($qty < 1 || $qty > 10000) {
            throw new \DomainException(t('nfc.err.quantity'));
        }
        $fin = array_values(array_unique(array_filter(array_map('strval', (array) ($in['finishings'] ?? $product['default_finishings'])))));
        $profileId = (int) ($in['profile_id'] ?? 0);
        if ($profileId) {
            $p = NfcProfiles::get($profileId);
            if ((int) $p['customer_id'] !== $customer) {
                throw new \DomainException(t('nfc.err.profile_customer'));
            }
            if ($p['status'] === 'revoked') {
                throw new \DomainException(t('nfc.err.revoked'));
            }
        } else {
            $profileId = NfcProfiles::create($customer, is_array($in['profile'] ?? null) ? $in['profile'] : []);
        }
        $cost = NfcCosting::compute($product, $qty, $fin);
        $deadline = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($in['deadline'] ?? '')) ? $in['deadline'] : null;
        $id = $db->transaction(static function (Database $db) use ($customer, $product, $qty, $fin, $profileId, $cost, $deadline, $in): int {
            $id = (int) $db->insert('nfc_card_production_jobs', ['number' => DocumentNumber::next('nfc_job'), 'customer_id' => $customer, 'card_product_id' => $product['id'],
                'route' => $product['route'], 'quantity' => $qty, 'profile_id' => $profileId, 'stage' => 'new', 'status' => 'open', 'finishings' => json_encode($fin),
                'cost_snapshot' => json_encode($cost, JSON_UNESCAPED_UNICODE), 'unit_price' => $cost['unit_price'], 'total_price' => $cost['total_price'],
                'total_cost' => $cost['total_cost'], 'assigned_to' => (int) ($in['assigned_to'] ?? 0) ?: null, 'deadline' => $deadline,
                'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 4000) ?: null, 'created_by' => Auth::id()]);
            $url = NfcProfiles::url(NfcProfiles::get($profileId));
            for ($i = 1; $i <= $qty; $i++) {
                $db->insert('nfc_chip_assignments', ['card_job_id' => $id, 'unit_no' => $i, 'profile_id' => $profileId, 'url' => $url, 'status' => 'pending']);
            }
            if (!$db->fetchColumn("SELECT id FROM nfc_profile_subscriptions WHERE profile_id = ? AND status = 'active'", [$profileId])) {
                NfcProfiles::addSubscription($profileId, 'included', date('Y-m-d'), 0.0);
            }
            return $id;
        });
        if (!isset($in['create_order']) || !empty($in['create_order'])) {
            self::createOrder($id);
        }
        AuditLog::log('create', 'nfc', 'nfc_card_job', $id, 'Commande de cartes NFC (' . $qty . ' × ' . $product['code'] . ')');
        return $id;
    }

    /** Devis accepté → bon de commande → ordre de production POS (une seule fois). */
    public static function createOrder(int $id): array
    {
        $j = self::get($id);
        if ($j['sales_order_id']) {
            throw new \DomainException(t('nfc.err.already_ordered'));
        }
        $product = NfcCatalog::product((int) $j['card_product_id']);
        $desc = $product['name'] . ' — ' . $j['number'] . ' · ' . number_format((float) $product['width_mm'], 0) . '×' . number_format((float) $product['height_mm'], 0) . ' mm'
            . ' · puce ' . $product['chip_code'] . ($j['cost']['finishings'] ? ' · ' . implode(', ', $j['cost']['finishings']) : '') . ' · profil hébergé ' . ($j['profile_number'] ?? '');
        return self::db()->transaction(static function (Database $db) use ($j, $product, $desc, $id): array {
            $qid = QuotationService::save(null, ['customer_id' => $j['customer_id'], 'title' => 'Cartes NFC ' . $j['number'],
                'items' => [['type' => 'product', 'product_id' => (int) $product['product_id'], 'quantity' => (int) $j['quantity'], 'unit_price' => (float) $j['unit_price'],
                    'description' => mb_substr($desc, 0, 400)]], 'delivery_date' => $j['deadline'], 'notes' => 'Commande de cartes NFC ' . $j['number']]);
            QuotationService::setStatus($qid, 'accepted', 'Commande NFC ' . $j['number']);
            $soId = QuotationService::toSalesOrder($qid);
            $poId = ProductionService::fromSalesOrder($soId);
            $db->update('production_orders', ['instructions' => mb_substr(self::instructions($j, $product), 0, 60000), 'deadline' => $j['deadline'] ? $j['deadline'] . ' 18:00:00' : null],
                'id = :id', ['id' => $poId]);
            $db->update('nfc_card_production_jobs', ['quotation_id' => $qid, 'sales_order_id' => $soId, 'production_order_id' => $poId], 'id = :id', ['id' => $id]);
            $db->query('UPDATE nfc_profile_subscriptions SET sales_order_id = ? WHERE profile_id = ? AND sales_order_id IS NULL', [$soId, $j['profile_id']]);
            return ['quotation_id' => $qid, 'sales_order_id' => $soId, 'production_order_id' => $poId];
        });
    }

    private static function instructions(array $j, array $p): string
    {
        $route = $j['route'] === 'custom'
            ? "Parcours B (fabrication) : préparation matière → impression → intégration de la puce dans la zone d'antenne → finition → programmation → contrôle → livraison."
            : 'Parcours A (carte NFC prête) : impression sur carte NFC vierge → personnalisation → programmation → contrôle → livraison.';
        return 'CARTES NFC ' . $j['number'] . ' — ' . $p['name'] . "\n" . 'Quantité : ' . $j['quantity'] . ' · Matière : ' . $p['material_name'] . ' · Puce : ' . $p['chip_code']
            . "\n" . $route . "\n" . 'La puce reçoit l\'URL du profil hébergé (jamais de données personnelles) ; aucune puce n\'est verrouillée.'
            . "\n" . 'Programmation et vérification : module Cartes NFC → Station de programmation (lecteur réel). Livraison seulement après contrôle qualité.';
    }

    /* ================================================================== Étapes */

    public static function nextStage(array $j): ?string
    {
        $flow = self::ROUTES[$j['route']];
        $i = array_search($j['stage'], $flow, true);
        return $i !== false && isset($flow[$i + 1]) && $flow[$i + 1] !== 'delivered' ? $flow[$i + 1] : null;
    }

    /** Passage à une étape (la suivante, ou un retour en arrière pour reprise). Contrôles bloquants inclus. */
    public static function advance(int $id, string $to, string $note = ''): void
    {
        $j = self::get($id);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        $flow = self::ROUTES[$j['route']];
        $from = array_search($j['stage'], $flow, true);
        $target = array_search($to, $flow, true);
        if ($target === false || $to === 'delivered' || ($target > $from + 1)) {
            throw new \DomainException(t('nfc.err.stage_order'));
        }
        if ($target > $from) {
            self::assertCanEnter($j, $to);
        }
        self::db()->update('nfc_card_production_jobs', ['stage' => $to], 'id = :id', ['id' => $id]);
        if ($to === 'printing' && $target > $from) {
            NfcDesigns::attachPrintFile($id);
        }
        self::syncPo($j, $to, ($target < $from ? 'Reprise : ' : 'Cartes NFC : ') . t('nfc.stage.' . $to) . ($note !== '' ? ' — ' . $note : ''));
        AuditLog::log('status', 'nfc', 'nfc_card_job', $id, $j['number'] . ' : ' . $j['stage'] . ' → ' . $to . ($note !== '' ? ' (' . $note . ')' : ''));
    }

    private static function assertCanEnter(array $j, string $to): void
    {
        $c = $j['counts'];
        $flow = self::ROUTES[$j['route']];
        $approvalIdx = array_search('approval', $flow, true);
        if (array_search($to, $flow, true) > $approvalIdx) {
            $d = NfcDesigns::forJob((int) $j['id']);
            if (!$d || $d['status'] !== 'approved') {
                throw new \DomainException(t('nfc.err.design_not_approved'));
            }
        }
        if ($to === 'approval') {
            $d = NfcDesigns::forJob((int) $j['id']);
            if (!$d) {
                throw new \DomainException(t('nfc.err.no_design'));
            }
            if ($d['status'] === 'draft') {
                throw new \DomainException(t('nfc.err.proof_first'));
            }
        }
        if ($to === 'qc' && ($c['pending'] > 0 || $c['programmed'] > 0)) {
            throw new \DomainException(t('nfc.err.programming_incomplete', ['n' => $c['pending'] + $c['programmed']]));
        }
        if ($to === 'ready' && ($c['qc_passed'] < 1 || $c['qc_passed'] !== $c['active'] - $c['delivered'] || $c['demo'] > 0)) {
            throw new \DomainException(t('nfc.err.qc_incomplete'));
        }
    }

    private static function syncPo(array $j, string $stage, string $note): void
    {
        if (!$j['production_order_id']) {
            return;
        }
        $to = self::PO_STATUS[$stage] ?? null;
        if ($to && $to !== $j['po_status']) {
            ProductionService::setStatus((int) $j['production_order_id'], $to, mb_substr($note, 0, 250));
        }
    }

    /** Bloque l'ordre de production POS lié tant que les cartes ne sont pas contrôlées (appel depuis ProductionService). */
    public static function assertProductionAllowed(int $poId, string $to): void
    {
        if (!in_array($to, ['ready', 'delivery', 'completed'], true) || !NfcSetup::tablesExist()) {
            return;
        }
        $j = self::db()->fetch("SELECT id, number FROM nfc_card_production_jobs WHERE production_order_id = ? AND status = 'open'", [$poId]);
        if (!$j) {
            return;
        }
        $c = self::counts((int) $j['id']);
        if ($c['qc_passed'] + $c['delivered'] < $c['active'] || $c['active'] === 0 || $c['demo'] > 0) {
            throw new \DomainException(t('nfc.err.po_blocked', ['n' => $j['number']]));
        }
    }

    /* ================================================================== Atelier */

    /**
     * Saisie d'atelier pour une étape : quantités faites / défectueuses / gâchées, temps.
     * Stock POS : parcours B, préparation matière → sortie de la matière carte (faites + gâche) ;
     * parcours A, impression → cartes NFC vierges gâchées sorties en « endommagé » ;
     * intégration (B) → puces défectueuses (non encore lues) sorties en « endommagé ».
     */
    public static function recordAssembly(int $id, array $in): int
    {
        $j = self::get($id);
        $stage = (string) ($in['stage'] ?? $j['stage']);
        if (!in_array($stage, self::ROUTES[$j['route']], true) || in_array($stage, ['new', 'delivered'], true)) {
            throw new \DomainException(t('nfc.err.stage_order'));
        }
        $done = max(0, (int) ($in['qty_done'] ?? 0));
        $bad = max(0, (int) ($in['qty_defective'] ?? 0));
        $waste = max(0, (int) ($in['waste_qty'] ?? 0));
        if ($done + $bad + $waste === 0 || $done + $bad + $waste > 100000) {
            throw new \DomainException(t('nfc.err.quantity'));
        }
        $product = NfcCatalog::product((int) $j['card_product_id']);
        return self::db()->transaction(static function (Database $db) use ($j, $stage, $done, $bad, $waste, $in, $product, $id): int {
            $rid = (int) $db->insert('nfc_card_assembly_records', ['card_job_id' => $id, 'stage' => $stage, 'operator_id' => Auth::id(), 'qty_done' => $done,
                'qty_defective' => $bad, 'waste_qty' => $waste, 'minutes' => round(max(0, (float) str_replace(',', '.', (string) ($in['minutes'] ?? 0))), 2),
                'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null]);
            $ref = 'NFC ' . $j['number'] . ' — ' . t('nfc.stage.' . $stage);
            $cardMat = $product['card_stock_material_id'] ? (int) $product['card_stock_material_id'] : null;
            if ($j['route'] === 'custom' && $stage === 'material_prep' && $cardMat && $done + $waste > 0) {
                StockService::move('material', $cardMat, -($done + $waste), 'consumption', null, 'nfc_job', $id, $ref, null, true);
            }
            if ($j['route'] === 'ready_made' && $stage === 'printing' && $cardMat && $waste + $bad > 0) {
                StockService::move('material', $cardMat, -($waste + $bad), 'damaged', null, 'nfc_job', $id, $ref . ' (cartes gâchées)', null, true);
            }
            if ($j['route'] === 'custom' && $stage === 'embedding' && $bad > 0 && $product['chip_stock_material_id']) {
                $mv = StockService::move('material', (int) $product['chip_stock_material_id'], -$bad, 'damaged', null, 'nfc_job', $id, $ref . ' (puces abîmées)', null, true);
                NfcInventory::tx('defective', (int) $product['chip_model_id'], null, null, $id, $bad, $mv, 'Puces abîmées à l\'intégration');
            }
            return $rid;
        });
    }

    public static function assembly(int $id): array
    {
        return self::db()->fetchAll('SELECT r.*, u.full_name FROM nfc_card_assembly_records r LEFT JOIN users u ON u.id = r.operator_id WHERE r.card_job_id = ? ORDER BY r.id DESC', [$id]);
    }

    /** Cartes en attente de programmation → réaffectées à un autre profil du même client (cartes d'équipe). */
    public static function assignProfile(int $id, array $unitNos, int $profileId): int
    {
        $j = self::get($id);
        $p = NfcProfiles::get($profileId);
        if ((int) $p['customer_id'] !== (int) $j['customer_id'] || $p['status'] === 'revoked') {
            throw new \DomainException(t('nfc.err.profile_customer'));
        }
        $nos = array_values(array_unique(array_filter(array_map('intval', $unitNos), static fn($n) => $n > 0)));
        if (!$nos) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($nos), '?'));
        return self::db()->query("UPDATE nfc_chip_assignments SET profile_id = ?, url = ? WHERE card_job_id = ? AND status = 'pending' AND unit_no IN ($in)",
            array_merge([$profileId, NfcProfiles::url($p), $id], $nos))->rowCount();
    }

    /** Carte défectueuse : puce sortie en « endommagé », nouvelle carte à fabriquer (reprise). */
    public static function markDefective(int $unitId, string $reason): int
    {
        $db = self::db();
        $u = $db->fetch('SELECT * FROM nfc_chip_assignments WHERE id = ?', [$unitId]) ?? throw new \DomainException(t('nfc.err.not_found'));
        if (in_array($u['status'], ['defective', 'delivered', 'revoked'], true)) {
            throw new \DomainException(t('nfc.err.unit_transition'));
        }
        if (trim($reason) === '') {
            throw new \DomainException(t('nfc.err.reason_required'));
        }
        $new = $db->transaction(static function (Database $db) use ($u, $reason): int {
            $db->update('nfc_chip_assignments', ['status' => 'defective', 'revoke_reason' => mb_substr($reason, 0, 255)], 'id = :id', ['id' => $u['id']]);
            if ($u['chip_id']) {
                NfcInventory::setStatus((int) $u['chip_id'], 'defective', 'Carte ' . $u['unit_no'] . ' : ' . $reason);
                $db->update('nfc_chip_assignments', ['chip_id' => null], 'id = :id', ['id' => $u['id']]);
            }
            $no = (int) $db->fetchColumn('SELECT MAX(unit_no) FROM nfc_chip_assignments WHERE card_job_id = ?', [$u['card_job_id']]) + 1;
            return (int) $db->insert('nfc_chip_assignments', ['card_job_id' => $u['card_job_id'], 'unit_no' => $no, 'profile_id' => $u['profile_id'], 'url' => $u['url'],
                'status' => 'pending', 'replaces_id' => $u['id']]);
        });
        AuditLog::log('status', 'nfc', 'nfc_card_unit', $unitId, 'Carte défectueuse remplacée : ' . $reason);
        return $new;
    }

    /** Carte à reprogrammer (contrôle échoué) : la même puce sera réécrite puis revérifiée. */
    public static function reprogram(int $unitId): void
    {
        $u = self::db()->fetch('SELECT * FROM nfc_chip_assignments WHERE id = ?', [$unitId]) ?? throw new \DomainException(t('nfc.err.not_found'));
        if (!in_array($u['status'], ['qc_failed', 'programmed', 'verified'], true)) {
            throw new \DomainException(t('nfc.err.unit_transition'));
        }
        self::db()->update('nfc_chip_assignments', ['status' => 'pending', 'verified_at' => null, 'qc_at' => null, 'attempts' => 0, 'is_demo' => 0], 'id = :id', ['id' => $unitId]);
    }

    /* ================================================================== Livraison */

    public static function deliver(int $id, array $in): int
    {
        $j = self::get($id);
        if ($j['stage'] !== 'ready' || $j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.not_ready'));
        }
        $c = $j['counts'];
        if ($c['demo'] > 0 || $c['qc_passed'] < 1 || $c['qc_passed'] !== $c['active'] - $c['delivered']) {
            throw new \DomainException(t('nfc.err.qc_incomplete'));
        }
        $method = in_array($in['method'] ?? '', ['pickup', 'courier', 'shipping'], true) ? $in['method'] : 'pickup';
        $activate = !isset($in['activate']) || !empty($in['activate']);
        $deliveryId = null;
        if ($j['sales_order_id'] && !empty($in['delivery_note'])) {
            try {
                $src = DeliveryNoteService::source('sales_order', (int) $j['sales_order_id']);
                $items = [];
                foreach ($src['items'] as $it) {
                    if ((float) $it['remaining'] > 0) {
                        $items[] = ['source_item_id' => $it['id'], 'product_id' => $it['product_id'], 'description' => $it['description'],
                            'quantity' => min((float) $it['remaining'], (float) $c['qc_passed']), 'unit' => $it['unit']];
                    }
                }
                if ($items) {
                    $deliveryId = DeliveryNoteService::create(['source_type' => 'sales_order', 'source_id' => (int) $j['sales_order_id'],
                        'contact_name' => trim((string) ($in['recipient'] ?? '')) ?: (string) $j['customer_name'], 'notes' => 'Cartes NFC ' . $j['number']], $items);
                }
            } catch (\DomainException $e) {
                throw new \DomainException(t('nfc.err.delivery_note', ['m' => $e->getMessage()]));
            }
        }
        $rid = self::db()->transaction(static function (Database $db) use ($j, $c, $method, $activate, $in, $deliveryId, $id): int {
            $rid = (int) $db->insert('nfc_card_delivery_records', ['card_job_id' => $id, 'delivery_id' => $deliveryId, 'quantity' => $c['qc_passed'], 'method' => $method,
                'recipient' => mb_substr(trim((string) ($in['recipient'] ?? '')), 0, 150) ?: null, 'profiles_activated' => $activate ? 1 : 0,
                'notes' => mb_substr(trim((string) ($in['notes'] ?? '')), 0, 500) ?: null, 'delivered_at' => date('Y-m-d H:i:s'), 'created_by' => Auth::id()]);
            $db->query("UPDATE nfc_chip_assignments SET status = 'delivered', delivered_at = NOW() WHERE card_job_id = ? AND status = 'qc_passed'", [$id]);
            $db->update('nfc_card_production_jobs', ['stage' => 'delivered', 'status' => 'completed', 'completed_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
            if ($activate) {
                foreach ($db->fetchAll("SELECT DISTINCT profile_id FROM nfc_chip_assignments WHERE card_job_id = ? AND status = 'delivered'", [$id]) as $r) {
                    $st = $db->fetchColumn('SELECT status FROM nfc_digital_profiles WHERE id = ?', [$r['profile_id']]);
                    if ($st === 'draft') {
                        NfcProfiles::activate((int) $r['profile_id']);
                    }
                }
            }
            return $rid;
        });
        try {
            self::syncPo($j, 'delivered', 'Cartes NFC livrées');
        } catch (\Throwable $e) {
            Logger::error('NFC ' . $j['number'] . ' : ordre de production non clôturé : ' . $e->getMessage());
        }
        AuditLog::log('status', 'nfc', 'nfc_card_job', $id, $j['number'] . ' livrée (' . $c['qc_passed'] . ' cartes)');
        return $rid;
    }

    public static function deliveries(int $id): array
    {
        return self::db()->fetchAll('SELECT r.*, d.number AS delivery_number, u.full_name FROM nfc_card_delivery_records r LEFT JOIN deliveries d ON d.id = r.delivery_id
            LEFT JOIN users u ON u.id = r.created_by WHERE r.card_job_id = ? ORDER BY r.id DESC', [$id]);
    }

    public static function cancel(int $id, string $reason): void
    {
        $j = self::get($id);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        if (trim($reason) === '') {
            throw new \DomainException(t('nfc.err.reason_required'));
        }
        self::db()->transaction(static function (Database $db) use ($j, $id, $reason): void {
            // Puces déjà écrites mais non livrées : remises en stock (réinscriptibles, jamais verrouillées)
            foreach ($db->fetchAll("SELECT a.id, a.chip_id, ch.* FROM nfc_chip_assignments a JOIN nfc_chips ch ON ch.id = a.chip_id
                WHERE a.card_job_id = ? AND a.status IN ('programmed','verified','qc_passed','qc_failed')", [$id]) as $r) {
                $mv = null;
                if ($r['stock_consumed_at'] && !(int) $r['is_demo']) {
                    $mat = NfcInventory::stockMaterial($r['batch_id'] ? (int) $r['batch_id'] : null, (int) $r['chip_model_id']);
                    $mv = $mat ? StockService::move('material', $mat, 1, 'adjustment', null, 'nfc_job', $id, 'Annulation ' . $j['number'] . ' : puce ' . $r['uid'] . ' remise en stock') : null;
                }
                $db->update('nfc_chips', ['status' => 'available', 'stock_consumed_at' => null], 'id = :id', ['id' => $r['chip_id']]);
                NfcInventory::tx('release', (int) $r['chip_model_id'], $r['batch_id'] ? (int) $r['batch_id'] : null, (int) $r['chip_id'], $id, 1, $mv, 'Commande annulée');
            }
            $db->query("UPDATE nfc_chip_assignments SET status = 'revoked', chip_id = NULL, revoked_at = NOW(), revoke_reason = ? WHERE card_job_id = ? AND status NOT IN ('delivered','defective','revoked')",
                [mb_substr('Commande annulée : ' . $reason, 0, 255), $id]);
            $db->query("UPDATE nfc_programming_jobs SET status = 'cancelled' WHERE card_job_id = ? AND status = 'open'", [$id]);
            $db->update('nfc_card_production_jobs', ['status' => 'cancelled', 'stage' => 'cancelled', 'notes' => trim(($j['notes'] ?? '') . "\nAnnulée : " . $reason)], 'id = :id', ['id' => $id]);
        });
        if ($j['production_order_id'] && !in_array($j['po_status'], ['completed', 'cancelled'], true)) {
            try {
                ProductionService::setStatus((int) $j['production_order_id'], 'cancelled', 'Commande NFC annulée : ' . $reason);
            } catch (\Throwable $e) {
                Logger::error('NFC annulation ' . $j['number'] . ' : ' . $e->getMessage());
            }
        }
        AuditLog::log('cancel', 'nfc', 'nfc_card_job', $id, $j['number'] . ' annulée : ' . $reason);
    }

    public static function dashboard(): array
    {
        $db = self::db();
        $stages = [];
        foreach ($db->fetchAll("SELECT stage, COUNT(*) AS n, SUM(quantity) AS q FROM nfc_card_production_jobs WHERE status = 'open' GROUP BY stage") as $r) {
            $stages[$r['stage']] = ['n' => (int) $r['n'], 'q' => (int) $r['q']];
        }
        return [
            'stages' => $stages,
            'open' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_card_production_jobs WHERE status = 'open'"),
            'late' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_card_production_jobs WHERE status = 'open' AND deadline < CURDATE()"),
            'cards_month' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_chip_assignments WHERE status = 'delivered' AND delivered_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
            'revenue_month' => (float) $db->fetchColumn("SELECT COALESCE(SUM(total_price), 0) FROM nfc_card_production_jobs WHERE status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
            'profit_month' => (float) $db->fetchColumn("SELECT COALESCE(SUM(total_price - total_cost), 0) FROM nfc_card_production_jobs WHERE status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
            'profiles_active' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_digital_profiles WHERE status = 'active' AND deleted_at IS NULL"),
            'suspension_requests' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_digital_profiles WHERE status = 'active' AND suspension_requested_at IS NOT NULL"),
            'failures_7d' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_programming_logs WHERE result = 'failure' AND is_demo = 0 AND created_at >= NOW() - INTERVAL 7 DAY"),
            'defective_30d' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_chip_assignments WHERE status = 'defective' AND updated_at >= NOW() - INTERVAL 30 DAY"),
            'readers_online' => (int) $db->fetchColumn("SELECT COUNT(*) FROM nfc_readers WHERE status = 'active' AND last_seen_at >= NOW() - INTERVAL 2 MINUTE"),
            'demo_allowed' => (bool) Settings::get('nfc_allow_demo', false),
        ];
    }
}
