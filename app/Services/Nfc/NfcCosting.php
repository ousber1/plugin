<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\Database;

/**
 * Coût de revient et prix d'une commande de cartes NFC, à partir des paramètres du produit, des coûts moyens
 * réels du stock POS (matière carte, puce) et des finitions choisies.
 *
 * Quantité fabriquée = quantité × (1 + gâche %) arrondie au supérieur ; la gâche consomme matière, puce,
 * impression, intégration et finitions. Parcours A : la puce est incluse dans la carte NFC vierge.
 * Prix = coût × (1 + marge %) puis remise par palier de quantité. Les montants sont arrondis au centime
 * ligne par ligne et stockés en DECIMAL.
 */
final class NfcCosting
{
    private static function m(float $v): float
    {
        return round($v + 0.0000001, 2);
    }

    /**
     * @param array $product produit (NfcCatalog::product)
     * @param array $finishCodes codes de finitions
     * @param bool  $liveStockCost coût moyen du stock POS (sinon coût catalogue)
     */
    public static function compute(array $product, int $qty, array $finishCodes, bool $liveStockCost = true, int $profiles = 1): array
    {
        $qty = max(1, $qty);
        $db = Database::instance();
        $route = $product['route'];
        $waste = (float) $product['waste_percent'];
        $made = (int) ceil($qty * (1 + $waste / 100) - 1e-9);
        $rate = (float) $product['labor_rate_hour'];
        $matCost = (float) ($product['material_cost'] ?? 0);
        $chipCost = (float) ($product['chip_cost'] ?? 0);
        if ($liveStockCost) {
            $live = static fn($mid) => $mid ? (float) ($db->fetchColumn('SELECT unit_cost FROM materials WHERE id = ?', [$mid]) ?: 0) : 0.0;
            $matCost = $live($product['card_stock_material_id'] ?? null) ?: $matCost;
            $chipCost = $live($product['chip_stock_material_id'] ?? null) ?: $chipCost;
        }
        $lines = [];
        $add = static function (string $key, float $amount, string $detail) use (&$lines): void {
            $lines[] = ['key' => $key, 'amount' => self::m($amount), 'detail' => $detail];
        };
        $add('material', $matCost * $made, $made . ' × ' . number_format($matCost, 2, '.', '') . ($route === 'ready_made' ? ' (carte NFC vierge, puce incluse)' : ''));
        $add('chip', $route === 'custom' ? $chipCost * $made : 0.0, $route === 'custom' ? $made . ' × ' . number_format($chipCost, 2, '.', '') : 'incluse dans la carte vierge');
        $add('printing', (float) $product['print_cost_per_side'] * (int) $product['sides'] * $made, $made . ' × ' . (int) $product['sides'] . ' face(s)');
        $add('assembly', $route === 'custom' ? (float) $product['assembly_cost'] * $made : 0.0, $route === 'custom' ? $made . ' × intégration' : '—');
        $fin = 0.0;
        $finMin = 0.0;
        $names = [];
        if ($finishCodes) {
            $in = implode(',', array_fill(0, count($finishCodes), '?'));
            foreach ($db->fetchAll("SELECT * FROM nfc_finishing_options WHERE is_active = 1 AND code IN ($in)", array_values($finishCodes)) as $f) {
                if ($f['applies_to'] !== 'all' && $f['applies_to'] !== $route) {
                    continue;
                }
                $fin += (float) $f['unit_cost'] * $made + (float) $f['setup_cost'];
                $finMin += (float) $f['minutes_per_unit'] * $made;
                $names[] = $f['name'];
            }
        }
        $add('finishing', $fin, $names ? implode(', ', $names) : '—');
        $add('design', (float) $product['design_cost'], 'forfait');
        $add('programming', (float) $product['programming_minutes'] * $qty / 60 * $rate, $qty . ' × ' . (float) $product['programming_minutes'] . ' min');
        $add('qc', (float) $product['qc_minutes'] * $qty / 60 * $rate, $qty . ' × ' . (float) $product['qc_minutes'] . ' min');
        $add('finishing_labor', $finMin / 60 * $rate, round($finMin, 1) . ' min');
        $add('packaging', (float) $product['packaging_cost'] * $qty, $qty . ' × ' . number_format((float) $product['packaging_cost'], 2, '.', ''));
        $add('hosting', (float) $product['hosting_cost_year'] * max(1, $profiles), max(1, $profiles) . ' profil(s) × 1 an');
        $add('other', (float) $product['other_cost'] * $qty, '—');
        $total = self::m(array_sum(array_column($lines, 'amount')));
        $base = $total * (1 + (float) $product['margin_percent'] / 100);
        $discount = 0.0;
        foreach ($product['price_tiers'] ?? [] as $t) {
            if ($qty >= (int) $t['min_qty']) {
                $discount = (float) $t['discount'];
            }
        }
        $unitPrice = self::m($base * (1 - $discount / 100) / $qty);
        $totalPrice = self::m($unitPrice * $qty);
        $profit = self::m($totalPrice - $total);
        return ['quantity' => $qty, 'made' => $made, 'waste_percent' => $waste, 'lines' => $lines, 'total_cost' => $total, 'unit_cost' => round($total / $qty, 4),
            'margin_percent' => (float) $product['margin_percent'], 'discount_percent' => $discount, 'unit_price' => $unitPrice, 'total_price' => $totalPrice,
            'gross_profit' => $profit, 'gross_margin' => $totalPrice > 0 ? round($profit / $totalPrice * 100, 2) : 0.0, 'finishings' => $names];
    }
}
