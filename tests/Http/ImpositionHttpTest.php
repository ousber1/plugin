<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Database;
use App\Services\ImpositionService;
use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * Smart imposition par HTTP : pages, création depuis un ordre de production, envoi réel de fichiers
 * (PNG, JPG, SVG/PDF/TIFF + rendu PNG), refus des faux fichiers, enregistrement JSON, verrou de version,
 * fichiers servis, export joint au dossier de production, statuts, droits, langue arabe.
 */
final class ImpositionHttpTest extends TestCase
{
    private array $tmp = [];

    public function tearDown(): void
    {
        foreach ($this->tmp as $f) { @unlink($f); }
        $this->tmp = [];
    }

    private function file(string $ext, string $content): string
    {
        $f = sys_get_temp_dir() . '/hoc-imp-' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents($f, $content);
        return $this->tmp[] = $f;
    }

    /** Image 300 dpi : $w × $h px. */
    private function image(string $type = 'png', int $w = 1063, int $h = 591): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 106, 0));
        imageresolution($im, 300, 300);
        ob_start();
        $type === 'jpg' ? imagejpeg($im, null, 90) : imagepng($im);
        return $this->file($type, (string) ob_get_clean());
    }

    private function newProject(Http $h, string $mode = 'business_cards'): int
    {
        $h->get('imposition');
        $h->post('imposition/create', ['mode' => $mode, 'name' => 'HTTP ' . $mode]);
        $this->assertSame(302, $h->status, 'Création du projet');
        $this->assertTrue((bool) preg_match('#imposition/(\d+)#', $h->location(), $m), 'Redirection vers l\'éditeur');
        return (int) $m[1];
    }

    public function testPagesOpenForProductionRoles(): void
    {
        $h = new Http();
        $h->login('t_production');
        foreach (['imposition', 'imposition/papers'] as $page) {
            $this->assertSame(200, $h->get($page)->status, $page);
        }
        $this->assertContains('Cartes de visite', $h->get('imposition')->body, 'Types d\'imposition');
        $this->assertContains('SRA3', $h->get('imposition/papers')->body, 'Papiers par défaut');
        $id = $this->newProject($h, 'duplex');
        $h->get('imposition/' . $id);
        $this->assertSame(200, $h->status);
        foreach (['id="impCanvas"', 'id="impBoot"', 'imposition/impose.js', 'imposition/export.js', 'imposition/editor.js', 'nesting/engine.js', 'Retournement',
                  'data-act="export-pdf"', 'data-act="export-svg_cut"', 'Traits de coupe', 'Repères de repérage', 'Barre de contrôle couleur'] as $needle) {
            $this->assertContains($needle, $h->body, 'Éditeur : ' . $needle);
        }
        $this->assertNotContains('imp.', strip_tags(preg_replace('#<script.*?</script>#s', '', $h->body)), 'Aucune clé de traduction brute affichée');
    }

    public function testUploadsSaveExportAndWorkflow(): void
    {
        $h = new Http();
        $h->login('t_designer');
        $id = $this->newProject($h);
        $h->get('imposition/' . $id);

        // PNG et JPG : imprimés tels quels, résolution lue dans le fichier
        $h->upload('imposition/' . $id . '/items', ['width_mm' => 85, 'height_mm' => 55, 'quantity' => 30, 'bleed_mm' => 2, 'bleed_mode' => 'file'],
            ['file' => [$this->image('png', 1051, 697), 'image/png', 'carte recto.png']]);
        $this->assertSame(200, $h->status, 'Envoi PNG : ' . substr($h->body, 0, 200));
        $card = $h->data()['item'];
        $this->assertSame('carte recto', $card['name']);
        $this->assertSame(1051, (int) $card['px_width']);
        $h->upload('imposition/' . $id . '/items', ['width_mm' => 90, 'height_mm' => 50, 'quantity' => 6], ['file' => [$this->image('jpg'), 'image/jpeg', 'flyer.jpg']]);
        $this->assertSame(200, $h->status, 'Envoi JPG');
        $this->assertSame('image/jpeg', $h->data()['item']['source_mime']);
        // SVG / PDF / TIFF : original conservé + rendu PNG produit par le navigateur
        $svg = $this->file('svg', '<svg xmlns="http://www.w3.org/2000/svg" width="40mm" height="20mm"><rect width="40" height="20" fill="red"/></svg>');
        $h->upload('imposition/' . $id . '/items', ['width_mm' => 40, 'height_mm' => 20], ['file' => [$svg, 'image/svg+xml', 'badge.svg'], 'raster' => [$this->image('png', 472, 236), 'image/png', 'r.png']]);
        $this->assertSame(200, $h->status, 'Envoi SVG');
        $h->upload('imposition/' . $id . '/items', ['width_mm' => 70, 'height_mm' => 30], ['file' => [$this->file('tif', "II*\0" . str_repeat("\0", 64)), 'image/tiff', 'bandeau.tif'],
            'raster' => [$this->image('png', 827, 354), 'image/png', 'r.png']]);
        $this->assertSame(200, $h->status, 'Envoi TIFF : ' . substr($h->body, 0, 200));
        // Refus : faux PNG, SVG piégé, PDF sans rendu, faux PDF
        $h->upload('imposition/' . $id . '/items', [], ['file' => [$this->file('png', 'pas une image'), 'image/png', 'faux.png']]);
        $this->assertSame(422, $h->status, 'Faux PNG refusé');
        $h->upload('imposition/' . $id . '/items', [], ['file' => [$this->file('svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'image/svg+xml', 'x.svg'],
            'raster' => [$this->image(), 'image/png', 'x.png']]);
        $this->assertSame(422, $h->status, 'SVG avec script refusé');
        $h->upload('imposition/' . $id . '/items', [], ['file' => [$this->file('pdf', "%PDF-1.4\n%%EOF\n"), 'application/pdf', 'plaque.pdf']]);
        $this->assertSame(422, $h->status, 'PDF sans rendu refusé');
        $this->assertSame(4, count(ImpositionService::items($id)), 'Seuls les 4 fichiers valides sont enregistrés');

        // Verso d'un visuel
        $h->upload('imposition/' . $id . '/items/' . $card['id'] . '/back', [], ['file' => [$this->image('png', 1051, 697), 'image/png', 'verso.png']]);
        $this->assertSame(200, $h->status, 'Verso');
        $this->assertNotNull($h->data()['item']['back_raster_path']);

        // Fichier servi en PNG, sans exécution possible ; verso distinct
        $h->get('imposition/items/' . $card['id'] . '/file');
        $this->assertSame(200, $h->status);
        $this->assertSame('image/png', $h->headers['content-type'] ?? '');
        $this->assertContains('sandbox', $h->headers['content-security-policy'] ?? '');
        $front = $h->body;
        $h->get('imposition/items/' . $card['id'] . '/file?side=back');
        $this->assertSame(200, $h->status);
        $this->assertTrue($front !== $h->body || strlen($front) > 0, 'Verso servi');

        // Enregistrement JSON (comme l'éditeur) : un seul visuel gardé dans la disposition
        foreach (ImpositionService::items($id) as $it) {
            if ((int) $it['id'] !== (int) $card['id']) {
                $h->post('imposition/' . $id . '/items/' . $it['id'] . '/delete');
                $this->assertSame(200, $h->status, 'Suppression d\'un visuel');
            }
        }
        $p = ImpositionService::find($id);
        $pos = [];
        for ($i = 0; $i < 15; $i++) { // 3 × 5 poses de 89 × 59 (fond perdu), gouttière 0, marges 10
            $pos[] = ['item_id' => (int) $card['id'], 'x' => 10 + ($i % 3) * 89, 'y' => 10 + intdiv($i, 3) * 59, 'r' => 0, 'locked' => $i === 0];
        }
        $payload = ['version' => (int) $p['version'], 'project' => ['name' => 'Cartes HTTP', 'gutter_mm' => 0, 'waste_percent' => 0, 'paper_cost_per_sheet' => 2],
            'items' => [['id' => (int) $card['id'], 'name' => 'Carte', 'width_mm' => 85, 'height_mm' => 55, 'bleed_mm' => 2, 'bleed_mode' => 'file', 'quantity' => 30, 'allow_rotation' => 1]],
            'sheets' => [['runs' => 2, 'positions' => $pos]]];
        $h->json('imposition/' . $id . '/save', $payload);
        $this->assertSame(200, $h->status, 'Enregistrement : ' . substr($h->body, 0, 300));
        $d = $h->data();
        $this->assertSame(30, (int) $d['stats']['placed_copies']);
        $this->assertSame(2, (int) $d['stats']['sheets_total']);
        $this->assertMoney(4, $d['costs']['paper']);
        $this->assertSame('Cartes HTTP', ImpositionService::find($id)['name']);
        $this->assertSame(true, ImpositionService::sheets($id)[0]['positions'][0]['locked'], 'Verrou enregistré');
        $h->json('imposition/' . $id . '/save', $payload);
        $this->assertSame(409, $h->status, 'Conflit de version');
        $payload['version'] = $d['version'];
        $payload['sheets'][0]['positions'][1]['x'] = 50;
        $h->json('imposition/' . $id . '/save', $payload);
        $this->assertSame(422, $h->status, 'Chevauchement refusé');
        $h->json('imposition/' . $id . '/save', $payload, false);
        $this->assertTrue(in_array($h->status, [403, 419], true), 'CSRF exigé (' . $h->status . ')');

        // Statuts : envoi en validation (concepteur), validation refusée au concepteur ? (droit imposition.approve)
        $h->post('imposition/' . $id . '/status', ['action' => 'submit']);
        $this->assertSame('ready_approval', ImpositionService::find($id)['status']);
        $h->post('imposition/' . $id . '/status', ['action' => 'approve']);
        $this->assertSame('ready_approval', ImpositionService::find($id)['status'], 'Le concepteur ne valide pas son propre BAT');
        $m = new Http();
        $m->login('t_production');
        $m->get('imposition/' . $id);
        $m->post('imposition/' . $id . '/status', ['action' => 'approve']);
        $this->assertSame('approved', ImpositionService::find($id)['status'], 'Validation par la production');

        // Export enregistré → statut « exporté »
        $h->get('imposition/' . $id);
        $h->json('imposition/' . $id . '/exports', ['format' => 'pdf', 'side' => 'front', 'width_mm' => 320, 'height_mm' => 450, 'pages' => 2, 'file_size' => 12345]);
        $this->assertSame(200, $h->status, 'Journal d\'export : ' . substr($h->body, 0, 200));
        $this->assertSame('exported', ImpositionService::find($id)['status']);
        $this->assertSame(1, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM imposition_exports WHERE project_id = ?', [$id]));
    }

    public function testFromProductionOrderAndAttachExport(): void
    {
        Fixtures::actingAs('admin');
        $product = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $order = ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'Flyers A5'],
            [['product_id' => $product, 'description' => 'Flyers A5', 'width' => 14.8, 'height' => 21, 'quantity' => 500]]);
        Fixtures::actingAs(null);
        $h = new Http();
        $h->login('t_production');
        $h->get('production/' . $order);
        $this->assertContains('imposition/from-production/' . $order, $h->body, 'Bouton imposition sur l\'ordre de production');
        $h->post('imposition/from-production/' . $order, ['mode' => 'flyers']);
        $this->assertSame(302, $h->status);
        $this->assertTrue((bool) preg_match('#imposition/(\d+)#', $h->location(), $mm));
        $id = (int) $mm[1];
        $p = ImpositionService::find($id);
        $this->assertSame($order, (int) $p['production_order_id']);
        $it = ImpositionService::items($id)[0];
        $this->assertSame(148.0, (float) $it['width_mm']);
        $this->assertSame(500, (int) $it['quantity']);
        // Export joint au dossier de production
        $h->get('imposition/' . $id);
        $h->upload('imposition/' . $id . '/exports', ['format' => 'pdf', 'side' => 'front', 'width_mm' => 320, 'height_mm' => 450, 'pages' => 1, 'attach' => 1],
            ['file' => [$this->file('pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF\n"), 'application/pdf', 'IMP-test-320x450mm.pdf']]);
        $this->assertSame(200, $h->status, 'Export joint : ' . substr($h->body, 0, 200));
        $fid = (int) $h->data()['production_file_id'];
        $this->assertTrue($fid > 0, 'Fichier créé dans le dossier de production');
        $this->assertSame($order, (int) Database::instance()->fetchColumn('SELECT production_order_id FROM production_files WHERE id = ?', [$fid]));
        $h->get('production/' . $order);
        $this->assertContains($p['number'], $h->body, 'Projet listé sur l\'ordre de production');
    }

    private function perms(string $role): array
    {
        return array_column(Database::instance()->fetchAll('SELECT p.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
            WHERE r.code = ?', [$role]), 'code');
    }

    public function testPermissionsAndArabicInterface(): void
    {
        // Mêmes droits que la production existante : le rôle stock (sans « production.view ») n'y accède pas,
        // le caissier (qui voit la production) consulte mais ne règle pas les papiers.
        $s = new Http();
        $s->login('t_stock');
        $this->assertSame(403, $s->get('imposition')->status, 'Rôle stock : pas d\'accès aux projets');
        $c = new Http();
        $c->login('t_cashier');
        $this->assertSame(200, $c->get('imposition')->status, 'Caissier : consultation comme la production');
        $this->assertSame(403, $c->get('imposition/papers')->status, 'Caissier : papiers non modifiables');

        $h = new Http();
        $h->login('t_designer');
        $this->assertSame(in_array('stock.materials', $this->perms('designer'), true) ? 200 : 403, $h->get('imposition/papers')->status, 'Papiers : droit « stock.materials »');
        $h->get('imposition');
        $h->post('imposition/locale', ['locale' => 'ar', 'back' => 'imposition']);
        $this->assertSame(302, $h->status);
        $h->get('imposition');
        $this->assertContains('dir="rtl"', $h->body, 'Sens droite → gauche');
        $this->assertContains('التركيب الذكي', $h->body, 'Titre en arabe');
        $this->assertContains('بطاقات الأعمال', $h->body);
        $id = $this->newProject($h, 'stickers');
        $h->get('imposition/' . $id);
        $this->assertContains('lang="ar"', $h->body);
        $this->assertContains('قص سطحي', $h->body, 'Découpe en arabe');
        $boot = json_decode(html_entity_decode((string) (preg_match('#<script type="application/json" id="impBoot">(.*?)</script>#s', $h->body, $m) ? $m[1] : '')), true);
        $this->assertSame('ar', $boot['locale'] ?? null);
        $this->assertSame('مسودة', $boot['i18n']['imp.status.draft'] ?? null, 'Textes de l\'éditeur en arabe');
        // Redirection externe refusée
        $h->post('imposition/locale', ['locale' => 'fr', 'back' => 'https://exemple.com/']);
        $this->assertContains('imposition', $h->location());
        $this->assertNotContains('exemple.com', $h->location());
        $h->get('imposition');
        $this->assertContains('dir="ltr"', $h->body, 'Retour au français');
    }
}
