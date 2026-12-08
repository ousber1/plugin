<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Database;
use App\Services\ImageUploadService;

/**
 * Pictures and presentation video of a product created from a template that has them (v3.4 pack): the pictures
 * are photorealistic 3D renders shipped in resources/template-media/images (made with tools/renders), with the GD
 * drawing (TemplateArt) as a fallback when a render is missing; the short clip is copied from resources/template-media.
 * Everything lands in public/uploads like the owner's own media, so it can be replaced or deleted from the product.
 */
final class TemplateMedia
{
    /** @return array{images:int,video:bool} */
    public static function attach(int $productId, string $key, array $t): array
    {
        $db = Database::instance();
        $images = 0;
        $first = null;
        $relDir = 'products/templates/' . date('Y/m');
        $absDir = public_path('uploads/' . $relDir);
        try {
            if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
                throw new \RuntimeException('Cannot create ' . $absDir);
            }
            $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $t['sku']) ?? 'template');
            foreach ($t['art'] as $i => $a) {
                [$scene, $opts, $zoom, $fx, $fy] = $a + [2 => 1, 3 => .5, 4 => .5];
                $name = $slug . '-' . ($i + 1) . '-' . bin2hex(random_bytes(4)) . '.jpg';
                $render = HomeGiftCatalog::imageFile($key, $i + 1);
                if ($render === null || !@copy($render, $absDir . '/' . $name)) {
                    (new TemplateArt(1000, 2))->scene($scene, $opts)->save($absDir . '/' . $name, (float) $zoom, (float) $fx, (float) $fy);
                }
                @chmod($absDir . '/' . $name, 0644);
                ImageUploadService::webpCopy($absDir . '/' . $name);
                // small copy for lists, like an uploaded photo
                $thumb = preg_replace('/\.jpg$/', '_t.jpg', $name);
                $thumbOk = ImageUploadService::reencode($absDir . '/' . $name, $absDir . '/' . $thumb, 'image/jpeg', 400, 82);
                $alt = $t['title'][0] . ($i === 0 ? '' : ((float) $zoom > 1 ? ' — détail' : ' — variante'));
                $db->insert('product_images', ['product_id' => $productId, 'path' => $relDir . '/' . $name, 'thumb_path' => $thumbOk ? $relDir . '/' . $thumb : null, 'alt' => mb_substr($alt, 0, 191), 'sort_order' => $i]);
                $first ??= $relDir . '/' . $name;
                $images++;
            }
            if ($first !== null) {
                $db->update('products', ['main_image' => $first], ['id' => $productId]); // cover of the product cards
            }
        } catch (\Throwable $e) {
            // no GD / no font / read-only disk: the product is still created, the owner adds photos himself
            error_log('Template pictures not drawn for ' . $key . ': ' . $e->getMessage());
        }
        $video = false;
        $clip = HomeGiftCatalog::videoFile($key);
        if ($clip !== null && !empty($t['video'])) {
            $vDir = 'products/videos/' . date('Y/m');
            $vAbs = public_path('uploads/' . $vDir);
            if ((is_dir($vAbs) || @mkdir($vAbs, 0755, true)) && is_writable($vAbs)) {
                $name = bin2hex(random_bytes(16)) . '.mp4';
                if (@copy($clip, $vAbs . '/' . $name)) {
                    @chmod($vAbs . '/' . $name, 0644);
                    $db->insert('product_videos', [
                        'product_id' => $productId, 'kind' => 'file', 'path' => $vDir . '/' . $name, 'url' => null, 'poster' => $first,
                        'title' => mb_substr((string) ($t['video'][2] ?? $t['title'][0]), 0, 150), 'autoplay' => 1, 'sort_order' => 0,
                    ]);
                    $video = true;
                }
            }
        }
        return ['images' => $images, 'video' => $video];
    }

    /**
     * Frames of the presentation clip of a template (used by bin/make-template-media.php with ffmpeg).
     *
     * @return \Generator<int,\GdImage>
     */
    public static function frames(array $t, int $size = 720, int $fps = 24, float $seconds = 6.0, ?string $key = null): \Generator
    {
        [$scene, $opts, $caption] = $t['video'];
        $renders = [];
        foreach ($t['art'] as $i => $_) {
            $f = $key !== null ? HomeGiftCatalog::imageFile($key, $i + 1) : null;
            if ($f !== null && ($im = @imagecreatefromjpeg($f)) !== false) {
                $renders[] = $im;
            }
        }
        if ($renders) {
            yield from self::slideshow($renders, (string) $caption, $size, $fps, $seconds * 1.5);
            return;
        }
        $robe = !str_starts_with($scene, 'led_');
        // zoom towards the detail picture when the template has one (embroidery), else a slow push-in
        $focus = [.5, .5, $robe ? 1.12 : 1.06];
        foreach ($t['art'] as $a) {
            if ((float) ($a[2] ?? 1) > 1) {
                $focus = [(float) $a[3], (float) $a[4], 1.35];
            }
        }
        $n = (int) round($fps * $seconds);
        for ($i = 0; $i < $n; $i++) {
            $p = $i / max(1, $n - 1);
            $ease = .5 - .5 * cos(M_PI * min(1, $p / .8));
            $t01 = $robe ? max(0, min(1, ($p - .1) / .5)) : $p;
            $art = (new TemplateArt($size, 1))->scene($scene, $opts, $t01);
            $zoom = 1 + ($focus[2] - 1) * $ease;
            $img = $art->image($zoom, .5 + ($focus[0] - .5) * $ease, .5 + ($focus[1] - .5) * $ease);
            TemplateArt::caption($img, (string) $caption, max(0, min(1, ($p - .55) / .15)));
            yield $i => $img;
        }
    }

    /**
     * Slow push-in on each render with a cross-fade between them, caption at the end.
     *
     * @param list<\GdImage> $pics
     * @return \Generator<int,\GdImage>
     */
    private static function slideshow(array $pics, string $caption, int $size, int $fps, float $seconds): \Generator
    {
        $n = (int) round($fps * $seconds);
        $k = count($pics);
        $fade = .12; // share of a slide used for the cross-fade
        $frame = static function (\GdImage $src, float $p) use ($size): \GdImage {
            $w = imagesx($src);
            $z = 1 + .08 * $p;
            $cw = $w / $z;
            $img = imagecreatetruecolor($size, $size);
            imagecopyresampled($img, $src, 0, 0, (int) (($w - $cw) / 2), (int) ((imagesy($src) - $cw) / 2), $size, $size, (int) $cw, (int) $cw);
            return $img;
        };
        for ($i = 0; $i < $n; $i++) {
            $pos = $i / max(1, $n - 1) * $k;
            $s = min($k - 1, (int) floor($pos));
            $local = $pos - $s;
            $img = $frame($pics[$s], $local);
            if ($s + 1 < $k && $local > 1 - $fade) {
                $next = $frame($pics[$s + 1], 0);
                imagecopymerge($img, $next, 0, 0, 0, 0, $size, $size, (int) round(100 * ($local - (1 - $fade)) / $fade));
                imagedestroy($next);
            }
            TemplateArt::caption($img, $caption, max(0, min(1, ($i / max(1, $n - 1) - .7) / .1)));
            yield $i => $img;
        }
        foreach ($pics as $p) {
            imagedestroy($p);
        }
    }
}
