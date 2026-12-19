<?php defined('APP') || exit;
/** Shared admin widgets for the SEO & growth screens. */
if (!function_exists('score_ring')) {
    function score_ring(?int $score, int $size = 96, string $label = ''): string
    {
        $s = $score ?? 0;
        $c = $score === null ? '#94a3b8' : ($s >= 80 ? '#16a34a' : ($s >= 50 ? '#f59e0b' : '#dc2626'));
        $r = 42;
        $len = 2 * M_PI * $r;
        return '<div class="score-ring" style="--sz:' . $size . 'px"><svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="' . $r . '" class="track"/><circle cx="50" cy="50" r="' . $r . '" stroke="' . $c . '" stroke-dasharray="' . round($len * $s / 100, 1) . ' ' . round($len, 1) . '" class="val"/></svg><strong style="color:' . $c . '">' . ($score === null ? '—' : $s) . '</strong>' . ($label !== '' ? '<small>' . e($label) . '</small>' : '') . '</div>';
    }
    function chk_icon(string $st): string
    {
        return '<span class="chk-i chk-' . e($st) . '" aria-label="' . e(['ok' => 'Passed', 'warn' => 'Warning', 'bad' => 'Problem', 'info' => 'Note'][$st] ?? $st) . '">' . (['ok' => '✓', 'warn' => '!', 'bad' => '✕', 'info' => 'i'][$st] ?? '•') . '</span>';
    }
    function score_pill(?int $s): string
    {
        if ($s === null) {
            return '<span class="pill">Not analysed</span>';
        }
        return '<span class="pill ' . ($s >= 80 ? 'pill-ok' : ($s >= 50 ? 'pill-warn' : 'pill-bad')) . '">' . $s . ' / 100</span>';
    }
    function ago(?string $utc): string
    {
        if (!$utc) {
            return '—';
        }
        $d = max(0, time() - strtotime($utc . ' UTC'));
        return $d < 60 ? $d . 's ago' : ($d < 3600 ? floor($d / 60) . 'm ago' : ($d < 86400 ? floor($d / 3600) . 'h ago' : floor($d / 86400) . 'd ago'));
    }
    function flag(string $cc): string
    {
        if (!preg_match('/^[A-Z]{2}$/', $cc)) {
            return '';
        }
        return mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65);
    }
}
