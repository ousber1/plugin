<?php
declare(strict_types=1);

namespace App;

/**
 * Front-end optimisation: HTML output filter (lazy images, WebP, minify) and the image optimiser
 * for the media library (resize, recompress, WebP copies, originals kept for restore).
 */
final class Optimizer
{
    /** Any output filter switched on? */
    public static function active(): bool
    {
        return setting('opt_lazy', '1') === '1' || setting('opt_webp', '0') === '1' || setting('opt_minify', '0') === '1';
    }

    public static function filter(string $html): string
    {
        if (!str_contains($html, '</html>')) {
            return $html;
        }
        if (setting('opt_lazy', '1') === '1') {
            $skip = max(0, (int) setting('opt_lazy_skip', '1'));
            $i    = 0;
            $html = (string) preg_replace_callback('#<img\b[^>]*>#i', static function ($m) use (&$i, $skip) {
                $tag = $m[0];
                $i++;
                if ($i <= $skip || preg_match('/\sloading=/i', $tag)) {
                    return $tag;
                }
                return preg_replace('#\s*/?>$#', ' loading="lazy" decoding="async"$0', $tag, 1);
            }, $html);
        }
        if (setting('opt_webp', '0') === '1') {
            $base = base_path();
            $html = (string) preg_replace_callback('#(["\'\s,(])(' . preg_quote($base, '#') . '/uploads/[A-Za-z0-9/_\-.]+)\.(jpe?g|png)(?=["\'\s,)])#i', static function ($m) use ($base) {
                $rel = substr($m[2], strlen($base)) . '.' . $m[3];
                $webp = APP_ROOT . preg_replace('/\.(jpe?g|png)$/i', '.webp', $rel);
                return is_file($webp) ? $m[1] . $m[2] . '.webp' : $m[0];
            }, $html);
        }
        if (setting('opt_minify', '0') === '1') {
            $parts = preg_split('#(<(pre|textarea|script|style)\b.*?</\2>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
            $out   = '';
            for ($k = 0, $n = count($parts); $k < $n; $k++) {
                $p = $parts[$k];
                if (preg_match('#^<(pre|textarea|script|style)\b#i', $p)) {
                    $out .= $p;
                    $k++; // skip the captured tag name
                    continue;
                }
                $p = (string) preg_replace('#<!--(?!bcn|/bcn|\[if).*?-->#s', '', $p);
                $p = (string) preg_replace('/>\s+</', '> <', $p);
                $out .= (string) preg_replace('/[ \t]*\n[\s]*/', "\n", $p);
            }
            $html = $out;
        }
        return $html;
    }

    public static function gdReady(): bool
    {
        return function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng');
    }

    public static function webpReady(): bool
    {
        return function_exists('imagewebp');
    }

    /** Media rows that still have no optimised WebP copy (or were never processed). */
    public static function pending(): array
    {
        $out = [];
        foreach (DB::all("SELECT * FROM media WHERE mime IN ('image/jpeg','image/png') ORDER BY id") as $m) {
            $file = APP_ROOT . '/' . ltrim($m['path'], '/');
            if (is_file($file) && !is_file(self::backupPath($m['path']))) {
                $out[] = $m;
            }
        }
        return $out;
    }

    private static function backupPath(string $rel): string
    {
        return APP_ROOT . '/storage/originals/' . ltrim($rel, '/');
    }

    /** Optimise up to $limit images. @return array{done:int, saved:int, errors:array} */
    public static function optimise(int $limit = 20): array
    {
        $done   = 0;
        $saved  = 0;
        $errors = [];
        if (!self::gdReady()) {
            return ['done' => 0, 'saved' => 0, 'errors' => ['The PHP GD extension is not enabled on this server. Turn it on in cPanel → Select PHP Version → Extensions.']];
        }
        $max     = max(640, min(4000, (int) setting('img_max_width', '1920')));
        $quality = max(50, min(95, (int) setting('img_quality', '82')));
        foreach (array_slice(self::pending(), 0, $limit) as $m) {
            $rel  = ltrim($m['path'], '/');
            $file = APP_ROOT . '/' . $rel;
            $before = (int) filesize($file);
            $img = $m['mime'] === 'image/png' ? @imagecreatefrompng($file) : @imagecreatefromjpeg($file);
            if (!$img) {
                $errors[] = $m['name'] . ': could not be read.';
                continue;
            }
            $bak = self::backupPath($rel);
            if (!is_dir(dirname($bak))) {
                @mkdir(dirname($bak), 0775, true);
            }
            if (!@copy($file, $bak)) {
                $errors[] = $m['name'] . ': could not keep a backup, skipped.';
                imagedestroy($img);
                continue;
            }
            $w = imagesx($img);
            $h = imagesy($img);
            if ($w > $max) {
                $scaled = imagescale($img, $max, (int) round($h * $max / $w), IMG_BICUBIC);
                if ($scaled) {
                    imagedestroy($img);
                    $img = $scaled;
                    [$w, $h] = [imagesx($img), imagesy($img)];
                }
            }
            $tmp = $file . '.tmp';
            if ($m['mime'] === 'image/png') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
                $ok = imagepng($img, $tmp, 9);
            } else {
                imageinterlace($img, true);
                $ok = imagejpeg($img, $tmp, $quality);
            }
            if ($ok && filesize($tmp) > 0 && (filesize($tmp) < $before || $w < (int) $m['width'])) {
                rename($tmp, $file);
            } else {
                @unlink($tmp);
            }
            if (self::webpReady()) {
                if ($m['mime'] === 'image/png') {
                    imagepalettetotruecolor($img);
                }
                @imagewebp($img, (string) preg_replace('/\.(jpe?g|png)$/i', '.webp', $file), $quality);
            }
            imagedestroy($img);
            clearstatcache();
            $after = (int) filesize($file);
            DB::update('media', ['width' => $w, 'height' => $h, 'size' => $after], 'id = ?', [$m['id']]);
            $saved += max(0, $before - $after);
            $done++;
        }
        return ['done' => $done, 'saved' => $saved, 'errors' => $errors];
    }

    /** Put every original back and delete WebP copies. */
    public static function restoreAll(): int
    {
        $n = 0;
        foreach (DB::all("SELECT * FROM media WHERE mime IN ('image/jpeg','image/png')") as $m) {
            $rel = ltrim($m['path'], '/');
            $bak = self::backupPath($rel);
            if (is_file($bak) && @copy($bak, APP_ROOT . '/' . $rel)) {
                @unlink($bak);
                @unlink(APP_ROOT . '/' . preg_replace('/\.(jpe?g|png)$/i', '.webp', $rel));
                $info = @getimagesize(APP_ROOT . '/' . $rel);
                DB::update('media', ['size' => (int) filesize(APP_ROOT . '/' . $rel), 'width' => (int) ($info[0] ?? $m['width']), 'height' => (int) ($info[1] ?? $m['height'])], 'id = ?', [$m['id']]);
                $n++;
            }
        }
        return $n;
    }
}
