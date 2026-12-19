<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Auth;
use App\Services\Preflight\PreflightService;

/**
 * Fichiers envoyés par les clients : contrôle du contenu réel (signature binaire), stockage privé
 * (storage/portal, nom aléatoire), empreinte SHA-256, versions successives et avertissements
 * automatiques (résolution, dimensions, fonds perdus, couleurs) via le module de contrôle des fichiers.
 * Les fichiers du client ne sont JAMAIS modifiés : les avertissements sont seulement informatifs.
 */
final class PortalFiles
{
    public const MIME = [
        'pdf' => 'application/pdf', 'ai' => 'application/illustrator', 'eps' => 'application/postscript', 'svg' => 'image/svg+xml',
        'psd' => 'image/vnd.adobe.photoshop', 'tif' => 'image/tiff', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'zip' => 'application/zip',
    ];
    private const EXT = [
        'pdf' => ['pdf'], 'ai' => ['ai'], 'eps' => ['eps', 'epsf', 'ps'], 'svg' => ['svg'], 'psd' => ['psd', 'psb'],
        'tif' => ['tif', 'tiff'], 'png' => ['png'], 'jpg' => ['jpg', 'jpeg'], 'zip' => ['zip'],
    ];

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/portal';
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
            @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        return $d;
    }

    public static function path(string $stored): string
    {
        if (!preg_match('#^\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $stored)) {
            throw new \DomainException('Chemin de fichier invalide.');
        }
        return self::dir() . '/' . $stored;
    }

    public static function maxBytes(): int
    {
        return max(1, (int) Portal::setting('portal_max_upload_mb', 100)) * 1024 * 1024;
    }

    /** Type réel du fichier d'après son contenu ; l'extension doit correspondre. */
    public static function detect(string $path, string $name): string
    {
        if (!is_file($path) || filesize($path) === 0) {
            throw new \DomainException(t('op.err.file_empty'));
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        if (str_starts_with($head, 'MZ') || str_starts_with($head, "\x7fELF") || str_starts_with($head, '#!') || preg_match('/<\?php|<\?=/i', $head)) {
            throw new \DomainException(t('op.err.file_exec'));
        }
        $type = match (true) {
            str_starts_with($head, '%PDF-') => $ext === 'ai' ? 'ai' : 'pdf',
            str_starts_with($head, '%!PS') => $ext === 'ai' ? 'ai' : 'eps',
            str_starts_with($head, "\xC5\xD0\xD3\xC6") => 'eps',
            str_starts_with($head, '8BPS') => 'psd',
            str_starts_with($head, "II*\0"), str_starts_with($head, "MM\0*") => 'tif',
            str_starts_with($head, "\x89PNG\r\n\x1a\n") => 'png',
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($head, "PK\x03\x04"), str_starts_with($head, "PK\x05\x06") => 'zip',
            (bool) preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $head) => 'svg',
            default => null,
        };
        if ($type === null) {
            throw new \DomainException(t('op.err.file_type', ['ext' => $ext ?: '?']));
        }
        if (!in_array($ext, self::EXT[$type], true)) {
            throw new \DomainException(t('op.err.file_ext', ['ext' => $ext, 'type' => strtoupper($type)]));
        }
        if ($type === 'svg' && preg_match('/<script|on[a-z]+\s*=|javascript:/i', (string) file_get_contents($path, false, null, 0, 2 * 1024 * 1024))) {
            // Conservé tel quel mais jamais servi en ligne (téléchargement forcé) ; signalé à l'équipe
            return 'svg';
        }
        return $type;
    }

    /**
     * Enregistre un fichier pour une demande. $move = true pour un fichier envoyé (move_uploaded_file).
     * Retourne l'id du fichier.
     */
    public static function store(int $requestId, ?int $itemId, string $tmp, string $name, bool $byCustomer, ?string $note = null, ?int $replacesId = null, bool $move = true): int
    {
        $db = Portal::db();
        $req = $db->fetch('SELECT * FROM portal_order_requests WHERE id = ?', [$requestId]);
        if (!$req) {
            throw new \DomainException(t('op.err.not_found'));
        }
        if (in_array($req['status'], ['completed', 'cancelled'], true)) {
            throw new \DomainException(t('op.err.closed'));
        }
        if ($itemId && !$db->fetchColumn('SELECT id FROM portal_order_items WHERE id = ? AND request_id = ?', [$itemId, $requestId])) {
            $itemId = null;
        }
        $size = (int) @filesize($tmp);
        if ($size > self::maxBytes()) {
            throw new \DomainException(t('op.err.file_size', ['mb' => (int) Portal::setting('portal_max_upload_mb', 100)]));
        }
        $active = (int) $db->fetchColumn('SELECT COUNT(*) FROM portal_order_files WHERE request_id = ? AND superseded_at IS NULL', [$requestId]);
        if (!$replacesId && $active >= (int) Portal::setting('portal_max_files', 20)) {
            throw new \DomainException(t('op.err.file_count', ['n' => (int) Portal::setting('portal_max_files', 20)]));
        }
        $type = self::detect($tmp, $name);
        $prev = null;
        if ($replacesId) {
            $prev = $db->fetch('SELECT * FROM portal_order_files WHERE id = ? AND request_id = ? AND superseded_at IS NULL', [$replacesId, $requestId]);
            if (!$prev) {
                throw new \DomainException(t('op.err.not_found'));
            }
            $itemId = $prev['item_id'] ? (int) $prev['item_id'] : $itemId;
        }
        $dir = self::dir() . '/' . $requestId;
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $stored = $requestId . '/' . bin2hex(random_bytes(16)) . '.' . $type;
        $target = self::dir() . '/' . $stored;
        $ok = $move ? @move_uploaded_file($tmp, $target) : @copy($tmp, $target);
        if (!$ok) {
            throw new \RuntimeException(t('op.err.file_save'));
        }
        @chmod($target, 0640);
        $item = $itemId ? $db->fetch('SELECT i.*, p.preflight_profile_id FROM portal_order_items i LEFT JOIN portal_products p ON p.id = i.portal_product_id WHERE i.id = ?', [$itemId]) : null;
        $info = self::analyze($target, $type, $item);
        $original = mb_substr(preg_replace('/[^\p{L}\p{N}._\- ()]/u', '_', basename($name)) ?: 'fichier', 0, 200);
        $id = $db->transaction(function () use ($db, $requestId, $itemId, $replacesId, $prev, $original, $stored, $type, $target, $info, $note, $byCustomer): int {
            if ($prev) {
                $db->query('UPDATE portal_order_files SET superseded_at = NOW() WHERE id = ?', [$prev['id']]);
            }
            return $db->insert('portal_order_files', [
                'request_id' => $requestId, 'item_id' => $itemId, 'replaces_id' => $replacesId, 'version_no' => $prev ? (int) $prev['version_no'] + 1 : 1,
                'original_name' => $original, 'stored_name' => $stored, 'file_type' => $type, 'mime_type' => self::MIME[$type], 'file_size' => (int) filesize($target),
                'sha256' => hash_file('sha256', $target), 'width_px' => $info['width_px'], 'height_px' => $info['height_px'], 'dpi' => $info['dpi'],
                'width_mm' => $info['width_mm'], 'height_mm' => $info['height_mm'], 'pages' => $info['pages'], 'color_mode' => $info['color'],
                'warnings' => json_encode($info['warnings'], JSON_UNESCAPED_UNICODE), 'customer_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
                'uploaded_by_customer' => $byCustomer ? 1 : 0, 'uploaded_by' => $byCustomer ? null : Auth::id(),
            ]);
        });
        if (in_array($type, ['png', 'jpg'], true)) {
            self::thumb($target);
        }
        return $id;
    }

    /** Analyse non destructive et avertissements. */
    public static function analyze(string $path, string $type, ?array $item): array
    {
        $r = ['width_px' => null, 'height_px' => null, 'dpi' => null, 'width_mm' => null, 'height_mm' => null, 'pages' => null, 'color' => null, 'warnings' => []];
        $warn = static function (string $level, string $code, array $params = [], string $src = 'op') use (&$r): void {
            $r['warnings'][] = ['level' => $level, 'code' => $code, 'params' => $params, 'src' => $src];
        };
        if (in_array($type, ['ai', 'eps', 'psd', 'zip'], true)) {
            $warn('info', 'manual_check', ['type' => strtoupper($type)]);
            return $r;
        }
        $ew = $item && $item['width_cm'] ? (float) $item['width_cm'] * 10 : null;
        $eh = $item && $item['height_cm'] ? (float) $item['height_cm'] * 10 : null;
        try {
            $profile = PreflightService::profile((int) ($item['preflight_profile_id'] ?? 0));
            $res = PreflightService::inspectFile($path, $type === 'tif' ? 'tiff' : $type, $profile, $ew, $eh);
            $a = $res['analysis'];
            $r['width_mm'] = $res['w_mm'] !== null ? round((float) $res['w_mm'], 1) : null;
            $r['height_mm'] = $res['h_mm'] !== null ? round((float) $res['h_mm'], 1) : null;
            $r['pages'] = $res['pages'] ?? null;
            if (isset($a['width'])) {
                $r['width_px'] = (int) $a['width'] ?: null;
                $r['height_px'] = (int) $a['height'] ?: null;
                $r['dpi'] = $a['dpi_x'] ? (int) round((float) $a['dpi_x']) : null;
                $r['color'] = $a['color'] ?? null;
            } elseif (!empty($a['colors'])) {
                $r['color'] = implode('+', array_slice(array_keys(array_filter((array) $a['colors'])), 0, 3)) ?: null;
            }
            foreach ($res['check']['issues'] as $i) {
                if (in_array($i['severity'], ['error', 'warning'], true)) {
                    $warn($i['severity'] === 'error' ? 'danger' : 'warning', (string) $i['code'], (array) $i['params'], 'pf');
                }
            }
        } catch (\Throwable $e) {
            $warn('warning', 'analysis_failed', ['msg' => mb_substr($e->getMessage(), 0, 120)]);
        }
        // Contrôles propres au portail, indépendants du profil
        $min = (int) Portal::setting('portal_min_dpi', 150);
        if ($r['width_px'] && $ew && $ew > 0) {
            $eff = (int) floor($r['width_px'] / ($ew / 25.4));
            if ($eff < $min) {
                $warn('warning', 'low_resolution', ['dpi' => $eff, 'min' => $min]);
            }
        } elseif ($r['dpi'] && $r['dpi'] < $min && $type !== 'svg') {
            $warn('warning', 'low_resolution', ['dpi' => $r['dpi'], 'min' => $min]);
        }
        if ($ew && $eh && $r['width_mm'] && $r['height_mm']) {
            $ratioFile = $r['width_mm'] / max(0.1, $r['height_mm']);
            $ratioWant = $ew / $eh;
            if (abs($ratioFile - $ratioWant) / $ratioWant > 0.05 && abs($ratioFile - 1 / $ratioWant) * $ratioWant > 0.05) {
                $warn('warning', 'wrong_proportions', ['file' => round($r['width_mm'] / 10, 1) . ' × ' . round($r['height_mm'] / 10, 1), 'want' => round($ew / 10, 1) . ' × ' . round($eh / 10, 1)]);
            }
        }
        if ($r['color'] === 'rgb' && in_array($type, ['pdf', 'tif'], true)) {
            $warn('info', 'rgb_color');
        }
        // Avertissements uniques (un contrôle peut être remonté par les deux moteurs)
        $seen = [];
        $r['warnings'] = array_values(array_filter($r['warnings'], static function ($w) use (&$seen) {
            $k = $w['code'];
            return isset($seen[$k]) ? false : ($seen[$k] = true);
        }));
        return $r;
    }

    public static function warningText(array $w): string
    {
        $key = ($w['src'] ?? 'op') === 'pf' ? 'pf.issue.' . $w['code'] : 'op.warn.' . $w['code'];
        $txt = t($key, array_map(static fn($v) => is_scalar($v) ? (string) $v : json_encode($v), (array) ($w['params'] ?? [])));
        return $txt === $key ? t('op.warn.generic', ['code' => (string) $w['code']]) : $txt;
    }

    private static function thumb(string $path): void
    {
        if (!function_exists('imagecreatefromstring') || filesize($path) > 40 * 1024 * 1024) {
            return;
        }
        $info = @getimagesize($path);
        if (!$info || $info[0] * $info[1] > 40000000) {
            return;
        }
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (!$src) {
            return;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $s = min(1, 640 / max($w, $h));
        $dst = imagecreatetruecolor(max(1, (int) ($w * $s)), max(1, (int) ($h * $s)));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        imagejpeg($dst, self::thumbPath($path), 82);
        imagedestroy($src);
        imagedestroy($dst);
    }

    public static function thumbPath(string $path): string
    {
        return preg_replace('/\.[a-z]+$/', '.thumb.jpg', $path);
    }

    public static function files(int $requestId, bool $includeSuperseded = true): array
    {
        $rows = Portal::db()->fetchAll('SELECT f.*, i.label AS item_label, u.full_name AS uploader FROM portal_order_files f LEFT JOIN portal_order_items i ON i.id = f.item_id
            LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.request_id = ?' . ($includeSuperseded ? '' : ' AND f.superseded_at IS NULL') . ' ORDER BY f.item_id, f.created_at, f.id', [$requestId]);
        foreach ($rows as &$r) {
            $r['warnings'] = (array) json_decode((string) $r['warnings'], true);
        }
        return $rows;
    }

    public static function send(array $f, bool $download, bool $thumb = false): never
    {
        $path = self::path((string) $f['stored_name']);
        if ($thumb) {
            $t = self::thumbPath($path);
            if (is_file($t)) {
                [$path, $f['mime_type'], $download] = [$t, 'image/jpeg', false];
            }
        }
        if (!is_file($path)) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        // SVG, PDF, AI… : jamais interprétés par le navigateur sur notre domaine, sauf images matricielles sûres
        $inline = !$download && in_array($f['mime_type'], ['image/png', 'image/jpeg', 'application/pdf'], true);
        header('Content-Type: ' . ($inline ? $f['mime_type'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._() -]/', '_', (string) $f['original_name']) . '"');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public static function setDesignerNote(int $fileId, string $note): void
    {
        Portal::db()->query('UPDATE portal_order_files SET designer_note = ? WHERE id = ?', [mb_substr(trim($note), 0, 500) ?: null, $fileId]);
    }

    /** Copie les fichiers courants vers l'ordre de production (fichiers « maquette » du POS). */
    public static function copyToProduction(int $requestId, int $poId): int
    {
        $db = Portal::db();
        $n = 0;
        foreach (self::files($requestId, false) as $f) {
            if ($f['production_file_id']) {
                continue;
            }
            $src = self::path((string) $f['stored_name']);
            if (!is_file($src)) {
                continue;
            }
            $ext = in_array($f['file_type'], ['pdf', 'png', 'jpg', 'svg', 'eps', 'ai', 'zip'], true) ? $f['file_type'] : 'bin';
            if ($ext === 'bin') {
                $ext = $f['file_type'] === 'tif' ? 'tif' : 'psd';
            }
            $rel = 'production/' . $poId . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
            $dst = BASE_PATH . '/storage/uploads/' . $rel;
            @mkdir(dirname($dst), 0750, true);
            if (!@copy($src, $dst)) {
                continue;
            }
            $pfId = $db->insert('production_files', [
                'production_order_id' => $poId, 'file_type' => 'artwork', 'original_name' => $f['original_name'], 'stored_name' => $rel,
                'mime_type' => $f['mime_type'], 'file_size' => $f['file_size'], 'uploaded_by' => Auth::id(),
                'description' => mb_substr('Portail client — ' . ($f['item_label'] ?: 'commande') . ' (v' . $f['version_no'] . ')' . ($f['customer_note'] ? ' : ' . $f['customer_note'] : ''), 0, 255),
            ]);
            $db->query('UPDATE portal_order_files SET production_file_id = ? WHERE id = ?', [$pfId, $f['id']]);
            $n++;
        }
        return $n;
    }
}
