<?php
use App\Services\Marketing\CampaignReport;
use App\Services\Sales\WhatsappMessages;

$this->layout('layouts/admin', ['title' => $title]);
$icons = ['queue' => 'bi-telephone-outbound', 'performance' => 'bi-speedometer2', 'blocked' => 'bi-slash-circle'];
$pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1, ',', ' '), '0'), ',') . ' %';
$riskCls = ['low' => 'bg-success-subtle text-success-emphasis', 'medium' => 'bg-warning-subtle text-warning-emphasis', 'high' => 'bg-danger-subtle text-danger-emphasis'];
?>
<p class="text-muted-bwa small mb-3"><?= e(__('confirm.intro')) ?></p>
<ul class="nav settings-tabs border-bottom mb-3 flex-nowrap overflow-auto">
    <?php foreach (\App\Controllers\Admin\ConfirmationController::TABS as $t): ?>
        <li class="nav-item"><a class="nav-link text-nowrap<?= $tab === $t ? ' active' : '' ?>" href="<?= e(route('admin.confirmation') . '?tab=' . $t) ?>"><i class="bi <?= $icons[$t] ?> me-1"></i><?= e(__('confirm.tab_' . $t)) ?><?php if ($t === 'queue' && isset($counts) && $counts['todo'] > 0): ?> <span class="badge rounded-pill text-bg-danger"><?= $counts['todo'] ?></span><?php endif; ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($tab === 'queue'): $back = route('admin.confirmation') . '?filter=' . $filter; ?>
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="<?= e(__('confirm.filter')) ?>">
        <?php foreach (['all', 'todo', 'risky'] as $f): ?>
            <a class="btn btn-sm <?= $filter === $f ? 'btn-bwa' : 'btn-outline-bwa' ?>" href="<?= e(route('admin.confirmation') . '?filter=' . $f) ?>"><?= e(__('confirm.f_' . $f)) ?> <span class="opacity-75">(<?= (int) $counts[$f] ?>)</span></a>
        <?php endforeach; ?>
    </div>
    <?php if ($orders === []): ?>
        <div class="admin-card"><div class="card-body text-center py-5 text-muted-bwa"><i class="bi bi-check2-all fs-2 d-block mb-2"></i><?= e(__('confirm.empty')) ?></div></div>
    <?php endif; ?>
    <div class="confirm-list">
    <?php foreach ($orders as $o): $r = $o['risk']; ?>
        <article class="admin-card confirm-card mb-3 risk-<?= e($r['level']) ?>" data-confirm-card>
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <div>
                        <a class="fw-semibold" href="<?= e(route('admin.orders.show', ['id' => $o['id']])) ?>"><?= e((string) $o['order_number']) ?></a>
                        <span class="text-muted-bwa small ms-2"><?= e(format_date((string) $o['created_at'], true)) ?></span>
                        <span class="badge bg-light text-dark border ms-1"><?= e(__('orders.status_' . $o['status'])) ?></span>
                    </div>
                    <span class="badge <?= $riskCls[$r['level']] ?>" title="<?= e(__('confirm.risk_help')) ?>"><i class="bi bi-shield-exclamation me-1"></i><?= e(__('confirm.risk_' . $r['level'])) ?> · <?= (int) $r['score'] ?>/100</span>
                </div>
                <div class="row g-2 small">
                    <div class="col-md-4"><strong><?= e((string) $o['customer_name']) ?></strong><br>
                        <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) $o['customer_phone'])) ?>"><i class="bi bi-telephone me-1"></i><?= e((string) $o['customer_phone']) ?></a>
                        · <a href="<?= e(WhatsappMessages::link($o, 'confirm')) ?>" target="_blank" rel="noopener" class="text-success"><i class="bi bi-whatsapp me-1"></i><?= e(__('confirm.wa_confirm')) ?></a></div>
                    <div class="col-md-4"><i class="bi bi-geo-alt me-1"></i><?= e((string) $o['shipping_city']) ?><br><span class="text-muted-bwa"><?= e(mb_strimwidth((string) $o['shipping_address'], 0, 70, '…')) ?></span></div>
                    <div class="col-md-4"><strong><?= e(money($o['grand_total'])) ?></strong> · <?= e((string) ($o['payment_name'] ?? '—')) ?><br>
                        <span class="text-muted-bwa"><?= e(__('confirm.attempts', ['n' => (int) $o['attempts']])) ?><?php if ($o['last_outcome']): ?> · <?= e(__('confirm.o_' . $o['last_outcome'])) ?><?php endif; ?>
                        <?php if ($o['last_outcome'] === 'callback' && $o['callback_at']): ?> · <strong class="<?= $o['due'] ? 'text-danger' : '' ?>"><?= e(format_date((string) $o['callback_at'], true)) ?></strong><?php endif; ?></span></div>
                </div>
                <?php if ($r['signals'] !== []): ?>
                    <ul class="confirm-signals list-unstyled small mt-2 mb-0">
                        <?php foreach ($r['signals'] as $s): ?><li class="<?= $s['points'] < 0 ? 'is-good' : 'is-bad' ?>"><i class="bi <?= $s['points'] < 0 ? 'bi-patch-check' : 'bi-exclamation-triangle' ?> me-1"></i><?= e(__('confirm.sig_' . $s['key'], ['n' => $s['n'] ?? 0])) ?></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <form method="post" action="<?= e(route('admin.confirmation.call', ['id' => $o['id']])) ?>" class="confirm-form mt-3">
                    <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-lg-4"><label class="form-label small mb-1" for="n<?= (int) $o['id'] ?>"><?= e(__('confirm.note')) ?></label>
                            <input class="form-control form-control-sm" id="n<?= (int) $o['id'] ?>" name="note" maxlength="255"></div>
                        <div class="col-lg-3"><label class="form-label small mb-1" for="cb<?= (int) $o['id'] ?>"><?= e(__('confirm.callback_at')) ?></label>
                            <input class="form-control form-control-sm" type="datetime-local" id="cb<?= (int) $o['id'] ?>" name="callback_at" min="<?= date('Y-m-d\TH:i') ?>"></div>
                        <div class="col-lg-5 d-flex flex-wrap gap-1">
                            <button class="btn btn-sm btn-success" name="outcome" value="confirmed" type="submit"><i class="bi bi-check2 me-1"></i><?= e(__('confirm.o_confirmed')) ?></button>
                            <button class="btn btn-sm btn-outline-secondary" name="outcome" value="no_answer" type="submit"><i class="bi bi-telephone-x me-1"></i><?= e(__('confirm.o_no_answer')) ?></button>
                            <button class="btn btn-sm btn-outline-primary" name="outcome" value="callback" type="submit"><i class="bi bi-clock me-1"></i><?= e(__('confirm.o_callback')) ?></button>
                            <button class="btn btn-sm btn-outline-danger" name="outcome" value="refused" type="submit" data-confirm-click="<?= e(__('confirm.cancel_confirm')) ?>"><i class="bi bi-x-lg me-1"></i><?= e(__('confirm.o_refused')) ?></button>
                            <button class="btn btn-sm btn-outline-danger" name="outcome" value="wrong_number" type="submit" data-confirm-click="<?= e(__('confirm.cancel_confirm')) ?>"><?= e(__('confirm.o_wrong_number')) ?></button>
                        </div>
                    </div>
                    <div class="form-check small mt-2"><input class="form-check-input" type="checkbox" name="block" value="1" id="bl<?= (int) $o['id'] ?>"><label class="form-check-label" for="bl<?= (int) $o['id'] ?>"><?= e(__('confirm.block_on_cancel')) ?></label></div>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
    </div>

<?php elseif ($tab === 'performance'): $p = $perf; ?>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <div class="btn-group" role="group" aria-label="<?= e(__('analytics.period')) ?>">
            <?php foreach (CampaignReport::PERIODS as $d): ?><a class="btn btn-sm <?= $days === $d && !$custom ? 'btn-bwa' : 'btn-outline-bwa' ?>" href="<?= e(route('admin.confirmation') . '?tab=performance&days=' . $d) ?>"><?= e(__('analytics.last_days', ['n' => $d])) ?></a><?php endforeach; ?>
        </div>
        <form method="get" action="<?= e(route('admin.confirmation')) ?>" class="filter-bar">
            <input type="hidden" name="tab" value="performance">
            <input class="form-control form-control-sm" type="date" name="from" value="<?= e($range['from']) ?>" aria-label="<?= e(__('analytics.from')) ?>">
            <input class="form-control form-control-sm" type="date" name="to" value="<?= e($range['to']) ?>" aria-label="<?= e(__('analytics.to')) ?>">
            <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('admin.apply')) ?></button>
        </form>
    </div>
    <div class="kpi-grid mb-3">
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('confirm.k_orders')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= (int) $p['orders'] ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('confirm.k_confirmation_rate')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($pct($p['confirmation_rate'])) ?></div><div class="small text-muted-bwa"><?= e(__('confirm.k_conf_detail', ['c' => $p['confirmed'], 'x' => $p['cancelled'], 'p' => $p['pending']])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('confirm.k_delivery_rate')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= e($pct($p['delivery_rate'])) ?></div><div class="small text-muted-bwa"><?= e(__('confirm.k_del_detail', ['d' => $p['delivered'], 'r' => $p['returned']])) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('confirm.k_days')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= $p['days_to_deliver'] === null ? '—' : e(number_format($p['days_to_deliver'], 1, ',', ' ')) ?></div></div>
        <div class="kpi-tile"><div class="kpi-label"><?= e(__('confirm.k_calls')) ?></div><div class="kpi-value" style="font-size:1.35rem"><?= $p['calls_per_order'] === null ? '—' : e(number_format($p['calls_per_order'], 1, ',', ' ')) ?></div></div>
    </div>
    <div class="admin-card mb-3"><div class="card-header"><h2 class="h6 mb-0"><?= e(__('confirm.by_city')) ?></h2></div>
        <div class="table-responsive"><table class="table table-bwa mb-0">
            <thead><tr><th scope="col"><?= e(__('checkout.city')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.k_orders')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.c_cancelled')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.c_delivered')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.c_returned')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.k_delivery_rate')) ?></th><th scope="col" class="text-end"><?= e(__('confirm.k_days')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($p['cities'] as $c): ?>
                <tr><td><?= e($c['city']) ?></td><td class="text-end"><?= $c['orders'] ?></td><td class="text-end"><?= $c['cancelled'] ?></td><td class="text-end"><?= $c['delivered'] ?></td><td class="text-end"><?= $c['returned'] ?></td>
                    <td class="text-end<?= $c['delivery_rate'] !== null && $c['delivery_rate'] < 70 ? ' text-danger fw-semibold' : '' ?>"><?= e($pct($c['delivery_rate'])) ?></td><td class="text-end"><?= $c['days'] === null ? '—' : e(number_format($c['days'], 1, ',', ' ')) ?></td></tr>
            <?php endforeach; ?>
            <?php if ($p['cities'] === []): ?><tr><td colspan="7" class="text-center text-muted-bwa py-4"><?= e(__('analytics.no_data')) ?></td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </div>
    <p class="small text-muted-bwa"><i class="bi bi-lightbulb me-1"></i><?= e(__('confirm.perf_tip')) ?></p>

<?php else: ?>
    <div class="row g-3">
        <div class="col-lg-4"><div class="admin-card"><div class="card-body">
            <h2 class="h6"><?= e(__('confirm.block_title')) ?></h2>
            <p class="small text-muted-bwa"><?= e(__('confirm.block_help')) ?></p>
            <form method="post" action="<?= e(route('admin.confirmation.block')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="mb-2"><label class="form-label" for="bp-phone"><?= e(__('auth.phone')) ?></label><input class="form-control<?= invalid('phone') ?>" id="bp-phone" name="phone" inputmode="tel" value="<?= e(old('phone')) ?>" required><?= error('phone') ?></div>
                <div class="mb-3"><label class="form-label" for="bp-reason"><?= e(__('confirm.reason')) ?></label><input class="form-control" id="bp-reason" name="reason" maxlength="255" value="<?= e(old('reason')) ?>"></div>
                <button class="btn btn-bwa w-100" type="submit"><i class="bi bi-slash-circle me-1"></i><?= e(__('confirm.block')) ?></button>
            </form>
        </div></div></div>
        <div class="col-lg-8"><div class="admin-card"><div class="table-responsive"><table class="table table-bwa align-middle mb-0">
            <thead><tr><th scope="col"><?= e(__('auth.phone')) ?></th><th scope="col"><?= e(__('confirm.reason')) ?></th><th scope="col"><?= e(__('confirm.blocked_on')) ?></th><th scope="col"><span class="visually-hidden"><?= e(__('common.actions')) ?></span></th></tr></thead>
            <tbody>
            <?php foreach ($blocked as $b): ?>
                <tr><td class="text-nowrap">+<?= e((string) $b['phone']) ?></td>
                    <td class="small"><?= e((string) ($b['reason'] ?? '')) ?><?php if ($b['order_number']): ?> <span class="text-muted-bwa">(<?= e((string) $b['order_number']) ?>)</span><?php endif; ?></td>
                    <td class="small text-nowrap"><?= e(format_date((string) $b['created_at'])) ?><?php if ($b['user_name']): ?><br><span class="text-muted-bwa"><?= e((string) $b['user_name']) ?></span><?php endif; ?></td>
                    <td class="text-end"><form method="post" action="<?= e(route('admin.confirmation.unblock')) ?>"><?= csrf_field() ?><input type="hidden" name="phone" value="<?= e((string) $b['phone']) ?>"><button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('confirm.unblock')) ?></button></form></td></tr>
            <?php endforeach; ?>
            <?php if ($blocked === []): ?><tr><td colspan="4" class="text-center text-muted-bwa py-4"><?= e(__('confirm.blocked_empty')) ?></td></tr><?php endif; ?>
            </tbody>
        </table></div></div></div>
    </div>
<?php endif; ?>
