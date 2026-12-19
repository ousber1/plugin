<?php
declare(strict_types=1);

namespace App;

/** PHP templates with a layout. Templates must escape with e(). */
final class View
{
    public static function render(string $template, array $vars = [], string $layout = 'public'): void
    {
        if ($layout === 'public' || $layout === 'auth') {
            Analytics::track();
        }
        $content = self::partial($template, $vars);
        if ($layout === '') {
            echo $content;
            return;
        }
        echo self::partial('layouts/' . $layout, array_merge($vars, ['content' => $content]));
    }

    public static function partial(string $template, array $vars = []): string
    {
        $file = APP_ROOT . '/app/views/' . preg_replace('/[^a-z0-9_\/-]/', '', $template) . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $template);
        }
        extract($vars, EXTR_SKIP);
        ob_start();
        include $file;
        return (string) ob_get_clean();
    }

    /** Safe minimal Markdown for admin-written posts: ## / ### headings, - lists, 1. lists, **bold**, [text](https://…). HTML is escaped. */
    public static function markdown(string $md): string
    {
        $inline = static function (string $t): string {
            $t = rich($t);
            return (string) preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/)[^\s)]+)\)/', static function ($m) {
                $href = html_entity_decode($m[2], ENT_QUOTES);
                $ext  = str_starts_with($href, 'http') && parse_url($href, PHP_URL_HOST) !== parse_url(abs_url(''), PHP_URL_HOST);
                return '<a href="' . e($href) . '"' . ($ext ? ' rel="noopener nofollow" target="_blank"' : '') . '>' . $m[1] . '</a>';
            }, $t);
        };
        $out = '';
        foreach (preg_split('/\n\s*\n/', trim(str_replace("\r", '', $md))) as $block) {
            $lines = explode("\n", $block);
            if (preg_match('/^(#{2,4})\s+(.+)$/', $lines[0], $m) && count($lines) === 1) {
                $l = strlen($m[1]);
                $out .= "<h$l>" . $inline($m[2]) . "</h$l>\n";
            } elseif (preg_match('/^(-|\*|\d+\.)\s/', $lines[0])) {
                $tag = preg_match('/^\d+\./', $lines[0]) ? 'ol' : 'ul';
                $out .= "<$tag>";
                foreach ($lines as $l) {
                    $out .= '<li>' . $inline((string) preg_replace('/^(-|\*|\d+\.)\s+/', '', $l)) . '</li>';
                }
                $out .= "</$tag>\n";
            } else {
                $out .= '<p>' . implode('<br>', array_map($inline, $lines)) . "</p>\n";
            }
        }
        return $out;
    }
}
