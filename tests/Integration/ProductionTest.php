<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\TestCase;

/** Ordres de production : numérotation, statuts, déduction des matières (une seule fois), droits. */
final class ProductionTest extends TestCase
{
    private function order(int $productId, float $qty = 10): int
    {
        return ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'Flyers A5', 'priority' => 'high',
            'deadline' => date('Y-m-d', strtotime('+3 days')) . ' 17:00'], [['product_id' => $productId, 'quantity' => $qty]]);
    }

    public function testCreateAndMaterialsDeductedOnce(): void
    {
        $paper = Fixtures::material(['stock' => 100]);
        $flyer = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $this->db()->insert('product_materials', ['product_id' => $flyer, 'material_id' => $paper, 'quantity' => 0.5, 'waste_percent' => 10]);
        $id = $this->order($flyer, 20);
        $o = $this->db()->fetch('SELECT * FROM production_orders WHERE id = ?', [$id]);
        $this->assertMatches('/^BP-\d{4}-\d+$/', (string) $o['number']);
        $this->assertSame('high', $o['priority']);

        ProductionService::setStatus($id, 'production');
        $this->assertNotNull($this->db()->fetchColumn('SELECT started_at FROM production_orders WHERE id = ?', [$id]), 'Début enregistré');
        $this->assertSame(100.0, Fixtures::stock('material', $paper), 'Rien n\'est déduit avant la fin');

        ProductionService::setStatus($id, 'ready');
        $this->assertSame(89.0, Fixtures::stock('material', $paper), '20 × 0,5 × 1,10 = 11 feuilles déduites');
        ProductionService::setStatus($id, 'delivery');
        ProductionService::setStatus($id, 'completed');
        $this->assertSame(89.0, Fixtures::stock('material', $paper), 'Pas de double déduction');
        $this->assertNotNull($this->db()->fetchColumn('SELECT completed_at FROM production_orders WHERE id = ?', [$id]));
        $this->assertTrue((int) $this->db()->fetchColumn('SELECT COUNT(*) FROM production_status_history WHERE production_order_id = ?', [$id]) >= 4, 'Historique');
    }

    public function testValidation(): void
    {
        $p = Fixtures::product();
        $this->assertThrows(fn() => ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => ''], [['product_id' => $p]]), \DomainException::class, 'intitulé');
        $this->assertThrows(fn() => ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'X'], []), \DomainException::class, 'ligne');
        $this->assertThrows(fn() => ProductionService::setStatus($this->order($p), 'inconnu'), \DomainException::class, 'Statut');
    }

    public function testOnlyManagerCanReopenCompletedOrder(): void
    {
        $id = $this->order(Fixtures::product(['track_stock' => 0, 'stock' => 0]));
        ProductionService::setStatus($id, 'completed');
        Fixtures::actingAs('designer');
        $this->assertThrows(fn() => ProductionService::setStatus($id, 'production'), \DomainException::class, 'responsable');
        Fixtures::actingAs('production');
        ProductionService::setStatus($id, 'production');
        $this->assertSame('production', $this->db()->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$id]));
    }
}
