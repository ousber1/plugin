<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\Seo\SitemapService;

final class SeoController extends Controller
{
    public function sitemap(): Response
    {
        return new Response(SitemapService::xml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** v2.3 Google Merchant Center / Facebook catalogue feed. */
    public function productFeed(): Response
    {
        if (!\App\Services\Seo\ProductFeed::enabled()) {
            throw new \App\Core\HttpException(404);
        }
        $file = storage_path('cache/product-feed.xml');
        if (!is_file($file) || filemtime($file) < time() - 3600) {
            @file_put_contents($file, \App\Services\Seo\ProductFeed::xml(), LOCK_EX);
        }
        $xml = is_file($file) ? (string) file_get_contents($file) : \App\Services\Seo\ProductFeed::xml();
        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600', 'X-Robots-Tag' => 'noindex']);
    }

    public function robots(): Response
    {
        $body = (bool) setting('maintenance_mode', false) ? "User-agent: *\nDisallow: /\n" : SitemapService::robots();
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
