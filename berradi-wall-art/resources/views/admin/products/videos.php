<?php
/**
 * v2.5 Produits → Vidéos: add an uploaded video or a YouTube / Vimeo link, cover image, order, place in the gallery.
 *
 * @var array<string,mixed>       $p
 * @var list<array<string,mixed>> $videos
 * @var list<array<string,mixed>> $images
 */
use App\Services\Catalog\ProductMedia;

$max = ProductMedia::maxMb();
$full = count($videos) >= ProductMedia::MAX_VIDEOS;
$posterOf = function (array $v) use ($p): string {
    if ($v['poster_url'] !== '') {
        return $v['poster_url'];
    }
    return !empty($p['main_image']) ? upload_url((string) $p['main_image']) : '';
};
?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="admin-card">
            <div class="card-header"><h2><i class="bi bi-plus-circle me-1 text-gold"></i><?= e(__('media.add')) ?></h2></div>
            <div class="card-body">
                <?php if ($full): ?>
                    <div class="alert alert-light border small mb-0"><?= e(__('media.err_max', ['max' => ProductMedia::MAX_VIDEOS])) ?></div>
                <?php else: ?>
                    <form method="post" action="<?= e(route('admin.products.videos', ['id' => $p['id']])) ?>" enctype="multipart/form-data" novalidate data-video-form>
                        <?= csrf_field() ?>
                        <div class="btn-group w-100 mb-3" role="group" aria-label="<?= e(__('media.source')) ?>">
                            <input type="radio" class="btn-check" name="kind" value="file" id="vk-file" checked data-video-kind>
                            <label class="btn btn-outline-bwa btn-sm" for="vk-file"><i class="bi bi-upload me-1"></i><?= e(__('media.kind_file')) ?></label>
                            <input type="radio" class="btn-check" name="kind" value="link" id="vk-link" data-video-kind>
                            <label class="btn btn-outline-bwa btn-sm" for="vk-link"><i class="bi bi-youtube me-1"></i><?= e(__('media.kind_link')) ?></label>
                        </div>
                        <div data-video-for="file">
                            <label class="form-label small" for="v-file"><?= e(__('media.file')) ?></label>
                            <input class="form-control form-control-sm" type="file" name="video" id="v-file" accept="video/mp4,video/webm">
                            <div class="form-text"><?= e(__('media.file_help', ['max' => $max])) ?></div>
                            <?php if (ProductMedia::serverLimitMb() < (int) \App\Core\Config::get('uploads.video_max_mb', 40)): ?><div class="form-text text-warning-emphasis"><i class="bi bi-info-circle me-1"></i><?= e(__('media.server_limit', ['max' => ProductMedia::serverLimitMb()])) ?></div><?php endif; ?>
                            <label class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" name="autoplay" value="1"><span class="form-check-label small"><?= e(__('media.autoplay')) ?></span></label>
                        </div>
                        <div data-video-for="link" hidden>
                            <label class="form-label small" for="v-url"><?= e(__('media.link')) ?></label>
                            <input class="form-control form-control-sm" type="url" name="url" id="v-url" maxlength="255" dir="ltr" placeholder="https://www.youtube.com/watch?v=…">
                            <div class="form-text"><?= e(__('media.link_help')) ?></div>
                        </div>
                        <label class="form-label small mt-3" for="v-title"><?= e(__('media.title')) ?></label>
                        <input class="form-control form-control-sm" name="title" id="v-title" maxlength="150" placeholder="<?= e(__('media.title_ph')) ?>">
                        <label class="form-label small mt-3" for="v-poster"><?= e(__('media.poster')) ?></label>
                        <input class="form-control form-control-sm" type="file" name="poster" id="v-poster" accept="image/jpeg,image/png,image/webp">
                        <div class="form-text"><?= e(__('media.poster_help')) ?></div>
                        <button class="btn btn-bwa btn-sm mt-3" type="submit"><i class="bi bi-plus-lg me-1"></i><?= e(__('media.add_btn')) ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="<?= e(route('admin.products.videos.position', ['id' => $p['id']])) ?>" class="admin-card mt-3">
            <?= csrf_field() ?>
            <div class="card-body">
                <label class="form-label small fw-semibold" for="v-pos"><?= e(__('media.position')) ?></label>
                <div class="d-flex gap-2">
                    <select class="form-select form-select-sm" name="video_position" id="v-pos">
                        <?php foreach (ProductMedia::POSITIONS as $pos): ?><option value="<?= $pos ?>" <?= ($p['video_position'] ?? 'second') === $pos ? 'selected' : '' ?>><?= e(__('media.pos_' . $pos)) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-sm btn-outline-bwa" type="submit"><?= e(__('common.save')) ?></button>
                </div>
            </div>
        </form>
    </div>

    <div class="col-lg-7">
        <div class="admin-card">
            <div class="card-header"><h2><?= e(__('media.list', ['n' => count($videos), 'max' => ProductMedia::MAX_VIDEOS])) ?></h2></div>
            <div class="card-body">
                <?php if ($videos === []): ?>
                    <div class="empty-state"><i class="bi bi-camera-reels"></i><?= e(__('media.none')) ?></div>
                <?php else: ?>
                    <div class="video-admin-list">
                        <?php foreach ($videos as $i => $v): $poster = $posterOf($v); ?>
                            <div class="vrow">
                                <div class="vthumb"<?= $poster !== '' ? '' : ' data-empty' ?>>
                                    <?php if ($poster !== ''): ?><img src="<?= e($poster) ?>" alt="" loading="lazy"><?php endif; ?>
                                    <span class="vplay"><i class="bi bi-play-fill"></i></span>
                                    <span class="vkind"><?= e($v['provider'] === 'file' ? strtoupper(pathinfo((string) $v['path'], PATHINFO_EXTENSION)) : ($v['provider'] === 'youtube' ? 'YouTube' : 'Vimeo')) ?></span>
                                </div>
                                <form method="post" action="<?= e(route('admin.products.video', ['id' => $p['id'], 'videoId' => $v['id']])) ?>" class="vmeta">
                                    <?= csrf_field() ?><input type="hidden" name="do" value="save">
                                    <input class="form-control form-control-sm" name="title" value="<?= e((string) $v['title']) ?>" maxlength="150" placeholder="<?= e(__('media.title_ph')) ?>" aria-label="<?= e(__('media.title')) ?>">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                                        <?php if ($v['provider'] === 'file'): ?>
                                            <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" name="autoplay" value="1" <?= (int) $v['autoplay'] ? 'checked' : '' ?>><span class="form-check-label small"><?= e(__('media.autoplay_short')) ?></span></label>
                                        <?php else: ?>
                                            <a class="small text-truncate" href="<?= e((string) $v['url']) ?>" target="_blank" rel="noopener noreferrer" dir="ltr" style="max-width:220px"><?= e((string) $v['url']) ?></a>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-outline-bwa ms-auto" type="submit"><?= e(__('common.save')) ?></button>
                                    </div>
                                </form>
                                <div class="vactions">
                                    <?php foreach ([['up', 'bi-arrow-up', __('admin.move_up'), $i > 0], ['down', 'bi-arrow-down', __('admin.move_down'), $i < count($videos) - 1], ['delete', 'bi-trash', __('account.delete_now'), true]] as [$do, $icon, $label, $show]): if (!$show) continue; ?>
                                        <form method="post" action="<?= e(route('admin.products.video', ['id' => $p['id'], 'videoId' => $v['id']])) ?>" <?= $do === 'delete' ? 'data-confirm="' . e(__('common.confirm_delete')) . '"' : '' ?>>
                                            <?= csrf_field() ?><input type="hidden" name="do" value="<?= $do ?>">
                                            <button type="submit" class="btn btn-sm btn-link<?= $do === 'delete' ? ' text-danger' : '' ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"><i class="bi <?= $icon ?>"></i></button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <p class="small text-muted-bwa mt-3 mb-0"><i class="bi bi-shield-check me-1"></i><?= e(__('media.privacy_note')) ?></p>
            </div>
        </div>
    </div>
</div>
