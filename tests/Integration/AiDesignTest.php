<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Settings;
use App\Services\Ai\AiDesign;
use App\Services\Ai\AiException;
use App\Services\Ai\AiJobs;
use App\Services\Ai\AiPrompts;
use App\Services\Ai\AiProviders;
use App\Services\ProductionService;
use App\Services\ResetService;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * Assistant design IA : fournisseurs (clé chiffrée, test, disponibilité), tâches réelles contre la doublure
 * des API (images, retouche, détourage, agrandissement, texte structuré, refus), budgets et limites,
 * jamais d'écrasement de l'original, contrôle d'impression, scène et verrou de version, validation client,
 * modèles, duplication, liens commande, coûts, remise à zéro et dictionnaires FR / AR.
 */
final class AiDesignTest extends TestCase
{
    private static function stub(): string
    {
        return (string) getenv('HOC_AI_STUB');
    }

    private static function pid(string $code): int
    {
        return (int) Database::instance()->fetchColumn('SELECT id FROM ai_providers WHERE code = ?', [$code]);
    }

    /** Les 4 fournisseurs branchés sur la doublure, budgets larges. */
    private function configure(): void
    {
        foreach (['openai', 'anthropic', 'replicate', 'removebg'] as $c) {
            AiProviders::save(self::pid($c), ['api_key' => 'test-key-123456', 'base_url' => self::stub(), 'is_active' => 1]);
        }
        Settings::set('ai_daily_budget_mad', 1000, 'ai', 'decimal');
        Settings::set('ai_monthly_budget_mad', 10000, 'ai', 'decimal');
        Settings::set('ai_user_daily_jobs', 500, 'ai', 'int');
        Settings::set('ai_usd_rate', 10, 'ai', 'decimal');
    }

    private static function png(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30));
        ob_start();
        imagepng($im);
        return (string) ob_get_clean();
    }

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        if (self::stub() === '') {
            $this->skip('Doublure des API d\'IA non démarrée.');
        }
    }

    public function testProviderKeyIsEncryptedNeverListedAndTested(): void
    {
        $db = Database::instance();
        $id = self::pid('openai');
        AiProviders::save($id, ['api_key' => '', 'clear_key' => 1]);
        $this->assertThrows(fn() => AiProviders::save($id, ['is_active' => 1]), \DomainException::class, 'clé');
        $this->assertThrows(fn() => AiProviders::save($id, ['api_key' => 'test-key-123456', 'base_url' => 'http://evil.example.com']), \DomainException::class, 'HTTPS');
        $this->assertThrows(fn() => AiProviders::model('text_to_image'), AiException::class, 'Aucun fournisseur');

        AiProviders::save($id, ['api_key' => 'test-key-123456', 'base_url' => self::stub(), 'is_active' => 1]);
        $row = $db->fetch('SELECT * FROM ai_providers WHERE id = ?', [$id]);
        $this->assertNotContains('test-key-123456', (string) $row['api_key_enc'], 'Clé chiffrée en base');
        $this->assertSame('…3456', $row['key_hint'], 'Seul un indice est conservé en clair');
        $listed = array_values(array_filter(AiProviders::all(), static fn ($p) => $p['code'] === 'openai'))[0];
        $this->assertFalse(array_key_exists('api_key_enc', $listed), 'La clé chiffrée n\'est jamais renvoyée');
        $this->assertNotContains('test-key-123456', json_encode(AiProviders::all()));

        $r = AiProviders::test($id);
        $this->assertTrue($r['ok'], 'Test de connexion : ' . $r['message']);
        $this->assertSame('ok', $db->fetchColumn('SELECT status FROM ai_providers WHERE id = ?', [$id]));
        $this->assertSame('gpt-image-2', AiProviders::model('text_to_image')['model'], 'Modèle par défaut');

        AiProviders::save($id, ['api_key' => 'wrong-key-999999', 'base_url' => self::stub(), 'is_active' => 1]);
        $r = AiProviders::test($id);
        $this->assertFalse($r['ok'], 'Clé refusée détectée');
        $this->assertSame('error', $db->fetchColumn('SELECT status FROM ai_providers WHERE id = ?', [$id]));
        $this->assertNotContains('wrong-key-999999', $r['message'], 'La clé n\'apparaît pas dans le message d\'erreur');

        // Opérations réellement prises en charge : remove.bg ne génère pas d'images, Anthropic ne fait que du texte
        $this->assertThrows(fn() => AiProviders::saveModel(null, ['provider_id' => self::pid('removebg'), 'operation' => 'text_to_image', 'model' => 'x1']),
            \DomainException::class, 'ne propose pas');
        $this->assertThrows(fn() => AiProviders::saveModel(null, ['provider_id' => self::pid('anthropic'), 'operation' => 'image_edit', 'model' => 'claude-x']),
            \DomainException::class, 'ne propose pas');
        $this->configure();
        foreach (['openai', 'anthropic', 'replicate', 'removebg'] as $c) {
            $this->assertTrue(AiProviders::test(self::pid($c))['ok'], 'Connexion ' . $c);
        }
        $caps = AiProviders::capabilities();
        foreach (AiProviders::OPERATIONS as $op) {
            $this->assertTrue(count($caps[$op]) > 0, 'Opération disponible : ' . $op);
        }
    }

    public function testTextToImageJobStoresImagesUsageAndCosts(): void
    {
        $this->configure();
        $db = Database::instance();
        $customer = Fixtures::customer();
        $p = AiDesign::create(['kind' => 'generator', 'title' => 'Flyer café', 'customer_id' => $customer, 'format' => 'a5']);
        $this->assertMatches('/^AID-\d{4}-\d+$/', (string) AiDesign::find($p)['number']);
        $prompt = AiPrompts::design(['category' => 'flyer', 'description' => 'Ouverture d\'un café', 'style' => 'moroccan', 'palette' => ['#d4a017'], 'width' => 148, 'height' => 210, 'unit' => 'mm']);
        $this->assertContains('café', $prompt);
        $job = AiJobs::dispatch(['operation' => 'text_to_image', 'project_id' => $p, 'prompt' => $prompt, 'params' => ['n' => 2, 'size' => '1024x1536']]);
        $this->assertSame('queued', AiJobs::find($job)['status']);
        $done = AiJobs::run($job);
        $this->assertSame('succeeded', $done['status'], (string) $done['error']);
        $again = AiJobs::run($job);
        $this->assertSame('succeeded', $again['status'], 'Une tâche terminée n\'est jamais relancée (pas de double facturation)');
        $view = AiJobs::view($done);
        $this->assertCount(2, $view['assets'], '2 images produites');
        $this->assertSame(1024, (int) $view['assets'][0]['w']);
        $this->assertSame(1536, (int) $view['assets'][0]['h'], 'Taille demandée respectée');
        $this->assertSame('generated', $view['assets'][0]['kind']);

        $log = $db->fetch('SELECT * FROM ai_usage_logs WHERE job_id = ?', [$job]);
        $this->assertSame(1, (int) $log['success']);
        $this->assertSame(2, (int) $log['images']);
        $this->assertSame('gpt-image-2', $log['model']);
        $this->assertSame($customer, (int) $log['customer_id'], 'Coût rattaché au client');
        $this->assertMoney(0.08, $log['est_cost_usd'], '2 images × 0,04 USD');
        $this->assertMoney(0.8, $log['cost_mad'], 'Taux 10 MAD / USD');
        Settings::set('ai_margin_pct', 50, 'ai', 'decimal');
        Settings::set('ai_customer_price_mad', 0, 'ai', 'decimal');
        $c = AiDesign::costs($p);
        $this->assertSame(2, $c['images']);
        $this->assertMoney(0.8, $c['cost_mad']);
        $this->assertMoney(1.2, $c['price_mad'], 'Coût + 50 % de marge');
        $this->assertSame('in_progress', AiDesign::find($p)['status']);
    }

    public function testEditsNeverOverwriteTheOriginal(): void
    {
        $this->configure();
        $p = AiDesign::create(['kind' => 'image', 'title' => 'Retouche']);
        $orig = AiDesign::storeAsset($p, self::png(300, 200), 'upload', ['label' => 'Photo client']);
        $path = AiDesign::assetPath($orig);
        $hash = hash_file('sha256', $path);

        $edit = AiJobs::run(AiJobs::dispatch(['operation' => 'image_edit', 'project_id' => $p, 'prompt' => AiPrompts::edit('enhance'), 'input_asset_ids' => [$orig]]));
        $this->assertSame('succeeded', $edit['status'], (string) $edit['error']);
        $cut = AiJobs::run(AiJobs::dispatch(['operation' => 'remove_bg', 'project_id' => $p, 'input_asset_ids' => [$orig]]));
        $this->assertSame('succeeded', $cut['status'], (string) $cut['error']);
        $up = AiJobs::run(AiJobs::dispatch(['operation' => 'upscale', 'project_id' => $p, 'input_asset_ids' => [$orig], 'params' => ['scale' => 2]]));
        $this->assertSame('succeeded', $up['status'], (string) $up['error']);

        $this->assertSame($hash, hash_file('sha256', $path), 'Fichier original intact');
        $cutAsset = AiJobs::view($cut)['assets'][0];
        $this->assertSame('edited', $cutAsset['kind']);
        $row = AiDesign::asset((int) $cutAsset['id']);
        $this->assertSame($orig, (int) $row['parent_id'], 'Le résultat garde le lien vers l\'original');
        $this->assertSame(1, (int) $row['has_alpha'], 'Détourage : PNG transparent');
        $this->assertSame(4, count(AiDesign::assets($p)), 'Original + 3 nouveaux fichiers');

        // Remplacer l'original = changer le fichier principal, l'ancien reste disponible
        AiDesign::setMain($p, (int) $cutAsset['id']);
        $this->assertSame((int) $cutAsset['id'], (int) AiDesign::find($p)['main_asset_id']);
        $this->assertNotNull(AiDesign::asset($orig), 'Original conservé');
        $this->assertThrows(fn() => AiDesign::deleteAsset((int) $cutAsset['id']), \DomainException::class, 'principal');

        // Source d'un autre projet refusée
        $other = AiDesign::create(['kind' => 'image']);
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'remove_bg', 'project_id' => $other, 'input_asset_ids' => [$orig]]), AiException::class, 'introuvable');
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'upscale', 'project_id' => $other]), AiException::class, 'image');
    }

    public function testCopywritingStructuredTextAndRefusal(): void
    {
        $this->configure();
        foreach (['fr' => 'Offre spéciale', 'ar' => 'عرض خاص'] as $lang => $expected) {
            $job = AiJobs::run(AiJobs::dispatch(['operation' => 'text', 'prompt' => AiPrompts::copy(['type' => 'social_caption', 'language' => $lang, 'tone' => 'friendly',
                'platform' => 'instagram', 'length' => 'short', 'n' => 3, 'brief' => 'Promotion cartes de visite']), 'system' => AiPrompts::copySystem(), 'schema' => AiPrompts::copySchema()]));
            $this->assertSame('succeeded', $job['status'], (string) $job['error']);
            $data = AiJobs::view($job)['data'];
            $this->assertCount(3, $data['variants'], '3 variantes en ' . $lang);
            $this->assertContains($expected, $data['variants'][0]['headline']);
        }
        $log = Database::instance()->fetch("SELECT * FROM ai_usage_logs WHERE operation = 'text' AND success = 1 ORDER BY id DESC LIMIT 1");
        $this->assertSame(812, (int) $log['input_tokens'], 'Jetons réels enregistrés');
        $this->assertMoney(round((812 * 4 + 431 * 20) / 1e6, 6), $log['actual_cost_usd'], 'Coût réel calculé sur l\'usage renvoyé');

        $brand = AiJobs::run(AiJobs::dispatch(['operation' => 'text', 'prompt' => AiPrompts::brand(['activity' => 'imprimerie', 'language' => 'fr']), 'schema' => AiPrompts::brandSchema()]));
        $this->assertSame('#2F4BA0', AiJobs::view($brand)['data']['palette'][0]['hex']);

        $refused = AiJobs::run(AiJobs::dispatch(['operation' => 'text', 'prompt' => 'REFUSE this request please']));
        $this->assertSame('failed', $refused['status'], 'Refus du modèle signalé, pas de résultat inventé');
        $this->assertContains('refusé', (string) $refused['error']);
        $this->assertSame(0, (int) Database::instance()->fetchColumn('SELECT success FROM ai_usage_logs WHERE job_id = ?', [(int) $refused['id']]));
    }

    public function testBudgetsAndDailyLimitsBlockBeforeCallingTheProvider(): void
    {
        $this->configure();
        $db = Database::instance();
        $before = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs');
        $spent = (float) $db->fetchColumn('SELECT COALESCE(SUM(cost_mad), 0) FROM ai_usage_logs WHERE created_at >= CURDATE()');
        Settings::set('ai_daily_budget_mad', $spent + 0.5, 'ai', 'decimal');
        $p = AiDesign::create(['kind' => 'generator']);
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'text_to_image', 'project_id' => $p, 'prompt' => 'Affiche', 'params' => ['n' => 2]]), AiException::class, 'Budget IA du jour');
        $this->assertSame($before, (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs'), 'Aucune tâche créée');
        Settings::set('ai_daily_budget_mad', 1000, 'ai', 'decimal');
        $n = (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_generation_jobs WHERE user_id = ? AND created_at >= CURDATE()', [Fixtures::userId('admin')]);
        Settings::set('ai_user_daily_jobs', $n, 'ai', 'int');
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'text', 'prompt' => 'Slogan']), AiException::class, 'Limite quotidienne');
        Settings::set('ai_user_daily_jobs', 500, 'ai', 'int');
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'text', 'prompt' => 'x']), AiException::class, 'trop court');
        $this->assertThrows(fn() => AiJobs::dispatch(['operation' => 'teleport', 'prompt' => 'xxxx']), AiException::class, 'inconnue');
    }

    public function testPrintCheckReportsRealResolution(): void
    {
        Settings::set('ai_min_dpi', 250, 'ai', 'int');
        $p = AiDesign::find(AiDesign::create(['kind' => 'design', 'format' => 'business_card', 'bleed_mm' => 3, 'dpi' => 300]));
        // 85 × 55 + 3 mm de chaque côté = 91 × 61 mm → 300 dpi = 1075 × 721 px
        $ok = AiDesign::asset(AiDesign::storeAsset((int) $p['id'], self::png(1075, 721), 'upload'));
        $r = AiDesign::printCheck($p, $ok);
        $this->assertSame(300, $r['effective_dpi'], 'Résolution effective au format fini');
        $this->assertSame('warning', $r['level'], 'RVB pour un projet CMJN : avertissement, jamais « converti »');
        $this->assertContains('Aucune conversion CMJN', json_encode($r['checks'], JSON_UNESCAPED_UNICODE));
        $low = AiDesign::asset(AiDesign::storeAsset((int) $p['id'], self::png(500, 335), 'upload'));
        $r = AiDesign::printCheck($p, $low);
        $this->assertSame('error', $r['level'], '139 dpi : erreur');
        $this->assertSame(139, $r['effective_dpi']);
        $rgb = AiDesign::find(AiDesign::create(['kind' => 'design', 'format' => 'business_card', 'color_mode' => 'rgb']));
        $this->assertSame('ready', AiDesign::printCheck($rgb, $ok)['level'], 'Fichier conforme : PRÊT');
    }

    public function testSceneVersionLockAndClientApprovalFlow(): void
    {
        $db = Database::instance();
        $customer = Fixtures::customer();
        $p = AiDesign::create(['kind' => 'design', 'format' => 'a5', 'customer_id' => $customer]);
        $scene = json_encode(['version' => '5.3.0', 'objects' => [['type' => 'textbox', 'text' => 'Bonjour']]]);
        $v1 = AiDesign::saveScene($p, $scene, 0);
        $this->assertSame(1, $v1);
        $this->assertThrows(fn() => AiDesign::saveScene($p, $scene, 0), \DomainException::class, 'Rechargez');
        $this->assertThrows(fn() => AiDesign::saveScene($p, '{"objects":[{"type":"image","src":"javascript:alert(1)"}]}', 1), \DomainException::class, 'refusé');
        $this->assertThrows(fn() => AiDesign::saveScene($p, '{"nope":1}', 1), \DomainException::class, 'illisible');

        $preview = AiDesign::storeAsset($p, self::png(400, 560), 'render');
        $vid = $db->insert('ai_design_versions', ['project_id' => $p, 'version_no' => 1, 'preview_asset_id' => $preview, 'scene' => $scene, 'created_by' => Fixtures::userId('admin')]);
        $url = AiDesign::send($p, $vid, 'whatsapp', '+212600000000');
        $this->assertMatches('#/a/[a-f0-9]{40}$#', $url, 'Lien sécurisé');
        $token = substr($url, -40);
        $share = AiDesign::resolveShare($token);
        $this->assertSame($vid, (int) $share['version']['id']);
        $this->assertSame(null, AiDesign::resolveShare(str_repeat('0', 40)), 'Jeton inconnu refusé');
        $this->assertSame('sent', AiDesign::find($p)['status']);

        $this->assertThrows(fn() => AiDesign::decide($p, $vid, 'changes_requested', 'Client', ''), \DomainException::class, 'modifications');
        AiDesign::decide($p, $vid, 'changes_requested', 'M. Alami', 'Logo plus grand', 'link', '10.0.0.1');
        $this->assertSame('changes', AiDesign::find($p)['status']);
        $this->assertThrows(fn() => AiDesign::decide($p, $vid, 'approved', 'M. Alami', ''), \DomainException::class, 'n\'attend plus');

        // V2 → approuvée → verrouillée
        AiDesign::saveScene($p, $scene, 1);
        $vid2 = $db->insert('ai_design_versions', ['project_id' => $p, 'version_no' => 2, 'preview_asset_id' => AiDesign::storeAsset($p, self::png(400, 560), 'render'),
            'scene' => $scene, 'created_by' => Fixtures::userId('admin')]);
        AiDesign::send($p, $vid2, 'link');
        AiDesign::decide($p, $vid2, 'approved', 'M. Alami', '', 'link', '10.0.0.1');
        $pp = AiDesign::find($p);
        $this->assertSame('approved', $pp['status']);
        $this->assertSame($vid2, (int) $pp['approved_version_id']);
        $this->assertNotNull($pp['locked_at'], 'Version approuvée verrouillée');
        $this->assertThrows(fn() => AiDesign::saveScene($p, $scene, (int) $pp['scene_version']), \DomainException::class, 'verrouillé');
        $this->assertThrows(fn() => AiDesign::send($p, $vid2, 'link'), \DomainException::class, 'verrouillé');
        $actions = array_column(AiDesign::approvals($p), 'action');
        foreach (['sent', 'changes_requested', 'approved', 'locked'] as $a) {
            $this->assertTrue(in_array($a, $actions, true), 'Historique : ' . $a);
        }
        $this->assertSame('10.0.0.1', $db->fetchColumn("SELECT ip_address FROM ai_design_approvals WHERE project_id = ? AND action = 'approved'", [$p]), 'IP du client conservée');

        // Production refusée sans lien commande ; déverrouillage motivé
        $this->assertThrows(fn() => AiDesign::toProduction($p, 'file'), \DomainException::class, 'Liez');
        $this->assertThrows(fn() => AiDesign::unlock($p, 'non'), \DomainException::class, 'motif');
        AiDesign::unlock($p, 'Le client ajoute un numéro de téléphone');
        $this->assertSame(null, AiDesign::find($p)['locked_at']);
    }

    public function testOrderLinkTemplatesDuplicateAndDelete(): void
    {
        $product = Fixtures::product(['product_type' => 'print_job', 'track_stock' => 0, 'stock' => 0]);
        $customer = Fixtures::customer();
        $order = ProductionService::save(null, ['customer_id' => $customer, 'title' => 'Flyers A5'],
            [['product_id' => $product, 'description' => 'Flyers', 'width' => 14.8, 'height' => 21, 'quantity' => 500]]);
        $p = AiDesign::fromOrder('production', $order);
        $pp = AiDesign::find($p);
        $this->assertSame($order, (int) $pp['production_order_id'], 'Lien ordre de production');
        $this->assertSame($customer, (int) $pp['customer_id'], 'Client repris');
        $this->assertSame(148.0, (float) $pp['width'], '14,8 cm → 148 mm');
        $this->assertSame(210.0, (float) $pp['height']);
        $this->assertThrows(fn() => AiDesign::fromOrder('production', 999999), \DomainException::class, 'introuvable');
        $this->assertThrows(fn() => AiDesign::toProduction($p, 'file'), \DomainException::class, 'approuvé');

        // Scène avec 2 images : la copie pointe vers ses propres fichiers (remplacement en une passe)
        $a1 = AiDesign::storeAsset($p, self::png(50, 50), 'upload');
        $a2 = AiDesign::storeAsset($p, self::png(60, 60), 'upload');
        $scene = json_encode(['objects' => [['type' => 'image', 'src' => 'ai/assets/' . $a1 . '/file'], ['type' => 'image', 'src' => 'ai/assets/' . $a2 . '/file']]], JSON_UNESCAPED_SLASHES);
        AiDesign::saveScene($p, $scene, 0);
        $copy = AiDesign::duplicate($p);
        $copyScene = (string) AiDesign::find($copy)['scene'];
        $ids = array_column(Database::instance()->fetchAll('SELECT id FROM ai_design_assets WHERE project_id = ? ORDER BY id', [$copy]), 'id');
        $this->assertCount(2, $ids);
        $this->assertContains('ai/assets/' . $ids[0] . '/file', $copyScene);
        $this->assertContains('ai/assets/' . $ids[1] . '/file', $copyScene);
        $this->assertNotContains('ai/assets/' . $a1 . '/file', $copyScene, 'Plus aucune référence aux fichiers du projet d\'origine');

        // Modèle autonome (images intégrées), utilisation, duplication
        $t = AiDesign::saveTemplate($p, ['name' => 'Flyer café', 'category' => 'flyer', 'tags' => 'café, ouverture', 'is_company' => 1]);
        $tpl = AiDesign::template($t);
        $this->assertContains('data:image/png;base64,', (string) $tpl['scene'], 'Images intégrées au modèle');
        $this->assertSame('flyer', $tpl['category']);
        $fromTpl = AiDesign::useTemplate($t, ['title' => 'Flyer client 2']);
        $this->assertSame(148.0, (float) AiDesign::find($fromTpl)['width'], 'Format du modèle repris');
        $this->assertSame(1, (int) Database::instance()->fetchColumn('SELECT uses FROM ai_design_templates WHERE id = ?', [$t]));
        $dup = AiDesign::duplicateTemplate($t);
        $this->assertContains('(copie)', AiDesign::template($dup)['name']);

        AiDesign::delete($copy);
        $this->assertThrows(fn() => AiDesign::find($copy), \DomainException::class, 'introuvable');
    }

    public function testResetGroupKeepsProvidersAndKeys(): void
    {
        $this->configure();
        AiDesign::create(['kind' => 'design']);
        $counts = ResetService::counts();
        $this->assertTrue($counts['ai']['rows'] > 0, 'Groupe « Assistant design IA » dans la remise à zéro');
        ResetService::run(['ai'], false);
        $db = Database::instance();
        $this->assertSame(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_design_projects'));
        $this->assertSame(0, (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_usage_logs'));
        $this->assertSame(4, (int) $db->fetchColumn('SELECT COUNT(*) FROM ai_providers WHERE api_key_enc IS NOT NULL'), 'Clés d\'API conservées');
        $this->assertTrue((int) $db->fetchColumn('SELECT COUNT(*) FROM ai_models') >= 12, 'Modèles conservés');
    }

    public function testFrenchAndArabicDictionariesCoverEveryKey(): void
    {
        $fr = require BASE_PATH . '/app/Lang/fr.php';
        $ar = require BASE_PATH . '/app/Lang/ar.php';
        $this->assertSame([], array_values(array_diff(array_keys($fr), array_keys($ar))), 'Mêmes clés en arabe');
        $missing = [];
        $src = '';
        foreach (array_merge(glob(BASE_PATH . '/app/Views/ai/*.php'), glob(BASE_PATH . '/app/Views/partials/ai_*.php'), [BASE_PATH . '/app/Controllers/AiController.php', BASE_PATH . '/app/Views/layouts/app.php']) as $f) {
            $src .= file_get_contents($f);
        }
        preg_match_all("/t\\('(ai\\.[a-zA-Z0-9_.\\-]*[a-z_])'[,)]/", $src, $m);
        $js = file_get_contents(BASE_PATH . '/assets/js/ai/common.js') . file_get_contents(BASE_PATH . '/assets/js/ai/studio.js') . file_get_contents(BASE_PATH . '/assets/js/ai/editor.js');
        preg_match_all("/\\bT\\('([a-z][a-zA-Z0-9_.\\-]*[a-z_])'[,)]/", $js, $j);
        foreach (array_unique(array_merge($m[1], array_map(static fn ($k) => 'ai.' . $k, $j[1]))) as $k) {
            if (!isset($fr[$k])) {
                $missing[] = $k;
            }
        }
        foreach (AiDesign::CATEGORIES as $c) { isset($fr['ai.cat.' . $c]) || $missing[] = 'ai.cat.' . $c; }
        foreach (AiDesign::STYLES as $c) { isset($fr['ai.style.' . $c]) || $missing[] = 'ai.style.' . $c; }
        foreach (array_keys(AiDesign::FORMATS) as $c) { isset($fr['ai.fmt.' . $c]) || $missing[] = 'ai.fmt.' . $c; }
        foreach (AiProviders::OPERATIONS as $c) { isset($fr['ai.op.' . $c]) || $missing[] = 'ai.op.' . $c; }
        foreach (AiPrompts::COPY_TYPES as $c) { isset($fr['ai.cw.type.' . $c]) || $missing[] = 'ai.cw.type.' . $c; }
        $this->assertSame([], $missing, 'Clés de traduction manquantes');
        Lang::use('ar');
        $this->assertSame('rtl', Lang::dir());
        $this->assertSame('مساعد التصميم بالذكاء الاصطناعي', t('ai.title'));
        Lang::use('fr');
        $this->assertSame('Assistant design IA', t('ai.title'));
    }
}
