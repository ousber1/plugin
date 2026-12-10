<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\Analytics;

/**
 * Analyses avancées (Phase 8) : comparaison annuelle N / N-1, panier moyen,
 * fidélité clients, carte de chaleur des ventes, produits en progression / recul,
 * répartition caisse / factures. Même définition du CA que les rapports (Analytics).
 */
final class AnalyticsController extends Controller
{
    private const MONTHS = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
    private const DAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    public function index(): void
    {
        $thisYear = (int) date('Y');
        $year = Request::int('year') ?: $thisYear;
        if ($year < 2000 || $year > $thisYear + 1) {
            $year = $thisYear;
        }
        $prev = $year - 1;
        // Période comparable : année en cours → jusqu'à aujourd'hui (même jour N-1)
        $endMd = $year === $thisYear ? date('m-d') : '12-31';
        $from = "{$year}-01-01";
        $to = "{$year}-{$endMd}";
        $fromPrev = "{$prev}-01-01";
        $toPrev = $endMd === '02-29' ? "{$prev}-02-28" : "{$prev}-{$endMd}";

        $rev = Analytics::revenueSql();

        // ---- Indicateurs clés N vs N-1
        $kpi = function (string $a, string $b) use ($rev): array {
            $r = $this->db->fetch(
                "SELECT COALESCE(SUM(revenue_ht),0) AS revenue, COALESCE(SUM(cost),0) AS cost,
                        COUNT(DISTINCT CASE WHEN source <> 'credit_note' THEN CONCAT(source, doc_id) END) AS docs,
                        COUNT(DISTINCT CASE WHEN source <> 'credit_note' THEN customer_id END) AS customers
                   FROM {$rev} r WHERE r.doc_date BETWEEN ? AND ?",
                [$a, $b]
            );
            $revenue = (float) $r['revenue'];
            $docs = (int) $r['docs'];
            return [
                'revenue'   => $revenue,
                'margin'    => $revenue - (float) $r['cost'],
                'marginPct' => $revenue > 0 ? ($revenue - (float) $r['cost']) / $revenue * 100 : 0.0,
                'docs'      => $docs,
                'basket'    => $docs > 0 ? $revenue / $docs : 0.0,
                'customers' => (int) $r['customers'],
                'expenses'  => Analytics::expensesBetween($a, $b),
            ];
        };
        $cur = $kpi($from, $to);
        $old = $kpi($fromPrev, $toPrev);

        // ---- CA mensuel N vs N-1
        $monthly = static fn (array $rows): array => array_replace(array_fill(1, 12, 0.0), array_map('floatval', array_column($rows, 'v', 'm')));
        $mSql = "SELECT MONTH(doc_date) AS m, SUM(revenue_ht) AS v FROM {$rev} r WHERE YEAR(r.doc_date) = ? GROUP BY MONTH(doc_date)";
        $mCur = $monthly($this->db->fetchAll($mSql, [$year]));
        $mPrev = $monthly($this->db->fetchAll($mSql, [$prev]));
        $chartYoy = [
            'type' => 'bar', 'labels' => self::MONTHS,
            'datasets' => [
                ['label' => (string) $year, 'data' => array_map(static fn ($v) => round($v, 2), array_values($mCur)), 'color' => 'series-1'],
                ['label' => (string) $prev, 'data' => array_map(static fn ($v) => round($v, 2), array_values($mPrev)), 'color' => 'series-2', 'kind' => 'line'],
            ],
        ];

        // ---- Canaux : caisse / factures / avoirs par mois
        $ch = $this->db->fetchAll(
            "SELECT MONTH(doc_date) AS m, source, SUM(revenue_ht) AS v FROM {$rev} r WHERE YEAR(r.doc_date) = ? GROUP BY MONTH(doc_date), source",
            [$year]
        );
        $bySource = ['sale' => array_fill(1, 12, 0.0), 'invoice' => array_fill(1, 12, 0.0), 'credit_note' => array_fill(1, 12, 0.0)];
        foreach ($ch as $r) {
            $bySource[$r['source']][(int) $r['m']] = round((float) $r['v'], 2);
        }
        $channelTotals = array_map('array_sum', $bySource);
        $chartChannels = [
            'type' => 'bar', 'labels' => self::MONTHS, 'stacked' => true,
            'datasets' => [
                ['label' => 'Point de vente', 'data' => array_values($bySource['sale']), 'color' => 'series-1'],
                ['label' => 'Factures', 'data' => array_values($bySource['invoice']), 'color' => 'series-3'],
                ['label' => 'Avoirs', 'data' => array_values($bySource['credit_note']), 'color' => 'series-5'],
            ],
        ];

        // ---- Clients nouveaux / fidèles par mois (premier achat de chaque client)
        $cust = $this->db->fetchAll(
            "SELECT MONTH(d.doc_date) AS m,
                    COUNT(DISTINCT CASE WHEN f.first_date >= DATE_FORMAT(d.doc_date, '%Y-%m-01') THEN d.customer_id END) AS new_c,
                    COUNT(DISTINCT CASE WHEN f.first_date <  DATE_FORMAT(d.doc_date, '%Y-%m-01') THEN d.customer_id END) AS old_c
               FROM {$rev} d
               JOIN (SELECT customer_id, MIN(doc_date) AS first_date FROM {$rev} x
                      WHERE x.customer_id IS NOT NULL AND x.source <> 'credit_note' GROUP BY customer_id) f ON f.customer_id = d.customer_id
              WHERE YEAR(d.doc_date) = ? AND d.source <> 'credit_note'
              GROUP BY MONTH(d.doc_date)",
            [$year]
        );
        $newC = array_fill(1, 12, 0);
        $oldC = array_fill(1, 12, 0);
        foreach ($cust as $r) {
            $newC[(int) $r['m']] = (int) $r['new_c'];
            $oldC[(int) $r['m']] = (int) $r['old_c'];
        }
        $chartCustomers = [
            'type' => 'bar', 'labels' => self::MONTHS, 'stacked' => true, 'integer' => true,
            'datasets' => [
                ['label' => 'Nouveaux clients', 'data' => array_values($newC), 'color' => 'series-4'],
                ['label' => 'Clients fidèles', 'data' => array_values($oldC), 'color' => 'series-1'],
            ],
        ];
        $newCustomersYear = (int) $this->db->fetchColumn(
            "SELECT COUNT(*) FROM (SELECT customer_id, MIN(doc_date) AS f FROM {$rev} x
               WHERE x.customer_id IS NOT NULL AND x.source <> 'credit_note' GROUP BY customer_id) t WHERE t.f BETWEEN ? AND ?",
            [$from, $to]
        );

        // ---- Carte de chaleur : tickets de caisse par jour × heure (période choisie)
        $heatRows = $this->db->fetchAll(
            "SELECT WEEKDAY(sale_date) + 1 AS d, HOUR(sale_date) AS h, COUNT(*) AS n, SUM(total) AS v
               FROM sales WHERE status IN ('completed','partially_refunded','refunded') AND sale_date BETWEEN ? AND ?
              GROUP BY WEEKDAY(sale_date), HOUR(sale_date)",
            [$from . ' 00:00:00', $to . ' 23:59:59']
        );
        $heat = [];
        $heatMax = 0;
        $hMin = 24;
        $hMax = -1;
        foreach ($heatRows as $r) {
            $heat[(int) $r['d']][(int) $r['h']] = ['n' => (int) $r['n'], 'v' => (float) $r['v']];
            $heatMax = max($heatMax, (int) $r['n']);
            $hMin = min($hMin, (int) $r['h']);
            $hMax = max($hMax, (int) $r['h']);
        }
        // Plage horaire affichée : heures d'activité, au minimum 8 h – 20 h
        $hours = $heatRows ? range(min(8, $hMin), max(20, $hMax)) : range(8, 20);

        // ---- Produits : 90 derniers jours vs 90 jours précédents
        $end = $year === $thisYear ? date('Y-m-d') : "{$year}-12-31";
        $mid = date('Y-m-d', strtotime($end . ' -90 days'));
        $start = date('Y-m-d', strtotime($end . ' -180 days'));
        $prodRows = $this->db->fetchAll(
            'SELECT l.product_id, COALESCE(p.name, MAX(l.description)) AS name,
                    SUM(CASE WHEN l.doc_date > ? THEN l.revenue_ht ELSE 0 END) AS recent,
                    SUM(CASE WHEN l.doc_date <= ? THEN l.revenue_ht ELSE 0 END) AS before_v
               FROM ' . Analytics::soldLinesSql() . ' l
               LEFT JOIN products p ON p.id = l.product_id
              WHERE l.doc_date > ? AND l.doc_date <= ? AND l.product_id IS NOT NULL
              GROUP BY l.product_id, p.name',
            [$mid, $mid, $start, $end]
        );
        foreach ($prodRows as &$r) {
            $r['recent'] = (float) $r['recent'];
            $r['before_v'] = (float) $r['before_v'];
            $r['delta'] = $r['recent'] - $r['before_v'];
            $r['pct'] = $r['before_v'] > 0 ? $r['delta'] / $r['before_v'] * 100 : null;
        }
        unset($r);
        $up = array_values(array_filter($prodRows, static fn ($r) => $r['delta'] > 0.005));
        usort($up, static fn ($a, $b) => $b['delta'] <=> $a['delta']);
        $down = array_values(array_filter($prodRows, static fn ($r) => $r['delta'] < -0.005));
        usort($down, static fn ($a, $b) => $a['delta'] <=> $b['delta']);

        // ---- Meilleurs clients de l'année
        $topCustomers = $this->db->fetchAll(
            "SELECT c.id, COALESCE(NULLIF(c.company_name, ''), c.full_name) AS name, SUM(r.revenue_ht) AS revenue,
                    COUNT(DISTINCT CASE WHEN r.source <> 'credit_note' THEN CONCAT(r.source, r.doc_id) END) AS docs
               FROM {$rev} r JOIN customers c ON c.id = r.customer_id
              WHERE r.doc_date BETWEEN ? AND ?
              GROUP BY c.id, c.company_name, c.full_name HAVING revenue > 0 ORDER BY revenue DESC LIMIT 8",
            [$from, $to]
        );

        $this->view('analytics/index', [
            'title'          => 'Analyses',
            'year'           => $year,
            'prev'           => $prev,
            'isCurrent'      => $year === $thisYear,
            'periodLabel'    => format_date($from) . ' → ' . format_date($to),
            'cur'            => $cur,
            'old'            => $old,
            'newCustomers'   => $newCustomersYear,
            'chartYoy'       => $chartYoy,
            'chartChannels'  => $chartChannels,
            'channelTotals'  => $channelTotals,
            'chartCustomers' => $chartCustomers,
            'heat'           => $heat,
            'heatMax'        => $heatMax,
            'hours'          => $hours,
            'days'           => self::DAYS,
            'up'             => array_slice($up, 0, 8),
            'down'           => array_slice($down, 0, 8),
            'trendRange'     => [date('Y-m-d', strtotime($mid . ' +1 day')), $end, date('Y-m-d', strtotime($start . ' +1 day')), $mid],
            'topCustomers'   => $topCustomers,
            'scripts'        => ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', asset('js/finance.js')],
        ]);
    }
}
