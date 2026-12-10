<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Http;
use Tests\TestCase;

/**
 * Parcourt TOUTES les pages (routes GET) avec plusieurs rôles : aucune ne doit
 * renvoyer d'erreur serveur. Les pages avec identifiant utilisent un enregistrement existant.
 */
final class CrawlHttpTest extends TestCase
{
    /** préfixe de route => table de l'identifiant */
    private const TABLES = [
        'customers' => 'customers', 'products' => 'products', 'invoices' => 'invoices', 'quotations' => 'quotations', 'sales' => 'sales',
        'production' => 'production_orders', 'suppliers' => 'suppliers', 'users' => 'users', 'roles' => 'roles', 'machines' => 'machines',
        'materials' => 'materials', 'packs' => 'packs', 'expenses' => 'expenses', 'credit-notes' => 'credit_notes', 'payments' => 'payments',
        'sales-orders' => 'sales_orders', 'cash' => 'cash_sessions', 'design' => 'design_requests', 'stock' => 'stock_inventories',
    ];

    private function routes(): array
    {
        preg_match_all("/router->get\\('([^']*)'/", (string) file_get_contents(BASE_PATH . '/app/routes.php'), $m);
        $out = [];
        foreach ($m[1] as $r) {
            if (preg_match('#^(logout|cron/|pos/drafts/|documents/|backups/\{id\}/download|calculator/)#', $r) || str_contains($r, '{slug}') && !str_starts_with($r, 'reports/') && !str_starts_with($r, 'settings/')) {
                continue; // routes à effet de bord, publiques à jeton, ou couvertes ailleurs
            }
            if (str_contains($r, '{id}') || str_contains($r, '{id2}')) {
                $prefix = explode('/', $r)[0];
                $table = self::TABLES[$prefix] ?? null;
                if ($r === 'purchases/{id}' || str_starts_with($r, 'purchases/') && !preg_match('#^purchases/(invoices|returns|payments)/#', $r)) {
                    $table = 'purchase_orders';
                } elseif (preg_match('#^purchases/(invoices|returns|payments)/#', $r, $pm)) {
                    $table = ['invoices' => 'purchase_invoices', 'returns' => 'purchase_returns', 'payments' => 'supplier_payments'][$pm[1]];
                }
                $id = 1;
                if ($table) {
                    try {
                        $id = (int) $this->db()->fetchColumn("SELECT MAX(id) FROM `{$table}`") ?: 1;
                    } catch (\Throwable) {
                        $id = 1;
                    }
                }
                $r = str_replace(['{id}', '{id2}'], [(string) $id, '1'], $r);
            }
            if (str_contains($r, '{slug}')) {
                $slugs = str_starts_with($r, 'reports/') ? array_keys(\App\Services\ReportService::REPORTS) : array_keys(\App\Services\SettingsSchema::tabs());
                foreach ($slugs as $s) {
                    $out[] = str_replace('{slug}', $s, $r);
                }
                continue;
            }
            $out[] = $r;
        }
        return array_values(array_unique($out));
    }

    private function crawl(string $user): void
    {
        $h = new Http();
        $h->login($user);
        $errors = [];
        foreach ($this->routes() as $r) {
            $h->get($r);
            if ($h->status >= 500 || str_contains($h->body, 'Erreur interne') || preg_match('/(Fatal error|Warning|Notice|Deprecated)<\/b>:/', $h->body)) {
                $errors[] = $r . ' → ' . $h->status;
            }
            $this->assertions++;
        }
        if ($errors) {
            $this->fail(count($errors) . ' page(s) en erreur pour ' . $user . ' : ' . implode(', ', array_slice($errors, 0, 15)));
        }
    }

    public function testAllPagesAsAdmin(): void
    {
        $this->crawl('t_admin');
    }

    public function testAllPagesAsCashier(): void
    {
        $this->crawl('t_cashier');
    }

    public function testAllPagesAsProduction(): void
    {
        $this->crawl('t_production');
    }

    public function testPrintAndPdfVariantsOfReports(): void
    {
        $h = new Http();
        $h->login('t_admin');
        foreach (array_keys(\App\Services\ReportService::REPORTS) as $key) {
            foreach (['print', 'csv', 'pdf'] as $format) {
                $h->get('reports/' . $key . '?format=' . $format);
                $this->assertSame(200, $h->status, 'Rapport ' . $key . ' (' . $format . ')');
            }
            $this->assertSame('%PDF', substr($h->body, 0, 4), 'Rapport ' . $key . ' en PDF');
        }
    }
}
