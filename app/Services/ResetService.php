<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;

/**
 * Remise à zéro des données d'exploitation (ventes, documents, achats, stock…).
 *
 * Les données de référence (clients, fournisseurs, produits, matières, machines,
 * utilisateurs, paramètres) sont conservées. Avant toute suppression, une
 * sauvegarde SQL des lignes concernées est écrite dans storage/backups.
 *
 * Les dépendances sont calculées à partir des clés étrangères réelles de la base :
 * une table conservée qui pointe vers une table vidée voit sa colonne remise à NULL
 * (si elle l'accepte) ; sinon la table est vidée elle aussi (lignes enfants).
 */
final class ResetService
{
    /** Groupes proposés à l'écran : libellé, description, tables vidées. */
    public const GROUPS = [
        'sales' => [
            'label' => 'Ventes, factures et encaissements clients',
            'icon'  => 'bi-cart-check',
            'desc'  => 'Tickets du POS, ventes en attente, retours, caisse (sessions et mouvements), devis, bons de commande, factures, avoirs, paiements, reçus, relances et points de fidélité. Ces données sont liées entre elles et sont remises à zéro ensemble.',
            'tables' => ['credit_note_allocations', 'payment_allocations', 'payment_reminders', 'payments', 'credit_note_items', 'credit_notes',
                'invoice_deposits', 'invoice_items', 'invoices', 'sale_return_items', 'sale_returns', 'sale_items', 'sales', 'cash_movements',
                'cash_sessions', 'loyalty_transactions', 'sales_order_items', 'sales_orders', 'quotation_history', 'quotation_items', 'quotations',
                'document_shares', 'document_emails', 'cost_estimates'],
            'sequences' => ['sale', 'sale_return', 'quotation', 'invoice', 'credit_note', 'receipt', 'sales_order', 'cash_session'],
        ],
        'purchases' => [
            'label' => 'Achats fournisseurs',
            'icon'  => 'bi-truck',
            'desc'  => 'Commandes fournisseurs, factures fournisseurs, règlements fournisseurs et retours fournisseurs.',
            'tables' => ['purchase_order_items', 'purchase_orders', 'purchase_invoice_items', 'purchase_invoices', 'supplier_payments',
                'supplier_return_items', 'supplier_returns'],
            'sequences' => ['purchase_order', 'purchase_invoice', 'supplier_payment', 'supplier_return'],
        ],
        'expenses' => [
            'label' => 'Dépenses',
            'icon'  => 'bi-wallet2',
            'desc'  => 'Dépenses enregistrées (les catégories et dépenses récurrentes modèles sont conservées).',
            'tables' => ['expenses'],
            'sequences' => ['expense'],
        ],
        'production' => [
            'label' => 'Production, design et livraisons',
            'icon'  => 'bi-gear-wide-connected',
            'desc'  => 'Bons de production, commandes de design, fichiers et révisions, consommations, temps machine, bons de livraison, projets d\'auto nesting DTF / sticker et leur historique, projets de Smart imposition et leurs exports, contrôles de fichiers (preflight) (les supports, profils de contrôle, papiers et tarifs sont conservés).',
            'tables' => ['production_status_history', 'production_files', 'design_revisions', 'design_orders', 'material_consumption', 'machine_usage',
                'production_order_items', 'production_orders', 'delivery_status_history', 'delivery_items', 'deliveries', 'customer_emails',
                'nesting_production_logs', 'nesting_exports', 'nesting_items', 'nesting_projects',
                'imposition_exports', 'imposition_positions', 'imposition_sheets', 'imposition_items', 'imposition_projects',
                'preflight_history', 'preflight_corrections', 'preflight_issues', 'preflight_results', 'preflight_jobs'],
            'sequences' => ['production', 'design', 'delivery', 'nesting_project', 'imposition_project', 'preflight'],
        ],
        'ai' => [
            'label' => 'Assistant design IA',
            'icon'  => 'bi-stars',
            'desc'  => 'Projets de design IA, fichiers générés, versions, validations client, tâches et journal d\'usage IA, modèles de mise en page (les fournisseurs, clés d\'API et modèles d\'IA sont conservés).',
            'tables' => ['ai_usage_logs', 'ai_design_approvals', 'ai_design_versions', 'ai_generation_jobs', 'ai_design_templates', 'ai_design_assets', 'ai_design_projects'],
            'sequences' => ['ai_design_project'],
        ],
        'whatsapp' => [
            'label' => 'Messagerie WhatsApp',
            'icon'  => 'bi-whatsapp',
            'desc'  => 'Conversations, messages, pièces jointes, notes, relances, historique et évènements reçus de Meta (le compte WhatsApp, les modèles, les automatisations, les étiquettes et les agents sont conservés). Les fichiers reçus restent dans storage/whatsapp.',
            'tables' => ['wa_message_status', 'wa_attachments', 'wa_messages', 'wa_notes', 'wa_followups', 'wa_conversation_tags', 'wa_conversation_events',
                'wa_conversation_documents', 'wa_conversations', 'wa_contacts', 'wa_webhook_events'],
            'sequences' => [],
        ],
        'stamps' => [
            'label' => 'Registre des cachets',
            'icon'  => 'bi-patch-check',
            'desc'  => 'Commandes de cachets et leurs liens vers les justificatifs. Les justificatifs restent dans le dossier de chaque client. À ne vider que pour des données de test : ce registre sert de preuve juridique.',
            'tables' => ['stamp_order_documents', 'stamp_orders'],
            'sequences' => ['stamp'],
        ],
        'bons' => [
            'label' => 'Bons A5 (Bon Designer)',
            'icon'  => 'bi-journal-richtext',
            'desc'  => 'Bons A5 générés (original + duplicata), journaux de génération et historique d\'impression. Les modèles, le profil société et les séries sont conservés ; les compteurs ne reculent pas, pour ne jamais réutiliser un numéro déjà imprimé.',
            'tables' => ['bon_print_history', 'bon_generated_pages', 'bon_generated_documents', 'bon_generation_logs'],
            'sequences' => [],
        ],
        'serial' => [
            'label' => 'Production numérotée (séries)',
            'icon'  => 'bi-123',
            'desc'  => 'Lots de billets / cartes numérotés, numéros générés, QR et codes-barres, feuilles, journal de vérification, historique d\'impression et listes de données importées. Les modèles, types de produits, séries et plages réservées sont conservés : un numéro déjà attribué n\'est jamais réutilisé. Les PDF restent dans storage/serial (à purger depuis les paramètres du module).',
            'tables' => ['serial_print_history', 'serial_verification_logs', 'serial_qr_codes', 'serial_barcode_records', 'serial_print_sheets', 'serial_generated_records',
                'serial_production_batches', 'serial_import_rows', 'serial_import_batches'],
            'sequences' => [],
        ],
        'proofs' => [
            'label' => 'Épreuves clients (BAT)',
            'icon'  => 'bi-patch-check',
            'desc'  => 'Épreuves, versions, fichiers, liens clients, commentaires, annotations, décisions et certificats, relances, avis et journal d\'audit des BAT. Les fichiers restent dans storage/proofs. À n\'utiliser que pour vider une base de démonstration : les accords des clients sont des preuves.',
            'tables' => ['client_proof_audit_logs', 'client_proof_notifications', 'client_proof_reminders', 'client_proof_revisions', 'client_proof_comments',
                'client_proof_annotations', 'client_proof_approvals', 'client_proof_tokens', 'client_proof_files', 'client_proof_versions', 'client_proofs', 'client_proof_access_attempts'],
            'sequences' => ['client_proof', 'proof_certificate'],
        ],
        'stock' => [
            'label' => 'Stock à zéro',
            'icon'  => 'bi-box-seam',
            'desc'  => 'Historique des mouvements et inventaires supprimé ; quantités en stock des produits et matières remises à 0.',
            'tables' => ['stock_movements', 'inventory_count_items', 'inventory_counts'],
            'sequences' => ['stock_exit', 'inventory'],
        ],
    ];

    /** Tables jamais vidées, même par dépendance. */
    private const PROTECTED = ['users', 'roles', 'permissions', 'role_permissions', 'user_permissions', 'settings', 'customers', 'suppliers',
        'products', 'materials', 'machines', 'packs', 'pack_items', 'categories', 'units', 'taxes', 'payment_methods', 'price_lists',
        'customer_groups', 'document_sequences', 'document_templates', 'cash_registers', 'stock_locations', 'schema_migrations',
        'activity_logs', 'backups', 'expense_categories', 'cost_parameters', 'nesting_materials', 'imposition_papers', 'preflight_profiles', 'ai_providers', 'ai_models',
        'wa_accounts', 'wa_templates', 'wa_automations', 'wa_tags', 'wa_agents',
        'bon_templates', 'bon_template_pages', 'bon_template_elements', 'bon_custom_fields', 'bon_numbering_series',
        'serial_products', 'serial_templates', 'serial_template_elements', 'serial_dynamic_fields', 'serial_numbering_series', 'serial_number_allocations'];

    /** Nombre de lignes par groupe (aperçu avant confirmation). */
    public static function counts(): array
    {
        $db = Database::instance();
        $existing = self::existingTables();
        $out = [];
        foreach (self::GROUPS as $key => $g) {
            $n = 0;
            $detail = [];
            foreach ($g['tables'] as $t) {
                if (!isset($existing[$t])) {
                    continue;
                }
                $c = (int) $db->fetchColumn("SELECT COUNT(*) FROM `{$t}`");
                $n += $c;
                if ($c > 0) {
                    $detail[$t] = $c;
                }
            }
            if ($key === 'stock') {
                $n += (int) $db->fetchColumn('SELECT COUNT(*) FROM products WHERE stock_quantity <> 0')
                    + (int) $db->fetchColumn('SELECT COUNT(*) FROM materials WHERE stock_quantity <> 0');
            }
            $out[$key] = ['rows' => $n, 'detail' => $detail];
        }
        return $out;
    }

    /**
     * Exécute la remise à zéro.
     * @param string[] $groups
     * @return array{tables:array<string,int>, backup:string, nulled:array<string,int>}
     */
    public static function run(array $groups, bool $resetNumbering): array
    {
        $groups = array_values(array_intersect(array_keys(self::GROUPS), $groups));
        if (!$groups) {
            throw new \DomainException('Sélectionnez au moins une catégorie de données à remettre à zéro.');
        }
        $db = Database::instance();
        $existing = self::existingTables();

        $wipe = [];
        $sequences = [];
        foreach ($groups as $g) {
            foreach (self::GROUPS[$g]['tables'] as $t) {
                if (isset($existing[$t])) {
                    $wipe[$t] = true;
                }
            }
            $sequences = array_merge($sequences, self::GROUPS[$g]['sequences']);
        }
        $fks = self::foreignKeys();
        // Fermeture : une table conservée qui référence une table vidée par une colonne NOT NULL est vidée aussi
        do {
            $added = false;
            foreach ($fks as $fk) {
                if (isset($wipe[$fk['ref']]) && !isset($wipe[$fk['table']]) && !$fk['nullable']) {
                    if (in_array($fk['table'], self::PROTECTED, true)) {
                        throw new \DomainException("Remise à zéro impossible : la table « {$fk['table']} » dépend de « {$fk['ref']} ».");
                    }
                    $wipe[$fk['table']] = true;
                    $added = true;
                }
            }
        } while ($added);
        // Colonnes à remettre à NULL dans les tables conservées
        $nullify = [];
        foreach ($fks as $fk) {
            if (isset($wipe[$fk['ref']]) && !isset($wipe[$fk['table']]) && $fk['nullable'] && $fk['table'] !== $fk['ref']) {
                $nullify[$fk['table'] . '.' . $fk['column']] = $fk;
            }
        }
        $stock = in_array('stock', $groups, true);
        $loyalty = in_array('sales', $groups, true);

        $backup = self::backup(array_keys($wipe), $nullify, $stock, $loyalty, array_values(array_unique($sequences)));

        $result = ['tables' => [], 'nulled' => [], 'backup' => $backup];
        $pdo = $db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $db->transaction(function (Database $db) use (&$result, $wipe, $nullify, $stock, $loyalty, $resetNumbering, $sequences): void {
                foreach ($nullify as $key => $fk) {
                    $n = $db->query("UPDATE `{$fk['table']}` SET `{$fk['column']}` = NULL WHERE `{$fk['column']}` IS NOT NULL")->rowCount();
                    if ($n) {
                        $result['nulled'][$key] = $n;
                    }
                }
                foreach (array_keys($wipe) as $t) {
                    $result['tables'][$t] = $db->query("DELETE FROM `{$t}`")->rowCount();
                }
                if ($stock) {
                    $result['tables']['stock_levels (quantités)'] = $db->query('UPDATE stock_levels SET quantity = 0 WHERE quantity <> 0')->rowCount();
                    $result['tables']['products (stock)'] = $db->query('UPDATE products SET stock_quantity = 0 WHERE stock_quantity <> 0')->rowCount();
                    $result['tables']['materials (stock)'] = $db->query('UPDATE materials SET stock_quantity = 0 WHERE stock_quantity <> 0')->rowCount();
                }
                if ($loyalty) {
                    $result['tables']['customers (points)'] = $db->query('UPDATE customers SET loyalty_points = 0 WHERE loyalty_points <> 0')->rowCount();
                }
                // Liens WhatsApp vers des documents supprimés (les numéros d'ordre repartent de 1)
                $docTables = ['quotation' => 'quotations', 'sales_order' => 'sales_orders', 'invoice' => 'invoices'];
                $gone = array_keys(array_intersect($docTables, array_keys($wipe)));
                if ($gone && !isset($wipe['wa_conversation_documents'])) {
                    $in = implode(',', array_fill(0, count($gone), '?'));
                    $result['tables']['wa_conversation_documents'] = $db->query("DELETE FROM wa_conversation_documents WHERE entity_type IN ({$in})", $gone)->rowCount();
                }
                // Notifications liées aux pièces supprimées
                $types = array_map(static fn($t) => rtrim(preg_replace('/(ies)$/', 'y', $t) ?? $t, 's'), array_keys($wipe));
                if ($types) {
                    $in = implode(',', array_fill(0, count($types), '?'));
                    $result['tables']['notifications'] = $db->query("DELETE FROM notifications WHERE entity_type IN ({$in})", $types)->rowCount();
                }
                if ($resetNumbering && $sequences) {
                    $in = implode(',', array_fill(0, count($sequences), '?'));
                    $db->query("UPDATE document_sequences SET next_number = 1, current_period = NULL WHERE doc_type IN ({$in})", $sequences);
                }
            });
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        // Compteurs AUTO_INCREMENT (hors transaction : ALTER valide implicitement)
        foreach (array_keys($wipe) as $t) {
            try {
                $pdo->exec("ALTER TABLE `{$t}` AUTO_INCREMENT = 1");
            } catch (\Throwable) {
                // sans conséquence
            }
        }
        $labels = array_map(static fn($g) => self::GROUPS[$g]['label'], $groups);
        AuditLog::log('data_reset', 'system', null, null,
            'Remise à zéro : ' . implode(', ', $labels) . ' — ' . array_sum($result['tables']) . ' ligne(s). Sauvegarde : ' . $backup
            . ($resetNumbering ? ' — numérotation réinitialisée' : ''));
        return $result;
    }

    /** @return array<string,true> */
    private static function existingTables(): array
    {
        $rows = Database::instance()->fetchAll('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        return array_fill_keys(array_column($rows, 'TABLE_NAME'), true);
    }

    /** @return list<array{table:string,column:string,ref:string,nullable:bool}> */
    private static function foreignKeys(): array
    {
        $rows = Database::instance()->fetchAll(
            "SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, c.IS_NULLABLE
               FROM information_schema.KEY_COLUMN_USAGE k
               JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = k.TABLE_SCHEMA AND c.TABLE_NAME = k.TABLE_NAME AND c.COLUMN_NAME = k.COLUMN_NAME
              WHERE k.TABLE_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL"
        );
        return array_map(static fn($r) => ['table' => $r['TABLE_NAME'], 'column' => $r['COLUMN_NAME'], 'ref' => $r['REFERENCED_TABLE_NAME'],
            'nullable' => $r['IS_NULLABLE'] === 'YES'], $rows);
    }

    /**
     * Sauvegarde SQL (INSERT / UPDATE) de tout ce qui va être modifié.
     * Restauration : importer le fichier dans phpMyAdmin.
     */
    private static function backup(array $tables, array $nullify, bool $stock, bool $loyalty, array $sequences): string
    {
        $db = Database::instance();
        $pdo = $db->pdo();
        $dir = BackupService::dir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \DomainException('Dossier storage/backups inaccessible en écriture : remise à zéro annulée.');
        }
        $name = 'remise-a-zero-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
        $path = $dir . '/' . $name;
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw new \DomainException('Impossible de créer la sauvegarde : remise à zéro annulée.');
        }
        $q = static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v);
        fwrite($fh, "-- HO CREATIVE — sauvegarde avant remise à zéro du " . date('d/m/Y H:i:s') . "\n-- Restauration : importer ce fichier (phpMyAdmin > Importer).\nSET FOREIGN_KEY_CHECKS = 0;\nSET NAMES utf8mb4;\n\n");
        foreach ($tables as $t) {
            $stmt = $pdo->query("SELECT * FROM `{$t}`");
            $cols = null;
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $cols ??= '`' . implode('`, `', array_keys($row)) . '`';
                fwrite($fh, "INSERT INTO `{$t}` ({$cols}) VALUES (" . implode(', ', array_map($q, $row)) . ");\n");
            }
        }
        foreach ($nullify as $fk) {
            $stmt = $pdo->query("SELECT id, `{$fk['column']}` AS v FROM `{$fk['table']}` WHERE `{$fk['column']}` IS NOT NULL");
            while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                fwrite($fh, "UPDATE `{$fk['table']}` SET `{$fk['column']}` = " . $q($r['v']) . ' WHERE id = ' . (int) $r['id'] . ";\n");
            }
        }
        $updates = [];
        if ($stock) {
            $updates = ['stock_levels' => 'quantity', 'products' => 'stock_quantity', 'materials' => 'stock_quantity'];
        }
        if ($loyalty) {
            $updates['customers'] = 'loyalty_points';
        }
        foreach ($updates as $t => $col) {
            $stmt = $pdo->query("SELECT id, `{$col}` AS v FROM `{$t}` WHERE `{$col}` <> 0");
            while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                fwrite($fh, "UPDATE `{$t}` SET `{$col}` = " . $q($r['v']) . ' WHERE id = ' . (int) $r['id'] . ";\n");
            }
        }
        // Compteurs de numérotation (évite les doublons de numéros après restauration)
        foreach ($sequences as $seq) {
            $r = $db->fetch('SELECT next_number, current_period FROM document_sequences WHERE doc_type = ?', [$seq]);
            if ($r) {
                fwrite($fh, 'UPDATE `document_sequences` SET `next_number` = ' . (int) $r['next_number'] . ', `current_period` = ' . $q($r['current_period'])
                    . ' WHERE `doc_type` = ' . $q($seq) . ";\n");
            }
        }
        fwrite($fh, "\nSET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($fh);
        $db->insert('backups', [
            'filename' => $name, 'file_size' => (int) filesize($path), 'checksum' => hash_file('sha256', $path),
            'type' => 'manual', 'status' => 'success', 'notes' => 'Sauvegarde automatique avant remise à zéro', 'created_by' => Auth::id(),
        ]);
        return $name;
    }
}
