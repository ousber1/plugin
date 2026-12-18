<?php
declare(strict_types=1);

namespace App\Services\Proof;

use App\Core\Settings;
use App\Services\Preflight\PreflightService;

/**
 * Stockage privé des fichiers d'épreuve (storage/proofs, hors racine web, accès refusé par .htaccess).
 * Validation du contenu réel (même contrôle que le preflight : signature, extension, contenu exécutable),
 * empreinte SHA-256 de chaque fichier et de chaque version, vignettes.
 */
final class ProofFiles
{
    public const MIME = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'tiff' => 'image/tiff', 'svg' => 'image/svg+xml'];

    public static function dir(): string
    {
        $root = BASE_PATH . '/storage/proofs';
        $d = $root . (defined('HOC_TESTING') ? '/tests' : '');
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        if (!is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
            @file_put_contents($root . '/index.html', '');
        }
        return $d;
    }

    /** Chemin absolu d'un fichier stocké (le chemin relatif est revalidé : aucune sortie du dossier possible). */
    public static function path(string $relative): string
    {
        if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}(_thumb)?\.(pdf|png|jpg|tiff|svg)$#', $relative)) {
            throw new \DomainException('Chemin de fichier invalide.');
        }
        return self::dir() . '/' . $relative;
    }

    public static function newRelative(string $type, bool $thumb = false): string
    {
        $sub = date('Y/m');
        if (!is_dir(self::dir() . '/' . $sub)) {
            @mkdir(self::dir() . '/' . $sub, 0750, true);
        }
        return $sub . '/' . bin2hex(random_bytes(16)) . ($thumb ? '_thumb' : '') . '.' . $type;
    }

    public static function maxBytes(): int
    {
        return max(1, min(500, (int) Settings::get('proof_max_mb', 100))) * 1048576;
    }

    /** Type réel du fichier (pdf, png, jpg, tiff, svg) ou exception. */
    public static function detect(string $path, string $originalName): string
    {
        if (is_file($path) && filesize($path) > self::maxBytes()) {
            throw new \DomainException('Fichier trop volumineux (maximum ' . (int) round(self::maxBytes() / 1048576) . ' Mo).');
        }
        $type = PreflightService::detect($path, $originalName);
        if ($type === 'svg') {
            $svg = (string) file_get_contents($path, false, null, 0, 2 * 1048576);
            // Les SVG sont affichés comme images (aucun script exécuté) ; on refuse néanmoins le contenu actif
            if (preg_match('/<script[\s>]|\son[a-z]+\s*=|javascript:|<foreignObject/i', $svg)) {
                throw new \DomainException('SVG refusé : il contient du code actif (script, évènements). Exportez-le sans script ou en PDF.');
            }
        }
        return $type;
    }

    /** Métadonnées : dimensions en pixels (images), nombre de pages (PDF). */
    public static function inspect(string $path, string $type): array
    {
        $out = ['width_px' => null, 'height_px' => null, 'page_count' => null];
        if (in_array($type, ['png', 'jpg', 'tiff'], true)) {
            $i = @getimagesize($path);
            if ($i) {
                $out['width_px'] = (int) $i[0];
                $out['height_px'] = (int) $i[1];
            }
            $out['page_count'] = 1;
        } elseif ($type === 'svg') {
            $head = (string) file_get_contents($path, false, null, 0, 8192);
            if (preg_match('/<svg[^>]*\bviewBox\s*=\s*["\']\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/i', $head, $m)) {
                $out['width_px'] = (int) round((float) $m[1]);
                $out['height_px'] = (int) round((float) $m[2]);
            }
            $out['page_count'] = 1;
        } else {
            $out['page_count'] = self::pdfPages($path);
        }
        return $out;
    }

    /** Nombre de pages d'un PDF (pdfinfo si disponible, sinon comptage des objets /Page). */
    public static function pdfPages(string $path): ?int
    {
        if (function_exists('exec') && is_executable('/usr/bin/pdfinfo')) {
            $o = [];
            @exec('/usr/bin/pdfinfo ' . escapeshellarg($path) . ' 2>/dev/null', $o);
            foreach ($o as $l) {
                if (preg_match('/^Pages:\s+(\d+)/', $l, $m)) {
                    return (int) $m[1];
                }
            }
        }
        $data = (string) file_get_contents($path);
        $n = preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $data);
        if ($n) {
            return (int) $n;
        }
        return preg_match('#/Count\s+(\d+)#', $data, $m) ? (int) $m[1] : null;
    }

    /** Empreinte d'une version : liste triée « sha256 nom » → SHA-256. */
    public static function versionChecksum(array $files): string
    {
        $lines = [];
        foreach ($files as $f) {
            $lines[] = $f['sha256'] . '  ' . $f['original_name'];
        }
        return hash('sha256', implode("\n", $lines));
    }

    /**
     * Contrôle d'intégrité : chaque fichier sur disque a encore son empreinte enregistrée,
     * et l'empreinte de la version correspond. Retourne la liste des anomalies (vide = intact).
     */
    public static function verify(array $version, array $files): array
    {
        $problems = [];
        foreach ($files as $f) {
            try {
                $p = self::path((string) $f['stored_path']);
            } catch (\DomainException) {
                $problems[] = $f['original_name'] . ' : chemin invalide';
                continue;
            }
            if (!is_file($p)) {
                $problems[] = $f['original_name'] . ' : fichier absent';
            } elseif (!hash_equals((string) $f['sha256'], (string) hash_file('sha256', $p))) {
                $problems[] = $f['original_name'] . ' : contenu modifié (empreinte différente)';
            }
        }
        if ($version['checksum'] !== null && !hash_equals((string) $version['checksum'], self::versionChecksum($files))) {
            $problems[] = 'empreinte de la version différente';
        }
        return $problems;
    }

    /**
     * Vignette PNG serveur pour PNG / JPG (GD). Les PDF / TIFF / SVG reçoivent leur vignette
     * du navigateur (rendu pdf.js / UTIF) via saveThumbFromDataUrl().
     */
    public static function serverThumb(string $path, string $type): ?string
    {
        if (!in_array($type, ['png', 'jpg'], true) || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info || $info[0] * $info[1] > 60_000_000) {
            return null;
        }
        $src = $type === 'png' ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if (!$src) {
            return null;
        }
        $rel = self::writeThumb($src, (int) $info[0], (int) $info[1]);
        imagedestroy($src);
        return $rel;
    }

    /** Vignette envoyée par le navigateur (data URL PNG, 1200 px max). */
    public static function saveThumbFromDataUrl(string $dataUrl): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new \DomainException('Aperçu invalide.');
        }
        $raw = base64_decode($m[1], true);
        if ($raw === false || strlen($raw) > 6 * 1048576 || !str_starts_with($raw, "\x89PNG\r\n\x1a\n")) {
            throw new \DomainException('Aperçu invalide.');
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            throw new \DomainException('Aperçu illisible.');
        }
        $rel = self::writeThumb($src, imagesx($src), imagesy($src));
        imagedestroy($src);
        if ($rel === null) {
            throw new \DomainException('Aperçu non enregistré.');
        }
        return $rel;
    }

    private static function writeThumb(\GdImage $src, int $w, int $h): ?string
    {
        $k = min(1, 1200 / max($w, $h));
        $tw = max(1, (int) round($w * $k));
        $th = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        $rel = self::newRelative('png', true);
        $ok = imagepng($dst, self::dir() . '/' . $rel, 6);
        imagedestroy($dst);
        return $ok ? $rel : null;
    }

    /** Taille totale du stockage des épreuves (octets). */
    public static function storageSize(): int
    {
        $n = 0;
        $dir = self::dir();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            $n += $f->getSize();
        }
        return $n;
    }

    /** Envoi d'un fichier (aperçu inline ou téléchargement). SVG et PDF servis en bac à sable (aucun script). */
    public static function send(string $path, string $mime, string $name, bool $download): never
    {
        $name = preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', $name) ?: 'fichier';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox");
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }
}
