<?php
use App\Services\Marketing\Attribution;
use App\Services\Marketing\CampaignReport;
use App\Services\Seo\SeoKeywords;

$this->layout('layouts/admin', ['title' => $title]);
$qs = fn (array $over) => route('admin.analytics') . '?' . http_build_query(array_filter(array_merge(['tab' => $tab, 'days' => $days], $over), fn ($v) => $v !== null && $v !== ''));
$num = fn ($v, int $dec = 0) => $v === null ? '—' : number_format((float) $v, $dec, ',', ' ');
$pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',') . ' %';
$roas = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ') . ' ×';
$m = fn ($v) => $v === null ? '—' : money($v);
$icons = ['campaigns' => 'bi-megaphone', 'spend' => 'bi-wallet2', 'links' => 'bi-link-45deg', 'search' => 'bi-search', 'keywords' => 'bi-bullseye'];
$metricTable = function (array $rows, array $first) use ($num, $pct, $roas, $m): void { ?>
    <div class="table-responsive"><table class="table table-bwa align-middle mb-0">
        <thead><tr>
            <?php foreach ($first as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
            <th scope="col" class="text-end"><?= e(__('analytics.c_visits')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_orders')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_conversion')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_revenue')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_spend')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_roas')) ?></th>
            <th scope="col" class="text-end"><?= e(__('analytics.c_cpa')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <?php foreach (array_keys($first) as $k): ?><td><?= $k === 'channel' ? e(__('analytics.ch_' . $r['channel'])) : e((string) ($r[$k] ?? '')) ?></td><?php endforeach; ?>
                <td class="text-end"><?= e($num($r['visits'])) ?></td>
                <td class="text-end"><?= e($num($r['orders'])) ?></td>
                <td class="text-end"><?= e($pct($r['conversion'])) ?></td>
                <td class="text-end text-nowrap"><?= e(money($r['revenue'])) ?></td>
                <td class="text-end text-nowrap"><?= \App\Helpers\Money::toCents((string) $r['spend']) === 0 ? '—' : e(money($r['spend'])) ?></td>
                <td class="text-end<?= $r['roas'] !== null ? ($r['roas'] >= 1 ? ' text-success' : ' text-danger') : '' ?>"><?= e($roas($r['roas'])) ?></td>
                <td class="text-end text-nowrap"><?= e($m($r['cpa'])) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if ($rows === []): ?><tr><td colspan="<?= count($first) + 7 ?>" class="text-center text-muted-bwa py-4"><?= e(__('analytics.no_data')) ?></td></tr><?php endif; ?>
        </tbody>
    </table></div>
<?php };
?>
<p class="text-muted-bwa small mb-3"><?= e(__('analytics.intro')) ?></p>
<ul class="nav settings-tabs border-bottom mb-3 flex-nowrap overflow-auto">
    <?php foreach (\App\Controllers\Admin\AnalyticsController::TABS as $t): ?>
        <li class="nav-item"><a class="nav-link text-nowrap<?= $tab === $t ? ' active' : '' ?>" href="<?= e(route('admin.analytics') . '?tab=' . $t) ?>"><i class="bi <?= $icons[$t] ?> me-1"></i><?= e(__('analytics.tab_' . $t)) ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($tab === 'campaigns'): $r = $report; $t = $r['total']; ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <div class="btn-group" role="group" aria-label="<?= e(__('analytics.period')) ?>">
                <?php foreach (CampaignReport::PERIODS as $p): ?>
                    <a class="btn btn-sm <?= $days === $p && empty($custom) ? 'btn-bwa' : 'btn-outline-bwa' ?>" href="<?= e($qs(['days' => $p])) ?>"><?= e(__('analytics.last_days', ['n' => $p])) ?></a>
                <?php endforeach; ?>
            </div>
            <form method="get" action="<?= e(route('admin.analytics')) ?>" class="filter-bar">
                <input type="hidden" name="tab" value="campaigns">
                <input class="form-control form-control-sm" type="date" name="from" value="<?= e($range['from']) ?>" aria-label="<?= e(__('analytics.from')) ?>">
                <input class="form-control form-control-sm" type="date" name="to" value="<?= e($range['to']) ?>" aria-label="<?= e(__('analytics.to')) ?>">
                <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('admin.apply')) ?></button>
            </form>
        </div>
        <a class="btn btn-sm btn-bwa" href="<?= e(route('admin.analytics') . '?' . http_build_query(['tab' => 'campaigns', 'from' => $range['from'], 'to' => $range['to'], 'export' => 'csv'])) ?>"><i class="bi bi-filetype-csv me-1"></i><?= e(__('analytics.export_csv')) ?></a>
    </div>
    <div class="kpi-grid mb-3" data-analytics-kpis>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_visits')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($num($t['visits'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_orders')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($num($t['orders'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_conversion')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($pct($t['conversion'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_revenue')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e(money($t['revenue'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_aov')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($m($t['aov'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_spend')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e(money($t['spend'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_roas')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($roas($t['roas'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.c_cpa')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($m($t['cpa'])) ?></div></div>
    </div>
    <?php if ($r['untracked'] > 0): ?><div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i><?= e(__('analytics.untracked', ['n' => $r['untracked']])) ?></div><?php endif; ?>

    <div class="admin-card mb-3"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('analytics.by_channel')) ?></h2></div>
        <?php $metricTable($r['channels'], ['channel' => __('analytics.c_channel')]); ?></div>
    <div class="admin-card mb-3"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('analytics.by_source')) ?></h2></div>
        <?php $metricTable($r['sources'], ['source' => __('analytics.source'), 'medium' => __('analytics.medium')]); ?></div>
    <div class="admin-card mb-3"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('analytics.by_campaign')) ?></h2></div>
        <?php $metricTable($r['campaigns'], ['campaign' => __('analytics.campaign'), 'source' => __('analytics.source'), 'medium' => __('analytics.medium')]); ?></div>
    <div class="admin-card mb-3"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('analytics.landing')) ?></h2></div>
        <div class="table-responsive"><table class="table table-bwa mb-0">
            <thead><tr><th scope="col"><?= e(__('analytics.c_page')) ?></th><th scope="col" class="text-end"><?= e(__('analytics.c_orders')) ?></th><th scope="col" class="text-end"><?= e(__('analytics.c_revenue')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($r['landing'] as $l): ?><tr><td class="text-break"><a href="<?= e(url((string) $l['landing_page'])) ?>" target="_blank" rel="noopener"><?= e((string) $l['landing_page']) ?></a></td><td class="text-end"><?= (int) $l['orders'] ?></td><td class="text-end text-nowrap"><?= e(money($l['revenue'])) ?></td></tr><?php endforeach; ?>
            <?php if ($r['landing'] === []): ?><tr><td colspan="3" class="text-center text-muted-bwa py-4"><?= e(__('analytics.no_data')) ?></td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
    <p class="small text-muted-bwa"><i class="bi bi-shield-check me-1"></i><?= e(__('analytics.how_counted')) ?></p>

<?php elseif ($tab === 'spend'): ?>
    <div class="row g-3">
        <div class="col-lg-4">
            <div class="admin-card"><div class="card-body">
                <h2 class="h6"><?= e(__('analytics.spend_add')) ?></h2>
                <p class="small text-muted-bwa"><?= e(__('analytics.spend_help')) ?></p>
                <form method="post" action="<?= e(route('admin.analytics.spend.store')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-2"><label class="form-label" for="sp-date"><?= e(__('analytics.spend_date')) ?></label>
                        <input class="form-control<?= invalid('spend_date') ?>" type="date" id="sp-date" name="spend_date" max="<?= date('Y-m-d') ?>" value="<?= e(old('spend_date', date('Y-m-d'))) ?>" required><?= error('spend_date') ?></div>
                    <div class="mb-2"><label class="form-label" for="sp-source"><?= e(__('analytics.source')) ?></label>
                        <input class="form-control<?= invalid('source') ?>" id="sp-source" name="source" list="sp-sources" maxlength="100" placeholder="facebook, google, tiktok…" value="<?= e(old('source')) ?>" required><?= error('source') ?>
                        <datalist id="sp-sources"><?php foreach (array_unique(array_merge(['facebook', 'instagram', 'google', 'tiktok', 'snapchat'], $sources)) as $s): ?><option value="<?= e((string) $s) ?>"><?php endforeach; ?></datalist></div>
                    <div class="mb-2"><label class="form-label" for="sp-campaign"><?= e(__('analytics.campaign')) ?> <span class="text-muted-bwa small">(<?= e(__('analytics.optional')) ?>)</span></label>
                        <input class="form-control<?= invalid('campaign') ?>" id="sp-campaign" name="campaign" maxlength="150" value="<?= e(old('campaign')) ?>"><?= error('campaign') ?></div>
                    <div class="mb-2"><label class="form-label" for="sp-amount"><?= e(__('analytics.amount')) ?> (DH)</label>
                        <input class="form-control<?= invalid('amount') ?>" id="sp-amount" name="amount" inputmode="decimal" value="<?= e(old('amount')) ?>" required><?= error('amount') ?></div>
                    <div class="mb-3"><label class="form-label" for="sp-notes"><?= e(__('analytics.notes')) ?></label>
                        <input class="form-control<?= invalid('notes') ?>" id="sp-notes" name="notes" maxlength="255" value="<?= e(old('notes')) ?>"><?= error('notes') ?></div>
                    <button class="btn btn-bwa w-100" type="submit"><i class="bi bi-plus-lg me-1"></i><?= e(__('analytics.spend_add')) ?></button>
                </form>
            </div></div>
        </div>
        <div class="col-lg-8">
            <div class="admin-card">
                <div class="table-responsive"><table class="table table-bwa align-middle mb-0">
                    <thead><tr><th scope="col"><?= e(__('analytics.spend_date')) ?></th><th scope="col"><?= e(__('analytics.source')) ?></th><th scope="col"><?= e(__('analytics.campaign')) ?></th><th scope="col" class="text-end"><?= e(__('analytics.amount')) ?></th><th scope="col"><?= e(__('analytics.notes')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th></tr></thead>
                    <tbody>
                    <?php foreach ($spend as $s): ?>
                        <tr>
                            <td class="text-nowrap"><?= e(format_date((string) $s['spend_date'])) ?></td>
                            <td><?= e((string) $s['source']) ?></td>
                            <td><?= e((string) $s['campaign']) ?: '—' ?></td>
                            <td class="text-end text-nowrap"><?= e(money($s['amount'])) ?></td>
                            <td class="small"><?= e((string) ($s['notes'] ?? '')) ?></td>
                            <td class="text-end"><form method="post" action="<?= e(route('admin.analytics.spend.destroy', ['id' => $s['id']])) ?>" data-confirm="<?= e(__('analytics.spend_delete_confirm')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" type="submit" aria-label="<?= e(__('common.delete')) ?>"><i class="bi bi-trash"></i></button></form></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($spend === []): ?><tr><td colspan="6" class="text-center text-muted-bwa py-4"><?= e(__('analytics.spend_empty')) ?></td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'links'): ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="admin-card"><div class="card-body">
                <h2 class="h6"><?= e(__('analytics.links_title')) ?></h2>
                <p class="small text-muted-bwa"><?= e(__('analytics.links_help')) ?></p>
                <form method="get" action="<?= e(route('admin.analytics')) ?>">
                    <input type="hidden" name="tab" value="links">
                    <div class="mb-2"><label class="form-label" for="ln-url"><?= e(__('analytics.link_url')) ?></label>
                        <input class="form-control" type="url" id="ln-url" name="url" value="<?= e($link['url']) ?>" required></div>
                    <div class="row g-2">
                        <div class="col-sm-6 mb-2"><label class="form-label" for="ln-source"><?= e(__('analytics.source')) ?> *</label>
                            <input class="form-control" id="ln-source" name="source" list="ln-sources" value="<?= e($link['source']) ?>" placeholder="facebook" required>
                            <datalist id="ln-sources"><?php foreach (['facebook', 'instagram', 'google', 'tiktok', 'snapchat', 'whatsapp', 'newsletter'] as $s): ?><option value="<?= $s ?>"><?php endforeach; ?></datalist></div>
                        <div class="col-sm-6 mb-2"><label class="form-label" for="ln-medium"><?= e(__('analytics.medium')) ?></label>
                            <input class="form-control" id="ln-medium" name="medium" list="ln-mediums" value="<?= e($link['medium']) ?>" placeholder="cpc">
                            <datalist id="ln-mediums"><?php foreach (['cpc', 'paid_social', 'social', 'email', 'sms', 'qr', 'influencer'] as $s): ?><option value="<?= $s ?>"><?php endforeach; ?></datalist></div>
                        <div class="col-sm-6 mb-2"><label class="form-label" for="ln-campaign"><?= e(__('analytics.campaign')) ?></label>
                            <input class="form-control" id="ln-campaign" name="campaign" value="<?= e($link['campaign']) ?>" placeholder="ramadan_2027"></div>
                        <div class="col-sm-6 mb-2"><label class="form-label" for="ln-content"><?= e(__('analytics.content')) ?></label>
                            <input class="form-control" id="ln-content" name="content" value="<?= e($link['content']) ?>" placeholder="video_a"></div>
                        <div class="col-12 mb-3"><label class="form-label" for="ln-term"><?= e(__('analytics.term')) ?></label>
                            <input class="form-control" id="ln-term" name="term" value="<?= e($link['term']) ?>"></div>
                    </div>
                    <button class="btn btn-bwa" type="submit"><i class="bi bi-link-45deg me-1"></i><?= e(__('analytics.link_build')) ?></button>
                </form>
            </div></div>
        </div>
        <div class="col-lg-6">
            <?php if ($linkError): ?><div class="alert alert-danger"><?= e(__('analytics.link_invalid')) ?></div><?php endif; ?>
            <?php if ($built !== null): ?>
                <div class="admin-card"><div class="card-body">
                    <h2 class="h6"><?= e(__('analytics.link_ready')) ?></h2>
                    <label class="visually-hidden" for="ln-built"><?= e(__('analytics.link_ready')) ?></label>
                    <textarea class="form-control font-monospace small mb-2" id="ln-built" rows="4" readonly data-select-on-focus><?= e($built) ?></textarea>
                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-bwa btn-sm" type="button" data-copy-target="#ln-built" data-copied="<?= e(__('analytics.copied')) ?>"><i class="bi bi-clipboard me-1"></i><?= e(__('analytics.copy')) ?></button>
                        <a class="btn btn-outline-bwa btn-sm" href="<?= e($built) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1"></i><?= e(__('analytics.link_test')) ?></a>
                    </div>
                    <p class="small text-muted-bwa mt-2 mb-0"><?= e(__('analytics.link_channel', ['channel' => __('analytics.ch_' . Attribution::channel($link['source'], $link['medium'] ?: '(none)'))])) ?></p>
                </div></div>
            <?php else: ?>
                <div class="admin-card"><div class="card-body small text-muted-bwa">
                    <p class="mb-2"><strong><?= e(__('analytics.links_tips_title')) ?></strong></p>
                    <ul class="mb-0 ps-3"><li><?= e(__('analytics.links_tip1')) ?></li><li><?= e(__('analytics.links_tip2')) ?></li><li><?= e(__('analytics.links_tip3')) ?></li></ul>
                </div></div>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($tab === 'search'): $s = $search; ?>
    <div class="kpi-grid mb-3">
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.searches')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($num($s['total'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.distinct_terms')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($num($s['terms'])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('analytics.zero_share')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($pct($s['zero_share'])) ?></div></div>
    </div>
    <p class="small text-muted-bwa"><?= e(__('analytics.search_help')) ?></p>
    <div class="row g-3">
        <div class="col-lg-7"><div class="admin-card"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('analytics.top_terms')) ?></h2></div>
            <div class="table-responsive"><table class="table table-bwa mb-0">
                <thead><tr><th scope="col"><?= e(__('analytics.term')) ?></th><th scope="col" class="text-end"><?= e(__('analytics.searches')) ?></th><th scope="col" class="text-end"><?= e(__('analytics.results')) ?></th><th scope="col"><?= e(__('analytics.last_search')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($s['top'] as $row): ?><tr><td><a href="<?= e(url('/shop', ['q' => $row['term']])) ?>" target="_blank" rel="noopener"><?= e((string) $row['term']) ?></a></td><td class="text-end"><?= (int) $row['searches'] ?></td><td class="text-end<?= (int) $row['last_results'] === 0 ? ' text-danger fw-semibold' : '' ?>"><?= (int) $row['last_results'] ?></td><td class="small text-nowrap"><?= e(format_date((string) $row['last_searched_at'], true)) ?></td></tr><?php endforeach; ?>
                <?php if ($s['top'] === []): ?><tr><td colspan="4" class="text-center text-muted-bwa py-4"><?= e(__('analytics.no_data')) ?></td></tr><?php endif; ?>
                </tbody>
            </table></div></div></div>
        <div class="col-lg-5"><div class="admin-card"><div class="card-header"><h2 class="h6 mb-0"><i class="bi bi-exclamation-triangle text-warning me-1"></i><?= e(__('analytics.zero_terms')) ?></h2></div>
            <div class="card-body">
                <p class="small text-muted-bwa"><?= e(__('analytics.zero_help')) ?></p>
                <?php if ($s['zero'] === []): ?><p class="small mb-0"><?= e(__('analytics.zero_none')) ?></p><?php else: ?>
                    <div class="d-flex flex-wrap gap-2"><?php foreach ($s['zero'] as $z): ?><span class="chip"><?= e((string) $z['term']) ?> <span class="text-muted-bwa">×<?= (int) $z['searches'] ?></span></span><?php endforeach; ?></div>
                <?php endif; ?>
            </div></div>
            <?php if ($s['terms'] > 0): ?>
                <form method="post" action="<?= e(route('admin.analytics.search.clear')) ?>" class="mt-3" data-confirm="<?= e(__('analytics.search_clear_confirm')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-eraser me-1"></i><?= e(__('analytics.search_clear')) ?></button></form>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <p class="small text-muted-bwa mb-0" style="max-width:52rem"><?= e(__('analytics.kw_help')) ?></p>
        <div class="btn-group" role="group" aria-label="<?= e(__('analytics.kw_lang')) ?>">
            <a class="btn btn-sm <?= $locale === 'fr' ? 'btn-bwa' : 'btn-outline-bwa' ?>" href="<?= e(route('admin.analytics') . '?tab=keywords') ?>">Français</a>
            <a class="btn btn-sm <?= $locale === 'ar' ? 'btn-bwa' : 'btn-outline-bwa' ?>" href="<?= e(route('admin.analytics') . '?tab=keywords&lang=ar') ?>">العربية</a>
        </div>
    </div>
    <form method="post" action="<?= e(route('admin.analytics.keywords')) ?>">
        <?= csrf_field() ?><input type="hidden" name="lang" value="<?= e($locale) ?>">
        <div class="admin-card mb-3">
            <div class="table-responsive"><table class="table table-bwa align-middle mb-0">
                <thead><tr><th scope="col"><?= e(__('analytics.kw_product')) ?></th><th scope="col" style="min-width:14rem"><?= e(__('analytics.kw_keyword')) ?></th><th scope="col" class="text-center"><?= e(__('analytics.kw_score')) ?></th><th scope="col"><?= e(__('analytics.kw_todo')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($keywords as $k):
                    $score = $k['score'];
                    $cls = $score === null ? 'bg-secondary-subtle text-secondary-emphasis' : ($score >= 80 ? 'bg-success-subtle text-success-emphasis' : ($score >= 50 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger-emphasis'));
                    $failed = array_keys(array_filter($k['checks'], fn ($ok) => !$ok)); ?>
                    <tr>
                        <td><?php if (can('products.manage')): ?><a href="<?= e(route('admin.products.edit', ['id' => $k['id']])) ?>"><?= e($k['title']) ?></a><?php else: ?><?= e($k['title']) ?><?php endif; ?></td>
                        <td><input class="form-control form-control-sm" name="kw[<?= (int) $k['id'] ?>]" value="<?= e($k['keyword']) ?>" maxlength="100" <?= $locale === 'ar' ? 'dir="rtl" lang="ar"' : '' ?> aria-label="<?= e(__('analytics.kw_keyword') . ' — ' . $k['title']) ?>"></td>
                        <td class="text-center"><span class="badge <?= $cls ?>" data-kw-score><?= $score === null ? '—' : $score . '/100' ?></span></td>
                        <td class="small">
                            <?php if ($score === null): ?><span class="text-muted-bwa"><?= e(__('analytics.kw_none')) ?></span>
                            <?php elseif ($failed === []): ?><span class="text-success"><i class="bi bi-check2-circle me-1"></i><?= e(__('analytics.kw_all_good')) ?></span>
                            <?php else: ?><ul class="mb-0 ps-3"><?php foreach (array_slice($failed, 0, 4) as $f): ?><li><?= e(__('analytics.chk_' . $f)) ?></li><?php endforeach; ?><?php if (count($failed) > 4): ?><li class="text-muted-bwa"><?= e(__('analytics.kw_more', ['n' => count($failed) - 4])) ?></li><?php endif; ?></ul>
                                <?php if (in_array('density', $failed, true) && $k['words'] > 0): ?><div class="text-muted-bwa"><?= e(__('analytics.kw_density', ['d' => $num($k['density'], 1), 'w' => $k['words']])) ?></div><?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($keywords === []): ?><tr><td colspan="4" class="text-center text-muted-bwa py-4"><?= e(__('analytics.no_products')) ?></td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </div>
        <?php if ($keywords !== []): ?><button class="btn btn-bwa" type="submit"><i class="bi bi-check2 me-1"></i><?= e(__('analytics.kw_save')) ?></button><?php endif; ?>
    </form>
<?php endif; ?>
