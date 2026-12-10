<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Controller;
use App\Core\Csv;
use App\Core\Request;

/**
 * Export des données (permission data.export) : une archive ZIP contenant un CSV par jeu de données
 * (format Excel français), filtré par période. Toutes les colonnes sont exportées, hors secrets.
 */
final class ExportController extends Controller
{
    /**
     * Jeux de données : clé => [libellé, table, groupe, table parente (lignes de document) | null, clé étrangère vers le parent].
     */
    public const DATASETS = [
        'customers'          => ['Clients', 'customers', 'Référentiels', null, null],
        'suppliers'          => ['Fournisseurs', 'suppliers', 'Référentiels', null, null],
        'products'           => ['Produits & services', 'products', 'Référentiels', null, null],
        'categories'         => ['Catégories', 'categories', 'Référentiels', null, null],
        'materials'          => ['Matières premières', 'materials', 'Référentiels', null, null],
        'machines'           => ['Machines', 'machines', 'Référentiels', null, null],
        'quotations'         => ['Devis', 'quotations', 'Ventes', null, null],
        'quotation_items'    => ['Lignes de devis', 'quotation_items', 'Ventes', 'quotations', 'quotation_id'],
        'sales'              => ['Ventes (tickets POS)', 'sales', 'Ventes', null, null],
        'sale_items'         => ['Lignes de vente', 'sale_items', 'Ventes', 'sales', 'sale_id'],
        'invoices'           => ['Factures', 'invoices', 'Ventes', null, null],
        'invoice_items'      => ['Lignes de facture', 'invoice_items', 'Ventes', 'invoices', 'invoice_id'],
        'credit_notes'       => ['Avoirs', 'credit_notes', 'Ventes', null, null],
        'credit_note_items'  => ['Lignes d\'avoir', 'credit_note_items', 'Ventes', 'credit_notes', 'credit_note_id'],
        'payments'           => ['Paiements clients', 'payments', 'Finances', null, null],
        'expenses'           => ['Dépenses', 'expenses', 'Finances', null, null],
        'purchase_orders'    => ['Bons de commande fournisseurs', 'purchase_orders', 'Finances', null, null],
        'purchase_invoices'  => ['Factures fournisseurs', 'purchase_invoices', 'Finances', null, null],
        'supplier_payments'  => ['Règlements fournisseurs', 'supplier_payments', 'Finances', null, null],
        'cash_sessions'      => ['Sessions de caisse', 'cash_sessions', 'Finances', null, null],
        'cash_movements'     => ['Mouvements de caisse', 'cash_movements', 'Finances', null, null],
        'stock_movements'    => ['Mouvements de stock', 'stock_movements', 'Stock & production', null, null],
        'production_orders'  => ['Ordres de production', 'production_orders', 'Stock & production', null, null],
        'activity_logs'      => ['Journal d\'activité', 'activity_logs', 'Système', null, null],
    ];

    /** Colonne de date utilisée pour le filtre de période (la première trouvée). */
    private const DATE_COLUMNS = ['issue_date', 'sale_date', 'payment_date', 'expense_date', 'order_date', 'invoice_date', 'opened_at', 'created_at'];
    /** Colonnes jamais exportées. */
    private const SECRET = '/(password|token|secret|hash)/i';

    public function index(): void
    {
        $existing = $this->tables();
        $sets = [];
        foreach (self::DATASETS as $key => [$label, $table, $group, $parent]) {
            if (!isset($existing[$table])) {
                continue;
            }
            $sets[$group][$key] = [
                'label' => $label,
                'count' => (int) $this->db->fetchColumn("SELECT COUNT(*) FROM `{$table}`"),
                'dated' => $parent !== null || $this->dateColumn($table) !== null,
            ];
        }
        $this->view('exports/index', [
            'title' => 'Export des données',
            'sets'  => $sets,
            'zip'   => class_exists(\ZipArchive::class),
        ]);
    }

    public function download(): void
    {
        $chosen = array_values(array_intersect(array_map('strval', (array) Request::post('sets', [])), array_keys(self::DATASETS)));
        if (!$chosen) {
            $this->fail('Cochez au moins un jeu de données.', 'exports');
        }
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('from')) ? Request::string('from') : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('to')) ? Request::string('to') : null;
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        $zipOk = class_exists(\ZipArchive::class);
        if (!$zipOk && count($chosen) > 1) {
            $this->fail('L\'extension PHP zip est absente sur ce serveur : exportez un jeu de données à la fois.', 'exports');
        }
        @set_time_limit(0);
        $tmpDir = BASE_PATH . '/storage/cache/export-' . bin2hex(random_bytes(6));
        if (!@mkdir($tmpDir, 0755, true)) {
            $this->fail('Dossier storage/cache non inscriptible : export impossible.', 'exports');
        }
        $stamp = date('Ymd-His');
        $summary = [];
        $files = [];
        try {
            foreach ($chosen as $key) {
                [$label, $table, , $parent, $fk] = self::DATASETS[$key];
                [$sql, $params] = $this->query($table, $parent, $fk, $from, $to);
                $path = $tmpDir . '/' . $key . '.csv';
                $n = Csv::writeFile($path, $this->rows($sql, $params), $this->columns($table));
                $files[$key] = $path;
                $summary[] = sprintf('%-34s %8d ligne(s)   %s.csv', $label, $n, $key);
            }
            AuditLog::log('data_export', 'backups', null, null, 'Export des données : ' . implode(', ', $chosen)
                . ($from || $to ? ' (période ' . ($from ?? '…') . ' → ' . ($to ?? '…') . ')' : ''));

            if (!$zipOk) {
                $key = $chosen[0];
                $this->send($files[$key], 'hoc-' . $key . '-' . $stamp . '.csv', 'text/csv; charset=UTF-8');
                return; // le bloc finally supprime les fichiers temporaires
            }
            $zipPath = $tmpDir . '/export.zip';
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Création de l\'archive impossible.');
            }
            foreach ($files as $key => $path) {
                $zip->addFile($path, $key . '.csv');
            }
            $zip->addFromString('LISEZMOI.txt', implode("\r\n", array_merge([
                (string) setting('business_name', 'HO CREATIVE') . ' — export des données du ' . date('d/m/Y H:i'),
                'Période : ' . ($from ? date('d/m/Y', strtotime($from)) : 'début') . ' → ' . ($to ? date('d/m/Y', strtotime($to)) : 'aujourd\'hui'),
                'Format : CSV séparateur « ; », UTF-8, décimales à virgule (ouverture directe dans Excel).',
                'Les montants sont ceux enregistrés en base (HT, TVA, TTC selon les colonnes).',
                '',
            ], $summary)));
            $zip->close();
            $this->send($zipPath, 'hoc-export-' . $stamp . '.zip', 'application/zip');
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmpDir);
        }
    }

    /* ---------------------------------------------------------------- */

    private function send(string $path, string $name, string $type): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }

    /** @return array{0:string,1:array} */
    private function query(string $table, ?string $parent, ?string $fk, ?string $from, ?string $to): array
    {
        $cols = implode(', ', array_map(static fn($c) => 't.`' . $c . '`', $this->columns($table)));
        $dateTable = $parent ?? $table;
        $dateCol = $this->dateColumn($dateTable);
        $where = [];
        $params = [];
        if ($dateCol !== null && ($from || $to)) {
            $expr = $parent ? 'p.`' . $dateCol . '`' : 't.`' . $dateCol . '`';
            if ($from) {
                $where[] = "DATE({$expr}) >= :from";
                $params['from'] = $from;
            }
            if ($to) {
                $where[] = "DATE({$expr}) <= :to";
                $params['to'] = $to;
            }
        }
        $sql = "SELECT {$cols} FROM `{$table}` t" . ($parent ? " JOIN `{$parent}` p ON p.id = t.`{$fk}`" : '')
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.id';
        return [$sql, $params];
    }

    /** Lecture non tamponnée (grands volumes). */
    private function rows(string $sql, array $params): \Generator
    {
        $pdo = $this->db->pdo();
        $buffered = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                yield $row;
            }
            $stmt->closeCursor();
        } finally {
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
    }

    private array $columnCache = [];

    /** @return list<string> */
    private function columns(string $table): array
    {
        return $this->columnCache[$table] ??= array_values(array_filter(
            array_column($this->db->fetchAll(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$table]
            ), 'COLUMN_NAME'),
            static fn($c) => !preg_match(self::SECRET, $c)
        ));
    }

    private function dateColumn(string $table): ?string
    {
        $cols = $this->columns($table);
        foreach (self::DATE_COLUMNS as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return null;
    }

    /** @return array<string,true> */
    private function tables(): array
    {
        return array_fill_keys(array_column($this->db->fetchAll(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        ), 'TABLE_NAME'), true);
    }
}

