<?php
declare(strict_types=1);

namespace App;

/** Image uploads for the page builder, logo and blog (JPEG, PNG, WebP, GIF only; content-checked). */
final class Media
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const TYPES = [IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_WEBP => ['image/webp', 'webp'], IMAGETYPE_GIF => ['image/gif', 'gif']];

    /** @return array|string media row, or an error message */
    public static function store(array $file, string $alt = ''): array|string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return match ($file['error'] ?? 0) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server allows.',
                UPLOAD_ERR_NO_FILE => 'Choose an image to upload.',
                default => 'The upload failed. Please try again.',
            };
        }
        if (!is_uploaded_file((string) $file['tmp_name']) && PHP_SAPI !== 'cli') {
            return 'Invalid upload.';
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            return 'Images must be 8 MB or smaller.';
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            return 'Only JPG, PNG, WebP and GIF images are allowed.';
        }
        [$mime, $ext] = self::TYPES[$info[2]];
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 60_000_000) {
            return 'This image size is not supported.';
        }
        $dir = 'uploads/' . gmdate('Y/m');
        if (!is_dir(APP_ROOT . '/' . $dir) && !mkdir(APP_ROOT . '/' . $dir, 0755, true) && !is_dir(APP_ROOT . '/' . $dir)) {
            return 'The uploads folder is not writable (set it to 755 in File Manager).';
        }
        $base = preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo((string) $file['name'], PATHINFO_FILENAME))) ?: 'image';
        $path = $dir . '/' . substr(trim($base, '-'), 0, 40) . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $ok   = PHP_SAPI === 'cli' ? copy((string) $file['tmp_name'], APP_ROOT . '/' . $path) : move_uploaded_file((string) $file['tmp_name'], APP_ROOT . '/' . $path);
        if (!$ok) {
            return 'Could not save the file.';
        }
        @chmod(APP_ROOT . '/' . $path, 0644);
        $id = DB::insert('media', ['path' => $path, 'name' => mb_substr((string) $file['name'], 0, 190), 'mime' => $mime, 'width' => $info[0], 'height' => $info[1], 'size' => (int) $file['size'], 'alt' => mb_substr($alt, 0, 190), 'created_at' => now()]);
        Audit::log('media_uploaded', $path);
        return DB::one('SELECT * FROM media WHERE id = ?', [$id]);
    }

    public static function delete(int $id): bool
    {
        $m = DB::one('SELECT * FROM media WHERE id = ?', [$id]);
        if (!$m || !str_starts_with($m['path'], 'uploads/') || str_contains($m['path'], '..')) {
            return false;
        }
        @unlink(APP_ROOT . '/' . $m['path']);
        DB::q('DELETE FROM media WHERE id = ?', [$id]);
        Audit::log('media_deleted', $m['path']);
        return true;
    }

    public static function json(array $m): array
    {
        return ['id' => (int) $m['id'], 'path' => $m['path'], 'url' => url($m['path']), 'name' => $m['name'], 'w' => (int) $m['width'], 'h' => (int) $m['height'], 'size' => (int) $m['size']];
    }
}
