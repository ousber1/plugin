<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Settings;
use App\Services\SaleService;
use App\Services\StampService;
use Tests\Fixtures;
use Tests\TestCase;

/** Registre des cachets : justificatifs légaux, validation, remise, vente au POS. */
final class StampTest extends TestCase
{
    private array $files = [];

    public function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink(BASE_PATH . '/storage/uploads/' . $f);
            @rmdir(dirname(BASE_PATH . '/storage/uploads/' . $f)); // dossier du client de test, s'il est vide
        }
        $this->files = [];
    }

    /** Justificatif factice enregistré dans le dossier du client. */
    private function doc(int $customerId, string $type, ?string $expires = null): int
    {
        $rel = 'customers/' . $customerId . '/' . bin2hex(random_bytes(16)) . '.pdf';
        @mkdir(dirname(BASE_PATH . '/storage/uploads/' . $rel), 0755, true);
        file_put_contents(BASE_PATH . '/storage/uploads/' . $rel, "%PDF-1.4\n%test\n");
        $this->files[] = $rel;
        return StampService::addCustomerDocument($customerId, $type, 'N-' . $type, $expires, [$rel, 'application/pdf', 15, $type . '.pdf']);
    }

    private function order(int $customerId, array $o = []): int
    {
        return StampService::create($customerId, $o + ['stamp_type' => 'societe', 'legal_name' => 'Société Test SARL', 'ice' => '001234567000089',
            'stamp_text' => "SOCIÉTÉ TEST SARL\nICE 001234567000089", 'requester_name' => 'Ali Test', 'requester_cin' => 'ab123456']);
    }

    public function testCompanyStampRequiresRcBeforeValidationAndDelivery(): void
    {
        $c = Fixtures::customer();
        $id = $this->order($c);
        $s = StampService::find($id);
        $this->assertMatches('/^CAC-\d{4}-\d+$/', $s['number'], 'Numérotation CAC-');
        $this->assertSame('AB123456', $s['requester_cin'], 'CIN normalisée en majuscules');
        $this->assertSame('pending_docs', $s['status']);

        // Sans RC : ni validation (hors dérogation), ni livraison
        Fixtures::actingAs('cashier');
        $this->assertThrows(fn() => StampService::verify($id), \DomainException::class, 'Registre de commerce');
        $this->assertThrows(fn() => StampService::deliver($id, 'Ali Test', 'AB123456'), \DomainException::class, 'validés');

        // Une CIN seule ne suffit pas pour un cachet de société
        StampService::attach($id, [$this->doc($c, 'cin')]);
        $this->assertThrows(fn() => StampService::verify($id), \DomainException::class);

        // Un RC expiré ne compte pas
        StampService::attach($id, [$this->doc($c, 'rc', date('Y-m-d', strtotime('-1 day')))]);
        $this->assertThrows(fn() => StampService::verify($id), \DomainException::class, 'Registre de commerce');

        StampService::attach($id, [$this->doc($c, 'rc', date('Y-m-d', strtotime('+1 year')))]);
        StampService::verify($id);
        $s = StampService::find($id);
        $this->assertSame('verified', $s['status']);
        $this->assertSame(Fixtures::userId('cashier'), (int) $s['verified_by']);
        $this->assertSame(null, $s['verification_note']);

        $this->assertThrows(fn() => StampService::deliver($id, 'Ali Test', '12'), \DomainException::class, 'CIN');
        StampService::deliver($id, 'Ali Test', 'ab 123456');
        $s = StampService::find($id);
        $this->assertSame('delivered', $s['status']);
        $this->assertSame('AB123456', $s['delivered_cin']);
        $this->assertNotNull($s['delivered_at']);
        $this->assertThrows(fn() => StampService::update($id, ['stamp_type' => 'societe', 'legal_name' => 'Autre']), \DomainException::class, 'livré');
        $this->assertThrows(fn() => StampService::cancel($id, 'erreur'), \DomainException::class);
        $this->assertSame(3, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM stamp_order_documents WHERE stamp_order_id = ?', [$id]), 'Justificatifs conservés');
        $this->assertTrue((int) $this->db()->fetchColumn("SELECT COUNT(*) FROM activity_logs WHERE entity_type = 'stamp_order' AND entity_id = ?", [$id]) >= 4, 'Chaque étape est journalisée');
    }

    public function testDocumentsRequiredByStampType(): void
    {
        $c = Fixtures::customer();
        $ae = $this->order($c, ['stamp_type' => 'auto_entrepreneur']);
        StampService::attach($ae, [$this->doc($c, 'rc')]);
        $this->assertThrows(fn() => StampService::verify($ae), \DomainException::class, 'auto-entrepreneur');
        StampService::attach($ae, [$this->doc($c, 'ae')]);
        StampService::verify($ae);
        $this->assertSame('verified', StampService::find($ae)['status']);

        // Cachet divers : aucune pièce spécifique, mais au moins une pièce et le CIN du demandeur
        $d = $this->order($c, ['stamp_type' => 'divers', 'legal_name' => 'PAYÉ']);
        $this->assertThrows(fn() => StampService::verify($d), \DomainException::class);
        StampService::attach($d, [$this->doc($c, 'cin')]);
        StampService::verify($d);

        // Demandeur sans CIN : refusé même avec les bons documents
        $n = $this->order($c, ['requester_cin' => '']);
        StampService::attach($n, [$this->doc($c, 'rc')]);
        $this->assertThrows(fn() => StampService::verify($n), \DomainException::class, 'CIN');

        // Un justificatif d'un autre client ne peut pas être rattaché
        $other = Fixtures::customer();
        $this->assertSame(0, StampService::attach($n, [$this->doc($other, 'rc')]), 'Justificatif d\'un autre client ignoré');
    }

    public function testOverrideNeedsPermissionAndReason(): void
    {
        $c = Fixtures::customer();
        $id = $this->order($c);
        Fixtures::actingAs('manager');
        if (!\App\Core\Auth::can('stamps.override')) {
            $this->assertThrows(fn() => StampService::verify($id, 'Originaux présentés'), \DomainException::class);
        }
        Fixtures::actingAs('admin');
        $this->assertThrows(fn() => StampService::verify($id, ''), \DomainException::class, 'motif');
        StampService::verify($id, 'Originaux présentés, copies à suivre');
        $s = StampService::find($id);
        $this->assertSame('verified', $s['status']);
        $this->assertContains('Dérogation', (string) $s['verification_note']);
    }

    public function testEditingVerifiedStampResetsValidation(): void
    {
        $c = Fixtures::customer();
        $id = $this->order($c);
        StampService::attach($id, [$this->doc($c, 'rc')]);
        StampService::verify($id);
        $s = StampService::find($id);
        StampService::update($id, ['quantity' => 2] + $s);
        $this->assertSame('verified', StampService::find($id)['status'], 'Quantité seule : validation conservée');
        StampService::update($id, ['stamp_text' => 'AUTRE TEXTE'] + $s);
        $this->assertSame('pending_docs', StampService::find($id)['status'], 'Texte modifié : nouvelle validation');
        $this->assertThrows(fn() => StampService::cancel($id, ''), \DomainException::class, 'motif');
        StampService::cancel($id, 'Client a renoncé');
        $this->assertSame('cancelled', StampService::find($id)['status']);
    }

    public function testValidationRules(): void
    {
        $c = Fixtures::customer();
        $this->assertThrows(fn() => $this->order($c, ['legal_name' => '']), \DomainException::class, 'raison sociale');
        $this->assertThrows(fn() => $this->order($c, ['ice' => '123']), \DomainException::class, 'ICE');
        $this->assertThrows(fn() => $this->order($c, ['requester_cin' => 'pas une cin']), \DomainException::class, 'CIN');
        $this->assertThrows(fn() => $this->order($c, ['stamp_type' => 'inconnu']), \DomainException::class);
        $walkIn = (int) Settings::get('walk_in_customer_id', 1);
        $this->assertThrows(fn() => $this->order($walkIn), \DomainException::class, 'client identifié');
    }

    public function testPosSaleOfStampProduct(): void
    {
        Fixtures::openCash();
        $stamp = Fixtures::product(['selling_price' => 150, 'requires_legal_docs' => 1, 'track_stock' => 0]);
        $plain = Fixtures::product(['selling_price' => 10]);
        $cash = static fn(float $a) => [['method_id' => Fixtures::methodId('cash'), 'amount' => $a]];
        $items = [
            ['type' => 'product', 'product_id' => $stamp, 'quantity' => 2, 'unit_price' => 150, 'notes' => 'HO CREATIVE SARL — ICE 001234567000089'],
            ['type' => 'product', 'product_id' => $plain, 'quantity' => 1, 'unit_price' => 10],
        ];
        Fixtures::actingAs('cashier');
        // Client comptoir : refusé
        $this->assertThrows(fn() => SaleService::checkout(['items' => $items, 'payments' => $cash(500)]), \DomainException::class, 'cachet');
        // Article ordinaire seul : la vente au comptoir reste possible
        $r = SaleService::checkout(['items' => [$items[1]], 'payments' => $cash(12)]);
        $this->assertSame([], $r['stamps']);

        $c = Fixtures::customer(['rc' => '98765', 'ice' => '001234567000089', 'cin' => 'BK654321']);
        $r = SaleService::checkout(['customer_id' => $c, 'items' => $items, 'payments' => $cash(500)]);
        $this->assertCount(1, $r['stamps'], 'Une fiche par ligne cachet');
        $s = StampService::find($r['stamps'][0]['id']);
        $this->assertSame($r['id'], (int) $s['sale_id']);
        $this->assertSame($c, (int) $s['customer_id']);
        $this->assertSame(2, (int) $s['quantity']);
        $this->assertSame('pending_docs', $s['status']);
        $this->assertSame('societe', $s['stamp_type'], 'Client société');
        $this->assertSame('98765', $s['rc'], 'Identité reprise de la fiche client');
        $this->assertSame('BK654321', $s['requester_cin']);
        $this->assertContains('HO CREATIVE SARL', (string) $s['stamp_text'], 'Texte repris de la précision de la ligne');

        // Paramètre désactivé : la vente au comptoir est permise (aucune fiche créée faute de client)
        Settings::set('stamp_block_walk_in', '0', 'stamps', 'bool');
        Settings::flush();
        $r = SaleService::checkout(['items' => $items, 'payments' => $cash(500)]);
        $this->assertSame([], $r['stamps']);
        Settings::set('stamp_block_walk_in', '1', 'stamps', 'bool');
        Settings::flush();
    }
}
