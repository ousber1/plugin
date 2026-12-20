<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Settings;
use App\Services\Proof\ProofService;
use App\Services\Stationery\StationeryCarnet;
use App\Services\Stationery\StationeryCatalog;
use App\Services\Stationery\StationeryCosting;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryImposition;
use App\Services\Stationery\StationeryLayout;
use App\Services\Stationery\StationeryNumbering;
use App\Services\Stationery\StationeryPortal;
use App\Services\Stationery\StationeryPreflight;
use App\Services\Stationery\StationeryProfiles;
use App\Services\Stationery\StationeryReports;
use App\Services\Stationery\StationerySvg;
use App\Services\Stationery\StationeryTemplates;
use App\Services\Stationery\StationeryWorkflow;
use Tests\Fixtures;
use Tests\TestCase;

/**
 * SMART STATIONERY & DOCUMENT DESIGNER : catalogue et modèles de base, profils de marque, création → BAT → accord
 * client → commande POS unique → production avec checklist, carnet NCR (calcul, PDF numéroté), numérotation sans
 * doublon, règle médicale, coûts aux tarifs POS, portail B2B isolé, rapports.
 */
final class StationeryTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        $this->db = Database::instance();
        Settings::set('st_require_medical_verification', true, 'stationery', 'bool');
        Settings::set('st_portal_enabled', true, 'stationery', 'bool');
        StationeryTemplates::ensureStarter();
    }

    private function profile(int $customer, array $o = []): int
    {
        return StationeryProfiles::save(null, $customer, $o + ['company_name' => 'Atlas Négoce SARL', 'company_name_ar' => 'أطلس للتجارة', 'address' => '12 Bd Zerktouni',
            'city' => 'Casablanca', 'phone' => '0522000000', 'email' => 'contact@atlas.test', 'ice' => '001234567000089', 'if_number' => '1234567', 'rc' => '98765']);
    }

    private function tpl(string $code): int
    {
        return (int) $this->db->fetchColumn('SELECT id FROM stationery_templates WHERE code = ?', [$code]);
    }

    private function approve(int $designId): void
    {
        $d = StationeryDesigns::get($designId);
        $pv = (int) $this->db->fetchColumn('SELECT proof_version_id FROM stationery_design_versions WHERE design_id = ? AND proof_version_id IS NOT NULL ORDER BY id DESC LIMIT 1', [$designId]);
        ProofService::decide((int) $d['proof_id'], $pv, 'approved', ['name' => 'Karim Client', 'confirm' => true, 'statement_shown' => ProofService::statement('fr'),
            'method' => 'portal', 'ip' => '203.0.113.9', 'contact' => '0600000000']);
    }

    public function testCatalogStartersAndBrandProfiles(): void
    {
        $this->assertTrue(count(StationeryCatalog::types()) >= 40, 'au moins 40 types de documents');
        $this->assertTrue((int) $this->db->fetchColumn('SELECT COUNT(*) FROM stationery_templates WHERE is_starter = 1') >= 60, 'modèles de base créés');
        foreach (['A4', 'A5', 'A6', 'A3', 'Letter', 'DL', 'C5', 'C4'] as $f) {
            $this->assertTrue(isset(StationeryCatalog::FORMATS[$f]), $f);
        }
        $c = Fixtures::customer(['company_name' => 'Atlas Négoce']);
        $p1 = $this->profile($c);
        $p2 = $this->profile($c, ['label' => 'Agence Agadir', 'city' => 'Agadir', 'is_default' => 1]);
        $this->assertCount(2, StationeryProfiles::forCustomer($c));
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT is_default FROM stationery_customer_profiles WHERE id = ?', [$p2]), 'un seul profil par défaut');
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT is_default FROM stationery_customer_profiles WHERE id = ?', [$p1]));
        $this->assertThrows(fn() => $this->profile($c, ['ice' => '123']), \DomainException::class, 'ICE');
        $this->assertThrows(fn() => $this->profile($c, ['email' => 'pas-un-email']), \DomainException::class);
        $v = StationeryProfiles::values(StationeryProfiles::find($p1), null);
        $this->assertSame('Atlas Négoce SARL', $v['company_name']);
        $this->assertSame('001234567000089', $v['company_ice']);
        // Pré-remplissage depuis la fiche POS (pas de double saisie)
        $this->assertSame('Atlas Négoce', StationeryProfiles::fromCustomer($c)['company_name']);
    }

    public function testDesignProofApprovalOrderAndProductionGate(): void
    {
        $c = Fixtures::customer(['company_name' => 'Riad Zitoun']);
        $pid = $this->profile($c, ['company_name' => 'Riad Zitoun']);
        $did = StationeryDesigns::create(['customer_id' => $c, 'profile_id' => $pid, 'template_id' => $this->tpl('starter_invoice_book'), 'quantity' => 2]);
        $d = StationeryDesigns::get($did);
        $this->assertSame('draft', $d['status']);
        $this->assertMatches('/^PAP-\d{4}-\d+$/', $d['number']);
        // Carnet NCR 3 exemplaires, 2 carnets de 25 jeux
        $spec = StationeryCarnet::save($did, ['books' => 2, 'sets_per_book' => 25, 'copies_per_set' => 3, 'ncr' => 1, 'perforation' => 'line', 'binding' => 'glued_head']);
        $this->assertCount(3, $spec['copies']);
        $this->assertSame('Copie 2', $spec['copies'][2]['label']);
        $nid = StationeryNumbering::create(['name' => 'Factures Riad ' . uniqid(), 'customer_id' => $c, 'prefix' => 'FA-', 'digits' => 6, 'start_number' => 1]);
        StationeryDesigns::update($did, ['numbering_id' => $nid, 'paper_id' => 1]);
        $d = StationeryDesigns::get($did);
        $calc = StationeryCarnet::calculate($d['layout'], StationeryCarnet::spec($did), (int) $d['quantity'], StationeryCarnet::paper(1), 0);
        $this->assertSame(50, (int) $calc['sets'], '2 carnets × 25 jeux');
        $this->assertSame(150, (int) $calc['leaves'], '50 jeux × 3 exemplaires');
        // Coût calculé depuis les tarifs POS ; prix ≥ coût
        $cost = StationeryCosting::compute($d, $d['layout'], StationeryCarnet::spec($did), ['margin' => 40]);
        $this->assertTrue($cost['total_cost'] > 0 && $cost['final_price'] > $cost['total_cost'], 'prix > coût');
        $this->assertTrue(in_array('ncr', array_column($cost['lines'], 'key'), true), 'papier autocopiant compté');
        StationeryCosting::save($did, $cost, ['margin' => 40]);
        $this->assertMoney($cost['final_price'], StationeryDesigns::get($did)['price_ht']);
        // Pas de commande sans accord client
        $this->assertThrows(fn() => StationeryWorkflow::order($did), \DomainException::class);
        $sent = StationeryWorkflow::sendProof($did, false);
        $this->assertNotNull($sent['url']);
        $this->assertSame('waiting_approval', StationeryDesigns::get($did)['status']);
        $this->assertThrows(fn() => StationeryWorkflow::order($did), \DomainException::class);
        $this->approve($did);
        $d = StationeryDesigns::get($did);
        $this->assertSame('approved', $d['status']);
        $this->assertNotNull($d['approved_version_id']);
        // Une version approuvée est figée (empreinte)
        $v = StationeryDesigns::version($did, (int) $d['approved_version_id']);
        $this->assertSame(64, strlen((string) $v['checksum']));
        // Réservation de la plage : 50 numéros, partagés par les 3 exemplaires d'un jeu
        $r = StationeryNumbering::reserve($nid, 50, null, $did, 'test');
        $this->assertSame('FA-000001', $r['first_code']);
        $this->assertSame('FA-000050', $r['last_code']);
        $res = StationeryWorkflow::order($did);
        $this->assertNotNull($res['sales_order_number']);
        $this->assertNotNull($res['production_number']);
        $this->assertThrows(fn() => StationeryWorkflow::order($did), \DomainException::class, 'déjà');
        $d = StationeryDesigns::get($did);
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM sales_orders WHERE id = ?', [$d['sales_order_id']]));
        // PDF d'impression : 50 jeux × 3 exemplaires = 150 pages au format exact
        $pdf = StationeryDesigns::pdf($d, 'print');
        $this->assertSame(150, $pdf['pages']);
        $this->assertContains('/TrimBox', $pdf['pdf']);
        // Impression impossible sans la checklist
        $this->assertThrows(fn() => StationeryWorkflow::production($d, 'printing'), \DomainException::class);
        foreach (['size', 'customer_info', 'numbering', 'paper'] as $k) {
            StationeryDesigns::toggleCheck($did, $k, true);
        }
        StationeryWorkflow::production(StationeryDesigns::get($did), 'printing');
        $this->assertSame('printing', StationeryDesigns::get($did)['status']);
        // Recommande en un clic : nouvelle création liée, sans nouvelle commande
        $re = StationeryDesigns::reorder($did, 4);
        $this->assertTrue($re !== $did);
        $this->assertSame(0, (int) $this->db->fetchColumn('SELECT COALESCE(sales_order_id, 0) FROM stationery_designs WHERE id = ?', [$re]));
    }

    public function testNumberingHasNoDuplicatesAndDetectsGaps(): void
    {
        $c = Fixtures::customer();
        $nid = StationeryNumbering::create(['name' => 'Bons ' . uniqid(), 'customer_id' => $c, 'prefix' => 'BC-', 'digits' => 4, 'start_number' => 1, 'reset_rule' => 'yearly']);
        $this->assertMatches('/^BC-\d{4}-0001$/', StationeryNumbering::preview($nid, 1)[0]);
        $a = StationeryNumbering::reserve($nid, 100);
        $b = StationeryNumbering::reserve($nid, 100);
        $this->assertSame((int) $a['last_number'] + 1, (int) $b['first_number'], 'plages contiguës');
        // Plage manuelle qui chevauche → refus
        $this->assertThrows(fn() => StationeryNumbering::reserve($nid, 10, 150), \DomainException::class);
        // Plage manuelle plus loin → trou signalé
        StationeryNumbering::reserve($nid, 10, 500);
        $rep = StationeryNumbering::report($nid);
        $this->assertSame(0, (int) $rep['duplicates']);
        $this->assertCount(0, $rep['overlaps']);
        $this->assertCount(1, $rep['gaps']);
        $this->assertSame(299, $rep['gaps'][0]['count']);
        StationeryNumbering::cancel((int) $b['id'], 'Erreur de quantité');
        $this->assertSame(200, (int) StationeryNumbering::report($nid)['cancelled'] + 100);
        // Les numéros annulés ne sont jamais réattribués
        $next = StationeryNumbering::reserve($nid, 5);
        $this->assertTrue((int) $next['first_number'] > 200);
        $this->assertThrows(fn() => StationeryNumbering::create(['name' => 'X', 'reset_rule' => 'yearly', 'pattern' => '{prefix}{n}']), \DomainException::class);
    }

    public function testMedicalDocumentsRequireVerifiedProfessional(): void
    {
        $c = Fixtures::customer(['company_name' => 'Cabinet Dr Test']);
        $pid = $this->profile($c, ['company_name' => 'Cabinet Dr Test', 'is_medical' => 1, 'medical_title' => 'Dr Salma Test', 'medical_specialty' => 'Pédiatrie', 'medical_registration' => 'OM-12345']);
        $rx = $this->tpl('starter_prescription');
        $this->assertThrows(fn() => StationeryDesigns::create(['customer_id' => $c, 'profile_id' => $pid, 'template_id' => $rx]), \DomainException::class);
        // Données médicales jamais imprimées sans vérification
        $this->assertSame('', StationeryProfiles::values(StationeryProfiles::find($pid), null)['medical_registration']);
        $this->assertThrows(fn() => StationeryProfiles::verifyMedical($pid, 'x'), \DomainException::class);
        StationeryProfiles::verifyMedical($pid, 'Carte de l’Ordre OM-12345 présentée');
        $did = StationeryDesigns::create(['customer_id' => $c, 'profile_id' => $pid, 'template_id' => $rx]);
        $this->assertSame('OM-12345', StationeryDesigns::values(StationeryDesigns::get($did))['medical_registration']);
        // Toute modification des données médicales annule la vérification
        StationeryProfiles::save($pid, $c, ['company_name' => 'Cabinet Dr Test', 'is_medical' => 1, 'medical_title' => 'Dr Salma Test', 'medical_specialty' => 'Pédiatrie',
            'medical_registration' => 'OM-99999']);
        $this->assertFalse(StationeryProfiles::medicalVerified(StationeryProfiles::find($pid)));
        $this->assertThrows(fn() => StationeryDesigns::create(['customer_id' => $c, 'profile_id' => $pid, 'template_id' => $rx]), \DomainException::class);
        // Le contrôle bloque l'envoi du BAT d'une création médicale devenue non vérifiée
        $dd = StationeryDesigns::get($did);
        $issues = array_column(StationeryPreflight::check($dd, $dd['layout'], StationeryDesigns::values($dd), $dd['profile'])['issues'], 'code');
        $this->assertTrue(in_array('medical_unverified', $issues, true));
    }

    public function testLayoutSvgPreflightAndImposition(): void
    {
        $c = Fixtures::customer();
        $pid = $this->profile($c);
        $did = StationeryDesigns::create(['customer_id' => $c, 'profile_id' => $pid, 'template_id' => $this->tpl('starter_business_card'), 'quantity' => 500]);
        $d = StationeryDesigns::get($did);
        $this->assertSame(85.0, (float) $d['layout']['page']['w']);
        // Mise en page validée côté serveur (éléments inconnus ignorés, champs limités)
        $bad = $d['layout'];
        $bad['pages'][0]['elements'][] = ['id' => 'zz', 'type' => 'script', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10];
        $this->assertCount(count($d['layout']['pages'][0]['elements']), StationeryLayout::normalize($bad)['pages'][0]['elements']);
        // Texte arabe et champ dynamique
        $lay = $d['layout'];
        $lay['pages'][0]['elements'][] = ['id' => 'ar1', 'type' => 'text', 'x' => 5, 'y' => 40, 'w' => 60, 'h' => 8, 'props' => ['text' => '{{company_name_ar}}', 'size' => 9, 'dir' => 'rtl']];
        $ver = StationeryDesigns::saveLayout($did, $lay, (int) $d['version']);
        $this->assertThrows(fn() => StationeryDesigns::saveLayout($did, $lay, (int) $d['version']), \DomainException::class);
        $d = StationeryDesigns::get($did);
        $this->assertSame($ver, (int) $d['version']);
        $svg = StationerySvg::render($d['layout'], 0, StationeryDesigns::values($d), StationeryProfiles::company($d['profile']), true);
        $this->assertContains('width="91mm"', $svg);
        $this->assertContains('أطلس للتجارة', $svg);
        $this->assertNotContains('<script', $svg);
        $pf = StationeryPreflight::check($d, $d['layout'], StationeryDesigns::values($d), $d['profile']);
        $this->assertSame(0, $pf['errors']);
        $imp = StationeryImposition::run($did, ['sheet' => 'SRA3', 'order' => 'cut_stack']);
        $this->assertTrue($imp['per_sheet'] >= 20, 'au moins 20 cartes par SRA3');
        $this->assertTrue(is_file($imp['path']));
    }

    public function testPortalIsolationPermissionsAndConversion(): void
    {
        $ca = Fixtures::customer(['company_name' => 'Client A']);
        $cb = Fixtures::customer(['company_name' => 'Client B']);
        $this->profile($ca, ['company_name' => 'Client A']);
        $pcA = ['id' => null, 'customer_id' => $ca];
        $pcB = ['id' => null, 'customer_id' => $cb];
        // Modèle propre au client A : invisible pour B
        $own = StationeryTemplates::duplicate($this->tpl('starter_letterhead'));
        $this->db->update('stationery_templates', ['customer_id' => $ca, 'portal_visible' => 1], 'id = :id', ['id' => $own]);
        $this->assertTrue(in_array($own, array_map('intval', array_column(StationeryPortal::templates($ca), 'id')), true));
        $this->assertFalse(in_array($own, array_map('intval', array_column(StationeryPortal::templates($cb), 'id')), true));
        $this->assertThrows(fn() => StationeryPortal::template($cb, $own), \DomainException::class);
        // Modèles médicaux masqués aux clients non vérifiés
        $this->assertFalse(in_array($this->tpl('starter_prescription'), array_map('intval', array_column(StationeryPortal::templates($ca), 'id')), true));
        $req = StationeryPortal::submit($pcA, ['kind' => 'template', 'template_id' => $own, 'quantity' => 500, 'fields' => []]);
        $this->assertMatches('/^PAPW-/', $req['number']);
        // B ne voit ni n'annule la demande de A
        $this->assertCount(0, StationeryPortal::requests($cb));
        $this->assertThrows(fn() => StationeryPortal::cancel($req['id'], $cb), \DomainException::class);
        // Droits : commande désactivée → refus
        StationeryPortal::setPermissions($cb, ['can_order' => 0, 'can_custom' => 1, 'can_reorder' => 1], null);
        $this->assertThrows(fn() => StationeryPortal::submit($pcB, ['kind' => 'template', 'template_id' => $this->tpl('starter_letterhead'), 'quantity' => 10]),
            \DomainException::class);
        $this->assertThrows(fn() => StationeryPortal::submit($pcB, ['kind' => 'custom', 'document_type_id' => (int) StationeryCatalog::type((int) $this->db->fetchColumn(
            "SELECT id FROM stationery_document_types WHERE code = 'letterhead'"))['id'], 'quantity' => 10, 'notes' => '']), \DomainException::class);
        // Conversion en création (une seule fois)
        $did = StationeryPortal::convert($req['id']);
        $this->assertSame($ca, (int) StationeryDesigns::get($did)['customer_id']);
        $this->assertThrows(fn() => StationeryPortal::convert($req['id']), \DomainException::class);
        $this->assertThrows(fn() => StationeryPortal::design($cb, $did), \DomainException::class);
        $this->assertCount(0, array_filter(StationeryPortal::designs($cb), static fn($x) => (int) $x['id'] === $did));
        $this->assertThrows(fn() => StationeryPortal::proofLink($cb, $did), \DomainException::class);
    }

    public function testReportsAndCsvAreSafe(): void
    {
        [$from, $to] = StationeryReports::period(null, null);
        foreach (StationeryReports::REPORTS as $kind) {
            $r = StationeryReports::report($kind, $from, $to);
            $this->assertTrue(isset($r['columns']['label']), $kind);
        }
        $k = StationeryReports::kpis();
        $this->assertTrue(isset($k['total'], $k['sales'], $k['profit'], $k['top_types']));
        $csv = StationeryReports::csv(['columns' => ['label' => 'Client', 'v' => 'Valeur'], 'rows' => [['label' => '=HYPERLINK("http://x")', 'v' => 3]], 'totals' => null]);
        $this->assertNotContains(';=HYPERLINK', "\n" . $csv);
        $this->assertContains("'=HYPERLINK", $csv);
    }
}
