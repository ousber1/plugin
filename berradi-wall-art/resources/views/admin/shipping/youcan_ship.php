<?php
/**
 * v2.8 Livraison → YouCan Ship.
 *
 * @var list<array<string,mixed>> $recent
 * @var list<array<string,string>> $addresses
 * @var list<array<string,mixed>> $companies
 * @var int $citiesCount
 */
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Shipping\YouCanShip;

$val = fn (string $k, string $def = '') => (string) old($k, (string) setting($k, $def));
$hasPass = YouCanShip::password() !== '';
$connectedAt = (string) setting('ycship_connected_at', '');
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<p class="small text-muted-bwa"><?= e(__('ycship.intro')) ?> <a href="<?= e(route('admin.shipping.index')) ?>"><?= e(__('ycship.back_zones')) ?></a></p>

<div class="row g-4">
    <div class="col-xl-7">
        <form method="post" action="<?= e(route('admin.youcan_ship.save')) ?>" class="admin-card" novalidate autocomplete="off">
            <?= csrf_field() ?>
            <div class="card-header d-flex justify-content-between align-items-center gap-2">
                <h2 class="mb-0"><i class="bi bi-truck me-1 text-gold"></i><?= e(__('ycship.settings')) ?></h2>
                <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="ycship_enabled" value="1" <?= YouCanShip::enabled() ? 'checked' : '' ?>><span class="form-check-label small fw-semibold"><?= e(__('ycship.enabled')) ?></span></label>
            </div>
            <div class="card-body">
                <h3 class="h6 font-serif"><?= e(__('ycship.account')) ?></h3>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-email"><?= e(__('ycship.email')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('ycship_email') ?>" type="email" id="ys-email" name="ycship_email" dir="ltr" maxlength="190" value="<?= e($val('ycship_email')) ?>" autocomplete="off">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-pass"><?= e(__('ycship.password')) ?></label>
                        <input class="form-control form-control-sm" type="password" id="ys-pass" name="ycship_password" maxlength="190" value="" autocomplete="new-password" placeholder="<?= e($hasPass ? __('payment_methods.secret_kept') : '') ?>">
                        <?php if ($hasPass): ?><label class="form-check small mt-1"><input class="form-check-input" type="checkbox" name="clear_password" value="1"> <?= e(__('settings.clear_password')) ?></label><?php endif; ?>
                    </div>
                </div>
                <p class="small text-muted-bwa mt-2 mb-0"><i class="bi bi-lock me-1"></i><?= e(__('ycship.password_note')) ?></p>

                <h3 class="h6 font-serif mt-4"><?= e(__('ycship.choices')) ?></h3>
                <?php if ($addresses === [] && $companies === []): ?>
                    <p class="small text-muted-bwa"><?= e(__('ycship.connect_first')) ?></p>
                <?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-addr"><?= e(__('ycship.pickup')) ?></label>
                        <select class="form-select form-select-sm<?= invalid('ycship_pickup_address_id') ?>" id="ys-addr" name="ycship_pickup_address_id">
                            <option value=""><?= e(__('ycship.choose')) ?></option>
                            <?php foreach ($addresses as $a): ?><option value="<?= e($a['id']) ?>" <?= $val('ycship_pickup_address_id') === $a['id'] ? 'selected' : '' ?>><?= e($a['name'] !== '' ? $a['name'] : '#' . $a['id']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-co"><?= e(__('ycship.company')) ?></label>
                        <select class="form-select form-select-sm<?= invalid('ycship_company_id') ?>" id="ys-co" name="ycship_company_id">
                            <option value=""><?= e(__('ycship.choose')) ?></option>
                            <?php foreach ($companies as $c): ?><option value="<?= e((string) $c['id']) ?>" <?= $val('ycship_company_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e((string) $c['name']) ?><?= (string) $c['price'] !== '' ? ' — ' . e(__('ycship.price', ['price' => money((string) $c['price'])])) : '' ?><?= empty($c['enabled']) ? ' (' . e(__('ycship.disabled')) . ')' : '' ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-collect"><?= e(__('ycship.collect_type')) ?></label>
                        <select class="form-select form-select-sm" id="ys-collect" name="ycship_collect_type">
                            <option value="1" <?= $val('ycship_collect_type', '1') === '1' ? 'selected' : '' ?>><?= e(__('ycship.collect_normal')) ?></option>
                            <option value="2" <?= $val('ycship_collect_type', '1') === '2' ? 'selected' : '' ?>><?= e(__('ycship.collect_instant')) ?></option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="ys-note"><?= e(__('ycship.note')) ?></label>
                        <input class="form-control form-control-sm" id="ys-note" name="ycship_note" maxlength="150" value="<?= e($val('ycship_note')) ?>" placeholder="<?= e(__('ycship.note_ph')) ?>">
                    </div>
                </div>
                <p class="small text-muted-bwa mt-3 mb-0"><?= e(__('ycship.cod_rule')) ?></p>
                <button class="btn btn-bwa btn-sm mt-3" type="submit"><?= e(__('common.save')) ?></button>
            </div>
        </form>
    </div>
    <div class="col-xl-5">
        <div class="admin-card">
            <div class="card-header"><h2 class="mb-0"><i class="bi bi-plug me-1 text-gold"></i><?= e(__('ycship.connection')) ?></h2></div>
            <div class="card-body">
                <?php if ($connectedAt !== ''): ?>
                    <p class="small mb-2"><i class="bi bi-check-circle-fill text-success me-1"></i><?= e(__('ycship.last_connect', ['date' => format_date($connectedAt, true)])) ?></p>
                    <p class="small text-muted-bwa"><?= e(__('ycship.lists', ['a' => count($addresses), 'c' => count($companies), 'v' => $citiesCount])) ?></p>
                <?php else: ?>
                    <p class="small text-muted-bwa"><?= e(__('ycship.never_connected')) ?></p>
                <?php endif; ?>
                <form method="post" action="<?= e(route('admin.youcan_ship.connect')) ?>"><?= csrf_field() ?>
                    <button class="btn btn-outline-bwa btn-sm" type="submit" <?= YouCanShip::configured() ? '' : 'disabled' ?>><i class="bi bi-arrow-repeat me-1"></i><?= e(__('ycship.connect')) ?></button>
                </form>
                <hr>
                <ol class="small text-muted-bwa ps-3 mb-0">
                    <li><?= e(__('ycship.step1')) ?></li>
                    <li><?= e(__('ycship.step2')) ?></li>
                    <li><?= e(__('ycship.step3')) ?></li>
                    <li><?= e(__('ycship.step4')) ?></li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="admin-card mt-4">
    <div class="card-header"><h2 class="mb-0"><?= e(__('ycship.recent', ['n' => count($recent)])) ?></h2></div>
    <?php if ($recent === []): ?>
        <div class="card-body small text-muted-bwa"><?= e(__('ycship.none_yet')) ?></div>
    <?php else: ?>
        <div class="table-responsive"><table class="table table-admin align-middle mb-0">
            <thead><tr><th><?= e(__('payment.order')) ?></th><th><?= e(__('ycship.city')) ?></th><th><?= e(__('ycship.parcel')) ?></th><th><?= e(__('ycship.status_carrier')) ?></th><th><?= e(__('admin.status')) ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($recent as $s): ?>
                <tr>
                    <td><a href="<?= e(route('admin.orders.show', ['id' => $s['order_id']])) ?>#shipping" dir="ltr"><?= e((string) $s['order_number']) ?></a><div class="small text-muted-bwa"><?= e((string) $s['customer_name']) ?></div></td>
                    <td><?= e((string) $s['shipping_city']) ?></td>
                    <td><code dir="ltr"><?= e((string) $s['tracking_number']) ?></code><?= (float) $s['cod_amount'] > 0 ? '<div class="small text-muted-bwa">' . e(__('orders.cod', ['amount' => money($s['cod_amount'])])) . '</div>' : '' ?></td>
                    <td class="small"><?= e(\App\Services\Shipping\YouCanShip::statusLabel($s['provider_status'])) ?><?php if ($s['provider_synced_at']): ?><div class="text-muted-bwa"><?= e(format_date((string) $s['provider_synced_at'], true)) ?></div><?php endif; ?></td>
                    <td><span class="badge-status <?= status_class((string) $s['status']) ?>"><?= e(__('orders.ship_' . $s['status'])) ?></span></td>
                    <td class="text-end"><?php if (can('shipments.manage') && !in_array($s['status'], ['delivered', 'returned', 'failed'], true)): ?>
                        <form method="post" action="<?= e(route('admin.shipments.youcan_sync', ['id' => $s['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="list"><button class="btn btn-sm btn-link" type="submit" title="<?= e(__('ycship.sync')) ?>" aria-label="<?= e(__('ycship.sync')) ?>"><i class="bi bi-arrow-repeat"></i></button></form>
                    <?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>
