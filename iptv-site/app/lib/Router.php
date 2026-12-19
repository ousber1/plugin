<?php
declare(strict_types=1);

namespace App;

/** Minimal router: [METHOD, '/path/{param}', callable]. POST routes are CSRF-checked unless marked webhook. */
final class Router
{
    public static function dispatch(array $routes): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path   = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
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
                return;
            }
        }
        http_response_code(404);
        Seo::noindex('Page not found');
        View::render('pages/404', []);
    }
}
