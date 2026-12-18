<?php
declare(strict_types=1);

namespace App\Services\BonDesigner;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;

/**
 * Séries de numérotation : préfixe, suffixe, nombre de chiffres, numéro de départ, compteur persistant en base
 * (reprise après déconnexion ou redémarrage). L'unicité est garantie par des clés uniques et un verrou de ligne.
 */
final class BonSeriesService
{
    private static function db(): Database
    {
        return Database::instance();
    }

    public static function list(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT s.*, t.name AS template_name,
            (SELECT COUNT(*) FROM bon_generated_documents d WHERE d.series_id = s.id) AS used,
            (SELECT MAX(seq_no) FROM bon_generated_documents d WHERE d.series_id = s.id) AS max_seq
            FROM bon_numbering_series s LEFT JOIN bon_templates t ON t.id = s.template_id'
            . ($activeOnly ? ' WHERE s.is_active = 1' : '') . ' ORDER BY s.is_active DESC, s.name');
    }

    public static function get(int $id): ?array
    {
        return self::db()->fetch('SELECT * FROM bon_numbering_series WHERE id = ?', [$id]);
    }

    public static function format(array $s, int $n): string
    {
        return $s['prefix'] . str_pad((string) $n, max(1, (int) $s['digits']), '0', STR_PAD_LEFT) . $s['suffix'];
    }

    public static function save(?int $id, array $in): int
    {
        $name = trim(mb_substr((string) ($in['name'] ?? ''), 0, 100));
        $prefix = trim((string) ($in['prefix'] ?? ''));
        $suffix = trim((string) ($in['suffix'] ?? ''));
        $digits = (int) ($in['digits'] ?? 4);
        $start = (int) ($in['start_number'] ?? $in['next_number'] ?? 1);
        if ($name === '') {
            throw new \DomainException('Le nom de la série est obligatoire.');
        }
        foreach (['préfixe' => $prefix, 'suffixe' => $suffix] as $lbl => $v) {
            if (!preg_match('#^[A-Za-z0-9/_.\- ]{0,20}$#', $v)) {
                throw new \DomainException('Le ' . $lbl . ' ne peut contenir que lettres, chiffres, espaces et - _ / . (20 caractères).');
            }
        }
        if ($digits < 1 || $digits > 10) {
            throw new \DomainException('Le nombre de chiffres doit être compris entre 1 et 10.');
        }
        if ($start < 1 || $start > 999_999_999) {
            throw new \DomainException('Le numéro de départ doit être positif.');
        }
        $tplId = (int) ($in['template_id'] ?? 0) ?: null;
        $data = ['name' => $name, 'prefix' => $prefix, 'suffix' => $suffix, 'digits' => $digits, 'start_number' => $start,
            'template_id' => $tplId, 'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0];
        try {
            return self::db()->transaction(function (Database $db) use ($id, $data, $in): int {
                if ($id) {
                    $cur = $db->fetch('SELECT * FROM bon_numbering_series WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException('Série introuvable.');
                    $used = (int) $db->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ?', [$id]);
                    if ($used && ($cur['prefix'] !== $data['prefix'] || $cur['suffix'] !== $data['suffix'] || (int) $cur['digits'] !== $data['digits'])) {
                        throw new \DomainException('Cette série a déjà ' . $used . ' bon(s) : son format (préfixe, suffixe, chiffres) ne peut plus changer. Créez une nouvelle série.');
                    }
                    $max = (int) $db->fetchColumn('SELECT COALESCE(MAX(seq_no), 0) FROM bon_generated_documents WHERE series_id = ?', [$id]);
                    $next = isset($in['next_number']) && $in['next_number'] !== '' ? (int) $in['next_number'] : (int) $cur['next_number'];
                    if ($next <= $max) {
                        throw new \DomainException('Le prochain numéro doit être supérieur au dernier utilisé (' . self::format($cur, $max) . ').');
                    }
                    if (!$used && $data['start_number'] !== (int) $cur['start_number'] && (!isset($in['next_number']) || $in['next_number'] === '')) {
                        $next = $data['start_number'];
                    }
                    $data['next_number'] = $next;
                    $db->update('bon_numbering_series', $data, 'id = :wid', ['wid' => $id]);
                    AuditLog::log('update', 'bon_designer', 'bon_series', $id, 'Série de numérotation modifiée : ' . $data['name'], $cur, $data);
                    return $id;
                }
                $data['next_number'] = $data['start_number'];
                $data['created_by'] = Auth::id();
                $new = $db->insert('bon_numbering_series', $data);
                AuditLog::log('create', 'bon_designer', 'bon_series', $new, 'Série de numérotation créée : ' . $data['name']);
                return $new;
            });
        } catch (\PDOException $e) {
            if (str_contains($e->getMessage(), 'uq_bon_series_format') || $e->getCode() === '23000') {
                throw new \DomainException('Une autre série utilise déjà ce format (même préfixe, suffixe et nombre de chiffres) : les numéros se mélangeraient.');
            }
            throw $e;
        }
    }

    /**
     * Aperçu d'une plage avant génération : premiers et derniers numéros, numéros déjà utilisés dans la plage.
     */
    public static function preview(int $seriesId, ?int $start, int $count): array
    {
        $s = self::get($seriesId) ?? throw new \DomainException('Série introuvable.');
        $start ??= (int) $s['next_number'];
        $count = max(1, $count);
        $end = $start + $count - 1;
        $conflicts = self::db()->fetchAll('SELECT number FROM bon_generated_documents WHERE series_id = ? AND seq_no BETWEEN ? AND ? ORDER BY seq_no LIMIT 6', [$seriesId, $start, $end]);
        $nConf = (int) self::db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ? AND seq_no BETWEEN ? AND ?', [$seriesId, $start, $end]);
        $sample = [];
        for ($i = $start; $i <= min($end, $start + 4); $i++) {
            $sample[] = self::format($s, $i);
        }
        $tail = [];
        for ($i = max($start + 5, $end - 2); $i <= $end; $i++) {
            $tail[] = self::format($s, $i);
        }
        return ['series' => $s, 'start' => $start, 'end' => $end, 'count' => $count, 'pages' => $count * 2, 'first' => self::format($s, $start), 'last' => self::format($s, $end),
            'sample' => $sample, 'tail' => $tail, 'conflicts' => $nConf, 'conflict_numbers' => array_column($conflicts, 'number'),
            'gap' => $start > (int) $s['next_number'], 'next' => self::format($s, (int) $s['next_number']), 'overflow' => strlen((string) $end) > (int) $s['digits']];
    }

    public static function delete(int $id): void
    {
        if ((int) self::db()->fetchColumn('SELECT COUNT(*) FROM bon_generated_documents WHERE series_id = ?', [$id])) {
            throw new \DomainException('Cette série a déjà servi : désactivez-la au lieu de la supprimer (les numéros doivent rester traçables).');
        }
        self::db()->query('DELETE FROM bon_numbering_series WHERE id = ?', [$id]);
        AuditLog::log('delete', 'bon_designer', 'bon_series', $id, 'Série de numérotation supprimée');
    }
}
