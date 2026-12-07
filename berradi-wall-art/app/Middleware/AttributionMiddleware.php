<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Services\Marketing\Attribution;

/**
 * v3.2: notes where a storefront visit comes from (campaign, search engine, social site…), once per session.
 * Never on the admin area, files, feeds or background (AJAX) calls.
 */
final class AttributionMiddleware implements MiddlewareInterface
{
    private const SKIP = ['/lang/', '/cart/', '/checkout/totals', '/search/suggest', '/api/', '/chat/', '/payment-', '/media/', '/uploads/', '/assets/', '/install'];

    public function handle(Request $request, callable $next, string ...$params): Response
    {
        if (App::instance()->isInstalled() && $request->method() === 'GET' && $request->header('X-Requested-With') === null) {
            $path = $request->path();
            $admin = '/' . trim((string) config('app.admin_path', 'admin'), '/');
            $skip = $path === $admin || str_starts_with($path, $admin . '/') || preg_match('#\.[a-z0-9]{2,5}$#i', $path);
            foreach (self::SKIP as $p) {
                $skip = $skip || str_starts_with($path, $p);
            }
            if (!$skip) {
                try {
                    Attribution::capture($request);
                } catch (\Throwable) {
                    // analytics never breaks a page
                }
            }
        }
        return $next($request);
    }
}
