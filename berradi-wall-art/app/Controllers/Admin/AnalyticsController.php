<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Core\ValidationException;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Marketing\CampaignReport;
use App\Services\Seo\SeoKeywords;
use App\Services\Seo\SiteSearch;

/**
 * v3.2 "Analyse marketing": campaigns & ads (visits, orders, revenue, spend, ROAS, cost per order), ad spend entry,
 * tagged-link builder, site-search terms and SEO focus keywords. Everything comes from the shop's own data.
 */
final class AnalyticsController extends Controller
{
    public const TABS = ['campaigns', 'spend', 'links', 'search', 'keywords'];

    public function index(): Response
    {
        $tab = in_array($this->request->str('tab'), self::TABS, true) ? $this->request->str('tab') : 'campaigns';
        $days = (int) $this->request->query('days', 30);
        $range = CampaignReport::range($days, $this->request->str('from') ?: null, $this->request->str('to') ?: null);
        $data = ['tab' => $tab, 'days' => in_array($days, CampaignReport::PERIODS, true) ? $days : 30, 'range' => $range, 'custom' => $this->request->str('from') !== ''];
        if ($tab === 'campaigns') {
            $data['report'] = CampaignReport::run($range['from'], $range['to']);
            if ($this->request->str('export') === 'csv') {
                ActivityLogger::log('report.exported', null, null, 'campaigns ' . $range['from'] . ' → ' . $range['to']);
                return new Response($this->csv($data['report']), 200, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="bwa-campaigns-' . $range['from'] . '_' . $range['to'] . '.csv"',
                    'Cache-Control' => 'private, no-store',
                ]);
            }
        } elseif ($tab === 'spend') {
            $data['spend'] = Database::instance()->fetchAll('SELECT * FROM ad_spend ORDER BY spend_date DESC, id DESC LIMIT 200');
            $data['sources'] = array_column(Database::instance()->fetchAll('SELECT DISTINCT source FROM campaign_visits UNION SELECT DISTINCT source FROM ad_spend ORDER BY 1 LIMIT 50'), 'source');
        } elseif ($tab === 'links') {
            $in = fn (string $k) => mb_substr($this->request->str($k), 0, 300);
            $data['link'] = ['url' => $in('url') ?: absolute_url('/'), 'source' => $in('source'), 'medium' => $in('medium'), 'campaign' => $in('campaign'), 'content' => $in('content'), 'term' => $in('term')];
            $data['built'] = $in('source') !== '' ? CampaignReport::buildUrl($data['link']['url'], $data['link']['source'], $data['link']['medium'], $data['link']['campaign'], $data['link']['content'], $data['link']['term']) : null;
            $data['linkError'] = $in('source') !== '' && $data['built'] === null;
        } elseif ($tab === 'search') {
            $data['search'] = SiteSearch::report($data['days'] === 365 ? 365 : 90);
        } else {
            $data['locale'] = $this->request->str('lang') === 'ar' ? 'ar' : 'fr';
            $data['keywords'] = SeoKeywords::report($data['locale']);
        }
        return $this->view('admin/analytics/index', $data + ['title' => __('analytics.title')]);
    }

    public function storeSpend(): Response
    {
        $d = $this->validate([
            'spend_date' => 'required|date',
            'source' => ['required', 'max:100', 'regex:/^[\p{L}\p{N} ._\-\/+()]+$/u'],
            'campaign' => ['nullable', 'max:150', 'regex:/^[\p{L}\p{N} ._\-\/+()]*$/u'],
            'amount' => 'required|decimal:2|min:0.01',
            'notes' => 'nullable|max:255',
        ], ['spend_date' => __('analytics.spend_date'), 'source' => __('analytics.source'), 'amount' => __('analytics.amount')]);
        if ((string) $d['spend_date'] > date('Y-m-d')) {
            throw new ValidationException(['spend_date' => __('analytics.err_future')], $this->request->all());
        }
        Database::instance()->insert('ad_spend', [
            'spend_date' => date('Y-m-d', (int) strtotime((string) $d['spend_date'])),
            'source' => mb_strtolower(trim((string) $d['source'])),
            'campaign' => mb_strtolower(trim((string) ($d['campaign'] ?? ''))),
            'amount' => Money::fromCents(Money::toCents((string) $d['amount'])),
            'notes' => ($d['notes'] ?? '') !== '' ? (string) $d['notes'] : null,
            'created_by' => (int) (Auth::user()['id'] ?? 0) ?: null,
        ]);
        ActivityLogger::log('analytics.spend_added', 'ad_spend', null, $d['source'] . ' ' . $d['amount']);
        $this->flash('success', __('common.saved'));
        return $this->redirectRoute('admin.analytics', ['tab' => 'spend']);
    }

    public function deleteSpend(string $id): Response
    {
        Database::instance()->delete('ad_spend', ['id' => (int) $id]);
        ActivityLogger::log('analytics.spend_deleted', 'ad_spend', (int) $id);
        $this->flash('success', __('common.deleted'));
        return $this->redirectRoute('admin.analytics', ['tab' => 'spend']);
    }

    public function saveKeywords(): Response
    {
        $locale = $this->request->str('lang') === 'ar' ? 'ar' : 'fr';
        $raw = $this->request->input('kw', []);
        $kw = [];
        foreach (is_array($raw) ? $raw : [] as $id => $v) {
            if (is_scalar($v) && count($kw) < 500) {
                $kw[(int) $id] = (string) $v;
            }
        }
        $n = SeoKeywords::save($kw, $locale);
        ActivityLogger::log('analytics.keywords_saved', null, null, $locale . ': ' . $n);
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.analytics', ['tab' => 'keywords']) . ($locale === 'ar' ? '&lang=ar' : ''));
    }

    public function clearSearch(): Response
    {
        SiteSearch::clear();
        ActivityLogger::log('analytics.search_cleared');
        $this->flash('success', __('common.deleted'));
        return $this->redirectRoute('admin.analytics', ['tab' => 'search']);
    }

    /** @param array<string,mixed> $r */
    private function csv(array $r): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['source', 'medium', 'campaign', 'visits', 'orders', 'conversion_%', 'revenue', 'spend', 'roas', 'cost_per_order'], ';');
        foreach ([$r['sources'], $r['campaigns']] as $i => $rows) {
            foreach ($rows as $row) {
                fputcsv($out, [$row['source'], $row['medium'], $i === 1 ? $row['campaign'] : '', $row['visits'], $row['orders'],
                    $row['conversion'] ?? '', $row['revenue'], $row['spend'], $row['roas'] ?? '', $row['cpa'] ?? ''], ';');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }
}
