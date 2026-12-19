<?php
declare(strict_types=1);

namespace App;

/**
 * Minimal router: [METHOD, '/path/{param}', callable]. POST routes are CSRF-checked unless marked webhook.
 * Before routing: maintenance mode, redirect rules and the page cache. After: output optimisation.
 * $inner = true renders a page inside another request (SEO analysis) and skips those extras.
 */
final class Router
{
    public static function dispatch(array $routes, bool $inner = false): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path   = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
        $buffer = false;
        if ($inner) {
            if ($hit = Redirects::find($path)) {
                http_response_code((int) $hit[0]['code']);
                return;
            }
        } else {
            if (Tools::maintenance($path)) {
                return;
            }
            if ($method === 'GET' || $method === 'HEAD') {
                Redirects::handle($path);
                if (PageCache::serve($path)) {
                    return;
                }
                $buffer = !Redirects::isProtected($path) && (PageCache::enabled() || Optimizer::active());
            } elseif ($method === 'POST' && str_starts_with($path, '/admin')) {
                // Any admin change can affect public pages: drop cached copies once the request ends.
                register_shutdown_function(static function (): void {
                    if (http_response_code() < 400) {
                        PageCache::clear();
                    }
                });
            }
        }
        if ($buffer) {
            ob_start();
        }
        foreach ($routes as $r) {
            [$m, $pattern, $handler] = $r;
            $opts = $r[3] ?? [];
            if ($m !== $method && !($m === 'GET' && $method === 'HEAD')) {
                continue;
            }
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[A-Za-z0-9_-]+)', $pattern) . '$#';
            if (preg_match($regex, $path, $mm)) {
                if ($method === 'POST' && empty($opts['webhook'])) {
                    Csrf::check();
                }
                $params = array_filter($mm, 'is_string', ARRAY_FILTER_USE_KEY);
                call_user_func($handler, ...array_values($params));
                if (!$inner && $method === 'GET' && http_response_code() === 404) {
                    Redirects::log404($path); // Pages, posts and files that don't exist.
                }
                if ($buffer) {
                    self::finish($path);
                }
                return;
            }
        }
        http_response_code(404);
        if (!$inner && $method === 'GET') {
            Redirects::log404($path);
        }
        Seo::noindex('Page not found');
        View::render('pages/404', []);
        if ($buffer) {
            self::finish($path);
        }
    }

    private static function finish(string $path): void
    {
        $html = (string) ob_get_clean();
        $isHtml = true;
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) {
                $isHtml = false;
            }
        }
        if ($isHtml) {
            $html = Optimizer::filter($html);
            PageCache::store($path, $html);
        }
        echo $html;
    }
}
