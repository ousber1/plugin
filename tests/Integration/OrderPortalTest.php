<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Settings;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;
use App\Services\Portal\PortalCatalog;
use App\Services\Portal\PortalFiles;
use App\Services\Portal\PortalNotifier;
use App\Services\Portal\PortalOrders;
use App\Services\Portal\PortalPayments;
use App\Services\ProductionService;
use App\Services\Proof\ProofService;
use Tests\Fixtures;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * SMART ORDER PORTAL PRO : inscription, catalogue et estimation (moteur de prix POS), demande avec fichiers,
 * devis POS, accord du client → UN bon de commande, acompte déclaré puis vérifié (paiement POS),
 * production bloquée sans acompte et sans BAT, synchronisation des statuts, documents, isolation des clients.
 */
final class OrderPortalTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
        $this->db = Database::instance();
        Settings::set('portal_require_verification', false, 'portal', 'bool');
        Settings::set('portal_block_without_deposit', true, 'portal', 'bool');
        $this->db->query('DELETE FROM portal_activity_logs');
        PortalAuth::reset();
    }

    private function account(string $email, bool $verify = false): array
    {
        Settings::set('portal_require_verification', $verify, 'portal', 'bool');
        $r = PortalAuth::register(['full_name' => 'Yassine Client', 'company_name' => '', 'phone' => '0612345678', 'email' => $email,
            'password' => 'Portail#2026x', 'password_confirm' => 'Portail#2026x', 'lang' => 'fr', 'terms' => 1]);
        return PortalAuth::find($r['pc_id']) + ['_reg' => $r];
    }

    /** Produit en ligne lié à un produit POS vendu au m² (90 DH HT / m², TVA 20 %). */
    private function banner(): array
    {
        $unit = (int) $this->db->fetchColumn("SELECT id FROM units WHERE code = 'm2'");
        $pos = Fixtures::product(['unit_id' => $unit, 'selling_price' => 90, 'track_stock' => 0, 'stock' => 0, 'product_type' => 'service']);
        $p = PortalCatalog::product('banderole-bache', false);
        $this->db->query('UPDATE portal_products SET product_id = ?, is_active = 1 WHERE id = ?', [$pos, $p['id']]);
        return PortalCatalog::product('banderole-bache');
    }

    private function opt(array $p, string $code, int $index): array
    {
        foreach (PortalCatalog::fields((int) $p['id']) as $f) {
            if ($f['code'] === $code) {
                return [(int) $f['id'], (int) $f['options'][$index]['id']];
            }
        }
        throw new \RuntimeException('champ ' . $code);
    }

    public function testRegistrationLoginVerificationAndThrottling(): void
    {
        // Compte avec vérification : en attente tant que le lien n'est pas ouvert
        $pc = $this->account('verif.' . uniqid() . '@example.test', true);
        $this->assertSame('pending', $pc['status']);
        $this->assertThrows(fn() => PortalAuth::attempt($pc['email'], 'Portail#2026x'), \DomainException::class, 'confirm');
        $token = substr((string) $pc['_reg']['verify_url'], strrpos((string) $pc['_reg']['verify_url'], '/') + 1);
        $this->assertSame((int) $pc['id'], PortalAuth::verify($token));
        PortalAuth::attempt($pc['email'], 'Portail#2026x');
        $this->assertSame((int) $pc['id'], (int) PortalAuth::current()['id']);
        // Fiche client POS créée (pas de doublon : même e-mail → refus)
        $this->assertSame($pc['email'], $this->db->fetchColumn('SELECT email FROM customers WHERE id = ?', [$pc['customer_id']]));
        $this->assertThrows(fn() => $this->account($pc['email']), \DomainException::class, 'déjà');
        PortalAuth::logout();
        $this->assertSame(null, PortalAuth::current());
        // Mauvais mot de passe : refus neutre puis verrouillage après 5 essais
        for ($i = 0; $i < 5; $i++) {
            try {
                PortalAuth::attempt($pc['email'], 'mauvais');
            } catch (\DomainException) {
            }
        }
        $this->assertThrows(fn() => PortalAuth::attempt($pc['email'], 'Portail#2026x'), \DomainException::class, 'verrouill');
        // Rattachement d'une fiche client existante : vérification de l'adresse toujours exigée
        $email = 'existant.' . uniqid() . '@example.test';
        $cid = Fixtures::customer(['email' => $email]);
        $this->db->query('DELETE FROM portal_activity_logs');
        $linked = $this->account($email, false);
        $this->assertSame($cid, (int) $linked['customer_id']);
        $this->assertSame('pending', $linked['status']);
        $this->assertTrue($linked['_reg']['linked']);
        // Mot de passe oublié → lien à usage unique, active le compte
        $url = PortalAuth::forgot($email);
        $this->assertNotNull($url);
        PortalAuth::resetPassword(substr($url, strrpos($url, '/') + 1), 'Nouveau#2026x', 'Nouveau#2026x');
        PortalAuth::attempt($email, 'Nouveau#2026x');
        $this->assertSame($cid, (int) PortalAuth::current()['customer_id']);
        $this->assertThrows(fn() => PortalAuth::resetPassword(substr($url, strrpos($url, '/') + 1), 'Encore#2026x', 'Encore#2026x'), \DomainException::class);
        PortalAuth::logout();
    }

    public function testCatalogueAndEstimateUsePosPricing(): void
    {
        $this->assertTrue(count(PortalCatalog::categories()) >= 15);
        $p = $this->banner();
        $pc = $this->account('estim.' . uniqid() . '@example.test');
        [$fMat, $oMicro] = $this->opt($p, 'material', 1);      // +25 DH / m²
        [$fQual, $oHd] = $this->opt($p, 'quality', 1);          // +15 %
        [$fFin, $oEyelets] = $this->opt($p, 'finishing', 0);    // +8 DH / m²
        [$fDes, $oDesign] = $this->opt($p, 'design', 0);        // +150 DH fixe
        $e = PortalCatalog::estimate($p, ['qty' => 2, 'width' => 300, 'height' => 100,
            'f' => [$fMat => $oMicro, $fQual => $oHd, $fFin => $oEyelets, $fDes => [$oDesign]]], (int) $pc['customer_id']);
        $this->assertTrue($e['ok'], implode(' ', $e['errors']));
        // 3 m × 1 m × 2 = 6 m² ; base 90 × 6 = 540 ; options 25×6 + 15 % de 540 + 8×6 + 150 = 150 + 81 + 48 + 150 = 429
        $this->assertSame(6.0, $e['area_m2']);
        $this->assertSame(540.0, $e['base_total']);
        $this->assertSame(429.0, $e['options_total']);
        $this->assertSame(969.0, $e['ht']);
        $this->assertSame(1162.8, $e['ttc']);
        $this->assertSame('pos', $e['price_source']);
        // Prix client du POS (remise de la fiche client) appliqué automatiquement
        $this->db->query('INSERT INTO customer_prices (customer_id, product_id, price) VALUES (?, ?, 80)', [$pc['customer_id'], $p['product_id']]);
        $e2 = PortalCatalog::estimate($p, ['qty' => 1, 'width' => 100, 'height' => 100, 'f' => [$fMat => $oMicro, $fQual => $oHd, $fFin => $oEyelets]], (int) $pc['customer_id']);
        $this->assertSame(80.0, $e2['base_total']);
        // Validation : dimensions hors limites et champ obligatoire manquant
        $bad = PortalCatalog::estimate($p, ['qty' => 1, 'width' => 5, 'height' => 100, 'f' => []], (int) $pc['customer_id']);
        $this->assertTrue(!$bad['ok'] && count($bad['errors']) >= 3);
        // Produit sur devis : pas de prix
        $q = PortalCatalog::estimate(PortalCatalog::product('enseigne-lumineuse'), ['qty' => 1, 'width' => 200, 'height' => 80, 'f' => []], (int) $pc['customer_id'], false);
        $this->assertTrue($q['quote_only']);
        $this->assertSame(0.0, $q['ttc']);
        // Administration : catégorie, produit, champ et option créés sans code
        $cat = PortalCatalog::saveCategory(null, ['name_fr' => 'Test catégorie ' . uniqid(), 'is_active' => 1]);
        $prod = PortalCatalog::saveProduct(null, ['category_id' => $cat, 'name_fr' => 'Kakémono test', 'base_price' => 200, 'tax_rate' => 20, 'min_qty' => 1, 'is_active' => 1]);
        $field = PortalCatalog::saveField($prod, null, ['label_fr' => 'Pied', 'field_type' => 'radio', 'is_required' => 1]);
        $o = PortalCatalog::saveOption($field, null, ['label_fr' => 'Roll-up', 'price_mode' => 'fixed', 'price_value' => 100]);
        $kp = PortalCatalog::productById($prod);
        $e3 = PortalCatalog::estimate($kp, ['qty' => 2, 'f' => [$field => $o]], (int) $pc['customer_id']);
        $this->assertSame(500.0, $e3['ht']);
        PortalCatalog::delete('product', $prod);
        PortalCatalog::delete('category', $cat);
    }

    public function testFullOrderLifecycleOneSalesOrderPaymentsProductionGate(): void
    {
        $p = $this->banner();
        $pc = $this->account('cycle.' . uniqid() . '@example.test');
        PortalAuth::attempt($pc['email'], 'Portail#2026x');
        [$fMat, $oStd] = $this->opt($p, 'material', 0);
        [$fQual, $oStdQ] = $this->opt($p, 'quality', 0);
        [$fFin, $oEyelets] = $this->opt($p, 'finishing', 0);
        $cart = [['product_id' => $p['id'], 'qty' => 1, 'width' => 200, 'height' => 100, 'f' => [$fMat => $oStd, $fQual => $oStdQ, $fFin => $oEyelets], 'instructions' => 'Logo centré']];
        $out = PortalOrders::submit($pc, $cart, ['delivery_mode' => 'local', 'recipient' => 'Yassine', 'recipient_phone' => '0612345678',
            'delivery_address' => '12 rue des Imprimeurs', 'delivery_city' => 'Casablanca', 'notes' => 'Urgent pour samedi']);
        $r = PortalOrders::get($out['id']);
        $this->assertSame('submitted', $r['status']);
        $this->assertMatches('/^WEB-\d{4}-\d{5}$/', $r['number']);
        // 2 m² × 90 + 8 × 2 = 196 HT + livraison 30
        $this->assertSame(226.0, (float) $r['estimate_ht']);
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM portal_order_items WHERE request_id = ?', [$out['id']]));
        // Fichiers : PDF accepté avec analyse, contenu déguisé refusé, nouvelle version
        $item = $out['items'][0];
        $pdf = PdfFixture::file(['w' => 2000, 'h' => 1000]);
        $f1 = PortalFiles::store($out['id'], $item, $pdf, 'banderole.pdf', true, 'Version finale', null, false);
        $png = PdfFixture::png(300, 150, 72);
        $f2 = PortalFiles::store($out['id'], $item, $png, 'logo.png', true, null, null, false);
        $files = PortalFiles::files($out['id']);
        $this->assertCount(2, $files);
        $low = array_values(array_filter($files, static fn($f) => (int) $f['id'] === $f2))[0];
        $this->assertTrue(in_array('low_resolution', array_column($low['warnings'], 'code'), true), 'Résolution insuffisante signalée');
        $fake = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($fake, "<?php echo 'x';");
        $this->assertThrows(fn() => PortalFiles::store($out['id'], $item, $fake, 'image.png', true, null, null, false), \DomainException::class);
        $f3 = PortalFiles::store($out['id'], $item, $pdf, 'banderole-v2.pdf', true, null, $f1, false);
        $this->assertSame(2, (int) $this->db->fetchColumn('SELECT version_no FROM portal_order_files WHERE id = ?', [$f3]));
        $this->assertNotNull($this->db->fetchColumn('SELECT superseded_at FROM portal_order_files WHERE id = ?', [$f1]));
        $this->assertSame(hash_file('sha256', $pdf), $this->db->fetchColumn('SELECT sha256 FROM portal_order_files WHERE id = ?', [$f3]), 'Fichier jamais modifié');

        // La demande est visible au POS, le personnel prépare le devis (éditeur existant) et l'envoie
        $this->assertTrue((int) $this->db->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'portal_request' AND entity_id = ?", [$out['id']]) >= 1);
        $qid = PortalOrders::createQuotation($out['id']);
        $this->assertSame($qid, PortalOrders::createQuotation($out['id']), 'Pas de second devis');
        $q = $this->db->fetch('SELECT * FROM quotations WHERE id = ?', [$qid]);
        $this->assertSame('draft', $q['status']);
        $this->assertSame(30.0, (float) $q['transport_fees']);
        $this->assertSame(196.0, (float) $q['subtotal']);
        PortalOrders::sendQuote($out['id'], 50, 'Délai 48 h après accord');
        $r = PortalOrders::get($out['id']);
        $this->assertSame('quote_sent', $r['status']);
        $total = (float) $this->db->fetchColumn('SELECT total FROM quotations WHERE id = ?', [$qid]);
        $this->assertSame(round($total / 2, 2), (float) $r['deposit_required']);
        PortalOrders::markQuoteViewed($out['id']);
        $this->assertSame('awaiting_approval', PortalOrders::get($out['id'])['status']);

        // Un autre client ne voit ni la demande ni ses fichiers
        $intrus = $this->account('intrus.' . uniqid() . '@example.test');
        $this->assertSame(null, PortalOrders::forCustomer($r['tracking_token'], (int) $intrus['id']));
        $this->assertThrows(fn() => PortalOrders::decideQuote($out['id'], (int) $intrus['id'], 'accept', '', 'Intrus Nom'), \DomainException::class);

        // Accord du client : UN seul bon de commande, même en cas de double clic
        $so = PortalOrders::decideQuote($out['id'], (int) $pc['id'], 'accept', 'OK pour moi', 'Yassine Client');
        $so2 = PortalOrders::decideQuote($out['id'], (int) $pc['id'], 'accept', '', 'Yassine Client');
        $this->assertSame($so, $so2);
        $this->assertSame(1, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM sales_orders WHERE quotation_id = ?', [$qid]));
        $this->assertSame('converted', $this->db->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$qid]));
        $this->assertSame('awaiting_deposit', PortalOrders::get($out['id'])['status']);
        $this->assertSame(round($total / 2, 2), (float) $this->db->fetchColumn('SELECT deposit_required FROM sales_orders WHERE id = ?', [$so]));

        // Production bloquée tant que l'acompte n'est pas vérifié
        $this->assertThrows(fn() => PortalOrders::startProduction($out['id']), \DomainException::class, 'acompte');
        // Virement déclaré par le client : reste « déclaré », aucun paiement POS
        $pp = PortalPayments::declare($out['id'], (int) $pc['id'], round($total / 2, 2), 'transfer', 'VIR-889', 'Virement CIH', null);
        $s = PortalPayments::summary($out['id']);
        $this->assertSame(0.0, $s['paid']);
        $this->assertSame(round($total / 2, 2), $s['pending']);
        $this->assertSame('unpaid', $s['status']);
        $this->assertThrows(fn() => PortalPayments::declare($out['id'], (int) $pc['id'], $total, 'transfer', null, null, null), \DomainException::class);
        // Vérification par un employé → paiement POS + statut « Confirmée »
        $paymentId = PortalPayments::confirm($pp, 3, date('Y-m-d'), 'VIR-889');
        $this->assertTrue($paymentId > 0);
        $this->assertSame(round($total / 2, 2), (float) $this->db->fetchColumn('SELECT amount FROM payments WHERE id = ?', [$paymentId]));
        $this->assertThrows(fn() => PortalPayments::confirm($pp, 3, date('Y-m-d'), null), \DomainException::class);
        $s = PortalPayments::summary($out['id']);
        $this->assertSame('deposit_paid', $s['status']);
        $this->assertSame(round($total - $total / 2, 2), $s['balance']);
        $this->assertSame('confirmed', PortalOrders::get($out['id'])['status']);

        // Lancement : ordre de production POS + fichiers du client transmis
        $po = PortalOrders::startProduction($out['id']);
        $this->assertSame($po, PortalOrders::startProduction($out['id']));
        $this->assertSame($so, (int) $this->db->fetchColumn('SELECT sales_order_id FROM production_orders WHERE id = ?', [$po]));
        $sent = $this->db->fetchAll("SELECT original_name FROM production_files WHERE production_order_id = ? AND file_type = 'artwork' ORDER BY original_name", [$po]);
        $this->assertSame(['banderole-v2.pdf', 'logo.png'], array_column($sent, 'original_name'), 'Fichiers courants transmis (pas la version remplacée)');
        $this->assertSame('design', PortalOrders::get($out['id'])['status']);

        // BAT exigé : la fabrication reste bloquée tant que le client n'a pas approuvé
        $this->assertThrows(fn() => ProductionService::setStatus($po, 'production'), \DomainException::class, 'BAT');
        $proof = ProofService::create(['production_order_id' => $po, 'title' => 'Banderole', 'category' => 'large_format']);
        ProofService::addFile($proof, PdfFixture::file(['w' => 2000, 'h' => 1000]), 'bat.pdf', false);
        ProofService::publish($proof);
        ProofService::send($proof, false);
        $this->assertSame('proof_sent', PortalOrders::get($out['id'])['status']);
        $this->assertCount(1, PortalOrders::proofs(PortalOrders::get($out['id'])));
        $v = ProofService::get($proof);
        ProofService::decide($proof, (int) $v['current_version_id'], 'approved', ['name' => 'Yassine Client', 'confirm' => true,
            'statement_shown' => ProofService::statement('fr'), 'method' => 'portal', 'ip' => '203.0.113.5']);
        $this->assertSame('approved_production', PortalOrders::get($out['id'])['status']);

        // Avancement de l'OF → suivi en ligne
        ProductionService::setStatus($po, 'production');
        $this->assertSame('production', PortalOrders::get($out['id'])['status']);
        ProductionService::setStatus($po, 'quality_control');
        ProductionService::setStatus($po, 'ready');
        $this->assertSame('ready', PortalOrders::get($out['id'])['status']);
        $hist = PortalOrders::history($out['id'], true);
        $this->assertTrue(count($hist) >= 9);
        $this->assertSame(['submitted', 'awaiting_quote', 'quote_sent', 'awaiting_approval', 'awaiting_deposit', 'confirmed', 'design', 'proof_sent', 'approved_production', 'production', 'quality_control', 'ready'],
            array_column($hist, 'to_status'));

        // Livraison saisie par l'équipe
        PortalOrders::updateDelivery($out['id'], ['delivery_status' => 'shipped', 'carrier' => 'Amana', 'carrier_reference' => 'AM123']);
        $this->assertSame('out_for_delivery', PortalOrders::get($out['id'])['status']);

        // Documents téléchargeables : devis, bon de commande, reçu ; jamais un autre document
        $docs = PortalOrders::documents(PortalOrders::get($out['id']));
        $types = array_column($docs, 'type');
        $this->assertTrue(in_array('quotation', $types, true), 'quotation');
        $this->assertTrue(in_array('sales_order', $types, true), 'sales_order');
        $this->assertTrue(in_array('payment', $types, true), 'payment');
        $this->assertTrue(PortalOrders::canDownload(PortalOrders::get($out['id']), 'quotation', $qid));
        $this->assertTrue(!PortalOrders::canDownload(PortalOrders::get($out['id']), 'quotation', $qid + 1000));

        // Notifications : journalisées une seule fois par événement et par canal
        $n = $this->db->fetchAll('SELECT event, channel, COUNT(*) c FROM portal_notifications WHERE request_id = ? GROUP BY dedup_key, channel HAVING c > 1', [$out['id']]);
        $this->assertCount(0, $n);
        $events = array_column($this->db->fetchAll("SELECT DISTINCT event FROM portal_notifications WHERE request_id = ? AND channel = 'inapp'", [$out['id']]), 'event');
        foreach (['request_received', 'quote_ready', 'deposit_required', 'payment_received', 'proof_ready', 'proof_approved', 'production_started', 'ready', 'dispatched'] as $ev) {
            $this->assertTrue(in_array($ev, $events, true), $ev);
        }
        $before = (int) $this->db->fetchColumn('SELECT COUNT(*) FROM portal_notifications WHERE request_id = ?', [$out['id']]);
        PortalNotifier::event($out['id'], 'request_received');
        $this->assertSame($before, (int) $this->db->fetchColumn('SELECT COUNT(*) FROM portal_notifications WHERE request_id = ?', [$out['id']]), 'Pas de doublon');
        $kpi = PortalOrders::kpis();
        $this->assertTrue($kpi['online_sales'] > 0 && $kpi['conversion'] > 0);
        PortalAuth::logout();
    }

    public function testQuoteRejectClarifyCancelAndPaymentReject(): void
    {
        $p = PortalCatalog::product('cartes-de-visite');
        $pc = $this->account('refus.' . uniqid() . '@example.test');
        $fields = PortalCatalog::fields((int) $p['id']);
        $f = [];
        foreach ($fields as $fl) {
            if ($fl['field_type'] !== 'checkbox') {
                $f[$fl['id']] = $fl['options'][0]['id'];
            }
        }
        $cart = [['product_id' => $p['id'], 'qty' => 500, 'f' => $f]];
        // Quantité minimale contrôlée côté serveur
        $this->assertThrows(fn() => PortalOrders::submit($pc, [['product_id' => $p['id'], 'qty' => 10, 'f' => $f]], []), \DomainException::class);
        $a = PortalOrders::submit($pc, $cart, ['delivery_mode' => 'pickup']);
        PortalOrders::createQuotation($a['id']);
        PortalOrders::sendQuote($a['id'], 0, null);
        // Demande de précisions → retour « en attente de devis », message enregistré
        PortalOrders::decideQuote($a['id'], (int) $pc['id'], 'clarify', 'Pouvez-vous ajouter le verso ?');
        $this->assertSame('awaiting_quote', PortalOrders::get($a['id'])['status']);
        $this->assertCount(1, PortalOrders::messages($a['id']));
        PortalOrders::sendQuote($a['id'], 0, 'Verso ajouté');
        // Refus → devis refusé au POS, demande annulée
        PortalOrders::decideQuote($a['id'], (int) $pc['id'], 'reject', 'Trop cher');
        $r = PortalOrders::get($a['id']);
        $this->assertSame('cancelled', $r['status']);
        $this->assertSame('refused', $this->db->fetchColumn('SELECT status FROM quotations WHERE id = ?', [$r['quotation_id']]));
        // Sans acompte (0 %) : accord → directement « confirmée » ; paiement déclaré puis refusé
        $b = PortalOrders::submit($pc, $cart, ['delivery_mode' => 'pickup']);
        PortalOrders::createQuotation($b['id']);
        PortalOrders::sendQuote($b['id'], 0, null);
        PortalOrders::decideQuote($b['id'], (int) $pc['id'], 'accept', '', 'Yassine Client');
        $this->assertSame('confirmed', PortalOrders::get($b['id'])['status']);
        $pp = PortalPayments::declare($b['id'], (int) $pc['id'], 50, 'transfer', 'X1', null, null);
        PortalPayments::reject($pp, 'Virement introuvable sur le relevé');
        $this->assertSame('rejected', $this->db->fetchColumn('SELECT status FROM portal_payments WHERE id = ?', [$pp]));
        $this->assertSame(0.0, PortalPayments::paid($b['id']));
        // Annulation par le client impossible après l'accord ; possible avant
        $this->assertThrows(fn() => PortalOrders::cancelByCustomer($b['id'], (int) $pc['id'], 'non'), \DomainException::class);
        $c = PortalOrders::submit($pc, $cart, ['delivery_mode' => 'pickup']);
        PortalOrders::cancelByCustomer($c['id'], (int) $pc['id'], 'Plus besoin');
        $this->assertSame('cancelled', PortalOrders::get($c['id'])['status']);
        // Statut manuel : motif obligatoire pour annuler
        $d = PortalOrders::submit($pc, $cart, ['delivery_mode' => 'pickup']);
        $this->assertThrows(fn() => PortalOrders::setStatus($d['id'], 'cancelled', 'staff', ''), \DomainException::class);
        PortalOrders::setStatus($d['id'], 'awaiting_quote', 'staff', 'Note interne', 'Nous étudions votre demande');
        $h = PortalOrders::history($d['id'], true);
        $this->assertSame('Note interne', end($h)['internal_note']);
        // Relance automatique du devis sans réponse
        PortalOrders::createQuotation($d['id']);
        PortalOrders::sendQuote($d['id'], 30, null);
        $this->db->query("UPDATE portal_order_status_history SET created_at = NOW() - INTERVAL 3 DAY WHERE request_id = ? AND to_status = 'quote_sent'", [$d['id']]);
        PortalNotifier::runDue();
        $this->assertSame(1, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM portal_notifications WHERE request_id = ? AND event = 'quote_reminder' AND channel = 'inapp'", [$d['id']]));
        PortalNotifier::runDue();
        $this->assertSame(1, (int) $this->db->fetchColumn("SELECT COUNT(*) FROM portal_notifications WHERE request_id = ? AND event = 'quote_reminder' AND channel = 'inapp'", [$d['id']]));
        $this->assertSame(1, (int) PortalOrders::customerStats((int) $pc['id'])['pending_quotes'] >= 1 ? 1 : 0);
        $this->assertTrue(Portal::timelineIndex('ready') > Portal::timelineIndex('production'));
    }

    public function testStaffInvitationAndDisable(): void
    {
        $email = 'invite.' . uniqid() . '@example.test';
        $cid = Fixtures::customer(['email' => '']);
        $url = PortalAuth::invite($cid, $email, (int) Fixtures::userId('admin'));
        $pc = $this->db->fetch('SELECT * FROM portal_customers WHERE customer_id = ?', [$cid]);
        $this->assertSame('pending', $pc['status']);
        $this->assertSame($email, $this->db->fetchColumn('SELECT email FROM customers WHERE id = ?', [$cid]), 'Adresse reprise sur la fiche client vide');
        PortalAuth::resetPassword(substr($url, strrpos($url, '/') + 1), 'Invite#2026x', 'Invite#2026x');
        PortalAuth::attempt($email, 'Invite#2026x');
        $this->assertNotNull(PortalAuth::current());
        PortalAuth::setStatus((int) $pc['id'], 'disabled');
        PortalAuth::reset();
        $this->assertSame(null, PortalAuth::current(), 'Sessions révoquées');
        $this->assertThrows(fn() => PortalAuth::attempt($email, 'Invite#2026x'), \DomainException::class);
    }
}
