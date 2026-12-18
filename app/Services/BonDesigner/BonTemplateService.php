<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Services\BonDesigner\Pdf\PdfWriter;

/**
 * Modèles de bons : validation stricte côté serveur, enregistrement en transaction (pages, éléments, champs),
 * synchronisation page 1 → page 2, duplication, import / export JSON, vérification de mise en page.
 * Règle intangible : un modèle a toujours exactement deux pages A5 (original puis duplicata).
 */
final class BonTemplateService
{
    public const ELEMENT_TYPES = ['text', 'image', 'rect', 'ellipse', 'line', 'icon', 'field', 'table', 'qrcode', 'barcode'];
    public const FIELD_TYPES = ['text', 'number', 'date', 'checkbox', 'dropdown', 'signature', 'image', 'qrcode', 'barcode', 'free_text', 'customer', 'shipping', 'payment'];
    public const COLUMN_TYPES = ['code', 'qty', 'designation', 'price', 'total', 'text', 'index'];
    public const MAX_ELEMENTS = 400;

    private static function db(): Database
    {
        return Database::instance();
    }

    // ------------------------------------------------------------------ Lecture

    public static function list(bool $archived = false): array
    {
        return self::db()->fetchAll('SELECT t.*, (SELECT COUNT(*) FROM bon_generated_documents d WHERE d.template_id = t.id) AS documents,
            (SELECT COUNT(*) FROM bon_template_elements e JOIN bon_template_pages p ON p.id = e.page_id WHERE p.template_id = t.id) AS elements
            FROM bon_templates t WHERE t.is_archived = ? ORDER BY t.updated_at DESC, t.id DESC', [$archived ? 1 : 0]);
    }

    /** Modèle complet (même structure que BonPresets::build), ou null. */
    public static function load(int $id): ?array
    {
        $t = self::db()->fetch('SELECT * FROM bon_templates WHERE id = ?', [$id]);
        if (!$t) {
            return null;
        }
        $tpl = ['id' => (int) $t['id'], 'name' => $t['name'], 'doc_type' => $t['doc_type'], 'description' => (string) $t['description'],
            'version' => (int) $t['version'], 'is_archived' => (bool) $t['is_archived'], 'updated_at' => $t['updated_at'] ?? $t['created_at'],
            'settings' => (json_decode((string) $t['settings'], true) ?: []) + ['safe_margin' => 5, 'grid' => 1, 'font' => 'sans'],
            'fields' => [], 'pages' => [], '_cache' => 't' . $t['id'] . 'v' . $t['version']];
        foreach (self::db()->fetchAll('SELECT * FROM bon_custom_fields WHERE template_id = ? ORDER BY sort_order, id', [$id]) as $f) {
            $cfg = json_decode((string) $f['config'], true) ?: [];
            $tpl['fields'][$f['field_key']] = $cfg + ['key' => $f['field_key'], 'type' => $f['type'], 'label' => $f['label'], 'required' => (bool) $f['required'],
                'visible' => (bool) $f['visible'], 'default' => (string) $f['default_value'], 'options' => json_decode((string) $f['options'], true) ?: [], 'show_on' => $f['show_on']];
        }
        foreach (self::db()->fetchAll('SELECT * FROM bon_template_pages WHERE template_id = ? ORDER BY page_no', [$id]) as $p) {
            $els = [];
            foreach (self::db()->fetchAll('SELECT * FROM bon_template_elements WHERE page_id = ? ORDER BY sort_order, id', [(int) $p['id']]) as $e) {
                $els[] = ['id' => $e['uid'], 'type' => $e['type'], 'name' => (string) $e['name'], 'x' => (float) $e['x'], 'y' => (float) $e['y'], 'w' => (float) $e['w'], 'h' => (float) $e['h'],
                    'show_on' => $e['show_on'], 'copy_specific' => (bool) $e['copy_specific'], 'locked' => (bool) $e['locked'], 'hidden' => (bool) $e['hidden'],
                    'props' => json_decode((string) $e['props'], true) ?: []];
            }
            $tpl['pages'][] = ['page_no' => (int) $p['page_no'], 'copy' => $p['copy_type'], 'label' => $p['label'], 'label_ar' => (string) $p['label_ar'],
                'accent' => $p['accent'], 'footer' => (string) $p['footer_text'], 'settings' => json_decode((string) $p['settings'], true) ?: [], 'elements' => $els];
        }
        return $tpl;
    }

    // ------------------------------------------------------------------ Validation

    private static function color(mixed $c, bool $allowNull = true): ?string
    {
        if ($c === null || $c === '' || $c === 'none') {
            return $allowNull ? null : '#000000';
        }
        $c = strtolower(trim((string) $c));
        if (in_array($c, ['brand', 'brand2', 'accent'], true) || preg_match('/^#[0-9a-f]{6}$/', $c)) {
            return $c;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $c, $m)) {
            return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }
        return $allowNull ? null : '#000000';
    }

    private static function num(mixed $v, float $min, float $max, float $def): float
    {
        if (!is_numeric($v)) {
            return $def;
        }
        return round(max($min, min($max, (float) $v)), 2);
    }

    private static function str(mixed $v, int $max): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        return mb_substr(str_replace("\r\n", "\n", $s), 0, $max);
    }

    private static function pick(mixed $v, array $allowed, string $def): string
    {
        return in_array($v, $allowed, true) ? (string) $v : $def;
    }

    private static function textStyle(array $p): array
    {
        return [
            'font' => self::pick($p['font'] ?? 'sans', ['sans', 'serif', 'mono'], 'sans'),
            'size' => self::num($p['size'] ?? 9, 3, 72, 9), 'bold' => !empty($p['bold']), 'italic' => !empty($p['italic']),
            'color' => self::color($p['color'] ?? '#222222', false), 'align' => self::pick($p['align'] ?? 'left', ['left', 'center', 'right', 'start'], 'left'),
            'valign' => self::pick($p['valign'] ?? 'top', ['top', 'middle', 'bottom'], 'top'), 'lh' => self::num($p['lh'] ?? 1.2, 0.8, 3, 1.2),
            'upper' => !empty($p['upper']), 'dir' => self::pick($p['dir'] ?? 'auto', ['auto', 'ltr', 'rtl'], 'auto'),
        ];
    }

    /** Nettoie et valide un modèle reçu du concepteur. Lève DomainException si la structure est invalide. */
    public static function normalize(array $in): array
    {
        $name = trim(self::str($in['name'] ?? '', 150));
        if ($name === '') {
            throw new \DomainException('Le nom du modèle est obligatoire.');
        }
        $docType = preg_match('/^[a-z_]{2,30}$/', (string) ($in['doc_type'] ?? '')) ? (string) $in['doc_type'] : 'commande';
        $set = (array) ($in['settings'] ?? []);
        $out = ['name' => $name, 'doc_type' => $docType, 'description' => self::str($in['description'] ?? '', 255),
            'settings' => ['safe_margin' => self::num($set['safe_margin'] ?? 5, 0, 20, 5), 'grid' => self::num($set['grid'] ?? 1, 0.5, 10, 1),
                'font' => self::pick($set['font'] ?? 'sans', ['sans', 'serif', 'mono'], 'sans')],
            'fields' => [], 'pages' => []];

        // Champs
        $fields = (array) ($in['fields'] ?? []);
        if (count($fields) > 120) {
            throw new \DomainException('Trop de champs (120 maximum).');
        }
        foreach ($fields as $k => $f) {
            if (!is_array($f)) {
                continue;
            }
            $key = (string) ($f['key'] ?? $k);
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
                throw new \DomainException('Identifiant de champ invalide : « ' . mb_substr($key, 0, 40) . ' » (lettres minuscules, chiffres, _).');
            }
            $type = (string) ($f['type'] ?? 'text');
            if (!in_array($type, self::FIELD_TYPES, true)) {
                throw new \DomainException('Type de champ inconnu : ' . mb_substr($type, 0, 20));
            }
            $def = ['key' => $key, 'type' => $type, 'label' => self::str($f['label'] ?? $key, 150), 'required' => !empty($f['required']),
                'visible' => !isset($f['visible']) || (bool) $f['visible'], 'default' => self::str($f['default'] ?? '', 1000),
                'options' => [], 'show_on' => self::pick($f['show_on'] ?? 'both', ['both', 'original', 'duplicate'], 'both')];
            foreach (array_slice((array) ($f['options'] ?? []), 0, 30) as $o) {
                $o = trim(self::str($o, 60));
                if ($o !== '') {
                    $def['options'][] = $o;
                }
            }
            if ($type === 'dropdown' && !$def['options']) {
                throw new \DomainException('La liste « ' . $def['label'] . ' » doit avoir au moins un choix.');
            }
            if (in_array($type, ['customer', 'shipping', 'payment'], true)) {
                $def['lines'] = [];
                foreach (array_slice((array) ($f['lines'] ?? []), 0, 8) as $l) {
                    if (!is_array($l)) {
                        continue;
                    }
                    $lk = (string) ($l['key'] ?? '');
                    $ll = trim(self::str($l['label'] ?? '', 60));
                    if ($ll === '' || !preg_match('/^[a-z][a-z0-9_]{0,29}$/', $lk)) {
                        continue;
                    }
                    $def['lines'][] = ['key' => $lk, 'label' => $ll];
                }
                if (!$def['lines']) {
                    throw new \DomainException('Le bloc « ' . $def['label'] . ' » doit avoir au moins une ligne.');
                }
            }
            if (in_array($type, ['qrcode', 'barcode'], true)) {
                $def['content'] = self::str($f['content'] ?? '{number}', 200) ?: '{number}';
            }
            if ($type === 'number') {
                $def['decimals'] = !empty($f['decimals']);
            }
            $out['fields'][$key] = $def;
        }

        // Pages : exactement deux
        $pages = array_values((array) ($in['pages'] ?? []));
        if (count($pages) !== 2) {
            throw new \DomainException('Un bon contient toujours exactement deux pages A5 : original (copie société) et duplicata (copie client).');
        }
        foreach ($pages as $i => $p) {
            $p = (array) $p;
            $copy = $i === 0 ? 'original' : 'duplicate';
            $label = trim(self::str($p['label'] ?? '', 120));
            if ($label === '') {
                $label = $i === 0 ? 'ORIGINAL — COPIE SOCIÉTÉ' : 'DUPLICATA — COPIE CLIENT';
            }
            $ps = (array) ($p['settings'] ?? []);
            $page = ['page_no' => $i + 1, 'copy' => $copy, 'label' => $label, 'label_ar' => trim(self::str($p['label_ar'] ?? '', 120)),
                'accent' => self::color($p['accent'] ?? 'brand', false), 'footer' => self::str($p['footer'] ?? '', 255),
                'settings' => ['watermark' => !empty($ps['watermark']), 'watermark_text' => self::str($ps['watermark_text'] ?? '', 30),
                    'watermark_color' => self::color($ps['watermark_color'] ?? null), 'bg' => self::color($ps['bg'] ?? null)],
                'elements' => []];
            $els = array_values((array) ($p['elements'] ?? []));
            if (count($els) > self::MAX_ELEMENTS) {
                throw new \DomainException('Trop d\'éléments sur la page ' . ($i + 1) . ' (' . self::MAX_ELEMENTS . ' maximum).');
            }
            $ids = [];
            foreach ($els as $e) {
                $e = self::element((array) $e, $out['fields']);
                if ($e === null) {
                    continue;
                }
                if (isset($ids[$e['id']])) {
                    $e['id'] = substr($e['id'], 0, 16) . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
                }
                $ids[$e['id']] = true;
                $page['elements'][] = $e;
            }
            $out['pages'][] = $page;
        }
        return $out;
    }

    private static function element(array $e, array $fields): ?array
    {
        $type = (string) ($e['type'] ?? '');
        if (!in_array($type, self::ELEMENT_TYPES, true)) {
            throw new \DomainException('Type d\'élément inconnu : ' . mb_substr($type, 0, 20));
        }
        $id = (string) ($e['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,24}$/', $id)) {
            $id = 'e' . bin2hex(random_bytes(5));
        }
        $p = (array) ($e['props'] ?? []);
        $out = ['id' => $id, 'type' => $type, 'name' => self::str($e['name'] ?? '', 80),
            'x' => self::num($e['x'] ?? 0, -20, 168, 0), 'y' => self::num($e['y'] ?? 0, -20, 230, 0),
            'w' => self::num($e['w'] ?? 10, 0.3, 200, 10), 'h' => self::num($e['h'] ?? 10, 0.3, 260, 10),
            'show_on' => self::pick($e['show_on'] ?? 'both', ['both', 'original', 'duplicate'], 'both'),
            'copy_specific' => !empty($e['copy_specific']), 'locked' => !empty($e['locked']), 'hidden' => !empty($e['hidden'])];
        $box = ['border' => self::color($p['border'] ?? null), 'border_w' => self::num($p['border_w'] ?? 0.3, 0, 5, 0.3), 'radius' => self::num($p['radius'] ?? 0, 0, 50, 0)];
        switch ($type) {
            case 'text':
                $props = ['text' => self::str($p['text'] ?? '', 2000)] + self::textStyle($p) + $box
                    + ['bg' => self::color($p['bg'] ?? null), 'pad' => self::num($p['pad'] ?? 0, 0, 20, 0), 'rot' => in_array((int) ($p['rot'] ?? 0), [0, 90, 180, 270], true) ? (int) ($p['rot'] ?? 0) : 0];
                break;
            case 'image':
                $src = (string) ($p['src'] ?? 'logo');
                if ($src !== 'logo' && !preg_match('/^asset:[a-f0-9]{32}\.(png|jpg|webp)$/', $src)) {
                    $src = 'logo';
                }
                $props = ['src' => $src, 'fit' => self::pick($p['fit'] ?? 'contain', ['contain', 'cover', 'stretch'], 'contain'),
                    'align' => self::pick($p['align'] ?? 'center', ['left', 'center', 'right'], 'center')] + $box;
                break;
            case 'rect':
                $props = ['fill' => self::color($p['fill'] ?? null), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 5, 0.3),
                    'radius' => self::num($p['radius'] ?? 0, 0, 50, 0), 'dash' => self::pick($p['dash'] ?? 'solid', ['solid', 'dashed', 'dotted'], 'solid')];
                break;
            case 'ellipse':
                $props = ['fill' => self::color($p['fill'] ?? null), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 5, 0.3)];
                break;
            case 'line':
                $props = ['stroke' => self::color($p['stroke'] ?? '#333333', false), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0.05, 5, 0.3),
                    'dash' => self::pick($p['dash'] ?? 'solid', ['solid', 'dashed', 'dotted'], 'solid'), 'orient' => self::pick($p['orient'] ?? 'h', ['h', 'v'], 'h')];
                break;
            case 'icon':
                $g = self::str($p['glyph'] ?? '★', 4);
                $props = ['glyph' => $g === '' ? '★' : $g, 'color' => self::color($p['color'] ?? 'accent', false)];
                break;
            case 'qrcode':
            case 'barcode':
                $props = ['content' => self::str($p['content'] ?? '{number}', 200) ?: '{number}', 'color' => self::color($p['color'] ?? '#000000', false), 'text' => !isset($p['text']) || !empty($p['text'])];
                break;
            case 'field':
                $key = (string) ($p['key'] ?? '');
                if (!isset($fields[$key])) {
                    return null; // champ supprimé : son emplacement disparaît
                }
                $props = ['key' => $key, 'label_pos' => self::pick($p['label_pos'] ?? 'left', ['left', 'top', 'none'], 'left'),
                    'label_size' => self::num($p['label_size'] ?? 7.5, 3, 30, 7.5), 'value_size' => self::num($p['value_size'] ?? 9, 3, 40, 9),
                    'label_bold' => !isset($p['label_bold']) || !empty($p['label_bold']), 'style' => self::pick($p['style'] ?? 'line', ['line', 'dotted', 'box', 'none'], 'line'),
                    'lines' => (int) self::num($p['lines'] ?? 1, 1, 12, 1), 'font' => self::pick($p['font'] ?? 'sans', ['sans', 'serif', 'mono'], 'sans'),
                    'color' => self::color($p['color'] ?? '#000000', false), 'label_color' => self::color($p['label_color'] ?? '#333333', false),
                    'line_color' => self::color($p['line_color'] ?? '#9aa0a6', false), 'bg' => self::color($p['bg'] ?? null),
                    'title_bg' => self::color($p['title_bg'] ?? 'accent'), 'title_color' => self::color($p['title_color'] ?? '#ffffff', false),
                    'radius' => self::num($p['radius'] ?? 1.2, 0, 20, 1.2), 'dash' => self::pick($p['dash'] ?? 'solid', ['solid', 'dashed', 'dotted'], 'solid'),
                    'border' => self::color($p['border'] ?? '#c5cad3'), 'show_options' => !empty($p['show_options'])];
                break;
            case 'table':
                $cols = [];
                foreach (array_slice((array) ($p['columns'] ?? []), 0, 10) as $c) {
                    if (!is_array($c)) {
                        continue;
                    }
                    $ck = (string) ($c['key'] ?? '');
                    $cols[] = ['key' => preg_match('/^[a-z][a-z0-9_]{0,29}$/', $ck) ? $ck : 'col' . (count($cols) + 1), 'label' => self::str($c['label'] ?? '', 60),
                        'type' => self::pick($c['type'] ?? 'text', self::COLUMN_TYPES, 'text'), 'w' => self::num($c['w'] ?? 10, 1, 100, 10),
                        'align' => self::pick($c['align'] ?? '', ['left', 'center', 'right', ''], '')];
                }
                if (!$cols) {
                    throw new \DomainException('Le tableau doit avoir au moins une colonne.');
                }
                $t = (array) ($p['totals'] ?? []);
                $labels = [];
                foreach (['subtotal', 'discount', 'tax', 'total', 'deposit', 'balance'] as $k) {
                    $labels[$k] = self::str($p['labels'][$k] ?? '', 40);
                }
                $props = ['columns' => $cols, 'rows' => (int) self::num($p['rows'] ?? 10, 1, 40, 10), 'row_h' => self::num($p['row_h'] ?? 6, 3, 30, 6),
                    'header_h' => self::num($p['header_h'] ?? 7, 3, 30, 7), 'header_bg' => self::color($p['header_bg'] ?? 'accent'), 'header_color' => self::color($p['header_color'] ?? '#ffffff', false),
                    'header_size' => self::num($p['header_size'] ?? 7, 3, 20, 7), 'size' => self::num($p['size'] ?? 8, 3, 20, 8), 'border' => self::color($p['border'] ?? '#8a9099', false),
                    'border_w' => self::num($p['border_w'] ?? 0.25, 0.05, 3, 0.25), 'stripe' => self::color($p['stripe'] ?? null), 'auto_calc' => !isset($p['auto_calc']) || !empty($p['auto_calc']),
                    'totals' => ['subtotal' => !empty($t['subtotal']), 'discount' => !empty($t['discount']), 'tax' => !empty($t['tax']), 'tax_rate' => self::num($t['tax_rate'] ?? 20, 0, 100, 20),
                        'total' => !empty($t['total']), 'deposit' => !empty($t['deposit']), 'balance' => !empty($t['balance'])],
                    'totals_w' => self::num($p['totals_w'] ?? 52, 25, 140, 52), 'currency' => self::str($p['currency'] ?? 'DH', 8), 'labels' => array_filter($labels, static fn($l) => $l !== ''),
                    'font' => self::pick($p['font'] ?? 'sans', ['sans', 'serif', 'mono'], 'sans'), 'radius' => 0, 'total_bg' => self::color($p['total_bg'] ?? 'accent'),
                    'row_lines' => self::pick($p['row_lines'] ?? 'solid', ['solid', 'dotted'], 'solid')];
                $out['h'] = BonRenderer::tableHeight($props);
                break;
            default:
                $props = [];
        }
        $out['props'] = $props;
        return $out;
    }

    // ------------------------------------------------------------------ Écriture

    /** Enregistre (création si $id null). Retourne l'identifiant. */
    public static function save(?int $id, array $in, ?int $expectedVersion = null): int
    {
        $tpl = self::normalize($in);
        return self::db()->transaction(function (Database $db) use ($id, $tpl, $expectedVersion): int {
            if ($id) {
                $cur = $db->fetch('SELECT id, version FROM bon_templates WHERE id = ? FOR UPDATE', [$id]);
                if (!$cur) {
                    throw new \DomainException('Modèle introuvable.');
                }
                if ($expectedVersion !== null && (int) $cur['version'] !== $expectedVersion) {
                    throw new \DomainException('Ce modèle a été modifié entre-temps (version ' . $cur['version'] . '). Rechargez la page pour récupérer la dernière version.');
                }
                $db->update('bon_templates', ['name' => $tpl['name'], 'doc_type' => $tpl['doc_type'], 'description' => $tpl['description'] ?: null,
                    'settings' => json_encode($tpl['settings']), 'version' => (int) $cur['version'] + 1, 'updated_by' => Auth::id()], 'id = :wid', ['wid' => $id]);
                $db->query('DELETE FROM bon_custom_fields WHERE template_id = ?', [$id]);
                $db->query('DELETE FROM bon_template_pages WHERE template_id = ?', [$id]);
            } else {
                $id = $db->insert('bon_templates', ['name' => $tpl['name'], 'doc_type' => $tpl['doc_type'], 'description' => $tpl['description'] ?: null,
                    'settings' => json_encode($tpl['settings']), 'version' => 1, 'created_by' => Auth::id(), 'updated_by' => Auth::id()]);
            }
            $i = 0;
            foreach ($tpl['fields'] as $f) {
                $cfg = array_diff_key($f, array_flip(['key', 'type', 'label', 'required', 'visible', 'default', 'options', 'show_on']));
                $db->insert('bon_custom_fields', ['template_id' => $id, 'field_key' => $f['key'], 'type' => $f['type'], 'label' => $f['label'], 'required' => $f['required'] ? 1 : 0,
                    'visible' => $f['visible'] ? 1 : 0, 'default_value' => $f['default'], 'options' => json_encode($f['options'], JSON_UNESCAPED_UNICODE),
                    'show_on' => $f['show_on'], 'config' => json_encode($cfg, JSON_UNESCAPED_UNICODE), 'sort_order' => $i++]);
            }
            foreach ($tpl['pages'] as $p) {
                $pid = $db->insert('bon_template_pages', ['template_id' => $id, 'page_no' => $p['page_no'], 'copy_type' => $p['copy'], 'label' => $p['label'],
                    'label_ar' => $p['label_ar'] ?: null, 'accent' => $p['accent'], 'footer_text' => $p['footer'] ?: null, 'settings' => json_encode($p['settings'], JSON_UNESCAPED_UNICODE)]);
                $order = 0;
                foreach (array_chunk($p['elements'], 100) as $chunk) {
                    $sql = [];
                    $prm = [];
                    foreach ($chunk as $e) {
                        $sql[] = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
                        array_push($prm, $pid, $e['id'], $e['type'], $e['name'] ?: null, $order++, $e['x'], $e['y'], $e['w'], $e['h'],
                            $e['show_on'], $e['copy_specific'] ? 1 : 0, $e['locked'] ? 1 : 0, $e['hidden'] ? 1 : 0, json_encode($e['props'], JSON_UNESCAPED_UNICODE));
                    }
                    $db->query('INSERT INTO bon_template_elements (page_id, uid, type, name, sort_order, x, y, w, h, show_on, copy_specific, locked, hidden, props) VALUES ' . implode(',', $sql), $prm);
                }
            }
            return $id;
        });
    }

    public static function createFromPreset(string $code, ?string $name = null): int
    {
        $tpl = BonPresets::build($code);
        $tpl['settings']['safe_margin'] = max(0.0, min(20.0, (float) \App\Core\Settings::get('bon_safe_margin', 5)));
        if ($name) {
            $tpl['name'] = $name;
        }
        $id = self::save(null, $tpl);
        AuditLog::log('create', 'bon_designer', 'bon_template', $id, 'Modèle de bon créé depuis la bibliothèque : ' . $tpl['name']);
        return $id;
    }

    public static function duplicate(int $id): int
    {
        $tpl = self::load($id) ?? throw new \DomainException('Modèle introuvable.');
        $tpl['name'] = mb_substr($tpl['name'] . ' (copie)', 0, 150);
        $new = self::save(null, $tpl);
        AuditLog::log('create', 'bon_designer', 'bon_template', $new, 'Modèle dupliqué depuis « ' . $tpl['name'] . ' »');
        return $new;
    }

    public static function archive(int $id, bool $archived): void
    {
        self::db()->update('bon_templates', ['is_archived' => $archived ? 1 : 0], 'id = :wid', ['wid' => $id]);
        AuditLog::log('update', 'bon_designer', 'bon_template', $id, $archived ? 'Modèle archivé' : 'Modèle restauré');
    }

    /** Suppression définitive : seulement si aucun bon n'a été généré avec ce modèle. */
    public static function delete(int $id): void
    {
        $used = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE template_id = ?', [$id]);
        if ($used) {
            throw new \DomainException('Ce modèle a servi à ' . $used . ' bon(s) : archivez-le plutôt que de le supprimer.');
        }
        self::db()->query('DELETE FROM bon_templates WHERE id = ?', [$id]);
        AuditLog::log('delete', 'bon_designer', 'bon_template', $id, 'Modèle de bon supprimé');
    }

    /**
     * Synchronise la mise en page : la page 2 reprend les éléments de la page 1 (positions, styles),
     * sauf les éléments propres à chaque copie (libellé de copie, pied…). Les réglages de page (libellé, couleur,
     * pied, filigrane) et la visibilité propre à la page 2 sont conservés.
     */
    public static function syncLayout(array $tpl): array
    {
        $p1 = $tpl['pages'][0]['elements'] ?? [];
        $p2 = $tpl['pages'][1]['elements'] ?? [];
        $hidden2 = [];
        foreach ($p2 as $e) {
            $hidden2[$e['id']] = !empty($e['hidden']);
        }
        $out = [];
        foreach ($p1 as $e) {
            if (!empty($e['copy_specific'])) {
                continue;
            }
            if (isset($hidden2[$e['id']])) {
                $e['hidden'] = $hidden2[$e['id']];
            }
            $out[] = $e;
        }
        foreach ($p2 as $e) {
            if (!empty($e['copy_specific'])) {
                $out[] = $e;
            }
        }
        $tpl['pages'][1]['elements'] = $out;
        return $tpl;
    }

    // ------------------------------------------------------------------ Import / export

    public static function export(int $id): array
    {
        $tpl = self::load($id) ?? throw new \DomainException('Modèle introuvable.');
        $assets = [];
        foreach ($tpl['pages'] as $p) {
            foreach ($p['elements'] as $e) {
                if ($e['type'] === 'image' && str_starts_with((string) ($e['props']['src'] ?? ''), 'asset:') && !isset($assets[$e['props']['src']])) {
                    $assets[$e['props']['src']] = BonAssets::dataUri($e['props']['src']);
                }
            }
        }
        unset($tpl['id'], $tpl['_cache'], $tpl['is_archived'], $tpl['updated_at']);
        return ['format' => 'hoc-bon-designer', 'format_version' => 1, 'exported_at' => date('c'), 'template' => $tpl, 'assets' => array_filter($assets)];
    }

    public static function import(string $json): int
    {
        if (strlen($json) > 20 * 1024 * 1024) {
            throw new \DomainException('Fichier trop volumineux.');
        }
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'hoc-bon-designer' || !is_array($data['template'] ?? null)) {
            throw new \DomainException('Fichier non reconnu : exportez un modèle depuis Bon Designer (format JSON).');
        }
        $tpl = $data['template'];
        $map = [];
        foreach ((array) ($data['assets'] ?? []) as $old => $uri) {
            if (is_string($old) && is_string($uri)) {
                $new = BonAssets::fromData($uri);
                if ($new) {
                    $map[$old] = $new;
                }
            }
        }
        foreach ($tpl['pages'] ?? [] as $pi => $p) {
            foreach ($p['elements'] ?? [] as $ei => $e) {
                if (($e['type'] ?? '') === 'image') {
                    $src = (string) ($e['props']['src'] ?? 'logo');
                    $tpl['pages'][$pi]['elements'][$ei]['props']['src'] = $map[$src] ?? ($src === 'logo' ? 'logo' : 'logo');
                }
            }
        }
        $tpl['name'] = mb_substr((string) ($tpl['name'] ?? 'Modèle importé'), 0, 140) . ' (import)';
        $id = self::save(null, $tpl);
        AuditLog::log('create', 'bon_designer', 'bon_template', $id, 'Modèle de bon importé');
        return $id;
    }

    // ------------------------------------------------------------------ Vérification

    /**
     * Vérifie la mise en page : éléments hors page (erreur), hors marge de sécurité (avertissement),
     * numéro absent d'une page (erreur), texte qui déborde, image absente ou en basse résolution.
     * @return list<array{level:string,page:int,id:?string,message:string}>
     */
    public static function check(array $tpl): array
    {
        $issues = [];
        $safe = (float) ($tpl['settings']['safe_margin'] ?? 5);
        $company = BonCompany::profile();
        foreach ($tpl['pages'] as $pi => $p) {
            $pageNo = $pi + 1;
            $hasNumber = false;
            $hasCopy = !empty($p['settings']['watermark']);
            $renderer = new BonRenderer(new PdfWriter('check'));
            $vis = $renderer->visibleElements($tpl, $p, $pi === 0 ? 'original' : 'duplicate');
            foreach ($vis as $e) {
                $label = $e['name'] ?: $e['type'];
                $x2 = $e['x'] + $e['w'];
                $y2 = $e['y'] + $e['h'];
                if ($e['x'] < -0.01 || $e['y'] < -0.01 || $x2 > BonRenderer::W + 0.01 || $y2 > BonRenderer::H + 0.01) {
                    $issues[] = ['level' => 'error', 'page' => $pageNo, 'id' => $e['id'], 'message' => '« ' . $label . ' » dépasse de la page A5 : il serait coupé à l\'impression.'];
                } elseif (in_array($e['type'], ['text', 'field', 'table', 'qrcode', 'barcode', 'image', 'icon'], true)
                    && ($e['x'] < $safe - 0.01 || $e['y'] < $safe - 0.01 || $x2 > BonRenderer::W - $safe + 0.01 || $y2 > BonRenderer::H - $safe + 0.01)) {
                    $issues[] = ['level' => 'warning', 'page' => $pageNo, 'id' => $e['id'], 'message' => '« ' . $label . ' » est dans la marge de sécurité (' . $safe . ' mm) : risque de coupe sur certaines imprimantes.'];
                }
                $content = json_encode($e['props'], JSON_UNESCAPED_UNICODE);
                if (str_contains($content, '{number}') || ($e['type'] === 'field' && in_array($tpl['fields'][$e['props']['key']]['type'] ?? '', ['qrcode', 'barcode'], true)
                    && str_contains((string) ($tpl['fields'][$e['props']['key']]['content'] ?? ''), '{number}'))) {
                    $hasNumber = true;
                }
                if (str_contains($content, '{copy_label')) {
                    $hasCopy = true;
                }
            }
            if (!$hasNumber) {
                $issues[] = ['level' => 'error', 'page' => $pageNo, 'id' => null, 'message' => 'Le numéro du bon ({number}) n\'apparaît pas sur la page ' . $pageNo . '.'];
            }
            if (!$hasCopy) {
                $issues[] = ['level' => 'warning', 'page' => $pageNo, 'id' => null, 'message' => 'Aucun indicateur de copie ({copy_label} ou filigrane) sur la page ' . $pageNo . '.'];
            }
            // Rendu d'essai pour les débordements et images
            $renderer->pageContent($tpl, $pi, ['company' => $company, 'number' => 'BC-0000', 'page' => $pageNo, 'pages' => 2, 'data' => null]);
            foreach ($renderer->warnings() as $w) {
                [$kind, $id] = array_pad(explode(':', $w, 3), 2, null);
                $name = self::elementName($tpl, $pi, (string) $id);
                $msg = match ($kind) {
                    'overflow' => '« ' . $name . ' » : le texte dépasse de son cadre.',
                    'image' => '« ' . $name . ' » : image introuvable.',
                    'lowres' => '« ' . $name . ' » : image en basse résolution (' . (explode(':', $w)[2] ?? '?') . ' ppp à cette taille ; 300 ppp conseillés).',
                    default => $w,
                };
                $issues[] = ['level' => 'warning', 'page' => $pageNo, 'id' => $id, 'message' => $msg];
            }
        }
        return $issues;
    }

    private static function elementName(array $tpl, int $pi, string $id): string
    {
        foreach ($tpl['pages'][$pi]['elements'] ?? [] as $e) {
            if ($e['id'] === $id) {
                return ($e['name'] ?? '') ?: $e['type'];
            }
        }
        return $id;
    }

    /** Assure un modèle de départ et lie la série par défaut (première ouverture du module). */
    public static function ensureStarter(): void
    {
        if ((int) self::db()->fetchColumn('SELECT COUNT(*) FROM bon_templates') > 0) {
            return;
        }
        $id = self::createFromPreset('commande');
        self::db()->query('UPDATE bon_numbering_series SET template_id = ? WHERE template_id IS NULL', [$id]);
    }
}
