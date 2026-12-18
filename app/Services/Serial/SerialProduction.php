<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\BonDesigner\BonCompany;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Lots de production numérotée.
 *
 * Étapes reprenables (chaque étape s'arrête à la fin d'un morceau et enregistre sa progression ; une coupure
 * reprend au dernier morceau validé, sans doublon) :
 *   1. records  : création des enregistrements par paquets de 500 (numéro, jeton, données, QR, codes-barres)
 *   2. render   : PDF de production par fichiers de N feuilles (ou fichiers individuels zippés)
 *   3. validate : contrôle du PDF et de la correspondance numéro → emplacement avant la production
 * Les numéros sont réservés à la création du lot (plage verrouillée), jamais réattribués : un lot annulé
 * garde la trace de ses numéros inutilisés. Le modèle est figé dans le lot : une régénération est identique.
 */
final class SerialProduction
{
    public const CHUNK = 500;
    public const PHASE_WEIGHT = ['records' => 0.4, 'render' => 0.55, 'validate' => 0.05];
    public const CUTS = ['straight', 'kiss', 'die', 'none'];
    public const LAMINATION = ['none', 'gloss', 'matte', 'soft'];
    private const K = 72 / 25.4;

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function dir(int $id): string
    {
        $root = BASE_PATH . '/storage/serial' . (defined('HOC_TESTING') ? '/tests' : '');
        if (!is_dir($root)) {
            @mkdir($root, 0775, true);
        }
        if (!is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($root . '/index.html', '');
        }
        $d = $root . '/batches/' . $id;
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
        return $d;
    }

    public static function verifyUrl(string $token): string
    {
        $base = trim((string) Settings::get('serial_verify_base_url', ''));
        if ($base !== '' && preg_match('#^https?://#i', $base)) {
            return rtrim($base, '/') . '/' . $token;
        }
        return url('v/' . $token);
    }

    /** Papiers : ceux de l'imposition (prix, stock) + formats courants. */
    public static function papers(): array
    {
        $out = [];
        foreach (self::db()->fetchAll('SELECT id, name, sheet_w_mm, sheet_h_mm, is_default FROM imposition_papers WHERE is_active = 1 ORDER BY is_default DESC, name') as $p) {
            $out[] = ['id' => (int) $p['id'], 'name' => $p['name'], 'w' => (float) $p['sheet_w_mm'], 'h' => (float) $p['sheet_h_mm'], 'default' => (bool) $p['is_default']];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Options

    /**
     * Options de production normalisées, disposition calculée (ou positions manuelles vérifiées).
     */
    public static function options(array $in, array $tpl): array
    {
        $kind = ($in['paper_kind'] ?? 'sheet') === 'roll' ? 'roll' : 'sheet';
        $paper = null;
        if ($kind === 'sheet' && (int) ($in['paper_id'] ?? 0) > 0) {
            foreach (self::papers() as $p) {
                if ($p['id'] === (int) $in['paper_id']) {
                    $paper = ['id' => $p['id'], 'name' => $p['name'], 'w' => $p['w'], 'h' => $p['h'], 'kind' => 'sheet'];
                }
            }
        }
        if (!$paper) {
            $w = (float) ($in['paper_w'] ?? 0);
            $h = (float) ($in['paper_h'] ?? 0);
            if ($kind === 'roll') {
                $h = $h > 0 ? $h : 1000;
            }
            if ($w < 20 || $h < 20 || $w > 3200 || $h > 5000) {
                if ($kind === 'sheet' && !$w && !$h) {
                    $def = self::papers()[0] ?? ['id' => null, 'name' => 'SRA3', 'w' => 320, 'h' => 450];
                    $paper = ['id' => $def['id'], 'name' => $def['name'], 'w' => $def['w'], 'h' => $def['h'], 'kind' => 'sheet'];
                } else {
                    throw new \DomainException('Format de feuille / rouleau invalide (20 à 3 200 mm de large, 5 000 mm de long au maximum).');
                }
            } else {
                $paper = ['id' => null, 'name' => $kind === 'roll' ? sprintf('Rouleau %s mm (pages de %s mm)', +$w, +$h) : sprintf('Personnalisé %s × %s mm', +$w, +$h), 'w' => $w, 'h' => $h, 'kind' => $kind];
            }
        }
        $num = static fn($v, $def, $min, $max) => is_numeric($v) ? max($min, min($max, (float) $v)) : $def;
        $o = [
            'paper' => $paper,
            'margin_top' => $num($in['margin_top'] ?? null, 8, 0, 100), 'margin_right' => $num($in['margin_right'] ?? null, 8, 0, 100),
            'margin_bottom' => $num($in['margin_bottom'] ?? null, 8, 0, 100), 'margin_left' => $num($in['margin_left'] ?? null, 8, 0, 100),
            'gutter_x' => $num($in['gutter_x'] ?? null, 4, 0, 100), 'gutter_y' => $num($in['gutter_y'] ?? ($in['gutter_x'] ?? null), 4, 0, 100),
            'rotation' => in_array($in['rotation'] ?? '', ['auto', 'none', 'force'], true) ? $in['rotation'] : 'auto',
            'rows' => max(0, min(200, (int) ($in['rows'] ?? 0))), 'cols' => max(0, min(200, (int) ($in['cols'] ?? 0))),
            'order' => in_array($in['order'] ?? '', SheetLayout::ORDERS, true) ? $in['order'] : 'rows',
            'duplex' => $tpl['settings']['double'] ? (in_array($in['duplex'] ?? '', ['long', 'short'], true) ? $in['duplex'] : 'long') : 'none',
            'fin' => [
                'cut' => in_array($in['cut'] ?? '', self::CUTS, true) ? $in['cut'] : 'straight',
                'corner_radius' => $num($in['corner_radius'] ?? null, (float) $tpl['settings']['radius'], 0, 30),
                'cut_offset' => $num($in['cut_offset'] ?? null, 0, -5, 10),
                'perforation' => !isset($in['perforation']) || !empty($in['perforation']),
                'fold' => in_array($in['fold'] ?? '', ['none', 'h', 'v'], true) ? $in['fold'] : 'none',
                'lamination' => in_array($in['lamination'] ?? '', self::LAMINATION, true) ? $in['lamination'] : 'none',
                'cut_color' => preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,30}$/', (string) ($in['cut_color'] ?? '')) ? (string) $in['cut_color'] : '',
                'cut_stroke' => $num($in['cut_stroke'] ?? null, 0.25, 0.1, 3),
            ],
            'marks' => !isset($in['marks']) || !empty($in['marks']),
            'reg' => !empty($in['reg']),
            'slug' => !isset($in['slug']) || !empty($in['slug']),
            'export' => ($in['export'] ?? 'sheets') === 'individual' ? 'individual' : 'sheets',
            'sheets_per_file' => max(1, min(500, (int) ($in['sheets_per_file'] ?? Settings::get('serial_sheets_per_file', 50)))),
            'cutlines' => !isset($in['cutlines']) || !empty($in['cutlines']),
        ];
        $base = ['sheet_w' => $paper['w'], 'sheet_h' => $paper['h'], 'item_w' => $tpl['w'], 'item_h' => $tpl['h'], 'bleed' => $tpl['settings']['bleed']] + $o;
        $manual = $in['manual_slots'] ?? null;
        if (is_string($manual) && $manual !== '') {
            $manual = json_decode($manual, true);
        }
        if (is_array($manual) && $manual) {
            $slots = SheetLayout::validateManual($base, $manual);
            $o['layout'] = SheetLayout::summarize($base, $slots, 'manual', 0, 0);
            $o['manual'] = true;
        } else {
            $o['layout'] = SheetLayout::compute($base);
            $o['manual'] = false;
        }
        $o['layout']['slots'] = SheetLayout::sortSlots($o['layout']['slots'], $o['order'] === 'columns' ? 'columns' : 'rows');
        return $o;
    }

    // ------------------------------------------------------------------ Création

    /**
     * Crée un lot : modèle figé, plage de numéros réservée sous verrou, options calculées.
     * $in : name, template_id, series_id, quantity, start (facultatif), source (none|import), import_id, mapping[], customer_id + options
     */
    public static function create(array $in): int
    {
        $tpl = SerialTemplates::load((int) ($in['template_id'] ?? 0)) ?? throw new \DomainException('Choisissez un modèle.');
        $errors = array_filter(SerialTemplates::check($tpl), static fn($i) => $i['level'] === 'error');
        if ($errors) {
            throw new \DomainException('Le modèle contient des erreurs : ' . implode(' ', array_map(static fn($e) => $e['message'], array_slice($errors, 0, 3))));
        }
        $series = SerialSeries::find((int) ($in['series_id'] ?? 0)) ?? throw new \DomainException('Choisissez une série de numérotation.');
        $source = ($in['source'] ?? 'none') === 'import' ? 'import' : 'none';
        $mapping = [];
        $import = null;
        if ($source === 'import') {
            $import = SerialData::find((int) ($in['import_id'] ?? 0)) ?? throw new \DomainException('Choisissez les données variables (import).');
            $mapping = is_array($in['mapping'] ?? null) ? $in['mapping'] : $import['mapping'];
            $clean = [];
            foreach ($mapping as $k => $col) {
                if (isset($tpl['fields'][$k]) && $col !== '' && $col !== null && (int) $col >= 0 && (int) $col < count($import['headers'])) {
                    $clean[$k] = (int) $col;
                }
            }
            $mapping = $clean;
            $missing = SerialData::missingRequired((int) $import['id'], $tpl['fields'], $mapping);
            if ($missing) {
                throw new \DomainException('Données incomplètes : ' . implode(' ', array_slice($missing, 0, 5)));
            }
            $qty = (int) $import['row_count'];
            SerialData::saveMapping((int) $import['id'], $mapping, (int) $tpl['id']);
        } else {
            $qty = (int) ($in['quantity'] ?? 0);
            if (!empty($in['end']) && !empty($in['start'])) {
                $step = max(1, (int) $series['step']);
                $qty = intdiv((int) $in['end'] - (int) $in['start'], $step) + 1;
            }
        }
        $max = (int) Settings::get('serial_max_quantity', 100000);
        if ($qty < 1 || $qty > $max) {
            throw new \DomainException('Quantité invalide : entre 1 et ' . number_format($max, 0, ',', ' ') . ' par lot.');
        }
        $opt = self::options($in, $tpl);
        if ($opt['export'] === 'individual' && $qty > (int) Settings::get('serial_individual_max', 2000)) {
            throw new \DomainException('Fichiers individuels : ' . Settings::get('serial_individual_max', 2000) . ' copies au maximum ; utilisez les feuilles de production.');
        }
        $opt['mapping'] = $mapping;
        $start = isset($in['start']) && $in['start'] !== '' && $in['start'] !== null ? (int) $in['start'] : null;
        $perSheet = (int) $opt['layout']['per_sheet'];
        $sheets = SheetLayout::sheetsNeeded($qty, $perSheet);
        $spf = self::sheetsPerFile($opt, $perSheet);
        $parts = $opt['export'] === 'individual' ? (int) ceil($qty / 100) : (int) ceil($sheets / $spf);
        $name = trim((string) ($in['name'] ?? '')) ?: $tpl['name'] . ' — ' . $qty . ' ex.';

        return self::db()->transaction(function (Database $db) use ($tpl, $series, $source, $import, $qty, $opt, $start, $perSheet, $sheets, $parts, $name, $in): int {
            $number = DocumentNumber::next('serial_batch');
            $snapshot = $tpl;
            unset($snapshot['updated_at']);
            $id = (int) $db->insert('serial_production_batches', [
                'number' => $number, 'name' => mb_substr($name, 0, 150), 'product_id' => $tpl['product_id'], 'template_id' => $tpl['id'], 'template_version' => $tpl['version'],
                'template_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE), 'series_id' => (int) $series['id'], 'quantity' => $qty,
                'data_source' => $source === 'import' ? 'import' : 'none', 'import_id' => $import ? (int) $import['id'] : null,
                'customer_id' => (int) ($in['customer_id'] ?? 0) ?: null, 'options' => json_encode($opt, JSON_UNESCAPED_UNICODE),
                'status' => 'queued', 'phase' => 'records', 'parts_total' => $parts, 'sheets' => $opt['export'] === 'individual' ? 0 : $sheets, 'per_sheet' => $perSheet,
                'pages' => $opt['export'] === 'individual' ? $qty * ($tpl['settings']['double'] ? 2 : 1) : $sheets * ($opt['duplex'] !== 'none' ? 2 : 1),
                'created_by' => Auth::id(),
            ]);
            SerialSeries::allocate($db, (int) $series['id'], $qty, $start, $id, 'Lot ' . $number);
            return $id;
        });
    }

    private static function sheetsPerFile(array $opt, int $perSheet): int
    {
        // Un fichier reste raisonnable (≈ 1 000 copies) pour un hébergement mutualisé
        return max(1, min((int) $opt['sheets_per_file'], (int) floor(1000 / max(1, $perSheet)) ?: 1));
    }

    public static function find(int $id): ?array
    {
        $b = self::db()->fetch('SELECT b.*, s.name AS series_name, t.name AS template_name, p.name AS product_name, c.full_name AS customer_name, u.full_name AS created_by_name,
                a.id AS allocation_id, a.first_number, a.last_number, a.step AS alloc_step, a.void_count, a.status AS allocation_status
            FROM serial_production_batches b JOIN serial_numbering_series s ON s.id = b.series_id
            LEFT JOIN serial_templates t ON t.id = b.template_id LEFT JOIN serial_products p ON p.id = b.product_id
            LEFT JOIN customers c ON c.id = b.customer_id LEFT JOIN users u ON u.id = b.created_by
            LEFT JOIN serial_number_allocations a ON a.batch_id = b.id
            WHERE b.id = ?', [$id]);
        if (!$b) {
            return null;
        }
        $b['options'] = json_decode((string) $b['options'], true) ?: [];
        $b['files'] = json_decode((string) $b['files'], true) ?: [];
        $b['validation'] = json_decode((string) $b['validation'], true) ?: null;
        $b['tpl'] = json_decode((string) $b['template_snapshot'], true) ?: [];
        unset($b['template_snapshot']);
        return $b;
    }

    public static function progress(array $b): int
    {
        if ($b['status'] === 'completed') {
            return 100;
        }
        $q = max(1, (int) $b['quantity']);
        $p = match ($b['phase']) {
            'records' => self::PHASE_WEIGHT['records'] * min(1, (int) $b['records_done'] / $q),
            'render' => self::PHASE_WEIGHT['records'] + self::PHASE_WEIGHT['render'] * ((int) $b['parts_done'] / max(1, (int) $b['parts_total'])),
            'validate' => self::PHASE_WEIGHT['records'] + self::PHASE_WEIGHT['render'],
            default => 1,
        };
        return (int) floor($p * 100);
    }

    public static function snapshot(int $id): array
    {
        $b = self::db()->fetch('SELECT id, number, status, phase, quantity, records_done, parts_done, parts_total, sheets, pages, validated, last_error, updated_at FROM serial_production_batches WHERE id = ?', [$id]);
        if (!$b) {
            return ['success' => false];
        }
        return ['success' => true, 'id' => (int) $b['id'], 'status' => $b['status'], 'phase' => $b['phase'], 'records_done' => (int) $b['records_done'],
            'quantity' => (int) $b['quantity'], 'parts_done' => (int) $b['parts_done'], 'parts_total' => (int) $b['parts_total'], 'progress' => self::progress($b),
            'validated' => (bool) $b['validated'], 'error' => $b['last_error'], 'sheets' => (int) $b['sheets'], 'pages' => (int) $b['pages']];
    }

    // ------------------------------------------------------------------ Traitement

    /** Avance le lot pendant au plus $seconds (verrou nommé : un seul traitement à la fois par lot). */
    public static function tick(int $id, float $seconds = 4.0): array
    {
        $db = self::db();
        $lock = 'hoc_serial_' . $id;
        if ((int) $db->fetchColumn('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return self::snapshot($id);
        }
        $deadline = microtime(true) + max(0.5, $seconds);
        try {
            @set_time_limit((int) ceil($seconds) + 60);
            while (microtime(true) < $deadline) {
                $b = self::find($id);
                if (!$b || !in_array($b['status'], ['queued', 'running'], true)) {
                    break;
                }
                if ($b['status'] === 'queued') {
                    $db->query("UPDATE serial_production_batches SET status = 'running', started_at = COALESCE(started_at, NOW()), last_error = NULL WHERE id = ? AND status = 'queued'", [$id]);
                }
                try {
                    $more = match ($b['phase']) {
                        'records' => self::stepRecords($b),
                        'render' => self::stepRender($b),
                        'validate' => self::stepValidate($b),
                        default => false,
                    };
                } catch (\DomainException $e) {
                    $db->query("UPDATE serial_production_batches SET status = 'failed', last_error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $id]);
                    break;
                } catch (\Throwable $e) {
                    \App\Core\Logger::error('Lot numéroté ' . $id . ' : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
                    $db->query("UPDATE serial_production_batches SET status = 'failed', last_error = ? WHERE id = ?", ['Erreur technique : ' . mb_substr($e->getMessage(), 0, 400), $id]);
                    break;
                }
                if (!$more) {
                    break;
                }
            }
        } finally {
            $db->fetchColumn('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        return self::snapshot($id);
    }

    /** Tâche planifiée : avance les lots en attente même sans navigateur ouvert. */
    public static function processQueued(float $seconds = 20.0): string
    {
        $deadline = microtime(true) + $seconds;
        $done = 0;
        foreach (self::db()->fetchAll("SELECT id FROM serial_production_batches WHERE status IN ('queued','running') ORDER BY id LIMIT 10") as $r) {
            $left = $deadline - microtime(true);
            if ($left < 1) {
                break;
            }
            self::tick((int) $r['id'], $left);
            $done++;
        }
        return $done . ' lot(s) traité(s)';
    }

    private static function context(array $b): array
    {
        return ['company' => BonCompany::profile(), 'batch' => $b['number'], 'batch_name' => $b['name'], 'date' => date('d/m/Y', strtotime((string) $b['created_at'])),
            'total' => (int) $b['quantity'], 'product' => (string) ($b['product_name'] ?? '')];
    }

    /** Crée le paquet suivant d'enregistrements. Retourne true s'il reste du travail. */
    private static function stepRecords(array $b): bool
    {
        $db = self::db();
        $id = (int) $b['id'];
        $qty = (int) $b['quantity'];
        $done = (int) $b['records_done'];
        if ($done >= $qty) {
            $db->query("UPDATE serial_production_batches SET phase = 'render' WHERE id = ?", [$id]);
            $db->query("UPDATE serial_number_allocations SET status = 'used', used_count = quantity WHERE batch_id = ?", [$id]);
            return true;
        }
        $tpl = $b['tpl'];
        $series = SerialSeries::find((int) $b['series_id']);
        $cfg = SerialSeries::config($series);
        $first = (int) $b['first_number'];
        $step = max(1, (int) $b['alloc_step']);
        $to = min($qty, $done + self::CHUNK);
        $rows = [];
        if ($b['data_source'] === 'import' && $b['import_id']) {
            foreach (SerialData::rows((int) $b['import_id'], $done, $to - $done) as $r) {
                $rows[$r['row_no']] = $r;
            }
        }
        $date = new \DateTimeImmutable((string) $b['created_at']);
        $renderer = new SerialRenderer(new PdfWriter('codes'), $tpl, self::context($b));
        $expiryField = (string) ($tpl['settings']['expiry_field'] ?? '');
        $mapping = (array) ($b['options']['mapping'] ?? []);
        $random = $cfg['mode'] === 'random';
        $records = [];
        for ($seq = $done + 1; $seq <= $to; $seq++) {
            $value = $first + ($seq - 1) * $step;
            $row = $rows[$seq] ?? null;
            $data = SerialData::recordData($tpl['fields'], $mapping, $row);
            $token = SerialFormat::token();
            $rec = ['seq' => $seq, 'number' => $value, 'serial' => SerialFormat::format($cfg, $value, $date), 'token' => $token,
                'verify_url' => self::verifyUrl($token), 'data' => $data, 'customer_id' => $row['customer_id'] ?? null, 'product_id' => $row['product_id'] ?? null,
                'expires_on' => $expiryField !== '' ? SerialData::normalizeDate((string) ($data[$expiryField] ?? '')) : null];
            $records[] = $rec;
        }
        $db->transaction(function (Database $db) use ($records, $b, $renderer, $random, $cfg, $date, $to, $id): void {
            $insert = static function (array $batch) use ($db, $b): void {
                $vals = [];
                $prm = [];
                foreach ($batch as $r) {
                    $vals[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                    array_push($prm, $b['id'], $b['series_id'], $r['seq'], $r['number'], $r['serial'], $r['token'],
                        json_encode($r['data'], JSON_UNESCAPED_UNICODE), $r['customer_id'], $r['product_id'], $r['expires_on']);
                }
                $db->query('INSERT INTO serial_generated_records (batch_id, series_id, seq, number_value, serial, token, data, customer_id, product_id, expires_on) VALUES ' . implode(',', $vals), $prm);
            };
            if ($random) {
                // Codes aléatoires : un tirage déjà utilisé est retiré (index unique) puis retenté
                foreach ($records as &$r) {
                    for ($try = 0; ; $try++) {
                        try {
                            $db->query('SAVEPOINT ser_rec');
                            $insert([$r]);
                            $db->query('RELEASE SAVEPOINT ser_rec');
                            break;
                        } catch (\PDOException $e) {
                            $db->query('ROLLBACK TO SAVEPOINT ser_rec');
                            if ($try >= 20 || ($e->errorInfo[1] ?? 0) !== 1062) {
                                throw new \DomainException('Impossible d\'obtenir un code aléatoire unique : allongez le code de la série.');
                            }
                            $r['serial'] = SerialFormat::format($cfg, $r['number'], $date);
                            $r['token'] = SerialFormat::token();
                            $r['verify_url'] = self::verifyUrl($r['token']);
                        }
                    }
                }
                unset($r);
            } else {
                try {
                    $insert($records);
                } catch (\PDOException $e) {
                    if (($e->errorInfo[1] ?? 0) === 1062) {
                        throw new \DomainException('Numéro déjà existant dans la série : production arrêtée pour éviter un doublon (' . mb_substr($e->getMessage(), 0, 120) . ').');
                    }
                    throw $e;
                }
            }
            $ids = [];
            foreach ($db->fetchAll('SELECT id, seq FROM serial_generated_records WHERE batch_id = ? AND seq BETWEEN ? AND ?', [$id, $records[0]['seq'], end($records)['seq']]) as $x) {
                $ids[(int) $x['seq']] = (int) $x['id'];
            }
            $qv = [];
            $qp = [];
            $bv = [];
            $bp = [];
            foreach ($records as $r) {
                $codes = $renderer->codes($r);
                foreach ($codes['qr'] as $key => $q) {
                    $qv[] = '(?, ?, ?, ?, ?, ?)';
                    array_push($qp, $ids[$r['seq']], $key, mb_substr($q['payload'], 0, 1000), sha1($q['payload']), $q['ecc'], $q['modules']);
                }
                foreach ($codes['barcode'] as $key => $c) {
                    $bv[] = '(?, ?, ?, ?)';
                    array_push($bp, $ids[$r['seq']], $key, $c['symbology'], $c['value']);
                }
            }
            foreach (array_chunk($qv, 500, true) as $i => $chunk) {
                $db->query('INSERT INTO serial_qr_codes (record_id, element_key, payload, payload_hash, ecc, modules) VALUES ' . implode(',', $chunk), array_slice($qp, $i * 500 * 6, count($chunk) * 6));
            }
            foreach (array_chunk($bv, 500, true) as $i => $chunk) {
                $db->query('INSERT INTO serial_barcode_records (record_id, element_key, symbology, value) VALUES ' . implode(',', $chunk), array_slice($bp, $i * 500 * 4, count($chunk) * 4));
            }
            $db->query('UPDATE serial_production_batches SET records_done = ? WHERE id = ?', [$to, $id]);
        });
        return true;
    }

    /** Enregistrements par rang (seq) pour un ensemble de rangs. */
    private static function recordsBySeq(int $batchId, array $seqs): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($seqs)), 1000) as $chunk) {
            if (!$chunk) {
                continue;
            }
            $in = implode(',', array_map('intval', $chunk));
            foreach (self::db()->fetchAll("SELECT id, seq, number_value, serial, token, data FROM serial_generated_records WHERE batch_id = ? AND seq IN ($in)", [$batchId]) as $r) {
                $out[(int) $r['seq']] = ['id' => (int) $r['id'], 'seq' => (int) $r['seq'], 'number' => (int) $r['number_value'], 'serial' => $r['serial'], 'token' => $r['token'],
                    'verify_url' => self::verifyUrl($r['token']), 'data' => json_decode((string) $r['data'], true) ?: []];
            }
        }
        return $out;
    }

    public static function partName(int $k, string $ext = 'pdf'): string
    {
        return sprintf('production-%03d.%s', $k, $ext);
    }

    /** Rend le fichier suivant. */
    private static function stepRender(array $b): bool
    {
        $db = self::db();
        $id = (int) $b['id'];
        $k = (int) $b['parts_done'];
        if ($k >= (int) $b['parts_total']) {
            $db->query("UPDATE serial_production_batches SET phase = 'validate' WHERE id = ?", [$id]);
            return true;
        }
        $opt = $b['options'];
        $tpl = $b['tpl'];
        $qty = (int) $b['quantity'];
        $dir = self::dir($id);
        $pdf = new PdfWriter($b['number'] . ' — ' . $b['name']);
        $pdf->producer = 'HO CREATIVE Serial Designer';
        $r = new SerialRenderer($pdf, $tpl, self::context($b));
        $files = $b['files'];

        if ($opt['export'] === 'individual') {
            $from = $k * 100 + 1;
            $to = min($qty, $from + 99);
            $recs = self::recordsBySeq($id, range($from, $to));
            if (!class_exists(\ZipArchive::class)) {
                throw new \DomainException('L\'extension PHP zip est nécessaire pour les fichiers individuels.');
            }
            $zip = new \ZipArchive();
            if ($zip->open($dir . '/individuels.zip', \ZipArchive::CREATE) !== true) {
                throw new \RuntimeException('Archive des fichiers individuels impossible à ouvrir.');
            }
            for ($seq = $from; $seq <= $to; $seq++) {
                $one = new PdfWriter($recs[$seq]['serial']);
                $one->producer = 'HO CREATIVE Serial Designer';
                (new SerialRenderer($one, $tpl, self::context($b)))->addIndividual($recs[$seq], (bool) $tpl['settings']['double'], $opt['fin']);
                $zip->addFromString(sprintf('%06d_%s.pdf', $seq, preg_replace('/[^A-Za-z0-9_-]+/', '_', $recs[$seq]['serial'])), $one->output());
            }
            $zip->close();
            $files['individual'] = 'individuels.zip';
        } else {
            $layout = $opt['layout'];
            $per = (int) $layout['per_sheet'];
            $sheets = (int) $b['sheets'];
            $spf = self::sheetsPerFile($opt, $per);
            $s0 = $k * $spf;
            $s1 = min($sheets, $s0 + $spf);
            $map = [];
            $need = [];
            for ($s = $s0; $s < $s1; $s++) {
                for ($j = 0; $j < $per; $j++) {
                    $i = SheetLayout::recordIndex($opt['order'], $s, $j, $per, $sheets, $qty);
                    $map[$s][$j] = $i === null ? null : $i + 1;
                    if ($i !== null) {
                        $need[] = $i + 1;
                    }
                }
            }
            $recs = self::recordsBySeq($id, $need);
            $wPt = $layout['sheet_w'] * self::K;
            $hPt = $layout['sheet_h'] * self::K;
            $sheetRows = [];
            $slotUpdates = [];
            foreach ($map as $s => $slots) {
                $list = [];
                foreach ($slots as $j => $seq) {
                    $list[$j] = $seq ? ($recs[$seq] ?? throw new \DomainException('Enregistrement n° ' . $seq . ' introuvable : relancez la création des numéros.')) : null;
                    if ($seq) {
                        $slotUpdates[$recs[$seq]['id']] = [$s + 1, $j + 1];
                    }
                }
                $seqs = array_values(array_filter($slots));
                $slug = $opt['slug'] ? sprintf('%s · %s · feuille %d/%d · %s · n° %s → %s · %d ex.%s', $b['number'], mb_substr($b['name'], 0, 40), $s + 1, $sheets, '%SIDE%',
                    $seqs ? $recs[min($seqs)]['serial'] : '', $seqs ? $recs[max($seqs)]['serial'] : '', count($seqs),
                    $opt['fin']['lamination'] !== 'none' ? ' · pelliculage ' . $opt['fin']['lamination'] : '') : '';
                $pdf->addPage($wPt, $hPt, $r->sheet($layout, $list, ['side' => 0, 'fin' => $opt['fin'], 'marks' => $opt['marks'], 'reg' => $opt['reg'], 'slug' => str_replace('%SIDE%', 'RECTO', $slug)]));
                if ($opt['duplex'] !== 'none') {
                    $pdf->addPage($wPt, $hPt, $r->sheet($layout, $list, ['side' => 1, 'flip' => $opt['duplex'], 'marks' => $opt['marks'], 'reg' => $opt['reg'], 'slug' => str_replace('%SIDE%', 'VERSO', $slug)]));
                }
                $sheetRows[] = [$id, $s + 1, $k + 1, count($seqs), $seqs ? min($seqs) : null, $seqs ? max($seqs) : null, json_encode(array_values($slots))];
            }
            $bytes = $pdf->output();
            $name = self::partName($k + 1);
            if (@file_put_contents($dir . '/' . $name . '.tmp', $bytes) === false || !@rename($dir . '/' . $name . '.tmp', $dir . '/' . $name)) {
                throw new \RuntimeException('Écriture du fichier de production impossible (espace disque ?).');
            }
            $files['parts'][$k] = ['name' => $name, 'sheets' => [$s0 + 1, $s1], 'pages' => $pdf->pageCount(), 'size' => strlen($bytes)];
            $db->transaction(function (Database $db) use ($sheetRows, $slotUpdates, $id, $s0, $s1): void {
                $db->query('DELETE FROM serial_print_sheets WHERE batch_id = ? AND sheet_no BETWEEN ? AND ?', [$id, $s0 + 1, $s1]);
                foreach (array_chunk($sheetRows, 200) as $chunk) {
                    $db->query('INSERT INTO serial_print_sheets (batch_id, sheet_no, part_no, copies, first_seq, last_seq, slots) VALUES ' . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?)')),
                        array_merge(...$chunk));
                }
                foreach (array_chunk($slotUpdates, 500, true) as $chunk) {
                    $caseS = '';
                    $caseJ = '';
                    foreach ($chunk as $rid => [$s, $j]) {
                        $caseS .= ' WHEN ' . (int) $rid . ' THEN ' . (int) $s;
                        $caseJ .= ' WHEN ' . (int) $rid . ' THEN ' . (int) $j;
                    }
                    $ids = implode(',', array_map('intval', array_keys($chunk)));
                    $db->query("UPDATE serial_generated_records SET sheet_no = CASE id $caseS END, slot_no = CASE id $caseJ END WHERE id IN ($ids)");
                }
            });
            $warn = $r->warnings();
            if ($warn) {
                $files['warnings'] = array_values(array_unique(array_merge($files['warnings'] ?? [], $warn)));
            }
        }
        $db->query('UPDATE serial_production_batches SET parts_done = ?, files = ? WHERE id = ?', [$k + 1, json_encode($files, JSON_UNESCAPED_UNICODE), $id]);
        return true;
    }

    /** Contrôle final : sans erreur, le lot peut partir en production. */
    private static function stepValidate(array $b): bool
    {
        $db = self::db();
        $id = (int) $b['id'];
        $qty = (int) $b['quantity'];
        $opt = $b['options'];
        $tpl = $b['tpl'];
        $dir = self::dir($id);
        $files = $b['files'];
        $errors = [];
        $warnings = [];
        $checks = [];

        $count = (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ?', [$id]);
        $distinct = (int) $db->fetchColumn('SELECT COUNT(DISTINCT serial) FROM serial_generated_records WHERE batch_id = ?', [$id]);
        $tokens = (int) $db->fetchColumn('SELECT COUNT(DISTINCT token) FROM serial_generated_records WHERE batch_id = ?', [$id]);
        $checks['records'] = $count === $qty;
        $checks['unique_serials'] = $distinct === $qty;
        $checks['unique_tokens'] = $tokens === $qty;
        if (!$checks['records']) {
            $errors[] = sprintf('%d enregistrement(s) au lieu de %d.', $count, $qty);
        }
        if (!$checks['unique_serials']) {
            $errors[] = 'Numéros en double dans le lot.';
        }
        $minMax = $db->fetch('SELECT MIN(seq) a, MAX(seq) z FROM serial_generated_records WHERE batch_id = ?', [$id]);
        $checks['sequence'] = (int) $minMax['a'] === 1 && (int) $minMax['z'] === $qty;

        if ($opt['export'] === 'sheets') {
            $layout = $opt['layout'];
            $per = (int) $layout['per_sheet'];
            $sheets = (int) $b['sheets'];
            // Correspondance numéro → emplacement : chaque rang une seule fois, à la place prévue par l'ordre choisi
            $seen = [];
            $misplaced = 0;
            foreach ($db->fetchAll('SELECT sheet_no, slots FROM serial_print_sheets WHERE batch_id = ? ORDER BY sheet_no', [$id]) as $row) {
                foreach (json_decode((string) $row['slots'], true) ?: [] as $j => $seq) {
                    if ($seq === null) {
                        continue;
                    }
                    $seen[$seq] = ($seen[$seq] ?? 0) + 1;
                    $expected = SheetLayout::recordIndex($opt['order'], (int) $row['sheet_no'] - 1, (int) $j, $per, $sheets, $qty);
                    if ($expected === null || $expected + 1 !== (int) $seq) {
                        $misplaced++;
                    }
                }
            }
            $dupe = count(array_filter($seen, static fn($n) => $n > 1));
            $checks['mapping'] = count($seen) === $qty && $dupe === 0 && $misplaced === 0;
            if (!$checks['mapping']) {
                $errors[] = sprintf('Correspondance numéro → emplacement incorrecte (%d placés sur %d, %d en double, %d mal placés).', count($seen), $qty, $dupe, $misplaced);
            }
            $mis = (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_generated_records WHERE batch_id = ? AND (sheet_no IS NULL OR slot_no IS NULL)', [$id]);
            if ($mis > 0) {
                $errors[] = $mis . ' enregistrement(s) sans feuille / emplacement.';
                $checks['mapping'] = false;
            }
            // Fichiers PDF : présents, complets, bon nombre de pages, dimensions exactes
            $pages = 0;
            $pdfOk = true;
            $wPt = PdfWriter::n($layout['sheet_w'] * self::K);
            $hPt = PdfWriter::n($layout['sheet_h'] * self::K);
            foreach ($files['parts'] ?? [] as $part) {
                $path = $dir . '/' . $part['name'];
                $bytes = is_file($path) ? (string) file_get_contents($path) : '';
                $n = preg_match_all('#/Type/Page/#', $bytes);
                $boxes = preg_match_all('#/MediaBox\[0 0 ' . preg_quote($wPt, '#') . ' ' . preg_quote($hPt, '#') . '\]#', $bytes);
                if (!str_starts_with($bytes, '%PDF-') || !str_contains(substr($bytes, -32), '%%EOF') || $n !== (int) $part['pages'] || $boxes !== $n) {
                    $pdfOk = false;
                    $errors[] = 'Fichier ' . $part['name'] . ' incomplet ou aux dimensions incorrectes.';
                }
                $pages += $n;
            }
            $expectedPages = $sheets * ($opt['duplex'] !== 'none' ? 2 : 1);
            $checks['pdf_pages'] = $pdfOk && $pages === $expectedPages;
            if ($pages !== $expectedPages) {
                $errors[] = sprintf('%d page(s) produites au lieu de %d.', $pages, $expectedPages);
            }
            $checks['pdf_size'] = $pdfOk;
            // Traits de découpe : PDF (1 page par disposition) + SVG
            if ($opt['cutlines'] && ($opt['fin']['cut'] !== 'none' || !empty($tpl['settings']['stub']['enabled']) || $opt['fin']['fold'] !== 'none')) {
                $cut = new PdfWriter($b['number'] . ' — découpe');
                $cut->producer = 'HO CREATIVE Serial Designer';
                $cr = new SerialRenderer($cut, $tpl, self::context($b));
                $full = array_fill(0, $per, ['seq' => 0]);
                $cut->addPage($layout['sheet_w'] * self::K, $layout['sheet_h'] * self::K, $cr->sheet($layout, $full, ['side' => 0, 'fin' => $opt['fin'], 'cut_only' => true]));
                $lastCount = $qty - ($sheets - 1) * $per;
                if ($opt['order'] !== 'cut_stack' && $lastCount < $per && $lastCount > 0) {
                    $cut->addPage($layout['sheet_w'] * self::K, $layout['sheet_h'] * self::K, $cr->sheet($layout, array_fill(0, $lastCount, ['seq' => 0]), ['side' => 0, 'fin' => $opt['fin'], 'cut_only' => true]));
                }
                file_put_contents($dir . '/decoupe.pdf', $cut->output());
                file_put_contents($dir . '/decoupe.svg', SerialRenderer::cutSvg($tpl, $layout, $opt['fin'], $b['number'] . ' — ' . $b['name']));
                $files['cutlines'] = 'decoupe.pdf';
                $files['svg'] = 'decoupe.svg';
            }
            if ($layout['utilization'] < 40) {
                $warnings[] = sprintf('Utilisation de la feuille faible : %s %% (chute %s %%).', $layout['utilization'], $layout['waste']);
            }
        } else {
            $zip = $dir . '/individuels.zip';
            $n = 0;
            if (class_exists(\ZipArchive::class) && is_file($zip)) {
                $z = new \ZipArchive();
                if ($z->open($zip) === true) {
                    $n = $z->numFiles;
                    $z->close();
                }
            }
            $checks['individual_files'] = $n === $qty;
            if ($n !== $qty) {
                $errors[] = sprintf('%d fichier(s) individuel(s) au lieu de %d.', $n, $qty);
            }
        }
        foreach (SerialTemplates::check($tpl) as $i) {
            if ($i['level'] === 'error') {
                $errors[] = 'Modèle : ' . $i['message'];
            } else {
                $warnings[] = 'Modèle : ' . $i['message'];
            }
        }
        foreach ($files['warnings'] ?? [] as $w) {
            [$kind, $what] = array_pad(explode(':', (string) $w, 3), 2, '');
            $warnings[] = match ($kind) {
                'lowres' => 'Image en basse résolution (moins de 150 ppp) : ' . $what . '.',
                'overflow' => 'Texte trop long pour sa zone : ' . $what . '.',
                'image' => 'Image introuvable : ' . $what . '.',
                'qr' => 'QR code impossible à générer : ' . $what . '.',
                default => (string) $w,
            };
        }
        $ok = !$errors;
        $validation = ['ok' => $ok, 'errors' => $errors, 'warnings' => array_values(array_unique($warnings)), 'checks' => $checks, 'at' => date('Y-m-d H:i:s')];
        $db->query("UPDATE serial_production_batches SET phase = 'done', status = 'completed', completed_at = NOW(), validation = ?, validated = ?, files = ? WHERE id = ?",
            [json_encode($validation, JSON_UNESCAPED_UNICODE), $ok ? 1 : 0, json_encode($files, JSON_UNESCAPED_UNICODE), $id]);
        return false;
    }

    // ------------------------------------------------------------------ Actions

    public static function pause(int $id): void
    {
        $n = self::db()->query("UPDATE serial_production_batches SET status = 'paused', paused_at = NOW() WHERE id = ? AND status IN ('queued','running')", [$id])->rowCount();
        if (!$n) {
            throw new \DomainException('Ce lot ne peut pas être suspendu dans son état actuel.');
        }
    }

    public static function resume(int $id): void
    {
        $n = self::db()->query("UPDATE serial_production_batches SET status = 'queued', last_error = NULL WHERE id = ? AND status IN ('paused','failed')", [$id])->rowCount();
        if (!$n) {
            throw new \DomainException('Ce lot ne peut pas être repris dans son état actuel.');
        }
    }

    /** Annule : enregistrements invalidés (vérification refusée), numéros non utilisés marqués annulés. */
    public static function cancel(int $id, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        $db0 = self::db();
        // Attend la fin du morceau en cours : aucun enregistrement ne peut être ajouté après l'annulation
        $locked = (int) $db0->fetchColumn('SELECT GET_LOCK(?, 15)', ['hoc_serial_' . $id]) === 1;
        if (!$locked) {
            throw new \DomainException('Le lot est en cours de traitement : réessayez dans quelques secondes.');
        }
        try {
        $db0->transaction(function (Database $db) use ($id, $reason): void {
            $b = $db->fetch('SELECT * FROM serial_production_batches WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException('Lot introuvable.');
            if ($b['status'] === 'cancelled') {
                throw new \DomainException('Lot déjà annulé.');
            }
            $db->query("UPDATE serial_generated_records SET status = 'cancelled', status_at = NOW(), status_by = ? WHERE batch_id = ? AND status IN ('generated','printed','active')", [Auth::id(), $id]);
            $unused = (int) $b['quantity'] - (int) $b['records_done'];
            $db->query("UPDATE serial_number_allocations SET used_count = ?, void_count = ?, status = ?, note = LEFT(CONCAT(COALESCE(note, ''), ?), 255) WHERE batch_id = ?",
                [(int) $b['records_done'], $unused, (int) $b['records_done'] > 0 ? ($unused > 0 ? 'partial' : 'used') : 'void', ' · annulé : ' . mb_substr($reason, 0, 150), $id]);
            $db->query("UPDATE serial_production_batches SET status = 'cancelled', cancelled_at = NOW(), last_error = ? WHERE id = ?", ['Annulé : ' . mb_substr($reason, 0, 450), $id]);
        });
        } finally {
            $db0->fetchColumn('SELECT RELEASE_LOCK(?)', ['hoc_serial_' . $id]);
        }
        self::purgeFiles($id);
    }

    /**
     * Régénère les fichiers avec les mêmes numéros et les mêmes données (aucun nouveau numéro) ;
     * l'imposition et la finition peuvent changer.
     */
    public static function regenerate(int $id, ?array $optionsIn = null): void
    {
        $b = self::find($id) ?? throw new \DomainException('Lot introuvable.');
        if (!in_array($b['status'], ['completed', 'failed', 'paused'], true) || (int) $b['records_done'] < (int) $b['quantity']) {
            throw new \DomainException('Seul un lot dont tous les numéros sont créés peut être régénéré.');
        }
        $opt = $b['options'];
        if ($optionsIn !== null) {
            $new = self::options($optionsIn + ['export' => $opt['export']], $b['tpl']);
            $new['mapping'] = $opt['mapping'] ?? [];
            $opt = $new;
        }
        $per = (int) $opt['layout']['per_sheet'];
        $qty = (int) $b['quantity'];
        $sheets = SheetLayout::sheetsNeeded($qty, $per);
        $parts = $opt['export'] === 'individual' ? (int) ceil($qty / 100) : (int) ceil($sheets / self::sheetsPerFile($opt, $per));
        self::purgeFiles($id);
        self::db()->transaction(function (Database $db) use ($id, $opt, $per, $sheets, $parts, $qty, $b): void {
            $db->query('DELETE FROM serial_print_sheets WHERE batch_id = ?', [$id]);
            $db->query('UPDATE serial_generated_records SET sheet_no = NULL, slot_no = NULL WHERE batch_id = ?', [$id]);
            $db->update('serial_production_batches', ['options' => json_encode($opt, JSON_UNESCAPED_UNICODE), 'status' => 'queued', 'phase' => 'render', 'parts_done' => 0,
                'parts_total' => $parts, 'sheets' => $opt['export'] === 'individual' ? 0 : $sheets, 'per_sheet' => $per,
                'pages' => $opt['export'] === 'individual' ? $qty * ($b['tpl']['settings']['double'] ? 2 : 1) : $sheets * ($opt['duplex'] !== 'none' ? 2 : 1),
                'validated' => 0, 'validation' => null, 'files' => null, 'last_error' => null, 'regenerations' => (int) $b['regenerations'] + 1], 'id = :wid', ['wid' => $id]);
        });
        self::history($id, 'regenerate', null, 0, 'Fichiers régénérés (mêmes numéros)');
    }

    /** Bon pour production : les copies passent « imprimées ». Refusé tant que le contrôle n'est pas réussi. */
    public static function approve(int $id): int
    {
        $b = self::find($id) ?? throw new \DomainException('Lot introuvable.');
        if ($b['status'] !== 'completed' || !(int) $b['validated']) {
            throw new \DomainException('Le contrôle du PDF doit être réussi avant la mise en production.');
        }
        $n = self::db()->query("UPDATE serial_generated_records SET status = 'printed', status_at = NOW(), status_by = ? WHERE batch_id = ? AND status = 'generated'", [Auth::id(), $id])->rowCount();
        self::db()->query('UPDATE serial_production_batches SET printed_at = COALESCE(printed_at, NOW()) WHERE id = ?', [$id]);
        self::history($id, 'approve', null, (int) $b['pages'], $n . ' copie(s) marquées imprimées');
        return $n;
    }

    public static function purgeFiles(int $id): void
    {
        $d = self::dir($id);
        foreach (glob($d . '/*') ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    public static function history(?int $batchId, string $action, ?string $file, int $pages = 0, ?string $note = null, ?int $recordId = null): void
    {
        self::db()->insert('serial_print_history', ['batch_id' => $batchId, 'record_id' => $recordId, 'action' => $action, 'file_name' => $file ? mb_substr($file, 0, 200) : null,
            'pages' => $pages, 'note' => $note ? mb_substr($note, 0, 255) : null, 'user_id' => Auth::id()]);
    }

    /** Chemin d'un fichier produit (nom contrôlé contre la liste du lot). */
    public static function file(array $b, string $name): ?string
    {
        $allowed = array_merge(array_column($b['files']['parts'] ?? [], 'name'), array_filter([$b['files']['individual'] ?? null, $b['files']['cutlines'] ?? null, $b['files']['svg'] ?? null]));
        if (!in_array($name, $allowed, true) || !preg_match('/^[a-z0-9_.-]+$/', $name)) {
            return null;
        }
        $p = self::dir((int) $b['id']) . '/' . $name;
        return is_file($p) ? $p : null;
    }

    // ------------------------------------------------------------------ Aperçus

    /** PDF d'une copie (recto + verso) d'un enregistrement produit. */
    public static function recordPdf(int $recordId): array
    {
        $rec = self::db()->fetch('SELECT * FROM serial_generated_records WHERE id = ?', [$recordId]) ?? throw new \DomainException('Numéro introuvable.');
        $b = self::find((int) $rec['batch_id']) ?? throw new \DomainException('Lot introuvable.');
        $pdf = new PdfWriter($rec['serial']);
        $pdf->producer = 'HO CREATIVE Serial Designer';
        (new SerialRenderer($pdf, $b['tpl'], self::context($b)))->addIndividual(['seq' => (int) $rec['seq'], 'number' => (int) $rec['number_value'], 'serial' => $rec['serial'],
            'token' => $rec['token'], 'verify_url' => self::verifyUrl($rec['token']), 'data' => json_decode((string) $rec['data'], true) ?: []], (bool) $b['tpl']['settings']['double'], $b['options']['fin'] ?? []);
        return [$pdf->output(), $rec['serial'], $pdf->pageCount()];
    }

    /**
     * Aperçu avant production : premières, milieu et dernière copies, avec les vrais numéros à venir
     * (sans les réserver) et les vraies lignes de données.
     * @return array{0:string,1:array} [pdf, étiquettes]
     */
    public static function previewPdf(array $tpl, array $series, int $qty, ?int $start, ?int $importId, array $mapping, array $fin = []): array
    {
        $cfg = SerialSeries::config($series);
        $first = $start ?? (int) $series['next_number'];
        $qty = max(1, $qty);
        $seqs = array_values(array_unique([1, max(1, (int) ceil($qty / 2)), $qty]));
        $rows = [];
        if ($importId) {
            foreach ($seqs as $s) {
                $r = SerialData::rows($importId, $s - 1, 1);
                $rows[$s] = $r[0] ?? null;
            }
        }
        $pdf = new PdfWriter('Aperçu');
        $ctx = ['company' => BonCompany::profile(), 'batch' => 'APERÇU', 'batch_name' => $tpl['name'], 'date' => date('d/m/Y'), 'total' => $qty, 'product' => ''];
        $r = new SerialRenderer($pdf, $tpl, $ctx);
        $labels = [];
        foreach ($seqs as $s) {
            $value = $first + ($s - 1) * $cfg['step'];
            $token = 'APERCU' . str_pad((string) $s, 18, '0', STR_PAD_LEFT);
            $rec = ['seq' => $s, 'number' => $value, 'serial' => SerialFormat::format($cfg, $value), 'token' => $token, 'verify_url' => self::verifyUrl($token),
                'data' => SerialData::recordData($tpl['fields'], $mapping, $importId ? ($rows[$s] ?? null) : null)];
            if (!$importId) {
                $rec['data'] = array_map(static fn($v) => $v, SerialRenderer::sampleRecord($tpl)['data']);
            }
            $r->codes($rec);
            $r->addIndividual($rec, (bool) $tpl['settings']['double'], $fin);
            $labels[] = ['seq' => $s, 'serial' => $rec['serial']];
        }
        return [$pdf->output(), $labels];
    }

    /** Épreuve de la première feuille (valeurs d'exemple) pour l'imposition. */
    public static function sheetProof(array $tpl, array $opt, ?array $series = null): string
    {
        $layout = $opt['layout'];
        $pdf = new PdfWriter('Épreuve de feuille');
        $r = new SerialRenderer($pdf, $tpl, ['company' => BonCompany::profile(), 'batch' => 'ÉPREUVE', 'batch_name' => $tpl['name'], 'date' => date('d/m/Y'), 'total' => 0, 'product' => '']);
        $cfg = $series ? SerialSeries::config($series) : null;
        $recs = [];
        foreach ($layout['slots'] as $j => $_) {
            $rec = SerialRenderer::sampleRecord($tpl, $j + 1);
            if ($cfg) {
                $v = (int) $series['next_number'] + $j * $cfg['step'];
                $rec['serial'] = SerialFormat::format($cfg, $v);
                $rec['number'] = $v;
            }
            $recs[] = $rec;
        }
        $w = $layout['sheet_w'] * self::K;
        $h = $layout['sheet_h'] * self::K;
        $pdf->addPage($w, $h, $r->sheet($layout, $recs, ['side' => 0, 'fin' => $opt['fin'], 'marks' => $opt['marks'], 'reg' => $opt['reg'], 'slug' => 'ÉPREUVE · ' . $tpl['name'] . ' · ' . $layout['per_sheet'] . ' ex. / feuille']));
        if ($opt['duplex'] !== 'none') {
            $pdf->addPage($w, $h, $r->sheet($layout, $recs, ['side' => 1, 'flip' => $opt['duplex'], 'marks' => $opt['marks'], 'reg' => $opt['reg'], 'slug' => 'ÉPREUVE · VERSO']));
        }
        return $pdf->output();
    }

    /** Liste CSV des numéros d'un lot (contrôle, publipostage, accès). */
    public static function recordsCsv(int $id): string
    {
        $b = self::find($id) ?? throw new \DomainException('Lot introuvable.');
        $fields = array_keys($b['tpl']['fields'] ?? []);
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_merge(['rang', 'numero', 'statut', 'feuille', 'emplacement', 'lien_verification', 'expiration'], $fields), ';', '"', '');
        $last = 0;
        do {
            $rows = self::db()->fetchAll('SELECT seq, serial, status, sheet_no, slot_no, token, expires_on, data FROM serial_generated_records WHERE batch_id = ? AND seq > ? ORDER BY seq LIMIT 2000', [$id, $last]);
            foreach ($rows as $r) {
                $d = json_decode((string) $r['data'], true) ?: [];
                $line = [$r['seq'], $r['serial'], $r['status'], $r['sheet_no'], $r['slot_no'], self::verifyUrl($r['token']), $r['expires_on']];
                foreach ($fields as $f) {
                    $line[] = (string) ($d[$f] ?? '');
                }
                // Protection contre l'injection de formules dans les tableurs
                $line = array_map(static fn($v) => is_string($v) && $v !== '' && str_contains('=+-@', $v[0]) ? "'" . $v : $v, $line);
                fputcsv($out, $line, ';', '"', '');
                $last = (int) $r['seq'];
            }
        } while (count($rows) === 2000);
        rewind($out);
        return (string) stream_get_contents($out);
    }
}
