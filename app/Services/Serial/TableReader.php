<?php
declare(strict_types=1);

namespace App\Services\Serial;

/**
 * Lecture de tableaux pour les données variables : Excel (.xlsx, première feuille) et CSV
 * (séparateur ; , tabulation ou | détecté, UTF-8 avec ou sans BOM, sinon Windows-1252 converti).
 * Les dates Excel (formats date intégrés ou personnalisés) sont rendues en AAAA-MM-JJ.
 * Écriture d'un .xlsx simple (modèle d'import à remplir). Aucune bibliothèque externe : ZipArchive + XMLReader.
 */
final class TableReader
{
    public const MAX_ROWS = 100000;
    public const MAX_COLS = 60;

    /** @return array{headers:string[], rows:array<int,array<int,string>>} */
    public static function read(string $path, string $ext): array
    {
        $ext = strtolower($ext);
        $t = match ($ext) {
            'xlsx' => self::xlsx($path),
            'csv', 'txt' => self::csv($path),
            default => throw new \DomainException('Format non pris en charge : .xlsx ou .csv attendu.'),
        };
        // Lignes vides retirées, en-têtes uniques et non vides
        $rows = array_values(array_filter($t, static fn($r) => implode('', array_map('trim', $r)) !== ''));
        if (!$rows) {
            throw new \DomainException('Le fichier est vide.');
        }
        $headers = array_shift($rows);
        $n = min(self::MAX_COLS, max(count($headers), ...array_map('count', $rows ?: [[]])));
        $seen = [];
        $h = [];
        for ($i = 0; $i < $n; $i++) {
            $name = trim((string) ($headers[$i] ?? ''));
            $name = $name === '' ? 'Colonne ' . ($i + 1) : mb_substr($name, 0, 60);
            $base = $name;
            $k = 2;
            while (isset($seen[mb_strtolower($name)])) {
                $name = $base . ' (' . $k++ . ')';
            }
            $seen[mb_strtolower($name)] = true;
            $h[] = $name;
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \DomainException('Trop de lignes : ' . self::MAX_ROWS . ' au maximum par import.');
        }
        $out = [];
        foreach ($rows as $r) {
            $line = [];
            for ($i = 0; $i < $n; $i++) {
                $line[] = mb_substr(trim((string) ($r[$i] ?? '')), 0, 500);
            }
            $out[] = $line;
        }
        return ['headers' => $h, 'rows' => $out];
    }

    // ------------------------------------------------------------------ CSV

    private static function csv(string $path): array
    {
        $raw = (string) file_get_contents($path);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = (string) mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = (string) mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($raw, "\n") ?: '';
        $best = ';';
        $max = -1;
        foreach ([';', ',', "\t", '|'] as $d) {
            $c = substr_count($first, $d);
            if ($c > $max) {
                $max = $c;
                $best = $d;
            }
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $raw);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, $best, '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_map(static fn($v) => (string) $v, $r);
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($fh);
        return $rows;
    }

    // ------------------------------------------------------------------ XLSX

    private static function xlsx(string $path): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \DomainException('L\'extension PHP zip est nécessaire pour lire les fichiers Excel ; enregistrez le fichier en CSV.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \DomainException('Fichier Excel illisible ou endommagé.');
        }
        try {
            $sheetPath = self::firstSheet($zip);
            $shared = self::sharedStrings($zip);
            $dateStyles = self::dateStyles($zip);
            $xml = $zip->getFromName($sheetPath);
            if ($xml === false) {
                throw new \DomainException('Feuille introuvable dans le classeur.');
            }
            $r = new \XMLReader();
            $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
            $rows = [];
            $row = null;
            $col = 0;
            $type = '';
            $style = 0;
            $val = null;
            $rowNo = 0;
            while ($r->read()) {
                if ($r->nodeType === \XMLReader::ELEMENT) {
                    switch ($r->localName) {
                        case 'row':
                            $row = [];
                            $rowNo = (int) $r->getAttribute('r') ?: $rowNo + 1;
                            break;
                        case 'c':
                            $ref = (string) $r->getAttribute('r');
                            $col = $ref !== '' ? self::colIndex($ref) : count($row ?? []);
                            $type = (string) $r->getAttribute('t');
                            $style = (int) $r->getAttribute('s');
                            $val = '';
                            if ($r->isEmptyElement && $row !== null) {
                                $row[$col] = '';
                            }
                            break;
                        case 'v':
                            $val = $r->readString();
                            break;
                        case 't':
                            if ($type === 'inlineStr') {
                                $val .= $r->readString();
                            }
                            break;
                    }
                } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                    if ($r->localName === 'c' && $row !== null && $col < self::MAX_COLS) {
                        $row[$col] = self::cell((string) $val, $type, $style, $shared, $dateStyles);
                    } elseif ($r->localName === 'row' && $row !== null) {
                        if ($row) {
                            $max = max(array_keys($row));
                            $line = [];
                            for ($i = 0; $i <= $max; $i++) {
                                $line[] = $row[$i] ?? '';
                            }
                            // Ligne sautée dans le fichier : conservée vide pour garder l'ordre
                            while (count($rows) < $rowNo - 1 && count($rows) < self::MAX_ROWS + 1) {
                                $rows[] = [];
                            }
                            $rows[] = $line;
                        }
                        if (count($rows) > self::MAX_ROWS + 1) {
                            break;
                        }
                        $row = null;
                    }
                }
            }
            $r->close();
            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function firstSheet(\ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $w = @simplexml_load_string($wb, \SimpleXMLElement::class, LIBXML_NONET);
            $rl = @simplexml_load_string($rels, \SimpleXMLElement::class, LIBXML_NONET);
            if ($w && $rl) {
                $sheet = $w->sheets->sheet[0] ?? null;
                $rid = $sheet ? (string) ($sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '') : '';
                foreach ($rl->Relationship as $rel) {
                    if ((string) $rel['Id'] === $rid) {
                        $t = ltrim((string) $rel['Target'], '/');
                        return str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
                    }
                }
            }
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private static function sharedStrings(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $out = [];
        $r = new \XMLReader();
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $cur = null;
        $inRph = false;
        while ($r->read()) {
            if ($r->nodeType === \XMLReader::ELEMENT) {
                if ($r->localName === 'si') {
                    $cur = '';
                } elseif ($r->localName === 'rPh') {
                    $inRph = true;
                } elseif ($r->localName === 't' && $cur !== null && !$inRph) {
                    $cur .= $r->readString();
                }
            } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                if ($r->localName === 'si') {
                    $out[] = (string) $cur;
                    $cur = null;
                } elseif ($r->localName === 'rPh') {
                    $inRph = false;
                }
            }
        }
        return $out;
    }

    /** Index des styles de cellule qui sont des dates. */
    private static function dateStyles(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');
        if ($xml === false) {
            return [];
        }
        $s = @simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        if (!$s) {
            return [];
        }
        $custom = [];
        foreach ($s->numFmts->numFmt ?? [] as $f) {
            $code = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $f['formatCode']) ?? '');
            if (preg_match('/[dy]/', $code) || (str_contains($code, 'm') && !str_contains($code, '0'))) {
                $custom[(int) $f['numFmtId']] = true;
            }
        }
        $out = [];
        $i = 0;
        foreach ($s->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || isset($custom[$id])) {
                $out[$i] = true;
            }
            $i++;
        }
        return $out;
    }

    private static function cell(string $v, string $type, int $style, array $shared, array $dateStyles): string
    {
        if ($type === 's') {
            return (string) ($shared[(int) $v] ?? '');
        }
        if ($type === 'b') {
            return $v === '1' ? '1' : '0';
        }
        if ($type === '' || $type === 'n') {
            if ($v !== '' && is_numeric($v) && isset($dateStyles[$style])) {
                $f = (float) $v;
                $days = (int) floor($f);
                $ts = ($days - 25569) * 86400;
                $date = gmdate('Y-m-d', $ts);
                $secs = (int) round(($f - $days) * 86400);
                return $secs > 0 && $days > 0 ? $date . ' ' . gmdate('H:i', $secs) : ($days > 0 ? $date : gmdate('H:i', $secs));
            }
            // 12345.0 → 12345 ; évite l'écriture scientifique des grands entiers (codes EAN)
            if ($v !== '' && is_numeric($v)) {
                if (preg_match('/^-?\d+$/', $v)) {
                    return $v;
                }
                $f = (float) $v;
                if (floor($f) === $f && abs($f) < 1e15) {
                    return number_format($f, 0, '.', '');
                }
                return rtrim(rtrim(number_format($f, 10, '.', ''), '0'), '.');
            }
        }
        return $v;
    }

    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', strtoupper($ref)) ?? 'A';
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }
        return $n - 1;
    }

    private static function colName(int $i): string
    {
        $s = '';
        $i++;
        while ($i > 0) {
            $m = ($i - 1) % 26;
            $s = chr(65 + $m) . $s;
            $i = intdiv($i - 1, 26);
        }
        return $s;
    }

    /** Écrit un .xlsx (une feuille, textes en chaînes en ligne ; nombres entiers courts en nombres). */
    public static function writeXlsx(string $path, array $headers, array $rows, string $sheetName = 'Données'): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \DomainException('L\'extension PHP zip est nécessaire pour écrire un fichier Excel.');
        }
        $esc = static fn(string $s): string => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach (array_merge([$headers], $rows) as $ri => $r) {
            $sheet .= '<row r="' . ($ri + 1) . '">';
            foreach (array_values($r) as $ci => $v) {
                $ref = self::colName($ci) . ($ri + 1);
                $v = (string) $v;
                if ($ri > 0 && preg_match('/^-?[1-9]\d{0,9}$/', $v)) {
                    $sheet .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
                } else {
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"' . ($ri === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \DomainException('Écriture du fichier Excel impossible.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $esc(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
    }
}
