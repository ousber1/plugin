<?php
declare(strict_types=1);

namespace App\Services\Preflight;

/** Texte lisible (FR / AR) d'une anomalie preflight : code + paramètres → phrase traduite. */
final class PreflightText
{
    public static function issue(array $i): string
    {
        $p = is_array($i['params'] ?? null) ? $i['params'] : (json_decode((string) ($i['params'] ?? ''), true) ?: []);
        if (isset($p['sides'])) {
            $p['sides'] = implode(', ', array_map(static fn($s) => t('pf.side.' . trim($s)), explode(',', (string) $p['sides'])));
        }
        if (isset($p['orientation'])) {
            $p['orientation'] = t('pf.orientation.' . $p['orientation']);
        }
        foreach ($p as $k => $v) {
            $p[$k] = is_scalar($v) ? (string) $v : json_encode($v);
        }
        return t('pf.issue.' . $i['code'], $p);
    }

    public static function hint(string $code): ?string
    {
        $k = 'pf.hint.' . $code;
        $s = t($k);
        return $s === $k ? null : $s;
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? number_fr($bytes / 1048576, 1) . ' Mo' : number_fr(max(1, $bytes / 1024), 0) . ' Ko';
    }

    public static function mm(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', ' '), '0'), ',');
    }

    /** Résumé des anomalies bloquantes pour le message au client. */
    public static function summary(array $issues, int $max = 6): string
    {
        $lines = [];
        foreach ($issues as $i) {
            if ($i['severity'] === 'error' && count($lines) < $max) {
                $lines[] = '• ' . self::issue($i) . ($i['page'] ? ' (' . t('pf.page_n', ['n' => $i['page']]) . ')' : '');
            }
        }
        return implode("\n", $lines);
    }
}
