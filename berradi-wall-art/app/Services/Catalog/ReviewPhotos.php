<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Core\Config;
use App\Core\Database;
use App\Services\ImageUploadService;
use App\Services\UploadException;

/**
 * Photos customers add to their review. Kept outside the web root (storage/reviews), re-encoded (EXIF / GPS removed,
 * max 1400 px) with a small thumbnail, and served publicly only once the review is approved.
 */
final class ReviewPhotos
{
    public const MAX_MB = 8;

    /** @return string path relative to storage/reviews */
    public static function store(array $file): string
    {
        if (!extension_loaded('gd')) {
            // never keep an original with its metadata (location…) when it cannot be re-encoded
            throw new UploadException(__('validation.upload_failed'));
        }
        $v = ImageUploadService::validate($file, (array) Config::get('uploads.public_mimes'), self::MAX_MB);
        $rel = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . $v['ext'];
        $abs = storage_path('reviews/' . $rel);
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0750, true) && !is_dir(dirname($abs))) {
            throw new UploadException(__('validation.upload_failed'));
        }
        if (!ImageUploadService::reencode($v['tmp'], $abs, $v['mime'], 1400)
            || !ImageUploadService::reencode($v['tmp'], self::thumbOf($abs), $v['mime'], 480)) {
            self::delete($rel);
            throw new UploadException(__('validation.upload_failed'));
        }
        return $rel;
    }

    private static function thumbOf(string $path): string
    {
        return (string) preg_replace('/(\.\w+)$/', '_t$1', $path);
    }

    /** Absolute file of a review photo, or null. */
    public static function file(?string $rel, bool $thumb): ?string
    {
        if ($rel === null || !preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$#', $rel)) {
            return null;
        }
        $abs = storage_path('reviews/' . $rel);
        if ($thumb) {
            $abs = self::thumbOf($abs);
        }
        return is_file($abs) ? $abs : null;
    }

    public static function delete(?string $rel): void
    {
        foreach ([false, true] as $thumb) {
            $f = self::file($rel, $thumb);
            if ($f !== null) {
                @unlink($f);
            }
        }
    }

    /** Remove the photo of a review (file and reference). */
    public static function removeFor(int $reviewId): void
    {
        $db = Database::instance();
        $rel = $db->value('SELECT image_path FROM reviews WHERE id = ?', [$reviewId]);
        self::delete(is_string($rel) ? $rel : null);
        $db->update('reviews', ['image_path' => null], ['id' => $reviewId]);
    }
}
