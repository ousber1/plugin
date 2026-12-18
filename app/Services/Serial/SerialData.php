<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Auth;
use App\Core\Database;

/**
 * Données variables (VDP) : imports Excel / CSV, listes issues des clients et produits du POS, saisie manuelle.
 * Chaque source devient un « import » (colonnes + lignes) ; une correspondance colonne → champ dynamique
 * relie les colonnes aux champs {field.cle} du modèle.
 */
final class SerialData
{
    public const MAX_UPLOAD = 10 * 1024 * 1024;

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function find(int $id): ?array
    {
        $r = self::db()->fetch('SELECT * FROM serial_import_batches WHERE id = ?', [$id]);
        if ($r) {
            $r['headers'] = json_decode((string) $r['headers'], true) ?: [];
            $r['mapping'] = json_decode((string) $r['mapping'], true) ?: [];
        }
        return $r;
    }

    public static function list(int $limit = 100): array
    {
        return self::db()->fetchAll('SELECT i.*, u.full_name, t.name AS template_name,
                (SELECT COUNT(*) FROM serial_production_batches b WHERE b.import_id = i.id) AS batches
            FROM serial_import_batches i LEFT JOIN users u ON u.id = i.created_by LEFT JOIN serial_templates t ON t.id = i.template_id
            ORDER BY i.id DESC LIMIT ' . max(1, min(500, $limit)));
    }

    /** Crée un import à partir de colonnes et de lignes. $meta[i] = ['customer_id' => …, 'product_id' => …]. */
    public static function create(string $name, string $source, array $headers, array $rows, ?string $original = null, array $meta = [], ?int $templateId = null): int
    {
        if (!$rows) {
            throw new \DomainException('Aucune ligne à importer.');
        }
        return self::db()->transaction(function (Database $db) use ($name, $source, $headers, $rows, $original, $meta, $templateId): int {
            $id = (int) $db->insert('serial_import_batches', ['name' => mb_substr($name, 0, 150) ?: 'Import', 'source' => $source, 'original_name' => $original ? mb_substr($original, 0, 200) : null,
                'headers' => json_encode(array_values($headers), JSON_UNESCAPED_UNICODE), 'template_id' => $templateId, 'row_count' => count($rows), 'created_by' => Auth::id()]);
            foreach (array_chunk($rows, 500, true) as $chunk) {
                $vals = [];
                $prm = [];
                foreach ($chunk as $i => $r) {
                    $vals[] = '(?, ?, ?, ?, ?)';
                    array_push($prm, $id, $i + 1, json_encode(array_values($r), JSON_UNESCAPED_UNICODE), $meta[$i]['customer_id'] ?? null, $meta[$i]['product_id'] ?? null);
                }
                $db->query('INSERT INTO serial_import_rows (import_id, row_no, data, customer_id, product_id) VALUES ' . implode(',', $vals), $prm);
            }
            if ($templateId) {
                $tpl = SerialTemplates::load($templateId);
                if ($tpl) {
                    $db->update('serial_import_batches', ['mapping' => json_encode(self::autoMap($headers, $tpl['fields']))], 'id = :wid', ['wid' => $id]);
                }
            }
            return $id;
        });
    }

    /** Import d'un fichier envoyé (contrôle de l'extension, de la taille et du contenu). */
    public static function importFile(string $tmp, string $originalName, int $size, ?int $templateId = null, string $name = ''): int
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv', 'txt'], true)) {
            throw new \DomainException('Fichier refusé : .xlsx ou .csv attendu.');
        }
        if ($size <= 0 || $size > self::MAX_UPLOAD) {
            throw new \DomainException('Fichier trop lourd (10 Mo maximum).');
        }
        $head = (string) file_get_contents($tmp, false, null, 0, 4);
        if ($ext === 'xlsx' && $head !== "PK\x03\x04") {
            throw new \DomainException('Ce fichier n\'est pas un classeur Excel .xlsx valide.');
        }
        if ($ext !== 'xlsx' && (str_contains((string) file_get_contents($tmp, false, null, 0, 2048), '<?php') || $head === "PK\x03\x04")) {
            throw new \DomainException('Contenu du fichier refusé.');
        }
        $t = TableReader::read($tmp, $ext === 'txt' ? 'csv' : $ext);
        return self::create($name ?: pathinfo($originalName, PATHINFO_FILENAME), $ext === 'xlsx' ? 'xlsx' : 'csv', $t['headers'], $t['rows'], $originalName, [], $templateId);
    }

    /** Saisie manuelle : première ligne = en-têtes, séparateur ; , ou tabulation. */
    public static function importText(string $text, ?int $templateId = null, string $name = ''): int
    {
        $text = trim($text);
        if ($text === '') {
            throw new \DomainException('Saisissez au moins une ligne d\'en-têtes et une ligne de données.');
        }
        $f = tempnam(sys_get_temp_dir(), 'sermanual');
        file_put_contents($f, $text);
        try {
            $t = TableReader::read($f, 'csv');
        } finally {
            @unlink($f);
        }
        return self::create($name ?: 'Saisie manuelle du ' . date('d/m/Y H:i'), 'manual', $t['headers'], $t['rows'], null, [], $templateId);
    }

    /** Liste depuis les clients du POS (identifiant conservé sur chaque enregistrement). */
    public static function fromCustomers(array $ids, ?int $templateId = null, string $name = ''): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || count($ids) > 20000) {
            throw new \DomainException('Sélectionnez entre 1 et 20 000 clients.');
        }
        $rows = [];
        $meta = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (self::db()->fetchAll("SELECT id, code, full_name, company_name, phone, email, city, ice FROM customers WHERE id IN ($in) AND deleted_at IS NULL ORDER BY full_name", $chunk) as $c) {
                $rows[] = [(string) $c['full_name'], (string) $c['company_name'], (string) $c['code'], (string) $c['phone'], (string) $c['email'], (string) $c['city'], (string) $c['ice']];
                $meta[count($rows) - 1] = ['customer_id' => (int) $c['id']];
            }
        }
        return self::create($name ?: 'Clients du ' . date('d/m/Y H:i'), 'customers', ['Nom', 'Société', 'Code client', 'Téléphone', 'E-mail', 'Ville', 'ICE'], $rows, null, $meta, $templateId);
    }

    public static function fromProducts(array $ids, ?int $templateId = null, string $name = '', int $copies = 1): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $copies = max(1, min(1000, $copies));
        if (!$ids || count($ids) * $copies > 100000) {
            throw new \DomainException('Sélectionnez au moins un produit (100 000 lignes au maximum).');
        }
        $rows = [];
        $meta = [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (self::db()->fetchAll("SELECT id, code, barcode, name, selling_price FROM products WHERE id IN ($in) AND deleted_at IS NULL ORDER BY name", $ids) as $p) {
            for ($i = 0; $i < $copies; $i++) {
                $rows[] = [(string) $p['name'], (string) $p['code'], (string) $p['barcode'], number_format((float) $p['selling_price'], 2, '.', '')];
                $meta[count($rows) - 1] = ['product_id' => (int) $p['id']];
            }
        }
        return self::create($name ?: 'Produits du ' . date('d/m/Y H:i'), 'products', ['Produit', 'Référence', 'Code-barres', 'Prix'], $rows, null, $meta, $templateId);
    }

    /** Rapprochement automatique colonne → champ (libellé, clé, synonymes). */
    public static function autoMap(array $headers, array $fields): array
    {
        $norm = static function (string $s): string {
            $s = mb_strtolower(trim($s));
            $s = strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'â' => 'a', 'ç' => 'c', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ù' => 'u']);
            return preg_replace('/[^a-z0-9\x{0600}-\x{06FF}]+/u', '', $s) ?? '';
        };
        $syn = [
            'name' => ['nom', 'name', 'client', 'nomcomplet', 'fullname', 'beneficiaire', 'membre', 'الاسم'],
            'phone' => ['telephone', 'tel', 'phone', 'gsm', 'mobile', 'الهاتف'],
            'customer_id' => ['codeclient', 'idclient', 'customerid', 'nclient', 'numeroclient'],
            'expires' => ['expiration', 'expire', 'datedexpiration', 'validite', 'valablejusquau'],
            'seat' => ['siege', 'place', 'seat'], 'section' => ['section', 'zone', 'bloc'],
            'level' => ['niveau', 'level', 'categorie', 'statut'], 'discount' => ['remise', 'reduction', 'discount'],
            'amount' => ['montant', 'valeur', 'amount'], 'product' => ['produit', 'designation', 'article', 'product'],
            'sku' => ['reference', 'ref', 'sku', 'code'], 'ean' => ['ean', 'ean13', 'codebarres', 'barcode', 'gtin'],
        ];
        $h = array_map($norm, $headers);
        $map = [];
        foreach ($fields as $key => $f) {
            $cands = array_unique(array_filter(array_merge([$norm((string) $key), $norm((string) ($f['label'] ?? '')), $norm((string) ($f['label_ar'] ?? ''))], array_map($norm, $syn[$key] ?? []))));
            foreach ($h as $i => $col) {
                if ($col !== '' && in_array($col, $cands, true) && !in_array($i, $map, true)) {
                    $map[$key] = $i;
                    break;
                }
            }
        }
        return $map;
    }

    public static function saveMapping(int $importId, array $mapping, ?int $templateId = null): void
    {
        $imp = self::find($importId) ?? throw new \DomainException('Import introuvable.');
        $n = count($imp['headers']);
        $clean = [];
        foreach ($mapping as $k => $col) {
            if (preg_match('/^[a-z0-9_]{1,40}$/', (string) $k) && $col !== '' && $col !== null && (int) $col >= 0 && (int) $col < $n) {
                $clean[(string) $k] = (int) $col;
            }
        }
        self::db()->update('serial_import_batches', ['mapping' => json_encode($clean), 'template_id' => $templateId ?: $imp['template_id']], 'id = :wid', ['wid' => $importId]);
    }

    /** Lignes [row_no, values, customer_id, product_id] à partir d'un rang (0-based). */
    public static function rows(int $importId, int $offset, int $limit): array
    {
        $out = [];
        foreach (self::db()->fetchAll('SELECT row_no, data, customer_id, product_id FROM serial_import_rows WHERE import_id = ? AND row_no > ? ORDER BY row_no LIMIT ' . max(1, min(5000, $limit)),
            [$importId, $offset]) as $r) {
            $out[] = ['row_no' => (int) $r['row_no'], 'values' => json_decode((string) $r['data'], true) ?: [], 'customer_id' => $r['customer_id'] ? (int) $r['customer_id'] : null,
                'product_id' => $r['product_id'] ? (int) $r['product_id'] : null];
        }
        return $out;
    }

    /** Données d'un enregistrement : champs du modèle remplis depuis la ligne (correspondance), sinon valeur par défaut. */
    public static function recordData(array $fields, array $mapping, ?array $row): array
    {
        $data = [];
        foreach ($fields as $k => $f) {
            $v = '';
            if ($row !== null && isset($mapping[$k])) {
                $v = (string) ($row['values'][$mapping[$k]] ?? '');
            }
            if ($v === '') {
                $v = (string) ($f['default'] ?? '');
            }
            if (($f['type'] ?? 'text') === 'date' && $v !== '') {
                $v = self::normalizeDate($v) ?? $v;
            }
            $data[$k] = mb_substr($v, 0, 500);
        }
        return $data;
    }

    /** JJ/MM/AAAA, AAAA-MM-JJ, JJ-MM-AAAA → AAAA-MM-JJ (sinon null). */
    public static function normalizeDate(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y < 100) {
                $y += 2000;
            }
        } else {
            return null;
        }
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** Champs obligatoires vides : liste des lignes en défaut (20 au maximum). */
    public static function missingRequired(int $importId, array $fields, array $mapping): array
    {
        $req = array_keys(array_filter($fields, static fn($f) => !empty($f['required']) && ($f['default'] ?? '') === ''));
        if (!$req) {
            return [];
        }
        $out = [];
        foreach ($req as $k) {
            if (!isset($mapping[$k])) {
                $out[] = 'Champ obligatoire « ' . $fields[$k]['label'] . ' » non relié à une colonne.';
            }
        }
        if ($out) {
            return $out;
        }
        $offset = 0;
        while (count($out) < 20) {
            $rows = self::rows($importId, $offset, 2000);
            if (!$rows) {
                break;
            }
            foreach ($rows as $r) {
                foreach ($req as $k) {
                    if (trim((string) ($r['values'][$mapping[$k]] ?? '')) === '') {
                        $out[] = 'Ligne ' . ($r['row_no'] + 1) . ' : « ' . $fields[$k]['label'] . ' » vide.';
                        if (count($out) >= 20) {
                            break 3;
                        }
                    }
                }
            }
            $offset = end($rows)['row_no'];
        }
        return $out;
    }

    public static function delete(int $id): void
    {
        if ((int) self::db()->fetchColumn("SELECT COUNT(*) FROM serial_production_batches WHERE import_id = ? AND status NOT IN ('cancelled')", [$id]) > 0) {
            throw new \DomainException('Import utilisé par un lot : il est conservé pour pouvoir régénérer les fichiers.');
        }
        self::db()->query('DELETE FROM serial_import_batches WHERE id = ?', [$id]);
    }

    /** Fichier .xlsx modèle avec une colonne par champ dynamique. */
    public static function templateXlsx(array $tpl, string $path): void
    {
        $headers = [];
        $sample = [];
        foreach ($tpl['fields'] as $f) {
            $headers[] = $f['label'];
            $sample[] = (string) ($f['sample'] ?: $f['default']);
        }
        if (!$headers) {
            throw new \DomainException('Ce modèle n\'a pas de champ dynamique.');
        }
        TableReader::writeXlsx($path, $headers, [$sample]);
    }
}
