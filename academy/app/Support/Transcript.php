<?php

namespace App\Support;

use App\Models\IssuedCertificate;

/**
 * Transcript of marks (relevé de notes). Admin-only document: never linked from the
 * public site or the verification page. Template in Settings 'transcript', grades per
 * issued certificate (issued_certificates.transcript).
 */
class Transcript
{
    public const IMAGES = ['logoLeft', 'banner', 'logoRight', 'watermark'];

    public const MAX_ROWS = 20;

    public const MAX_COLS = 6;

    public static function defaults(): array
    {
        return [
            'title' => 'Relevé de Notes',
            'heading' => '', // boxed line; empty = organisation name
            'labels' => [
                'nom' => 'Nom :', 'prenom' => 'Prénom :', 'spec' => 'التخصص :',
                'competence' => 'Compétences', 'comments' => 'Commentaires', 'total' => 'Total des points',
                'global' => 'Appréciation globale',
            ],
            'columns' => ['Semestre 1', 'Semestre 2', 'Semestre 3'],
            'rows' => [
                'Respect du thème imposé', 'Présence', 'Respecter les horaires des cours',
                'Note de passage à l’examen écrit', 'Point de réussite à l’examen à distance via le site Web',
                'Point de réussite à l’oral au centre',
            ],
            'max' => 20, 'decimals' => 2, 'passMark' => 10,
            'passLabel' => 'Acquis', 'failLabel' => 'Non acquis',
            'mentions' => "16=Très bien\n14=Bien\n12=Assez bien\n10=Passable\n0=Insuffisant",
            'showComments' => true, 'showTotal' => true, 'showCode' => true,
            'sigLeft' => "SIGNATURE :\nPRÉSIDENT DE LA COMMISSION D’EXAMEN", 'sigRight' => 'SIGNATURE DU DIRECTEUR',
            'useStudioSignatures' => true,
            'color' => '#1f2a44', 'color2' => '#b8902f', 'font' => 'serif', 'wm' => 7,
            'logoLeft' => null, 'banner' => null, 'logoRight' => null, 'watermark' => null,
        ];
    }

    public static function get(): array
    {
        $stored = Settings::get('transcript');
        $t = array_replace(self::defaults(), is_array($stored) ? $stored : []);
        $t['labels'] = array_replace(self::defaults()['labels'], is_array($t['labels'] ?? null) ? $t['labels'] : []);

        return $t;
    }

    /** [[min, label], …] sorted from the highest threshold. */
    public static function mentions(?array $t = null): array
    {
        $t ??= self::get();
        $out = [];
        foreach (preg_split('/\R/', (string) $t['mentions']) as $line) {
            if (preg_match('/^\s*(\d+(?:[.,]\d+)?)\s*=\s*(.+)$/u', $line, $m)) {
                $out[] = [(float) str_replace(',', '.', $m[1]), trim($m[2])];
            }
        }
        usort($out, fn ($a, $b) => $b[0] <=> $a[0]);

        return $out;
    }

    /** Grades of one certificate, initialised from the template the first time. */
    public static function data(IssuedCertificate $c, ?array $t = null): array
    {
        $t ??= self::get();
        $saved = is_array($c->transcript) ? $c->transcript : [];
        $parts = preg_split('/\s+/u', trim((string) $c->holder_name), 2);
        $columns = array_values($saved['columns'] ?? $t['columns']);
        $rows = $saved['rows'] ?? array_map(fn ($label) => ['label' => $label, 'grades' => array_fill(0, count($columns), ''), 'comment' => ''], $t['rows']);

        return [
            'prenom' => $saved['prenom'] ?? ($parts[0] ?? ''),
            'nom' => $saved['nom'] ?? ($parts[1] ?? ''),
            'spec' => $saved['spec'] ?? (string) $c->course_title,
            'columns' => $columns,
            'rows' => array_values($rows),
            'globalComment' => $saved['globalComment'] ?? '',
        ];
    }

    private static function url(?string $path): ?string
    {
        return $path ? Media::url($path) : null;
    }

    /** Renderer state (public/js/transcript.js). */
    public static function state(IssuedCertificate $c, ?array $t = null): array
    {
        $t ??= self::get();
        $studio = CertStudio::get();
        $orgLogo = $studio['logo'] ?: Settings::get('logo_path');

        return [
            'kind' => 'transcript',
            'design' => [
                'title' => $t['title'], 'heading' => trim((string) $t['heading']) ?: (CertStudio::common('fr', $studio)['org'] ?? ''),
                'labels' => $t['labels'], 'max' => (float) $t['max'], 'decimals' => (int) $t['decimals'],
                'passMark' => (float) $t['passMark'], 'passLabel' => $t['passLabel'], 'failLabel' => $t['failLabel'],
                'mentions' => self::mentions($t), 'showComments' => (bool) $t['showComments'], 'showTotal' => (bool) $t['showTotal'],
                'showCode' => (bool) $t['showCode'], 'sigLeft' => $t['sigLeft'], 'sigRight' => $t['sigRight'],
                'color' => $t['color'], 'color2' => $t['color2'], 'font' => $t['font'], 'wm' => (int) $t['wm'],
                'logoLeft' => self::url($t['logoLeft']), 'banner' => self::url($t['banner']), 'logoRight' => self::url($t['logoRight']),
                'emblem' => self::url($orgLogo) ?? asset('favicon.svg'),
                'watermark' => self::url($t['watermark']) ?? self::url($orgLogo) ?? asset('favicon.svg'),
                'sigLeftImg' => $t['useStudioSignatures'] ? self::url($studio['s2img']) : null,
                'sigRightImg' => $t['useStudioSignatures'] ? self::url($studio['s1img']) : null,
                'stamp' => $t['useStudioSignatures'] ? self::url($studio['stamp']) : null,
            ],
            'data' => self::data($c, $t) + ['code' => $c->code],
            'file' => 'releve-de-notes-'.$c->code,
        ];
    }

    /** Overall average (used in the register/Excel). */
    public static function average(IssuedCertificate $c): ?float
    {
        if (! is_array($c->transcript)) {
            return null;
        }
        $colAvgs = [];
        foreach (array_keys($c->transcript['columns'] ?? []) as $i) {
            $vals = collect($c->transcript['rows'] ?? [])->map(fn ($r) => $r['grades'][$i] ?? '')->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (float) $v);
            if ($vals->isNotEmpty()) {
                $colAvgs[] = $vals->avg();
            }
        }

        return $colAvgs ? round(array_sum($colAvgs) / count($colAvgs), 2) : null;
    }
}
