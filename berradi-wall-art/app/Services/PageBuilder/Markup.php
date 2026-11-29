<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

/**
 * Light formatting for page-builder texts. The text is escaped first, then a few marks are turned into HTML:
 * **bold**, *italic*, [label](link), lines starting with "- " (list), "## " (sub-heading), blank line (paragraph).
 * Links follow the same rules as link fields (local, https, mailto, tel); anything else stays plain text.
 */
final class Markup
{
    public static function html(string $text): string
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '') {
            return '';
        }
        $out = [];
        foreach (preg_split("/\n{2,}/", $text) ?: [] as $block) {
            $lines = explode("\n", $block);
            if (array_filter($lines, fn ($l) => !preg_match('/^\s*[-•]\s+/', $l)) === []) {
                $out[] = '<ul>' . implode('', array_map(fn ($l) => '<li>' . self::inline((string) preg_replace('/^\s*[-•]\s+/', '', $l)) . '</li>', $lines)) . '</ul>';
            } elseif (count($lines) === 1 && str_starts_with($block, '## ')) {
                $out[] = '<h3 class="h5">' . self::inline(substr($block, 3)) . '</h3>';
            } else {
                $out[] = '<p>' . implode('<br>', array_map([self::class, 'inline'], $lines)) . '</p>';
            }
        }
        return implode("\n", $out);
    }

    private static function inline(string $line): string
    {
        $s = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $s = (string) preg_replace_callback('/\[([^\]\n]{1,200})\]\(([^)\s]{1,500})\)/u', function (array $m): string {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            if (Layout::clean(['key' => 'u', 'type' => 'url'], $url) === '') {
                return $m[0];
            }
            $ext = str_starts_with($url, 'https://') && !str_starts_with($url, rtrim(absolute_url('/'), '/')) ? ' target="_blank" rel="noopener"' : '';
            return '<a href="' . htmlspecialchars(self::href($url), ENT_QUOTES, 'UTF-8') . '"' . $ext . '>' . $m[1] . '</a>';
        }, $s);
        $s = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $s);
        return (string) preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/u', '<em>$1</em>', $s);
    }

    /** Local links keep working when the shop is installed in a sub-folder. */
    public static function href(string $url): string
    {
        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? url(ltrim($url, '/')) : $url;
    }

    /**
     * Video link (YouTube / Vimeo) → privacy-friendly embed address, or null.
     */
    public static function videoEmbed(string $url): ?array
    {
        if (preg_match('#^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
            return ['provider' => 'youtube', 'id' => $m[1], 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0'];
        }
        if (preg_match('#^https://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})#', $url, $m)) {
            return ['provider' => 'vimeo', 'id' => $m[1], 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1'];
        }
        if (preg_match('#^/?uploads/[a-z0-9_/-]+\.mp4$#', $url)) {
            return ['provider' => 'file', 'id' => '', 'src' => Markup::href('/' . ltrim($url, '/'))];
        }
        return null;
    }
}
