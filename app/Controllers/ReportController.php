<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Csv;
use App\Core\Request;
use App\Services\ReportService;

/**
 * Centre des rapports : filtres communs, affichage, export CSV, impression et PDF.
 */
final class ReportController extends Controller
{
    public function index(): void
    {
        $groups = [];
        foreach (ReportService::REPORTS as $key => [$title, $icon, $group, $perm, $desc]) {
            if (can($perm)) {
                $groups[$group][$key] = compact('title', 'icon', 'desc');
            }
        }
        $this->view('reports/index', ['title' => 'Rapports', 'groups' => $groups]);
    }

    private function filters(): array
    {
        $date = static fn(string $k, string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string($k)) ? Request::string($k) : $d;
        $f = [
            'from' => $date('from', date('Y-m-01')), 'to' => $date('to', date('Y-m-d')),
            'year' => max(2000, min(2100, Request::int('year', (int) date('Y')))),
            'group' => in_array(Request::string('group'), ['day', 'week', 'month'], true) ? Request::string('group') : 'day',
            'source' => Request::string('source'), 'status' => Request::string('status'),
            'dimension' => in_array(Request::string('dimension'), ['product', 'category', 'customer'], true) ? Request::string('dimension') : 'product',
            'dimension_purchase' => Request::string('dimension_purchase') === 'material' ? 'material' : 'supplier',
            'stock_kind' => in_array(Request::string('stock_kind'), ['material', 'product'], true) ? Request::string('stock_kind') : 'all',
            'financial' => can('reports.financial'),
        ];
        foreach (['customer', 'operator', 'product', 'category', 'method', 'machine', 'supplier'] as $k) {
            $f[$k] = Request::int($k);
        }
        if ($f['from'] > $f['to']) {
            [$f['from'], $f['to']] = [$f['to'], $f['from']];
        }
        return $f;
    }

    private function lists(array $filters): array
    {
        $db = $this->db;
        $need = array_flip($filters);
        return [
            'customers' => isset($need['customer']) ? $db->fetchAll("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL ORDER BY name LIMIT 1000") : [],
            'operators' => isset($need['operator']) ? $db->fetchAll('SELECT id, full_name AS name FROM users ORDER BY full_name') : [],
            'products' => isset($need['product']) ? $db->fetchAll('SELECT id, name FROM products WHERE deleted_at IS NULL ORDER BY name LIMIT 2000') : [],
            'categories' => isset($need['category']) ? $db->fetchAll('SELECT id, name FROM categories WHERE deleted_at IS NULL ORDER BY name') : [],
            'expenseCategories' => $db->fetchAll('SELECT id, name FROM expense_categories ORDER BY name'),
            'methods' => isset($need['method']) ? $db->fetchAll('SELECT id, name FROM payment_methods ORDER BY sort_order') : [],
            'machines' => isset($need['machine']) ? $db->fetchAll('SELECT id, name FROM machines WHERE deleted_at IS NULL ORDER BY name') : [],
            'suppliers' => isset($need['supplier']) ? $db->fetchAll('SELECT id, COALESCE(NULLIF(company, \'\'), name) AS name FROM suppliers WHERE deleted_at IS NULL ORDER BY name') : [],
        ];
    }

    public function show(string $key): void
    {
        $def = ReportService::REPORTS[$key] ?? null;
        if (!$def) {
            $this->fail('Rapport introuvable.', 'reports');
        }
        [$title, $icon, $group, $perm, $desc, $filters] = $def;
        $this->authorize($perm);
        $f = $this->filters();
        $data = ReportService::run($key, $f);
        $period = in_array('year', $filters, true) ? 'Année ' . $f['year'] : 'Du ' . format_date($f['from']) . ' au ' . format_date($f['to']);
        $format = Request::string('format');
        if ($format === 'csv' || $format === 'pdf') {
            $this->authorize('reports.export');
        }
        if ($format === 'csv') {
            $rows = $data['rows'];
            if ($data['totals']) {
                $rows[] = $data['totals'];
            }
            $cols = array_map(static fn($c) => $c[0], $data['columns']);
            foreach ($rows as &$r) {
                foreach ($data['columns'] as $k => [, $type]) {
                    if (in_array($type, ['date', 'datetime'], true)) {
                        $r[$k] = format_date($r[$k] ?? null, $type === 'datetime');
                    } elseif ($type !== 'text' && isset($r[$k])) {
                        $r[$k] = (float) $r[$k];
                    }
                }
            }
            unset($r);
            Csv::download('rapport-' . $key . '-' . ($f['from'] ?? '') . '.csv', $cols, $rows);
        }
        $vars = ['title' => $title, 'key' => $key, 'icon' => $icon, 'desc' => $desc, 'filters' => $filters, 'f' => $f, 'period' => $period, 'r' => $data];
        if ($format === 'print' || $format === 'pdf') {
            $this->printable('reports/print', $vars + ['docHeadRight' => '<div class="text-end"><div class="doc-title">' . e(mb_strtoupper($title)) . '</div><div>' . e($period) . '</div><div class="small text-secondary">Édité le ' . e(format_date(date('Y-m-d H:i:s'), true)) . '</div></div>'],
                'rapport-' . $key . '-' . date('Y-m-d'), $data['orientation']);
            return;
        }
        $this->view('reports/show', $vars + $this->lists($filters) + [
            'breadcrumbs' => [['Rapports', 'reports'], [$title, null]],
            'scripts' => $data['chart'] ? ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', asset('js/finance.js')] : [],
        ]);
    }
}
