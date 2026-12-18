<?php
declare(strict_types=1);

namespace App\Services\Serial;

use App\Core\Auth;
use App\Core\Database;

/**
 * Séries de numérotation : configuration, aperçu, réservation de plages sous verrou.
 *
 * Garanties : la réservation verrouille la série (SELECT … FOR UPDATE), refuse toute plage qui chevauche une
 * réservation existante et fait avancer le compteur ; le compteur ne recule jamais. Un numéro réservé puis non
 * utilisé (lot annulé) reste « annulé » : il n'est jamais réattribué en silence. La base garantit en plus
 * l'unicité (série, numéro imprimé) et (jeton).
 */
final class SerialSeries
{
    private static function db(): Database
    {
        return Database::instance();
    }

    /** Configuration utilisée par SerialFormat. */
    public static function config(array $row): array
    {
        return ['first' => (int) $row['start_number'], 'step' => max(1, (int) $row['step']), 'prefix' => (string) $row['prefix'], 'suffix' => (string) $row['suffix'],
            'separator' => (string) $row['separator_char'], 'digits' => (int) $row['digits'], 'pad' => (bool) $row['zero_pad'], 'num_format' => (string) $row['num_format'],
            'pattern' => (string) $row['pattern'], 'mode' => (string) $row['mode'], 'random_length' => (int) $row['random_length'], 'charset' => (string) $row['charset']];
    }

    public static function find(int $id): ?array
    {
        return self::db()->fetch('SELECT * FROM serial_numbering_series WHERE id = ?', [$id]);
    }

    public static function list(bool $activeOnly = false): array
    {
        return self::db()->fetchAll('SELECT s.*, p.name AS product_name,
                (SELECT COUNT(*) FROM serial_number_allocations a WHERE a.series_id = s.id) AS allocations,
                (SELECT COALESCE(SUM(a.quantity - a.void_count), 0) FROM serial_number_allocations a WHERE a.series_id = s.id) AS reserved,
                (SELECT COALESCE(SUM(a.void_count), 0) FROM serial_number_allocations a WHERE a.series_id = s.id) AS voided
            FROM serial_numbering_series s LEFT JOIN serial_products p ON p.id = s.product_id'
            . ($activeOnly ? ' WHERE s.is_active = 1' : '') . ' ORDER BY s.is_active DESC, s.name');
    }

    /** Validation des saisies ; retourne la ligne à enregistrer. */
    public static function input(array $in): array
    {
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            throw new \DomainException('Nom de la série obligatoire.');
        }
        $pattern = trim((string) ($in['pattern'] ?? '')) ?: SerialFormat::DEFAULT_PATTERN;
        if (preg_match_all('/\{([a-z]+)\}/', $pattern, $m)) {
            foreach ($m[1] as $tok) {
                if (!in_array($tok, ['prefix', 'suffix', 'sep', 'n', 'yyyy', 'yy', 'mm', 'dd', 'check', 'rand'], true)) {
                    throw new \DomainException('Jeton inconnu dans le motif : {' . $tok . '}.');
                }
            }
        }
        if (!str_contains($pattern, '{n}')) {
            throw new \DomainException('Le motif doit contenir {n} (le numéro ou le code).');
        }
        $start = max(0, (int) ($in['start_number'] ?? 1));
        $end = trim((string) ($in['end_number'] ?? '')) === '' ? null : (int) $in['end_number'];
        if ($end !== null && $end < $start) {
            throw new \DomainException('Le dernier numéro doit être supérieur ou égal au premier.');
        }
        $digits = max(1, min(18, (int) ($in['digits'] ?? 6)));
        $prefix = mb_substr(trim((string) ($in['prefix'] ?? '')), 0, 40);
        $suffix = mb_substr(trim((string) ($in['suffix'] ?? '')), 0, 40);
        foreach ([$prefix, $suffix, $pattern] as $v) {
            if (preg_match('/[\x00-\x1F<>"\']/', $v)) {
                throw new \DomainException('Caractères interdits dans le préfixe, le suffixe ou le motif.');
            }
        }
        return [
            'name' => mb_substr($name, 0, 120),
            'product_id' => (int) ($in['product_id'] ?? 0) ?: null,
            'mode' => in_array($in['mode'] ?? '', SerialFormat::MODES, true) ? $in['mode'] : 'sequential',
            'pattern' => mb_substr($pattern, 0, 120),
            'prefix' => $prefix, 'suffix' => $suffix,
            'separator_char' => mb_substr((string) ($in['separator_char'] ?? '-'), 0, 5),
            'digits' => $digits,
            'zero_pad' => !empty($in['zero_pad']) ? 1 : 0,
            'num_format' => in_array($in['num_format'] ?? '', SerialFormat::FORMATS, true) ? $in['num_format'] : 'numeric',
            'step' => max(1, min(1000, (int) ($in['step'] ?? 1))),
            'start_number' => $start,
            'end_number' => $end,
            'random_length' => max(4, min(32, (int) ($in['random_length'] ?? 8))),
            'charset' => in_array($in['charset'] ?? '', array_keys(SerialFormat::CHARSETS), true) ? $in['charset'] : 'safe',
            'is_active' => !isset($in['is_active']) || !empty($in['is_active']) ? 1 : 0,
        ];
    }

    public static function save(?int $id, array $in): int
    {
        $row = self::input($in);
        return self::db()->transaction(function (Database $db) use ($id, $row): int {
            if (!$id) {
                $row['next_number'] = $row['start_number'];
                $row['created_by'] = Auth::id();
                return (int) $db->insert('serial_numbering_series', $row);
            }
            $cur = $db->fetch('SELECT * FROM serial_numbering_series WHERE id = ? FOR UPDATE', [$id]) ?? throw new \DomainException('Série introuvable.');
            $used = (int) $db->fetchColumn('SELECT COUNT(*) FROM serial_number_allocations WHERE series_id = ?', [$id]) > 0;
            if ($used) {
                // Déjà utilisée : la règle de calcul des numéros est figée (aucun numéro ne peut changer de sens)
                foreach (['mode', 'step', 'num_format', 'start_number'] as $k) {
                    if ((string) $row[$k] !== (string) $cur[$k]) {
                        throw new \DomainException('Série déjà utilisée : le mode, le pas, le format et le premier numéro ne peuvent plus changer. Créez une nouvelle série.');
                    }
                }
                if ($row['end_number'] !== null && $row['end_number'] < (int) $cur['next_number'] - (int) $cur['step']) {
                    throw new \DomainException('Le dernier numéro ne peut pas être inférieur aux numéros déjà réservés (' . ((int) $cur['next_number'] - (int) $cur['step']) . ').');
                }
                $row['next_number'] = (int) $cur['next_number'];
            } else {
                $row['next_number'] = $row['start_number'];
            }
            $db->update('serial_numbering_series', $row, 'id = :wid', ['wid' => $id]);
            return $id;
        });
    }

    public static function delete(int $id): void
    {
        if ((int) self::db()->fetchColumn('SELECT COUNT(*) FROM serial_number_allocations WHERE series_id = ?', [$id]) > 0) {
            throw new \DomainException('Série déjà utilisée : désactivez-la plutôt que de la supprimer (les numéros émis doivent rester vérifiables).');
        }
        self::db()->query('DELETE FROM serial_numbering_series WHERE id = ?', [$id]);
    }

    /**
     * Aperçu des premiers numéros (20 par défaut) à partir du prochain numéro ou d'un départ choisi.
     * @return array{numbers:string[], first:int, last:int, conflicts:array, random:bool, exceeds:bool}
     */
    public static function preview(array $row, int $count = 20, ?int $start = null, int $quantity = 0): array
    {
        $cfg = self::config($row);
        $first = $start ?? (int) $row['next_number'];
        $count = max(1, min(200, $count));
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $n = $first + $i * $cfg['step'];
            $out[] = SerialFormat::format($cfg, $n);
        }
        $qty = max($quantity, 1);
        $last = $first + ($qty - 1) * $cfg['step'];
        $conflicts = [];
        if (!empty($row['id'])) {
            $conflicts = self::db()->fetchAll('SELECT a.first_number, a.last_number, a.quantity, a.status, b.number AS batch_number
                FROM serial_number_allocations a LEFT JOIN serial_production_batches b ON b.id = a.batch_id
                WHERE a.series_id = ? AND a.first_number <= ? AND a.last_number >= ? ORDER BY a.first_number LIMIT 20', [(int) $row['id'], $last, $first]);
        }
        return ['numbers' => $out, 'first' => $first, 'last' => $last, 'last_formatted' => SerialFormat::format($cfg, $last), 'conflicts' => $conflicts,
            'random' => $cfg['mode'] === 'random',
            'exceeds' => $row['end_number'] !== null && $row['end_number'] !== '' && $last > (int) $row['end_number'],
            'misaligned' => ($first - $cfg['first']) % $cfg['step'] !== 0 || $first < $cfg['first']];
    }

    /**
     * Réserve une plage de $qty numéros (dans la transaction en cours de l'appelant si elle existe).
     * $start null = suite du compteur. Refuse le chevauchement, le dépassement du dernier numéro autorisé
     * et un départ hors de la grille du pas.
     */
    public static function allocate(Database $db, int $seriesId, int $qty, ?int $start, ?int $batchId, string $note = ''): array
    {
        $s = $db->fetch('SELECT * FROM serial_numbering_series WHERE id = ? FOR UPDATE', [$seriesId]) ?? throw new \DomainException('Série introuvable.');
        if (!(int) $s['is_active']) {
            throw new \DomainException('Cette série est désactivée.');
        }
        if ($qty < 1) {
            throw new \DomainException('Quantité invalide.');
        }
        $cfg = self::config($s);
        $step = $cfg['step'];
        $first = $start ?? (int) $s['next_number'];
        if ($cfg['mode'] === 'random') {
            // Mode aléatoire : la plage sert d'index de suivi ; le code imprimé est tiré au sort et vérifié unique
            $first = (int) $s['next_number'];
            $step = 1;
            $already = (int) $db->fetchColumn('SELECT COALESCE(SUM(quantity), 0) FROM serial_number_allocations WHERE series_id = ?', [$seriesId]);
            if (($already + $qty) * 4 > SerialFormat::randomSpace($cfg)) {
                throw new \DomainException('Série aléatoire trop petite pour cette quantité : allongez le code (' . $cfg['random_length'] . ' caractères aujourd\'hui) pour garder des codes difficiles à deviner.');
            }
        } elseif ($first < $cfg['first'] || ($first - $cfg['first']) % $step !== 0) {
            throw new \DomainException('Le premier numéro doit être ≥ ' . $cfg['first'] . ' et suivre le pas de ' . $step . '.');
        }
        $last = $first + ($qty - 1) * $step;
        if ($cfg['mode'] !== 'random' && $s['end_number'] !== null && $last > (int) $s['end_number']) {
            throw new \DomainException('La série s\'arrête à ' . SerialFormat::format($cfg, (int) $s['end_number']) . ' : il reste '
                . max(0, intdiv((int) $s['end_number'] - $first, $step) + 1) . ' numéro(s) à partir de ' . SerialFormat::format($cfg, $first) . '.');
        }
        $clash = $db->fetch('SELECT a.first_number, a.last_number, b.number AS batch FROM serial_number_allocations a LEFT JOIN serial_production_batches b ON b.id = a.batch_id
            WHERE a.series_id = ? AND a.first_number <= ? AND a.last_number >= ? LIMIT 1', [$seriesId, $last, $first]);
        if ($clash) {
            throw new \DomainException('Plage déjà utilisée : ' . SerialFormat::format($cfg, (int) $clash['first_number']) . ' → ' . SerialFormat::format($cfg, (int) $clash['last_number'])
                . ($clash['batch'] ? ' (lot ' . $clash['batch'] . ')' : '') . '. Un numéro n\'est jamais réattribué.');
        }
        $id = (int) $db->insert('serial_number_allocations', ['series_id' => $seriesId, 'batch_id' => $batchId, 'first_number' => $first, 'last_number' => $last,
            'step' => $step, 'quantity' => $qty, 'note' => mb_substr($note, 0, 255) ?: null, 'created_by' => Auth::id()]);
        $next = max((int) $s['next_number'], $last + $step);
        $db->update('serial_numbering_series', ['next_number' => $next], 'id = :wid', ['wid' => $seriesId]);
        return ['id' => $id, 'first' => $first, 'last' => $last, 'step' => $step, 'config' => $cfg];
    }

    public static function allocations(int $seriesId, int $limit = 50): array
    {
        return self::db()->fetchAll('SELECT a.*, b.number AS batch_number, b.status AS batch_status, u.full_name
            FROM serial_number_allocations a LEFT JOIN serial_production_batches b ON b.id = a.batch_id LEFT JOIN users u ON u.id = a.created_by
            WHERE a.series_id = ? ORDER BY a.first_number DESC LIMIT ' . max(1, min(500, $limit)), [$seriesId]);
    }
}
