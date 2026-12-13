<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Core\Uploader;
use App\Services\CustomerService;
use App\Services\ImpositionService;
use App\Services\NotificationService;

/**
 * Projets de l'assistant de design IA : fichiers (jamais écrasés), scène de l'éditeur, versions,
 * validation client (lien sécurisé + WhatsApp), verrouillage, transfert en production, modèles,
 * contrôle d'impression et coûts IA par projet.
 */
final class AiDesign
{
    public const KINDS = ['generator', 'image', 'branding', 'social', 'product', 'copy', 'design'];
    public const STATUSES = ['draft', 'in_progress', 'sent', 'changes', 'approved', 'production', 'cancelled'];
    public const CATEGORIES = ['business_card', 'flyer', 'brochure', 'invitation', 'menu', 'certificate', 'sticker', 'cosmetic_label', 'packaging',
        'poster', 'wall_art', 'social', 'banner', 'signage', 'logo', 'other'];
    public const STYLES = ['minimalist', 'luxury', 'modern', 'corporate', 'moroccan', 'traditional', 'elegant', 'vintage', 'creative', 'premium', 'islamic', 'industrial'];

    /** Formats d'impression (mm) et de réseaux sociaux (px). */
    public const FORMATS = [
        'business_card' => ['mm', 85, 55], 'a6' => ['mm', 105, 148], 'a5' => ['mm', 148, 210], 'a4' => ['mm', 210, 297], 'a3' => ['mm', 297, 420],
        'dl' => ['mm', 99, 210], 'square_150' => ['mm', 150, 150], 'poster_50x70' => ['mm', 500, 700], 'rollup' => ['mm', 850, 2000], 'banner_300x100' => ['mm', 3000, 1000],
        'ig_post' => ['px', 1080, 1080], 'ig_portrait' => ['px', 1080, 1350], 'ig_story' => ['px', 1080, 1920],
        'fb_post' => ['px', 1200, 630], 'fb_cover' => ['px', 851, 315], 'web_banner' => ['px', 1200, 628], 'leaderboard' => ['px', 728, 90],
    ];

    public const IMAGE_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];

    /** Classe de badge Bootstrap d'un statut de projet. */
    public static function statusClass(string $status): string
    {
        return ['draft' => 'text-bg-secondary', 'in_progress' => 'text-bg-info', 'sent' => 'text-bg-primary', 'changes' => 'text-bg-warning',
            'approved' => 'text-bg-success', 'production' => 'text-bg-dark', 'cancelled' => 'text-bg-light'][$status] ?? 'text-bg-secondary';
    }

    /* ------------------------------------------------------------------ Projets */

    public static function create(array $in): int
    {
        $kind = in_array($in['kind'] ?? '', self::KINDS, true) ? $in['kind'] : 'design';
        $data = self::dims($in, $kind);
        $title = trim((string) ($in['title'] ?? '')) ?: self::defaultTitle($kind);
        $customer = !empty($in['customer_id']) ? (int) $in['customer_id'] : null;
        if ($customer && !Database::instance()->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$customer])) {
            throw new \DomainException('Client introuvable.');
        }
        $category = in_array($in['category'] ?? '', self::CATEGORIES, true) ? $in['category'] : null;
        $id = Database::instance()->transaction(static function (Database $db) use ($kind, $data, $title, $customer, $category, $in): int {
            return $db->insert('ai_design_projects', $data + [
                'number' => DocumentNumber::next('ai_design_project'), 'title' => mb_substr($title, 0, 190), 'kind' => $kind, 'category' => $category,
                'customer_id' => $customer, 'sale_id' => !empty($in['sale_id']) ? (int) $in['sale_id'] : null,
                'production_order_id' => !empty($in['production_order_id']) ? (int) $in['production_order_id'] : null,
                'design_order_id' => !empty($in['design_order_id']) ? (int) $in['design_order_id'] : null,
                'brief' => isset($in['brief']) ? json_encode($in['brief'], JSON_UNESCAPED_UNICODE) : null,
                'scene' => $in['scene'] ?? null, 'created_by' => Auth::id(),
            ]);
        });
        AuditLog::log('create', 'ai', 'ai_design_project', $id, 'Projet de design IA créé : ' . $title);
        return $id;
    }

    private static function defaultTitle(string $kind): string
    {
        return ['generator' => 'Concept graphique', 'image' => 'Retouche d\'image', 'branding' => 'Identité visuelle', 'social' => 'Visuel réseaux sociaux',
            'product' => 'Photo produit', 'copy' => 'Rédaction publicitaire', 'design' => 'Mise en page'][$kind] . ' du ' . date('d/m/Y');
    }

    /** Format (préréglage ou dimensions libres) et réglages d'impression contrôlés. */
    public static function dims(array $in, string $kind = 'design'): array
    {
        $fmt = (string) ($in['format'] ?? '');
        if (isset(self::FORMATS[$fmt])) {
            [$unit, $w, $h] = self::FORMATS[$fmt];
        } else {
            $unit = ($in['unit'] ?? ($kind === 'social' ? 'px' : 'mm')) === 'px' ? 'px' : 'mm';
            $w = (float) ($in['width'] ?? ($unit === 'px' ? 1080 : 210));
            $h = (float) ($in['height'] ?? ($unit === 'px' ? 1080 : 297));
        }
        $max = $unit === 'px' ? 8000 : 5000;
        if ($w < 10 || $h < 10 || $w > $max || $h > $max) {
            throw new \DomainException($unit === 'px' ? 'Dimensions invalides (10 à 8000 px).' : 'Dimensions invalides (10 à 5000 mm).');
        }
        $dpi = (int) ($in['dpi'] ?? ($unit === 'px' ? 72 : 300));
        return ['unit' => $unit, 'width' => round($w, 2), 'height' => round($h, 2), 'dpi' => max(72, min(1200, $dpi)),
            'bleed_mm' => $unit === 'px' ? 0 : max(0, min(20, (float) ($in['bleed_mm'] ?? 3))),
            'safe_mm' => $unit === 'px' ? 0 : max(0, min(50, (float) ($in['safe_mm'] ?? 5))),
            'color_mode' => ($in['color_mode'] ?? ($unit === 'px' ? 'rgb' : 'cmyk')) === 'rgb' ? 'rgb' : 'cmyk'];
    }

    /** Projet lié à une commande (ordre de production, vente ou demande de design). */
    public static function fromOrder(string $source, int $id, string $kind = 'design'): int
    {
        $db = Database::instance();
        $in = ['kind' => in_array($kind, self::KINDS, true) ? $kind : 'design'];
        if ($source === 'production') {
            $o = $db->fetch('SELECT id, number, title, customer_id, sale_id FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$id]);
            if (!$o) {
                throw new \DomainException('Ordre de production introuvable.');
            }
            $line = $db->fetch('SELECT width, height, dimension_unit FROM production_order_items WHERE production_order_id = ? AND width IS NOT NULL AND height IS NOT NULL ORDER BY id LIMIT 1', [$id]);
            $in += ['title' => $o['title'] . ' (' . $o['number'] . ')', 'customer_id' => $o['customer_id'], 'production_order_id' => $o['id'], 'sale_id' => $o['sale_id']];
        } elseif ($source === 'sale') {
            $o = $db->fetch('SELECT id, number, customer_id FROM sales WHERE id = ?', [$id]);
            if (!$o) {
                throw new \DomainException('Vente introuvable.');
            }
            $line = $db->fetch('SELECT width, height, dimension_unit FROM sale_items WHERE sale_id = ? AND width IS NOT NULL AND height IS NOT NULL ORDER BY id LIMIT 1', [$id]);
            $po = $db->fetchColumn('SELECT id FROM production_orders WHERE sale_id = ? AND deleted_at IS NULL ORDER BY id DESC LIMIT 1', [$id]);
            $in += ['title' => 'Design — vente ' . $o['number'], 'customer_id' => $o['customer_id'], 'sale_id' => $o['id'], 'production_order_id' => $po ?: null];
        } elseif ($source === 'design') {
            $o = $db->fetch('SELECT id, number, title, customer_id, production_order_id FROM design_orders WHERE id = ? AND deleted_at IS NULL', [$id]);
            if (!$o) {
                throw new \DomainException('Demande de design introuvable.');
            }
            $line = null;
            $in += ['title' => $o['title'] . ' (' . $o['number'] . ')', 'customer_id' => $o['customer_id'], 'design_order_id' => $o['id'], 'production_order_id' => $o['production_order_id']];
        } else {
            throw new \DomainException('Origine inconnue.');
        }
        if (!empty($line)) {
            $f = ['mm' => 1, 'cm' => 10, 'm' => 1000][$line['dimension_unit'] ?? 'mm'] ?? 1;
            $w = (float) $line['width'] * $f;
            $h = (float) $line['height'] * $f;
            if ($w >= 10 && $h >= 10 && $w <= 5000 && $h <= 5000) {
                $in += ['unit' => 'mm', 'width' => $w, 'height' => $h];
            }
        }
        return self::create($in);
    }

    public static function find(int $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM ai_design_projects WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$p) {
            throw new \DomainException('Projet introuvable.');
        }
        return $p;
    }

    public static function brief(array $p): array
    {
        return json_decode((string) ($p['brief'] ?? ''), true) ?: [];
    }

    /** Réglages du projet (titre, format, liens, brief). Refusé sur un projet verrouillé (sauf titre / liens). */
    public static function updateSettings(int $id, array $in): void
    {
        $p = self::find($id);
        $db = Database::instance();
        $data = ['updated_by' => Auth::id()];
        if (isset($in['title'])) {
            $t = trim((string) $in['title']);
            if ($t === '') {
                throw new \DomainException('Le titre est obligatoire.');
            }
            $data['title'] = mb_substr($t, 0, 190);
        }
        if (array_key_exists('customer_id', $in)) {
            $c = (int) $in['customer_id'];
            if ($c && !$db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$c])) {
                throw new \DomainException('Client introuvable.');
            }
            $data['customer_id'] = $c ?: null;
        }
        foreach (['production_order_id' => 'production_orders', 'sale_id' => 'sales'] as $col => $table) {
            if (array_key_exists($col, $in)) {
                $v = (int) $in[$col];
                if ($v && !$db->fetchColumn("SELECT id FROM {$table} WHERE id = ?", [$v])) {
                    throw new \DomainException('Commande introuvable.');
                }
                $data[$col] = $v ?: null;
            }
        }
        if (isset($in['category'])) {
            $data['category'] = in_array($in['category'], self::CATEGORIES, true) ? $in['category'] : null;
        }
        if (isset($in['width']) || isset($in['format'])) {
            if ($p['locked_at']) {
                throw new \DomainException('Projet verrouillé (version approuvée) : le format ne peut plus changer.');
            }
            $data += self::dims($in + ['unit' => $p['unit']], $p['kind']);
        }
        if (isset($in['brief']) && is_array($in['brief'])) {
            $data['brief'] = json_encode(array_merge(self::brief($p), self::cleanBrief($in['brief'])), JSON_UNESCAPED_UNICODE);
        }
        $db->update('ai_design_projects', $data, 'id = :id', ['id' => $id]);
    }

    public static function cleanBrief(array $b): array
    {
        $out = [];
        foreach ($b as $k => $v) {
            if (!preg_match('/^[a-z_]{1,30}$/', (string) $k)) {
                continue;
            }
            $out[$k] = is_array($v) ? array_slice(array_map(static fn ($x) => is_scalar($x) ? mb_substr((string) $x, 0, 500) : $x, $v), 0, 40) : mb_substr((string) $v, 0, 4000);
        }
        return $out;
    }

    /** Enregistre la scène de l'éditeur (contrôle de version : pas d'écrasement concurrent). */
    public static function saveScene(int $id, string $scene, int $version): int
    {
        $p = self::find($id);
        if ($p['locked_at']) {
            throw new \DomainException('Projet verrouillé : la version approuvée ne peut plus être modifiée. Déverrouillez-le d\'abord.');
        }
        if (strlen($scene) > 8_000_000) {
            throw new \DomainException('Mise en page trop volumineuse.');
        }
        $d = json_decode($scene, true);
        if (!is_array($d) || !isset($d['objects']) || !is_array($d['objects'])) {
            throw new \DomainException('Mise en page illisible.');
        }
        if (preg_match('/<script|javascript:|\son[a-z]+\s*=/i', $scene)) {
            throw new \DomainException('Contenu refusé dans la mise en page.');
        }
        $n = Database::instance()->query("UPDATE ai_design_projects SET scene = ?, scene_version = scene_version + 1, updated_by = ?,
            status = IF(status IN ('draft','changes'), 'in_progress', status) WHERE id = ? AND scene_version = ?", [$scene, Auth::id(), $id, $version])->rowCount();
        if ($n !== 1) {
            throw new \DomainException('La mise en page a été modifiée par ailleurs. Rechargez la page.');
        }
        return $version + 1;
    }

    public static function duplicate(int $id): int
    {
        $p = self::find($id);
        $new = self::create(['kind' => $p['kind'], 'title' => $p['title'] . ' (copie)', 'category' => $p['category'], 'customer_id' => $p['customer_id'],
            'unit' => $p['unit'], 'width' => $p['width'], 'height' => $p['height'], 'dpi' => $p['dpi'], 'bleed_mm' => $p['bleed_mm'], 'safe_mm' => $p['safe_mm'],
            'color_mode' => $p['color_mode'], 'brief' => self::brief($p)]);
        $scene = (string) ($p['scene'] ?? '');
        $db = Database::instance();
        // Les fichiers utilisés par la mise en page sont recopiés dans le nouveau projet.
        $map = [];
        foreach ($db->fetchAll('SELECT * FROM ai_design_assets WHERE project_id = ? AND deleted_at IS NULL ORDER BY id', [$id]) as $a) {
            $src = BASE_PATH . '/storage/uploads/' . $a['file_path'];
            if (!is_file($src)) {
                continue;
            }
            $na = self::storeFile($new, $src, $a['mime'], $a['kind'], ['label' => $a['label'], 'original_name' => $a['original_name'], 'operation' => $a['operation'], 'prompt' => $a['prompt']]);
            $map['/assets/' . $a['id'] . '/'] = '/assets/' . $na . '/';
        }
        // Remplacement en une passe (évite qu'un identifiant déjà remplacé soit remplacé à nouveau)
        $scene = $map ? strtr($scene, $map) : $scene;
        if ($scene !== '') {
            $db->update('ai_design_projects', ['scene' => $scene], 'id = :id', ['id' => $new]);
        }
        return $new;
    }

    public static function delete(int $id): void
    {
        $p = self::find($id);
        if ($p['status'] === 'production') {
            throw new \DomainException('Projet transmis en production : il ne peut pas être supprimé.');
        }
        Database::instance()->update('ai_design_projects', ['deleted_at' => date('Y-m-d H:i:s'), 'share_token' => null], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'ai', 'ai_design_project', $id, 'Projet de design IA supprimé : ' . $p['number']);
    }

    /* ------------------------------------------------------------------ Fichiers */

    public static function safeRel(string $rel): bool
    {
        return (bool) preg_match('#^ai/(\d+|tmp)/[a-f0-9]{32}\.(png|jpg|webp|svg|pdf|tif)$#', $rel);
    }

    public static function asset(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM ai_design_assets WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public static function assetPath(int $id): string
    {
        $a = self::asset($id);
        $path = $a && self::safeRel($a['file_path']) ? BASE_PATH . '/storage/uploads/' . $a['file_path'] : '';
        if ($path === '' || !is_file($path)) {
            throw new AiException('Fichier source introuvable.', 'not_found');
        }
        return $path;
    }

    public static function assetView(array $a): array
    {
        return ['id' => (int) $a['id'], 'kind' => $a['kind'], 'label' => $a['label'], 'mime' => $a['mime'], 'w' => (int) $a['width_px'], 'h' => (int) $a['height_px'],
            'alpha' => (bool) $a['has_alpha'], 'icc' => $a['icc_profile'], 'parent_id' => $a['parent_id'] ? (int) $a['parent_id'] : null,
            'operation' => $a['operation'], 'prompt' => $a['prompt'], 'favorite' => (bool) $a['is_favorite'], 'bytes' => (int) $a['bytes'],
            'created_at' => $a['created_at'], 'url' => url('ai/assets/' . $a['id'] . '/file'), 'name' => $a['original_name']];
    }

    public static function assets(int $projectId): array
    {
        return array_map([self::class, 'assetView'], Database::instance()->fetchAll('SELECT * FROM ai_design_assets WHERE project_id = ? AND deleted_at IS NULL ORDER BY id DESC', [$projectId]));
    }

    /** Enregistre des octets d'image produits par une IA ou rendus par le navigateur (type réel contrôlé). */
    public static function storeAsset(int $projectId, string $bytes, string $kind, array $meta = []): int
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: '';
        if ($mime === 'text/plain' || $mime === 'text/xml' || $mime === 'image/svg') {
            $mime = str_contains(substr($bytes, 0, 2000), '<svg') ? 'image/svg+xml' : $mime;
        }
        if (!isset(self::IMAGE_TYPES[$mime])) {
            throw new AiException('Fichier renvoyé non reconnu comme une image (' . $mime . ').', 'bad_response');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'hocai');
        file_put_contents($tmp, $bytes);
        try {
            return self::storeFile($projectId, $tmp, $mime, $kind, $meta);
        } finally {
            @unlink($tmp);
        }
    }

    /** Copie un fichier contrôlé dans le dossier privé du projet et l'enregistre. */
    public static function storeFile(int $projectId, string $src, string $mime, string $kind, array $meta = []): int
    {
        if (!in_array($kind, ['upload', 'reference', 'logo', 'generated', 'edited', 'render', 'export', 'vector'], true)) {
            $kind = 'upload';
        }
        $info = self::imageInfo($src, $mime);
        $dir = BASE_PATH . '/storage/uploads/ai/' . $projectId;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier de stockage inaccessible.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::IMAGE_TYPES[$mime];
        if (!copy($src, $dir . '/' . $name)) {
            throw new \RuntimeException('Impossible d\'enregistrer le fichier.');
        }
        @chmod($dir . '/' . $name, 0640);
        return Database::instance()->insert('ai_design_assets', [
            'project_id' => $projectId, 'kind' => $kind, 'label' => isset($meta['label']) ? mb_substr((string) $meta['label'], 0, 190) : null,
            'file_path' => 'ai/' . $projectId . '/' . $name, 'original_name' => isset($meta['original_name']) ? mb_substr((string) $meta['original_name'], 0, 200) : null,
            'mime' => $mime, 'bytes' => (int) filesize($dir . '/' . $name), 'width_px' => $info['w'], 'height_px' => $info['h'],
            'has_alpha' => $info['alpha'] ? 1 : 0, 'icc_profile' => $info['icc'], 'parent_id' => $meta['parent_id'] ?? null, 'job_id' => $meta['job_id'] ?? null,
            'operation' => $meta['operation'] ?? null, 'prompt' => isset($meta['prompt']) ? mb_substr((string) $meta['prompt'], 0, 8000) : null,
            'created_by' => $meta['created_by'] ?? Auth::id(),
        ]);
    }

    /** Envoi d'un fichier (image) par l'utilisateur. */
    public static function upload(int $projectId, string $field, string $kind, array $meta = []): int
    {
        self::find($projectId);
        $maxKb = max(1, (int) Settings::get('ai_max_upload_mb', 25)) * 1024;
        [$rel, $mime, , $original] = Uploader::privateFile($field, 'ai/tmp', self::IMAGE_TYPES, $maxKb);
        $path = BASE_PATH . '/storage/uploads/' . $rel;
        try {
            if ($mime === 'image/svg+xml' && !ImpositionService::svgSafe((string) file_get_contents($path))) {
                throw new \DomainException('SVG refusé : il contient des scripts ou des liens externes.');
            }
            return self::storeFile($projectId, $path, $mime, $kind, $meta + ['original_name' => $original, 'label' => $meta['label'] ?? $original]);
        } finally {
            @unlink($path);
        }
    }

    /** Masque de retouche (PNG) envoyé par le navigateur : fichier temporaire, nettoyé après 1 jour. */
    public static function storeMask(string $field): string
    {
        [$rel] = Uploader::privateFile($field, 'ai/tmp', ['image/png' => 'png'], 30 * 1024);
        $info = self::imageInfo(BASE_PATH . '/storage/uploads/' . $rel, 'image/png');
        if ($info['w'] > 8000 || $info['h'] > 8000) {
            @unlink(BASE_PATH . '/storage/uploads/' . $rel);
            throw new \DomainException('Masque trop grand.');
        }
        return $rel;
    }

    /**
     * Dimensions, transparence et profil couleur (lecture des en-têtes : PNG iCCP / sRGB / tRNS,
     * JPEG APP2 ICC_PROFILE et nombre de canaux, WebP VP8L / VP8X).
     */
    public static function imageInfo(string $path, string $mime): array
    {
        if ($mime === 'image/svg+xml') {
            $svg = (string) file_get_contents($path, false, null, 0, 20000);
            $w = $h = null;
            if (preg_match('/viewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $svg, $m)) {
                [$w, $h] = [(int) round((float) $m[1]), (int) round((float) $m[2])];
            }
            return ['w' => $w, 'h' => $h, 'alpha' => true, 'icc' => null, 'cmyk' => false];
        }
        $s = @getimagesize($path);
        if (!$s || $s[0] < 1 || $s[1] < 1) {
            throw new \DomainException('Image illisible ou corrompue.');
        }
        if ($s[0] > 20000 || $s[1] > 20000 || $s[0] * $s[1] > 150_000_000) {
            throw new \DomainException('Image trop grande (' . $s[0] . ' × ' . $s[1] . ' px).');
        }
        $alpha = false;
        $icc = null;
        $cmyk = ($s['channels'] ?? 3) === 4;
        $head = (string) file_get_contents($path, false, null, 0, 262144);
        if ($s[2] === IMAGETYPE_PNG) {
            $ct = ord($head[25] ?? "\0");
            $alpha = in_array($ct, [4, 6], true) || str_contains($head, 'tRNS');
            if (($p = strpos($head, 'iCCP')) !== false) {
                $icc = mb_substr(strstr(substr($head, $p + 4, 80), "\0", true) ?: 'ICC', 0, 79);
            } elseif (str_contains($head, 'sRGB')) {
                $icc = 'sRGB';
            }
        } elseif ($s[2] === IMAGETYPE_JPEG) {
            if (str_contains($head, 'ICC_PROFILE')) {
                $icc = $cmyk ? 'ICC (CMJN)' : 'ICC';
                foreach (['sRGB', 'Adobe RGB', 'Display P3', 'Coated FOGRA39', 'FOGRA', 'U.S. Web Coated', 'GRACoL', 'ISO Coated'] as $n) {
                    if (stripos($head, $n) !== false) {
                        $icc = $n;
                        break;
                    }
                }
            }
        } elseif ($s[2] === IMAGETYPE_WEBP) {
            $alpha = str_contains(substr($head, 0, 40), 'VP8L') || (str_contains(substr($head, 0, 40), 'VP8X') && (ord($head[20] ?? "\0") & 0x10));
            $icc = str_contains(substr($head, 0, 200), 'ICCP') ? 'ICC' : null;
        }
        return ['w' => (int) $s[0], 'h' => (int) $s[1], 'alpha' => $alpha, 'icc' => $icc, 'cmyk' => $cmyk];
    }

    public static function toggleFavorite(int $assetId): bool
    {
        $db = Database::instance();
        $db->query('UPDATE ai_design_assets SET is_favorite = 1 - is_favorite WHERE id = ?', [$assetId]);
        return (bool) $db->fetchColumn('SELECT is_favorite FROM ai_design_assets WHERE id = ?', [$assetId]);
    }

    public static function deleteAsset(int $assetId): void
    {
        $db = Database::instance();
        $a = self::asset($assetId);
        if (!$a) {
            throw new \DomainException('Fichier introuvable.');
        }
        if ($db->fetchColumn('SELECT id FROM ai_design_versions WHERE preview_asset_id = ?', [$assetId])) {
            throw new \DomainException('Ce fichier est l\'aperçu d\'une version envoyée au client : il est conservé.');
        }
        $p = self::find((int) $a['project_id']);
        if ((int) $p['main_asset_id'] === $assetId) {
            throw new \DomainException('Fichier principal du projet : choisissez-en un autre avant de le retirer.');
        }
        if ($p['locked_at'] && str_contains((string) $p['scene'], '/assets/' . $assetId . '/')) {
            throw new \DomainException('Fichier utilisé par la version approuvée : il est conservé.');
        }
        $db->update('ai_design_assets', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $assetId]);
    }

    /** Définit le fichier principal (ex. « remplacer l'original » après confirmation) sans supprimer l'ancien. */
    public static function setMain(int $projectId, int $assetId): void
    {
        $a = self::asset($assetId);
        if (!$a || (int) $a['project_id'] !== $projectId) {
            throw new \DomainException('Fichier introuvable dans ce projet.');
        }
        Database::instance()->update('ai_design_projects', ['main_asset_id' => $assetId, 'updated_by' => Auth::id()], 'id = :id', ['id' => $projectId]);
        AuditLog::log('update', 'ai', 'ai_design_project', $projectId, 'Fichier principal remplacé par « ' . ($a['label'] ?: '#' . $assetId) . ' » (original conservé)');
    }

    /* ------------------------------------------------------------------ Contrôle d'impression */

    /**
     * Contrôle d'un fichier pour le format du projet : pixels, résolution effective au format fini
     * (fond perdu compris), rapport largeur / hauteur, profil couleur, transparence.
     * @return array{level:string, checks:list<array{level:string,code:string,message:string}>, effective_dpi:?int}
     */
    public static function printCheck(array $p, array $a): array
    {
        $checks = [];
        $add = static function (string $level, string $code, string $msg) use (&$checks) { $checks[] = ['level' => $level, 'code' => $code, 'message' => $msg]; };
        $w = (int) $a['width_px'];
        $h = (int) $a['height_px'];
        $eff = null;
        if ($a['mime'] === 'image/svg+xml') {
            $add('ok', 'vector', 'Fichier vectoriel : agrandissement sans perte.');
        } elseif ($w > 0 && $h > 0) {
            if ($p['unit'] === 'px') {
                $add($w >= (int) $p['width'] && $h >= (int) $p['height'] ? 'ok' : 'warning', 'pixels',
                    sprintf('%d × %d px pour un format de %d × %d px.', $w, $h, (int) $p['width'], (int) $p['height']));
                $eff = null;
            } else {
                $bw = (float) $p['width'] + 2 * (float) $p['bleed_mm'];
                $bh = (float) $p['height'] + 2 * (float) $p['bleed_mm'];
                $dpiW = $w / ($bw / 25.4);
                $dpiH = $h / ($bh / 25.4);
                $eff = (int) floor(min($dpiW, $dpiH));
                $need = (int) $p['dpi'];
                $min = (int) Settings::get('ai_min_dpi', 250);
                $add($eff >= $need ? 'ok' : ($eff >= $min ? 'warning' : 'error'), 'dpi',
                    sprintf('Résolution effective %d dpi au format %s × %s mm (fond perdu compris) ; %d dpi demandés, %d minimum.', $eff, self::n($bw), self::n($bh), $need, $min)
                    . ($eff < $need ? sprintf(' Il faudrait %d × %d px.', (int) ceil($bw / 25.4 * $need), (int) ceil($bh / 25.4 * $need)) : ''));
                $ratioImg = $w / $h;
                $ratioDoc = $bw / $bh;
                if (abs($ratioImg - $ratioDoc) / $ratioDoc > 0.02) {
                    $add('warning', 'ratio', sprintf('Proportions différentes du format (%.2f contre %.2f) : l\'image sera recadrée ou déformée.', $ratioImg, $ratioDoc));
                } else {
                    $add('ok', 'ratio', 'Proportions conformes au format fini avec fond perdu.');
                }
                if ((float) $p['bleed_mm'] <= 0) {
                    $add('warning', 'bleed', 'Aucun fond perdu défini : prévoyez 2 à 5 mm pour la coupe.');
                }
            }
        }
        if ($p['color_mode'] === 'cmyk' && $a['mime'] !== 'image/svg+xml') {
            $add('warning', 'color', ($a['icc_profile'] ? 'Profil « ' . $a['icc_profile'] . ' »' : 'Aucun profil couleur incorporé (sRGB supposé)')
                . ' : fichier RVB. Aucune conversion CMJN n\'est faite ici ; la séparation sera réalisée par le RIP de l\'imprimante ou dans un logiciel de PAO avec le profil de l\'imprimeur.');
        } elseif ($a['icc_profile']) {
            $add('ok', 'color', 'Profil couleur : ' . $a['icc_profile'] . '.');
        }
        if ($a['has_alpha']) {
            $add('ok', 'alpha', 'Fond transparent (PNG) : vérifiez qu\'un fond est prévu si le support n\'est pas blanc.');
        }
        $levels = array_column($checks, 'level');
        $level = in_array('error', $levels, true) ? 'error' : (in_array('warning', $levels, true) ? 'warning' : 'ready');
        return ['level' => $level, 'checks' => $checks, 'effective_dpi' => $eff];
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }

    /* ------------------------------------------------------------------ Versions et validation client */

    public static function versions(int $projectId): array
    {
        return Database::instance()->fetchAll('SELECT v.*, u.full_name AS author FROM ai_design_versions v LEFT JOIN users u ON u.id = v.created_by
            WHERE v.project_id = ? ORDER BY v.version_no DESC', [$projectId]);
    }

    /** Nouvelle version : aperçu rendu par l'éditeur (PNG) + scène figée. */
    public static function createVersion(int $projectId, string $previewField, string $note = ''): int
    {
        $p = self::find($projectId);
        if ($p['locked_at']) {
            throw new \DomainException('Projet verrouillé : une version est déjà approuvée.');
        }
        $asset = self::upload($projectId, $previewField, 'render', ['label' => 'Aperçu de version']);
        $db = Database::instance();
        return $db->transaction(static function (Database $db) use ($projectId, $asset, $p, $note): int {
            $no = (int) $db->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM ai_design_versions WHERE project_id = ?', [$projectId]);
            $id = $db->insert('ai_design_versions', ['project_id' => $projectId, 'version_no' => $no, 'preview_asset_id' => $asset,
                'scene' => $p['scene'], 'note' => $note !== '' ? mb_substr($note, 0, 1000) : null, 'created_by' => Auth::id()]);
            $db->query("UPDATE ai_design_assets SET label = ? WHERE id = ?", ['Aperçu V' . $no, $asset]);
            AuditLog::log('create', 'ai', 'ai_design_version', $id, 'Version V' . $no . ' du projet ' . $p['number']);
            return $id;
        });
    }

    public static function version(int $projectId, int $versionId): array
    {
        $v = Database::instance()->fetch('SELECT * FROM ai_design_versions WHERE id = ? AND project_id = ?', [$versionId, $projectId]);
        if (!$v) {
            throw new \DomainException('Version introuvable.');
        }
        return $v;
    }

    /** Lien de validation sécurisé (jeton 160 bits, expiration selon les paramètres de partage). */
    public static function shareUrl(int $projectId): string
    {
        $p = self::find($projectId);
        $token = $p['share_token'];
        if (!$token || ($p['share_expires_at'] && $p['share_expires_at'] < date('Y-m-d H:i:s', time() + 3 * 86400))) {
            $token = bin2hex(random_bytes(20));
            Database::instance()->update('ai_design_projects', ['share_token' => $token,
                'share_expires_at' => date('Y-m-d H:i:s', time() + max(1, (int) Settings::get('share_link_days', 60)) * 86400)], 'id = :id', ['id' => $projectId]);
        }
        return url('a/' . $token);
    }

    /** Envoi d'une version au client : seul l'aperçu (filigrané) est visible, jamais le fichier de production. */
    public static function send(int $projectId, int $versionId, string $channel, string $recipient = ''): string
    {
        $p = self::find($projectId);
        $v = self::version($projectId, $versionId);
        if ($p['locked_at']) {
            throw new \DomainException('Projet verrouillé : la version approuvée a déjà été validée.');
        }
        if (!$v['preview_asset_id']) {
            throw new \DomainException('Cette version n\'a pas d\'aperçu.');
        }
        $url = self::shareUrl($projectId);
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($projectId, $v, $channel, $recipient): void {
            $db->query("UPDATE ai_design_versions SET status = 'superseded' WHERE project_id = ? AND id <> ? AND status IN ('draft','sent')", [$projectId, $v['id']]);
            $db->update('ai_design_versions', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $v['id']]);
            $db->update('ai_design_projects', ['status' => 'sent'], 'id = :id', ['id' => $projectId]);
            $db->insert('ai_design_approvals', ['project_id' => $projectId, 'version_id' => $v['id'], 'action' => 'sent', 'channel' => in_array($channel, ['whatsapp', 'link', 'email'], true) ? $channel : 'link',
                'actor_name' => $recipient !== '' ? mb_substr($recipient, 0, 120) : null, 'user_id' => Auth::id(), 'ip_address' => null]);
        });
        if ($p['design_order_id']) {
            $db->query("UPDATE design_orders SET status = 'sent_for_validation' WHERE id = ? AND status IN ('new','in_progress','revision')", [$p['design_order_id']]);
        }
        AuditLog::log('send', 'ai', 'ai_design_project', $projectId, 'Version V' . $v['version_no'] . ' envoyée au client (' . $channel . ')');
        return $url;
    }

    /** Projet et version courante d'un lien client (ou null). */
    public static function resolveShare(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        $db = Database::instance();
        $p = $db->fetch('SELECT * FROM ai_design_projects WHERE share_token = ? AND deleted_at IS NULL AND (share_expires_at IS NULL OR share_expires_at > NOW())', [$token]);
        if (!$p) {
            return null;
        }
        $v = $db->fetch("SELECT * FROM ai_design_versions WHERE project_id = ? AND status IN ('sent','approved','changes_requested') ORDER BY version_no DESC LIMIT 1", [$p['id']]);
        return $v ? ['project' => $p, 'version' => $v] : null;
    }

    /**
     * Décision du client (en ligne) ou enregistrée par le designer (accord reçu par téléphone, sur place).
     * L'accord verrouille la version approuvée.
     */
    public static function decide(int $projectId, int $versionId, string $decision, string $name, string $comment, string $channel = 'link', ?string $ip = null): void
    {
        $p = self::find($projectId);
        $v = self::version($projectId, $versionId);
        if (!in_array($decision, ['approved', 'changes_requested'], true)) {
            throw new \DomainException('Décision inconnue.');
        }
        if ($v['status'] !== 'sent') {
            throw new \DomainException('Cette version n\'attend plus de décision.');
        }
        if (mb_strlen(trim($name)) < 2) {
            throw new \DomainException('Indiquez le nom de la personne qui valide.');
        }
        if ($decision === 'changes_requested' && mb_strlen(trim($comment)) < 3) {
            throw new \DomainException('Décrivez les modifications souhaitées.');
        }
        $db = Database::instance();
        $db->transaction(static function (Database $db) use ($p, $v, $decision, $name, $comment, $channel, $ip): void {
            $now = date('Y-m-d H:i:s');
            $db->update('ai_design_versions', ['status' => $decision, 'decided_at' => $now, 'decided_by_name' => mb_substr(trim($name), 0, 120),
                'customer_comment' => trim($comment) !== '' ? mb_substr(trim($comment), 0, 5000) : null], 'id = :id', ['id' => $v['id']]);
            $db->insert('ai_design_approvals', ['project_id' => $p['id'], 'version_id' => $v['id'], 'action' => $decision, 'channel' => $channel === 'internal' ? 'internal' : 'link',
                'actor_name' => mb_substr(trim($name), 0, 120), 'comment' => trim($comment) !== '' ? mb_substr(trim($comment), 0, 5000) : null,
                'user_id' => $channel === 'internal' ? Auth::id() : null, 'ip_address' => $ip]);
            if ($decision === 'approved') {
                $db->update('ai_design_projects', ['status' => 'approved', 'approved_version_id' => $v['id'], 'approved_at' => $now, 'locked_at' => $now,
                    'scene' => $v['scene'] ?? $p['scene']], 'id = :id', ['id' => $p['id']]);
                $db->insert('ai_design_approvals', ['project_id' => $p['id'], 'version_id' => $v['id'], 'action' => 'locked', 'channel' => 'internal',
                    'comment' => 'Verrouillage automatique de la version approuvée', 'user_id' => $channel === 'internal' ? Auth::id() : null]);
            } else {
                $db->update('ai_design_projects', ['status' => 'changes'], 'id = :id', ['id' => $p['id']]);
            }
        });
        if ($p['design_order_id']) {
            if ($decision === 'approved') {
                $db->query("UPDATE design_orders SET status = 'validated', validated_at = NOW() WHERE id = ? AND status NOT IN ('delivered','cancelled')", [$p['design_order_id']]);
            } else {
                $db->query("UPDATE design_orders SET status = 'revision', revisions_count = revisions_count + 1 WHERE id = ? AND status NOT IN ('delivered','cancelled')", [$p['design_order_id']]);
            }
        }
        NotificationService::create('design_feedback', ($decision === 'approved' ? 'Design approuvé : ' : 'Modifications demandées : ') . $p['number'] . ' V' . $v['version_no'],
            mb_substr(trim($name) . ($comment !== '' ? ' — ' . $comment : ''), 0, 300), 'ai/projects/' . $p['id'], $decision === 'approved' ? 'success' : 'warning');
        AuditLog::log($decision === 'approved' ? 'approve' : 'changes', 'ai', 'ai_design_project', (int) $p['id'],
            'V' . $v['version_no'] . ' ' . ($decision === 'approved' ? 'approuvée' : 'à modifier') . ' par ' . $name . ' (' . $channel . ($ip ? ', IP ' . $ip : '') . ')');
    }

    public static function logView(int $projectId, int $versionId, ?string $ip): void
    {
        $db = Database::instance();
        $recent = $db->fetchColumn("SELECT id FROM ai_design_approvals WHERE project_id = ? AND version_id = ? AND action = 'viewed' AND ip_address <=> ? AND created_at > NOW() - INTERVAL 1 HOUR", [$projectId, $versionId, $ip]);
        if (!$recent) {
            $db->insert('ai_design_approvals', ['project_id' => $projectId, 'version_id' => $versionId, 'action' => 'viewed', 'channel' => 'link', 'ip_address' => $ip]);
        }
    }

    /** Déverrouillage (nouvelle demande du client après accord) : motif obligatoire, tracé. */
    public static function unlock(int $projectId, string $reason): void
    {
        $p = self::find($projectId);
        if (!$p['locked_at']) {
            throw new \DomainException('Le projet n\'est pas verrouillé.');
        }
        if ($p['status'] === 'production') {
            throw new \DomainException('Projet déjà en production : créez une copie pour une nouvelle version.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new \DomainException('Indiquez le motif du déverrouillage.');
        }
        $db = Database::instance();
        $db->update('ai_design_projects', ['locked_at' => null, 'status' => 'in_progress', 'approved_version_id' => null, 'approved_at' => null], 'id = :id', ['id' => $projectId]);
        $db->insert('ai_design_approvals', ['project_id' => $projectId, 'version_id' => $p['approved_version_id'], 'action' => 'unlocked', 'comment' => mb_substr(trim($reason), 0, 2000), 'user_id' => Auth::id()]);
        AuditLog::log('unlock', 'ai', 'ai_design_project', $projectId, 'Projet ' . $p['number'] . ' déverrouillé : ' . $reason);
    }

    /**
     * Transfert en production du fichier d'impression (exporté par l'éditeur à la taille réelle).
     * Exige la version approuvée et verrouillée ; sinon seule la permission « ai.override » avec un motif le permet.
     */
    public static function toProduction(int $projectId, string $field, bool $override = false, string $reason = ''): int
    {
        $p = self::find($projectId);
        if (!$p['production_order_id'] && !$p['design_order_id']) {
            throw new \DomainException('Liez d\'abord le projet à un ordre de production ou à une demande de design.');
        }
        $approved = $p['status'] === 'approved' && $p['locked_at'] && $p['approved_version_id'];
        if (!$approved) {
            if (!$override || !Auth::can('ai.override')) {
                throw new \DomainException('Le client n\'a pas approuvé de version : le fichier de production ne peut pas être transmis.');
            }
            if (mb_strlen(trim($reason)) < 5) {
                throw new \DomainException('Indiquez le motif du passage en production sans validation client.');
            }
        }
        $maxKb = 512 * 1024;
        $types = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/tiff' => 'tif', 'image/jpeg' => 'jpg', 'image/svg+xml' => 'svg'];
        $folder = $p['production_order_id'] ? 'production/' . (int) $p['production_order_id'] : 'design/' . (int) $p['design_order_id'];
        [$stored, $mime, $size, $original] = Uploader::privateFile($field, $folder, $types, $maxKb);
        $db = Database::instance();
        $fileId = $db->transaction(static function (Database $db) use ($p, $stored, $mime, $size, $original, $approved, $reason): int {
            $fid = $db->insert('production_files', ['production_order_id' => $p['production_order_id'], 'design_order_id' => $p['design_order_id'], 'file_type' => 'artwork',
                'original_name' => $original, 'stored_name' => $stored, 'mime_type' => $mime, 'file_size' => $size,
                'description' => mb_substr('Fichier d\'impression ' . $p['number'] . ($approved ? ' (version approuvée par le client)' : ' — SANS validation client : ' . $reason), 0, 255),
                'uploaded_by' => Auth::id()]);
            $db->update('ai_design_projects', ['status' => 'production', 'production_at' => date('Y-m-d H:i:s'), 'production_file_id' => $fid, 'locked_at' => $p['locked_at'] ?: date('Y-m-d H:i:s')], 'id = :id', ['id' => $p['id']]);
            $db->insert('ai_design_approvals', ['project_id' => $p['id'], 'version_id' => $p['approved_version_id'], 'action' => $approved ? 'production' : 'production_override',
                'comment' => $approved ? 'Fichier transmis à la production' : mb_substr(trim($reason), 0, 2000), 'user_id' => Auth::id()]);
            return $fid;
        });
        AuditLog::log('production', 'ai', 'ai_design_project', $projectId, 'Fichier d\'impression ' . $p['number'] . ' transmis en production' . ($approved ? '' : ' SANS validation : ' . $reason));
        return $fileId;
    }

    public static function approvals(int $projectId): array
    {
        return Database::instance()->fetchAll('SELECT a.*, v.version_no, u.full_name AS user_name FROM ai_design_approvals a LEFT JOIN ai_design_versions v ON v.id = a.version_id
            LEFT JOIN users u ON u.id = a.user_id WHERE a.project_id = ? ORDER BY a.id DESC LIMIT 100', [$projectId]);
    }

    /* ------------------------------------------------------------------ Coûts */

    /** Coût IA d'un projet (journal d'utilisation) et prix client conseillé. */
    public static function costs(int $projectId): array
    {
        $r = Database::instance()->fetch('SELECT COUNT(*) AS calls, SUM(success) AS ok, COALESCE(SUM(images), 0) AS images, COALESCE(SUM(cost_mad), 0) AS cost,
            SUM(actual_cost_usd IS NOT NULL) AS actual FROM ai_usage_logs WHERE project_id = ?', [$projectId]);
        $cost = (float) $r['cost'];
        $margin = (float) Settings::get('ai_margin_pct', 100);
        $perImage = (float) Settings::get('ai_customer_price_mad', 0);
        $price = $perImage > 0 ? max($perImage * (int) $r['images'], $cost) : $cost * (1 + $margin / 100);
        return ['calls' => (int) $r['calls'], 'succeeded' => (int) $r['ok'], 'images' => (int) $r['images'], 'cost_mad' => round($cost, 2),
            'actual_calls' => (int) $r['actual'], 'price_mad' => round($price, 2), 'margin_pct' => $margin];
    }

    /* ------------------------------------------------------------------ Modèles (bibliothèque) */

    public static function saveTemplate(int $projectId, array $in, ?string $thumbField = null): int
    {
        $p = self::find($projectId);
        if (!$p['scene']) {
            throw new \DomainException('Enregistrez d\'abord une mise en page dans l\'éditeur.');
        }
        $name = trim((string) ($in['name'] ?? '')) ?: $p['title'];
        $cat = in_array($in['category'] ?? '', self::CATEGORIES, true) ? $in['category'] : ($p['category'] ?: 'other');
        $thumb = null;
        if ($thumbField && Uploader::has($thumbField)) {
            [$thumb] = Uploader::privateFile($thumbField, 'ai/templates', ['image/png' => 'png', 'image/jpeg' => 'jpg'], 4096);
        }
        $id = Database::instance()->insert('ai_design_templates', ['name' => mb_substr($name, 0, 160), 'category' => $cat, 'unit' => $p['unit'], 'width' => $p['width'],
            'height' => $p['height'], 'bleed_mm' => $p['bleed_mm'], 'safe_mm' => $p['safe_mm'], 'dpi' => $p['dpi'], 'scene' => self::detachScene((string) $p['scene'], $projectId),
            'thumb_path' => $thumb, 'tags' => mb_substr(trim((string) ($in['tags'] ?? '')), 0, 255) ?: null, 'is_company' => !empty($in['is_company']) ? 1 : 0, 'created_by' => Auth::id()]);
        AuditLog::log('create', 'ai', 'ai_design_template', $id, 'Modèle de design « ' . $name . ' »');
        return $id;
    }

    /** Les images d'un projet sont intégrées au modèle (data URL) pour qu'il reste autonome. */
    private static function detachScene(string $scene, int $projectId): string
    {
        return (string) preg_replace_callback('#"src":"(?:[^"]*?/)?ai/assets/(\d+)/file[^"]*"#', static function ($m) use ($projectId) {
            $a = self::asset((int) $m[1]);
            if (!$a || (int) $a['project_id'] !== $projectId || $a['bytes'] > 3_000_000) {
                return $m[0];
            }
            return '"src":"data:' . $a['mime'] . ';base64,' . base64_encode((string) file_get_contents(BASE_PATH . '/storage/uploads/' . $a['file_path'])) . '"';
        }, $scene);
    }

    public static function template(int $id): array
    {
        $t = Database::instance()->fetch('SELECT * FROM ai_design_templates WHERE id = ? AND deleted_at IS NULL', [$id]);
        if (!$t) {
            throw new \DomainException('Modèle introuvable.');
        }
        return $t;
    }

    public static function useTemplate(int $templateId, array $in = []): int
    {
        $t = self::template($templateId);
        $id = self::create(['kind' => $t['category'] === 'social' ? 'social' : 'design', 'title' => trim((string) ($in['title'] ?? '')) ?: $t['name'], 'category' => $t['category'],
            'customer_id' => $in['customer_id'] ?? null, 'production_order_id' => $in['production_order_id'] ?? null, 'unit' => $t['unit'], 'width' => $t['width'], 'height' => $t['height'],
            'dpi' => $t['dpi'], 'bleed_mm' => $t['bleed_mm'], 'safe_mm' => $t['safe_mm'], 'scene' => $t['scene']]);
        Database::instance()->query('UPDATE ai_design_templates SET uses = uses + 1 WHERE id = ?', [$templateId]);
        return $id;
    }

    public static function duplicateTemplate(int $id): int
    {
        $t = self::template($id);
        unset($t['id'], $t['created_at'], $t['updated_at'], $t['deleted_at']);
        $t['name'] = mb_substr($t['name'] . ' (copie)', 0, 160);
        $t['uses'] = 0;
        $t['is_favorite'] = 0;
        $t['created_by'] = Auth::id();
        if ($t['thumb_path'] && is_file(BASE_PATH . '/storage/uploads/' . $t['thumb_path'])) {
            $new = 'ai/templates/' . bin2hex(random_bytes(16)) . '.' . pathinfo($t['thumb_path'], PATHINFO_EXTENSION);
            copy(BASE_PATH . '/storage/uploads/' . $t['thumb_path'], BASE_PATH . '/storage/uploads/' . $new);
            $t['thumb_path'] = $new;
        }
        return Database::instance()->insert('ai_design_templates', $t);
    }

    /* ------------------------------------------------------------------ Nettoyage */

    /** Masques temporaires (> 1 jour) et fichiers des projets supprimés au-delà de la durée de conservation. */
    public static function cleanup(): string
    {
        $n = 0;
        $tmp = BASE_PATH . '/storage/uploads/ai/tmp';
        foreach (glob($tmp . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - 86400) {
                @unlink($f);
                $n++;
            }
        }
        $days = max(7, (int) Settings::get('ai_retention_days', 90));
        $db = Database::instance();
        $rows = $db->fetchAll('SELECT a.id, a.file_path FROM ai_design_assets a JOIN ai_design_projects p ON p.id = a.project_id
            WHERE (p.deleted_at IS NOT NULL AND p.deleted_at < NOW() - INTERVAL ' . $days . ' DAY)
               OR (a.deleted_at IS NOT NULL AND a.deleted_at < NOW() - INTERVAL ' . $days . ' DAY) LIMIT 500');
        foreach ($rows as $r) {
            if (self::safeRel($r['file_path'])) {
                @unlink(BASE_PATH . '/storage/uploads/' . $r['file_path']);
            }
            $db->query('UPDATE ai_design_versions SET preview_asset_id = NULL WHERE preview_asset_id = ?', [$r['id']]);
            $db->query('UPDATE ai_design_projects SET main_asset_id = NULL WHERE main_asset_id = ?', [$r['id']]);
            $db->query('DELETE FROM ai_design_assets WHERE id = ?', [$r['id']]);
            $n++;
        }
        return $n . ' fichier(s) supprimé(s)';
    }

    public static function customerName(?int $id): ?string
    {
        if (!$id) {
            return null;
        }
        $c = Database::instance()->fetch('SELECT * FROM customers WHERE id = ?', [$id]);
        return $c ? CustomerService::displayName($c) : null;
    }
}
