<?php

declare(strict_types=1);

use App\Core\Env;

return [
    // Customer photos (private personal data) — stored outside the web root.
    'private_dir' => dirname(__DIR__) . '/storage/private_uploads',
    'preview_dir' => dirname(__DIR__) . '/storage/previews',
    'max_mb' => (int) Env::get('UPLOAD_MAX_MB', 25),
    'customer_mimes' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ],
    // Public catalogue images (products, categories, logo, banners).
    'public_mimes' => [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ],
    'public_max_mb' => 8,
    // v2.5 product videos (MP4 / WebM). The hosting's PHP upload limit (upload_max_filesize) must allow it too.
    'video_max_mb' => (int) Env::get('VIDEO_MAX_MB', 40),
    'video_mimes' => [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ],
    'preview_max_px' => 1600,
    'thumb_max_px' => 400,
];
