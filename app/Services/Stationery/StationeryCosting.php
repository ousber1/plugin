<?php
declare(strict_types=1);

namespace App\Services\Stationery;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Services\CostCalculator;
use App\Services\MachineService;
use App\Services\PricingService;

/**
 * Chiffrage d'une création à partir des tarifs du POS :
 * - papier et impression : tarifs des papiers d'imposition (prix feuille / paquet, coût d'impression et d'encre par face) ;
 * - machine : coût horaire complet (amortissement + électricité + maintenance) du parc machines ;
 * - finitions, main-d'œuvre, gâche, conception, emballage : réglages de la papeterie.
 * Le prix suggéré applique la marge cible ; un prix imposé exige le droit « pricing.edit » et un motif.
 */
final class StationeryCosting
{
    private static function rate(string $k, float $def): float
    {
        return (float) Settings::get($k, $def);
    }

    /**
     * @param array $in include_design (bool), outsourcing, finishing_extra (montants HT), margin (%), price_override, override_reason
     */
    public static function compute(array $design, array $layout, ?array $spec, array $in = []): array
    {
        $paper = StationeryCarnet::paper((int) ($design['paper_id'] ?? 0) ?: (int) Settings::get('st_default_paper_id', 1));
        $waste = max(0.0, min(50.0, (float) ($in['waste_percent'] ?? self::rate('st_waste_percent', 5))));
        $qty = (int) $design['quantity'];
        $calc = StationeryCarnet::calculate($layout, $spec, $qty, $paper, $waste);
        $warn = [];
        $lines = [];
        $add = static function (string $key, float $qty, float $unit, string $detail = '') use (&$lines): void {
            if ($qty > 0 && $unit > 0) {
                $lines[] = ['key' => $key, 'qty' => round($qty, 3), 'unit' => round($unit, 4), 'total' => round($qty * $unit, 2), 'detail' => $detail];
            }
        };
        if (!$paper) {
            $warn[] = t('st.cost.warn_paper');
        }
        $sheetCost = (float) ($paper['sheet_cost'] ?? 0);
        $sideCost = (float) ($paper['print_cost_per_side'] ?? 0) + (float) ($paper['ink_cost_per_side'] ?? 0);
        if ($paper && $sheetCost <= 0) {
            $warn[] = t('st.cost.warn_paper_price', ['p' => $paper['name']]);
        }
        if ($paper && $sideCost <= 0) {
            $warn[] = t('st.cost.warn_print_price', ['p' => $paper['name']]);
        }
        // Papier : par exemplaire (NCR) ou feuilles simples ; la gâche est comptée à part
        if ($calc['mode'] === 'carnet') {
            foreach ($calc['by_copy'] as $c) {
                $cp = $c['paper_id'] ? StationeryCarnet::paper($c['paper_id']) : null;
                $unit = $cp ? (float) $cp['sheet_cost'] : ($spec['ncr'] ? self::rate('st_ncr_sheet_cost', 0.45) : $sheetCost);
                $add($spec['ncr'] ? 'ncr' : 'paper', $c['sheets'], $unit, $c['label'] . ($cp ? ' — ' . $cp['name'] : ''));
                $add('waste', $c['waste'], $unit + $sideCost * $calc['sides'], $c['label']);
            }
        } else {
            $add('paper', $calc['sheets'], $sheetCost, $paper['name'] ?? '');
            $add('waste', $calc['waste_sheets'], $sheetCost + $sideCost * $calc['sides']);
        }
        $add('printing', $calc['sheets'] * $calc['sides'], $sideCost, $calc['sides'] === 2 ? t('st.cost.duplex') : t('st.cost.simplex'));
        // Machine + main-d'œuvre : temps d'impression proportionnel au nombre de feuilles
        $minutes = ($calc['total_sheets'] * $calc['sides']) / 100 * self::rate('st_minutes_per_100_sheets', 6);
        $hours = $minutes / 60;
        if (!empty($design['machine_id'])) {
            $m = Database::instance()->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [(int) $design['machine_id']]);
            if ($m) {
                $mh = CostCalculator::machineHourly($m, MachineService::kwhPrice());
                $add('machine', $hours, (float) $mh['total'], $m['name']);
            }
        }
        if ($calc['mode'] === 'carnet') {
            $add('cover', $calc['covers'] + $calc['back_covers'], self::rate('st_cover_cost', 1.5));
            if (!empty($spec['cover_lamination'])) {
                $add('lamination', $calc['covers'], self::rate('st_lamination_cost', 1.2));
            }
            $add('perforation', $calc['perforated_leaves'], self::rate('st_perforation_per_sheet', 0.08));
            if ($spec['binding'] !== 'none') {
                $add('binding', $calc['bindings'], self::rate('st_binding_' . $spec['binding'], 1.0), t('st.binding.' . $spec['binding']));
            }
        }
        if (!empty($design['type']['is_numbered']) || $calc['mode'] === 'carnet') {
            $add('numbering', $calc['numbers'], self::rate('st_numbering_per_set', 0.03));
        }
        $add('cutting', $calc['total_sheets'], self::rate('st_cut_cost_per_sheet', 0.05));
        $handling = $calc['mode'] === 'carnet' ? (int) $calc['books'] * 2 / 60 : 0;
        $add('labor', $hours + $handling + 0.25, self::rate('st_labor_hour', 60));
        if (!empty($in['include_design'])) {
            $add('design', 1, self::rate('st_design_fee', 150));
        }
        $add('finishing', 1, max(0.0, (float) ($in['finishing_extra'] ?? 0)));
        $add('outsourcing', 1, max(0.0, (float) ($in['outsourcing'] ?? 0)));
        $add('packaging', max(1, (int) ceil($calc['units'] / 100)), self::rate('st_packaging_per_100', 2));
        $total = round(array_sum(array_column($lines, 'total')), 2);
        $margin = max(0.0, min(500.0, (float) ($in['margin'] ?? self::rate('st_margin_percent', 45))));
        $suggested = round($total * (1 + $margin / 100), 2);
        $final = $suggested;
        $override = null;
        if (isset($in['price_override']) && $in['price_override'] !== '' && $in['price_override'] !== null) {
            $final = round(max(0.0, (float) $in['price_override']), 2);
            $override = trim((string) ($in['override_reason'] ?? ''));
        }
        // Référence : prix de vente de l'article POS lié au type (grille client comprise)
        $catalog = null;
        if (!empty($design['type']['product_id'])) {
            $pr = PricingService::forProducts([(int) $design['type']['product_id']], (int) $design['customer_id']);
            $p = $pr[(int) $design['type']['product_id']] ?? null;
            if ($p) {
                $catalog = round((float) $p['price'] * ($calc['mode'] === 'carnet' ? $calc['books'] : $qty), 2);
            }
        }
        $units = max(1, $calc['mode'] === 'carnet' ? (int) $calc['books'] : $qty);
        return [
            'calc' => $calc, 'lines' => $lines, 'total_cost' => $total, 'margin_percent' => $margin, 'suggested_price' => $suggested, 'final_price' => $final,
            'override_reason' => $override, 'profit' => round($final - $total, 2), 'real_margin' => $final > 0 ? round(($final - $total) / $final * 100, 1) : 0.0,
            'per_unit_cost' => round($total / $units, 4), 'per_unit_price' => round($final / $units, 4),
            'per_document_cost' => round($total / max(1, $calc['leaves']), 4), 'per_copy_cost' => round($total / max(1, $calc['numbers']), 4),
            'hours' => round($hours, 2), 'catalog_price' => $catalog, 'paper' => $paper ? ['id' => (int) $paper['id'], 'name' => $paper['name']] : null, 'warnings' => $warn,
        ];
    }

    /** Enregistre le chiffrage et met à jour le coût / prix de la création. */
    public static function save(int $designId, array $result, array $in): int
    {
        if ($result['override_reason'] !== null) {
            if (!Auth::can('stationery.pricing.edit')) {
                throw new \DomainException(t('st.err.override_denied'));
            }
            if (mb_strlen($result['override_reason']) < 5) {
                throw new \DomainException(t('st.err.override_reason'));
            }
        }
        $db = Database::instance();
        $id = (int) $db->insert('stationery_costings', ['design_id' => $designId, 'input' => json_encode($in, JSON_UNESCAPED_UNICODE),
            'result' => json_encode($result, JSON_UNESCAPED_UNICODE), 'total_cost' => $result['total_cost'], 'suggested_price' => $result['suggested_price'],
            'final_price' => $result['final_price'], 'margin_percent' => $result['margin_percent'], 'override_reason' => $result['override_reason'] ? mb_substr($result['override_reason'], 0, 255) : null,
            'created_by' => Auth::id()]);
        $db->update('stationery_designs', ['total_cost' => $result['total_cost'], 'price_ht' => $result['final_price']], 'id = :id', ['id' => $designId]);
        StationeryNumbering::log($designId, 'design', $designId, 'costed', 'Coût ' . number_format($result['total_cost'], 2, ',', ' ') . ' — prix HT '
            . number_format($result['final_price'], 2, ',', ' ') . ($result['override_reason'] ? ' (prix imposé : ' . $result['override_reason'] . ')' : ''));
        return $id;
    }

    public static function latest(int $designId): ?array
    {
        $r = Database::instance()->fetch('SELECT * FROM stationery_costings WHERE design_id = ? ORDER BY id DESC LIMIT 1', [$designId]);
        if ($r) {
            $r['result'] = json_decode((string) $r['result'], true);
            $r['input'] = json_decode((string) $r['input'], true);
        }
        return $r;
    }
}
