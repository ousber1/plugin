<?php
/**
 * v2.7 Marketing → Achats récents.
 *
 * @var list<array<string,mixed>> $entries
 * @var list<array<string,mixed>> $products
 * @var list<array<string,string>> $preview
 * @var int $ordersCount
 */
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Marketing\SocialProof;
use App\Services\Marketing\Widgets;

$val = fn (string $k, string $def = '') => (string) old($k, (string) setting($k, $def));
$now = date('Y-m-d\TH:i');
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<p class="small text-muted-bwa"><?= e(__('proof.intro')) ?></p>
<div class="alert alert-light border small d-flex gap-2"><i class="bi bi-shield-check text-success fs-5"></i><div><?= e(__('proof.honest_note')) ?></div></div>

<div class="row g-4">
    <div class="col-xl-7">
        <form method="post" action="<?= e(route('admin.social_proof.settings')) ?>" class="admin-card" novalidate>
            <?= csrf_field() ?>
            <div class="card-header d-flex justify-content-between align-items-center gap-2">
                <h2 class="mb-0"><i class="bi bi-sliders me-1 text-gold"></i><?= e(__('proof.settings')) ?></h2>
                <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" <?= Widgets::on('recent_sales') ? 'checked' : '' ?>><span class="form-check-label small fw-semibold"><?= e(__('proof.enabled')) ?></span></label>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small" for="sp-source"><?= e(__('proof.source')) ?></label>
                        <select class="form-select form-select-sm" id="sp-source" name="sp_source">
                            <?php foreach (SocialProof::SOURCES as $o): ?><option value="<?= $o ?>" <?= SocialProof::source() === $o ? 'selected' : '' ?>><?= e(__('proof.source_' . $o)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="sp-days"><?= e(__('appearance.recent_sales_days')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('recent_sales_days') ?>" type="number" min="1" max="30" id="sp-days" name="recent_sales_days" value="<?= e((string) old('recent_sales_days', (string) SocialProof::days())) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="sp-pages"><?= e(__('proof.pages')) ?></label>
                        <select class="form-select form-select-sm" id="sp-pages" name="sp_pages">
                            <?php foreach (SocialProof::PAGES as $o): ?><option value="<?= $o ?>" <?= SocialProof::pages() === $o ? 'selected' : '' ?>><?= e(__('proof.pages_' . $o)) ?></option><?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= e(__('proof.pages_help')) ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="sp-pos"><?= e(__('proof.position')) ?></label>
                        <select class="form-select form-select-sm" id="sp-pos" name="sp_position">
                            <?php foreach (SocialProof::SIDES as $o): ?><option value="<?= $o ?>" <?= SocialProof::side() === $o ? 'selected' : '' ?>><?= e(__('proof.side_' . $o)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <h3 class="h6 mt-4 mb-2"><?= e(__('proof.texts')) ?></h3>
                <p class="small text-muted-bwa mb-2"><?= e(__('proof.texts_help')) ?></p>
                <div class="row g-2">
                    <?php foreach (['sp_text_city' => 'widgets.sale_city', 'sp_text_nocity' => 'widgets.sale_nocity'] as $k => $ph): ?>
                        <div class="col-md-6">
                            <label class="form-label small" for="<?= $k ?>"><?= e(__('proof.' . substr($k, 3))) ?> (FR)</label>
                            <input class="form-control form-control-sm<?= invalid($k) ?>" id="<?= $k ?>" name="<?= $k ?>" maxlength="120" value="<?= e($val($k)) ?>" placeholder="<?= e(\App\Core\Translator::get($ph, [], 'fr')) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="<?= $k ?>_ar"><?= e(__('proof.' . substr($k, 3))) ?> (AR)</label>
                            <input class="form-control form-control-sm<?= invalid($k . '_ar') ?>" id="<?= $k ?>_ar" name="<?= $k ?>_ar" maxlength="120" dir="rtl" value="<?= e($val($k . '_ar')) ?>" placeholder="<?= e(\App\Core\Translator::get($ph, [], 'ar')) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h3 class="h6 mt-4 mb-2"><?= e(__('proof.timing')) ?></h3>
                <div class="row g-2">
                    <?php foreach (SocialProof::TIMING as $k => [$def, $min, $max]): ?>
                        <div class="col-6 col-md-3">
                            <label class="form-label small" for="<?= $k ?>"><?= e(__('proof.' . substr($k, 3))) ?></label>
                            <input class="form-control form-control-sm<?= invalid($k) ?>" type="number" min="<?= $min ?>" max="<?= $max ?>" id="<?= $k ?>" name="<?= $k ?>" value="<?= e((string) old($k, (string) SocialProof::timing($k))) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>

                <h3 class="h6 mt-4 mb-2"><?= e(__('proof.display')) ?></h3>
                <div class="d-flex flex-wrap gap-3">
                    <?php foreach (array_keys(SocialProof::FLAGS) as $k): ?>
                        <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="<?= $k ?>" value="1" <?= SocialProof::flag($k) ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('proof.' . substr($k, 3))) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-bwa btn-sm mt-4" type="submit"><?= e(__('common.save')) ?></button>
            </div>
        </form>
    </div>

    <div class="col-xl-5">
        <div class="admin-card">
            <div class="card-header"><h2 class="mb-0"><i class="bi bi-eye me-1 text-gold"></i><?= e(__('proof.preview')) ?></h2></div>
            <div class="card-body">
                <p class="small text-muted-bwa"><?= e(__('proof.preview_help', ['orders' => $ordersCount, 'entries' => count(array_filter($entries, fn ($x) => (int) $x['is_active'] === 1))])) ?></p>
                <?php if ($preview === []): ?>
                    <div class="empty-state"><i class="bi bi-bag"></i><?= e(__('proof.preview_none')) ?></div>
                <?php else: ?>
                    <div class="sp-preview-list">
                        <?php foreach ($preview as $n): $line = $n['city'] !== '' ? str_replace(':city', $n['city'], SocialProof::template(true)) : SocialProof::template(false); ?>
                            <div class="sp-preview">
                                <?php if ($n['image'] !== ''): ?><img src="<?= e($n['image']) ?>" alt="" loading="lazy"><?php else: ?><span class="sp-noimg"><i class="bi bi-bag"></i></span><?php endif; ?>
                                <div><span class="d-block small text-muted-bwa"><?= e($line) ?></span><strong class="d-block small"><?= e($n['title']) ?></strong>
                                    <?php $meta = array_filter([$n['ago'], $n['via']]); if ($meta !== []): ?><span class="small text-success"><i class="bi bi-patch-check-fill me-1"></i><?= e(implode(' · ', $meta)) ?></span><?php endif; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mt-1" id="entries">
    <div class="col-xl-5">
        <form method="post" action="<?= e(route('admin.social_proof.store')) ?>" class="admin-card" novalidate>
            <?= csrf_field() ?>
            <div class="card-header"><h2 class="mb-0"><i class="bi bi-plus-circle me-1 text-gold"></i><?= e(__('proof.add')) ?></h2></div>
            <div class="card-body">
                <p class="small text-muted-bwa"><?= e(__('proof.add_help')) ?></p>
                <label class="form-label small" for="e-product"><?= e(__('proof.product')) ?></label>
                <select class="form-select form-select-sm<?= invalid('product_id') ?>" id="e-product" name="product_id" required>
                    <option value=""><?= e(__('proof.choose_product')) ?></option>
                    <?php foreach ($products as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= (string) old('product_id') === (string) $pr['id'] ? 'selected' : '' ?>><?= e((string) $pr['title']) ?></option><?php endforeach; ?>
                </select>
                <div class="row g-2 mt-1">
                    <div class="col-md-6">
                        <label class="form-label small" for="e-channel"><?= e(__('proof.channel')) ?></label>
                        <select class="form-select form-select-sm" id="e-channel" name="channel">
                            <?php foreach (SocialProof::CHANNELS as $c): ?><option value="<?= $c ?>" <?= old('channel', 'whatsapp') === $c ? 'selected' : '' ?>><?= e(__('proof.ch_' . $c)) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="e-city"><?= e(__('proof.city')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('city') ?>" id="e-city" name="city" maxlength="80" value="<?= e((string) old('city', '')) ?>" placeholder="Casablanca">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="e-date"><?= e(__('proof.sold_at')) ?></label>
                        <input class="form-control form-control-sm<?= invalid('sold_at') ?>" type="datetime-local" id="e-date" name="sold_at" max="<?= e($now) ?>" value="<?= e((string) old('sold_at', $now)) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="e-ref"><?= e(__('proof.reference')) ?></label>
                        <input class="form-control form-control-sm" id="e-ref" name="reference" maxlength="120" value="<?= e((string) old('reference', '')) ?>" placeholder="<?= e(__('proof.reference_ph')) ?>">
                    </div>
                </div>
                <label class="form-check mt-3 small"><input class="form-check-input<?= invalid('confirm_real') ?>" type="checkbox" name="confirm_real" value="1" required><span class="form-check-label"><?= e(__('proof.confirm_real')) ?></span></label>
                <button class="btn btn-bwa btn-sm mt-3" type="submit"><i class="bi bi-plus-lg me-1"></i><?= e(__('proof.add_btn')) ?></button>
            </div>
        </form>
    </div>
    <div class="col-xl-7">
        <div class="admin-card">
            <div class="card-header"><h2 class="mb-0"><?= e(__('proof.entries', ['n' => count($entries)])) ?></h2></div>
            <div class="card-body p-0">
                <?php if ($entries === []): ?>
                    <div class="empty-state p-4"><i class="bi bi-journal-plus"></i><?= e(__('proof.entries_none')) ?></div>
                <?php else: ?>
                    <div class="table-responsive"><table class="table table-sm align-middle mb-0 small">
                        <thead><tr><th><?= e(__('proof.sold_at')) ?></th><th><?= e(__('proof.product')) ?></th><th><?= e(__('proof.channel')) ?></th><th><?= e(__('proof.city')) ?></th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($entries as $en): $shown = (int) $en['is_active'] === 1 && (int) $en['product_active'] === 1 && $en['product_deleted'] === null && strtotime((string) $en['sold_at']) >= time() - SocialProof::days() * 86400; ?>
                            <tr class="<?= (int) $en['is_active'] === 1 ? '' : 'opacity-50' ?>">
                                <td class="text-nowrap"><?= e(format_date((string) $en['sold_at'], true)) ?><?php if ($shown): ?><span class="badge-status is-success ms-1"><?= e(__('proof.shown')) ?></span><?php endif; ?></td>
                                <td><?= e((string) $en['product_title']) ?><?php if ($en['reference']): ?><span class="d-block text-muted-bwa"><?= e((string) $en['reference']) ?></span><?php endif; ?></td>
                                <td><?= e(__('proof.ch_' . $en['channel'])) ?></td>
                                <td><?= e((string) ($en['city'] ?? '—')) ?></td>
                                <td class="text-end text-nowrap">
                                    <form method="post" action="<?= e(route('admin.social_proof.action', ['id' => $en['id']])) ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><button class="btn btn-sm btn-link" type="submit" title="<?= e(__((int) $en['is_active'] === 1 ? 'proof.hide' : 'proof.show_entry')) ?>" aria-label="<?= e(__((int) $en['is_active'] === 1 ? 'proof.hide' : 'proof.show_entry')) ?>"><i class="bi <?= (int) $en['is_active'] === 1 ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button></form>
                                    <form method="post" action="<?= e(route('admin.social_proof.action', ['id' => $en['id']])) ?>" class="d-inline" data-confirm="<?= e(__('common.confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="btn btn-sm btn-link text-danger" type="submit" aria-label="<?= e(__('common.delete')) ?>"><i class="bi bi-trash"></i></button></form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
