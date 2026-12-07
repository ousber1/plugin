<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Helpers\Money;

/**
 * v3.2 campaign & advertising report from real data only: visits counted by Attribution, storefront orders with
 * their source (cancelled orders excluded) and the advertising spend entered by the owner.
 * Conversion rate = orders / visits, AOV = revenue / orders, ROAS = revenue / spend, CPA = spend / orders.
 * A figure that cannot be computed (no visit, no spend, no order) is null, never a guess.
 */
final class CampaignReport
{
    public const PERIODS = [7, 30, 90, 365];

    /** @return array{from:string,to:string} */
    public static function range(int $days, ?string $from = null, ?string $to = null): array
    {
        $ok = fn (?string $d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        if ($ok($from) && $ok($to) && $from <= $to) {
            return ['from' => $from, 'to' => $to];
        }
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        return ['from' => date('Y-m-d', strtotime('-' . ($days - 1) . ' days')), 'to' => date('Y-m-d')];
    }

    /** @return array<string,mixed> */
    public static function run(string $from, string $to): array
    {
        $db = Database::instance();
        $visits = $db->fetchAll('SELECT source, medium, campaign, SUM(visits) AS visits FROM campaign_visits
            WHERE visit_date BETWEEN ? AND ? GROUP BY source, medium, campaign', [$from, $to]);
        $orders = $db->fetchAll("SELECT COALESCE(utm_source, '(not set)') AS source, COALESCE(utm_medium, '(not set)') AS medium,
                COALESCE(utm_campaign, '') AS campaign, COUNT(*) AS orders, COALESCE(SUM(grand_total), 0) AS revenue
            FROM orders WHERE source = 'storefront' AND status NOT IN ('cancelled', 'returned') AND DATE(created_at) BETWEEN ? AND ?
            GROUP BY utm_source, utm_medium, utm_campaign", [$from, $to]);
        $spend = $db->fetchAll('SELECT source, campaign, SUM(amount) AS spend FROM ad_spend WHERE spend_date BETWEEN ? AND ? GROUP BY source, campaign', [$from, $to]);

        // ---- by source / medium
        $bySource = [];
        $row = fn () => ['visits' => 0, 'orders' => 0, 'revenue' => '0.00', 'spend' => '0.00'];
        foreach ($visits as $v) {
            $k = $v['source'] . "\x1f" . $v['medium'];
            $bySource[$k] ??= ['source' => $v['source'], 'medium' => $v['medium']] + $row();
            $bySource[$k]['visits'] += (int) $v['visits'];
        }
        foreach ($orders as $o) {
            $k = $o['source'] . "\x1f" . $o['medium'];
            $bySource[$k] ??= ['source' => $o['source'], 'medium' => $o['medium']] + $row();
            $bySource[$k]['orders'] += (int) $o['orders'];
            $bySource[$k]['revenue'] = Money::add($bySource[$k]['revenue'], (string) $o['revenue']);
        }
        // spend is entered per source (and campaign): it goes to the paid row of that source when there is one
        $spendBySource = [];
        foreach ($spend as $s) {
            $spendBySource[$s['source']] = Money::add($spendBySource[$s['source']] ?? '0.00', (string) $s['spend']);
        }
        foreach ($spendBySource as $src => $amount) {
            $target = null;
            foreach ($bySource as $k => $r) {
                if ($r['source'] === $src && in_array(Attribution::channel($r['source'], $r['medium']), ['paid_search', 'paid_social', 'other'], true)) {
                    $target = $k;
                    break;
                }
            }
            if ($target === null) {
                foreach ($bySource as $k => $r) {
                    if ($r['source'] === $src) {
                        $target = $k;
                        break;
                    }
                }
            }
            $target ??= $src . "\x1fcpc";
            $bySource[$target] ??= ['source' => $src, 'medium' => 'cpc'] + $row();
            $bySource[$target]['spend'] = Money::add($bySource[$target]['spend'], $amount);
        }

        // ---- by campaign (named campaigns only)
        $byCampaign = [];
        foreach ($visits as $v) {
            if ($v['campaign'] === '') {
                continue;
            }
            $k = $v['source'] . "\x1f" . $v['campaign'];
            $byCampaign[$k] ??= ['source' => $v['source'], 'medium' => $v['medium'], 'campaign' => $v['campaign']] + $row();
            $byCampaign[$k]['visits'] += (int) $v['visits'];
        }
        foreach ($orders as $o) {
            if ($o['campaign'] === '') {
                continue;
            }
            $k = $o['source'] . "\x1f" . $o['campaign'];
            $byCampaign[$k] ??= ['source' => $o['source'], 'medium' => $o['medium'], 'campaign' => $o['campaign']] + $row();
            $byCampaign[$k]['orders'] += (int) $o['orders'];
            $byCampaign[$k]['revenue'] = Money::add($byCampaign[$k]['revenue'], (string) $o['revenue']);
        }
        foreach ($spend as $s) {
            if ((string) $s['campaign'] === '') {
                continue;
            }
            $k = $s['source'] . "\x1f" . mb_strtolower((string) $s['campaign']);
            $byCampaign[$k] ??= ['source' => $s['source'], 'medium' => 'cpc', 'campaign' => mb_strtolower((string) $s['campaign'])] + $row();
            $byCampaign[$k]['spend'] = Money::add($byCampaign[$k]['spend'], (string) $s['spend']);
        }

        // ---- channels
        $channels = [];
        foreach ($bySource as $r) {
            $c = Attribution::channel($r['source'], $r['medium']);
            $channels[$c] ??= ['channel' => $c] + $row();
            $channels[$c]['visits'] += $r['visits'];
            $channels[$c]['orders'] += $r['orders'];
            $channels[$c]['revenue'] = Money::add($channels[$c]['revenue'], $r['revenue']);
            $channels[$c]['spend'] = Money::add($channels[$c]['spend'], $r['spend']);
        }

        $sort = function (array $rows): array {
            $rows = array_map([self::class, 'metrics'], array_values($rows));
            usort($rows, fn ($a, $b) => [Money::toCents($b['revenue']), $b['orders'], $b['visits']] <=> [Money::toCents($a['revenue']), $a['orders'], $a['visits']]);
            return $rows;
        };
        $total = $row();
        foreach ($bySource as $r) {
            $total['visits'] += $r['visits'];
            $total['orders'] += $r['orders'];
            $total['revenue'] = Money::add($total['revenue'], $r['revenue']);
            $total['spend'] = Money::add($total['spend'], $r['spend']);
        }
        $landing = $db->fetchAll("SELECT landing_page, COUNT(*) AS orders, COALESCE(SUM(grand_total), 0) AS revenue FROM orders
            WHERE source = 'storefront' AND status NOT IN ('cancelled', 'returned') AND landing_page IS NOT NULL AND DATE(created_at) BETWEEN ? AND ?
            GROUP BY landing_page ORDER BY revenue DESC LIMIT 10", [$from, $to]);
        $daily = $db->fetchAll('SELECT visit_date AS d, SUM(visits) AS visits FROM campaign_visits WHERE visit_date BETWEEN ? AND ? GROUP BY visit_date ORDER BY visit_date', [$from, $to]);

        return [
            'from' => $from, 'to' => $to,
            'total' => self::metrics($total),
            'channels' => $sort($channels),
            'sources' => $sort($bySource),
            'campaigns' => $sort($byCampaign),
            'landing' => $landing,
            'daily' => $daily,
            'untracked' => (int) $db->value("SELECT COUNT(*) FROM orders WHERE source = 'storefront' AND status NOT IN ('cancelled', 'returned') AND utm_source IS NULL AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]),
        ];
    }

    /** @param array<string,mixed> $r */
    public static function metrics(array $r): array
    {
        $rev = Money::toCents((string) $r['revenue']);
        $sp = Money::toCents((string) $r['spend']);
        $r['conversion'] = $r['visits'] > 0 ? round($r['orders'] * 100 / $r['visits'], 2) : null;
        $r['aov'] = $r['orders'] > 0 ? Money::fromCents(intdiv($rev, $r['orders'])) : null;
        $r['roas'] = $sp > 0 ? round($rev / $sp, 2) : null;
        $r['cpa'] = $sp > 0 && $r['orders'] > 0 ? Money::fromCents(intdiv($sp, $r['orders'])) : null;
        $r['profit'] = $sp > 0 ? Money::fromCents($rev - $sp) : null;
        return $r;
    }

    /** Tagged link for an ad or a post (utm_* added to a page of this site). */
    public static function buildUrl(string $url, string $source, string $medium, string $campaign, string $content = '', string $term = ''): ?string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $slug = fn (string $v) => trim(preg_replace('/[^a-z0-9_\-.]+/', '_', mb_strtolower(trim($v))) ?? '', '_');
        $q = array_filter(['utm_source' => $slug($source), 'utm_medium' => $slug($medium), 'utm_campaign' => $slug($campaign),
            'utm_content' => $slug($content), 'utm_term' => $slug($term)], fn ($v) => $v !== '');
        if (!isset($q['utm_source'])) {
            return null;
        }
        [$base, $frag] = array_pad(explode('#', $url, 2), 2, null);
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($q) . ($frag !== null ? '#' . $frag : '');
    }
}
