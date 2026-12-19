<?php
defined('APP') || exit;
/** Lightweight server-rendered SVG charts for the admin (no external libraries). */

const CHART_COLORS = ['#7c5cff', '#22c3a6', '#f5a524', '#ef5da8', '#38bdf8', '#a3e635', '#fb7185', '#94a3b8'];

/** Line/area chart. $sets = [name => [color, [values...]]], $labels = x labels. */
function chart_lines(array $labels, array $sets, int $h = 240, string $fmt = 'int'): string
{
    $w = 760;
    $pad = [16, 12, 26, 44]; // top right bottom left
    $n = max(1, count($labels));
    $max = 1;
    foreach ($sets as [, $vals]) {
        $max = max($max, ...array_map('floatval', $vals ?: [0]));
    }
    $mag = 10 ** floor(log10($max));
    $max = ceil($max / $mag * 1.1) * $mag ?: 1;
    $x = static fn($i) => $pad[3] + ($n === 1 ? 0 : $i * ($w - $pad[1] - $pad[3]) / ($n - 1));
    $y = static fn($v) => $pad[0] + ($h - $pad[0] - $pad[2]) * (1 - $v / $max);
    $fv = static fn($v) => $fmt === 'money' ? money($v) : number_format((float) $v, $v == (int) $v ? 0 : 1);
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img">';
    for ($g = 0; $g <= 4; $g++) {
        $gy = $y($max * $g / 4);
        $svg .= '<line x1="' . $pad[3] . '" x2="' . ($w - $pad[1]) . '" y1="' . round($gy, 1) . '" y2="' . round($gy, 1) . '" class="grid"/>';
        $svg .= '<text x="' . ($pad[3] - 8) . '" y="' . round($gy + 4, 1) . '" class="ax" text-anchor="end">' . e($fmt === 'money' ? money($max * $g / 4) : number_format($max * $g / 4)) . '</text>';
    }
    $step = max(1, (int) ceil($n / 8));
    foreach ($labels as $i => $l) {
        if (($i % $step === 0 && ($i === $n - 1 || $n - 1 - $i >= $step * 0.6)) || $i === $n - 1) {
            $svg .= '<text x="' . round($x($i), 1) . '" y="' . ($h - 6) . '" class="ax" text-anchor="middle">' . e($l) . '</text>';
        }
    }
    $k = 0;
    foreach ($sets as $name => [$color, $vals]) {
        $pts = [];
        foreach (array_values($vals) as $i => $v) {
            $pts[] = round($x($i), 1) . ',' . round($y((float) $v), 1);
        }
        if (!$pts) {
            continue;
        }
        $id = 'g' . substr(md5($name . $k), 0, 6);
        if ($k === 0) {
            $svg .= '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $color . '" stop-opacity=".28"/><stop offset="1" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>';
            $svg .= '<polygon fill="url(#' . $id . ')" points="' . $pad[3] . ',' . $y(0) . ' ' . implode(' ', $pts) . ' ' . round($x(count($pts) - 1), 1) . ',' . $y(0) . '"/>';
        }
        $svg .= '<polyline fill="none" stroke="' . $color . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"' . ($k ? ' stroke-dasharray="5 4"' : '') . ' points="' . implode(' ', $pts) . '"/>';
        foreach (array_values($vals) as $i => $v) {
            $svg .= '<circle cx="' . round($x($i), 1) . '" cy="' . round($y((float) $v), 1) . '" r="9" class="hit"><title>' . e(($labels[$i] ?? '') . ' · ' . $name . ': ' . $fv($v)) . '</title></circle>';
        }
        $k++;
    }
    return $svg . '</svg>';
}

/** Donut + legend. $items = [[label, n], ...] */
function chart_donut(array $items, string $center = ''): string
{
    $total = array_sum(array_column($items, 1));
    if (!$total) {
        return '<p class="muted">No data yet.</p>';
    }
    $acc = 0;
    $stops = [];
    $legend = '';
    foreach (array_values($items) as $i => [$label, $n]) {
        $c = CHART_COLORS[$i % count(CHART_COLORS)];
        $from = $acc;
        $acc += $n / $total * 100;
        $stops[] = $c . ' ' . round($from, 2) . '% ' . round($acc, 2) . '%';
        $legend .= '<li><i style="background:' . $c . '"></i>' . e($label === '' ? 'Unknown' : ucfirst((string) $label)) . '<b>' . round($n / $total * 100) . '%</b></li>';
    }
    return '<div class="donut" style="background:conic-gradient(' . e(implode(',', $stops)) . ')"><span><strong>' . e($center !== '' ? $center : number_format($total)) . '</strong><small>total</small></span></div><ul class="legend">' . $legend . '</ul>';
}

/** Horizontal bar list. $rows = [[label, n, extra?], ...] */
function chart_bars(array $rows, string $fmt = 'int', string $empty = 'No data yet.'): string
{
    if (!$rows) {
        return '<p class="muted">' . e($empty) . '</p>';
    }
    $max = max(1, ...array_map(static fn($r) => (float) $r[1], $rows));
    $out = '<ul class="hbars">';
    foreach ($rows as $r) {
        $val = $fmt === 'money' ? money($r[1]) : number_format((float) $r[1]);
        $out .= '<li><div class="hb-row"><span class="hb-l" title="' . e($r[0]) . '">' . e($r[0] === '' ? 'Unknown' : $r[0]) . '</span><b>' . e($val) . '</b></div><div class="meter"><i style="width:' . round((float) $r[1] / $max * 100, 1) . '%"></i></div>' . (isset($r[2]) && $r[2] !== '' ? '<small class="muted">' . e($r[2]) . '</small>' : '') . '</li>';
    }
    return $out . '</ul>';
}

function trend_badge(float $now, float $prev, bool $lowerIsBetter = false): string
{
    if ($prev <= 0) {
        return $now > 0 ? '<span class="trend up">new</span>' : '<span class="trend">—</span>';
    }
    $p = ($now - $prev) / $prev * 100;
    $good = $lowerIsBetter ? $p <= 0 : $p >= 0;
    return '<span class="trend ' . ($good ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . number_format(abs($p), 1) . '%</span>';
}

function fmt_secs(float $s): string
{
    $s = (int) round($s);
    return $s < 60 ? $s . 's' : intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's';
}

function range_picker(string $key, string $base, array $extra = []): string
{
    $opts = ['today' => 'Today', '7d' => '7 days', '30d' => '30 days', '90d' => '90 days', '12m' => '12 months'];
    $out = '<form class="range" method="get" action="' . e(url($base)) . '"><div class="seg">';
    foreach ($opts as $k => $l) {
        $out .= '<a href="' . e(url($base . '?' . http_build_query(['range' => $k] + $extra))) . '"' . ($k === $key ? ' aria-current="true"' : '') . '>' . e($l) . '</a>';
    }
    foreach ($extra as $ek => $ev) {
        $out .= '<input type="hidden" name="' . e($ek) . '" value="' . e($ev) . '">';
    }
    $out .= '</div><input type="hidden" name="range" value="custom"><input type="date" name="from" value="' . e(query('from')) . '" aria-label="From"><input type="date" name="to" value="' . e(query('to')) . '" aria-label="To"><button class="btn btn-ghost btn-sm">Apply</button></form>';
    return $out;
}
