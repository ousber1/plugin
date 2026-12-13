<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Core\Database;
use App\Services\ProductionService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * Assistant design IA par HTTP : pages (FR et AR), droits par rôle, clé d'API jamais renvoyée au navigateur,
 * tâche asynchrone (création → exécution → suivi), envoi réel de fichiers, faux fichiers refusés,
 * version avec aperçu, envoi WhatsApp, page publique de validation, verrou, passage en production
 * (refusé sans accord, motif obligatoire pour forcer), jeton CSRF.
 */
final class AiDesignHttpTest extends TestCase
{
    private array $tmp = [];

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        if ((string) getenv('HOC_AI_STUB') === '') {
            $this->skip('Doublure des API d\'IA non démarrée.');
        }
    }

    public function tearDown(): void
    {
        foreach ($this->tmp as $f) { @unlink($f); }
        $this->tmp = [];
    }

    private function png(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 20, 90, 200));
        $f = sys_get_temp_dir() . '/hoc-ai-' . bin2hex(random_bytes(4)) . '.png';
        imagepng($im, $f);
        return $this->tmp[] = $f;
    }

    private function file(string $ext, string $content): string
    {
        $f = sys_get_temp_dir() . '/hoc-ai-' . bin2hex(random_bytes(4)) . '.' . $ext;
        file_put_contents($f, $content);
        return $this->tmp[] = $f;
    }

    private function admin(): Http
    {
        $h = new Http();
        $h->login('t_admin');
        $h->get('ai/providers');
        $this->assertSame(200, $h->status, 'Page Fournisseurs IA');
        $ids = Database::instance()->fetchAll('SELECT id, code FROM ai_providers');
        foreach ($ids as $p) {
            $h->post('ai/providers/' . $p['id'], ['api_key' => 'test-key-123456', 'base_url' => getenv('HOC_AI_STUB'), 'is_active' => 1]);
            $this->assertSame(302, $h->status, 'Enregistrement ' . $p['code']);
        }
        $h->post('ai/usage/budgets', ['ai_usd_rate' => 10, 'ai_daily_budget_mad' => 1000, 'ai_monthly_budget_mad' => 10000, 'ai_user_daily_jobs' => 500,
            'ai_margin_pct' => 100, 'ai_customer_price_mad' => 0, 'ai_min_dpi' => 250, 'ai_max_upload_mb' => 25, 'ai_retention_days' => 90, 'ai_watermark' => 'APERÇU']);
        return $h;
    }

    public function testPagesPermissionsAndKeysNeverSentToTheBrowser(): void
    {
        $h = $this->admin();
        $page = $h->get('ai/providers')->body;
        $this->assertNotContains('test-key-123456', $page, 'Clé absente de la page');
        $this->assertContains('…3456', $page, 'Indice de la clé affiché');
        $h->json('ai/providers/' . Database::instance()->fetchColumn("SELECT id FROM ai_providers WHERE code = 'openai'") . '/test', []);
        $this->assertSame(true, $h->data()['success'] ?? null, 'Test de connexion par HTTP : ' . ($h->data()['message'] ?? $h->body));

        $p = (int) Database::instance()->insert('ai_design_projects', ['number' => Fixtures::unique('AID-T'), 'title' => 'Page test', 'kind' => 'design', 'unit' => 'mm',
            'width' => 85, 'height' => 55, 'created_by' => Fixtures::userId('admin')]);
        foreach (['ai', 'ai/projects', 'ai/generator', 'ai/image-editor', 'ai/branding', 'ai/social', 'ai/product', 'ai/copywriter', 'ai/editor', 'ai/templates',
                     'ai/approvals', 'ai/usage', 'ai/providers', 'ai/projects/' . $p, 'ai/projects/' . $p . '/editor'] as $url) {
            $body = $h->get($url)->body;
            $this->assertSame(200, $h->status, $url);
            $this->assertNotContains('test-key-123456', $body, 'Aucune clé dans ' . $url);
        }
        $this->assertSame(404, $h->get('ai/teleport')->status, 'Outil inconnu');

        // Arabe : sens de lecture et textes
        $h->post('ai/locale', ['locale' => 'ar', 'back' => 'ai']);
        $body = $h->get('ai/generator')->body;
        $this->assertContains('dir="rtl"', $body);
        $this->assertContains('المولّد الذكي', $body);
        $h->post('ai/locale', ['locale' => 'fr', 'back' => 'ai']);
        $this->assertContains('Générateur IA', $h->get('ai/generator')->body);

        $c = new Http();
        $c->login('t_cashier');
        foreach (['ai', 'ai/generator', 'ai/providers'] as $url) {
            $this->assertSame(403, $c->get($url)->status, 'Caissier refusé : ' . $url);
        }
        $d = new Http();
        $d->login('t_designer');
        $this->assertSame(200, $d->get('ai/generator')->status, 'Designer autorisé');
        $this->assertSame(403, $d->get('ai/providers')->status, 'Clés d\'API réservées à l\'administration');
        $this->assertSame(403, $d->get('ai/usage')->status);
    }

    public function testAsyncJobUploadsAndRejectedFiles(): void
    {
        $h = $this->admin();
        $h->get('ai/generator');
        $h->json('ai/jobs', ['operation' => 'text_to_image', 'kind' => 'generator', 'title' => 'Affiche HTTP', 'prompt' => 'Affiche minimaliste pour un salon',
            'params' => ['n' => 1, 'size' => '1024x1024'], 'dims' => ['format' => 'a4']]);
        $d = $h->data();
        $this->assertSame(true, $d['success'] ?? null, $h->body);
        $job = (int) $d['job'];
        $pid = (int) $d['project_id'];
        $this->assertSame('queued', $h->get('ai/jobs/' . $job)->data()['job']['status']);
        $h->json('ai/jobs/' . $job . '/run', []);
        $this->assertSame(200, $h->status, $h->body);
        $view = $h->get('ai/jobs/' . $job)->data()['job'];
        $this->assertSame('succeeded', $view['status'], (string) ($view['error'] ?? ''));
        $this->assertCount(1, $view['assets']);
        $img = $h->get($view['assets'][0]['url']);
        $this->assertSame(200, $img->status, 'Fichier servi');
        $this->assertSame('image/png', explode(';', $img->headers['content-type'] ?? '')[0]);
        $this->assertSame('nosniff', $img->headers['x-content-type-options'] ?? null);

        // Envoi d'un vrai fichier + refus d'un faux PNG et d'un SVG avec script
        $h->get('ai/projects/' . $pid);
        $h->upload('ai/projects/' . $pid . '/upload', ['kind' => 'upload'], ['file' => [$this->png(1063, 709), 'image/png', 'photo.png']]);
        $this->assertSame(true, $h->data()['success'] ?? null, $h->body);
        $this->assertSame(1063, (int) $h->data()['asset']['w']);
        $this->assertTrue(in_array($h->data()['check']['level'], ['ready', 'warning', 'error'], true), 'Contrôle d\'impression renvoyé');
        $h->upload('ai/projects/' . $pid . '/upload', [], ['file' => [$this->file('png', '<?php echo 1;'), 'image/png', 'faux.png']]);
        $this->assertSame(422, $h->status, 'Faux PNG refusé');
        $h->upload('ai/projects/' . $pid . '/upload', [], ['file' => [$this->file('svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'image/svg+xml', 'x.svg']]);
        $this->assertSame(422, $h->status, 'SVG avec script refusé');

        // Sans jeton CSRF
        $count = (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs');
        $h->post('ai/jobs', ['operation' => 'text', 'prompt' => 'Slogan sans jeton'], false);
        $this->assertTrue($h->status !== 200, 'Requête sans jeton refusée');
        $h->json('ai/jobs', ['operation' => 'text', 'prompt' => 'Slogan sans jeton'], false);
        $this->assertTrue($h->status >= 400, 'Appel AJAX sans jeton refusé (' . $h->status . ')');
        $this->assertSame($count, (int) Database::instance()->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs'), 'Aucune tâche créée sans jeton');
        // Une autre personne ne peut pas lancer la tâche d'un autre (sauf gestionnaire IA)
        $d2 = new Http();
        $d2->login('t_designer');
        $d2->get('ai');
        $d2->json('ai/jobs/' . $job . '/run', []);
        $this->assertSame(404, $d2->status, 'Tâche d\'un autre utilisateur');
    }

    public function testVersionWhatsappPublicApprovalAndProduction(): void
    {
        $h = $this->admin();
        $product = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $order = ProductionService::save(null, ['customer_id' => Fixtures::customer(), 'title' => 'Cartes HTTP'],
            [['product_id' => $product, 'description' => 'Cartes', 'width' => 8.5, 'height' => 5.5, 'quantity' => 100]]);
        $h->get('production/' . $order);
        $this->assertContains('ai/from/production/' . $order, $h->body, 'Bouton « Design IA » sur l\'ordre de production');
        $h->post('ai/from/production/' . $order, ['tool' => '']);
        $this->assertSame(302, $h->status);
        $this->assertTrue((bool) preg_match('#ai/projects/(\d+)/editor#', $h->location(), $m), 'Ouverture de l\'éditeur : ' . $h->location());
        $pid = (int) $m[1];
        $db = Database::instance();
        $this->assertSame($order, (int) $db->fetchColumn('SELECT production_order_id FROM ai_design_projects WHERE id = ?', [$pid]));

        $h->get('ai/projects/' . $pid . '/editor');
        $h->json('ai/projects/' . $pid . '/scene', ['scene' => json_encode(['version' => '5.3.0', 'objects' => [['type' => 'textbox', 'text' => 'HO']]]), 'version' => 0]);
        $this->assertSame(1, $h->data()['version'] ?? null, $h->body);
        $h->json('ai/projects/' . $pid . '/scene', ['scene' => '{"objects":[]}', 'version' => 0]);
        $this->assertSame(409, $h->status, 'Conflit de version');

        // Production refusée avant accord ; forcer exige un motif
        $pdf = $this->file('pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 257.95 172.91]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
        $h->upload('ai/projects/' . $pid . '/production', [], ['file' => [$pdf, 'application/pdf', 'cartes.pdf']]);
        $this->assertSame(422, $h->status, 'Pas de production sans validation client');
        $h->upload('ai/projects/' . $pid . '/production', ['override' => 1, 'reason' => ''], ['file' => [$pdf, 'application/pdf', 'cartes.pdf']]);
        $this->assertSame(422, $h->status, 'Motif obligatoire pour forcer');

        $h->upload('ai/projects/' . $pid . '/versions', ['note' => 'Première proposition'], ['preview' => [$this->png(800, 520), 'image/png', 'apercu.png']]);
        $this->assertSame(true, $h->data()['success'] ?? null, $h->body);
        $vid = (int) $h->data()['version']['id'];
        $h->get('ai/projects/' . $pid);
        $h->post('ai/projects/' . $pid . '/send', ['version_id' => $vid, 'channel' => 'whatsapp', 'phone' => 'abc', 'message' => 'x']);
        $this->assertSame(302, $h->status);
        $this->assertNotContains('wa.me', $h->location(), 'Numéro invalide refusé');
        $h->get('ai/projects/' . $pid);
        $h->post('ai/projects/' . $pid . '/send', ['version_id' => $vid, 'channel' => 'whatsapp', 'phone' => '0612345678', 'message' => 'Bonjour, voici votre carte']);
        $loc = $h->location();
        $this->assertContains('wa.me/212612345678', $loc, 'Lien WhatsApp au format international');
        $this->assertTrue((bool) preg_match('#a%2F([a-f0-9]{40})#', $loc, $t), 'Le message contient le lien de validation : ' . $loc);
        $token = $t[1];

        // Page publique (sans connexion) : aperçu seulement, jamais le fichier de production
        $pub = new Http();
        $pub->get('a/' . $token);
        $this->assertSame(200, $pub->status);
        $this->assertContains('noindex', strtolower(implode(' ', $pub->headers)));
        $this->assertNotContains('ai/assets/', $pub->body, 'Aucun accès aux fichiers internes');
        $prev = $pub->get('a/' . $token . '/preview');
        $this->assertSame(200, $prev->status);
        $this->assertSame('image/png', explode(';', $prev->headers['content-type'] ?? '')[0]);
        $this->assertSame(404, (new Http())->get('a/' . str_repeat('ab', 20))->status, 'Jeton inconnu');
        $this->assertSame(1, (int) $db->fetchColumn("SELECT COUNT(*) FROM ai_design_approvals WHERE project_id = ? AND action = 'viewed'", [$pid]));

        $pub->get('a/' . $token);
        $pub->post('a/' . $token . '/decision', ['decision' => 'approved', 'name' => 'Mme Bennani']);
        $this->assertSame('sent', $db->fetchColumn('SELECT status FROM ai_design_projects WHERE id = ?', [$pid]), 'Accord refusé sans case cochée');
        $pub->get('a/' . $token);
        $pub->post('a/' . $token . '/decision', ['decision' => 'approved', 'name' => 'Mme Bennani', 'agree' => 1]);
        $row = $db->fetch('SELECT * FROM ai_design_projects WHERE id = ?', [$pid]);
        $this->assertSame('approved', $row['status']);
        $this->assertNotNull($row['locked_at'], 'Projet verrouillé après accord');
        $this->assertSame('Mme Bennani', $db->fetchColumn('SELECT decided_by_name FROM ai_design_versions WHERE id = ?', [$vid]));
        $h->json('ai/projects/' . $pid . '/scene', ['scene' => '{"objects":[]}', 'version' => (int) $row['scene_version']]);
        $this->assertSame(422, $h->status, 'Version approuvée non modifiable');

        // Production : fichier joint à l'ordre de production
        $h->get('ai/projects/' . $pid);
        $h->upload('ai/projects/' . $pid . '/production', [], ['file' => [$pdf, 'application/pdf', 'cartes.pdf']]);
        $this->assertSame(true, $h->data()['success'] ?? null, $h->body);
        $file = $db->fetch('SELECT * FROM production_files WHERE id = ?', [(int) $h->data()['production_file_id']]);
        $this->assertSame($order, (int) $file['production_order_id']);
        $this->assertContains('approuvée par le client', (string) $file['description']);
        $this->assertSame('production', $db->fetchColumn('SELECT status FROM ai_design_projects WHERE id = ?', [$pid]));
        $this->assertContains('cartes.pdf', $h->get('production/' . $order)->body, 'Fichier visible sur l\'ordre de production');
    }
}
