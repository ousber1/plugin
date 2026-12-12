<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Config;
use App\Core\Database;
use App\Services\PageBuilder\Markup;
use App\Services\UploadException;

/**
 * v2.5 product media beyond photos: videos shown in the product gallery (an uploaded MP4 / WebM file, or a
 * YouTube / Vimeo link that loads nothing from that site until the visitor presses play) and the key highlights
 * listed next to the price.
 */
final class ProductMedia
{
    public const MAX_VIDEOS = 4;
    public const MAX_HIGHLIGHTS = 6;
    public const POSITIONS = ['first', 'second', 'last'];

    /**
     * Videos of a product, ready for the gallery.
     *
     * @return list<array<string,mixed>> rows + src (file URL or player address), provider, poster_url
     */
    public static function videos(int $productId): array
    {
        try {
            $rows = Database::instance()->fetchAll('SELECT * FROM product_videos WHERE product_id = ? ORDER BY sort_order, id', [$productId]);
        } catch (\Throwable) {
            return []; // update not migrated yet: the page still works without videos
        }
        $out = [];
        foreach ($rows as $v) {
            $v = self::decorate($v);
            if ($v !== null) {
                $out[] = $v;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $v @return array<string,mixed>|null */
    public static function decorate(array $v): ?array
    {
        if ($v['kind'] === 'file') {
            if (empty($v['path'])) {
                return null;
            }
            $v['src'] = upload_url((string) $v['path']);
            $v['provider'] = 'file';
            $v['mime'] = str_ends_with((string) $v['path'], '.webm') ? 'video/webm' : 'video/mp4';
        } else {
            $embed = self::parseLink((string) $v['url']);
            if ($embed === null) {
                return null;
            }
            $v['src'] = $embed['src'];
            $v['provider'] = $embed['provider'];
            $v['embed_id'] = $embed['id'];
        }
        $v['poster_url'] = !empty($v['poster']) ? upload_url((string) $v['poster']) : '';
        return $v;
    }

    /**
     * YouTube / Vimeo link → privacy-friendly player address (youtube-nocookie, Vimeo "do not track"), or null.
     *
     * @return array{provider:string,id:string,src:string}|null
     */
    public static function parseLink(string $url): ?array
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 255) {
            return null;
        }
        $e = Markup::videoEmbed($url);
        return $e !== null && in_array($e['provider'], ['youtube', 'vimeo'], true) ? $e : null;
    }

    /**
     * Check and store an uploaded video under public/uploads/products/videos/YYYY/MM/ with a random name.
     * The real file type is read from the file itself (never from its name), and the container header is checked.
     *
     * @param array<string,mixed> $file entry of $_FILES
     * @return string path relative to public/uploads
     */
    public static function storeVideo(array $file): string
    {
        $maxMb = max(1, (int) Config::get('uploads.video_max_mb', 40));
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException(match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __('media.err_too_large', ['max' => min($maxMb, self::serverLimitMb())]),
                UPLOAD_ERR_NO_FILE => __('validation.upload_missing'),
                default => __('validation.upload_failed'),
            });
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            throw new UploadException(__('validation.upload_failed'));
        }
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $maxMb * 1024 * 1024) {
            throw new UploadException(__('media.err_too_large', ['max' => $maxMb]));
        }
        $mimes = (array) Config::get('uploads.video_mimes', ['video/mp4' => 'mp4', 'video/webm' => 'webm']);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $ext = $mimes[$mime] ?? null;
        if ($ext === null || !self::validContainer($tmp, $ext)) {
            throw new UploadException(__('media.err_type'));
        }
        $relDir = 'products/videos/' . date('Y/m');
        $absDir = public_path('uploads/' . $relDir);
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            throw new UploadException(__('validation.upload_failed'));
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = $absDir . '/' . $name;
        $ok = PHP_SAPI !== 'cli' && is_uploaded_file($tmp) ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest);
        if (!$ok) {
            throw new UploadException(__('validation.upload_failed'));
        }
        @chmod($dest, 0644);
        return $relDir . '/' . $name;
    }

    /** MP4: "ftyp" box at byte 4. WebM: EBML header. */
    public static function validContainer(string $path, string $ext): bool
    {
        $h = @fopen($path, 'rb');
        if ($h === false) {
            return false;
        }
        $head = (string) fread($h, 12);
        fclose($h);
        return match ($ext) {
            'mp4' => strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp',
            'webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            default => false,
        };
    }

    /** PHP's own upload limit in MB (upload_max_filesize / post_max_size), shown in the back office. */
    public static function serverLimitMb(): int
    {
        $toMb = static function (string $v): int {
            $v = trim($v);
            if ($v === '' || $v === '-1' || $v === '0') {
                return PHP_INT_MAX;
            }
            $n = (float) $v;
            return (int) floor(match (strtolower(substr($v, -1))) {
                'g' => $n * 1024,
                'm' => $n,
                'k' => $n / 1024,
                default => $n / 1048576,
            });
        };
        return max(1, min($toMb((string) ini_get('upload_max_filesize')), $toMb((string) ini_get('post_max_size'))));
    }

    /** Effective maximum video size in MB (setting and server limit). */
    public static function maxMb(): int
    {
        return min(max(1, (int) Config::get('uploads.video_max_mb', 40)), self::serverLimitMb());
    }

    /**
     * Gallery order: images and videos mixed according to the product's "video position".
     *
     * @param list<array<string,mixed>> $images
     * @param list<array<string,mixed>> $videos
     * @return list<array<string,mixed>> each with 'type' => image|video
     */
    public static function slides(array $images, array $videos, string $position): array
    {
        $imgs = array_map(fn ($i) => ['type' => 'image'] + $i, $images);
        $vids = array_map(fn ($v) => ['type' => 'video'] + $v, $videos);
        if ($vids === []) {
            return $imgs;
        }
        return match ($position) {
            'first' => array_merge($vids, $imgs),
            'last' => array_merge($imgs, $vids),
            default => array_merge(array_slice($imgs, 0, 1), $vids, array_slice($imgs, 1)),
        };
    }

    /** @return list<string> key highlights, one per line */
    public static function highlights(string $text): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $out = [];
        foreach ($lines as $l) {
            $l = trim((string) preg_replace('/^[\s\-•*✓✔]+/u', '', $l));
            if ($l !== '') {
                $out[] = mb_substr($l, 0, 140);
            }
        }
        return array_slice($out, 0, self::MAX_HIGHLIGHTS);
    }

    /** Highlights as stored (clean lines), or null when empty. */
    public static function cleanHighlights(string $text): ?string
    {
        $list = self::highlights($text);
        return $list !== [] ? implode("\n", $list) : null;
    }

    /**
     * schema.org VideoObject entries for the product page (only videos with a cover image, as search engines ask).
     *
     * @param array<string,mixed> $product
     * @return list<array<string,mixed>>
     */
    public static function jsonLd(array $product): array
    {
        $out = [];
        foreach ($product['videos'] ?? [] as $v) {
            $thumbRel = !empty($v['poster']) ? (string) $v['poster'] : (string) ($product['main_image'] ?? '');
            if ($thumbRel === '') {
                continue;
            }
            $item = [
                '@context' => 'https://schema.org',
                '@type' => 'VideoObject',
                'name' => (string) ($v['title'] ?: $product['title']),
                'description' => mb_substr(strip_tags((string) ($product['short_description'] ?: $product['description'] ?: $product['title'])), 0, 300),
                'thumbnailUrl' => [absolute_url('uploads/' . ltrim($thumbRel, '/'))],
                'uploadDate' => date('c', (int) strtotime((string) $v['created_at'])),
            ];
            if ($v['provider'] === 'file') {
                $item['contentUrl'] = absolute_url('uploads/' . ltrim((string) $v['path'], '/'));
            } else {
                $item['embedUrl'] = $v['provider'] === 'youtube' ? 'https://www.youtube-nocookie.com/embed/' . $v['embed_id'] : 'https://player.vimeo.com/video/' . $v['embed_id'];
            }
            $out[] = $item;
        }
        return $out;
    }
}
