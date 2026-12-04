<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csv;
use App\Core\Paginator;
use App\Core\Receipt;
use App\Core\Request;
use App\Core\Session;
use App\Services\ExpenseService;

/**
 * Dépenses : saisie avec justificatif, catégories, dépenses récurrentes, analyse.
 */
final class ExpenseController extends Controller
{
    private function filters(): array
    {
        $from = Request::string('from');
        $to = Request::string('to');
        return [
            'q' => Request::string('q'),
            'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : date('Y-m-01'),
            'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : date('Y-m-d'),
            'category' => Request::int('category'), 'method' => Request::int('method'),
            'supplier' => Request::int('supplier'), 'machine' => Request::int('machine'),
        ];
    }

    private function where(array $f): array
    {
        $w = ['e.deleted_at IS NULL', 'e.expense_date BETWEEN :from AND :to'];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if ($f['q'] !== '') {
            $w[] = '(e.description LIKE :q1 OR e.number LIKE :q2 OR e.reference LIKE :q3)';
            $p += ['q1' => "%{$f['q']}%", 'q2' => "%{$f['q']}%", 'q3' => "%{$f['q']}%"];
        }
        foreach (['category' => 'e.category_id', 'method' => 'e.payment_method_id', 'supplier' => 'e.supplier_id', 'machine' => 'e.machine_id'] as $k => $col) {
            if ($f[$k]) {
                $w[] = "{$col} = :{$k}";
                $p[$k] = $f[$k];
            }
        }
        return [implode(' AND ', $w), $p];
    }

    private const FROM = 'FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN payment_methods pm ON pm.id = e.payment_method_id
        LEFT JOIN suppliers s ON s.id = e.supplier_id LEFT JOIN machines ma ON ma.id = e.machine_id LEFT JOIN users u ON u.id = e.user_id';

    public function index(): void
    {
        ExpenseService::processRecurring();
        $f = $this->filters();
        [$where, $params] = $this->where($f);
        $p = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . self::FROM . " WHERE {$where}", $params));
        $this->view('expenses/index', [
            'title' => 'Dépenses', 'f' => $f, 'p' => $p,
            'expenses' => $this->db->fetchAll('SELECT e.*, c.name AS category, c.color, pm.name AS method, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier, ma.name AS machine, u.full_name ' . self::FROM
                . " WHERE {$where} ORDER BY e.expense_date DESC, e.id DESC LIMIT {$p->limit()} OFFSET {$p->offset()}", $params),
            'totals' => $this->db->fetch('SELECT COUNT(*) AS n, COALESCE(SUM(e.amount),0) AS ttc, COALESCE(SUM(e.tax_amount),0) AS tax ' . self::FROM . " WHERE {$where}", $params),
            'byCategory' => $this->db->fetchAll('SELECT c.name, c.color, SUM(e.amount) AS total, COUNT(*) AS n ' . self::FROM . " WHERE {$where} GROUP BY c.id ORDER BY total DESC", $params),
            'due' => $this->db->fetchAll('SELECT r.*, c.name AS category FROM recurring_expenses r JOIN expense_categories c ON c.id = r.category_id
                WHERE r.is_active = 1 AND r.next_date <= (CURDATE() + INTERVAL 7 DAY) ORDER BY r.next_date'),
        ] + $this->lists());
    }

    public function export(): void
    {
        [$where, $params] = $this->where($this->filters());
        $rows = $this->db->fetchAll('SELECT e.*, c.name AS category, pm.name AS method, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier, ma.name AS machine, u.full_name ' . self::FROM . " WHERE {$where} ORDER BY e.expense_date, e.id", $params);
        foreach ($rows as &$r) {
            $r['amount'] = (float) $r['amount'];
            $r['tax_amount'] = (float) $r['tax_amount'];
            $r['ht'] = round($r['amount'] - $r['tax_amount'], 2);
            $r['date_fr'] = format_date($r['expense_date']);
        }
        unset($r);
        Csv::download('depenses-' . date('Y-m-d') . '.csv', [
            'number' => 'N°', 'date_fr' => 'Date', 'category' => 'Catégorie', 'description' => 'Description', 'ht' => 'Montant HT',
            'tax_amount' => 'TVA récupérable', 'amount' => 'Montant TTC', 'method' => 'Mode de paiement', 'reference' => 'Référence',
            'supplier' => 'Fournisseur', 'machine' => 'Machine', 'full_name' => 'Saisi par',
        ], $rows);
    }

    private function lists(): array
    {
        return [
            'categories' => $this->db->fetchAll('SELECT id, name, color, is_active FROM expense_categories ORDER BY is_active DESC, name'),
            'methods' => $this->db->fetchAll('SELECT id, name, affects_cash FROM payment_methods WHERE is_active = 1 AND is_credit = 0 ORDER BY sort_order'),
            'suppliers' => $this->db->fetchAll('SELECT id, COALESCE(NULLIF(company, \'\'), name) AS name FROM suppliers WHERE deleted_at IS NULL ORDER BY name'),
            'machines' => $this->db->fetchAll('SELECT id, name FROM machines WHERE deleted_at IS NULL ORDER BY name'),
        ];
    }

    public function create(): void
    {
        $recurring = Request::int('recurring') ? $this->db->fetch('SELECT * FROM recurring_expenses WHERE id = ?', [Request::int('recurring')]) : null;
        $this->view('expenses/form', ['title' => 'Nouvelle dépense', 'e' => null, 'recurring' => $recurring,
            'cashOpen' => (bool) \App\Services\CashService::openSession(),
            'breadcrumbs' => [['Dépenses', 'expenses'], ['Nouvelle', null]]] + $this->lists());
    }

    public function store(): void
    {
        try {
            $file = Receipt::store('attachment', 'expenses');
            $id = ExpenseService::save(null, $this->payload(), $file);
        } catch (\DomainException | \RuntimeException $e) {
            $this->fail($e->getMessage(), 'expenses/create');
        }
        Session::flash('success', 'Dépense enregistrée.');
        $this->redirect(Request::string('again') ? 'expenses/create' : 'expenses', Request::string('again') ? [] : ['from' => min(date('Y-m-01'), Request::string('expense_date'))]);
    }

    public function edit(int $id): void
    {
        $e = $this->findOrFail('expenses', $id, 'expenses', 'Dépense');
        $this->view('expenses/form', ['title' => 'Modifier la dépense ' . $e['number'], 'e' => $e, 'recurring' => null,
            'cashOpen' => (bool) \App\Services\CashService::openSession(),
            'breadcrumbs' => [['Dépenses', 'expenses'], [$e['number'], null]]] + $this->lists());
    }

    public function update(int $id): void
    {
        $e = $this->findOrFail('expenses', $id, 'expenses', 'Dépense');
        try {
            $file = Receipt::store('attachment', 'expenses');
            ExpenseService::save($id, $this->payload(), $file);
            if ($file && $e['attachment']) {
                Receipt::delete($e['attachment'], 'expenses');
            }
        } catch (\DomainException | \RuntimeException $ex) {
            $this->fail($ex->getMessage(), 'expenses/' . $id . '/edit');
        }
        Session::flash('success', 'Dépense mise à jour.');
        $this->redirect('expenses', ['from' => min(date('Y-m-01'), Request::string('expense_date'))]);
    }

    public function delete(int $id): void
    {
        try {
            ExpenseService::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'expenses');
        }
        Session::flash('success', 'Dépense supprimée.');
        $this->back('expenses');
    }

    public function attachment(int $id): void
    {
        $e = $this->db->fetch('SELECT attachment, number FROM expenses WHERE id = ?', [$id]);
        if (!$e || !Receipt::send($e['attachment'], 'expenses', 'justificatif-' . $e['number'])) {
            $this->fail('Justificatif introuvable.', 'expenses');
        }
    }

    private function payload(): array
    {
        $amount = Request::decimal('amount');
        $tax = Request::decimal('tax_amount');
        // Saisie HT + taux : TVA calculée
        if (Request::string('amount_mode') === 'ht') {
            $rate = Request::decimal('tax_rate');
            $tax = round($amount * $rate / 100, 2);
            $amount = round($amount + $tax, 2);
        }
        return [
            'category_id' => Request::int('category_id'), 'supplier_id' => Request::int('supplier_id'), 'machine_id' => Request::int('machine_id'),
            'expense_date' => Request::string('expense_date'), 'amount' => $amount, 'tax_amount' => $tax,
            'payment_method_id' => Request::int('payment_method_id'), 'reference' => Request::string('reference'),
            'description' => Request::string('description'), 'recurring_expense_id' => Request::int('recurring_expense_id'),
        ];
    }

    /* ------------------------------------------------------------------
       Catégories
       ------------------------------------------------------------------ */

    public function categories(): void
    {
        $this->view('expenses/categories', [
            'title' => 'Catégories de dépenses',
            'rows' => $this->db->fetchAll('SELECT c.*, (SELECT COUNT(*) FROM expenses WHERE category_id = c.id AND deleted_at IS NULL) AS n,
                (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE category_id = c.id AND deleted_at IS NULL AND YEAR(expense_date) = YEAR(CURDATE())) AS year_total
                FROM expense_categories c ORDER BY c.is_active DESC, c.name'),
            'breadcrumbs' => [['Dépenses', 'expenses'], ['Catégories', null]],
        ]);
    }

    public function saveCategory(): void
    {
        $id = Request::int('id');
        $name = mb_substr(trim(Request::string('name')), 0, 100);
        if ($name === '') {
            $this->fail('Indiquez le nom de la catégorie.', 'expenses/categories');
        }
        $color = preg_match('/^#[0-9a-f]{6}$/i', Request::string('color')) ? Request::string('color') : '#6c757d';
        $data = ['name' => $name, 'color' => $color, 'is_active' => Request::int('is_active', $id ? 0 : 1) ? 1 : 0];
        if ($id) {
            $this->db->update('expense_categories', $data, 'id = :id', ['id' => $id]);
        } else {
            $code = substr(preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: 'cat')), 0, 20) ?: 'cat';
            $base = $code;
            for ($i = 2; $this->db->fetchColumn('SELECT id FROM expense_categories WHERE code = ?', [$code]); $i++) {
                $code = substr($base, 0, 26) . '_' . $i;
            }
            $id = $this->db->insert('expense_categories', $data + ['code' => $code]);
        }
        AuditLog::log('save', 'expenses', 'expense_category', $id, 'Catégorie de dépense « ' . $name . ' »');
        Session::flash('success', 'Catégorie enregistrée.');
        $this->redirect('expenses/categories');
    }

    /* ------------------------------------------------------------------
       Dépenses récurrentes
       ------------------------------------------------------------------ */

    public function recurring(): void
    {
        ExpenseService::processRecurring();
        $this->view('expenses/recurring', [
            'title' => 'Dépenses récurrentes',
            'rows' => $this->db->fetchAll('SELECT r.*, c.name AS category, c.color, pm.name AS method, pm.affects_cash, COALESCE(NULLIF(s.company, \'\'), s.name) AS supplier,
                (SELECT MAX(expense_date) FROM expenses WHERE recurring_expense_id = r.id AND deleted_at IS NULL) AS last_date
                FROM recurring_expenses r JOIN expense_categories c ON c.id = r.category_id LEFT JOIN payment_methods pm ON pm.id = r.payment_method_id
                LEFT JOIN suppliers s ON s.id = r.supplier_id ORDER BY r.is_active DESC, r.next_date'),
            'edit' => Request::int('edit') ? $this->db->fetch('SELECT * FROM recurring_expenses WHERE id = ?', [Request::int('edit')]) : null,
            'breadcrumbs' => [['Dépenses', 'expenses'], ['Récurrentes', null]],
        ] + $this->lists());
    }

    public function saveRecurring(): void
    {
        $id = Request::int('id');
        $desc = mb_substr(trim(Request::string('description')), 0, 255);
        $amount = round(Request::decimal('amount'), 2);
        $next = Request::string('next_date');
        $freq = Request::string('frequency');
        $end = Request::string('end_date');
        $err = match (true) {
            $desc === '' => 'Décrivez la dépense récurrente (ex. Loyer atelier).',
            $amount <= 0 => 'Le montant doit être positif.',
            !Request::int('category_id') => 'Choisissez la catégorie.',
            !preg_match('/^\d{4}-\d{2}-\d{2}$/', $next) => 'Indiquez la prochaine échéance.',
            !isset(ExpenseService::FREQUENCIES[$freq]) => 'Fréquence invalide.',
            $end !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $end < $next) => 'La date de fin doit suivre la prochaine échéance.',
            default => null,
        };
        if ($err) {
            $this->fail($err, 'expenses/recurring', $id ? ['edit' => $id] : []);
        }
        $data = [
            'category_id' => Request::int('category_id'), 'supplier_id' => Request::int('supplier_id') ?: null, 'description' => $desc, 'amount' => $amount,
            'frequency' => $freq, 'next_date' => $next, 'end_date' => $end ?: null, 'payment_method_id' => Request::int('payment_method_id') ?: null,
            'auto_create' => Request::int('auto_create') ? 1 : 0, 'is_active' => Request::int('is_active') ? 1 : 0,
        ];
        if ($id) {
            $this->db->update('recurring_expenses', $data, 'id = :id', ['id' => $id]);
        } else {
            $id = $this->db->insert('recurring_expenses', $data + ['created_by' => Auth::id()]);
        }
        AuditLog::log('save', 'expenses', 'recurring_expense', $id, 'Dépense récurrente « ' . $desc . ' » (' . money($amount) . ', ' . ExpenseService::FREQUENCIES[$freq] . ')');
        Session::flash('success', 'Dépense récurrente enregistrée.' . ($data['auto_create'] ? ' Elle sera créée automatiquement à chaque échéance.' : ' Un rappel vous sera envoyé à chaque échéance.'));
        $this->redirect('expenses/recurring');
    }

    public function generate(int $id): void
    {
        try {
            $eid = ExpenseService::generate($id, Request::string('amount') !== '' ? Request::decimal('amount') : null, Request::int('payment_method_id') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'expenses/recurring');
        }
        Session::flash('success', 'Dépense enregistrée ; prochaine échéance mise à jour.');
        $this->back('expenses/recurring');
    }

    public function deleteRecurring(int $id): void
    {
        $this->db->update('recurring_expenses', ['is_active' => 0], 'id = :id', ['id' => $id]);
        AuditLog::log('disable', 'expenses', 'recurring_expense', $id, 'Dépense récurrente désactivée');
        Session::flash('success', 'Dépense récurrente arrêtée (les dépenses déjà enregistrées sont conservées).');
        $this->redirect('expenses/recurring');
    }

    /* ------------------------------------------------------------------
       Analyse
       ------------------------------------------------------------------ */

    public function analytics(): void
    {
        $year = max(2000, min(2100, Request::int('year', (int) date('Y'))));
        $month = preg_match('/^\d{4}-\d{2}$/', Request::string('month')) ? Request::string('month') : date('Y-m');
        $cats = $this->db->fetchAll('SELECT id, name, color FROM expense_categories ORDER BY name');
        $raw = $this->db->fetchAll('SELECT category_id, MONTH(expense_date) AS m, SUM(amount) AS ttc, SUM(amount - tax_amount) AS ht FROM expenses
            WHERE deleted_at IS NULL AND YEAR(expense_date) = ? GROUP BY category_id, MONTH(expense_date)', [$year]);
        $matrix = [];
        foreach ($raw as $r) {
            $matrix[(int) $r['category_id']][(int) $r['m']] = (float) $r['ttc'];
        }
        $prev = array_column($this->db->fetchAll('SELECT category_id, SUM(amount) AS t FROM expenses WHERE deleted_at IS NULL AND YEAR(expense_date) = ? GROUP BY category_id', [$year - 1]), 't', 'category_id');
        $daily = $this->db->fetchAll('SELECT expense_date AS d, SUM(amount) AS total, COUNT(*) AS n FROM expenses WHERE deleted_at IS NULL AND DATE_FORMAT(expense_date, "%Y-%m") = ? GROUP BY expense_date ORDER BY expense_date', [$month]);
        $this->view('expenses/analytics', [
            'title' => 'Analyse des dépenses', 'year' => $year, 'month' => $month, 'cats' => $cats, 'matrix' => $matrix, 'prev' => $prev, 'daily' => $daily,
            'bySupplier' => $this->db->fetchAll('SELECT s.id, COALESCE(NULLIF(s.company, \'\'), s.name) AS name, SUM(e.amount) AS total, COUNT(*) AS n FROM expenses e JOIN suppliers s ON s.id = e.supplier_id
                WHERE e.deleted_at IS NULL AND YEAR(e.expense_date) = ? GROUP BY s.id ORDER BY total DESC LIMIT 10', [$year]),
            'byMachine' => $this->db->fetchAll('SELECT m.id, m.name, SUM(e.amount) AS total, COUNT(*) AS n FROM expenses e JOIN machines m ON m.id = e.machine_id
                WHERE e.deleted_at IS NULL AND YEAR(e.expense_date) = ? GROUP BY m.id ORDER BY total DESC', [$year]),
            'scripts' => ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', asset('js/finance.js')],
            'breadcrumbs' => [['Dépenses', 'expenses'], ['Analyse', null]],
        ]);
    }
}
