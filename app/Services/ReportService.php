<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Rapports : chaque rapport renvoie une structure unique (colonnes typées, lignes, totaux, graphique, indicateurs)
 * affichée à l'écran et exportée à l'identique (CSV, impression, PDF).
 *
 * Définitions communes : CA HT = Analytics::revenueSql() (tickets non facturés + factures − avoirs) ;
 * résultat net estimé = CA HT − coût des ventes − dépenses HT.
 */
final class ReportService
{
    public const MONTHS = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];

    /** key => [titre, icône, groupe, permission, description, filtres disponibles] */
    public const REPORTS = [
        'sales'       => ['Ventes par période', 'bi-graph-up-arrow', 'Ventes', 'reports.view', 'Nombre de pièces, CA HT, TVA et TTC par jour, semaine ou mois.', ['group', 'customer', 'operator', 'source']],
        'products'    => ['Ventes par produit', 'bi-box', 'Ventes', 'reports.view', 'Quantités et chiffre d\'affaires par produit ou service.', ['category', 'customer', 'operator', 'product']],
        'categories'  => ['Ventes par catégorie', 'bi-tags', 'Ventes', 'reports.view', 'Chiffre d\'affaires et part de chaque catégorie.', ['customer', 'operator']],
        'customers'   => ['Ventes par client', 'bi-people', 'Ventes', 'reports.view', 'Meilleurs clients, panier moyen et solde dû.', ['operator']],
        'operators'   => ['Ventes par opérateur', 'bi-person-badge', 'Ventes', 'reports.view', 'Performance de chaque vendeur / caissier.', ['source']],
        'payments'    => ['Encaissements', 'bi-wallet2', 'Ventes', 'reports.view', 'Paiements reçus et remboursements par mode de paiement.', ['method', 'operator', 'customer']],
        'outstanding' => ['Factures impayées', 'bi-exclamation-diamond', 'Ventes', 'reports.view', 'Factures clients non soldées et retards.', ['customer', 'status']],
        'pnl'         => ['Résultat net estimé', 'bi-calculator', 'Finances', 'reports.financial', 'Compte de résultat simplifié mois par mois (CA, coût des ventes, dépenses).', ['year']],
        'margins'     => ['Analyse des marges', 'bi-percent', 'Finances', 'reports.financial', 'Marge brute par produit, catégorie ou client.', ['dimension', 'category', 'customer']],
        'expenses'    => ['Dépenses par catégorie', 'bi-receipt-cutoff', 'Finances', 'reports.financial', 'Charges HT et TVA récupérable par catégorie.', ['category', 'method']],
        'tax'         => ['Synthèse TVA', 'bi-bank', 'Finances', 'reports.financial', 'TVA collectée (ventes − avoirs) et TVA déductible (achats, dépenses) par mois.', ['year']],
        'cash'        => ['Sessions de caisse', 'bi-cash-stack', 'Finances', 'reports.financial', 'Ouvertures, clôtures, entrées/sorties et écarts de caisse.', ['operator']],
        'purchases'   => ['Achats', 'bi-cart-check', 'Achats & stock', 'purchases.view', 'Achats facturés par fournisseur ou par matière.', ['dimension_purchase', 'supplier']],
        'stock'       => ['Valorisation du stock', 'bi-box-seam', 'Achats & stock', 'stock.view', 'Quantités, coût moyen pondéré et valeur du stock.', ['stock_kind', 'category']],
        'production'  => ['Production', 'bi-gear-wide-connected', 'Achats & stock', 'production.view', 'Ordres de production terminés, délais et coûts réels.', ['machine', 'operator']],
        'machines'    => ['Machines', 'bi-printer', 'Achats & stock', 'machines.view', 'Heures d\'utilisation, production, maintenance et pannes.', ['machine']],
    ];

    public static function run(string $key, array $f): array
    {
        $method = 'r' . ucfirst($key);
        $out = self::$method($f) + ['kpis' => [], 'chart' => null, 'totals' => null, 'note' => null, 'orientation' => 'portrait'];
        return $out;
    }

    private static function db(): Database
    {
        return Database::instance();
    }

    private static function pct(float $part, float $whole): float
    {
        return abs($whole) > 0.004 ? round($part / $whole * 100, 1) : 0.0;
    }

    /** Somme des colonnes numériques. */
    private static function sum(array $rows, array $keys): array
    {
        $t = [];
        foreach ($keys as $k) {
            $t[$k] = round(array_sum(array_map(static fn($r) => (float) ($r[$k] ?? 0), $rows)), 2);
        }
        return $t;
    }

    private static function cast(array $rows, array $numeric): array
    {
        foreach ($rows as &$r) {
            foreach ($numeric as $k) {
                $r[$k] = round((float) ($r[$k] ?? 0), 3);
            }
        }
        return $rows;
    }

    /** Filtres SQL communs sur revenueSql / soldLinesSql (alias r). */
    private static function revenueWhere(array $f, string $alias = 'r'): array
    {
        $w = ["{$alias}.doc_date BETWEEN :from AND :to"];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if ($f['customer']) {
            $w[] = "{$alias}.customer_id = :customer";
            $p['customer'] = $f['customer'];
        }
        if ($f['operator']) {
            $w[] = "{$alias}.user_id = :operator";
            $p['operator'] = $f['operator'];
        }
        return [$w, $p];
    }

    private static function chartBar(array $rows, string $labelKey, string $valueKey, string $label, int $limit = 12, bool $horizontal = true): array
    {
        $rows = array_slice($rows, 0, $limit);
        return ['type' => 'bar', 'horizontal' => $horizontal, 'labels' => array_map(static fn($r) => mb_strimwidth((string) $r[$labelKey], 0, 28, '…'), $rows),
            'datasets' => [['label' => $label, 'color' => 'series-1', 'data' => array_map(static fn($r) => round((float) $r[$valueKey], 2), $rows)]]];
    }

    /* ------------------------------------------------------------------
       Ventes
       ------------------------------------------------------------------ */

    private static function rSales(array $f): array
    {
        [$w, $p] = self::revenueWhere($f);
        if (in_array($f['source'], ['sale', 'invoice', 'credit_note'], true)) {
            $w[] = 'r.source = :source';
            $p['source'] = $f['source'];
        }
        $fmt = ['day' => '%Y-%m-%d', 'week' => '%x-S%v', 'month' => '%Y-%m'][$f['group']] ?? '%Y-%m-%d';
        $rows = self::db()->fetchAll("SELECT DATE_FORMAT(r.doc_date, '{$fmt}') AS period, MIN(r.doc_date) AS d,
                SUM(r.source = 'sale') AS tickets, SUM(r.source = 'invoice') AS invoices, SUM(r.source = 'credit_note') AS credit_notes,
                SUM(r.revenue_ht) AS ht, SUM(r.tax) AS tax, SUM(r.revenue_ht + r.tax) AS ttc, SUM(r.revenue_ht - r.cost) AS margin
            FROM " . Analytics::revenueSql() . ' r WHERE ' . implode(' AND ', $w) . ' GROUP BY period ORDER BY period', $p);
        foreach ($rows as &$r) {
            $r['label'] = $f['group'] === 'month' ? self::MONTHS[(int) substr($r['period'], 5, 2) - 1] . ' ' . substr($r['period'], 0, 4)
                : ($f['group'] === 'week' ? 'Semaine ' . substr($r['period'], 6) . ' ' . substr($r['period'], 0, 4) : format_date($r['d']));
        }
        unset($r);
        $rows = self::cast($rows, ['tickets', 'invoices', 'credit_notes', 'ht', 'tax', 'ttc', 'margin']);
        $t = self::sum($rows, ['tickets', 'invoices', 'credit_notes', 'ht', 'tax', 'ttc', 'margin']);
        $docs = $t['tickets'] + $t['invoices'];
        $cols = ['label' => ['Période', 'text'], 'tickets' => ['Tickets', 'int'], 'invoices' => ['Factures', 'int'], 'credit_notes' => ['Avoirs', 'int'],
            'ht' => ['CA HT', 'money'], 'tax' => ['TVA', 'money'], 'ttc' => ['CA TTC', 'money']];
        if ($f['financial']) {
            $cols['margin'] = ['Marge brute', 'money'];
        }
        return ['columns' => $cols, 'rows' => $rows, 'totals' => ['label' => 'Total'] + $t,
            'kpis' => [['CA HT', money($t['ht'])], ['CA TTC', money($t['ttc'])], ['Pièces de vente', number_fr($docs, 0)], ['Panier moyen HT', money($docs ? $t['ht'] / $docs : 0)]],
            'chart' => ['type' => 'bar', 'labels' => array_column($rows, 'label'), 'datasets' => array_values(array_filter([
                ['label' => 'CA HT', 'color' => 'series-1', 'data' => array_column($rows, 'ht')],
                $f['financial'] ? ['label' => 'Marge brute', 'color' => 'series-3', 'kind' => 'line', 'data' => array_column($rows, 'margin')] : null]))]];
    }

    private static function soldLines(array $f, string $select, string $group, string $order = 'ht DESC'): array
    {
        [$w, $p] = self::revenueWhere($f, 'l');
        if ($f['category']) {
            $w[] = 'pr.category_id = :category';
            $p['category'] = $f['category'];
        }
        if ($f['product']) {
            $w[] = 'l.product_id = :product';
            $p['product'] = $f['product'];
        }
        return self::db()->fetchAll("SELECT {$select}, SUM(l.quantity) AS qty, SUM(l.revenue_ht) AS ht, SUM(l.cost) AS cost, SUM(l.revenue_ht - l.cost) AS margin
            FROM " . Analytics::soldLinesSql() . ' l LEFT JOIN products pr ON pr.id = l.product_id LEFT JOIN categories c ON c.id = pr.category_id
            LEFT JOIN customers cu ON cu.id = l.customer_id WHERE ' . implode(' AND ', $w) . " GROUP BY {$group} ORDER BY {$order}", $p);
    }

    private static function rProducts(array $f): array
    {
        $rows = self::cast(self::soldLines($f, "COALESCE(pr.name, MAX(l.description)) AS name, pr.code, COALESCE(c.name, '—') AS category",
            'COALESCE(l.product_id, l.description)'), ['qty', 'ht', 'cost', 'margin']);
        $t = self::sum($rows, ['qty', 'ht', 'cost', 'margin']);
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['ht'], $t['ht']);
            $r['rate'] = self::pct($r['margin'], $r['ht']);
        }
        unset($r);
        $cols = ['name' => ['Produit / service', 'text'], 'code' => ['Code', 'text'], 'category' => ['Catégorie', 'text'], 'qty' => ['Quantité', 'qty'],
            'ht' => ['CA HT', 'money'], 'share' => ['Part', 'pct']];
        if ($f['financial']) {
            $cols += ['margin' => ['Marge brute', 'money'], 'rate' => ['Taux de marge', 'pct']];
        }
        return ['columns' => $cols, 'rows' => $rows, 'totals' => ['name' => 'Total (' . count($rows) . ')', 'share' => 100, 'rate' => self::pct($t['margin'], $t['ht'])] + $t,
            'kpis' => [['CA HT', money($t['ht'])], ['Articles vendus', (string) count($rows)], ['Meilleure vente', $rows[0]['name'] ?? '—']],
            'chart' => self::chartBar($rows, 'name', 'ht', 'CA HT')];
    }

    private static function rCategories(array $f): array
    {
        $rows = self::cast(self::soldLines($f, "COALESCE(c.name, 'Sans catégorie') AS name", 'c.id'), ['qty', 'ht', 'cost', 'margin']);
        $t = self::sum($rows, ['qty', 'ht', 'cost', 'margin']);
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['ht'], $t['ht']);
            $r['rate'] = self::pct($r['margin'], $r['ht']);
        }
        unset($r);
        $cols = ['name' => ['Catégorie', 'text'], 'qty' => ['Quantité', 'qty'], 'ht' => ['CA HT', 'money'], 'share' => ['Part', 'pct']];
        if ($f['financial']) {
            $cols += ['margin' => ['Marge brute', 'money'], 'rate' => ['Taux de marge', 'pct']];
        }
        return ['columns' => $cols, 'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100, 'rate' => self::pct($t['margin'], $t['ht'])] + $t,
            'chart' => self::chartBar($rows, 'name', 'ht', 'CA HT')];
    }

    private static function rCustomers(array $f): array
    {
        [$w, $p] = self::revenueWhere($f);
        $w[] = 'r.customer_id IS NOT NULL';
        $rows = self::db()->fetchAll("SELECT r.customer_id, COALESCE(NULLIF(cu.company_name, ''), cu.full_name) AS name, cu.code,
                SUM(r.source <> 'credit_note') AS docs, SUM(r.revenue_ht) AS ht, SUM(r.revenue_ht + r.tax) AS ttc, SUM(r.revenue_ht - r.cost) AS margin, MAX(r.doc_date) AS last_date
            FROM " . Analytics::revenueSql() . ' r JOIN customers cu ON cu.id = r.customer_id WHERE ' . implode(' AND ', $w) . ' GROUP BY r.customer_id ORDER BY ht DESC', $p);
        $rows = self::cast($rows, ['docs', 'ht', 'ttc', 'margin']);
        $balances = [];
        foreach (DebtService::customers()['rows'] as $b) {
            $balances[$b['id']] = $b['balance'];
        }
        $t = self::sum($rows, ['docs', 'ht', 'ttc', 'margin']);
        foreach ($rows as &$r) {
            $r['avg'] = $r['docs'] ? round($r['ht'] / $r['docs'], 2) : 0;
            $r['share'] = self::pct($r['ht'], $t['ht']);
            $r['due'] = $balances[$r['customer_id']] ?? 0;
            $r['last'] = $r['last_date'];
        }
        unset($r);
        $walkIn = (float) self::db()->fetchColumn('SELECT COALESCE(SUM(r.revenue_ht), 0) FROM ' . Analytics::revenueSql() . ' r WHERE r.customer_id IS NULL AND r.doc_date BETWEEN ? AND ?', [$f['from'], $f['to']]);
        $cols = ['name' => ['Client', 'text'], 'code' => ['Code', 'text'], 'docs' => ['Pièces', 'int'], 'ht' => ['CA HT', 'money'], 'ttc' => ['CA TTC', 'money'],
            'avg' => ['Panier moyen HT', 'money'], 'share' => ['Part', 'pct']];
        if ($f['financial']) {
            $cols['margin'] = ['Marge brute', 'money'];
        }
        $cols += ['due' => ['Solde dû actuel', 'money'], 'last' => ['Dernier achat', 'date']];
        return ['columns' => $cols, 'rows' => $rows, 'totals' => ['name' => 'Total clients identifiés (' . count($rows) . ')', 'share' => 100, 'due' => array_sum(array_column($rows, 'due'))] + $t,
            'kpis' => [['CA clients identifiés', money($t['ht'])], ['Clients actifs', (string) count($rows)], ['Ventes comptoir (sans client)', money($walkIn)]],
            'chart' => self::chartBar($rows, 'name', 'ht', 'CA HT', 10), 'orientation' => 'landscape'];
    }

    private static function rOperators(array $f): array
    {
        $w = ['r.doc_date BETWEEN :from AND :to'];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if (in_array($f['source'], ['sale', 'invoice', 'credit_note'], true)) {
            $w[] = 'r.source = :source';
            $p['source'] = $f['source'];
        }
        $rows = self::cast(self::db()->fetchAll("SELECT COALESCE(u.full_name, 'Non renseigné') AS name, SUM(r.source = 'sale') AS tickets, SUM(r.source = 'invoice') AS invoices,
                SUM(r.source = 'credit_note') AS credit_notes, SUM(r.revenue_ht) AS ht, SUM(r.revenue_ht + r.tax) AS ttc, SUM(r.revenue_ht - r.cost) AS margin
            FROM " . Analytics::revenueSql() . ' r LEFT JOIN users u ON u.id = r.user_id WHERE ' . implode(' AND ', $w) . ' GROUP BY r.user_id ORDER BY ht DESC', $p),
            ['tickets', 'invoices', 'credit_notes', 'ht', 'ttc', 'margin']);
        $t = self::sum($rows, ['tickets', 'invoices', 'credit_notes', 'ht', 'ttc', 'margin']);
        foreach ($rows as &$r) {
            $n = $r['tickets'] + $r['invoices'];
            $r['avg'] = $n ? round($r['ht'] / $n, 2) : 0;
            $r['share'] = self::pct($r['ht'], $t['ht']);
        }
        unset($r);
        $cols = ['name' => ['Opérateur', 'text'], 'tickets' => ['Tickets', 'int'], 'invoices' => ['Factures', 'int'], 'credit_notes' => ['Avoirs', 'int'],
            'ht' => ['CA HT', 'money'], 'ttc' => ['CA TTC', 'money'], 'avg' => ['Panier moyen HT', 'money'], 'share' => ['Part', 'pct']];
        if ($f['financial']) {
            $cols['margin'] = ['Marge brute', 'money'];
        }
        return ['columns' => $cols, 'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100] + $t, 'chart' => self::chartBar($rows, 'name', 'ht', 'CA HT')];
    }

    private static function rPayments(array $f): array
    {
        $w = ['p.status = \'valid\'', 'DATE(p.payment_date) BETWEEN :from AND :to'];
        $prm = ['from' => $f['from'], 'to' => $f['to']];
        foreach (['method' => 'p.payment_method_id', 'operator' => 'p.user_id', 'customer' => 'p.customer_id'] as $k => $col) {
            if ($f[$k]) {
                $w[] = "{$col} = :{$k}";
                $prm[$k] = $f[$k];
            }
        }
        $rows = self::cast(self::db()->fetchAll("SELECT pm.name, SUM(p.direction <> 'refund') AS n_in, SUM(CASE WHEN p.direction <> 'refund' THEN p.amount ELSE 0 END) AS received,
                SUM(p.direction = 'refund') AS n_out, SUM(CASE WHEN p.direction = 'refund' THEN p.amount ELSE 0 END) AS refunded
            FROM payments p JOIN payment_methods pm ON pm.id = p.payment_method_id WHERE " . implode(' AND ', $w) . ' GROUP BY pm.id ORDER BY received DESC', $prm),
            ['n_in', 'received', 'n_out', 'refunded']);
        foreach ($rows as &$r) {
            $r['net'] = round($r['received'] - $r['refunded'], 2);
        }
        unset($r);
        $t = self::sum($rows, ['n_in', 'received', 'n_out', 'refunded', 'net']);
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['net'], $t['net']);
        }
        unset($r);
        return ['columns' => ['name' => ['Mode de paiement', 'text'], 'n_in' => ['Encaissements', 'int'], 'received' => ['Montant reçu', 'money'],
                'n_out' => ['Remboursements', 'int'], 'refunded' => ['Montant remboursé', 'money'], 'net' => ['Net encaissé', 'money'], 'share' => ['Part', 'pct']],
            'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100] + $t,
            'kpis' => [['Net encaissé', money($t['net'])], ['Reçu', money($t['received'])], ['Remboursé', money($t['refunded'])]],
            'chart' => self::chartBar($rows, 'name', 'net', 'Net encaissé', 8, false)];
    }

    private static function rOutstanding(array $f): array
    {
        $w = ["i.status IN ('validated','unpaid','partial','overdue')", 'i.balance_due > 0.004'];
        $p = [];
        if ($f['customer']) {
            $w[] = 'i.customer_id = :customer';
            $p['customer'] = $f['customer'];
        }
        if (in_array($f['status'], ['validated', 'unpaid', 'partial', 'overdue'], true)) {
            $w[] = 'i.status = :st';
            $p['st'] = $f['status'];
        }
        $rows = self::db()->fetchAll("SELECT i.number, i.issue_date, i.due_date, i.status, i.total, i.paid_amount, i.credited_amount, i.balance_due,
                COALESCE(NULLIF(c.company_name, ''), c.full_name) AS customer, c.phone, GREATEST(0, DATEDIFF(CURDATE(), i.due_date)) AS late
            FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE " . implode(' AND ', $w) . ' ORDER BY i.due_date, i.id', $p);
        $rows = self::cast($rows, ['total', 'paid_amount', 'credited_amount', 'balance_due', 'late']);
        foreach ($rows as &$r) {
            $r['status_fr'] = ['validated' => 'Validée', 'unpaid' => 'Non payée', 'partial' => 'Partielle', 'overdue' => 'En retard'][$r['status']] ?? $r['status'];
        }
        unset($r);
        $t = self::sum($rows, ['total', 'paid_amount', 'credited_amount', 'balance_due']);
        $late = array_filter($rows, static fn($r) => $r['late'] > 0);
        return ['columns' => ['number' => ['Facture', 'text'], 'customer' => ['Client', 'text'], 'issue_date' => ['Date', 'date'], 'due_date' => ['Échéance', 'date'],
                'late' => ['Jours de retard', 'int'], 'status_fr' => ['Statut', 'text'], 'total' => ['Total TTC', 'money'], 'paid_amount' => ['Payé', 'money'],
                'credited_amount' => ['Avoirs', 'money'], 'balance_due' => ['Reste dû', 'money']],
            'rows' => $rows, 'totals' => ['number' => 'Total (' . count($rows) . ')'] + $t,
            'kpis' => [['Reste dû', money($t['balance_due'])], ['Factures ouvertes', (string) count($rows)], ['Dont en retard', money(array_sum(array_column($late, 'balance_due')))]],
            'note' => 'Toutes dates : liste des factures non soldées à ce jour (la période ne s\'applique pas). Voir aussi la balance âgée des créances clients.', 'orientation' => 'landscape'];
    }

    /* ------------------------------------------------------------------
       Finances
       ------------------------------------------------------------------ */

    private static function rPnl(array $f): array
    {
        $y = $f['year'];
        $db = self::db();
        $rev = array_fill(1, 12, 0.0);
        $cost = array_fill(1, 12, 0.0);
        foreach ($db->fetchAll('SELECT MONTH(doc_date) AS m, SUM(revenue_ht) AS ht, SUM(cost) AS cost FROM ' . Analytics::revenueSql() . ' r WHERE YEAR(doc_date) = ? GROUP BY m', [$y]) as $r) {
            $rev[(int) $r['m']] = (float) $r['ht'];
            $cost[(int) $r['m']] = (float) $r['cost'];
        }
        $expRows = $db->fetchAll('SELECT c.id, c.name, MONTH(e.expense_date) AS m, SUM(e.amount - e.tax_amount) AS ht FROM expenses e JOIN expense_categories c ON c.id = e.category_id
            WHERE e.deleted_at IS NULL AND YEAR(e.expense_date) = ? GROUP BY c.id, m ORDER BY c.name', [$y]);
        $cats = [];
        foreach ($expRows as $r) {
            $cats[$r['id']] ??= ['name' => $r['name'], 'm' => array_fill(1, 12, 0.0)];
            $cats[$r['id']]['m'][(int) $r['m']] = (float) $r['ht'];
        }
        $line = static function (string $label, array $m, string $style = '') {
            $row = ['label' => $label, 'style' => $style];
            foreach ($m as $i => $v) {
                $row['m' . $i] = round($v, 2);
            }
            $row['total'] = round(array_sum($m), 2);
            return $row;
        };
        $gross = array_map(static fn($a, $b) => $a - $b, $rev, $cost);
        $gross = array_combine(range(1, 12), $gross);
        $expTotal = array_fill(1, 12, 0.0);
        foreach ($cats as $c) {
            foreach ($c['m'] as $i => $v) {
                $expTotal[$i] += $v;
            }
        }
        $net = [];
        foreach (range(1, 12) as $i) {
            $net[$i] = $gross[$i] - $expTotal[$i];
        }
        $rows = [$line('Chiffre d\'affaires HT', $rev, 'fw-bold'), $line('Coût des ventes (matières et achats revendus)', array_map(static fn($v) => -$v, $cost)),
            $line('Marge brute', $gross, 'fw-bold table-light')];
        foreach ($cats as $c) {
            $rows[] = $line('   ' . $c['name'], array_map(static fn($v) => -$v, $c['m']), 'small');
        }
        $rows[] = $line('Total dépenses HT', array_map(static fn($v) => -$v, $expTotal), 'fw-semibold');
        $rows[] = $line('Résultat net estimé', $net, 'fw-bold table-light');
        $rate = [];
        foreach (range(1, 12) as $i) {
            $rate[$i] = self::pct($net[$i], $rev[$i]);
        }
        $rr = ['label' => 'Marge nette (% du CA)', 'style' => 'small text-body-secondary'];
        foreach ($rate as $i => $v) {
            $rr['m' . $i] = $v;
        }
        $rr['total'] = self::pct(array_sum($net), array_sum($rev));
        $rr['_pct'] = true;
        $rows[] = $rr;
        $cols = ['label' => ['Poste', 'text']];
        foreach (self::MONTHS as $i => $m) {
            $cols['m' . ($i + 1)] = [$m, 'money0'];
        }
        $cols['total'] = [(string) $y, 'money0'];
        $prev = Analytics::profitBetween(($y - 1) . '-01-01', ($y - 1) . '-12-31');
        return ['columns' => $cols, 'rows' => $rows, 'orientation' => 'landscape',
            'kpis' => [['CA HT ' . $y, money(array_sum($rev))], ['Marge brute', money(array_sum($gross)) . ' (' . number_fr(self::pct(array_sum($gross), array_sum($rev)), 1) . ' %)'],
                ['Dépenses HT', money(array_sum($expTotal))], ['Résultat net estimé', money(array_sum($net))], ['Résultat ' . ($y - 1), money($prev)]],
            'chart' => ['type' => 'bar', 'labels' => self::MONTHS, 'datasets' => [
                ['label' => 'CA HT', 'color' => 'series-1', 'data' => array_values(array_map(static fn($v) => round($v, 2), $rev))],
                ['label' => 'Dépenses HT', 'color' => 'series-2', 'data' => array_values(array_map(static fn($v) => round($v, 2), $expTotal))],
                ['label' => 'Résultat net', 'color' => 'series-3', 'kind' => 'line', 'data' => array_values(array_map(static fn($v) => round($v, 2), $net))]]],
            'note' => 'Estimation de gestion, hors amortissements et impôts. Le coût des ventes provient du coût unitaire enregistré sur chaque ligne vendue (coût moyen pondéré) : les achats de matières ne sont donc pas déduits une seconde fois.'];
    }

    private static function rMargins(array $f): array
    {
        $dim = $f['dimension'];
        [$select, $group, $label] = match ($dim) {
            'category' => ["COALESCE(c.name, 'Sans catégorie') AS name", 'c.id', 'Catégorie'],
            'customer' => ["COALESCE(NULLIF(cu.company_name, ''), cu.full_name, 'Client comptoir') AS name", 'l.customer_id', 'Client'],
            default => ['COALESCE(pr.name, MAX(l.description)) AS name', 'COALESCE(l.product_id, l.description)', 'Produit / service'],
        };
        $rows = self::cast(self::soldLines($f, $select, $group, 'margin DESC'), ['qty', 'ht', 'cost', 'margin']);
        foreach ($rows as &$r) {
            $r['rate'] = self::pct($r['margin'], $r['ht']);
            $r['markup'] = self::pct($r['margin'], $r['cost']);
        }
        unset($r);
        $t = self::sum($rows, ['qty', 'ht', 'cost', 'margin']);
        $noCost = array_filter($rows, static fn($r) => $r['cost'] <= 0 && $r['ht'] > 0);
        return ['columns' => ['name' => [$label, 'text'], 'qty' => ['Quantité', 'qty'], 'ht' => ['CA HT', 'money'], 'cost' => ['Coût des ventes', 'money'],
                'margin' => ['Marge brute', 'money'], 'rate' => ['Taux de marge', 'pct'], 'markup' => ['Taux de marque', 'pct']],
            'rows' => $rows, 'totals' => ['name' => 'Total', 'rate' => self::pct($t['margin'], $t['ht']), 'markup' => self::pct($t['margin'], $t['cost'])] + $t,
            'kpis' => [['Marge brute', money($t['margin'])], ['Taux de marge moyen', number_fr(self::pct($t['margin'], $t['ht']), 1) . ' %'], ['Lignes sans coût renseigné', (string) count($noCost)]],
            'chart' => self::chartBar($rows, 'name', 'margin', 'Marge brute'),
            'note' => $noCost ? count($noCost) . ' ligne(s) sans coût : renseignez le coût d\'achat ou de revient des produits concernés pour une marge fiable.' : null];
    }

    private static function rExpenses(array $f): array
    {
        $w = ['e.deleted_at IS NULL', 'e.expense_date BETWEEN :from AND :to'];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if ($f['category']) {
            $w[] = 'e.category_id = :category';
            $p['category'] = $f['category'];
        }
        if ($f['method']) {
            $w[] = 'e.payment_method_id = :method';
            $p['method'] = $f['method'];
        }
        $rows = self::cast(self::db()->fetchAll('SELECT c.name, c.color, COUNT(*) AS n, SUM(e.amount - e.tax_amount) AS ht, SUM(e.tax_amount) AS tax, SUM(e.amount) AS ttc
            FROM expenses e JOIN expense_categories c ON c.id = e.category_id WHERE ' . implode(' AND ', $w) . ' GROUP BY c.id ORDER BY ht DESC', $p), ['n', 'ht', 'tax', 'ttc']);
        $t = self::sum($rows, ['n', 'ht', 'tax', 'ttc']);
        [$revenue] = Analytics::revenueBetween($f['from'], $f['to']);
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['ht'], $t['ht']);
            $r['of_rev'] = self::pct($r['ht'], $revenue);
        }
        unset($r);
        $chart = self::chartBar($rows, 'name', 'ht', 'Dépenses HT');
        return ['columns' => ['name' => ['Catégorie', 'text'], 'n' => ['Nombre', 'int'], 'ht' => ['Montant HT', 'money'], 'tax' => ['TVA récupérable', 'money'],
                'ttc' => ['Montant TTC', 'money'], 'share' => ['Part', 'pct'], 'of_rev' => ['% du CA HT', 'pct']],
            'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100, 'of_rev' => self::pct($t['ht'], $revenue)] + $t,
            'kpis' => [['Dépenses HT', money($t['ht'])], ['TVA récupérable', money($t['tax'])], ['Poids sur le CA HT', number_fr(self::pct($t['ht'], $revenue), 1) . ' %']],
            'chart' => $chart];
    }

    private static function rTax(array $f): array
    {
        $y = $f['year'];
        $db = self::db();
        $m = static fn() => array_fill(1, 12, 0.0);
        $sales = $m();
        $credits = $m();
        $purch = $m();
        $exp = $m();
        $base = $m();
        foreach ($db->fetchAll('SELECT MONTH(doc_date) AS m, SUM(CASE WHEN source <> \'credit_note\' THEN tax ELSE 0 END) AS t, SUM(CASE WHEN source = \'credit_note\' THEN -tax ELSE 0 END) AS c,
                SUM(revenue_ht) AS ht FROM ' . Analytics::revenueSql() . ' r WHERE YEAR(doc_date) = ? GROUP BY m', [$y]) as $r) {
            $sales[(int) $r['m']] = (float) $r['t'];
            $credits[(int) $r['m']] = (float) $r['c'];
            $base[(int) $r['m']] = (float) $r['ht'];
        }
        foreach ($db->fetchAll("SELECT MONTH(invoice_date) AS m, SUM(tax_total) AS t FROM purchase_invoices WHERE status <> 'cancelled' AND YEAR(invoice_date) = ? GROUP BY m", [$y]) as $r) {
            $purch[(int) $r['m']] = (float) $r['t'];
        }
        foreach ($db->fetchAll('SELECT MONTH(expense_date) AS m, SUM(tax_amount) AS t FROM expenses WHERE deleted_at IS NULL AND YEAR(expense_date) = ? GROUP BY m', [$y]) as $r) {
            $exp[(int) $r['m']] = (float) $r['t'];
        }
        $rows = [];
        foreach (range(1, 12) as $i) {
            $collected = $sales[$i] - $credits[$i];
            $deductible = $purch[$i] + $exp[$i];
            $rows[] = ['label' => self::MONTHS[$i - 1] . ' ' . $y, 'base' => round($base[$i], 2), 'sales' => round($sales[$i], 2), 'credits' => round($credits[$i], 2),
                'collected' => round($collected, 2), 'purchases' => round($purch[$i], 2), 'expenses' => round($exp[$i], 2), 'deductible' => round($deductible, 2),
                'due' => round($collected - $deductible, 2)];
        }
        $t = self::sum($rows, ['base', 'sales', 'credits', 'collected', 'purchases', 'expenses', 'deductible', 'due']);
        $quarters = [];
        foreach (array_chunk($rows, 3) as $qi => $q) {
            $quarters[] = ['T' . ($qi + 1), money(array_sum(array_column($q, 'due')))];
        }
        return ['columns' => ['label' => ['Mois', 'text'], 'base' => ['Base HT des ventes', 'money'], 'sales' => ['TVA sur ventes', 'money'], 'credits' => ['TVA sur avoirs', 'money'],
                'collected' => ['TVA collectée', 'money'], 'purchases' => ['TVA sur achats', 'money'], 'expenses' => ['TVA sur dépenses', 'money'],
                'deductible' => ['TVA déductible', 'money'], 'due' => ['TVA due (crédit si négatif)', 'money']],
            'rows' => $rows, 'totals' => ['label' => 'Total ' . $y] + $t, 'orientation' => 'landscape',
            'kpis' => array_merge([['TVA collectée', money($t['collected'])], ['TVA déductible', money($t['deductible'])], ['Solde ' . $y, money($t['due'])]], $quarters),
            'chart' => ['type' => 'bar', 'labels' => self::MONTHS, 'datasets' => [
                ['label' => 'TVA collectée', 'color' => 'series-1', 'data' => array_column($rows, 'collected')],
                ['label' => 'TVA déductible', 'color' => 'series-2', 'data' => array_column($rows, 'deductible')],
                ['label' => 'TVA due', 'color' => 'series-3', 'kind' => 'line', 'data' => array_column($rows, 'due')]]],
            'note' => 'Aide à la déclaration (régime des débits : TVA exigible à la facturation). Vérifiez avec votre comptable avant dépôt ; la TVA déductible ne compte que les factures fournisseurs et dépenses saisies avec leur TVA.'];
    }

    private static function rCash(array $f): array
    {
        $w = ['DATE(cs.opened_at) BETWEEN :from AND :to'];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if ($f['operator']) {
            $w[] = 'cs.opened_by = :operator';
            $p['operator'] = $f['operator'];
        }
        $rows = self::db()->fetchAll("SELECT cs.id, cs.number, cs.status, cs.opened_at, cs.closed_at, cs.opening_balance, cs.expected_balance, cs.counted_balance, cs.difference,
                uo.full_name AS opened_by_name,
                (SELECT COALESCE(SUM(amount), 0) FROM cash_movements WHERE cash_session_id = cs.id AND amount > 0 AND type <> 'adjustment') AS cash_in,
                (SELECT COALESCE(SUM(-amount), 0) FROM cash_movements WHERE cash_session_id = cs.id AND amount < 0) AS cash_out,
                (SELECT COALESCE(SUM(-amount), 0) FROM cash_movements WHERE cash_session_id = cs.id AND type IN ('expense','supplier_payment')) AS spent
            FROM cash_sessions cs LEFT JOIN users uo ON uo.id = cs.opened_by WHERE " . implode(' AND ', $w) . ' ORDER BY cs.opened_at DESC', $p);
        $rows = self::cast($rows, ['opening_balance', 'expected_balance', 'counted_balance', 'difference', 'cash_in', 'cash_out', 'spent']);
        foreach ($rows as &$r) {
            $r['status_fr'] = $r['status'] === 'open' ? 'Ouverte' : 'Clôturée';
        }
        unset($r);
        $t = self::sum($rows, ['cash_in', 'cash_out', 'spent', 'difference']);
        $gaps = array_filter($rows, static fn($r) => abs($r['difference']) > 0.004 && $r['status'] !== 'open');
        return ['columns' => ['number' => ['Session', 'text'], 'opened_by_name' => ['Ouverte par', 'text'], 'opened_at' => ['Ouverture', 'datetime'], 'closed_at' => ['Clôture', 'datetime'],
                'status_fr' => ['Statut', 'text'], 'opening_balance' => ['Fond initial', 'money'], 'cash_in' => ['Entrées', 'money'], 'cash_out' => ['Sorties', 'money'],
                'spent' => ['dont dépenses / fournisseurs', 'money'], 'expected_balance' => ['Solde théorique', 'money'], 'counted_balance' => ['Compté', 'money'], 'difference' => ['Écart', 'money']],
            'rows' => $rows, 'totals' => ['number' => 'Total (' . count($rows) . ')'] + $t, 'orientation' => 'landscape',
            'kpis' => [['Entrées espèces', money($t['cash_in'])], ['Sorties espèces', money($t['cash_out'])], ['Écarts cumulés', money($t['difference'])], ['Sessions avec écart', (string) count($gaps)]]];
    }

    /* ------------------------------------------------------------------
       Achats, stock, production
       ------------------------------------------------------------------ */

    private static function rPurchases(array $f): array
    {
        $p = ['from' => $f['from'], 'to' => $f['to']];
        $sup = '';
        if ($f['supplier']) {
            $sup = ' AND pi.supplier_id = :supplier';
            $p['supplier'] = $f['supplier'];
        }
        if ($f['dimension_purchase'] === 'material') {
            $rows = self::cast(self::db()->fetchAll("SELECT COALESCE(m.name, pr.name, it.description) AS name, COALESCE(um.symbol, up.symbol, '') AS unit, COUNT(DISTINCT pi.supplier_id) AS suppliers,
                    SUM(it.quantity) AS qty, SUM(it.line_total) AS ht, MIN(it.unit_cost) AS min_cost, MAX(it.unit_cost) AS max_cost, SUM(it.line_total) / NULLIF(SUM(it.quantity), 0) AS avg_cost
                FROM purchase_invoice_items it JOIN purchase_invoices pi ON pi.id = it.purchase_invoice_id
                LEFT JOIN materials m ON m.id = it.material_id LEFT JOIN units um ON um.id = m.unit_id LEFT JOIN products pr ON pr.id = it.product_id LEFT JOIN units up ON up.id = pr.unit_id
                WHERE pi.status <> 'cancelled' AND pi.invoice_date BETWEEN :from AND :to{$sup}
                GROUP BY COALESCE(CONCAT('m', it.material_id), CONCAT('p', it.product_id), it.description) ORDER BY ht DESC", $p), ['suppliers', 'qty', 'ht', 'min_cost', 'max_cost', 'avg_cost']);
            $t = self::sum($rows, ['ht']);
            foreach ($rows as &$r) {
                $r['share'] = self::pct($r['ht'], $t['ht']);
                $r['spread'] = $r['min_cost'] > 0 ? self::pct($r['max_cost'] - $r['min_cost'], $r['min_cost']) : 0;
            }
            unset($r);
            return ['columns' => ['name' => ['Article', 'text'], 'unit' => ['Unité', 'text'], 'qty' => ['Quantité', 'qty'], 'ht' => ['Achats HT', 'money'], 'avg_cost' => ['Coût moyen', 'money'],
                    'min_cost' => ['Prix min.', 'money'], 'max_cost' => ['Prix max.', 'money'], 'spread' => ['Écart de prix', 'pct'], 'suppliers' => ['Fournisseurs', 'int'], 'share' => ['Part', 'pct']],
                'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100] + $t, 'chart' => self::chartBar($rows, 'name', 'ht', 'Achats HT'), 'orientation' => 'landscape'];
        }
        $rows = self::cast(self::db()->fetchAll("SELECT s.id, COALESCE(NULLIF(s.company, ''), s.name) AS name, COUNT(*) AS n, SUM(pi.subtotal) AS ht, SUM(pi.tax_total) AS tax, SUM(pi.total) AS ttc,
                SUM(pi.paid_amount) AS paid, SUM(pi.returned_amount) AS returned
            FROM purchase_invoices pi JOIN suppliers s ON s.id = pi.supplier_id WHERE pi.status <> 'cancelled' AND pi.invoice_date BETWEEN :from AND :to{$sup}
            GROUP BY s.id ORDER BY ht DESC", $p), ['n', 'ht', 'tax', 'ttc', 'paid', 'returned']);
        $t = self::sum($rows, ['n', 'ht', 'tax', 'ttc', 'paid', 'returned']);
        $balances = [];
        foreach (DebtService::suppliers()['rows'] as $b) {
            $balances[$b['id']] = $b['balance'];
        }
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['ht'], $t['ht']);
            $r['due'] = $balances[$r['id']] ?? 0;
        }
        unset($r);
        $expenses = (float) self::db()->fetchColumn('SELECT COALESCE(SUM(amount - tax_amount), 0) FROM expenses WHERE deleted_at IS NULL AND supplier_id IS NOT NULL AND expense_date BETWEEN ? AND ?', [$f['from'], $f['to']]);
        return ['columns' => ['name' => ['Fournisseur', 'text'], 'n' => ['Factures', 'int'], 'ht' => ['Achats HT', 'money'], 'tax' => ['TVA', 'money'], 'ttc' => ['Achats TTC', 'money'],
                'paid' => ['Payé', 'money'], 'returned' => ['Retours', 'money'], 'share' => ['Part', 'pct'], 'due' => ['Dette actuelle', 'money']],
            'rows' => $rows, 'totals' => ['name' => 'Total', 'share' => 100, 'due' => array_sum(array_column($rows, 'due'))] + $t,
            'kpis' => [['Achats HT facturés', money($t['ht'])], ['Fournisseurs', (string) count($rows)], ['Dépenses HT rattachées à un fournisseur', money($expenses)]],
            'chart' => self::chartBar($rows, 'name', 'ht', 'Achats HT'), 'orientation' => 'landscape'];
    }

    private static function rStock(array $f): array
    {
        $rows = [];
        if ($f['stock_kind'] !== 'product') {
            $rows = array_merge($rows, self::db()->fetchAll("SELECT 'Matière' AS kind, m.code, m.name, u.symbol AS unit, m.stock_quantity AS qty, m.min_stock, m.unit_cost AS cost,
                    m.stock_quantity * m.unit_cost AS value FROM materials m JOIN units u ON u.id = m.unit_id WHERE m.deleted_at IS NULL AND m.is_active = 1 ORDER BY value DESC"));
        }
        if ($f['stock_kind'] !== 'material') {
            $p = [];
            $cat = '';
            if ($f['category']) {
                $cat = ' AND p.category_id = :category';
                $p['category'] = $f['category'];
            }
            $rows = array_merge($rows, self::db()->fetchAll("SELECT 'Produit' AS kind, p.code, p.name, u.symbol AS unit, p.stock_quantity AS qty, p.min_stock,
                    IF(p.purchase_price > 0, p.purchase_price, p.estimated_cost) AS cost, p.stock_quantity * IF(p.purchase_price > 0, p.purchase_price, p.estimated_cost) AS value
                FROM products p JOIN units u ON u.id = p.unit_id WHERE p.deleted_at IS NULL AND p.is_active = 1 AND p.track_stock = 1{$cat} ORDER BY value DESC", $p));
        }
        $rows = self::cast($rows, ['qty', 'min_stock', 'cost', 'value']);
        usort($rows, static fn($a, $b) => $b['value'] <=> $a['value']);
        foreach ($rows as &$r) {
            $r['alert'] = $r['qty'] <= 0 ? 'Rupture' : ($r['qty'] < $r['min_stock'] ? 'Sous le minimum' : '');
        }
        unset($r);
        $t = self::sum($rows, ['value']);
        $low = array_filter($rows, static fn($r) => $r['alert'] !== '');
        return ['columns' => ['kind' => ['Type', 'text'], 'code' => ['Code', 'text'], 'name' => ['Article', 'text'], 'qty' => ['Stock', 'qty'], 'unit' => ['Unité', 'text'],
                'min_stock' => ['Minimum', 'qty'], 'cost' => ['Coût moyen', 'money'], 'value' => ['Valeur', 'money'], 'alert' => ['Alerte', 'text']],
            'rows' => $rows, 'totals' => ['kind' => 'Total (' . count($rows) . ')'] + $t,
            'kpis' => [['Valeur du stock', money($t['value'])], ['Articles suivis', (string) count($rows)], ['Alertes (rupture / minimum)', (string) count($low)]],
            'note' => 'Situation actuelle (la période ne s\'applique pas), valorisée au coût moyen pondéré.', 'orientation' => 'landscape'];
    }

    private static function rProduction(array $f): array
    {
        $w = ["po.deleted_at IS NULL", "po.status = 'completed'", 'DATE(po.completed_at) BETWEEN :from AND :to'];
        $p = ['from' => $f['from'], 'to' => $f['to']];
        if ($f['machine']) {
            $w[] = 'po.machine_id = :machine';
            $p['machine'] = $f['machine'];
        }
        if ($f['operator']) {
            $w[] = 'po.assigned_to = :operator';
            $p['operator'] = $f['operator'];
        }
        $rows = self::db()->fetchAll("SELECT po.number, po.title, COALESCE(NULLIF(c.company_name, ''), c.full_name, '—') AS customer, m.name AS machine, u.full_name AS operator,
                po.deadline, po.completed_at, po.actual_cost, po.estimated_minutes,
                (SELECT COALESCE(SUM(hours), 0) FROM machine_usage WHERE production_order_id = po.id) AS hours,
                IF(po.deadline IS NOT NULL AND po.completed_at > po.deadline, 1, 0) AS late
            FROM production_orders po LEFT JOIN customers c ON c.id = po.customer_id LEFT JOIN machines m ON m.id = po.machine_id LEFT JOIN users u ON u.id = po.assigned_to
            WHERE " . implode(' AND ', $w) . ' ORDER BY po.completed_at DESC', $p);
        $rows = self::cast($rows, ['actual_cost', 'hours', 'late']);
        foreach ($rows as &$r) {
            $r['late_fr'] = $r['late'] ? 'En retard' : 'À temps';
        }
        unset($r);
        $t = self::sum($rows, ['actual_cost', 'hours', 'late']);
        $open = (int) self::db()->fetchColumn("SELECT COUNT(*) FROM production_orders WHERE deleted_at IS NULL AND status NOT IN ('completed','cancelled')");
        return ['columns' => ['number' => ['Ordre', 'text'], 'title' => ['Travail', 'text'], 'customer' => ['Client', 'text'], 'machine' => ['Machine', 'text'], 'operator' => ['Opérateur', 'text'],
                'deadline' => ['Échéance', 'datetime'], 'completed_at' => ['Terminé le', 'datetime'], 'late_fr' => ['Délai', 'text'], 'hours' => ['Heures machine', 'qty'], 'actual_cost' => ['Coût réel', 'money']],
            'rows' => $rows, 'totals' => ['number' => 'Total (' . count($rows) . ')'] + $t, 'orientation' => 'landscape',
            'kpis' => [['Ordres terminés', (string) count($rows)], ['Respect des délais', number_fr(count($rows) ? (count($rows) - $t['late']) / count($rows) * 100 : 0, 0) . ' %'],
                ['Coût réel total', money($t['actual_cost'])], ['En cours actuellement', (string) $open]]];
    }

    private static function rMachines(array $f): array
    {
        $p = ['f1' => $f['from'], 't1' => $f['to'], 'f2' => $f['from'], 't2' => $f['to'], 'f3' => $f['from'], 't3' => $f['to'], 'f4' => $f['from'], 't4' => $f['to']];
        $mw = '';
        if ($f['machine']) {
            $mw = ' AND m.id = :machine';
            $p['machine'] = $f['machine'];
        }
        $rows = self::cast(self::db()->fetchAll("SELECT m.name, m.code,
                (SELECT COALESCE(SUM(hours), 0) FROM machine_usage WHERE machine_id = m.id AND usage_date BETWEEN :f1 AND :t1) AS hours,
                (SELECT COALESCE(SUM(units_produced), 0) FROM machine_usage WHERE machine_id = m.id AND usage_date BETWEEN :f2 AND :t2) AS units,
                (SELECT COALESCE(SUM(cost), 0) FROM machine_maintenance WHERE machine_id = m.id AND maintenance_date BETWEEN :f3 AND :t3) AS maintenance,
                (SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, started_at, COALESCE(ended_at, NOW()))) / 60, 0) FROM machine_downtimes
                  WHERE machine_id = m.id AND DATE(started_at) BETWEEN :f4 AND :t4) AS downtime
            FROM machines m WHERE m.deleted_at IS NULL{$mw} ORDER BY hours DESC", $p), ['hours', 'units', 'maintenance', 'downtime']);
        foreach ($rows as &$r) {
            $r['availability'] = $r['hours'] + $r['downtime'] > 0 ? self::pct($r['hours'], $r['hours'] + $r['downtime']) : 100;
        }
        unset($r);
        $t = self::sum($rows, ['hours', 'units', 'maintenance', 'downtime']);
        return ['columns' => ['name' => ['Machine', 'text'], 'code' => ['Code', 'text'], 'hours' => ['Heures d\'utilisation', 'qty'], 'units' => ['Unités produites', 'qty'],
                'downtime' => ['Heures de panne', 'qty'], 'availability' => ['Disponibilité', 'pct'], 'maintenance' => ['Coût maintenance', 'money']],
            'rows' => $rows, 'totals' => ['name' => 'Total'] + $t,
            'kpis' => [['Heures machine', number_fr($t['hours'], 1) . ' h'], ['Heures de panne', number_fr($t['downtime'], 1) . ' h'], ['Maintenance', money($t['maintenance'])]],
            'chart' => self::chartBar($rows, 'name', 'hours', 'Heures')];
    }
}
