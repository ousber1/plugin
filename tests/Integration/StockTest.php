<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Settings;
use App\Services\StockService;
use Tests\Fixtures;
use Tests\TestCase;

/** Mouvements de stock, coût moyen pondéré, stock négatif, alertes. */
final class StockTest extends TestCase
{
    public function testEntryAndExitUpdateLevelsAndJournal(): void
    {
        $p = Fixtures::product(['stock' => 0]);
        StockService::move('product', $p, 10, 'purchase', 40);
        StockService::move('product', $p, -3, 'sale');
        $this->assertSame(7.0, Fixtures::stock('product', $p));
        $last = $this->db()->fetch('SELECT * FROM stock_movements WHERE product_id = ? ORDER BY id DESC LIMIT 1', [$p]);
        $this->assertSame(7.0, (float) $last['balance_after'], 'Solde après mouvement');
        $this->assertSame(Fixtures::userId('admin'), (int) $last['user_id'], 'Utilisateur tracé');
    }

    public function testWeightedAverageCost(): void
    {
        $m = Fixtures::material(['stock' => 0, 'unit_cost' => 0]);
        StockService::move('material', $m, 100, 'purchase', 10);
        StockService::move('material', $m, 50, 'purchase', 16);
        $cost = (float) $this->db()->fetchColumn('SELECT unit_cost FROM materials WHERE id = ?', [$m]);
        $this->assertMoney(12, $cost, '(100 × 10 + 50 × 16) / 150');
        $this->assertMoney(16, $this->db()->fetchColumn('SELECT last_purchase_cost FROM materials WHERE id = ?', [$m]));
    }

    public function testNegativeStockRefused(): void
    {
        $p = Fixtures::product(['stock' => 2]);
        $this->assertThrows(fn() => StockService::move('product', $p, -5, 'sale'), \DomainException::class, 'Stock insuffisant');
        $this->assertSame(2.0, Fixtures::stock('product', $p), 'Stock inchangé après refus');
        Settings::set('allow_negative_stock', true, 'pos', 'bool');
        StockService::move('product', $p, -5, 'sale');
        $this->assertSame(-3.0, Fixtures::stock('product', $p), 'Autorisé par paramètre');
        Settings::set('allow_negative_stock', false, 'pos', 'bool');
    }

    public function testDirectionAndUntrackedProductChecks(): void
    {
        $p = Fixtures::product();
        $this->assertThrows(fn() => StockService::move('product', $p, 5, 'sale'), \DomainException::class, 'sens');
        $this->assertThrows(fn() => StockService::move('product', $p, 0, 'adjustment'), \DomainException::class);
        $service = Fixtures::product(['track_stock' => 0, 'product_type' => 'service']);
        $this->assertThrows(fn() => StockService::move('product', $service, 1, 'adjustment'), \DomainException::class, 'pas suivi');
    }

    public function testLowStockNotification(): void
    {
        $p = Fixtures::product(['stock' => 10, 'min_stock' => 5]);
        StockService::move('product', $p, -6, 'sale');
        $n = $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'low_stock' AND entity_type = 'product' AND entity_id = ?", [$p]);
        $this->assertSame(1, (int) $n);
    }
}
