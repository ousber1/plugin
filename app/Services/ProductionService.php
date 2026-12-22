<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;

/**
 * Ordres de production : création (manuelle ou depuis devis, bon de commande,
 * facture, vente), workflow, consommations de matières, temps machine, alertes.
 */
final class ProductionService
{
    /** Ordre du workflow (le devis et la validation client précèdent la commande). */
    public const FLOW = ['order', 'design', 'design_validation', 'production', 'finishing', 'quality_control', 'ready', 'delivery', 'completed'];
    public const OPEN = ['order', 'design', 'design_validation', 'production', 'finishing', 'quality_control', 'ready', 'delivery'];
    public const PRIORITIES = ['low' => ['Basse', 'secondary'], 'normal' => ['Normale', 'info'], 'high' => ['Haute', 'warning'], 'urgent' => ['Urgente', 'danger']];
    /** Types de produits qui donnent lieu à un ordre de production. */
    public const PRODUCTION_TYPES = ['print_job', 'design', 'installation', 'finished_good'];

    private const PRODUCTION_ROLE = 4;

    /**
     * Crée ou met à jour un ordre.
     * @param array $data champs de production_orders ; $items lignes [description, product_id, width, height, quantity, unit_id, material_id, machine_id, finishing, notes]
     */
    public static function save(?int $id, array $data, array $items): int
    {
        $db = Database::instance();
        $customer = $db->fetch('SELECT id, is_walk_in FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) ($data['customer_id'] ?? 0)]);
        if (!$customer) {
            throw new \DomainException('Choisissez le client.');
        }
        $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 190);
        if ($title === '') {
            throw new \DomainException('Indiquez l\'intitulé du travail.');
        }
        $lines = self::cleanItems($items);
        if (!$lines) {
            throw new \DomainException('Ajoutez au moins une ligne à produire.');
        }
        $row = [
            'customer_id' => (int) $customer['id'], 'title' => $title,
            'priority' => isset(self::PRIORITIES[$data['priority'] ?? '']) ? $data['priority'] : 'normal',
            'assigned_to' => (int) ($data['assigned_to'] ?? 0) ?: null, 'machine_id' => (int) ($data['machine_id'] ?? 0) ?: null,
            'deadline' => self::datetime($data['deadline'] ?? null), 'instructions' => self::text($data['instructions'] ?? null, 5000),
            'notes' => self::text($data['notes'] ?? null, 5000),
            'estimated_minutes' => ($data['estimated_minutes'] ?? '') !== '' ? max(0, min(100000, (int) $data['estimated_minutes'])) : null,
        ];
        foreach (['quotation_id', 'invoice_id', 'sales_order_id', 'sale_id'] as $k) {
            if (array_key_exists($k, $data)) {
                $row[$k] = (int) $data[$k] ?: null;
            }
        }
        $isNew = !$id;
        $newId = $db->transaction(function (Database $db) use ($id, $row, $lines): int {
            if ($id) {
                $before = $db->fetch('SELECT * FROM production_orders WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
                if (!$before) {
                    throw new \DomainException('Ordre de production introuvable.');
                }
                if (in_array($before['status'], ['completed', 'cancelled'], true)) {
                    throw new \DomainException('Un ordre terminé ou annulé n\'est plus modifiable.');
                }
                $db->update('production_orders', $row, 'id = :id', ['id' => $id]);
                $done = array_column($db->fetchAll('SELECT description, is_done FROM production_order_items WHERE production_order_id = ?', [$id]), 'is_done', 'description');
                $db->query('DELETE FROM production_order_items WHERE production_order_id = ?', [$id]);
                foreach ($lines as $i => $l) {
                    $db->insert('production_order_items', $l + ['production_order_id' => $id, 'sort_order' => $i, 'is_done' => (int) ($done[$l['description']] ?? 0)]);
                }
                AuditLog::log('update', 'production', 'production_order', $id, 'Ordre ' . $before['number'] . ' modifié');
                return $id;
            }
            $row += ['number' => DocumentNumber::next('production'), 'status' => 'order', 'created_by' => Auth::id()];
            $row['deadline'] ??= date('Y-m-d 18:00:00', strtotime('+' . (int) Settings::get('default_deadline_days', 3) . ' days'));
            $row['tracking_token'] = bin2hex(random_bytes(16));
            $id = $db->insert('production_orders', $row);
            foreach ($lines as $i => $l) {
                $db->insert('production_order_items', $l + ['production_order_id' => $id, 'sort_order' => $i]);
            }
            self::history($id, null, 'order', 'Ordre créé');
            AuditLog::log('create', 'production', 'production_order', $id, 'Ordre de production ' . $row['number'] . ' : ' . $row['title']);
            NotificationService::create('production_new', 'Nouvel ordre de production ' . $row['number'], $row['title'] . ' — échéance ' . format_date($row['deadline'], true),
                'production/' . $id, 'info', null, self::PRODUCTION_ROLE, null, 'production_order', $id);
            return $id;
        });
        if ($isNew) {
            try {
                CustomerMailService::productionStatus((int) $newId, 'order');
            } catch (\Throwable $e) {
                \App\Core\Logger::error('E-mail client (production ' . $newId . ') : ' . $e->getMessage());
            }
        }
        return (int) $newId;
    }

    /** Lignes nettoyées (dimensions en cm, quantité > 0). */
    public static function cleanItems(array $items): array
    {
        $db = Database::instance();
        $out = [];
        foreach ($items as $it) {
            $desc = trim((string) ($it['description'] ?? ''));
            $pid = (int) ($it['product_id'] ?? 0) ?: null;
            $prod = $pid ? $db->fetch('SELECT name, material_id, machine_id FROM products WHERE id = ?', [$pid]) : null;
            if ($desc === '' && $prod) {
                $desc = (string) $prod['name'];
            }
            // Matière / machine du produit par défaut
            if ($prod && empty($it['material_id']) && $prod['material_id']) {
                $it['material_id'] = $prod['material_id'];
            }
            if ($prod && empty($it['machine_id']) && $prod['machine_id']) {
                $it['machine_id'] = $prod['machine_id'];
            }
            if ($desc === '') {
                continue;
            }
            $w = ($it['width'] ?? '') !== '' ? round(max(0, (float) $it['width']), 2) : null;
            $h = ($it['height'] ?? '') !== '' ? round(max(0, (float) $it['height']), 2) : null;
            $out[] = [
                'product_id' => $pid, 'description' => mb_substr($desc, 0, 2000),
                'width' => $w ?: null, 'height' => $h ?: null, 'dimension_unit' => ($w && $h) ? 'cm' : null,
                'quantity' => max(0.001, round((float) ($it['quantity'] ?? 1), 3)),
                'unit_id' => (int) ($it['unit_id'] ?? 0) ?: null, 'material_id' => (int) ($it['material_id'] ?? 0) ?: null,
                'machine_id' => (int) ($it['machine_id'] ?? 0) ?: null,
                'finishing' => mb_substr(trim((string) ($it['finishing'] ?? '')), 0, 255) ?: null,
                'notes' => mb_substr(trim((string) ($it['notes'] ?? '')), 0, 500) ?: null,
            ];
        }
        return $out;
    }

    /** Changement de statut (toute étape, l'historique garde la trace). */
    public static function setStatus(int $id, string $to, ?string $note = null): void
    {
        $db = Database::instance();
        if (!isset(status_map('production')[$to])) {
            throw new \DomainException('Statut inconnu.');
        }
        $changed = $db->transaction(function (Database $db) use ($id, $to, $note): ?array {
            $o = $db->fetch('SELECT * FROM production_orders WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if (!$o) {
                throw new \DomainException('Ordre de production introuvable.');
            }
            if ($o['status'] === $to) {
                return null;
            }
            if (in_array($o['status'], ['completed', 'cancelled'], true) && !Auth::can('production.edit')) {
                throw new \DomainException('Seul un responsable peut rouvrir un ordre terminé ou annulé.');
            }
            // Contrôle des fichiers : pas de fabrication tant qu'un fichier lié comporte des erreurs bloquantes
            if ($to !== 'cancelled') {
                \App\Services\Preflight\PreflightService::assertProductionAllowed($id, $to);
                // Épreuve client (BAT) : pas de fabrication sans accord du client sur la version en cours
                \App\Services\Proof\ProofService::assertProductionAllowed($id, $to);
                // Demande du portail client exigeant un BAT : pas de fabrication sans accord
                \App\Services\Portal\PortalSync::assertProductionAllowed($id, $to);
                // Cartes NFC : ni prêt ni livré tant que chaque carte n'a pas passé le contrôle qualité
                \App\Services\Nfc\NfcJobs::assertProductionAllowed($id, $to);
            }
            $upd = ['status' => $to];
            $idx = array_search($to, self::FLOW, true);
            if ($o['started_at'] === null && $idx !== false && $idx >= array_search('production', self::FLOW, true)) {
                $upd['started_at'] = date('Y-m-d H:i:s');
            }
            $upd['completed_at'] = $to === 'completed' ? date('Y-m-d H:i:s') : null;
            $db->update('production_orders', $upd, 'id = :id', ['id' => $id]);
            self::history($id, $o['status'], $to, $note);
            AuditLog::log('status', 'production', 'production_order', $id, 'Ordre ' . $o['number'] . ' : ' . status_map('production')[$o['status']][0] . ' → ' . status_map('production')[$to][0]);

            // Déduction des matières (nomenclature) à la fin de la fabrication, une seule fois
            if (in_array($to, ['ready', 'delivery', 'completed'], true) && $o['materials_deducted_at'] === null && Settings::get('auto_deduct_production', true)) {
                self::deductMaterials($id);
            }
            if ($to === 'ready') {
                NotificationService::create('production_ready', 'Travail prêt : ' . $o['number'], $o['title'], 'production/' . $id, 'success',
                    $o['created_by'] ? (int) $o['created_by'] : null, $o['created_by'] ? null : 2, null, 'production_order', $id);
            }
            // Bon de commande lié : suit l'avancement
            if ($o['sales_order_id']) {
                $map = ['production' => 'in_production', 'finishing' => 'in_production', 'quality_control' => 'in_production', 'ready' => 'ready', 'delivery' => 'ready', 'completed' => 'delivered'];
                if (isset($map[$to])) {
                    $db->query("UPDATE sales_orders SET status = ? WHERE id = ? AND status NOT IN ('completed','cancelled','delivered')", [$map[$to], $o['sales_order_id']]);
                }
            }
            return $o;
        });
        if ($changed === null) {
            return;
        }
        // Après validation de la transaction : avis interne et e-mail au client (en file, envoyé après la page)
        NotificationService::create('production_status', $changed['number'] . ' : ' . status_map('production')[$to][0], $changed['title'], 'production/' . $id, 'info',
            null, null, null, 'production_order', $id);
        try {
            CustomerMailService::productionStatus($id, $to);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('E-mail client (production ' . $id . ') : ' . $e->getMessage());
        }
        // Message WhatsApp au client (si automatisation active et consentement donné)
        \App\Services\WhatsApp\WaAutomation::productionStatus($id, $to);
        // Suivi en ligne du portail client
        \App\Services\Portal\PortalSync::production($id, $to);
        // Papeterie : l'étape de la création suit l'atelier
        \App\Services\Stationery\StationeryWorkflow::onProduction($id, $to);
    }

    public static function history(int $id, ?string $from, string $to, ?string $note): void
    {
        Database::instance()->insert('production_status_history', [
            'production_order_id' => $id, 'from_status' => $from, 'to_status' => $to,
            'note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null, 'user_id' => Auth::id(),
        ]);
    }

    /* ------------------------------------------------------------------
       Création depuis les documents commerciaux
       ------------------------------------------------------------------ */

    public static function fromSalesOrder(int $soId): int
    {
        $db = Database::instance();
        $so = $db->fetch('SELECT * FROM sales_orders WHERE id = ? AND deleted_at IS NULL', [$soId]);
        if (!$so) {
            throw new \DomainException('Bon de commande introuvable.');
        }
        self::assertNotLaunched('sales_order_id', $soId);
        $q = $so['quotation_id'] ? $db->fetch('SELECT title FROM quotations WHERE id = ?', [$so['quotation_id']]) : null;
        $id = self::save(null, [
            'customer_id' => $so['customer_id'], 'title' => ($q['title'] ?? '') ?: 'Commande ' . $so['number'],
            'sales_order_id' => $soId, 'quotation_id' => $so['quotation_id'],
            'deadline' => $so['due_date'] ? $so['due_date'] . ' 18:00:00' : null, 'notes' => $so['notes'] ?? null,
        ], self::itemsFrom('sales_order_items', 'sales_order_id', $soId));
        $db->query("UPDATE sales_orders SET status = 'in_production' WHERE id = ? AND status IN ('pending','confirmed')", [$soId]);
        return $id;
    }

    public static function fromQuotation(int $qId): int
    {
        $db = Database::instance();
        $q = $db->fetch('SELECT * FROM quotations WHERE id = ? AND deleted_at IS NULL', [$qId]);
        if (!$q) {
            throw new \DomainException('Devis introuvable.');
        }
        if (!in_array($q['status'], ['accepted', 'converted'], true)) {
            throw new \DomainException('Le devis doit être accepté par le client avant de lancer la production.');
        }
        self::assertNotLaunched('quotation_id', $qId);
        return self::save(null, [
            'customer_id' => $q['customer_id'], 'title' => $q['title'] ?: 'Devis ' . $q['number'], 'quotation_id' => $qId,
            'deadline' => $q['delivery_date'] ? $q['delivery_date'] . ' 18:00:00' : ($q['production_days'] ? date('Y-m-d 18:00:00', strtotime('+' . (int) $q['production_days'] . ' days')) : null),
            'notes' => $q['notes'],
        ], self::itemsFrom('quotation_items', 'quotation_id', $qId));
    }

    public static function fromInvoice(int $invId): int
    {
        $db = Database::instance();
        $inv = $db->fetch("SELECT * FROM invoices WHERE id = ? AND status <> 'cancelled'", [$invId]);
        if (!$inv) {
            throw new \DomainException('Facture introuvable.');
        }
        self::assertNotLaunched('invoice_id', $invId);
        return self::save(null, [
            'customer_id' => $inv['customer_id'], 'title' => 'Facture ' . ($inv['number'] ?? 'brouillon'), 'invoice_id' => $invId,
            'quotation_id' => $inv['quotation_id'], 'sales_order_id' => $inv['sales_order_id'], 'sale_id' => $inv['sale_id'],
        ], self::itemsFrom('invoice_items', 'invoice_id', $invId));
    }

    /** Vente POS : uniquement les travaux à produire (sauf $all). */
    public static function fromSale(int $saleId, bool $all = false): ?int
    {
        $db = Database::instance();
        $sale = $db->fetch('SELECT * FROM sales WHERE id = ?', [$saleId]);
        if (!$sale) {
            throw new \DomainException('Vente introuvable.');
        }
        self::assertNotLaunched('sale_id', $saleId);
        $items = self::itemsFrom('sale_items', 'sale_id', $saleId, $all ? null : self::PRODUCTION_TYPES);
        if (!$items) {
            if ($all) {
                throw new \DomainException('Aucune ligne à produire dans cette vente.');
            }
            return null;
        }
        return self::save(null, [
            'customer_id' => $sale['customer_id'], 'title' => 'Vente ' . $sale['number'], 'sale_id' => $saleId, 'notes' => $sale['notes'],
        ], $items);
    }

    private static function assertNotLaunched(string $column, int $id): void
    {
        $n = Database::instance()->fetchColumn("SELECT number FROM production_orders WHERE {$column} = ? AND deleted_at IS NULL AND status <> 'cancelled' LIMIT 1", [$id]);
        if ($n) {
            throw new \DomainException('La production est déjà lancée (ordre ' . $n . ').');
        }
    }

    /** Lignes de document → lignes de production (exemplaires et dimensions). */
    private static function itemsFrom(string $table, string $fk, int $id, ?array $types = null): array
    {
        $db = Database::instance();
        $rows = $db->fetchAll(
            "SELECT t.*, p.product_type, p.material_id AS product_material, p.machine_id AS product_machine, u.is_area
               FROM `{$table}` t LEFT JOIN products p ON p.id = t.product_id LEFT JOIN units u ON u.id = COALESCE(p.unit_id, t.unit_id)
              WHERE t.{$fk} = ? ORDER BY t.sort_order, t.id",
            [$id]
        );
        $out = [];
        foreach ($rows as $r) {
            if ((float) $r['quantity'] < 0 || (float) $r['line_total'] < 0) {
                continue; // déductions d'acompte, gestes commerciaux
            }
            if ($types !== null && !in_array($r['product_type'], $types, true)) {
                continue;
            }
            $qty = (float) $r['quantity'];
            $w = $r['width'] !== null ? (float) $r['width'] : null;
            $h = $r['height'] !== null ? (float) $r['height'] : null;
            if ($r['is_area'] && $w && $h) {
                // La quantité facturée est en m² : on revient au nombre d'exemplaires
                $qty = max(1, round($qty / ($w * $h / 10000)));
            }
            $out[] = ['product_id' => $r['product_id'], 'description' => $r['description'], 'width' => $w, 'height' => $h, 'quantity' => $qty,
                'unit_id' => $r['unit_id'], 'material_id' => $r['product_material'], 'machine_id' => $r['product_machine'], 'notes' => $r['notes'] ?? null];
        }
        return $out;
    }

    /* ------------------------------------------------------------------
       Consommations et temps machine
       ------------------------------------------------------------------ */

    public static function consume(?int $orderId, int $materialId, float $qty, ?int $machineId, ?string $notes, bool $auto = false): int
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT id, name, unit_cost FROM materials WHERE id = ? AND deleted_at IS NULL', [$materialId]);
        if (!$m) {
            throw new \DomainException('Matière introuvable.');
        }
        $qty = round($qty, 3);
        if ($qty <= 0) {
            throw new \DomainException('La quantité consommée doit être positive.');
        }
        return $db->transaction(function (Database $db) use ($orderId, $m, $qty, $machineId, $notes, $auto): int {
            $number = $orderId ? (string) $db->fetchColumn('SELECT number FROM production_orders WHERE id = ?', [$orderId]) : '';
            // Consommation physique constatée : enregistrée même si le stock théorique est insuffisant
            $mvt = StockService::move('material', (int) $m['id'], -$qty, 'consumption', null, $orderId ? 'production' : 'consumption', $orderId,
                ($auto ? 'Nomenclature ' : 'Consommation ') . ($number ?: 'atelier') . ($notes ? ' — ' . $notes : ''), null, true);
            $unit = (float) $m['unit_cost'];
            $id = $db->insert('material_consumption', [
                'production_order_id' => $orderId, 'material_id' => (int) $m['id'], 'machine_id' => $machineId, 'quantity' => $qty,
                'unit_cost' => $unit, 'total_cost' => round($qty * $unit, 2), 'stock_movement_id' => $mvt,
                'notes' => $notes !== null && $notes !== '' ? mb_substr(($auto ? '[auto] ' : '') . $notes, 0, 255) : ($auto ? '[auto] nomenclature' : null), 'user_id' => Auth::id(),
            ]);
            if ($orderId) {
                self::recalcCost($orderId);
            }
            return $id;
        });
    }

    public static function usage(int $machineId, ?int $orderId, float $hours, float $units, ?string $unit, string $date, ?string $notes): int
    {
        $db = Database::instance();
        $m = $db->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [$machineId]);
        if (!$m) {
            throw new \DomainException('Machine introuvable.');
        }
        if ($hours <= 0 && $units <= 0) {
            throw new \DomainException('Indiquez les heures d\'utilisation ou la quantité produite.');
        }
        $kwh = (float) $db->fetchColumn("SELECT value FROM cost_parameters WHERE calculator = 'general' AND param_key = 'electricity_kwh_price'");
        $cost = round($hours * CostCalculator::machineHourly($m, $kwh)['total'], 2);
        $id = $db->insert('machine_usage', [
            'machine_id' => $machineId, 'production_order_id' => $orderId, 'usage_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d'),
            'hours' => round($hours, 2), 'units_produced' => round($units, 3), 'output_unit' => $unit !== null && $unit !== '' ? mb_substr($unit, 0, 20) : null,
            'cost' => $cost, 'notes' => $notes !== null && $notes !== '' ? mb_substr($notes, 0, 255) : null, 'user_id' => Auth::id(),
        ]);
        if ($orderId) {
            self::recalcCost($orderId);
        }
        return $id;
    }

    public static function recalcCost(int $orderId): void
    {
        Database::instance()->query(
            'UPDATE production_orders SET actual_cost = (SELECT COALESCE(SUM(total_cost), 0) FROM material_consumption WHERE production_order_id = ?)
                                                     + (SELECT COALESCE(SUM(cost), 0) FROM machine_usage WHERE production_order_id = ?) WHERE id = ?',
            [$orderId, $orderId, $orderId]
        );
    }

    /**
     * Matières de la nomenclature des produits (ou matière de la ligne, au m² si dimensions).
     * @return int nombre de consommations créées
     */
    public static function deductMaterials(int $orderId): int
    {
        $db = Database::instance();
        $n = 0;
        foreach ($db->fetchAll(
            'SELECT poi.*, u.is_area FROM production_order_items poi LEFT JOIN products p ON p.id = poi.product_id
               LEFT JOIN units u ON u.id = COALESCE(p.unit_id, poi.unit_id) WHERE poi.production_order_id = ?',
            [$orderId]
        ) as $it) {
            $billed = (float) $it['quantity'];
            if ($it['width'] && $it['height'] && ($it['is_area'] || !$it['product_id'])) {
                $billed = round((float) $it['width'] * (float) $it['height'] / 10000 * (float) $it['quantity'], 3);
            }
            $bom = $it['product_id'] ? $db->fetchAll('SELECT material_id, quantity, waste_percent FROM product_materials WHERE product_id = ?', [$it['product_id']]) : [];
            if ($bom) {
                foreach ($bom as $b) {
                    $q = round($billed * (float) $b['quantity'] * (1 + (float) $b['waste_percent'] / 100), 3);
                    if ($q > 0) {
                        self::consume($orderId, (int) $b['material_id'], $q, $it['machine_id'] ? (int) $it['machine_id'] : null, mb_substr($it['description'], 0, 120), true);
                        $n++;
                    }
                }
            } elseif ($it['material_id'] && $billed > 0 && ($it['width'] && $it['height'] || !$db->fetchColumn('SELECT u.is_area FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.id = ?', [$it['material_id']]))) {
                // Matière au m² sans dimensions : rien n'est estimé, la consommation réelle est saisie à la main
                self::consume($orderId, (int) $it['material_id'], $billed, $it['machine_id'] ? (int) $it['machine_id'] : null, mb_substr($it['description'], 0, 120), true);
                $n++;
            }
        }
        $db->update('production_orders', ['materials_deducted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $orderId]);
        if ($n) {
            self::history($orderId, null, (string) $db->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$orderId]), $n . ' consommation(s) de matières déduite(s) du stock (nomenclature)');
        }
        return $n;
    }

    /* ------------------------------------------------------------------
       Alertes (échéances proches, retards, maintenance)
       ------------------------------------------------------------------ */
    public static function refreshAlerts(): void
    {
        $db = Database::instance();
        $today = date('Y-m-d');
        $soon = (int) ($db->fetchColumn("SELECT days_before FROM notification_settings WHERE type = 'production_deadline'") ?? 1);
        $open = "'" . implode("','", self::OPEN) . "'";
        foreach ($db->fetchAll("SELECT id, number, title, deadline FROM production_orders WHERE deleted_at IS NULL AND status IN ({$open}) AND deadline IS NOT NULL AND deadline < NOW()") as $o) {
            NotificationService::create('production_delayed', 'Production en retard : ' . $o['number'], $o['title'] . ' — échéance dépassée (' . format_date($o['deadline'], true) . ')',
                'production/' . $o['id'], 'danger', null, null, 'production_delayed:' . $o['id'] . ':' . $today, 'production_order', (int) $o['id']);
        }
        foreach ($db->fetchAll("SELECT id, number, title, deadline FROM production_orders WHERE deleted_at IS NULL AND status IN ({$open}) AND deadline >= NOW() AND deadline <= (NOW() + INTERVAL ? DAY)", [max(0, $soon)]) as $o) {
            NotificationService::create('production_deadline', 'Échéance proche : ' . $o['number'], $o['title'] . ' — à livrer le ' . format_date($o['deadline'], true),
                'production/' . $o['id'], 'warning', null, null, 'production_deadline:' . $o['id'] . ':' . $today, 'production_order', (int) $o['id']);
        }
        MachineService::refreshReminders();
    }

    private static function datetime(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $ts = strtotime(str_replace('T', ' ', $v));
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    private static function text(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
