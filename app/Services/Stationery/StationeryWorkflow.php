<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;
use App\Services\NotificationService;
use App\Services\ProductionService;
use App\Services\Proof\ProofService;
use App\Services\QuotationService;

/**
 * Flux commercial et de production d'une création, branché sur les modules existants :
 * BAT client (client_proofs : lien sécurisé, OTP, commentaires, certificat), devis → bon de commande →
 * ordre de production (aucun doublon), fichiers de production, stock matière, notifications client.
 */
final class StationeryWorkflow
{
    /** Vrai pendant qu'une étape est pilotée depuis la papeterie (le rappel de l'atelier est alors ignoré). */
    private static bool $driving = false;

    private static function db(): Database
    {
        return Database::instance();
    }

    /* ================================================================== BAT */

    /**
     * Fige la version, publie le PDF dans un BAT client et envoie le lien (WhatsApp / e-mail selon la configuration).
     * Refusé tant que le contrôle avant impression signale une erreur bloquante.
     */
    public static function sendProof(int $id, bool $notify = true, string $note = ''): array
    {
        $d = StationeryDesigns::get($id);
        if (!in_array($d['status'], ['draft', 'design', 'waiting_info', 'waiting_approval', 'approved'], true)) {
            throw new \DomainException(t('st.err.locked'));
        }
        $snap = StationeryDesigns::snapshot($id, $note);
        if ($snap['preflight']['errors'] > 0) {
            self::db()->update('stationery_design_versions', ['status' => 'rejected', 'note' => 'Contrôle bloquant'], 'id = :id', ['id' => $snap['id']]);
            $first = array_values(array_filter($snap['preflight']['issues'], static fn($i) => $i['level'] === 'error'))[0]['message'] ?? '';
            throw new \DomainException(t('st.err.preflight_blocking', ['n' => $snap['preflight']['errors'], 'm' => $first]));
        }
        $proofId = $d['proof_id'] ? (int) $d['proof_id'] : null;
        if ($proofId) {
            $p = ProofService::find($proofId);
            if (!$p || $p['status'] === 'cancelled') {
                $proofId = null;
            }
        }
        if (!$proofId) {
            $proofId = ProofService::create(['customer_id' => $d['customer_id'], 'sales_order_id' => $d['sales_order_id'], 'production_order_id' => $d['production_order_id'],
                'title' => $d['title'] . ' (' . $d['number'] . ')', 'category' => in_array($d['type_code'], ['business_card', 'appointment_card'], true) ? 'business_cards' : 'custom_design',
                'deadline' => date('Y-m-d 18:00', strtotime('+' . max(1, (int) Settings::get('st_proof_days', 7)) . ' days')),
                'instructions' => t('st.proof.instructions'), 'allow_download' => 1, 'lang' => ($d['profile'] && str_contains((string) ($d['profile']['preferences'] ?? ''), '"ar"')) ? 'ar' : 'fr']);
            self::db()->update('stationery_designs', ['proof_id' => $proofId], 'id = :id', ['id' => $id]);
        } else {
            $p = ProofService::get($proofId);
            if ($p['status'] === 'revision_in_progress' || in_array($p['status'], ['changes_requested', 'rejected'], true)) {
                if ($p['status'] !== 'revision_in_progress') {
                    ProofService::startRevision($proofId);
                }
            }
            ProofService::ensureDraft($proofId);
        }
        $p = ProofService::get($proofId);
        $draft = ProofService::draftVersion($proofId) ?? ProofService::ensureDraft($proofId);
        foreach (ProofService::files((int) $draft['id']) as $f) {
            ProofService::removeFile($proofId, (int) $f['id']);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'stp');
        copy($snap['path'], $tmp);
        ProofService::addFile($proofId, $tmp, StationeryDesigns::fileName($d, 'bat', $snap['version_no']), true);
        $pvid = ProofService::publish($proofId, 'Papeterie ' . $d['number'] . ' — version ' . $snap['version_no'],
            $p['status'] === 'approved' ? 'Nouvelle version de la création ' . $d['number'] : '');
        $sent = ProofService::send($proofId, $notify);
        $db = self::db();
        $db->query("UPDATE stationery_design_versions SET status = 'superseded' WHERE design_id = ? AND status = 'proof' AND id <> ?", [$id, $snap['id']]);
        $db->update('stationery_design_versions', ['proof_version_id' => $pvid], 'id = :id', ['id' => $snap['id']]);
        $db->update('stationery_designs', ['status' => 'waiting_approval', 'proof_sent_at' => date('Y-m-d H:i:s'), 'approved_version_id' => null, 'approved_at' => null,
            'design_started_at' => $d['design_started_at'] ?? date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        StationeryNumbering::log($id, 'proof', $proofId, 'proof_sent', 'BAT V' . $snap['version_no'] . ' envoyé au client (empreinte ' . substr((string) hash_file('sha256', $snap['path']), 0, 12) . '…)');
        return ['proof_id' => $proofId, 'url' => $sent['url'], 'channels' => $sent['channels'], 'version' => $snap['version_no'], 'preflight' => $snap['preflight']];
    }

    /** Appelé par ProofService::decide : l'accord client approuve la version correspondante (verrouillée). */
    public static function onProofDecision(int $proofId, string $decision): void
    {
        try {
            if (!self::tablesExist()) {
                return;
            }
            foreach (self::db()->fetchAll('SELECT id FROM stationery_designs WHERE proof_id = ? AND deleted_at IS NULL', [$proofId]) as $row) {
                self::sync((int) $row['id']);
            }
        } catch (\Throwable $e) {
            Logger::error('Papeterie : synchronisation BAT ' . $proofId . ' : ' . $e->getMessage());
        }
    }

    /** Met la création en accord avec l'état du BAT (accord, demande de modification, refus, dérogation). */
    public static function sync(int $id): void
    {
        $db = self::db();
        $d = $db->fetch('SELECT id, number, title, status, proof_id, approved_version_id FROM stationery_designs WHERE id = ?', [$id]);
        if (!$d || !$d['proof_id'] || !in_array($d['status'], ['waiting_approval', 'design', 'approved'], true)) {
            return;
        }
        $p = ProofService::find((int) $d['proof_id']);
        if (!$p) {
            return;
        }
        $v = $db->fetch('SELECT id, version_no, status FROM stationery_design_versions WHERE design_id = ? AND proof_version_id = ? ORDER BY id DESC LIMIT 1', [$id, $p['current_version_id']]);
        if (!$v) {
            return;
        }
        if (ProofService::clears($p) && $d['status'] === 'waiting_approval') {
            $db->update('stationery_design_versions', ['status' => 'approved'], 'id = :id', ['id' => $v['id']]);
            $db->update('stationery_designs', ['status' => 'approved', 'approved_version_id' => $v['id'], 'approved_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
            $how = $p['status'] === 'approved' ? 'accord du client' : 'dérogation de la direction';
            StationeryNumbering::log($id, 'proof', (int) $d['proof_id'], 'approved', 'Version V' . $v['version_no'] . ' approuvée (' . $how . ') : commande possible');
            NotificationService::create('stationery_status', $d['number'] . ' : ' . t('st.status.approved'), $d['title'], 'stationery/designs/' . $id, 'success');
        } elseif (in_array($p['status'], ['changes_requested', 'rejected'], true) && $d['status'] === 'waiting_approval') {
            $db->update('stationery_design_versions', ['status' => 'rejected'], 'id = :id', ['id' => $v['id']]);
            $db->update('stationery_designs', ['status' => 'design'], 'id = :id', ['id' => $id]);
            StationeryNumbering::log($id, 'proof', (int) $d['proof_id'], $p['status'], 'BAT V' . $v['version_no'] . ' : ' . t('cp.status.' . $p['status']));
            NotificationService::create('stationery_status', $d['number'] . ' : ' . t('cp.status.' . $p['status']), $d['title'], 'stationery/designs/' . $id, 'warning');
        }
    }

    /* ================================================================== Devis / commande */

    private static function line(array $d): array
    {
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        $qty = $spec ? (int) $spec['books'] : (int) $d['quantity'];
        $price = (float) $d['price_ht'];
        if ($price <= 0) {
            throw new \DomainException(t('st.err.price_required'));
        }
        $desc = $d['type_name'] . ' — ' . $d['title'] . ' (' . $d['number'] . ')'
            . ' · ' . number_format((float) $d['layout']['page']['w'], 0) . '×' . number_format((float) $d['layout']['page']['h'], 0) . ' mm'
            . ((int) $d['layout']['page']['sides'] === 2 ? ' recto-verso' : ' recto')
            . ($spec ? ' · carnets de ' . $spec['sets_per_book'] . ' jeux × ' . $spec['copies_per_set'] . ' ex.' . ((int) $spec['ncr'] ? ' NCR' : '') : '');
        $unit = round($price / max(1, $qty), 4);
        $pid = (int) ($d['type']['product_id'] ?? 0);
        if ($pid && !self::db()->fetchColumn('SELECT u.is_area FROM products p JOIN units u ON u.id = p.unit_id WHERE p.id = ?', [$pid])) {
            return ['type' => 'product', 'product_id' => $pid, 'quantity' => $qty, 'unit_price' => $unit, 'description' => mb_substr($desc, 0, 400)];
        }
        $rate = Settings::get('tax_enabled', true) ? (float) (self::db()->fetchColumn('SELECT rate FROM taxes WHERE id = ?', [(int) Settings::get('default_tax_id', 1)]) ?? 0) : 0.0;
        return ['type' => 'custom', 'description' => mb_substr($desc, 0, 500), 'quantity' => $qty, 'unit_price' => $unit, 'tax_rate' => $rate,
            'unit_cost' => round((float) $d['total_cost'] / max(1, $qty), 4)];
    }

    /** Devis POS à partir du chiffrage (avant ou après l'accord du BAT). */
    public static function quote(int $id): int
    {
        $d = StationeryDesigns::get($id);
        if ($d['quotation_id'] && self::db()->fetchColumn("SELECT id FROM quotations WHERE id = ? AND deleted_at IS NULL AND status NOT IN ('refused','expired')", [$d['quotation_id']])) {
            throw new \DomainException(t('st.err.quote_exists'));
        }
        $qid = QuotationService::save(null, ['customer_id' => $d['customer_id'], 'title' => $d['title'], 'items' => [self::line($d)],
            'delivery_date' => $d['deadline'], 'notes' => t('st.quote.note', ['n' => $d['number']])]);
        self::db()->update('stationery_designs', ['quotation_id' => $qid], 'id = :id', ['id' => $id]);
        StationeryNumbering::log($id, 'quotation', $qid, 'quoted', 'Devis créé');
        return $qid;
    }

    /**
     * Commande : exige une version approuvée. Réserve la numérotation, crée (ou convertit) le devis en bon de commande,
     * lance l'ordre de production, joint le PDF d'impression et rattache le BAT à la commande. Tout ou rien.
     */
    public static function order(int $id): array
    {
        $d = StationeryDesigns::get($id);
        if ($d['sales_order_id'] || $d['production_order_id']) {
            throw new \DomainException(t('st.err.already_ordered'));
        }
        if ($d['status'] !== 'approved' || !$d['approved_version_id']) {
            throw new \DomainException(t('st.err.approval_required'));
        }
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec($id) : null;
        if (((int) $d['type']['is_numbered'] || $spec) && !$d['numbering_id']) {
            throw new \DomainException(t('st.err.series_required'));
        }
        $approved = StationeryDesigns::version($id, (int) $d['approved_version_id']);
        if (json_encode($approved['layout']) !== json_encode($d['layout'])) {
            throw new \DomainException(t('st.err.layout_changed'));
        }
        $db = self::db();
        $res = $db->transaction(static function (Database $db) use ($d, $id, $spec): array {
            $lock = $db->fetch('SELECT sales_order_id FROM stationery_designs WHERE id = ? FOR UPDATE', [$id]);
            if ($lock['sales_order_id']) {
                throw new \DomainException(t('st.err.already_ordered'));
            }
            $reservation = null;
            if ($d['numbering_id'] && ((int) $d['type']['is_numbered'] || $spec)) {
                $reservation = StationeryNumbering::activeForDesign($id)
                    ?? StationeryNumbering::reserve((int) $d['numbering_id'], $spec ? (int) $spec['sets_per_book'] * (int) $spec['books'] : (int) $d['quantity'], null, $id, $d['number']);
            }
            $qid = $d['quotation_id'] && $db->fetchColumn("SELECT id FROM quotations WHERE id = ? AND deleted_at IS NULL AND status IN ('draft','sent','pending','accepted')", [$d['quotation_id']])
                ? (int) $d['quotation_id'] : null;
            if (!$qid) {
                $qid = QuotationService::save(null, ['customer_id' => $d['customer_id'], 'title' => $d['title'], 'items' => [self::line($d)], 'delivery_date' => $d['deadline'],
                    'notes' => t('st.quote.note', ['n' => $d['number']])]);
            }
            if ($db->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$qid]) !== 'accepted') {
                QuotationService::setStatus($qid, 'accepted', 'BAT approuvé — création ' . $d['number']);
            }
            $soId = QuotationService::toSalesOrder($qid);
            $poId = ProductionService::fromSalesOrder($soId);
            $db->update('production_orders', ['instructions' => mb_substr(self::instructions($d, $spec, $reservation), 0, 60000), 'machine_id' => $d['machine_id']],
                'id = :id', ['id' => $poId]);
            $db->update('stationery_designs', ['quotation_id' => $qid, 'sales_order_id' => $soId, 'production_order_id' => $poId, 'status' => 'ready'], 'id = :id', ['id' => $id]);
            if ($d['proof_id']) {
                // Le BAT suit la commande : la production reste bloquée sans accord sur la version en cours
                $db->update('client_proofs', ['sales_order_id' => $soId, 'production_order_id' => $poId], 'id = :id', ['id' => $d['proof_id']]);
            }
            return ['quotation_id' => $qid, 'sales_order_id' => $soId, 'production_order_id' => $poId, 'reservation' => $reservation];
        });
        // Fichiers de production (hors transaction : écriture disque)
        $d = StationeryDesigns::get($id);
        self::attachPrintFile($d);
        StationeryNumbering::log($id, 'order', $res['sales_order_id'], 'ordered', 'Commande ' . $d['sales_order_number'] . ' et ordre de production ' . $d['production_number'] . ' créés'
            . ($res['reservation'] ? ' — numéros ' . $res['reservation']['first_code'] . ' → ' . $res['reservation']['last_code'] : ''));
        AuditLog::log('convert', 'stationery', 'stationery_design', $id, 'Création ' . $d['number'] . ' commandée : ' . $d['sales_order_number']);
        $stock = self::checkStock($d);
        return $res + ['sales_order_number' => $d['sales_order_number'], 'production_number' => $d['production_number'], 'stock_alert' => $stock];
    }

    private static function instructions(array $d, ?array $spec, ?array $r): string
    {
        $pg = $d['layout']['page'];
        $s = "PAPETERIE " . $d['number'] . " — " . $d['type_name'] . "\n"
            . 'Format fini : ' . $pg['w'] . ' × ' . $pg['h'] . ' mm · fond perdu ' . $pg['bleed'] . ' mm · ' . ((int) $pg['sides'] === 2 ? 'recto-verso' : 'recto') . "\n"
            . 'Quantité : ' . ($spec ? $spec['books'] . ' carnets de ' . $spec['sets_per_book'] . ' jeux' : $d['quantity'] . ' ex.') . "\n";
        if ($spec) {
            $s .= 'Liasse : ' . $spec['copies_per_set'] . ' exemplaires' . ((int) $spec['ncr'] ? ' NCR' : '') . ' — '
                . implode(', ', array_map(static fn($c) => $c['label'] . ' (' . $c['paper_color'] . ')', $spec['copies'])) . "\n"
                . 'Perforation : ' . t('st.perf.' . $spec['perforation']) . ' · Reliure : ' . t('st.binding.' . $spec['binding']) . ' · Couverture : ' . t('st.cover.' . $spec['cover']) . "\n";
        }
        if ($r) {
            $s .= 'Numérotation : ' . $r['first_code'] . ' → ' . $r['last_code'] . ' (' . $r['quantity'] . ' numéros, identiques sur chaque exemplaire du jeu)' . "\n";
        }
        $paper = $d['paper_id'] ? StationeryCarnet::paper((int) $d['paper_id']) : null;
        if ($paper) {
            $s .= 'Papier : ' . $paper['name'] . "\n";
        }
        if ($d['finishing']) {
            $s .= 'Finitions : ' . implode(', ', array_map(static fn($f) => t('st.fin.' . $f), $d['finishing'])) . "\n";
        }
        if ($d['instructions']) {
            $s .= "\n" . $d['instructions'];
        }
        return $s . "\nImprimer uniquement le PDF joint (version approuvée).";
    }

    /** PDF d'impression (tous numéros, tous exemplaires) joint à l'ordre de production. */
    public static function attachPrintFile(array $d): int
    {
        $pdf = StationeryDesigns::pdf($d, 'print', StationeryDesigns::version((int) $d['id'], (int) $d['approved_version_id'])['layout']);
        $folder = 'production/' . (int) $d['production_order_id'];
        $dir = BASE_PATH . '/storage/uploads/' . $folder;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($dir . '/' . $name, $pdf['pdf']);
        $v = StationeryDesigns::version((int) $d['id'], (int) $d['approved_version_id']);
        $fid = (int) self::db()->insert('production_files', ['production_order_id' => $d['production_order_id'], 'file_type' => 'artwork',
            'original_name' => StationeryDesigns::fileName($d, 'print', (int) $v['version_no']), 'stored_name' => $folder . '/' . $name, 'mime_type' => 'application/pdf',
            'file_size' => strlen($pdf['pdf']), 'description' => mb_substr('Papeterie ' . $d['number'] . ' — PDF d\'impression V' . $v['version_no'] . ' (' . $pdf['pages'] . ' pages)', 0, 255),
            'uploaded_by' => Auth::id()]);
        StationeryNumbering::log((int) $d['id'], 'file', $fid, 'print_file', 'PDF d\'impression joint à l\'ordre de production (' . $pdf['pages'] . ' pages)');
        return $fid;
    }

    /** Stock papier : alerte aux achats si le stock de la matière liée ne couvre pas le besoin. */
    public static function checkStock(array $d): ?array
    {
        if (!(bool) Settings::get('st_low_stock_alert', true)) {
            return null;
        }
        $paper = $d['paper_id'] ? StationeryCarnet::paper((int) $d['paper_id']) : null;
        if (!$paper || !$paper['material_id']) {
            return null;
        }
        $m = self::db()->fetch('SELECT id, name, stock_quantity FROM materials WHERE id = ? AND deleted_at IS NULL', [$paper['material_id']]);
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        $need = StationeryCarnet::calculate($d['layout'], $spec, (int) $d['quantity'], $paper, (float) Settings::get('st_waste_percent', 5))['total_sheets'];
        if ($m && (float) $m['stock_quantity'] < $need) {
            NotificationService::create('stationery_stock', t('st.stock.alert_title', ['m' => $m['name']]), t('st.stock.alert_body', ['need' => $need, 'have' => (float) $m['stock_quantity'], 'n' => $d['number']]),
                'materials/' . $m['id'], 'warning', null, null, 'st_stock_' . $d['id']);
            return ['material' => $m['name'], 'need' => $need, 'have' => (float) $m['stock_quantity']];
        }
        return null;
    }

    /* ================================================================== Production */

    /** Étape de production : pilote l'ordre de production POS (contrôles BAT / fichiers / portail compris). */
    public static function production(array $d, string $to, string $note = ''): void
    {
        if (!$d['production_order_id']) {
            throw new \DomainException(t('st.err.order_first'));
        }
        if ($to === 'printing') {
            $missing = array_diff(['size', 'customer_info', 'numbering', 'paper'], array_keys(StationeryDesigns::checklist((int) $d['id'])));
            if (!(int) $d['type']['is_numbered']) {
                $missing = array_diff($missing, ['numbering']);
            }
            if ($missing) {
                throw new \DomainException(t('st.err.checklist', ['l' => implode(', ', array_map(static fn($k) => t('st.check.' . $k), $missing))]));
            }
        }
        $target = StationeryCatalog::PRODUCTION_MAP[$to] ?? null;
        if ($target && $d['production_status'] !== $target) {
            // L'ordre POS applique ses propres contrôles (BAT approuvé, fichiers, portail) avant toute fabrication
            self::$driving = true;
            try {
                ProductionService::setStatus((int) $d['production_order_id'], $target, 'Papeterie ' . $d['number'] . ($note !== '' ? ' — ' . $note : ''));
            } finally {
                self::$driving = false;
            }
        }
        self::apply((int) $d['id'], $to, $note);
    }

    /** Applique une étape à la création (sans repasser par l'ordre de production). */
    private static function apply(int $id, string $to, string $note = ''): void
    {
        $db = self::db();
        $d = StationeryDesigns::get($id);
        if ($d['status'] === $to) {
            return;
        }
        $upd = ['status' => $to];
        if ($to === 'printing' && !$d['production_started_at']) {
            $upd['production_started_at'] = date('Y-m-d H:i:s');
        }
        if ($to === 'delivered') {
            $upd['delivered_at'] = date('Y-m-d H:i:s');
        }
        $db->update('stationery_designs', $upd, 'id = :id', ['id' => $id]);
        StationeryNumbering::log($id, 'design', $id, 'status', t('st.status.' . $d['status']) . ' → ' . t('st.status.' . $to) . ($note !== '' ? ' — ' . $note : ''));
        if ($to === 'printing') {
            // Numéros imprimés : la plage ne peut plus être annulée ; consommation papier sur l'ordre de production
            if ($r = StationeryNumbering::activeForDesign($id)) {
                StationeryNumbering::markPrinted((int) $r['id']);
            }
            self::consumePaper($d);
        }
        if ($to === 'ready_delivery') {
            \App\Services\WhatsApp\WaAutomation::fire('stationery_ready', (int) $d['customer_id'], 'stationery:' . $id,
                ['customer_name' => $d['customer_name'], 'number' => (string) ($d['sales_order_number'] ?: $d['number']), 'title' => $d['title']]);
        }
        if ($d['portal_request_id'] && in_array($to, ['ready_delivery', 'delivered'], true)) {
            $db->update('stationery_portal_requests', ['status' => 'converted'], 'id = :id', ['id' => $d['portal_request_id']]);
        }
    }

    private static function consumePaper(array $d): void
    {
        if (self::db()->fetchColumn("SELECT id FROM stationery_activity_logs WHERE design_id = ? AND action = 'paper_consumed'", [$d['id']])) {
            return;
        }
        $paper = $d['paper_id'] ? StationeryCarnet::paper((int) $d['paper_id']) : null;
        if (!$paper || !$paper['material_id']) {
            return;
        }
        $spec = (int) $d['type']['is_carnet'] ? StationeryCarnet::spec((int) $d['id']) : null;
        $sheets = StationeryCarnet::calculate($d['layout'], $spec, (int) $d['quantity'], $paper, (float) Settings::get('st_waste_percent', 5))['total_sheets'];
        try {
            ProductionService::consume((int) $d['production_order_id'], (int) $paper['material_id'], (float) $sheets, $d['machine_id'] ? (int) $d['machine_id'] : null,
                'Papeterie ' . $d['number'] . ' — ' . $paper['name'], true);
            StationeryNumbering::log((int) $d['id'], 'material', (int) $paper['material_id'], 'paper_consumed', $sheets . ' feuilles ' . $paper['name'] . ' sorties du stock');
        } catch (\Throwable $e) {
            Logger::error('Papeterie : consommation papier ' . $d['number'] . ' : ' . $e->getMessage());
        }
    }

    /** Appelé par ProductionService::setStatus : un changement fait depuis l'atelier suit sur la création. */
    public static function onProduction(int $poId, string $to): void
    {
        try {
            if (self::$driving || !self::tablesExist()) {
                return;
            }
            $map = ['production' => 'printing', 'finishing' => 'finishing', 'quality_control' => 'quality_control', 'ready' => 'ready_delivery', 'delivery' => 'ready_delivery', 'completed' => 'delivered'];
            if (!isset($map[$to])) {
                return;
            }
            foreach (self::db()->fetchAll("SELECT id, status FROM stationery_designs WHERE production_order_id = ? AND deleted_at IS NULL AND status NOT IN ('delivered','cancelled')", [$poId]) as $row) {
                $order = StationeryCatalog::STATUSES;
                if (array_search($map[$to], $order, true) > array_search($row['status'], $order, true)) {
                    self::apply((int) $row['id'], $map[$to], 'depuis l\'atelier');
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Papeterie : synchronisation production ' . $poId . ' : ' . $e->getMessage());
        }
    }

    public static function tablesExist(): bool
    {
        static $ok = null;
        return $ok ??= (bool) self::db()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'stationery_designs'");
    }
}
