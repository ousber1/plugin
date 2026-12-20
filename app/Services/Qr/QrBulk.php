<?php
declare(strict_types=1);

namespace App\Services\Qr;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Services\Serial\TableReader;

/**
 * Génération en masse : import (saisie, CSV, Excel, produits / clients / commandes du POS), correspondance
 * des colonnes, validation de chaque ligne, détection des doublons, génération par tranches avec test de
 * lecture réel de chaque QR, export ZIP (SVG / PNG / planche PDF) et rapport CSV.
 */
final class QrBulk
{
    public const SOURCES = ['manual', 'csv', 'xlsx', 'products', 'customers', 'orders'];
    private const MAX_UPLOAD = 10 * 1024 * 1024;

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function list(): array
    {
        return self::db()->fetchAll('SELECT b.*, c.full_name AS customer_name, cp.name AS campaign_name, u.full_name AS user_name FROM qr_code_bulk_batches b
            LEFT JOIN customers c ON c.id = b.customer_id LEFT JOIN qr_code_campaigns cp ON cp.id = b.campaign_id LEFT JOIN users u ON u.id = b.created_by
            ORDER BY b.id DESC LIMIT 200');
    }

    public static function get(int $id): ?array
    {
        $b = self::db()->fetch('SELECT b.*, c.full_name AS customer_name, cp.name AS campaign_name FROM qr_code_bulk_batches b
            LEFT JOIN customers c ON c.id = b.customer_id LEFT JOIN qr_code_campaigns cp ON cp.id = b.campaign_id WHERE b.id = ?', [$id]);
        if (!$b) {
            return null;
        }
        $b['columns'] = json_decode((string) $b['columns_json'], true) ?: [];
        $b['mapping'] = json_decode((string) $b['mapping_json'], true) ?: [];
        $b['design'] = QrDesign::normalize(json_decode((string) $b['design_json'], true) ?: []);
        return $b;
    }

    public static function find(int $id): array
    {
        $b = self::get($id);
        if (!$b) {
            throw new \DomainException(t('qr.err.not_found'));
        }
        return $b;
    }

    // ------------------------------------------------------------------ import

    /** Lecture d'une source → [headers, rows (tableaux associatifs)]. */
    public static function read(string $source, array $in, ?array $file): array
    {
        switch ($source) {
            case 'csv':
            case 'xlsx':
                if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (!is_uploaded_file((string) $file['tmp_name']) && !defined('HOC_TESTING'))) {
                    throw new \DomainException(t('qr.err.upload'));
                }
                $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['csv', 'txt', 'xlsx'], true) || (int) $file['size'] > self::MAX_UPLOAD || (int) $file['size'] <= 0) {
                    throw new \DomainException(t('qr.err.import_type'));
                }
                $head = (string) file_get_contents((string) $file['tmp_name'], false, null, 0, 4);
                if (($ext === 'xlsx') !== ($head === "PK\x03\x04")) {
                    throw new \DomainException(t('qr.err.import_type'));
                }
                $t = TableReader::read((string) $file['tmp_name'], $ext === 'xlsx' ? 'xlsx' : 'csv');
                return self::assoc($t['headers'], $t['rows']);
            case 'manual':
                $text = trim((string) ($in['text'] ?? ''));
                if ($text === '') {
                    throw new QrValidationException(['text' => 'required']);
                }
                $f = tempnam(sys_get_temp_dir(), 'qrbulk');
                file_put_contents($f, $text);
                try {
                    $t = TableReader::read($f, 'csv');
                } finally {
                    @unlink($f);
                }
                return self::assoc($t['headers'], $t['rows']);
            case 'products':
                $ids = self::ids($in['ids'] ?? '');
                $sql = 'SELECT id AS product_id, code, name, selling_price AS price, description FROM products WHERE deleted_at IS NULL AND is_active = 1';
                $rows = $ids ? self::db()->fetchAll($sql . ' AND id IN (' . implode(',', $ids) . ') ORDER BY name') : self::db()->fetchAll($sql . ' ORDER BY name LIMIT 2000');
                return [['product_id', 'code', 'name', 'price', 'description'], array_map(static fn($r) => array_map(static fn($v) => (string) $v, $r), $rows)];
            case 'customers':
                $ids = self::ids($in['ids'] ?? '');
                $sql = 'SELECT id AS customer_id, code, full_name AS name, company_name, phone, email, address, city FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0';
                $rows = $ids ? self::db()->fetchAll($sql . ' AND id IN (' . implode(',', $ids) . ') ORDER BY name') : self::db()->fetchAll($sql . ' ORDER BY name LIMIT 2000');
                return [['customer_id', 'code', 'name', 'company_name', 'phone', 'email', 'address', 'city'], array_map(static fn($r) => array_map(static fn($v) => (string) $v, $r), $rows)];
            case 'orders':
                $ids = self::ids($in['ids'] ?? '');
                $sql = "SELECT so.id AS sales_order_id, so.number, c.full_name AS customer, so.total, so.order_date, po.tracking_token
                    FROM sales_orders so JOIN customers c ON c.id = so.customer_id LEFT JOIN production_orders po ON po.sales_order_id = so.id AND po.deleted_at IS NULL
                    WHERE so.deleted_at IS NULL AND so.status <> 'cancelled'";
                $rows = $ids ? self::db()->fetchAll($sql . ' AND so.id IN (' . implode(',', $ids) . ') ORDER BY so.id DESC') : self::db()->fetchAll($sql . ' ORDER BY so.id DESC LIMIT 500');
                $out = [];
                foreach ($rows as $r) {
                    $out[] = ['sales_order_id' => (string) $r['sales_order_id'], 'number' => (string) $r['number'], 'customer' => (string) $r['customer'],
                        'total' => (string) $r['total'], 'order_date' => (string) $r['order_date'],
                        'tracking_url' => $r['tracking_token'] ? \App\Services\TrackingService::url((string) $r['tracking_token']) : ''];
                }
                return [['sales_order_id', 'number', 'customer', 'total', 'order_date', 'tracking_url'], $out];
        }
        throw new \DomainException(t('qr.err.import_type'));
    }

    private static function ids($v): array
    {
        $list = is_array($v) ? $v : preg_split('/[\s,;]+/', (string) $v);
        return array_values(array_unique(array_filter(array_map('intval', $list))));
    }

    private static function assoc(array $headers, array $rows): array
    {
        $h = [];
        foreach ($headers as $i => $name) {
            $name = trim((string) $name) !== '' ? mb_substr(trim((string) $name), 0, 80) : 'col' . ($i + 1);
            while (in_array($name, $h, true)) {
                $name .= '_' . ($i + 1);
            }
            $h[] = $name;
        }
        $out = [];
        foreach ($rows as $r) {
            $row = [];
            foreach ($h as $i => $name) {
                $row[$name] = trim((string) ($r[$i] ?? ''));
            }
            if (implode('', $row) !== '') {
                $out[] = $row;
            }
        }
        return [$h, $out];
    }

    /** Correspondance automatique : colonnes dont le nom ressemble à un champ du type. */
    public static function autoMap(string $type, array $headers): array
    {
        $alias = ['url' => ['url', 'lien', 'link', 'site', 'website', 'tracking_url'], 'phone' => ['phone', 'tel', 'telephone', 'téléphone', 'mobile', 'gsm', 'whatsapp'],
            'first_name' => ['first_name', 'prenom', 'prénom'], 'last_name' => ['last_name', 'nom'], 'org' => ['org', 'company', 'company_name', 'societe', 'société', 'entreprise'],
            'email' => ['email', 'e-mail', 'mail'], 'name' => ['name', 'nom', 'produit', 'designation', 'désignation'], 'sku' => ['sku', 'code', 'ref', 'référence', 'reference'],
            'price' => ['price', 'prix', 'tarif'], 'text' => ['text', 'texte', 'contenu', 'number', 'numero', 'numéro'], 'product_id' => ['product_id'],
            'address' => ['address', 'adresse'], 'city' => ['city', 'ville'], 'description' => ['description'], 'ssid' => ['ssid', 'reseau', 'réseau'], 'password' => ['password', 'mot_de_passe'],
            'message' => ['message'], 'lat' => ['lat', 'latitude'], 'lng' => ['lng', 'lon', 'longitude'], 'query' => ['query', 'adresse', 'address'], 'title' => ['title', 'titre'],
            'handle' => ['handle', 'compte', 'username'], 'to' => ['to', 'email', 'mail'], 'subject' => ['subject', 'objet']];
        $norm = static fn(string $s): string => strtolower(trim($s));
        $map = [];
        foreach (QrPayload::TYPES[$type]['fields'] ?? [] as $f) {
            foreach ($headers as $h) {
                if (in_array($norm($h), $alias[$f] ?? [$f], true) && !in_array($h, $map, true)) {
                    $map[$f] = $h;
                    break;
                }
            }
        }
        if ($type === 'vcard' && !isset($map['last_name']) && !isset($map['first_name']) && in_array('name', $headers, true)) {
            $map['last_name'] = 'name';
        }
        return $map;
    }

    public static function create(array $in, ?array $file): int
    {
        $source = in_array($in['source'] ?? '', self::SOURCES, true) ? $in['source'] : 'csv';
        $type = isset(QrPayload::TYPES[$in['qr_type'] ?? '']) ? $in['qr_type'] : 'url';
        $mode = ($in['mode'] ?? '') === 'dynamic' ? 'dynamic' : 'static';
        if ($mode === 'dynamic' && !QrPayload::isWebType($type, ['url' => 'x'])) {
            throw new QrValidationException(['mode' => 'dynamic_type']);
        }
        [$headers, $rows] = self::read($source, $in, $file);
        if (!$rows) {
            throw new QrValidationException(['_' => 'import_empty']);
        }
        $max = (int) QrSettings::num('max_bulk_rows');
        if (count($rows) > $max) {
            throw new \DomainException(t('qr.err.import_too_many', ['max' => $max]));
        }
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150) ?: t('qr.bulk.default_name', ['d' => date('d/m/Y H:i')]);
        $design = QrDesign::normalize(is_array($in['design'] ?? null) ? $in['design'] : ['ecc' => QrSettings::get('default_ecc'), 'size_mm' => QrSettings::num('default_size_mm')]);
        $cid = (int) ($in['customer_id'] ?? 0) ?: null;
        $camp = (int) ($in['campaign_id'] ?? 0) ?: null;
        $id = (int) self::db()->transaction(static function (Database $db) use ($name, $source, $type, $mode, $headers, $rows, $design, $cid, $camp) {
            $id = $db->insert('qr_code_bulk_batches', ['number' => DocumentNumber::next('qr_bulk'), 'name' => $name, 'source' => $source, 'qr_type' => $type, 'mode' => $mode,
                'columns_json' => json_encode($headers, JSON_UNESCAPED_UNICODE), 'mapping_json' => json_encode(self::autoMap($type, $headers), JSON_UNESCAPED_UNICODE),
                'design_json' => json_encode($design, JSON_UNESCAPED_UNICODE), 'name_column' => in_array('name', $headers, true) ? 'name' : ($headers[0] ?? null),
                'customer_id' => $cid, 'campaign_id' => $camp, 'total_rows' => count($rows), 'created_by' => Auth::id()]);
            $pdo = $db->pdo();
            $st = $pdo->prepare('INSERT INTO qr_code_bulk_records (batch_id, row_no, data_json) VALUES (?, ?, ?)');
            foreach ($rows as $i => $r) {
                $st->execute([$id, $i + 1, json_encode($r, JSON_UNESCAPED_UNICODE)]);
            }
            return $id;
        });
        QrLog::log('bulk_import', 'Lot importé (' . $source . ', ' . count($rows) . ' lignes)', null, null, $id);
        self::validate($id);
        return $id;
    }

    public static function saveMapping(int $id, array $mapping, ?string $nameColumn, array $design, ?int $logoId): void
    {
        $b = self::find($id);
        if (in_array($b['status'], ['generating', 'generated'], true)) {
            throw new \DomainException(t('qr.err.batch_locked'));
        }
        $clean = [];
        foreach (QrPayload::TYPES[$b['qr_type']]['fields'] as $f) {
            $col = (string) ($mapping[$f] ?? '');
            if ($col !== '' && (in_array($col, $b['columns'], true) || str_starts_with($col, '='))) {
                $clean[$f] = mb_substr($col, 0, 500);
            }
        }
        $design = QrDesign::normalize($design);
        $design['logo']['asset_id'] = $logoId && QrAssets::get($logoId) ? $logoId : 0;
        self::db()->update('qr_code_bulk_batches', ['mapping_json' => json_encode($clean, JSON_UNESCAPED_UNICODE), 'design_json' => json_encode($design, JSON_UNESCAPED_UNICODE),
            'name_column' => in_array($nameColumn, $b['columns'], true) ? $nameColumn : null], 'id = :id', ['id' => $id]);
        self::validate($id);
    }

    /** Données QR d'une ligne selon la correspondance (une valeur « =texte » est une constante). */
    public static function rowData(array $b, array $row): array
    {
        $d = [];
        foreach ($b['mapping'] as $f => $col) {
            $d[$f] = str_starts_with((string) $col, '=') ? substr((string) $col, 1) : (string) ($row[$col] ?? '');
        }
        return $d;
    }

    /** Valide toutes les lignes non générées ; doublons dans le lot et avec les QR statiques existants. */
    public static function validate(int $id): array
    {
        $b = self::find($id);
        $db = self::db();
        $seen = [];
        $counts = ['valid' => 0, 'invalid' => 0, 'duplicate' => 0];
        foreach ($db->fetchAll("SELECT id, row_no, data_json FROM qr_code_bulk_records WHERE batch_id = ? AND status NOT IN ('generated') ORDER BY row_no", [$id]) as $rec) {
            $row = json_decode((string) $rec['data_json'], true) ?: [];
            $data = self::rowData($b, $row);
            $r = QrPayload::build($b['qr_type'], $data, QrCodes::context($b['qr_type'], $data));
            $errors = $r['errors'];
            if ($b['mode'] === 'dynamic' && !$errors && QrCodes::blocked($r['payload'])) {
                $errors['url'] = 'blocked_domain';
            }
            if (!$errors && $b['mode'] === 'static' && !QrEngine::matrix($r['payload'], $b['design']['ecc'])) {
                $errors['_'] = 'capacity';
            }
            $hash = $r['payload'] !== '' ? hash('sha256', $r['payload']) : null;
            $status = $errors ? 'invalid' : 'valid';
            if ($status === 'valid') {
                if (isset($seen[$hash])) {
                    $status = 'duplicate';
                    $errors = ['_' => 'duplicate_row', 'row' => $seen[$hash]];
                } elseif ($b['mode'] === 'static' && ($ex = $db->fetchColumn("SELECT number FROM qr_codes WHERE payload = ? AND mode = 'static' AND status <> 'archived' LIMIT 1", [$r['payload']]))) {
                    $status = 'duplicate';
                    $errors = ['_' => 'duplicate_existing', 'number' => $ex];
                } else {
                    $seen[$hash] = (int) $rec['row_no'];
                }
            }
            $counts[$status]++;
            $label = $b['name_column'] ? mb_substr((string) ($row[$b['name_column']] ?? ''), 0, 150) : '';
            $db->update('qr_code_bulk_records', ['label' => $label ?: null, 'payload' => $r['payload'], 'payload_hash' => $hash, 'status' => $status,
                'errors_json' => $errors ? json_encode($errors, JSON_UNESCAPED_UNICODE) : null], 'id = :id', ['id' => $rec['id']]);
        }
        $db->update('qr_code_bulk_batches', ['valid_rows' => $counts['valid'], 'invalid_rows' => $counts['invalid'], 'duplicate_rows' => $counts['duplicate'],
            'status' => in_array($b['status'], ['generating', 'generated'], true) ? $b['status'] : 'validated'], 'id = :id', ['id' => $id]);
        return $counts;
    }

    public static function records(int $id, string $status = '', int $limit = 200, int $offset = 0): array
    {
        $p = [$id];
        $w = 'r.batch_id = ?';
        if ($status !== '') {
            $w .= ' AND r.status = ?';
            $p[] = $status;
        }
        return self::db()->fetchAll('SELECT r.*, q.number AS qr_number, q.verify_status FROM qr_code_bulk_records r LEFT JOIN qr_codes q ON q.id = r.qr_id
            WHERE ' . $w . ' ORDER BY r.row_no LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset, $p);
    }

    /**
     * Génère jusqu'à $limit QR (chaque QR passe un test de lecture réel). À rappeler tant que remaining > 0.
     */
    public static function generate(int $id, int $limit = 25): array
    {
        $b = self::find($id);
        $db = self::db();
        if ($b['status'] === 'draft') {
            self::validate($id);
        }
        $db->update('qr_code_bulk_batches', ['status' => 'generating'], 'id = :id', ['id' => $id]);
        @set_time_limit(120);
        $done = 0;
        foreach ($db->fetchAll("SELECT * FROM qr_code_bulk_records WHERE batch_id = ? AND status = 'valid' AND qr_id IS NULL ORDER BY row_no LIMIT " . max(1, min(200, $limit)), [$id]) as $rec) {
            $row = json_decode((string) $rec['data_json'], true) ?: [];
            $data = self::rowData($b, $row);
            $in = ['name' => $rec['label'] ?: ($b['name'] . ' #' . $rec['row_no']), 'qr_type' => $b['qr_type'], 'mode' => $b['mode'], 'data' => $data, 'design' => $b['design'],
                'logo_asset_id' => $b['design']['logo']['asset_id'] ?: null, 'customer_id' => $b['customer_id'], 'campaign_id' => $b['campaign_id']];
            if (isset($row['product_id']) && (int) $row['product_id'] > 0) {
                $in['product_id'] = (int) $row['product_id'];
            }
            if (isset($row['customer_id']) && (int) $row['customer_id'] > 0 && !$b['customer_id']) {
                $in['customer_id'] = (int) $row['customer_id'];
            }
            if (isset($row['sales_order_id']) && (int) $row['sales_order_id'] > 0) {
                $in['sales_order_id'] = (int) $row['sales_order_id'];
                $in['customer_id'] = (int) $db->fetchColumn('SELECT customer_id FROM sales_orders WHERE id = ?', [(int) $row['sales_order_id']]) ?: null;
            }
            try {
                $qid = QrCodes::save(null, $in, true);
                $db->update('qr_codes', ['bulk_batch_id' => $id], 'id = :id', ['id' => $qid]);
                $q = QrCodes::find($qid);
                $db->update('qr_code_bulk_records', ['status' => 'generated', 'qr_id' => $qid, 'verified' => $q['ready'] ? 1 : 0], 'id = :id', ['id' => $rec['id']]);
            } catch (\Throwable $e) {
                $db->update('qr_code_bulk_records', ['status' => 'failed', 'errors_json' => json_encode(['_' => 'generation', 'message' => mb_substr($e->getMessage(), 0, 300)], JSON_UNESCAPED_UNICODE)],
                    'id = :id', ['id' => $rec['id']]);
            }
            $done++;
        }
        $remaining = (int) $db->fetchColumn("SELECT COUNT(*) FROM qr_code_bulk_records WHERE batch_id = ? AND status = 'valid' AND qr_id IS NULL", [$id]);
        $gen = (int) $db->fetchColumn("SELECT COUNT(*) FROM qr_code_bulk_records WHERE batch_id = ? AND status = 'generated'", [$id]);
        $ver = (int) $db->fetchColumn("SELECT COUNT(*) FROM qr_code_bulk_records WHERE batch_id = ? AND status = 'generated' AND verified = 1", [$id]);
        $db->update('qr_code_bulk_batches', ['generated_rows' => $gen, 'verified_rows' => $ver, 'status' => $remaining ? 'generating' : 'generated'], 'id = :id', ['id' => $id]);
        if (!$remaining) {
            QrLog::log('bulk_generate', 'Lot généré : ' . $gen . ' QR, ' . $ver . ' validés par test de lecture', null, null, $id);
        }
        return ['done' => $done, 'remaining' => $remaining, 'generated' => $gen, 'verified' => $ver];
    }

    /** Rapport CSV (une ligne par enregistrement). */
    public static function reportRows(int $id): array
    {
        $rows = [];
        foreach (self::db()->fetchAll('SELECT r.row_no, r.label, r.status, r.payload, r.errors_json, r.verified, q.number, q.short_code, q.destination
            FROM qr_code_bulk_records r LEFT JOIN qr_codes q ON q.id = r.qr_id WHERE r.batch_id = ? ORDER BY r.row_no', [$id]) as $r) {
            $err = json_decode((string) $r['errors_json'], true) ?: [];
            $msgs = [];
            foreach ($err as $f => $c) {
                if (in_array($f, ['row', 'number', 'message'], true)) {
                    continue;
                }
                $msgs[] = ($f !== '_' ? $f . ': ' : '') . t('qr.err.' . $c, ['row' => $err['row'] ?? '', 'n' => $err['number'] ?? '']);
            }
            if (isset($err['message'])) {
                $msgs[] = $err['message'];
            }
            $rows[] = [$r['row_no'], (string) $r['label'], t('qr.bulk.st.' . $r['status']), (string) $r['number'], $r['short_code'] ? QrSettings::redirectUrl((string) $r['short_code']) : '',
                (string) ($r['destination'] ?? ''), (string) $r['payload'], $r['status'] === 'generated' ? ((int) $r['verified'] ? 'OK' : 'ÉCHEC') : '', implode(' | ', $msgs)];
        }
        return $rows;
    }

    public const REPORT_HEADERS = ['Ligne', 'Libellé', 'Statut', 'N° QR', 'Adresse dynamique', 'Destination', 'Contenu encodé', 'Test de lecture', 'Erreurs'];

    /**
     * ZIP : un fichier par QR généré (SVG et/ou PNG), la planche PDF facultative et le rapport CSV.
     * @return string chemin du fichier ZIP temporaire (à supprimer par l'appelant)
     */
    public static function zip(int $id, array $formats, int $dpi = 300, ?array $sheet = null): string
    {
        $b = self::find($id);
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Extension PHP zip absente : export ZIP impossible.');
        }
        @set_time_limit(300);
        $path = tempnam(sys_get_temp_dir(), 'qrzip');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $ids = [];
        foreach (self::db()->fetchAll("SELECT row_no, qr_id FROM qr_code_bulk_records WHERE batch_id = ? AND status = 'generated' AND qr_id IS NOT NULL ORDER BY row_no", [$id]) as $r) {
            $q = QrCodes::get((int) $r['qr_id']);
            if (!$q) {
                continue;
            }
            $ids[] = (int) $q['id'];
            $prefix = sprintf('%05d', $r['row_no']) . '-' . $q['number'] . '-' . QrCodes::slug($q['name']);
            foreach (array_intersect($formats, ['svg', 'png', 'pdf']) as $fmt) {
                $x = QrCodes::export($q, $fmt, ['dpi' => $dpi]);
                $zip->addFromString($fmt . '/' . $prefix . '.' . $fmt, $x['content']);
            }
        }
        if ($sheet && $ids) {
            $zip->addFromString('planche-' . $b['number'] . '.pdf', QrSheet::render(array_map(static fn($i) => ['qr_id' => $i, 'copies' => 1], $ids), $sheet)['pdf']);
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, self::REPORT_HEADERS, ';');
        foreach (self::reportRows($id) as $row) {
            fputcsv($fh, $row, ';');
        }
        rewind($fh);
        $zip->addFromString('rapport-' . $b['number'] . '.csv', (string) stream_get_contents($fh));
        fclose($fh);
        $zip->close();
        QrLog::log('bulk_export', 'Export ZIP (' . implode(', ', $formats) . ($sheet ? ', planche' : '') . ')', null, null, $id);
        return $path;
    }
}
