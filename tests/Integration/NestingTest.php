<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Services\NestingService;
use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Auto nesting : création, contrôle serveur de la disposition (chevauchement, zone, rotation, quantités),
 * statistiques et coûts, production (stock, coût de l'ordre de production, historique) et annulation.
 */
final class NestingTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
    }

    /** Projet DTF avec un gabarit 10 × 10 cm en $qty exemplaires. */
    private function project(string $type = 'dtf', int $qty = 2, array $in = []): array
    {
        $id = NestingService::create($type, $in);
        $item = NestingService::addPlaceholder($id, ['name' => 'Logo', 'width_cm' => 10, 'height_cm' => 10, 'quantity' => $qty]);
        return [$id, (int) $item['id']];
    }

    private function save(int $id, int $itemId, array $placements, array $project = [], array $item = []): array
    {
        $p = NestingService::find($id);
        return NestingService::save($id, ['version' => (int) $p['version'], 'project' => $project,
            'items' => [$item + ['id' => $itemId, 'name' => 'Logo', 'width_cm' => 10, 'height_cm' => 10, 'quantity' => count($placements) ?: 1,
                'allow_rotation' => 1, 'shape' => 'rect', 'sort_order' => 1, 'placements' => $placements]]]);
    }

    public function testCreateDefaultsPerRollType(): void
    {
        [$dtf] = $this->project('dtf');
        $p = NestingService::find($dtf);
        $this->assertMatches('/^NST-\d{4}-\d+$/', (string) $p['number']);
        $this->assertSame(30.0, (float) $p['roll_width_cm'], 'DTF : rouleau de 30 cm');
        $this->assertSame('none', $p['cut_mode']);
        [$st] = $this->project('sticker');
        $s = NestingService::find($st);
        $this->assertSame(100.0, (float) $s['roll_width_cm'], 'Vinyle : 100 cm par défaut');
        $this->assertSame('kiss', $s['cut_mode']);
        $this->assertThrows(fn() => NestingService::create('offset'), \DomainException::class, 'Type');
    }

    public function testServerRefusesInvalidLayouts(): void
    {
        [$id, $item] = $this->project('dtf', 2);
        // Zone utile DTF : x de 0,5 à 29,5 cm (marges 0,5), espacement 0,3 cm.
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 0], ['x' => 5, 'y' => 1, 'r' => 0]]), \DomainException::class, 'chevauchent');
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 25, 'y' => 1, 'r' => 0]]), \DomainException::class, 'zone imprimable');
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 0], ['x' => 10.6, 'y' => 1, 'r' => 0], ['x' => 0.5, 'y' => 12, 'r' => 0]], [], ['quantity' => 2]),
            \DomainException::class, 'plus d\'exemplaires');
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 90]], [], ['allow_rotation' => 0]), \DomainException::class, 'rotation');
        // DTF : la largeur du rouleau est celle du support, impossible de l'élargir pour faire tenir une disposition.
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 25, 'y' => 1, 'r' => 0]], ['roll_width_cm' => 60]), \DomainException::class, 'zone imprimable');
        $this->assertSame('draft', NestingService::find($id)['status'], 'Rien n\'est enregistré');
    }

    public function testStatsAndCostsMatchHandCalculation(): void
    {
        [$id, $item] = $this->project('dtf', 2);
        $r = $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 0], ['x' => 10.8, 'y' => 1, 'r' => 0]],
            ['cost_per_m' => 20, 'ink_cost_per_m2' => 40, 'print_cost_per_m' => 5, 'extra_cost' => 3, 'sale_price_per_m' => 100, 'sale_price' => null]);
        $s = $r['stats'];
        $this->assertSame(2, $s['placed_copies']);
        $this->assertSame(12.0, (float) $s['used_length_cm'], '1 (marge) + 10 + 1 (marge de fin) = 12 cm');
        $this->assertSame(0.036, (float) $s['material_area_m2'], '30 × 12 cm');
        $this->assertSame(0.02, (float) $s['printed_area_m2'], '2 × 10 × 10 cm');
        // 0,12 m × 20 + 0,02 m² × 40 + 0,12 m × 5 + 3 = 2,40 + 0,80 + 0,60 + 3 = 6,80
        $this->assertMoney(6.80, $s['total_cost']);
        $this->assertMoney(3.40, $s['cost_per_copy']);
        $this->assertMoney(12.00, $s['total_price'], '0,12 m × 100 DH');
        $this->assertSame(55.56, (float) $s['utilization']);
        $p = NestingService::find($id);
        $this->assertSame('ready', $p['status'], 'Tout est placé : prêt à imprimer');
        $this->assertSame(2, (int) $p['version'] - 1, 'Version incrémentée à chaque enregistrement');
        // Prix imposé
        $this->assertMoney(25.00, $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 0], ['x' => 10.8, 'y' => 1, 'r' => 0]], ['sale_price' => 25])['stats']['total_price']);
    }

    public function testOptimisticLockRefusesStaleSave(): void
    {
        [$id, $item] = $this->project('dtf', 1);
        $v = (int) NestingService::find($id)['version'];
        $this->save($id, $item, [['x' => 0.5, 'y' => 1, 'r' => 0]]);
        $this->assertThrows(fn() => NestingService::save($id, ['version' => $v, 'items' => []]), \DomainException::class, 'modifié entre-temps');
    }

    public function testStickerPaddingUsesBleedAndCutOffset(): void
    {
        [$id, $item] = $this->project('sticker', 2);
        // Pad = max(fond perdu 0,2 ; décalage 0,3) = 0,3 → encombrement 10,6 cm : à x = 11,4 les traits de découpe se chevauchent
        // (ils ne se chevaucheraient pas sans le pad : 1 + 10,4 = 11,4). L'espacement reste une consigne de l'éditeur, signalée mais non bloquante.
        $project = ['bleed_cm' => 0.2, 'cut_offset_cm' => 0.3, 'cut_mode' => 'kiss'];
        $this->assertThrows(fn() => $this->save($id, $item, [['x' => 1, 'y' => 1, 'r' => 0], ['x' => 11.4, 'y' => 1, 'r' => 0]], $project), \DomainException::class, 'chevauchent');
        $s = $this->save($id, $item, [['x' => 1, 'y' => 1, 'r' => 0], ['x' => 12.1, 'y' => 1, 'r' => 0]], $project)['stats'];
        $this->assertSame(12.6, (float) $s['used_length_cm'], '1 + 10,6 + 1');
        $this->assertSame(0.0216, (float) $s['printed_area_m2'], 'Surface imprimée avec fond perdu : 2 × 10,4² = 216,32 cm²');
    }

    public function testProductionDeductsStockAndChargesTheOrder(): void
    {
        $film = Fixtures::material(['unit_id' => Fixtures::unitId('m'), 'unit_cost' => 15, 'stock' => 50, 'material_type' => 'dtf_film']);
        $nm = NestingService::saveMaterial(null, ['type' => 'dtf', 'name' => 'Film test', 'roll_width_cm' => 30, 'material_id' => $film,
            'cost_per_m' => 15, 'ink_cost_per_m2' => 0, 'print_cost_per_m' => 0, 'sale_price_per_m' => 80]);
        $flyer = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $order = ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'T-shirts DTF'], [['product_id' => $flyer, 'quantity' => 1]]);
        [$id, $item] = $this->project('dtf', 4, ['nesting_material_id' => $nm, 'production_order_id' => $order]);
        $pl = [];
        for ($i = 0; $i < 4; $i++) {
            $pl[] = ['x' => 0.5 + ($i % 2) * 10.3, 'y' => 1 + intdiv($i, 2) * 10.3, 'r' => 0];
        }
        $this->save($id, $item, $pl);
        $len = (float) NestingService::find($id)['used_length_cm'];
        $this->assertSame(22.3, $len, '1 + 10 + 0,3 + 10 + 1');

        $log = NestingService::produce($id, null, 'Matin');
        $this->assertSame(round(50 - 0.223, 3), Fixtures::stock('material', $film), '0,223 m de film déduits');
        $row = Database::instance()->fetch('SELECT * FROM nesting_production_logs WHERE id = ?', [$log]);
        $this->assertSame(4, (int) $row['copies']);
        $this->assertSame($order, (int) $row['production_order_id'], 'Ordre de production du projet');
        $this->assertNotNull($row['material_consumption_id']);
        $this->assertMoney(3.35, Database::instance()->fetchColumn('SELECT actual_cost FROM production_orders WHERE id = ?', [$order]), '0,223 × 15 DH');
        $this->assertSame('produced', NestingService::find($id)['status']);
        $this->assertThrows(fn() => NestingService::produce($id, null, null), \DomainException::class, 'réimpression');

        NestingService::cancelProduction($id, $log, 'Erreur de film');
        $this->assertSame(50.0, Fixtures::stock('material', $film), 'Film remis en stock');
        $this->assertMoney(0, Database::instance()->fetchColumn('SELECT actual_cost FROM production_orders WHERE id = ?', [$order]));
        $this->assertSame('ready', NestingService::find($id)['status']);
        $this->assertThrows(fn() => NestingService::cancelProduction($id, $log, 'Encore'), \DomainException::class);
    }

    public function testStockQuantityFollowsTheMaterialUnit(): void
    {
        $this->assertSame(1.5, NestingService::stockQuantity(['unit_code' => 'm', 'name' => 'x', 'length_m' => 0], 150, 30));
        $this->assertSame(0.45, NestingService::stockQuantity(['unit_code' => 'm2', 'name' => 'x', 'length_m' => 0], 150, 30));
        $this->assertSame(0.03, NestingService::stockQuantity(['unit_code' => 'rouleau', 'name' => 'x', 'length_m' => 50], 150, 30));
        $this->assertThrows(fn() => NestingService::stockQuantity(['unit_code' => 'rouleau', 'name' => 'x', 'length_m' => 0], 150, 30), \DomainException::class, 'longueur');
        $this->assertThrows(fn() => NestingService::stockQuantity(['unit_code' => 'feuille', 'name' => 'x', 'length_m' => 0], 150, 30), \DomainException::class);
    }

    public function testNestingEngineJavascriptSuite(): void
    {
        $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->skip('Node.js absent : tests du moteur JavaScript ignorés.');
        }
        $out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg(BASE_PATH . '/tests/js/nesting-engine.test.js') . ' 2>&1');
        $line = json_decode(trim((string) strrchr("\n" . trim($out), "\n")), true);
        $this->assertTrue(is_array($line), 'Sortie du moteur : ' . substr($out, -400));
        $this->assertSame(0, (int) $line['failed'], 'Échecs : ' . json_encode($line['failures'] ?? [], JSON_UNESCAPED_UNICODE));
        $this->assertTrue((int) $line['passed'] >= 50, 'Assertions du moteur exécutées');
    }

    public function testResetOfProductionClearsProjectsButKeepsMaterials(): void
    {
        $this->project('sticker', 1);
        $materials = (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM nesting_materials');
        \App\Services\ResetService::run(['production'], true);
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM nesting_projects'));
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM nesting_items'));
        $this->assertSame($materials, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM nesting_materials'), 'Supports conservés');
        [$id2] = $this->project('dtf', 1);
        $this->assertMatches('/^NST-\d{4}-0*1$/', (string) NestingService::find($id2)['number'], 'Numérotation repartie de 1');
    }
}
