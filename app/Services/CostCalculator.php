<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Calculateurs de coût de revient des travaux d'impression.
 *
 * Toutes les valeurs de consommation et de coût proviennent de la table
 * cost_parameters (modifiables par l'administrateur), du coût moyen des matières
 * en stock ou des coûts horaires des machines. Aucune valeur « réelle » n'est
 * codée en dur : un paramètre non renseigné (0) est signalé dans le résultat.
 *
 * Marge : marge sur prix de vente (comme les fiches produits) :
 *   prix HT = coût / (1 − marge %), marge % = (prix − coût) / prix.
 */
final class CostCalculator
{
    public const CALCULATORS = [
        'bache'       => ['Bâche', 'bi-flag', 'Impression grand format sur bâche : surface, encre, ourlets, œillets, pose.'],
        'vinyle'      => ['Vinyle', 'bi-scissors', 'Adhésif imprimé ou découpé : matière, impression, lamination, découpe, pose.'],
        'dtf'         => ['DTF', 'bi-printer', 'Transfert DTF : film, encre, poudre, impression, pressage, textile.'],
        'sublimation' => ['Sublimation', 'bi-cup-hot', 'Objets et textiles sublimés : support, papier, encre, presse, main d\'œuvre.'],
        'laser'       => ['Laser', 'bi-bullseye', 'Découpe et gravure laser CO2 : matière, temps machine, gâche.'],
        'konica'      => ['Konica Minolta', 'bi-files', 'Impression numérique A4/A3 : papier, clics, toner, finition, reliure.'],
    ];

    /** Machine utilisée par défaut par chaque calculateur (type de machine). */
    private const MACHINE_TYPES = [
        'bache' => 'ecosolvent', 'vinyle' => 'ecosolvent', 'dtf' => 'dtf', 'sublimation' => 'sublimation',
        'laser' => 'co2_laser', 'konica' => 'laser_printer',
    ];

    private array $params = [];
    private array $lines = [];
    private array $warnings = [];
    private float $minutes = 0.0;

    /** Paramètres d'un calculateur (+ généraux) indexés par clé. */
    public static function params(string $calculator): array
    {
        $out = [];
        foreach (Database::instance()->fetchAll(
            'SELECT cp.*, m.name AS material_name, m.unit_cost AS material_cost
               FROM cost_parameters cp LEFT JOIN materials m ON m.id = cp.material_id AND m.deleted_at IS NULL
              WHERE cp.calculator IN (?, \'general\') ORDER BY cp.calculator, cp.sort_order',
            [$calculator]
        ) as $p) {
            // Paramètre lié à une matière en stock : son coût moyen pondéré fait foi s'il est connu
            $value = (float) $p['value'];
            if ($p['material_id'] && (float) $p['material_cost'] > 0) {
                $value = (float) $p['material_cost'];
            }
            $out[$p['calculator'] === 'general' ? 'general.' . $p['param_key'] : $p['param_key']] = ['value' => $value, 'label' => $p['label'], 'unit' => $p['unit_label']];
        }
        return $out;
    }

    /** Machines proposées pour un calculateur (type par défaut en premier). */
    public static function machines(string $calculator): array
    {
        $type = self::MACHINE_TYPES[$calculator] ?? '';
        return Database::instance()->fetchAll(
            "SELECT id, code, name, type, hourly_cost, power_kw, electricity_cost_per_hour, maintenance_cost_per_hour, status
               FROM machines WHERE deleted_at IS NULL AND is_active = 1 AND status <> 'retired'
              ORDER BY (type = ?) DESC, name",
            [$type]
        );
    }

    /** Coût horaire complet d'une machine : amortissement/horaire + électricité + maintenance. */
    public static function machineHourly(array $m, float $kwhPrice): array
    {
        $electricity = (float) $m['electricity_cost_per_hour'] > 0 ? (float) $m['electricity_cost_per_hour'] : (float) $m['power_kw'] * $kwhPrice;
        return [
            'hourly'      => (float) $m['hourly_cost'],
            'electricity' => round($electricity, 4),
            'maintenance' => (float) $m['maintenance_cost_per_hour'],
            'total'       => round((float) $m['hourly_cost'] + $electricity + (float) $m['maintenance_cost_per_hour'], 4),
        ];
    }

    /**
     * Calcule un travail.
     * @return array{lines:list<array>, total_cost:float, unit_cost:float, quantity:float, minutes:int, margin_percent:float,
     *               price_ht:float, unit_price_ht:float, price_ttc:float, profit:float, warnings:list<string>, summary:array}
     */
    public static function compute(string $calculator, array $in): array
    {
        if (!isset(self::CALCULATORS[$calculator])) {
            throw new \DomainException('Calculateur inconnu.');
        }
        $c = new self();
        $c->params = self::params($calculator);
        $summary = $c->{'calc' . ucfirst($calculator)}($in);
        $c->common($in, $summary);

        $total = round(array_sum(array_column($c->lines, 'amount')), 2);
        $qty = max(1.0, (float) ($summary['quantity'] ?? 1));
        $margin = isset($in['margin_percent']) && $in['margin_percent'] !== '' ? (float) $in['margin_percent'] : $c->p('general.default_margin_percent', false);
        $margin = max(0.0, min(95.0, $margin));
        $priceHt = $margin > 0 ? round($total / (1 - $margin / 100), 2) : $total;
        $taxRate = isset($in['tax_rate']) ? (float) $in['tax_rate'] : (float) (Database::instance()->fetchColumn('SELECT rate FROM taxes WHERE id = ?', [(int) \App\Core\Settings::get('default_tax_id', 1)]) ?? 20);
        return [
            'lines' => $c->lines, 'total_cost' => $total, 'unit_cost' => round($total / $qty, 4), 'quantity' => $qty,
            'minutes' => (int) round($c->minutes), 'margin_percent' => $margin, 'price_ht' => $priceHt,
            'unit_price_ht' => round($priceHt / $qty, 2), 'price_ttc' => round($priceHt * (1 + $taxRate / 100), 2), 'tax_rate' => $taxRate,
            'profit' => round($priceHt - $total, 2), 'warnings' => array_values(array_unique($c->warnings)), 'summary' => $summary,
        ];
    }

    /* ------------------------------------------------------------------
       Outils
       ------------------------------------------------------------------ */

    /** Valeur d'un paramètre ; avertissement si elle est utilisée alors qu'elle vaut 0. */
    private function p(string $key, bool $warn = true): float
    {
        $v = (float) ($this->params[$key]['value'] ?? 0);
        if ($warn && $v <= 0 && isset($this->params[$key])) {
            $this->warnings[] = 'Paramètre non renseigné : ' . $this->params[$key]['label'] . ' (' . ($this->params[$key]['unit'] ?? '') . ').';
        }
        return $v;
    }

    private static function n(array $in, string $key, float $default = 0.0): float
    {
        $v = $in[$key] ?? null;
        if ($v === null || $v === '') {
            return $default;
        }
        return max(0.0, (float) str_replace([' ', ','], ['', '.'], (string) $v));
    }

    private static function on(array $in, string $key): bool
    {
        return !empty($in[$key]) && $in[$key] !== '0' && $in[$key] !== 'false';
    }

    private function line(string $group, string $label, float $amount, string $detail = ''): void
    {
        if (abs($amount) < 0.00001 && $detail === '') {
            return;
        }
        $this->lines[] = ['group' => $group, 'label' => $label, 'amount' => round($amount, 2), 'detail' => $detail];
    }

    private static function f(float $v, int $d = 2): string
    {
        return rtrim(rtrim(number_format($v, $d, ',', ' '), '0'), ',');
    }

    /** Prix unitaire : saisie de l'utilisateur, sinon matière choisie, sinon paramètre. */
    private function price(array $in, string $inputKey, string $paramKey): float
    {
        $typed = self::n($in, $inputKey, -1);
        if ($typed >= 0 && ($in[$inputKey] ?? '') !== '') {
            return $typed;
        }
        if (!empty($in['material_id'])) {
            $cost = (float) Database::instance()->fetchColumn('SELECT unit_cost FROM materials WHERE id = ? AND deleted_at IS NULL', [(int) $in['material_id']]);
            if ($cost > 0) {
                return $cost;
            }
            $this->warnings[] = 'La matière choisie n\'a pas encore de coût moyen (aucune entrée en stock) : paramètre utilisé.';
        }
        return $this->p($paramKey);
    }

    /** Temps machine : coût horaire complet de la machine choisie (ou paramètre de secours). */
    private function machineTime(array $in, float $hours, string $label, ?string $fallbackParam = null): void
    {
        if ($hours <= 0) {
            return;
        }
        $this->minutes += $hours * 60;
        $kwh = $this->p('general.electricity_kwh_price', false);
        $m = !empty($in['machine_id']) ? Database::instance()->fetch('SELECT * FROM machines WHERE id = ? AND deleted_at IS NULL', [(int) $in['machine_id']]) : null;
        if ($m) {
            $h = self::machineHourly($m, $kwh);
            if ($h['total'] <= 0) {
                $this->warnings[] = 'Coûts horaires de la machine « ' . $m['name'] . ' » non renseignés (fiche machine).';
            }
            $this->line('machine', $label . ' — ' . $m['name'], $hours * $h['hourly'], self::f($hours * 60, 0) . ' min × ' . self::f($h['hourly']) . ' DH/h');
            $this->line('machine', 'Électricité machine', $hours * $h['electricity'], self::f($h['electricity'], 3) . ' DH/h');
            $this->line('machine', 'Maintenance machine', $hours * $h['maintenance'], self::f($h['maintenance'], 3) . ' DH/h');
        } elseif ($fallbackParam) {
            $rate = $this->p($fallbackParam);
            $this->line('machine', $label, $hours * $rate, self::f($hours * 60, 0) . ' min × ' . self::f($rate) . ' DH/h');
        } else {
            $this->line('machine', $label . ' (aucune machine choisie)', 0, self::f($hours * 60, 0) . ' min');
        }
    }

    /* ------------------------------------------------------------------
       Postes communs : main d'œuvre, design, installation, transport, divers
       ------------------------------------------------------------------ */
    private function common(array $in, array $summary): void
    {
        $labor = self::n($in, 'labor_minutes');
        if ($labor > 0) {
            $rate = $this->p('general.labor_hourly_rate');
            $this->minutes += $labor;
            $this->line('labor', 'Main d\'œuvre', $labor / 60 * $rate, self::f($labor, 0) . ' min × ' . self::f($rate) . ' DH/h');
        }
        $designFee = self::n($in, 'design_fee');
        $designH = self::n($in, 'design_hours');
        if ($designFee > 0) {
            $this->line('design', 'Design (forfait)', $designFee);
        } elseif ($designH > 0) {
            $rate = $this->p('general.design_hourly_rate');
            $this->line('design', 'Design', $designH * $rate, self::f($designH) . ' h × ' . self::f($rate) . ' DH/h');
        }
        $instH = self::n($in, 'installation_hours');
        if ($instH > 0) {
            $rate = $this->p('general.installation_hourly_rate');
            $this->line('installation', 'Installation (temps)', $instH * $rate, self::f($instH) . ' h × ' . self::f($rate) . ' DH/h');
        }
        $km = self::n($in, 'transport_km');
        if ($km > 0) {
            $rate = $this->p('general.transport_km_cost');
            $this->line('transport', 'Transport', $km * $rate, self::f($km, 0) . ' km × ' . self::f($rate) . ' DH/km');
        }
        $extra = self::n($in, 'extra_cost');
        if ($extra > 0) {
            $label = trim((string) ($in['extra_label'] ?? '')) ?: 'Frais supplémentaires';
            $this->line('extra', mb_substr($label, 0, 80), $extra);
        }
    }

    private function waste(array $in, string $paramKey): float
    {
        if (isset($in['waste_percent']) && $in['waste_percent'] !== '') {
            return min(100, self::n($in, 'waste_percent'));
        }
        $w = $this->p($paramKey, false);
        return $w > 0 ? $w : $this->p('general.default_waste_percent', false);
    }

    /* ------------------------------------------------------------------
       Bâche
       ------------------------------------------------------------------ */
    private function calcBache(array $in): array
    {
        $w = self::n($in, 'width');
        $h = self::n($in, 'height');
        $q = max(1, (int) self::n($in, 'quantity', 1));
        if ($w <= 0 || $h <= 0) {
            throw new \DomainException('Indiquez la largeur et la hauteur (cm).');
        }
        $area = $w * $h / 10000 * $q;
        $waste = $this->waste($in, 'waste_percent');
        $price = $this->price($in, 'price_m2', 'banner_price_m2');
        $this->line('material', 'Bâche', $area * $price * (1 + $waste / 100), self::f($area, 3) . ' m² × ' . self::f($price) . ' DH/m²' . ($waste ? ' + ' . self::f($waste) . ' % gâche' : ''));
        $ink = $this->p('ink_cost_m2');
        $this->line('ink', 'Encre', $area * $ink, self::f($area, 3) . ' m² × ' . self::f($ink) . ' DH/m²');
        $speed = $this->p('print_speed_m2_h');
        if ($speed > 0) {
            $this->machineTime($in, $area / $speed, 'Impression');
        }
        $perimeter = 2 * ($w + $h) / 100; // ml par pièce
        if (self::on($in, 'hem')) {
            $hem = $this->p('hem_cost_ml');
            $this->line('finishing', 'Ourlets / soudure', $perimeter * $q * $hem, self::f($perimeter * $q) . ' ml × ' . self::f($hem) . ' DH/ml');
        }
        $eyelets = 0;
        if (self::on($in, 'eyelets')) {
            $eyelets = (int) self::n($in, 'eyelet_count');
            if ($eyelets <= 0) {
                $spacing = $this->p('eyelet_spacing_cm');
                $eyelets = $spacing > 0 ? max(4, (int) ceil(2 * ($w + $h) / $spacing)) : 4;
            }
            $unit = $this->p('eyelet_unit_cost');
            $this->line('finishing', 'Œillets', $eyelets * $q * $unit, $eyelets . ' par pièce × ' . $q . ' × ' . self::f($unit) . ' DH');
        }
        if (self::on($in, 'installation')) {
            $inst = $this->p('installation_cost_m2');
            $this->line('installation', 'Pose', $area * $inst, self::f($area, 3) . ' m² × ' . self::f($inst) . ' DH/m²');
        }
        return ['quantity' => $q, 'area' => round($area, 3), 'eyelets_per_piece' => $eyelets, 'text' => self::f($area, 3) . ' m² au total'];
    }

    /* ------------------------------------------------------------------
       Vinyle
       ------------------------------------------------------------------ */
    private function calcVinyle(array $in): array
    {
        $w = self::n($in, 'width');
        $h = self::n($in, 'height');
        $q = max(1, (int) self::n($in, 'quantity', 1));
        if ($w <= 0 || $h <= 0) {
            throw new \DomainException('Indiquez la largeur et la hauteur (cm).');
        }
        $area = $w * $h / 10000 * $q;
        $waste = $this->waste($in, 'waste_percent');
        $price = $this->price($in, 'price_m2', 'vinyl_price_m2');
        $this->line('material', 'Vinyle', $area * $price * (1 + $waste / 100), self::f($area, 3) . ' m² × ' . self::f($price) . ' DH/m²' . ($waste ? ' + ' . self::f($waste) . ' % gâche' : ''));
        if (self::on($in, 'printed')) {
            $ink = $this->p('ink_cost_m2');
            $this->line('ink', 'Encre', $area * $ink, self::f($area, 3) . ' m² × ' . self::f($ink) . ' DH/m²');
            $speed = $this->p('print_speed_m2_h');
            if ($speed > 0) {
                $this->machineTime($in, $area / $speed, 'Impression');
            }
        }
        if (self::on($in, 'lamination')) {
            $lam = $this->p('lamination_price_m2');
            $this->line('finishing', 'Lamination', $area * $lam * (1 + $waste / 100), self::f($area, 3) . ' m² × ' . self::f($lam) . ' DH/m²');
        }
        if (self::on($in, 'cutting')) {
            $cut = $this->p('cutting_cost_m2');
            $this->line('finishing', 'Découpe plotter', $area * $cut, self::f($area, 3) . ' m² × ' . self::f($cut) . ' DH/m²');
            $weed = $this->p('weeding_cost_m2');
            $this->line('finishing', 'Échenillage', $area * $weed, self::f($area, 3) . ' m² × ' . self::f($weed) . ' DH/m²');
        }
        if (self::on($in, 'installation')) {
            $inst = $this->p('installation_cost_m2');
            $this->line('installation', 'Pose', $area * $inst, self::f($area, 3) . ' m² × ' . self::f($inst) . ' DH/m²');
        }
        return ['quantity' => $q, 'area' => round($area, 3), 'text' => self::f($area, 3) . ' m² au total'];
    }

    /* ------------------------------------------------------------------
       DTF
       ------------------------------------------------------------------ */
    private function calcDtf(array $in): array
    {
        $length = self::n($in, 'length_m');
        $q = max(1, (int) self::n($in, 'quantity', 1));
        if ($length <= 0) {
            throw new \DomainException('Indiquez la longueur de film imprimée (m).');
        }
        $waste = $this->waste($in, 'waste_percent');
        $film = $this->price($in, 'film_price_ml', 'film_price_ml');
        $width = $this->p('film_width_cm', false);
        $this->line('material', 'Film DTF', $length * $film * (1 + $waste / 100), self::f($length) . ' ml' . ($width ? ' (laize ' . self::f($width, 0) . ' cm)' : '') . ' × ' . self::f($film) . ' DH/ml' . ($waste ? ' + ' . self::f($waste) . ' % gâche' : ''));
        $ink = $this->p('ink_cost_ml');
        $this->line('ink', 'Encre DTF', $length * $ink, self::f($length) . ' ml × ' . self::f($ink) . ' DH/ml');
        $powder = $this->p('powder_cost_ml');
        $this->line('material', 'Poudre DTF', $length * $powder, self::f($length) . ' ml × ' . self::f($powder) . ' DH/ml');
        $speed = $this->p('print_speed_ml_h');
        if ($speed > 0) {
            $this->machineTime($in, $length / $speed, 'Impression DTF');
        }
        $pressS = $this->p('press_seconds_unit');
        if ($pressS > 0) {
            $hours = $q * $pressS / 3600;
            $this->minutes += $hours * 60;
            $kw = $this->p('press_power_kw', false);
            $kwh = $this->p('general.electricity_kwh_price', false);
            $labor = $this->p('general.labor_hourly_rate');
            $this->line('labor', 'Pressage (main d\'œuvre)', $hours * $labor, $q . ' × ' . self::f($pressS, 0) . ' s');
            $this->line('machine', 'Électricité presse', $hours * $kw * $kwh, self::f($kw, 2) . ' kW × ' . self::f($kwh, 3) . ' DH/kWh');
        }
        $garment = self::n($in, 'garment_cost');
        if ($garment > 0) {
            $this->line('material', 'Textiles', $q * $garment, $q . ' × ' . self::f($garment) . ' DH');
        }
        return ['quantity' => $q, 'length' => $length, 'text' => self::f($length) . ' ml de film pour ' . $q . ' pièce(s)'];
    }

    /* ------------------------------------------------------------------
       Sublimation
       ------------------------------------------------------------------ */
    private function calcSublimation(array $in): array
    {
        $q = max(1, (int) self::n($in, 'quantity', 1));
        $sheets = max(0.0, self::n($in, 'sheets_per_unit', 1));
        $waste = $this->waste($in, 'waste_percent');
        $blank = self::n($in, 'blank_cost');
        if ($blank <= 0 && !empty($in['material_id'])) {
            $blank = (float) Database::instance()->fetchColumn('SELECT unit_cost FROM materials WHERE id = ? AND deleted_at IS NULL', [(int) $in['material_id']]);
        }
        if ($blank > 0) {
            $this->line('material', 'Supports vierges', $q * $blank * (1 + $waste / 100), $q . ' × ' . self::f($blank) . ' DH' . ($waste ? ' + ' . self::f($waste) . ' % casse' : ''));
        } else {
            $this->warnings[] = 'Coût du support vierge non indiqué (mug, t-shirt…).';
        }
        $paper = $this->p('paper_cost_sheet');
        $ink = $this->p('ink_cost_sheet');
        $n = $q * $sheets * (1 + $waste / 100);
        $this->line('material', 'Papier sublimation', $n * $paper, self::f($n, 1) . ' feuille(s) × ' . self::f($paper) . ' DH');
        $this->line('ink', 'Encre sublimation', $n * $ink, self::f($n, 1) . ' feuille(s) × ' . self::f($ink) . ' DH');
        $pressMin = self::n($in, 'press_minutes', $this->p('press_minutes_unit'));
        $kw = $this->p('press_power_kw', false);
        $kwh = $this->p('general.electricity_kwh_price', false);
        if ($pressMin > 0) {
            $this->minutes += $q * $pressMin;
            $this->line('machine', 'Électricité presse', $q * $pressMin / 60 * $kw * $kwh, $q . ' × ' . self::f($pressMin) . ' min × ' . self::f($kw, 2) . ' kW');
        }
        $laborMin = $this->p('labor_minutes_unit', false);
        if ($laborMin > 0) {
            $rate = $this->p('general.labor_hourly_rate');
            $this->minutes += $q * $laborMin;
            $this->line('labor', 'Main d\'œuvre (préparation, pressage)', $q * $laborMin / 60 * $rate, $q . ' × ' . self::f($laborMin) . ' min');
        }
        return ['quantity' => $q, 'press_minutes' => round($q * $pressMin, 1), 'text' => $q . ' pièce(s) · ' . self::f($q * $pressMin, 0) . ' min de presse'];
    }

    /* ------------------------------------------------------------------
       Laser CO2
       ------------------------------------------------------------------ */
    private function calcLaser(array $in): array
    {
        $q = max(1, (int) self::n($in, 'quantity', 1));
        $waste = $this->waste($in, 'waste_percent');
        $matQty = self::n($in, 'material_qty');
        $matPrice = self::n($in, 'material_price');
        if (!empty($in['material_id']) && ($in['material_price'] ?? '') === '') {
            $matPrice = (float) Database::instance()->fetchColumn('SELECT unit_cost FROM materials WHERE id = ?', [(int) $in['material_id']]);
        }
        if ($matQty > 0) {
            $this->line('material', 'Matière (MDF, acrylique…)', $matQty * $matPrice * (1 + $waste / 100), self::f($matQty, 3) . ' × ' . self::f($matPrice) . ' DH' . ($waste ? ' + ' . self::f($waste) . ' % gâche' : ''));
        }
        $cut = self::n($in, 'cut_minutes');
        $engrave = self::n($in, 'engrave_minutes');
        $setup = self::n($in, 'setup_minutes', $this->p('setup_minutes', false));
        $total = $q * ($cut + $engrave) + $setup;
        if ($total <= 0) {
            throw new \DomainException('Indiquez le temps de découpe et/ou de gravure par pièce (minutes).');
        }
        $this->machineTime($in, $total / 60, 'Temps laser (découpe ' . self::f($cut) . ' + gravure ' . self::f($engrave) . ' min/pièce, préparation ' . self::f($setup) . ' min)', 'machine_hourly_cost');
        if (empty($in['machine_id'])) {
            $kw = $this->p('power_kw', false);
            $kwh = $this->p('general.electricity_kwh_price', false);
            $this->line('machine', 'Électricité laser', $total / 60 * $kw * $kwh, self::f($kw, 2) . ' kW');
        }
        return ['quantity' => $q, 'machine_minutes' => round($total, 1), 'text' => self::f($total, 0) . ' min de laser pour ' . $q . ' pièce(s)'];
    }

    /* ------------------------------------------------------------------
       Konica Minolta (impression numérique)
       ------------------------------------------------------------------ */
    private function calcKonica(array $in): array
    {
        $pages = max(1, (int) self::n($in, 'pages', 1));
        $copies = max(1, (int) self::n($in, 'copies', 1));
        $format = ($in['format'] ?? 'A4') === 'A3' ? 'A3' : 'A4';
        $color = ($in['color'] ?? 'color') === 'bw' ? 'bw' : 'color';
        $duplex = self::on($in, 'duplex');
        $waste = $this->waste($in, 'waste_percent');
        $printed = $pages * $copies;
        $sheets = ($duplex ? (int) ceil($pages / 2) : $pages) * $copies;
        $factor = $format === 'A3' ? 2 : 1; // un A3 compte pour deux clics A4
        $paperParam = $format === 'A3' ? 'paper_a3_sheet' : 'paper_a4_sheet';
        $paper = ($in['paper_price'] ?? '') !== '' ? self::n($in, 'paper_price') : $this->price($in, 'paper_price', $paperParam);
        $sheetsW = $sheets * (1 + $waste / 100);
        $this->line('material', 'Papier ' . $format, $sheetsW * $paper, self::f($sheetsW, 1) . ' feuille(s) × ' . self::f($paper, 3) . ' DH');
        $click = $this->p($color === 'color' ? 'click_cost_color' : 'click_cost_bw');
        $toner = $this->p($color === 'color' ? 'toner_cost_color' : 'toner_cost_bw', false);
        $label = $color === 'color' ? 'couleur' : 'noir et blanc';
        $this->line('machine', 'Clics ' . $label, $printed * $factor * $click, $printed . ' page(s)' . ($factor > 1 ? ' × 2 (A3)' : '') . ' × ' . self::f($click, 3) . ' DH');
        $this->line('ink', 'Toner ' . $label, $printed * $factor * $toner, self::f($toner, 3) . ' DH/page');
        if (self::on($in, 'lamination')) {
            $lam = $this->p('lamination_sheet');
            $this->line('finishing', 'Plastification', $sheets * $lam, $sheets . ' feuille(s) × ' . self::f($lam) . ' DH');
        }
        if (self::on($in, 'binding')) {
            $b = $this->p('binding_unit');
            $this->line('finishing', 'Reliure', $copies * $b, $copies . ' × ' . self::f($b) . ' DH');
        }
        if (self::on($in, 'finishing')) {
            $fi = $this->p('finishing_unit');
            $this->line('finishing', 'Finition (coupe, pliage)', $copies * $fi, $copies . ' × ' . self::f($fi) . ' DH');
        }
        return ['quantity' => $copies, 'pages' => $printed, 'sheets' => $sheets,
            'text' => $copies . ' exemplaire(s) · ' . $printed . ' page(s) ' . $format . ' ' . $label . ' · ' . $sheets . ' feuille(s)'];
    }
}
