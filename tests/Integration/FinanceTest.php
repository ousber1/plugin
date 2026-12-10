<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\Analytics;
use App\Services\CashService;
use App\Services\ExpenseService;
use App\Services\ReportService;
use App\Services\SaleService;
use Tests\Fixtures;
use Tests\TestCase;

/** Caisse, dépenses et rapports (cohérence des chiffres). */
final class FinanceTest extends TestCase
{
    public function testCashSessionCloseWithDifference(): void
    {
        $s = CashService::openSession();
        if ($s) {
            CashService::close((int) $s['id'], CashService::expectedCash((int) $s['id']), [], null);
        }
        $id = CashService::open(200, 'Fond de caisse');
        $this->assertThrows(fn() => CashService::open(100), \DomainException::class);
        CashService::movement($id, 'deposit', 50, Fixtures::methodId('cash'), null, null, 'Apport');
        $this->assertMoney(250, CashService::expectedCash($id));
        $r = CashService::close($id, 240, [], 'Comptage');
        $this->assertMoney(-10, $r['difference'], 'Écart de caisse');
        $this->assertSame('closed', $this->db()->fetchColumn('SELECT status FROM cash_sessions WHERE id = ?', [$id]));
        $this->assertSame(1, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM notifications WHERE type = 'cash_closing' AND title LIKE '%10,00%'"));
    }

    public function testCashExpenseLeavesRegisterAndDeleteRestores(): void
    {
        $sid = Fixtures::openCash();
        $before = CashService::expectedCash($sid);
        $cat = (int) $this->db()->fetchColumn('SELECT id FROM expense_categories ORDER BY id LIMIT 1');
        $id = ExpenseService::save(null, ['category_id' => $cat, 'amount' => 75, 'tax_amount' => 0, 'description' => 'Fournitures', 'expense_date' => date('Y-m-d'),
            'payment_method_id' => Fixtures::methodId('cash')]);
        $this->assertMatches('/^DEP-/', (string) $this->db()->fetchColumn('SELECT number FROM expenses WHERE id = ?', [$id]));
        $this->assertMoney($before - 75, CashService::expectedCash($sid));
        ExpenseService::delete($id);
        $this->assertMoney($before, CashService::expectedCash($sid), 'Suppression contre-passée');
    }

    public function testRecurringDateCalculation(): void
    {
        $this->assertSame('2026-02-28', ExpenseService::nextDate('2026-01-31', 'monthly'), 'Fin de mois conservée');
        $this->assertSame('2026-04-30', ExpenseService::nextDate('2026-01-31', 'quarterly'));
        $this->assertSame('2027-01-31', ExpenseService::nextDate('2026-01-31', 'yearly'));
    }

    public function testEveryReportRunsAndSalesMatchAnalytics(): void
    {
        Fixtures::openCash();
        $p = Fixtures::product(['selling_price' => 250]);
        SaleService::checkout(['items' => [['type' => 'product', 'product_id' => $p, 'quantity' => 2, 'unit_price' => 250]],
            'payments' => [['method_id' => Fixtures::methodId('cash'), 'amount' => 600]]]);
        $f = ['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'year' => (int) date('Y'), 'group' => 'day', 'source' => '', 'status' => '',
            'dimension' => 'product', 'dimension_purchase' => 'supplier', 'stock_kind' => 'all', 'financial' => true,
            'customer' => 0, 'operator' => 0, 'product' => 0, 'category' => 0, 'method' => 0, 'machine' => 0, 'supplier' => 0];
        foreach (array_keys(ReportService::REPORTS) as $key) {
            $r = ReportService::run($key, $f);
            $this->assertTrue(isset($r['columns'], $r['rows']), 'Rapport ' . $key . ' : structure');
        }
        $sales = ReportService::run('sales', $f);
        [$revenue] = Analytics::revenueBetween($f['from'], $f['to']);
        $this->assertMoney($revenue, $sales['totals']['ht'], 'CA HT du rapport = CA du tableau de bord');
        $this->assertTrue($revenue >= 500, 'La vente du test est comptée');
    }
}
