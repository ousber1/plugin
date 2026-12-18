<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Lang;
use App\Services\ProductionService;
use App\Services\Proof\ProofAudit;
use App\Services\Proof\ProofCertificate;
use App\Services\Proof\ProofFiles;
use App\Services\Proof\ProofNotifier;
use App\Services\Proof\ProofPortal;
use App\Services\Proof\ProofService;
use Tests\Fixtures;
use Tests\PdfFixture;
use Tests\TestCase;

/**
 * CLIENT PROOF APPROVAL PRO : création depuis un ordre, versions figées (SHA-256), lien sécurisé,
 * annotations, révisions, refus d'une version dépassée, approbation + certificat, détection d'altération,
 * blocage de la production, remplacement d'un fichier approuvé, dérogation, expiration, journal chaîné.
 */
final class ClientProofTest extends TestCase
{
    public function setUp(): void
    {
        Fixtures::actingAs('admin');
        Lang::use('fr');
    }

    private function order(): array
    {
        $customer = Fixtures::customer(['email' => 'client.bat@example.test']);
        $order = ProductionService::save(null, ['customer_id' => $customer, 'title' => 'Cartes de visite', 'priority' => 'normal'],
            [['description' => 'Carte 85x55', 'width' => 8.5, 'height' => 5.5, 'quantity' => 1000]]);
        return [$customer, $order];
    }

    private function addPdf(int $proofId, array $o = ['w' => 85, 'h' => 55]): int
    {
        return ProofService::addFile($proofId, PdfFixture::file($o), 'carte.pdf', false);
    }

    private function approve(int $id, int $versionId, array $extra = []): int
    {
        return ProofService::decide($id, $versionId, 'approved', $extra + ['name' => 'Karim Client', 'confirm' => true, 'statement_shown' => ProofService::statement('fr'),
            'method' => 'portal', 'ip' => '203.0.113.9', 'contact' => '0600000000']);
    }

    public function testFullApprovalWorkflowAndProductionGate(): void
    {
        [$customer, $order] = $this->order();
        $other = Fixtures::customer();
        // 1. Création depuis un ordre : le client est imposé par la commande
        $id = ProofService::create(['production_order_id' => $order, 'customer_id' => $other, 'title' => 'Carte de visite recto', 'category' => 'business_cards']);
        $p = ProofService::get($id);
        $this->assertSame($customer, (int) $p['customer_id'], 'Client repris de l\'ordre');
        $this->assertSame('draft', $p['status']);
        $this->assertMatches('/^BAT-\d{4}-/', $p['number']);

        // Brouillon vide : publication impossible ; fichiers exécutables refusés
        $this->assertThrows(fn() => ProofService::publish($id), \DomainException::class);
        $bad = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($bad, "<?php echo 1;");
        $this->assertThrows(fn() => ProofService::addFile($id, $bad, 'evil.php.pdf', false), \DomainException::class);
        $svg = tempnam(sys_get_temp_dir(), 's');
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="10" height="10"/></svg>');
        $this->assertThrows(fn() => ProofService::addFile($id, $svg, 'logo.svg', false), \DomainException::class);

        $f1 = $this->addPdf($id);
        $file = $this->db()->fetch('SELECT * FROM client_proof_files WHERE id = ?', [$f1]);
        $this->assertSame('pdf', $file['file_type']);
        $this->assertSame(24, strlen((string) $file['public_key']));
        $this->assertSame(hash_file('sha256', ProofFiles::path($file['stored_path'])), $file['sha256']);

        // 13. Production bloquée tant que rien n'est approuvé
        $this->assertThrows(fn() => ProductionService::setStatus($order, 'production'), \DomainException::class, 'BAT');

        // 2. Publication (version figée + empreinte) puis envoi avec lien sécurisé
        $v1 = ProofService::publish($id, 'Première proposition');
        $ver = ProofService::version($id, $v1);
        $this->assertSame('current', $ver['status']);
        $this->assertSame(64, strlen((string) $ver['checksum']));
        $this->assertNotNull($ver['locked_at']);
        $this->assertThrows(fn() => ProofService::removeFile($id, $f1), \DomainException::class, 'figée');
        $r = ProofService::send($id);
        $this->assertSame('sent', ProofService::get($id)['status']);
        $this->assertMatches('#/bat/[a-f0-9]{48}$#', $r['url']);
        $token = substr($r['url'], -48);
        $this->assertFalse(str_contains($r['url'], (string) $id) && preg_match('#bat/\d+$#', $r['url']) === 1, 'Aucun identifiant séquentiel');
        $stored = $this->db()->fetch('SELECT * FROM client_proof_tokens WHERE proof_id = ?', [$id]);
        $this->assertSame(hash('sha256', $token), $stored['token_hash'], 'Seule l\'empreinte du jeton est stockée en clair');
        $this->assertFalse(str_contains((string) $stored['token_enc'], $token));
        $this->assertSame('ok', ProofPortal::resolve($token)['state']);
        $this->assertSame('invalid', ProofPortal::resolve(str_repeat('a', 48))['state']);
        // 12. Notifications et relances enregistrées
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_notifications WHERE proof_id = ? AND event = 'ready'", [$id]) >= 1, 'Notification prêt');
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_reminders WHERE proof_id = ? AND status = 'pending'", [$id]) >= 1, 'Relances programmées');

        // 5. Annotations du client, liées à la version et au fichier
        ProofService::markViewed($id, $v1);
        $this->assertSame('viewed', ProofService::get($id)['status']);
        $c1 = ProofService::addComment($id, $v1, 'Le logo est trop petit', 'customer', 'Karim Client', null,
            ['file_id' => $f1, 'page' => 1, 'kind' => 'rect', 'x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.25, 'color' => '#e11d48']);
        $ann = $this->db()->fetch('SELECT a.* FROM client_proof_annotations a JOIN client_proof_comments c ON c.annotation_id = a.id WHERE c.id = ?', [$c1]);
        $this->assertSame('rect', $ann['kind']);
        $this->assertSame($v1, (int) $ann['version_id']);
        $this->assertSame(0.3, (float) $ann['w']);
        $this->assertSame('under_review', ProofService::get($id)['status']);
        ProofService::addComment($id, $v1, 'Nous agrandissons le logo.', 'staff', null, $c1);
        // Coordonnées hors cadre ramenées dans l'œuvre (0..1)
        $c2 = ProofService::addComment($id, $v1, 'Bord droit', 'customer', 'Karim Client', null, ['file_id' => $f1, 'page' => 9, 'kind' => 'pin', 'x' => 2, 'y' => -1]);
        $a2 = $this->db()->fetch('SELECT a.* FROM client_proof_annotations a JOIN client_proof_comments c ON c.annotation_id = a.id WHERE c.id = ?', [$c2]);
        $this->assertSame([1.0, 0.0, 1], [(float) $a2['x'], (float) $a2['y'], (int) $a2['page_no']]);
        $this->assertThrows(fn() => ProofService::addComment($id, $v1, '   ', 'customer', 'Karim Client'), \DomainException::class);

        // 6. Demande de modifications → révision assignée
        $this->assertThrows(fn() => ProofService::decide($id, $v1, 'changes_requested', ['name' => 'Karim']), \DomainException::class, 'modifications');
        ProofService::decide($id, $v1, 'changes_requested', ['name' => 'Karim Client', 'comment' => 'Agrandir le logo', 'method' => 'portal']);
        $this->assertSame('changes_requested', ProofService::get($id)['status']);
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_revisions WHERE proof_id = ? AND status = 'open'", [$id]));
        ProofService::startRevision($id);
        $this->assertSame('revision_in_progress', ProofService::get($id)['status']);

        // 7. Nouvelle version : V1 remplacée, commentaires conservés
        $draft = ProofService::ensureDraft($id);
        $this->assertSame(2, (int) $draft['version_no']);
        $this->addPdf($id, ['w' => 85, 'h' => 55, 'bg' => 'cmyk']);
        $v2 = ProofService::publish($id, 'Logo agrandi');
        ProofService::send($id);
        $p = ProofService::get($id);
        $this->assertSame('resubmitted', $p['status']);
        $this->assertSame('superseded', ProofService::version($id, $v1)['status']);
        $this->assertSame($v2, (int) $p['current_version_id']);
        $this->assertSame(3, count(ProofService::comments($id, $v1)), 'Commentaires V1 conservés');
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_notifications WHERE proof_id = ? AND event = 'new_version'", [$id]) >= 1);
        // 8. Comparaison : les deux versions restent consultables
        $this->assertSame(1, count(ProofService::files($v1)));
        $this->assertSame(1, count(ProofService::files($v2)));
        $this->assertTrue(ProofService::version($id, $v1)['checksum'] !== ProofService::version($id, $v2)['checksum']);

        // 9. Jamais d'approbation d'une version dépassée ; déclaration exigée
        $this->assertThrows(fn() => $this->approve($id, $v1), \DomainException::class, 'version');
        $this->assertThrows(fn() => ProofService::decide($id, $v2, 'approved', ['name' => 'Karim Client', 'method' => 'portal']), \DomainException::class, 'déclaration');
        $this->assertThrows(fn() => $this->approve($id, $v2, ['statement_shown' => 'Autre texte']), \DomainException::class, 'déclaration');
        $aid = $this->approve($id, $v2);
        $p = ProofService::get($id);
        $this->assertSame('approved', $p['status']);
        $this->assertSame($v2, (int) $p['approved_version_id']);
        $a = ProofService::approval($aid);
        $this->assertSame(ProofService::version($id, $v2)['checksum'], $a['checksum'], '11. Approbation liée à l\'empreinte exacte');
        $this->assertSame(ProofService::statement('fr'), $a['statement_text']);
        $this->assertSame('203.0.113.9', $a['ip_address']);
        $this->assertMatches('/^CERT-/', (string) $a['certificate_no']);
        $this->assertSame('cancelled', $this->db()->fetchColumn("SELECT status FROM client_proof_reminders WHERE proof_id = ? AND version_id = ? LIMIT 1", [$id, $v2]), 'Relances arrêtées');

        // 10. Certificat PDF
        $pdf = ProofCertificate::pdf($aid);
        $this->assertSame('%PDF', substr($pdf, 0, 4));
        $this->assertTrue(strlen($pdf) > 2000);

        // Production débloquée
        ProductionService::setStatus($order, 'production');
        $this->assertSame('production', $this->db()->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$order]));

        // 14. Pas de remplacement silencieux : motif obligatoire, approbation retirée, production rebloquée
        ProofService::ensureDraft($id);
        $this->addPdf($id, ['w' => 85, 'h' => 55, 'bg' => 'rgb']);
        $this->assertThrows(fn() => ProofService::publish($id, 'retouche'), \DomainException::class, 'Motif');
        $v3 = ProofService::publish($id, 'retouche couleur', 'Correction demandée au téléphone');
        $p = ProofService::get($id);
        $this->assertSame(null, $p['approved_version_id']);
        $this->assertSame('approved', ProofService::version($id, $v2)['status'] === 'approved' ? 'approved' : 'x', 'L\'approbation historique de V2 reste intacte');
        $this->assertFalse(ProofService::clears($p));
        $this->assertSame([$id], array_map(static fn($b) => (int) $b['id'], ProofService::blockingProofs($order)));

        // 15. Dérogation : droit + motif, enregistrée dans le journal
        Fixtures::actingAs('designer');
        $this->assertThrows(fn() => ProofService::override($id, 'Le client est pressé, accord oral'), \DomainException::class);
        Fixtures::actingAs('manager');
        $this->assertThrows(fn() => ProofService::override($id, 'court'), \DomainException::class);
        ProofService::override($id, 'Accord oral du gérant, salon demain matin');
        $this->assertTrue(ProofService::clears(ProofService::get($id)));
        $this->assertSame([], ProofService::blockingProofs($order));
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_audit_logs WHERE proof_id = ? AND action = 'override'", [$id]));
        ProofService::revokeOverride($id);
        $this->assertFalse(ProofService::clears(ProofService::get($id)));
        Fixtures::actingAs('admin');

        // 18. Historique complet et chaîne d'audit intacte
        $actions = array_column(ProofAudit::rows($id), 'action');
        foreach (['created', 'file_added', 'version_published', 'sent', 'viewed', 'annotation', 'decision_changes_requested', 'revision_started', 'decision_approved', 'override', 'override_revoked'] as $act) {
            $this->assertTrue(in_array($act, $actions, true), 'Journal : ' . $act);
        }
        $this->assertTrue(ProofAudit::verifyChain($id)['ok']);
        $this->assertTrue(ProofService::verifyApprovalChain()['ok']);
        $this->assertSame($v3, (int) ProofService::get($id)['current_version_id']);
    }

    public function testTamperDetectionAndChains(): void
    {
        [, $order] = $this->order();
        $id = ProofService::create(['production_order_id' => $order, 'title' => 'Flyer', 'category' => 'flyers']);
        $f = $this->addPdf($id);
        $v = ProofService::publish($id);
        ProofService::send($id, false);
        // Fichier modifié sur le disque après publication → décision refusée
        $row = $this->db()->fetch('SELECT * FROM client_proof_files WHERE id = ?', [$f]);
        $path = ProofFiles::path($row['stored_path']);
        $orig = file_get_contents($path);
        file_put_contents($path, $orig . "\n% altéré");
        $this->assertTrue(ProofFiles::verify(ProofService::version($id, $v), ProofService::files($v)) !== []);
        $this->assertThrows(fn() => $this->approve($id, $v), \DomainException::class, 'empreinte');
        file_put_contents($path, $orig);
        $this->assertSame([], ProofFiles::verify(ProofService::version($id, $v), ProofService::files($v)));
        $aid = $this->approve($id, $v);

        // Registre altéré en base → chaîne cassée détectée
        $this->db()->query('UPDATE client_proof_approvals SET reviewer_name = ? WHERE id = ?', ['Quelqu\'un d\'autre', $aid]);
        $chain = ProofService::verifyApprovalChain();
        $this->assertFalse($chain['ok']);
        $this->assertSame($aid, $chain['broken_at']);
        $this->db()->query('UPDATE client_proof_approvals SET reviewer_name = ? WHERE id = ?', ['Karim Client', $aid]);
        $this->assertTrue(ProofService::verifyApprovalChain()['ok']);
        $log = $this->db()->fetch('SELECT id, details FROM client_proof_audit_logs WHERE proof_id = ? ORDER BY id LIMIT 1', [$id]);
        $this->db()->query('UPDATE client_proof_audit_logs SET details = ? WHERE id = ?', ['falsifié', $log['id']]);
        $this->assertFalse(ProofAudit::verifyChain($id)['ok']);
        $this->db()->query('UPDATE client_proof_audit_logs SET details = ? WHERE id = ?', [$log['details'], $log['id']]);
        $this->assertTrue(ProofAudit::verifyChain($id)['ok']);
    }

    public function testExpirationLinksAndReminders(): void
    {
        [, $order] = $this->order();
        $id = ProofService::create(['production_order_id' => $order, 'title' => 'Banderole', 'category' => 'banners', 'deadline' => date('Y-m-d H:i', time() + 7200)]);
        $this->addPdf($id, ['w' => 300, 'h' => 100]);
        $v = ProofService::publish($id);
        $r = ProofService::send($id, false);
        $token = substr($r['url'], -48);
        // Lien limité à l'échéance (+1 jour) au maximum
        $exp = strtotime((string) $this->db()->fetchColumn('SELECT expires_at FROM client_proof_tokens WHERE proof_id = ? AND revoked_at IS NULL', [$id]));
        $this->assertTrue($exp <= time() + 7200 + 86400 + 5);
        // Nouveau lien : l'ancien est révoqué
        $url2 = ProofPortal::createLink($id, 7);
        $this->assertSame('expired', ProofPortal::resolve($token)['state']);
        $token2 = substr($url2, -48);
        $this->assertSame('ok', ProofPortal::resolve($token2)['state']);
        // 16. Jeton expiré
        $this->db()->query('UPDATE client_proof_tokens SET expires_at = ? WHERE proof_id = ? AND revoked_at IS NULL', [date('Y-m-d H:i:s', time() - 60), $id]);
        $this->assertSame('expired', ProofPortal::resolve($token2)['state']);
        // Relances : échéance dépassée → expiration automatique, pas de doublon
        $this->db()->query('UPDATE client_proof_tokens SET expires_at = ? WHERE proof_id = ?', [date('Y-m-d H:i:s', time() + 3600), $id]);
        $this->db()->query("UPDATE client_proof_reminders SET due_at = ? WHERE proof_id = ? AND status = 'pending'", [date('Y-m-d H:i:s', time() - 60), $id]);
        ProofNotifier::runDue();
        $this->assertSame('expired', ProofService::get($id)['status']);
        $this->assertSame(0, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM client_proof_reminders WHERE proof_id = ? AND status = 'pending'", [$id]));
        $sent = (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM client_proof_notifications WHERE proof_id = ?', [$id]);
        ProofNotifier::runDue();
        $this->assertSame($sent, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM client_proof_notifications WHERE proof_id = ?', [$id]), 'Aucun doublon');
        // Décision impossible sur une épreuve expirée ; réouverture par un nouveau lien
        $this->assertThrows(fn() => $this->approve($id, $v), \DomainException::class);
        ProofService::send($id, false);
        $this->assertSame('sent', ProofService::get($id)['status']);
        // Annulation : liens révoqués
        ProofService::cancel($id, 'Commande annulée');
        $this->assertSame('invalid', ProofPortal::resolve(substr((string) ProofPortal::activeUrl($id) ?: str_repeat('0', 48), -48))['state']);
        $this->assertSame(null, ProofPortal::activeUrl($id));
    }
}
