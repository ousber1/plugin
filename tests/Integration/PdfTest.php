<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\DocumentRenderer;
use App\Services\InvoiceService;
use App\Services\QuotationService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\TestCase;

/** Génération des documents PDF (dompdf) et du ticket de caisse. */
final class PdfTest extends TestCase
{
    private static array $docs = [];

    public function setUpClass(): void
    {
        Fixtures::openCash();
        $c = Fixtures::customer(['company_name' => 'Imprimerie « Atlas » & Fils', 'ice' => '001122334000055']);
        $p = Fixtures::product(['name' => 'Bâche 440 g — œillets', 'selling_price' => 250]);
        $items = [['type' => 'product', 'product_id' => $p, 'quantity' => 2, 'unit_price' => 250], ['type' => 'custom', 'description' => 'Pose sur façade', 'quantity' => 1, 'unit_price' => 300, 'tax_rate' => 20]];
        self::$docs['quotation'] = QuotationService::save(null, ['customer_id' => $c, 'items' => $items]);
        $inv = InvoiceService::saveDraft(null, ['customer_id' => $c, 'items' => $items]);
        InvoiceService::validate($inv);
        self::$docs['invoice'] = $inv;
        self::$docs['sale'] = SaleService::checkout(['items' => [$items[0]], 'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 600]]])['id'];
    }

    public function testInvoicePdf(): void
    {
        $pdf = DocumentRenderer::pdf('invoice', self::$docs['invoice']);
        $bytes = is_array($pdf) ? (string) ($pdf['content'] ?? $pdf[0] ?? reset($pdf)) : (string) $pdf;
        $this->assertSame('%PDF', substr($bytes, 0, 4), 'Fichier PDF valide');
        $this->assertTrue(strlen($bytes) > 3000, 'PDF non vide');
    }

    public function testQuotationPdf(): void
    {
        $pdf = DocumentRenderer::pdf('quotation', self::$docs['quotation']);
        $bytes = is_array($pdf) ? (string) ($pdf['content'] ?? $pdf[0] ?? reset($pdf)) : (string) $pdf;
        $this->assertSame('%PDF', substr($bytes, 0, 4));
    }

    public function testInvoiceHtmlContent(): void
    {
        $html = DocumentRenderer::html('invoice', self::$docs['invoice']);
        $number = (string) $this->db()->fetchColumn('SELECT number FROM invoices WHERE id = ?', [self::$docs['invoice']]);
        $this->assertContains($number, $html);
        $this->assertContains('Imprimerie « Atlas » &amp; Fils', $html, 'Nom du client échappé');
        $this->assertContains('001122334000055', $html, 'ICE du client');
        $this->assertContains('Bâche 440 g', $html);
        $this->assertContains('960,00', $html, 'Total TTC (2 × 250 + 300) × 1,2');
        $this->assertContains('neuf cent soixante dirhams', mb_strtolower($html), 'Montant en lettres');
    }
}
