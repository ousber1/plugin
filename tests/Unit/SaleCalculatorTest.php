<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SaleCalculator;
use Tests\TestCase;

/** Calcul des montants (même algorithme pour le POS, les devis et les factures). */
final class SaleCalculatorTest extends TestCase
{
    private static function line(float $qty, float $price, float $rate = 20, float $disc = 0): array
    {
        return ['quantity' => $qty, 'unit_price' => $price, 'discount_percent' => $disc, 'tax_rate' => $rate];
    }

    public function testSimpleTotals(): void
    {
        $r = SaleCalculator::compute([self::line(2, 100), self::line(1, 50, 10)]);
        $this->assertMoney(250, $r['subtotal']);
        $this->assertMoney(0, $r['discount_total']);
        $this->assertMoney(45, $r['tax_total'], 'TVA 40 + 5');
        $this->assertMoney(295, $r['total']);
    }

    public function testLineDiscount(): void
    {
        $r = SaleCalculator::compute([self::line(3, 33.33, 20, 10)]);
        $this->assertMoney(89.99, $r['subtotal'], '3 × 33,33 × 0,9 arrondi au centime');
        $this->assertMoney(round(89.99 * 1.2, 2), $r['total']);
    }

    public function testGlobalPercentDiscountIsProrated(): void
    {
        $r = SaleCalculator::compute([self::line(1, 100, 20), self::line(1, 300, 10)], 'percent', 10);
        $this->assertMoney(40, $r['discount_total']);
        $this->assertMoney(360, $r['net_total']);
        // TVA sur le HT après remise : 90 × 20 % + 270 × 10 %
        $this->assertMoney(18 + 27, $r['tax_total']);
        $this->assertMoney(405, $r['total']);
    }

    public function testGlobalAmountDiscountRoundingRemainderIsKept(): void
    {
        $r = SaleCalculator::compute([self::line(1, 10), self::line(1, 10), self::line(1, 10)], 'amount', 10);
        $this->assertMoney(10, $r['discount_total']);
        $sum = array_sum(array_column($r['lines'], 'global_discount'));
        $this->assertMoney(10, $sum, 'La remise répartie doit être exactement égale à la remise globale');
        $this->assertMoney(20, $r['net_total']);
    }

    public function testDiscountNeverExceedsSubtotal(): void
    {
        $r = SaleCalculator::compute([self::line(1, 50)], 'amount', 80);
        $this->assertMoney(50, $r['discount_total']);
        $this->assertMoney(0, $r['total']);
        $r = SaleCalculator::compute([self::line(1, 50)], 'percent', 150);
        $this->assertMoney(50, $r['discount_total'], 'Pourcentage plafonné à 100');
    }

    public function testNegativeLineIsNotDiscounted(): void
    {
        // Facture de solde : ligne négative de déduction d'acompte
        $r = SaleCalculator::compute([self::line(1, 1000), self::line(1, -300)], 'percent', 10);
        $this->assertMoney(700, $r['subtotal']);
        $this->assertMoney(100, $r['discount_total'], 'La remise porte sur les lignes positives uniquement');
        $this->assertMoney(600, $r['net_total']);
    }

    public function testTaxBreakdownByRate(): void
    {
        $r = SaleCalculator::compute([self::line(1, 100, 20), self::line(1, 100, 20), self::line(1, 100, 0)]);
        $this->assertMoney(40, $r['tax_total']);
        $this->assertTrue(count($r['tax_breakdown']) >= 1, 'Ventilation de TVA présente');
    }
}
