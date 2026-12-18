<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Auth;
use App\Core\Database;

/**
 * Modèles de tickets / cartes : mise en page en JSON structuré (millimètres, origine en haut à gauche du format fini),
 * une ou deux faces, souche détachable, champs dynamiques. Enregistrement versionné (pas d'écrasement concurrent).
 */
final class SerialTemplates
{
    public const ELEMENT_TYPES = ['text', 'serial', 'field', 'image', 'rect', 'ellipse', 'line', 'icon', 'qrcode', 'barcode'];
    public const FIELD_TYPES = ['text', 'number', 'date', 'money'];
    public const ECC = ['L', 'M', 'Q', 'H'];
    public const POLICIES = ['single_use', 'redeem', 'multi'];
    public const SIZES = [
        'a7' => ['A7', 74, 105], 'a6' => ['A6', 105, 148], 'a5' => ['A5', 148, 210], 'a4' => ['A4', 210, 297],
        'business' => ['Carte de visite', 85, 55], 'cr80' => ['Carte plastique CR80', 85.6, 53.98], 'dl' => ['DL (1/3 A4)', 210, 99],
    ];
    /** Placeholders variables d'une copie à l'autre (les autres sont constants dans un lot). */
    public const DYNAMIC = '/\{(serial|seq|number|token|verify_url|code|field\.[a-z0-9_]+)\}/i';

    private static function db(): Database
    {
        return Database::instance();
    }

    // ------------------------------------------------------------------ Normalisation

    private static function num(mixed $v, float $min, float $max, float $def): float
    {
        if (!is_numeric($v)) {
            return $def;
        }
        return round(max($min, min($max, (float) $v)), 3);
    }

    private static function str(mixed $v, int $max): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        return mb_substr($s, 0, $max);
    }

    private static function color(mixed $v, bool $nullable = true): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || $v === 'none' || $v === 'transparent') {
            return $nullable ? null : '#000000';
        }
        if (in_array($v, ['brand', 'brand2'], true)) {
            return $v;
        }
        return preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : ($nullable ? null : '#000000');
    }

    private static function pick(mixed $v, array $allowed, string $def): string
    {
        return in_array($v, $allowed, true) ? (string) $v : $def;
    }

    private static function textStyle(array $p, array $def = []): array
    {
        return [
            'font' => self::pick($p['font'] ?? ($def['font'] ?? 'sans'), ['sans', 'serif', 'mono'], 'sans'),
            'size' => self::num($p['size'] ?? ($def['size'] ?? 9), 3, 200, 9),
            'bold' => !empty($p['bold'] ?? ($def['bold'] ?? false)),
            'italic' => !empty($p['italic'] ?? false),
            'color' => self::color($p['color'] ?? ($def['color'] ?? '#1a1a1a'), false),
            'align' => self::pick($p['align'] ?? ($def['align'] ?? 'left'), ['left', 'center', 'right', 'start'], 'left'),
            'valign' => self::pick($p['valign'] ?? ($def['valign'] ?? 'top'), ['top', 'middle', 'bottom'], 'top'),
            'lh' => self::num($p['lh'] ?? 1.2, 0.8, 3, 1.2),
            'upper' => !empty($p['upper']),
            'fit' => !empty($p['fit'] ?? ($def['fit'] ?? false)),
            'dir' => self::pick($p['dir'] ?? 'auto', ['auto', 'ltr', 'rtl'], 'auto'),
            'pad' => self::num($p['pad'] ?? 0, 0, 20, 0),
            'rot' => (int) self::pick((string) ($p['rot'] ?? '0'), ['0', '90', '180', '270'], '0'),
            'bg' => self::color($p['bg'] ?? null),
            'border' => self::color($p['border'] ?? null),
            'border_w' => self::num($p['border_w'] ?? 0.3, 0, 5, 0.3),
            'radius' => self::num($p['radius'] ?? 0, 0, 50, 0),
        ];
    }

    public static function element(array $e): array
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
        $out = ['id' => $id, 'type' => $type, 'name' => self::str($e['name'] ?? '', 60),
            'x' => self::num($e['x'] ?? 0, -50, 500, 0), 'y' => self::num($e['y'] ?? 0, -50, 500, 0),
            'w' => self::num($e['w'] ?? 10, 0.3, 520, 10), 'h' => self::num($e['h'] ?? 10, 0.3, 520, 10),
            'locked' => !empty($e['locked']), 'hidden' => !empty($e['hidden']),
            'group' => preg_match('/^[A-Za-z0-9_-]{1,24}$/', (string) ($e['group'] ?? '')) ? (string) $e['group'] : null];
        $props = match ($type) {
            'text' => ['text' => self::str($p['text'] ?? '', 2000)] + self::textStyle($p),
            'serial' => ['text' => self::str($p['text'] ?? '{serial}', 200) ?: '{serial}'] + self::textStyle($p, ['font' => 'mono', 'bold' => true, 'size' => 12, 'fit' => true]),
            'field' => ['text' => self::str($p['text'] ?? '{field.name}', 500) ?: '{field.name}'] + self::textStyle($p, ['fit' => true]),
            'image' => ['src' => preg_match('/^(logo|asset:[a-f0-9]{32}\.(png|jpg|webp))$/', (string) ($p['src'] ?? 'logo')) ? (string) $p['src'] : 'logo',
                'fit' => self::pick($p['fit'] ?? 'contain', ['contain', 'cover', 'stretch'], 'contain'), 'align' => self::pick($p['align'] ?? 'center', ['left', 'center', 'right'], 'center'),
                'border' => self::color($p['border'] ?? null), 'border_w' => self::num($p['border_w'] ?? 0.3, 0, 5, 0.3), 'radius' => self::num($p['radius'] ?? 0, 0, 50, 0)],
            'rect' => ['fill' => self::color($p['fill'] ?? '#eef2f8'), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 10, 0.3),
                'radius' => self::num($p['radius'] ?? 0, 0, 100, 0), 'dash' => self::pick($p['dash'] ?? 'solid', ['solid', 'dashed', 'dotted'], 'solid')],
            'ellipse' => ['fill' => self::color($p['fill'] ?? '#eef2f8'), 'stroke' => self::color($p['stroke'] ?? null), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0, 10, 0.3)],
            'line' => ['stroke' => self::color($p['stroke'] ?? '#333333', false), 'stroke_w' => self::num($p['stroke_w'] ?? 0.3, 0.05, 10, 0.3),
                'orient' => self::pick($p['orient'] ?? 'h', ['h', 'v'], 'h'), 'dash' => self::pick($p['dash'] ?? 'solid', ['solid', 'dashed', 'dotted'], 'solid')],
            'icon' => ['glyph' => self::str($p['glyph'] ?? '★', 4) ?: '★', 'color' => self::color($p['color'] ?? 'brand', false)],
            'qrcode' => ['content' => self::str($p['content'] ?? '{verify_url}', 600) ?: '{verify_url}', 'ecc' => self::pick($p['ecc'] ?? 'M', self::ECC, 'M'),
                'color' => self::color($p['color'] ?? '#000000', false), 'bg' => self::color($p['bg'] ?? '#ffffff'), 'quiet' => (int) self::num($p['quiet'] ?? 2, 0, 4, 2),
                'k_black' => !isset($p['k_black']) || !empty($p['k_black'])],
            'barcode' => ['symbology' => self::pick($p['symbology'] ?? 'code128', array_keys(Barcode::TYPES), 'code128'), 'content' => self::str($p['content'] ?? '{serial}', 100) ?: '{serial}',
                'text' => !isset($p['text']) || !empty($p['text']), 'quiet' => !isset($p['quiet']) || !empty($p['quiet']), 'color' => self::color($p['color'] ?? '#000000', false),
                'bg' => self::color($p['bg'] ?? '#ffffff'), 'k_black' => !isset($p['k_black']) || !empty($p['k_black'])],
        };
        $out['props'] = $props;
        return $out;
    }

    /** Modèle complet normalisé. */
    public static function normalize(array $in): array
    {
        $w = self::num($in['w'] ?? 85.6, 10, 450, 85.6);
        $h = self::num($in['h'] ?? 53.98, 10, 450, 53.98);
        $s = (array) ($in['settings'] ?? []);
        $stub = (array) ($s['stub'] ?? []);
        $settings = [
            'bleed' => self::num($s['bleed'] ?? 2, 0, 10, 2),
            'safe' => self::num($s['safe'] ?? 3, 0, 20, 3),
            'radius' => self::num($s['radius'] ?? 0, 0, 30, 0),
            'double' => !empty($s['double']),
            'grid' => self::num($s['grid'] ?? 1, 0.5, 20, 1),
            'stub' => [
                'enabled' => !empty($stub['enabled']),
                'side' => self::pick($stub['side'] ?? 'right', ['left', 'right', 'top', 'bottom'], 'right'),
                'size' => self::num($stub['size'] ?? 40, 5, 300, 40),
                'perforation' => !isset($stub['perforation']) || !empty($stub['perforation']),
            ],
            'verify' => !isset($s['verify']) || !empty($s['verify']),
            'policy' => self::pick($s['policy'] ?? 'single_use', self::POLICIES, 'single_use'),
            'expiry_field' => preg_match('/^[a-z0-9_]{1,40}$/', (string) ($s['expiry_field'] ?? '')) ? (string) $s['expiry_field'] : '',
            'fold' => self::pick($s['fold'] ?? 'none', ['none', 'h', 'v'], 'none'),
        ];
        if ($settings['stub']['enabled']) {
            $max = in_array($settings['stub']['side'], ['left', 'right'], true) ? $w - 5 : $h - 5;
            $settings['stub']['size'] = min($settings['stub']['size'], $max);
        }
        $fields = [];
        foreach ((array) ($in['fields'] ?? []) as $k => $f) {
            $f = (array) $f;
            $key = strtolower((string) ($f['key'] ?? (is_string($k) ? $k : '')));
            $key = preg_replace('/[^a-z0-9_]/', '_', $key) ?? '';
            if ($key === '' || strlen($key) > 40 || isset($fields[$key])) {
                continue;
            }
            $fields[$key] = ['key' => $key, 'label' => self::str($f['label'] ?? $key, 80) ?: $key, 'label_ar' => self::str($f['label_ar'] ?? '', 80),
                'type' => self::pick($f['type'] ?? 'text', self::FIELD_TYPES, 'text'), 'default' => self::str($f['default'] ?? '', 255),
                'sample' => self::str($f['sample'] ?? '', 255), 'required' => !empty($f['required'])];
            if (count($fields) >= 40) {
                break;
            }
        }
        $sides = [];
        $rawSides = array_values((array) ($in['sides'] ?? []));
        for ($i = 0; $i < 2; $i++) {
            $sd = (array) ($rawSides[$i] ?? []);
            $els = [];
            $seen = [];
            foreach (array_values((array) ($sd['elements'] ?? [])) as $e) {
                $el = self::element((array) $e);
                while (isset($seen[$el['id']])) {
                    $el['id'] = 'e' . bin2hex(random_bytes(5));
                }
                $seen[$el['id']] = true;
                $els[] = $el;
                if (count($els) > 300) {
                    throw new \DomainException('300 éléments au maximum par face.');
                }
            }
            $bgImg = (string) ($sd['bg_image'] ?? '');
            $sides[] = ['bg' => self::color($sd['bg'] ?? null), 'bg_image' => preg_match('/^asset:[a-f0-9]{32}\.(png|jpg|webp)$/', $bgImg) ? $bgImg : null, 'elements' => $els];
        }
        return [
            'name' => self::str($in['name'] ?? 'Modèle', 150) ?: 'Modèle',
            'product_id' => (int) ($in['product_id'] ?? 0) ?: null,
            'preset' => self::str($in['preset'] ?? '', 40) ?: null,
            'w' => $w, 'h' => $h, 'settings' => $settings, 'fields' => $fields, 'sides' => $sides,
        ];
    }

    // ------------------------------------------------------------------ Lecture / écriture

    public static function load(int $id): ?array
    {
        $t = self::db()->fetch('SELECT * FROM serial_templates WHERE id = ?', [$id]);
        if (!$t) {
            return null;
        }
        $sides = [['bg' => null, 'bg_image' => null, 'elements' => []], ['bg' => null, 'bg_image' => null, 'elements' => []]];
        $settings = json_decode((string) $t['settings'], true) ?: [];
        foreach ([0, 1] as $i) {
            $sides[$i]['bg'] = $settings['side_bg'][$i] ?? null;
            $sides[$i]['bg_image'] = $settings['side_bg_image'][$i] ?? null;
        }
        unset($settings['side_bg'], $settings['side_bg_image']);
        foreach (self::db()->fetchAll('SELECT * FROM serial_template_elements WHERE template_id = ? ORDER BY side, sort_order, id', [$id]) as $r) {
            $el = json_decode((string) $r['data'], true);
            if (is_array($el)) {
                $sides[(int) $r['side'] - 1]['elements'][] = $el;
            }
        }
        $fields = [];
        foreach (self::db()->fetchAll('SELECT * FROM serial_dynamic_fields WHERE template_id = ? ORDER BY sort_order, id', [$id]) as $f) {
            $fields[$f['field_key']] = ['key' => $f['field_key'], 'label' => $f['label'], 'label_ar' => (string) $f['label_ar'], 'type' => $f['field_type'],
                'default' => (string) $f['default_value'], 'sample' => (string) $f['sample_value'], 'required' => (bool) $f['is_required']];
        }
        return ['id' => (int) $t['id'], 'name' => $t['name'], 'product_id' => $t['product_id'] ? (int) $t['product_id'] : null, 'preset' => $t['preset'],
            'w' => (float) $t['width_mm'], 'h' => (float) $t['height_mm'], 'settings' => $settings, 'fields' => $fields, 'sides' => $sides,
            'version' => (int) $t['version'], 'is_default' => (bool) $t['is_default'], 'is_archived' => (bool) $t['is_archived'], 'updated_at' => $t['updated_at'] ?? $t['created_at']];
    }

    /**
     * Crée ($id null) ou met à jour un modèle. $expectedVersion : refus si quelqu'un a enregistré entre-temps.
     */
    public static function save(?int $id, array $in, ?int $expectedVersion = null): int
    {
        $tpl = self::normalize($in);
        return self::db()->transaction(function (Database $db) use ($id, $tpl, $expectedVersion): int {
            $settings = $tpl['settings'];
            $settings['side_bg'] = [$tpl['sides'][0]['bg'], $tpl['sides'][1]['bg']];
            $settings['side_bg_image'] = [$tpl['sides'][0]['bg_image'], $tpl['sides'][1]['bg_image']];
            $row = ['name' => $tpl['name'], 'product_id' => $tpl['product_id'], 'preset' => $tpl['preset'], 'width_mm' => $tpl['w'], 'height_mm' => $tpl['h'],
                'settings' => json_encode($settings, JSON_UNESCAPED_UNICODE)];
            if ($id) {
                $cur = $db->fetch('SELECT id, version FROM serial_templates WHERE id = ? FOR UPDATE', [$id]);
                if (!$cur) {
                    throw new \DomainException('Modèle introuvable.');
                }
                if ($expectedVersion !== null && (int) $cur['version'] !== $expectedVersion) {
                    throw new \DomainException('Ce modèle a été modifié par quelqu\'un d\'autre (version ' . $cur['version'] . '). Rechargez la page avant d\'enregistrer.');
                }
                $db->update('serial_templates', $row + ['version' => (int) $cur['version'] + 1, 'updated_by' => Auth::id()], 'id = :wid', ['wid' => $id]);
                $db->query('DELETE FROM serial_template_elements WHERE template_id = ?', [$id]);
                $db->query('DELETE FROM serial_dynamic_fields WHERE template_id = ?', [$id]);
            } else {
                $id = (int) $db->insert('serial_templates', $row + ['created_by' => Auth::id(), 'updated_by' => Auth::id()]);
            }
            foreach ($tpl['sides'] as $si => $side) {
                foreach (array_chunk($side['elements'], 100, true) as $chunk) {
                    $vals = [];
                    $prm = [];
                    foreach ($chunk as $order => $el) {
                        $vals[] = '(?, ?, ?, ?, ?, ?)';
                        array_push($prm, $id, $si + 1, $order, $el['id'], $el['type'], json_encode($el, JSON_UNESCAPED_UNICODE));
                    }
                    $db->query('INSERT INTO serial_template_elements (template_id, side, sort_order, element_key, type, data) VALUES ' . implode(',', $vals), $prm);
                }
            }
            $order = 0;
            foreach ($tpl['fields'] as $f) {
                $db->insert('serial_dynamic_fields', ['template_id' => $id, 'field_key' => $f['key'], 'label' => $f['label'], 'label_ar' => $f['label_ar'] ?: null,
                    'field_type' => $f['type'], 'default_value' => $f['default'] ?: null, 'sample_value' => $f['sample'] ?: null, 'is_required' => $f['required'] ? 1 : 0,
                    'sort_order' => $order++]);
            }
            return $id;
        });
    }

    public static function list(bool $withArchived = false): array
    {
        return self::db()->fetchAll('SELECT t.*, p.name AS product_name, p.code AS product_code,
                (SELECT COUNT(*) FROM serial_template_elements e WHERE e.template_id = t.id) AS elements,
                (SELECT COUNT(*) FROM serial_production_batches b WHERE b.template_id = t.id) AS batches
            FROM serial_templates t LEFT JOIN serial_products p ON p.id = t.product_id'
            . ($withArchived ? '' : ' WHERE t.is_archived = 0') . ' ORDER BY t.is_archived, p.name, t.name');
    }

    public static function duplicate(int $id, ?string $name = null): int
    {
        $t = self::load($id) ?? throw new \DomainException('Modèle introuvable.');
        $t['name'] = $name ?: mb_substr($t['name'] . ' (copie)', 0, 150);
        return self::save(null, $t);
    }

    public static function setDefault(int $id): void
    {
        $t = self::db()->fetch('SELECT id, product_id FROM serial_templates WHERE id = ?', [$id]) ?? throw new \DomainException('Modèle introuvable.');
        self::db()->transaction(function (Database $db) use ($t): void {
            if ($t['product_id']) {
                $db->query('UPDATE serial_templates SET is_default = 0 WHERE product_id = ?', [$t['product_id']]);
                $db->query('UPDATE serial_products SET default_template_id = ? WHERE id = ?', [$t['id'], $t['product_id']]);
            }
            $db->query('UPDATE serial_templates SET is_default = 1 WHERE id = ?', [$t['id']]);
        });
    }

    /** Export JSON portable (images incluses en data URI). */
    public static function export(int $id): array
    {
        $t = self::load($id) ?? throw new \DomainException('Modèle introuvable.');
        $assets = [];
        foreach ($t['sides'] as $side) {
            $srcs = array_merge([$side['bg_image']], array_map(static fn($e) => $e['props']['src'] ?? null, $side['elements']));
            foreach ($srcs as $src) {
                if (is_string($src) && str_starts_with($src, 'asset:') && !isset($assets[$src])) {
                    $d = \App\Services\BonDesigner\BonAssets::dataUri($src);
                    if ($d) {
                        $assets[$src] = $d;
                    }
                }
            }
        }
        $code = $t['product_id'] ? self::db()->fetchColumn('SELECT code FROM serial_products WHERE id = ?', [$t['product_id']]) : null;
        unset($t['id'], $t['version'], $t['is_default'], $t['is_archived'], $t['updated_at'], $t['product_id']);
        return ['format' => 'hoc-serial-template', 'version' => 1, 'exported_at' => date('c'), 'product' => $code, 'template' => $t, 'assets' => $assets];
    }

    public static function import(array $data, ?int $productId = null): int
    {
        if (($data['format'] ?? '') !== 'hoc-serial-template' || !is_array($data['template'] ?? null)) {
            throw new \DomainException('Fichier de modèle non reconnu (format HO CREATIVE attendu).');
        }
        $tpl = $data['template'];
        $map = [];
        foreach ((array) ($data['assets'] ?? []) as $old => $uri) {
            $new = \App\Services\BonDesigner\BonAssets::fromData((string) $uri);
            if ($new) {
                $map[(string) $old] = $new;
            }
        }
        foreach ((array) ($tpl['sides'] ?? []) as $si => $side) {
            if (isset($side['bg_image'])) {
                $tpl['sides'][$si]['bg_image'] = $map[$side['bg_image']] ?? null;
            }
            foreach ((array) ($side['elements'] ?? []) as $ei => $el) {
                $src = $el['props']['src'] ?? null;
                if (is_string($src) && str_starts_with($src, 'asset:')) {
                    $tpl['sides'][$si]['elements'][$ei]['props']['src'] = $map[$src] ?? 'logo';
                }
            }
        }
        $tpl['product_id'] = $productId ?: ((int) self::db()->fetchColumn('SELECT id FROM serial_products WHERE code = ?', [(string) ($data['product'] ?? '')]) ?: null);
        $tpl['name'] = mb_substr((string) ($tpl['name'] ?? 'Modèle importé') . ' (import)', 0, 150);
        return self::save(null, $tpl);
    }

    /** Texte ou contenu (QR / code-barres) d'un élément. */
    public static function content(array $el): string
    {
        return in_array($el['type'], ['qrcode', 'barcode'], true) ? (string) ($el['props']['content'] ?? '') : (string) ($el['props']['text'] ?? '');
    }

    // ------------------------------------------------------------------ Contrôles

    /**
     * Contrôles de mise en page : éléments hors format / hors zone de sécurité, champs inconnus,
     * codes-barres invalides ou trop petits, QR trop petits, recto / verso.
     * @return array<int,array{level:string,message:string,side:int,id:?string}>
     */
    public static function check(array $tpl): array
    {
        $issues = [];
        $w = $tpl['w'];
        $h = $tpl['h'];
        $safe = (float) $tpl['settings']['safe'];
        $b = (float) $tpl['settings']['bleed'];
        $hasSerial = false;
        foreach ($tpl['sides'] as $si => $side) {
            if ($si === 1 && !$tpl['settings']['double']) {
                continue;
            }
            foreach ($side['elements'] as $el) {
                if ($el['hidden']) {
                    continue;
                }
                $name = $el['name'] ?: $el['type'];
                $isBg = in_array($el['type'], ['rect', 'image', 'ellipse', 'line'], true);
                $content = self::content($el);
                if (str_contains($content, '{serial}') || str_contains($content, '{verify_url}') || str_contains($content, '{token}')) {
                    $hasSerial = true;
                }
                if ($el['x'] + $el['w'] < -$b || $el['y'] + $el['h'] < -$b || $el['x'] > $w + $b || $el['y'] > $h + $b) {
                    $issues[] = ['level' => 'error', 'message' => '« ' . $name . ' » est entièrement hors du format.', 'side' => $si + 1, 'id' => $el['id']];
                    continue;
                }
                if (!$isBg && ($el['x'] < $safe - 0.01 || $el['y'] < $safe - 0.01 || $el['x'] + $el['w'] > $w - $safe + 0.01 || $el['y'] + $el['h'] > $h - $safe + 0.01)) {
                    $issues[] = ['level' => 'warning', 'message' => '« ' . $name . ' » sort de la zone de sécurité (' . $safe . ' mm) : risque d\'être coupé.', 'side' => $si + 1, 'id' => $el['id']];
                }
                if (preg_match_all('/\{field\.([a-z0-9_]+)\}/i', $content, $m)) {
                    foreach ($m[1] as $fk) {
                        if (!isset($tpl['fields'][strtolower($fk)])) {
                            $issues[] = ['level' => 'error', 'message' => 'Champ inconnu {field.' . $fk . '} dans « ' . $name . ' » : créez-le dans « Champs dynamiques ».', 'side' => $si + 1, 'id' => $el['id']];
                        }
                    }
                }
                if ($el['type'] === 'barcode') {
                    $sample = SerialRenderer::sampleResolve($content, $tpl);
                    try {
                        $enc = Barcode::encode($el['props']['symbology'], $sample);
                        $textH = $el['props']['text'] ? min(3.6, $el['h'] * 0.3) : 0;
                        foreach (Barcode::quality($el['props']['symbology'], $enc, $el['w'], $el['h'] - $textH, $el['props']['quiet']) as $q) {
                            $issues[] = ['level' => 'warning', 'message' => '« ' . $name . ' » : ' . $q, 'side' => $si + 1, 'id' => $el['id']];
                        }
                    } catch (\DomainException $e) {
                        $issues[] = ['level' => 'error', 'message' => '« ' . $name . ' » : ' . $e->getMessage() . ' (valeur d\'exemple « ' . mb_substr($sample, 0, 30) . ' »)', 'side' => $si + 1, 'id' => $el['id']];
                    }
                }
                if ($el['type'] === 'qrcode') {
                    $side = min($el['w'], $el['h']);
                    $sample = SerialRenderer::sampleResolve($content, $tpl);
                    $n = SerialRenderer::qrSize($sample, $el['props']['ecc']);
                    if ($n === 0) {
                        $issues[] = ['level' => 'error', 'message' => '« ' . $name . ' » : contenu trop long pour un QR code.', 'side' => $si + 1, 'id' => $el['id']];
                    } else {
                        $mod = $side / ($n + 2 * $el['props']['quiet']);
                        if ($mod < 0.33) {
                            $issues[] = ['level' => 'warning', 'message' => sprintf('« %s » : module QR de %.2f mm (minimum conseillé 0,33 mm). Agrandissez le QR à %.0f mm.', $name, $mod, ceil(0.33 * ($n + 2 * $el['props']['quiet']))), 'side' => $si + 1, 'id' => $el['id']];
                        }
                        if ($el['props']['quiet'] < 2 && !$el['props']['bg']) {
                            $issues[] = ['level' => 'warning', 'message' => '« ' . $name . ' » : marge blanche du QR faible ; gardez au moins 2 modules ou un fond blanc.', 'side' => $si + 1, 'id' => $el['id']];
                        }
                    }
                }
            }
        }
        if (!$hasSerial) {
            $issues[] = ['level' => 'warning', 'message' => 'Aucun numéro de série ({serial}) ni QR de vérification sur le modèle.', 'side' => 1, 'id' => null];
        }
        if ($tpl['settings']['double'] && !$tpl['sides'][1]['elements'] && !$tpl['sides'][1]['bg'] && !$tpl['sides'][1]['bg_image']) {
            $issues[] = ['level' => 'warning', 'message' => 'Recto verso activé mais le verso est vide.', 'side' => 2, 'id' => null];
        }
        return $issues;
    }

    /** Crée les modèles prêts à l'emploi absents (premier accès). */
    public static function ensureStarter(): void
    {
        if ((int) self::db()->fetchColumn('SELECT COUNT(*) FROM serial_templates') > 0) {
            return;
        }
        foreach (array_keys(SerialPresets::PRESETS) as $code) {
            $id = self::createFromPreset($code);
            self::setDefault($id);
        }
    }

    public static function createFromPreset(string $code, ?string $name = null): int
    {
        $tpl = SerialPresets::build($code);
        if ($name) {
            $tpl['name'] = $name;
        }
        $tpl['product_id'] = (int) self::db()->fetchColumn('SELECT id FROM serial_products WHERE code = ?', [SerialPresets::PRESETS[$code][1]]) ?: null;
        return self::save(null, $tpl);
    }
}
