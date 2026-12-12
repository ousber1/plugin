<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Core\Database;

/**
 * Print-ready file of a customer photo (personalised gifts): the ORIGINAL photo, framed exactly as the customer chose
 * in the gift designer (zoom, position, rotation), at the print size of the field (or of the item), 300 DPI, with
 * bleed on every side (Paramètres: print_bleed_mm). JPEG quality 95, kept privately in storage/print_files/auto.
 * Texts are not drawn: they are listed on the production sheet for the workshop's design software.
 */
final class PrintFile
{
    public const DPI = 300;
    public const MAX_PX = 7000; // memory guard on shared hosting

    /** @return array{path:string,width_px:int,height_px:int,width_cm:float,height_cm:float,dpi:int,bleed_mm:int} */
    public static function forCustomization(int $customizationId): array
    {
        if (!extension_loaded('gd')) {
            throw new \RuntimeException(__('workshop.err_gd'));
        }
        $db = Database::instance();
        $c = $db->fetch(
            'SELECT oc.*, ui.stored_path, ui.mime_type, oi.product_id, oi.width_cm AS item_w, oi.height_cm AS item_h
             FROM order_customizations oc JOIN order_items oi ON oi.id = oc.order_item_id
             LEFT JOIN uploaded_images ui ON ui.id = oc.uploaded_image_id WHERE oc.id = ?',
            [$customizationId]
        );
        if ($c === null || empty($c['stored_path'])) {
            throw new \RuntimeException(__('workshop.err_no_photo'));
        }
        $src = rtrim((string) \App\Core\Config::get('uploads.private_dir'), '/') . '/' . $c['stored_path'];
        if (str_contains((string) $c['stored_path'], '..') || !is_file($src)) {
            throw new \RuntimeException(__('workshop.err_no_photo'));
        }
        // print size: the personalisation field, else the item, else 20 × 20 cm
        $f = $c['product_id'] !== null ? $db->fetch('SELECT print_width_cm, print_height_cm FROM product_personalization_fields WHERE product_id = ? AND field_key = ?', [(int) $c['product_id'], (string) ($c['field_key'] ?? '')]) : null;
        $wCm = (float) ($f['print_width_cm'] ?? 0) ?: (float) ($c['item_w'] ?? 0) ?: 20.0;
        $hCm = (float) ($f['print_height_cm'] ?? 0) ?: (float) ($c['item_h'] ?? 0) ?: 20.0;
        $bleedMm = max(0, min(10, (int) setting('print_bleed_mm', 3)));
        $dpi = self::DPI;
        $W = (int) round(($wCm * 10 + 2 * $bleedMm) / 25.4 * $dpi);
        $H = (int) round(($hCm * 10 + 2 * $bleedMm) / 25.4 * $dpi);
        if (max($W, $H) > self::MAX_PX) { // very large prints: lower resolution, same proportions
            $k = self::MAX_PX / max($W, $H);
            $W = (int) round($W * $k);
            $H = (int) round($H * $k);
            $dpi = (int) floor($dpi * $k);
        }
        $design = json_decode((string) ($c['design'] ?? ''), true) ?: [];
        $zoom = max(1.0, min(4.0, (float) ($design['zoom'] ?? 1)));
        $dx = max(-1.0, min(1.0, (float) ($design['x'] ?? 0)));
        $dy = max(-1.0, min(1.0, (float) ($design['y'] ?? 0)));
        $rot = in_array((int) ($design['rot'] ?? 0), [0, 90, 180, 270], true) ? (int) ($design['rot'] ?? 0) : 0;

        $img = match ((string) $c['mime_type']) {
            'image/png' => @imagecreatefrompng($src),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            default => @imagecreatefromjpeg($src),
        };
        if (!$img) {
            throw new \RuntimeException(__('workshop.err_read'));
        }
        if ($rot !== 0) {
            $r = imagerotate($img, -$rot, 0); // GD turns anticlockwise
            imagedestroy($img);
            $img = $r;
        }
        $sw = imagesx($img);
        $sh = imagesy($img);
        // "cover" the print area, then the customer's zoom and offset (same rules as the preview)
        $cover = max($W / $sw, $H / $sh) * $zoom;
        $tw = (int) ceil($sw * $cover);
        $th = (int) ceil($sh * $cover);
        $x = (int) round(($W - $tw) / 2 + $dx * $W / 2 * $zoom);
        $y = (int) round(($H - $th) / 2 + $dy * $H / 2 * $zoom);
        $out = imagecreatetruecolor($W, $H);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, $x, $y, 0, 0, $tw, $th, $sw, $sh);
        imagedestroy($img);
        if (function_exists('imageresolution')) {
            imageresolution($out, $dpi, $dpi);
        }
        $dir = ArtworkService::printDir() . '/auto/' . date('Y/m');
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException(__('validation.upload_failed'));
        }
        $path = $dir . '/print-' . $customizationId . '-' . substr(hash('sha256', $customizationId . json_encode($design) . $W . 'x' . $H), 0, 12) . '.jpg';
        if (!is_file($path)) {
            imagejpeg($out, $path, 95);
        }
        imagedestroy($out);
        return ['path' => $path, 'width_px' => $W, 'height_px' => $H, 'width_cm' => $wCm, 'height_cm' => $hCm, 'dpi' => $dpi, 'bleed_mm' => $bleedMm];
    }
}
