<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Génération des bons numérotés et sortie PDF.
 * - Chaque bon reçoit UN numéro unique, partagé par ses DEUX pages A5 (1 = original, 2 = duplicata).
 * - Ordre des pages : N°1 original, N°1 duplicata, N°2 original, N°2 duplicata…
 * - Allocation sous verrou (SELECT … FOR UPDATE) + clés uniques : aucun doublon, même en parallèle.
 * - Le modèle et le profil société sont figés à la génération : une réimpression est identique.
 */
final class BonGenerator
{
    public const MODES = ['both', 'original', 'duplicate'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function maxBatch(): int
    {
        return max(1, min(10000, (int) Settings::get('bon_max_batch', 2000)));
    }

    /** Copie du logo dans le stockage du module (le fichier d'origine peut être remplacé plus tard). */
    private static function snapshotCompany(): array
    {
        $c = BonCompany::profile();
        if ($c['logo_path']) {
            $hash = sha1_file($c['logo_path']);
            $ext = strtolower(pathinfo($c['logo_path'], PATHINFO_EXTENSION)) ?: 'png';
            $dir = dirname(BonAssets::dir()) . '/snap';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $dest = $dir . '/' . $hash . '.' . preg_replace('/[^a-z]/', '', $ext);
            if (!is_file($dest)) {
                @copy($c['logo_path'], $dest);
            }
            $c['logo_snap'] = basename($dest);
        }
        unset($c['logo_path']);
        return $c;
    }

    private static function companyFromSnapshot(array $c): array
    {
        $c['logo_path'] = null;
        if (!empty($c['logo_snap']) && preg_match('/^[a-f0-9]{40}\.[a-z]{2,4}$/', $c['logo_snap'])) {
            $p = dirname(BonAssets::dir()) . '/snap/' . $c['logo_snap'];
            $c['logo_path'] = is_file($p) ? $p : null;
        }
        return $c;
    }

    /** Refuse un modèle dont la mise en page a des erreurs bloquantes (hors page, numéro absent). */
    private static function assertPrintable(array $tpl): void
    {
        $errors = array_filter(BonTemplateService::check($tpl), static fn($i) => $i['level'] === 'error');
        if ($errors) {
            throw new \DomainException('Le modèle « ' . $tpl['name'] . ' » doit être corrigé avant génération : ' . implode(' ', array_map(static fn($e) => 'Page ' . $e['page'] . ' : ' . $e['message'], array_slice($errors, 0, 3))));
        }
    }

    /**
     * Lot de bons vierges numérotés. Retourne l'identifiant du journal de génération.
     */
    public static function batch(int $seriesId, int $templateId, ?int $start, int $count, array $options = []): int
    {
        $max = self::maxBatch();
        if ($count < 1 || $count > $max) {
            throw new \DomainException('Nombre de bons invalide : entre 1 et ' . $max . ' par lot.');
        }
        $tpl = BonTemplateService::load($templateId) ?? throw new \DomainException('Modèle introuvable.');
        if ($tpl['is_archived']) {
            throw new \DomainException('Ce modèle est archivé.');
        }
        self::assertPrintable($tpl);
        return self::allocate($seriesId, $tpl, $start, $count, null, 'batch', $options);
    }

    /** Un bon rempli (client, articles, champs). Retourne l'identifiant du document. */
    public static function single(int $seriesId, int $templateId, array $input, ?string $sourceType = null, ?int $sourceId = null): int
    {
        $tpl = BonTemplateService::load($templateId) ?? throw new \DomainException('Modèle introuvable.');
        self::assertPrintable($tpl);
        $data = self::normalizeData($tpl, $input);
        $logId = self::allocate($seriesId, $tpl, null, 1, $data, 'single', ['source_type' => $sourceType, 'source_id' => $sourceId,
            'customer_id' => (int) ($input['customer_id'] ?? 0) ?: null]);
        return (int) self::db()->fetchColumn('SELECT id FROM bon_generated_documents WHERE log_id = ?', [$logId]);
    }

    private static function allocate(int $seriesId, array $tpl, ?int $start, int $count, ?array $data, string $kind, array $options): int
    {
        $t0 = microtime(true);
        $snapshot = json_encode(['template' => $tpl, 'company' => self::snapshotCompany(), 'date' => date('d/m/Y')], JSON_UNESCAPED_UNICODE);
        $labels = [$tpl['pages'][0]['label'], $tpl['pages'][1]['label']];
        $user = Auth::id();
        try {
            $logId = self::db()->transaction(function (Database $db) use ($seriesId, $tpl, $start, $count, $data, $kind, $options, $snapshot, $labels, $user, $t0): int {
                $s = $db->fetch('SELECT * FROM bon_numbering_series WHERE id = ? FOR UPDATE', [$seriesId]) ?? throw new \DomainException('Série introuvable.');
                if (!(int) $s['is_active']) {
                    throw new \DomainException('Cette série est désactivée.');
                }
                $start = $start ?? (int) $s['next_number'];
                if ($start < 1) {
                    throw new \DomainException('Numéro de départ invalide.');
                }
                $end = $start + $count - 1;
                if (strlen((string) $end) > 10) {
                    throw new \DomainException('Plage de numéros trop grande.');
                }
                $used = (int) $db->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ? AND seq_no BETWEEN ? AND ?', [$seriesId, $start, $end]);
                if ($used) {
                    throw new \DomainException($used . ' numéro(s) de la plage ' . BonSeriesService::format($s, $start) . ' → ' . BonSeriesService::format($s, $end) . ' existent déjà : aucun doublon n\'est possible. Choisissez un autre numéro de départ (prochain libre : ' . BonSeriesService::format($s, (int) $s['next_number']) . ').');
                }
                $logId = $db->insert('bon_generation_logs', ['kind' => $kind, 'series_id' => $seriesId, 'template_id' => $tpl['id'] ?? null, 'template_name' => $tpl['name'],
                    'template_version' => (int) ($tpl['version'] ?? 1), 'snapshot' => $snapshot, 'from_seq' => $start, 'to_seq' => $end,
                    'first_number' => BonSeriesService::format($s, $start), 'last_number' => BonSeriesService::format($s, $end),
                    'documents' => $count, 'pages' => $count * 2, 'status' => 'completed', 'options' => json_encode(array_intersect_key($options, array_flip(['note'])), JSON_UNESCAPED_UNICODE),
                    'created_by' => $user]);
                $dataJson = $data !== null ? json_encode($data, JSON_UNESCAPED_UNICODE) : null;
                for ($a = $start; $a <= $end; $a += 500) {
                    $b = min($end, $a + 499);
                    $rows = [];
                    $prm = [];
                    for ($n = $a; $n <= $b; $n++) {
                        $rows[] = '(?,?,?,?,?,?,?,?,?,?)';
                        array_push($prm, $seriesId, $n, BonSeriesService::format($s, $n), $logId, $tpl['id'] ?? null, $dataJson,
                            $options['customer_id'] ?? null, $options['source_type'] ?? null, $options['source_id'] ?? null, $user);
                    }
                    $db->query('INSERT INTO bon_generated_documents (series_id, seq_no, number, log_id, template_id, data, customer_id, source_type, source_id, created_by) VALUES ' . implode(',', $rows), $prm);
                }
                // Deux pages par bon, même numéro
                $db->query('INSERT INTO bon_generated_pages (document_id, page_no, copy_type, label)
                    SELECT id, 1, \'original\', ? FROM bon_generated_documents WHERE log_id = ?
                    UNION ALL SELECT id, 2, \'duplicate\', ? FROM bon_generated_documents WHERE log_id = ?', [$labels[0], $logId, $labels[1], $logId]);
                $db->query('UPDATE bon_numbering_series SET next_number = GREATEST(next_number, ?) WHERE id = ?', [$end + 1, $seriesId]);
                $db->update('bon_generation_logs', ['duration_ms' => (int) round((microtime(true) - $t0) * 1000)], 'id = :wid', ['wid' => $logId]);
                return $logId;
            });
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new \DomainException('Ces numéros viennent d\'être attribués par un autre poste : relancez la génération (le compteur a avancé).');
            }
            throw $e;
        }
        $log = self::db()->fetch('SELECT first_number, last_number, documents FROM bon_generation_logs WHERE id = ?', [$logId]);
        AuditLog::log('create', 'bon_designer', 'bon_generation', $logId, ($kind === 'batch' ? 'Lot de ' : 'Bon rempli ') . $log['documents'] . ' bon(s) ' . $log['first_number']
            . ($log['documents'] > 1 ? ' → ' . $log['last_number'] : '') . ' (' . ($log['documents'] * 2) . ' pages A5) — modèle « ' . $tpl['name'] . ' »');
        return $logId;
    }

    /** Valeurs saisies d'un bon rempli : seules les clés connues du modèle sont gardées. */
    public static function normalizeData(array $tpl, array $in): array
    {
        $clean = static fn($v, int $max = 500): string => mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_scalar($v) ? (string) $v : '') ?? ''), 0, $max);
        $out = ['fields' => [], 'customer' => [], 'shipping' => [], 'payment' => [], 'items' => []];
        $missing = [];
        foreach ($tpl['fields'] as $key => $f) {
            if (in_array($f['type'], ['customer', 'shipping', 'payment'], true)) {
                foreach ($f['lines'] ?? [] as $l) {
                    $v = $clean($in[$f['type']][$l['key']] ?? '', 200);
                    if ($v !== '') {
                        $out[$f['type']][$l['key']] = $v;
                    }
                }
                if (!empty($f['required']) && !$out[$f['type']]) {
                    $missing[] = $f['label'];
                }
                continue;
            }
            if (in_array($f['type'], ['signature', 'image', 'qrcode', 'barcode'], true)) {
                continue;
            }
            $v = $in['fields'][$key] ?? null;
            if ($f['type'] === 'checkbox') {
                $out['fields'][$key] = !empty($v) ? '1' : '';
            } else {
                $v = $clean($v, $f['type'] === 'free_text' ? 2000 : 500);
                if ($f['type'] === 'date' && $v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                    throw new \DomainException('Date invalide pour « ' . $f['label'] . ' ».');
                }
                if ($f['type'] === 'number' && $v !== '' && !is_numeric(str_replace([' ', ','], ['', '.'], $v))) {
                    throw new \DomainException('« ' . $f['label'] . ' » doit être un nombre.');
                }
                if ($f['type'] === 'number' && $v !== '') {
                    $v = (string) (float) str_replace([' ', ','], ['', '.'], $v);
                }
                if ($f['type'] === 'dropdown' && $v !== '' && !in_array($v, $f['options'], true)) {
                    throw new \DomainException('Choix invalide pour « ' . $f['label'] . ' ».');
                }
                $out['fields'][$key] = $v;
            }
            if (!empty($f['required']) && ($out['fields'][$key] ?? '') === '') {
                $missing[] = $f['label'];
            }
        }
        if ($missing) {
            throw new \DomainException('Champs obligatoires à remplir : ' . implode(', ', array_map(static fn($l) => trim($l, " :"), $missing)) . '.');
        }
        // Articles : limités au nombre de lignes du tableau
        $table = null;
        foreach ($tpl['pages'][0]['elements'] as $e) {
            if ($e['type'] === 'table') {
                $table = $e['props'];
                break;
            }
        }
        $maxRows = $table ? (int) $table['rows'] : 0;
        $extraKeys = $table ? array_column(array_filter($table['columns'], static fn($c) => $c['type'] === 'text'), 'key') : [];
        foreach ((array) ($in['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $row = ['code' => $clean($it['code'] ?? '', 40), 'designation' => $clean($it['designation'] ?? '', 200)];
            foreach (['qty', 'unit_price'] as $k) {
                $raw = str_replace([' ', ','], ['', '.'], (string) ($it[$k] ?? ''));
                $row[$k] = $raw === '' ? '' : (is_numeric($raw) ? round((float) $raw, $k === 'qty' ? 3 : 4) : throw new \DomainException('Quantité ou prix invalide à la ligne « ' . $row['designation'] . ' ».'));
            }
            foreach ($extraKeys as $k) {
                $row[$k] = $clean($it[$k] ?? '', 60);
            }
            if (implode('', array_map('strval', $row)) === '') {
                continue;
            }
            $out['items'][] = $row;
        }
        if ($maxRows && count($out['items']) > $maxRows) {
            throw new \DomainException('Le tableau de ce modèle compte ' . $maxRows . ' lignes : ' . count($out['items']) . ' articles saisis.');
        }
        foreach (['discount', 'tax_rate', 'deposit'] as $k) {
            $raw = str_replace([' ', ','], ['', '.'], (string) ($in[$k] ?? ''));
            if ($raw !== '' && is_numeric($raw)) {
                $out[$k] = max(0.0, (float) $raw);
            }
        }
        // Taux de TVA figé dans le bon : celui du tableau du modèle s'il n'est pas saisi, 0 si le modèle n'affiche pas de TVA
        if ($table) {
            if (empty($table['totals']['tax'])) {
                $out['tax_rate'] = 0.0;
            } elseif (!isset($out['tax_rate'])) {
                $out['tax_rate'] = (float) ($table['totals']['tax_rate'] ?? 0);
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Sélection et PDF

    /** Documents ordonnés par numéro selon une sélection. */
    public static function select(array $sel): array
    {
        $sql = 'SELECT d.*, s.prefix, s.suffix, s.digits, s.name AS series_name FROM bon_generated_documents d JOIN bon_numbering_series s ON s.id = d.series_id WHERE ';
        $prm = [];
        if (!empty($sel['log'])) {
            $sql .= 'd.log_id = ?';
            $prm[] = (int) $sel['log'];
        } elseif (!empty($sel['ids'])) {
            $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array) $sel['ids'])))), 0, self::maxBatch());
            if (!$ids) {
                return [];
            }
            $sql .= 'd.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $prm = $ids;
        } elseif (!empty($sel['series'])) {
            $sql .= 'd.series_id = ?';
            $prm[] = (int) $sel['series'];
            if (!empty($sel['from'])) {
                $sql .= ' AND d.seq_no >= ?';
                $prm[] = (int) $sel['from'];
            }
            if (!empty($sel['to'])) {
                $sql .= ' AND d.seq_no <= ?';
                $prm[] = (int) $sel['to'];
            }
        } else {
            return [];
        }
        if (empty($sel['include_cancelled'])) {
            $sql .= " AND d.status <> 'cancelled'";
        }
        $sql .= ' ORDER BY d.series_id, d.seq_no LIMIT ' . (self::maxBatch() + 1);
        return self::db()->fetchAll($sql, $prm);
    }

    /**
     * PDF des documents (ordre : original puis duplicata de chaque bon, sauf mode « original » ou « duplicata »).
     * $impose = 'a4_2up' : uniquement sur demande, deux A5 côte à côte sur un A4 paysage (trait de coupe).
     * Retourne [contenu PDF, nombre de pages A5].
     */
    public static function pdf(array $docs, string $mode = 'both', string $impose = 'none', string $title = 'Bons'): array
    {
        if (!$docs) {
            throw new \DomainException('Aucun bon à imprimer.');
        }
        if (count($docs) > self::maxBatch()) {
            throw new \DomainException('Trop de bons pour un seul PDF (' . self::maxBatch() . ' maximum).');
        }
        $mode = in_array($mode, self::MODES, true) ? $mode : 'both';
        $pdf = new PdfWriter($title);
        $renderer = new BonRenderer($pdf);
        $snaps = [];
        $pagesIdx = $mode === 'both' ? [0, 1] : ($mode === 'original' ? [0] : [1]);
        $total = count($docs) * count($pagesIdx);
        $sheet = 0;
        $a5 = [];
        foreach ($docs as $d) {
            $lid = (int) $d['log_id'];
            if (!isset($snaps[$lid])) {
                $snap = json_decode((string) self::db()->fetchColumn('SELECT snapshot FROM bon_generation_logs WHERE id = ?', [$lid]), true) ?: [];
                $snap['template']['_cache'] = 'log' . $lid;
                $snap['company'] = self::companyFromSnapshot($snap['company'] ?? []);
                $snaps[$lid] = $snap;
            }
            $snap = $snaps[$lid];
            $data = $d['data'] ? (json_decode((string) $d['data'], true) ?: null) : null;
            foreach ($pagesIdx as $pi) {
                $sheet++;
                $a5[] = $renderer->pageContent($snap['template'], $pi, ['company' => $snap['company'], 'number' => $d['number'], 'series' => $d['series_name'] ?? '',
                    'page' => $pi + 1, 'pages' => 2, 'sheet' => $sheet, 'sheets' => $total, 'data' => $data, 'title' => $snap['template']['name'] ?? '',
                    'date' => $data ? date('d/m/Y', strtotime((string) $d['created_at'])) : ($snap['date'] ?? date('d/m/Y'))]);
            }
        }
        if ($impose === 'a4_2up') {
            $w = BonRenderer::wPt();
            $h = BonRenderer::hPt();
            $cut = "q 0.6 0.6 0.6 RG 0.4 w [3 3] 0 d " . PdfWriter::n($w) . ' 0 m ' . PdfWriter::n($w) . ' ' . PdfWriter::n($h) . " l S Q\n";
            foreach (array_chunk($a5, 2) as $pair) {
                $c = "q\n" . $pair[0] . "Q\n";
                if (isset($pair[1])) {
                    $c .= 'q 1 0 0 1 ' . PdfWriter::n($w) . " 0 cm\n" . $pair[1] . "Q\n";
                }
                $pdf->addPage($w * 2, $h, $c . $cut);
            }
        } else {
            foreach ($a5 as $c) {
                $pdf->addPage(BonRenderer::wPt(), BonRenderer::hPt(), $c);
            }
        }
        return [$pdf->output(), count($a5)];
    }

    /** Journal d'impression + compteur par bon. */
    public static function recordPrint(array $docs, string $scope, string $mode, string $impose, int $pages, string $output = 'pdf'): void
    {
        if (!$docs) {
            return;
        }
        $first = $docs[0];
        $last = $docs[count($docs) - 1];
        self::db()->insert('bon_print_history', ['scope' => $scope, 'mode' => $mode, 'imposition' => $impose === 'a4_2up' ? 'a4_2up' : 'none', 'output' => $output === 'print' ? 'print' : 'pdf',
            'log_id' => count(array_unique(array_column($docs, 'log_id'))) === 1 ? (int) $first['log_id'] : null,
            'series_id' => count(array_unique(array_column($docs, 'series_id'))) === 1 ? (int) $first['series_id'] : null,
            'first_number' => $first['number'], 'last_number' => $last['number'], 'documents' => count($docs), 'pages' => $pages, 'user_id' => Auth::id()]);
        foreach (array_chunk(array_column($docs, 'id'), 500) as $ids) {
            self::db()->query("UPDATE bon_generated_documents SET print_count = print_count + 1, last_printed_at = NOW(), status = IF(status = 'cancelled', status, 'printed')
                WHERE id IN (" . implode(',', array_map('intval', $ids)) . ')');
        }
    }

    public static function cancel(int $docId, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        $d = self::db()->fetch('SELECT * FROM bon_generated_documents WHERE id = ?', [$docId]) ?? throw new \DomainException('Bon introuvable.');
        if ($d['status'] === 'cancelled') {
            return;
        }
        self::db()->update('bon_generated_documents', ['status' => 'cancelled', 'cancel_reason' => mb_substr($reason, 0, 255)], 'id = :wid', ['wid' => $docId]);
        AuditLog::log('cancel', 'bon_designer', 'bon_document', $docId, 'Bon ' . $d['number'] . ' annulé : ' . $reason);
    }

    /** Modifie les valeurs d'un bon rempli (le numéro ne change jamais). */
    public static function updateData(int $docId, array $input): void
    {
        $d = self::db()->fetch('SELECT d.*, l.snapshot FROM bon_generated_documents d JOIN bon_generation_logs l ON l.id = d.log_id WHERE d.id = ?', [$docId]) ?? throw new \DomainException('Bon introuvable.');
        if ($d['status'] === 'cancelled') {
            throw new \DomainException('Ce bon est annulé.');
        }
        $snap = json_decode((string) $d['snapshot'], true) ?: [];
        $data = self::normalizeData($snap['template'], $input);
        self::db()->update('bon_generated_documents', ['data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'customer_id' => (int) ($input['customer_id'] ?? 0) ?: $d['customer_id']], 'id = :wid', ['wid' => $docId]);
        AuditLog::log('update', 'bon_designer', 'bon_document', $docId, 'Bon ' . $d['number'] . ' modifié');
    }

    /** Pré-remplissage depuis un devis ou un bon de commande du POS. */
    public static function importSource(string $type, int $id): array
    {
        [$head, $items, $fk] = match ($type) {
            'quotation' => ['quotations', 'quotation_items', 'quotation_id'],
            'sales_order' => ['sales_orders', 'sales_order_items', 'sales_order_id'],
            default => throw new \DomainException('Source inconnue.'),
        };
        $doc = self::db()->fetch("SELECT x.*, c.full_name, c.company_name, c.phone, c.address, c.city, c.ice, c.email FROM {$head} x LEFT JOIN customers c ON c.id = x.customer_id WHERE x.id = ?", [$id])
            ?? throw new \DomainException('Document introuvable.');
        $lines = self::db()->fetchAll("SELECT i.*, p.code AS sku FROM {$items} i LEFT JOIN products p ON p.id = i.product_id WHERE i.{$fk} = ? ORDER BY i.sort_order, i.id", [$id]);
        $rate = $lines ? (float) $lines[0]['tax_rate'] : 0;
        return [
            'customer_id' => $doc['customer_id'],
            'customer' => ['name' => trim((string) $doc['full_name']), 'company' => (string) $doc['company_name'], 'phone' => (string) $doc['phone'],
                'address' => trim($doc['address'] . ' ' . $doc['city']), 'city' => (string) $doc['city'], 'ice' => (string) $doc['ice'], 'email' => (string) $doc['email']],
            'items' => array_map(static fn($l) => ['code' => (string) ($l['sku'] ?? ''), 'designation' => mb_substr(preg_replace('/\s+/', ' ', (string) $l['description']), 0, 200),
                'qty' => (float) $l['quantity'], 'unit_price' => round((float) $l['unit_price'] * (1 - (float) $l['discount_percent'] / 100), 2)], $lines),
            'discount' => (float) ($doc['discount_total'] ?? 0), 'tax_rate' => $rate,
            'fields' => ['ref' => (string) $doc['number']],
            'source' => ['type' => $type, 'id' => $id, 'number' => $doc['number']],
        ];
    }
}
