<?php
declare(strict_types=1);

namespace Tests\Http;

use App\Services\StampService;
use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/** Registre des cachets par HTTP : création, envoi réel d'un justificatif, validation, remise, fiche PDF, droits. */
final class StampHttpTest extends TestCase
{
    private function pdfFile(): string
    {
        $f = sys_get_temp_dir() . '/hoc-test-rc-' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($f, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        return $f;
    }

    public function testFullStampWorkflowThroughThePages(): void
    {
        $c = Fixtures::customer(['company_name' => 'Imprimerie Test SARL', 'rc' => '445566', 'cin' => 'CD778899']);
        $h = new Http();
        $h->login('t_cashier');
        $this->assertSame(200, $h->get('stamps')->status, 'Registre accessible au caissier');
        $this->assertContains('Registre des cachets', $h->body);
        $this->assertSame(200, $h->get('stamps/create')->status);
        $this->assertContains('Rechercher un client', $h->body, 'Étape 1 : choix du client');
        $this->assertSame(200, $h->get('stamps/create?customer=' . $c)->status);
        $this->assertContains('445566', $h->body, 'RC prérempli depuis la fiche client');

        $h->post('stamps', ['customer_id' => $c, 'stamp_type' => 'societe', 'quantity' => 1, 'legal_name' => 'Imprimerie Test SARL',
            'stamp_text' => "IMPRIMERIE TEST SARL\nRC 445566", 'rc' => '445566', 'requester_name' => 'Karim Test', 'requester_cin' => 'cd778899',
            'requester_quality' => 'Gérant']);
        $this->assertSame(302, $h->status);
        $this->assertMatches('#stamps/(\d+)$#', $h->location());
        preg_match('#stamps/(\d+)$#', $h->location(), $m);
        $id = (int) $m[1];
        $this->assertSame(200, $h->get('stamps/' . $id)->status);
        $this->assertContains('Dossier incomplet', $h->body);

        // Validation refusée tant que le RC manque
        $h->post('stamps/' . $id . '/verify', []);
        $this->assertSame('pending_docs', StampService::find($id)['status']);

        // Envoi réel d'un justificatif (multipart) : enregistré chez le client et rattaché
        $file = $this->pdfFile();
        $h->get('stamps/' . $id);
        $h->upload('stamps/' . $id . '/documents', ['doc_type' => 'rc', 'doc_number' => '445566', 'expires_at' => date('Y-m-d', strtotime('+6 months'))],
            ['file' => [$file, 'application/pdf', 'rc-modele-j.pdf']]);
        @unlink($file);
        $this->assertSame(302, $h->status);
        $doc = $this->db()->fetch("SELECT * FROM customer_files WHERE customer_id = ? AND doc_type = 'rc'", [$c]);
        $this->assertNotNull($doc, 'Justificatif enregistré dans le dossier du client');
        $this->assertTrue(is_file(BASE_PATH . '/storage/uploads/' . $doc['stored_name']), 'Fichier stocké en privé');
        $this->assertSame(1, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM stamp_order_documents WHERE stamp_order_id = ?', [$id]));
        $this->assertSame(200, $h->get('stamps/' . $id . '/documents/' . $doc['id'] . '?inline=1')->status, 'Justificatif consultable');
        $this->assertContains('%PDF', $h->body);
        $this->assertSame(403, (new Http())->get('storage/uploads/' . $doc['stored_name'])->status, 'Aucun accès direct au fichier');

        $h->get('stamps/' . $id);
        $this->assertContains('Dossier complet', $h->body);
        $h->post('stamps/' . $id . '/verify', []);
        $this->assertSame('verified', StampService::find($id)['status']);
        $h->get('stamps/' . $id);
        $h->post('stamps/' . $id . '/deliver', ['delivered_to' => 'Karim Test', 'delivered_cin' => 'CD778899']);
        $this->assertSame('delivered', StampService::find($id)['status']);

        // Fiche à signer : impression et PDF
        $this->assertSame(200, $h->get('stamps/' . $id . '/print')->status);
        $this->assertContains('Déclaration sur l', $h->body);
        $this->assertContains('CD778899', $h->body);
        $h->get('stamps/' . $id . '/print?format=pdf');
        $this->assertSame(200, $h->status);
        $this->assertSame('%PDF', substr($h->body, 0, 4), 'PDF généré');

        // Le justificatif est une preuve : suppression refusée depuis la fiche client
        $admin = new Http();
        $admin->login('t_admin');
        $admin->get('customers/' . $c . '?tab=files');
        $this->assertContains('Preuve pour 1 cachet', $admin->body);
        $this->assertSame(200, $admin->get('customers/' . $c . '?tab=stamps')->status);
        $admin->post('customers/' . $c . '/files/' . $doc['id'] . '/delete', []);
        $this->assertNotNull($this->db()->fetch('SELECT id FROM customer_files WHERE id = ?', [$doc['id']]), 'Justificatif conservé');
        @unlink(BASE_PATH . '/storage/uploads/' . $doc['stored_name']);
        @rmdir(BASE_PATH . '/storage/uploads/customers/' . $c);
    }

    public function testCustomerFilesTabAcceptsTypedLegalDocuments(): void
    {
        $c = Fixtures::customer();
        $h = new Http();
        $h->login('t_admin');
        $h->get('customers/' . $c . '?tab=files');
        $this->assertContains('Carte d&#039;auto-entrepreneur', $h->body, 'Types de justificatifs proposés');
        $file = $this->pdfFile();
        $h->upload('customers/' . $c . '/files', ['doc_type' => 'ae', 'doc_number' => 'AE-2026-1', 'expires_at' => '2027-12-31', 'description' => ''],
            ['file' => [$file, 'application/pdf', 'carte-ae.pdf']]);
        @unlink($file);
        $this->assertSame(302, $h->status);
        $doc = $this->db()->fetch("SELECT * FROM customer_files WHERE customer_id = ? AND doc_type = 'ae'", [$c]);
        $this->assertNotNull($doc);
        $this->assertSame('AE-2026-1', $doc['doc_number']);
        $this->assertSame('2027-12-31', $doc['expires_at']);
        // Fichier non lié à un cachet : supprimable
        $h->get('customers/' . $c . '?tab=files');
        $h->post('customers/' . $c . '/files/' . $doc['id'] . '/delete', []);
        $this->assertSame(null, $this->db()->fetch('SELECT id FROM customer_files WHERE id = ?', [$doc['id']]) ?: null);
        $this->assertTrue(!is_file(BASE_PATH . '/storage/uploads/' . $doc['stored_name']), 'Fichier supprimé du disque');
        @rmdir(BASE_PATH . '/storage/uploads/customers/' . $c);
    }

    public function testPermissions(): void
    {
        $h = new Http();
        $h->login('t_designer');
        $this->assertSame(403, $h->get('stamps')->status, 'Designer : pas d\'accès au registre');
        $h = new Http();
        $h->login('t_cashier');
        $this->assertSame(403, $h->get('stamps/export')->status, 'Export réservé');
    }
}
