<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\NestingService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/** Auto nesting par HTTP : pages, envoi réel de fichiers (PNG, SVG, PDF), contrôles d'envoi, enregistrement JSON, fichiers servis, droits. */
final class NestingHttpTest extends TestCase
{
    private array $tmp = [];

    public function tearDown(): void
    {
        foreach ($this->tmp as $f) { @unlink($f); }
        $this->tmp = [];
    }

    private function file(string $ext, string $content): string
    {
        $f = sys_get_temp_dir() . '/hoc-nest-' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents($f, $content);
        return $this->tmp[] = $f;
    }

    /** PNG transparent 300 × 150 px déclaré à 300 dpi (= 2,54 × 1,27 cm). */
    private function png(int $w = 300, int $h = 150): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagesavealpha($im, true);
        imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), $w - 10, $h - 10, imagecolorallocate($im, 255, 61, 0));
        imageresolution($im, 300, 300);
        ob_start();
        imagepng($im);
        return $this->file('png', (string) ob_get_clean());
    }

    private function newProject(Http $h, string $type = 'dtf'): int
    {
        $h->get('nesting/' . $type);
        $h->post('nesting/create', ['type' => $type, 'name' => 'Projet HTTP ' . $type]);
        $this->assertSame(302, $h->status, 'Création du projet');
        $this->assertTrue((bool) preg_match('#nesting/(\d+)#', $h->location(), $m), 'Redirection vers l\'éditeur');
        return (int) $m[1];
    }

    public function testPagesOpenForProductionRoles(): void
    {
        $h = new Http();
        $h->login('t_production');
        foreach (['nesting', 'nesting/dtf', 'nesting/sticker', 'nesting/history', 'nesting/calculator', 'nesting/materials'] as $page) {
            $this->assertSame(200, $h->get($page)->status, $page);
        }
        $this->assertContains('Film DTF 30 cm', $h->get('nesting/materials')->body, 'Supports par défaut installés');
        $id = $this->newProject($h, 'sticker');
        $h->get('nesting/' . $id);
        $this->assertSame(200, $h->status);
        foreach (['id="nestCanvas"', 'id="nestBoot"', 'nesting/engine.js', 'nesting/export.js', 'SVG découpe seule', 'Mi-chair (kiss-cut)'] as $needle) {
            $this->assertContains($needle, $h->body, 'Éditeur : ' . $needle);
        }
    }

    public function testRealUploadsAndJsonSave(): void
    {
        $h = new Http();
        $h->login('t_designer');
        $id = $this->newProject($h);
        $h->get('nesting/' . $id);

        // PNG : la taille physique vient de la résolution du fichier (pHYs 300 dpi).
        $h->upload('nesting/' . $id . '/items', ['quantity' => 3], ['file' => [$this->png(), 'image/png', 'logo club.png']]);
        $this->assertSame(200, $h->status, 'Envoi PNG : ' . substr($h->body, 0, 200));
        $png = $h->data()['item'];
        $this->assertSame('logo club', $png['name']);
        $this->assertSame(2.54, (float) $png['width_cm']);
        $this->assertSame(1.27, (float) $png['height_cm']);
        $this->assertSame(1, (int) $png['has_alpha'], 'Transparence détectée');
        $this->assertSame('contour', $png['shape']);

        // Taille saisie : prioritaire sur la résolution.
        $h->upload('nesting/' . $id . '/items', ['width_cm' => 12, 'height_cm' => 6, 'quantity' => 1], ['file' => [$this->png(), 'image/png', 'dos.png']]);
        $this->assertSame(12.0, (float) $h->data()['item']['width_cm']);

        // SVG + aperçu PNG produit par le navigateur.
        $svg = $this->file('svg', '<svg xmlns="http://www.w3.org/2000/svg" width="40mm" height="20mm"><rect width="40" height="20" fill="red"/></svg>');
        $h->upload('nesting/' . $id . '/items', ['width_cm' => 4, 'height_cm' => 2], ['file' => [$svg, 'image/svg+xml', 'badge.svg'], 'raster' => [$this->png(472, 236), 'image/png', 'badge.png']]);
        $this->assertSame(200, $h->status, 'Envoi SVG');
        $this->assertSame('image/svg+xml', $h->data()['item']['source_mime']);

        // Refus : faux PNG, SVG piégé, PDF sans aperçu.
        $h->upload('nesting/' . $id . '/items', [], ['file' => [$this->file('png', 'pas une image'), 'image/png', 'faux.png']]);
        $this->assertSame(422, $h->status, 'Faux PNG refusé');
        $h->upload('nesting/' . $id . '/items', [], ['file' => [$this->file('svg', '<?php echo 1; ?><svg></svg>'), 'image/svg+xml', 'x.svg'], 'raster' => [$this->png(), 'image/png', 'x.png']]);
        $this->assertSame(422, $h->status, 'SVG contenant du PHP refusé');
        $h->upload('nesting/' . $id . '/items', [], ['file' => [$this->file('pdf', "%PDF-1.4\n%%EOF\n"), 'application/pdf', 'plaque.pdf']]);
        $this->assertSame(422, $h->status, 'PDF sans aperçu d\'impression refusé');
        $this->assertContains('Aperçu d', $h->data()['message'] ?? '');
        $this->assertSame(3, count(NestingService::items($id)), 'Seuls les 3 fichiers valides sont enregistrés');

        // Fichier d'impression servi en PNG, sans exécution possible.
        $h->get('nesting/items/' . $png['id'] . '/file');
        $this->assertSame(200, $h->status);
        $this->assertSame('image/png', $h->headers['content-type'] ?? '');
        $this->assertContains('sandbox', $h->headers['content-security-policy'] ?? '');
        $this->assertSame("\x89PNG", substr($h->body, 0, 4));

        // Enregistrement JSON de la disposition (comme l'éditeur).
        $p = NestingService::find($id);
        $items = array_map(static fn($it) => ['id' => $it['id'], 'name' => $it['name'], 'width_cm' => $it['width_cm'], 'height_cm' => $it['height_cm'],
            'quantity' => $it['quantity'], 'allow_rotation' => 1, 'shape' => $it['shape'], 'sort_order' => $it['sort_order'], 'placements' => []], NestingService::items($id));
        $items[0]['placements'] = [['x' => 0.5, 'y' => 1, 'r' => 0], ['x' => 3.5, 'y' => 1, 'r' => 0], ['x' => 6.5, 'y' => 1, 'r' => 90]];
        $payload = ['version' => (int) $p['version'], 'project' => ['name' => 'Renommé', 'spacing_cm' => 0.3], 'items' => $items];
        $h->json('nesting/' . $id . '/save', $payload);
        $this->assertSame(200, $h->status, 'Enregistrement : ' . substr($h->body, 0, 300));
        $this->assertSame(3, (int) $h->data()['stats']['placed_copies']);
        $this->assertSame('Renommé', NestingService::find($id)['name']);
        // Même version une seconde fois : conflit.
        $h->json('nesting/' . $id . '/save', $payload);
        $this->assertSame(409, $h->status, 'Conflit de version');
        // Chevauchement : refusé.
        $payload['version'] = (int) NestingService::find($id)['version'];
        $payload['items'][0]['placements'][1] = ['x' => 1, 'y' => 1, 'r' => 0];
        $h->json('nesting/' . $id . '/save', $payload);
        $this->assertSame(422, $h->status, 'Chevauchement refusé');
        // Sans jeton CSRF : refusé.
        $h->json('nesting/' . $id . '/save', $payload, false);
        $this->assertTrue(in_array($h->status, [403, 419], true), 'CSRF exigé (' . $h->status . ')');

        // Suppression d'un visuel et du projet.
        $h->post('nesting/' . $id . '/items/' . $png['id'] . '/delete');
        $this->assertSame(2, count(NestingService::items($id)));
        $h->post('nesting/' . $id . '/delete');
        $this->assertThrows(fn() => NestingService::find($id), \DomainException::class);
    }

    public function testCalculatorCreatesAProjectWithTemplates(): void
    {
        $h = new Http();
        $h->login('t_production');
        $h->get('nesting/calculator');
        $h->post('nesting/calculator', ['type' => 'sticker', 'name' => 'Devis', 'rows' => json_encode([['name' => 'Rond', 'w' => 5, 'h' => 5, 'qty' => 40], ['name' => 'Carré', 'w' => 8, 'h' => 8, 'qty' => 10]])]);
        $this->assertSame(302, $h->status);
        $this->assertContains('autonest=1', $h->location(), 'Imbrication lancée à l\'ouverture');
        preg_match('#nesting/(\d+)#', $h->location(), $m);
        $items = NestingService::items((int) $m[1]);
        $this->assertSame(2, count($items));
        $this->assertSame(40, (int) $items[0]['quantity']);
        $this->assertSame('sticker', NestingService::find((int) $m[1])['type']);
    }

    public function testFromProductionOrderAndPermissions(): void
    {
        $order = \App\Services\ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'Stickers vitrine'],
            [['product_id' => Fixtures::product(['track_stock' => 0, 'stock' => 0]), 'quantity' => 1]]);
        $h = new Http();
        $h->login('t_production');
        $this->assertContains('Auto nesting', $h->get('production/' . $order)->body, 'Bouton sur l\'ordre de production');
        $h->post('nesting/from-production/' . $order . '?type=sticker');
        $this->assertSame(302, $h->status);
        preg_match('#nesting/(\d+)#', $h->location(), $m);
        $p = NestingService::find((int) $m[1]);
        $this->assertSame($order, (int) $p['production_order_id']);
        $this->assertSame('sticker', $p['type']);
        $this->assertNotNull($p['customer_id'], 'Client de l\'ordre repris');

        $s = new Http();
        $s->login('t_stock');
        $this->assertSame(403, $s->get('nesting/' . $p['id'])->status, 'Rôle sans accès à l\'imbrication');
        $this->assertSame(200, $s->get('nesting/materials')->status, 'Le magasinier gère les supports');
        $c = new Http();
        $c->login('t_cashier');
        $c->get('nesting/' . $p['id']);
        $c->post('nesting/' . $p['id'] . '/produce', []);
        $this->assertSame(403, $c->status, 'Validation de production réservée');
    }
}
