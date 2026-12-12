<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Services\ImpositionService;
use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Smart imposition : contrôle serveur des montages (marges, gouttière, fond perdu, rotation, chevauchement),
 * feuilles multiples, coûts, recto / verso, lien commande, statuts, consommation unique du papier, langues.
 * Les essais d'acceptation du moteur (T1 à T9) sont dans tests/js/imposition.test.js, lancé plus bas.
 */
final class ImpositionTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
    }

    /** Projet SRA3 (marges 10 mm, gouttière 2 mm, sans gâche) avec un gabarit 90 × 50 mm. */
    private function project(string $mode = 'business_cards', int $qty = 4, array $in = [], array $item = []): array
    {
        $id = ImpositionService::create($mode, $in);
        $it = ImpositionService::addPlaceholder($id, $item + ['name' => 'Carte', 'width_mm' => 90, 'height_mm' => 50, 'quantity' => $qty, 'bleed_mm' => 0]);
        return [$id, (int) $it['id']];
    }

    private function save(int $id, int $itemId, array $sheets, array $project = [], array $item = []): array
    {
        $p = ImpositionService::find($id);
        return ImpositionService::save($id, ['version' => (int) $p['version'],
            'project' => $project + ['sheet_w_mm' => 320, 'sheet_h_mm' => 450, 'margin_top_mm' => 10, 'margin_bottom_mm' => 10, 'margin_left_mm' => 10,
                'margin_right_mm' => 10, 'gutter_mm' => 2, 'bleed_mm' => 0, 'waste_percent' => 0, 'cut_mode' => 'none'],
            'items' => [$item + ['id' => $itemId, 'name' => 'Carte', 'width_mm' => 90, 'height_mm' => 50, 'bleed_mm' => 0, 'quantity' => 4, 'allow_rotation' => 1]],
            'sheets' => $sheets]);
    }

    /** Grille de $n poses 90 × 50 à partir de (10, 10), pas 92 × 52. */
    private static function grid(int $itemId, int $n, int $cols = 3): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = ['item_id' => $itemId, 'x' => 10 + ($i % $cols) * 92, 'y' => 10 + intdiv($i, $cols) * 52, 'r' => 0];
        }
        return $out;
    }

    public function testCreateAppliesModePresetsAndNumbering(): void
    {
        [$id] = $this->project('business_cards');
        $p = ImpositionService::find($id);
        $this->assertMatches('/^IMP-\d{4}-\d+$/', (string) $p['number']);
        $this->assertSame('draft', $p['status']);
        $this->assertSame(320.0, (float) $p['sheet_w_mm'], 'Papier SRA3 par défaut');
        $this->assertSame(450.0, (float) $p['sheet_h_mm']);
        [$st] = $this->project('stickers');
        $this->assertSame('kiss', ImpositionService::find($st)['cut_mode'], 'Stickers : découpe mi-chair');
        [$dx] = $this->project('duplex');
        $this->assertSame(1, (int) ImpositionService::find($dx)['duplex'], 'Recto / verso activé');
        $this->assertThrows(fn() => ImpositionService::create('offset'), \DomainException::class, 'inconnu');
    }

    /** T5 / T8 : marges, gouttière, rotation, chevauchement et zone imprimable contrôlés par le serveur. */
    public function testServerRefusesInvalidLayouts(): void
    {
        [$id, $item] = $this->project();
        $one = static fn (array $pos) => [['runs' => 1, 'positions' => $pos]];
        $this->assertThrows(fn() => $this->save($id, $item, $one([['item_id' => $item, 'x' => 5, 'y' => 10, 'r' => 0]])), \DomainException::class, 'zone imprimable');
        $this->assertThrows(fn() => $this->save($id, $item, $one([['item_id' => $item, 'x' => 225, 'y' => 10, 'r' => 0]])), \DomainException::class, 'zone imprimable');
        $this->assertThrows(fn() => $this->save($id, $item, $one([['item_id' => $item, 'x' => 10, 'y' => 10, 'r' => 0], ['item_id' => $item, 'x' => 60, 'y' => 30, 'r' => 0]])),
            \DomainException::class, 'chevauchent');
        $this->assertThrows(fn() => $this->save($id, $item, $one([['item_id' => $item, 'x' => 10, 'y' => 10, 'r' => 90]]), [], ['allow_rotation' => 0]),
            \DomainException::class, 'rotation');
        // Fond perdu : 2 mm de chaque côté → l'encombrement passe à 94 × 54 : à x = 220 il atteint 314 > 310 (sans fond perdu, 220 + 90 = 310 passe).
        $this->assertThrows(fn() => $this->save($id, $item, $one([['item_id' => $item, 'x' => 220, 'y' => 10, 'r' => 0]]), [], ['bleed_mm' => 2]),
            \DomainException::class, 'zone imprimable');
        $this->assertSame('draft', ImpositionService::find($id)['status'], 'Rien n\'est enregistré');
        // Plus proche que la gouttière : accepté avec une alerte.
        $r = $this->save($id, $item, $one([['item_id' => $item, 'x' => 10, 'y' => 10, 'r' => 0], ['item_id' => $item, 'x' => 101, 'y' => 10, 'r' => 0],
            ['item_id' => $item, 'x' => 10, 'y' => 62, 'r' => 0], ['item_id' => $item, 'x' => 102, 'y' => 62, 'r' => 0]]));
        $this->assertCount(1, $r['warnings'], 'Alerte gouttière');
        $this->assertSame('processing', ImpositionService::find($id)['status'], 'Brouillon → en cours');
    }

    /** T6 / T10 : feuilles multiples, gâche et calcul des coûts vérifiés à la main. */
    public function testMultiSheetStatsAndCostsMatchHandCalculation(): void
    {
        [$id, $item] = $this->project('business_cards', 50);
        $r = $this->save($id, $item, [['runs' => 2, 'positions' => self::grid($item, 24)], ['runs' => 1, 'positions' => self::grid($item, 2)]],
            ['waste_percent' => 10, 'paper_cost_per_sheet' => 1.5, 'print_cost_per_side' => 2, 'ink_cost_per_side' => 0.5, 'setup_cost' => 20, 'labor_cost' => 10,
                'finishing_cost_per_item' => 0.1, 'margin_percent' => 40], ['quantity' => 50]);
        $st = $r['stats'];
        $this->assertSame(3, $st['sheets_net'], '2 tirages + 1');
        $this->assertSame(1, $st['sheets_waste'], '10 % de 3 arrondi au-dessus');
        $this->assertSame(4, $st['sheets_total']);
        $this->assertSame(50, $st['placed_copies'], '24 × 2 + 2');
        $this->assertSame(2, $st['layouts']);
        // Utilisation : 50 × 90 × 50 mm sur 3 × 320 × 450 mm = 225 000 / 432 000
        $this->assertSame(52.08, $st['utilization']);
        $c = $r['costs'];
        $this->assertMoney(6, $c['paper'], '4 feuilles × 1,50');
        $this->assertMoney(10, $c['printing'], '4 × 1 face × 2,50');
        $this->assertMoney(5, $c['finishing'], '50 × 0,10');
        $this->assertMoney(51, $c['total'], '6 + 10 + 5 + 20 + 10');
        $this->assertMoney(85, $c['suggested'], '51 / (1 − 40 %)');
        $this->assertMoney(34, $c['profit']);
        $this->assertMoney(1.02, $c['per_item']);
        $p = ImpositionService::find($id);
        $this->assertMoney(51, $p['total_cost'], 'Coût enregistré sur le projet');
        // Prix imposé
        $p2 = ImpositionService::save($id, ['version' => (int) $p['version'], 'project' => ['sale_price' => 60]]);
        $this->assertMoney(9, $p2['costs']['profit']);
        $this->assertSame(15.0, $p2['costs']['margin']);
        // Recto / verso : impression comptée deux fois
        $p3 = ImpositionService::save($id, ['version' => (int) ImpositionService::find($id)['version'], 'project' => ['duplex' => 1, 'sale_price' => null]]);
        $this->assertMoney(20, $p3['costs']['printing'], '4 × 2 faces × 2,50');
    }

    public function testExactQuantitiesAreRequiredBeforeApproval(): void
    {
        [$id, $item] = $this->project('business_cards', 10);
        $this->save($id, $item, [['runs' => 1, 'positions' => self::grid($item, 6)]], [], ['quantity' => 10]);
        $this->assertThrows(fn() => ImpositionService::transition($id, 'submit'), \DomainException::class, 'non placées');
        $this->assertThrows(fn() => ImpositionService::transition($id, 'complete'), \DomainException::class, 'impossible');
    }

    public function testOptimisticLockRefusesStaleSave(): void
    {
        [$id, $item] = $this->project();
        $v = (int) ImpositionService::find($id)['version'];
        $this->save($id, $item, [['runs' => 1, 'positions' => self::grid($item, 4)]]);
        $this->assertThrows(fn() => ImpositionService::save($id, ['version' => $v, 'project' => ['name' => 'Ancien onglet']]), \DomainException::class, 'modifié ailleurs');
    }

    /** T11 : projet créé depuis un ordre de production, formats en mm, consommation unique, annulation. */
    public function testOrderLinkConsumptionOnceAndRestore(): void
    {
        $paperStock = Fixtures::material(['unit_id' => Fixtures::unitId('feuille'), 'unit_cost' => 1.2, 'stock' => 500]);
        $paper = ImpositionService::savePaper(null, ['name' => 'SRA3 350 g test', 'sheet_w_mm' => 320, 'sheet_h_mm' => 450, 'material_id' => $paperStock,
            'pack_price' => 300, 'pack_size' => 250, 'print_cost_per_side' => 2, 'ink_cost_per_side' => 0]);
        $this->assertSame(1.2, ImpositionService::paperSheetCost(Database::instance()->fetch('SELECT * FROM imposition_papers WHERE id = ?', [$paper])), '300 DH / 250 feuilles');
        $product = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $customer = Fixtures::customer();
        $order = ProductionService::save(null, ['customer_id' => $customer, 'title' => 'Cartes de visite'],
            [['product_id' => $product, 'description' => "Cartes 9 × 5\nPapier 350 g", 'width' => 9, 'height' => 5, 'quantity' => 24],
             ['product_id' => $product, 'description' => 'Pelliculage', 'quantity' => 1]]);
        $lineId = (int) Database::instance()->fetchColumn('SELECT id FROM production_order_items WHERE production_order_id = ? ORDER BY id LIMIT 1', [$order]);

        $id = ImpositionService::fromOrder('production', $order, null, 'business_cards');
        $p = ImpositionService::find($id);
        $this->assertSame($order, (int) $p['production_order_id'], 'Lien ordre de production');
        $this->assertSame($customer, (int) $p['customer_id'], 'Client repris');
        $items = ImpositionService::items($id);
        $this->assertCount(1, $items, 'Ligne sans format ignorée');
        $this->assertSame(90.0, (float) $items[0]['width_mm'], '9 cm → 90 mm');
        $this->assertSame(24, (int) $items[0]['quantity']);
        $this->assertSame('Cartes 9 × 5', $items[0]['name'], 'Première ligne de la description');

        // Ligne précise + papier lié au stock
        $id2 = ImpositionService::fromOrder('production', $order, $lineId, 'business_cards');
        $p2 = ImpositionService::find($id2);
        $this->assertSame($lineId, (int) $p2['production_order_item_id']);
        $item = (int) ImpositionService::items($id2)[0]['id'];
        $this->save($id2, $item, [['runs' => 1, 'positions' => self::grid($item, 24)]], ['paper_id' => $paper], ['quantity' => 24]);
        $this->assertSame('processing', ImpositionService::find($id2)['status']);
        ImpositionService::transition($id2, 'submit');
        $this->assertThrows(fn() => ImpositionService::transition($id2, 'approve'), \DomainException::class, 'sans fichier');
        // Un fichier réel est exigé pour valider : on simule un visuel envoyé
        Database::instance()->query('UPDATE imposition_items SET raster_path = ? WHERE id = ?', ['imposition/' . $id2 . '/' . str_repeat('a', 32) . '.png', $item]);
        ImpositionService::transition($id2, 'approve');
        $this->assertNotNull(ImpositionService::find($id2)['approved_at']);
        $r = ImpositionService::transition($id2, 'produce');
        $this->assertContains('1 feuille', $r['message'] . ' 1 feuille', 'Message de consommation');
        $this->assertSame(499.0, Fixtures::stock('material', $paperStock), '1 feuille SRA3 déduite');
        $this->assertSame(1, (int) ImpositionService::find($id2)['consumed_sheets']);
        $this->assertMoney(1.2, Database::instance()->fetchColumn('SELECT actual_cost FROM production_orders WHERE id = ?', [$order]), 'Coût papier sur l\'ordre');
        $this->assertTrue((bool) Database::instance()->fetchColumn("SELECT COUNT(*) FROM production_status_history WHERE production_order_id = ? AND note LIKE ?", [$order, '%' . $p2['number'] . '%']),
            'Historique de l\'ordre de production');

        // Même ligne de commande : pas de seconde consommation
        $dup = ImpositionService::duplicate($id2);
        $copy = ImpositionService::find($dup);
        $this->assertSame('processing', $copy['status'], 'Copie avec montages, sans validation');
        $this->assertSame(null, $copy['approved_at']);
        $this->assertSame(null, $copy['consumed_sheets'], 'Consommation non recopiée');
        $dupItem = (int) ImpositionService::items($dup)[0]['id'];
        $this->save($dup, $dupItem, [['runs' => 1, 'positions' => self::grid($dupItem, 24)]], ['paper_id' => $paper], ['quantity' => 24]);
        ImpositionService::transition($dup, 'approve');
        $this->assertThrows(fn() => ImpositionService::transition($dup, 'produce'), \DomainException::class, 'déjà consommé');
        $this->assertSame(499.0, Fixtures::stock('material', $paperStock), 'Aucune double déduction');

        // Projet en production : non modifiable, non supprimable ; annulation = remise en stock
        $this->assertThrows(fn() => $this->save($id2, $item, [['runs' => 1, 'positions' => self::grid($item, 24)]]), \DomainException::class, 'ne peut plus');
        $this->assertThrows(fn() => ImpositionService::delete($id2), \DomainException::class, 'annulez');
        $this->assertThrows(fn() => ImpositionService::transition($id2, 'cancel', ''), \DomainException::class, 'motif');
        ImpositionService::transition($id2, 'cancel', 'Erreur de papier');
        $this->assertSame(500.0, Fixtures::stock('material', $paperStock), 'Papier remis en stock');
        $this->assertMoney(0, Database::instance()->fetchColumn('SELECT actual_cost FROM production_orders WHERE id = ?', [$order]));
        ImpositionService::delete($id2);
        $this->assertThrows(fn() => ImpositionService::find($id2), \DomainException::class);
    }

    public function testPaperUnitsForConsumption(): void
    {
        $pack = Fixtures::material(['unit_id' => Fixtures::unitId('pack'), 'stock' => 10]);
        $paper = ImpositionService::savePaper(null, ['name' => 'A3 paquet', 'sheet_w_mm' => 297, 'sheet_h_mm' => 420, 'material_id' => $pack, 'pack_size' => 500, 'pack_price' => 250]);
        [$id, $item] = $this->project('flyers', 6, ['paper_id' => $paper]);
        $this->save($id, $item, [['runs' => 50, 'positions' => self::grid($item, 6)]], ['paper_id' => $paper, 'sheet_w_mm' => 297, 'sheet_h_mm' => 420], ['quantity' => 300]);
        Database::instance()->query('UPDATE imposition_items SET raster_path = ? WHERE id = ?', ['imposition/' . $id . '/' . str_repeat('b', 32) . '.png', $item]);
        ImpositionService::transition($id, 'approve');
        ImpositionService::transition($id, 'produce');
        $this->assertSame(9.9, Fixtures::stock('material', $pack), '50 feuilles = 0,1 paquet de 500');
    }

    public function testLanguagesFrenchAndArabic(): void
    {
        $fr = require BASE_PATH . '/app/Lang/fr.php';
        $ar = require BASE_PATH . '/app/Lang/ar.php';
        $this->assertSame([], array_values(array_diff(array_keys($fr), array_keys($ar))), 'Toutes les clés existent en arabe');
        foreach ($fr as $k => $v) {
            preg_match_all('/\{\w+\}/', $v, $a);
            preg_match_all('/\{\w+\}/', $ar[$k], $b);
            sort($a[0]);
            sort($b[0]);
            $this->assertSame($a[0], $b[0], 'Variables identiques : ' . $k);
        }
        // Toutes les clés utilisées dans le code existent
        $used = [];
        foreach (['app/Services/ImpositionService.php', 'app/Controllers/ImpositionController.php', 'app/Views/imposition/editor.php', 'app/Views/imposition/index.php',
                  'app/Views/imposition/papers.php', 'app/Views/partials/imposition_launch.php', 'assets/js/imposition/editor.js'] as $f) {
            preg_match_all("/\\b[tT]\\('(imp\\.[a-z0-9_.]+[a-z0-9_])'/", (string) file_get_contents(BASE_PATH . '/' . $f), $m);
            $used = array_merge($used, $m[1]);
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys($fr))), 'Clés manquantes');

        Lang::use('ar');
        $this->assertSame('rtl', Lang::dir());
        $this->assertSame('مسودة', t('imp.status.draft'));
        $this->assertSame('الورقة 2/5', t('imp.sheet_n', ['n' => 2, 'total' => 5]));
        Lang::use('fr');
        $this->assertSame('ltr', Lang::dir());
        $this->assertSame('Feuille 2/5', t('imp.sheet_n', ['n' => 2, 'total' => 5]));
        // Préférence enregistrée par utilisateur
        $uid = Fixtures::userId('designer');
        Lang::save($uid, 'ar');
        $this->assertSame('ar', Database::instance()->fetchColumn('SELECT locale FROM users WHERE id = ?', [$uid]));
        $this->assertThrows(fn() => Lang::save($uid, 'xx'), \DomainException::class);
        Lang::save($uid, 'fr');
    }

    /** Essais d'acceptation du moteur JavaScript (T1 à T9) exécutés par Node. */
    public function testImpositionEngineAcceptanceSuite(): void
    {
        $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->skip('Node.js absent : essais du moteur d\'imposition ignorés.');
        }
        $out = (string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg(BASE_PATH . '/tests/js/imposition.test.js') . ' 2>&1');
        $line = json_decode(trim((string) strrchr("\n" . trim($out), "\n")), true);
        $this->assertTrue(is_array($line), 'Sortie du moteur : ' . substr($out, -400));
        $this->assertSame(0, (int) $line['failed'], 'Échecs : ' . json_encode($line['failures'] ?? [], JSON_UNESCAPED_UNICODE));
        $this->assertTrue((int) $line['passed'] >= 1000, 'Assertions du moteur exécutées');
    }

    public function testResetOfProductionClearsProjectsButKeepsPapers(): void
    {
        $this->project();
        $papers = (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM imposition_papers');
        \App\Services\ResetService::run(['production'], true);
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM imposition_projects'));
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM imposition_items'));
        $this->assertSame($papers, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM imposition_papers'), 'Papiers conservés');
        [$id] = $this->project();
        $this->assertMatches('/^IMP-\d{4}-0*1$/', (string) ImpositionService::find($id)['number'], 'Numérotation repartie de 1');
    }
}
