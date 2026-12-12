<?php
/**
 * v2.7 Ventes → Chat en direct.
 *
 * @var string $filter
 * @var list<array<string,mixed>> $list
 * @var array<string,mixed>|null $conv
 * @var list<array<string,mixed>> $messages
 */
$this->layout('layouts/admin', ['title' => $title]);
use App\Services\Chat\LiveChat;

$tab = (string) (\App\Core\Request::current()?->query('tab') ?? '');
$val = fn (string $k, string $def = '') => (string) old($k, (string) setting($k, $def));
$quick = LiveChat::quickReplies();
?>
<?php if (errors() !== []): ?><div class="alert alert-danger"><?php foreach (errors() as $m): ?><div><?= e(is_array($m) ? (string) ($m[0] ?? '') : (string) $m) ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <ul class="nav nav-pills small">
        <li class="nav-item"><a class="nav-link<?= $tab !== 'settings' ? ' active' : '' ?>" href="<?= e(route('admin.chat')) ?>"><i class="bi bi-inbox me-1"></i><?= e(__('chat.inbox')) ?></a></li>
        <li class="nav-item"><a class="nav-link<?= $tab === 'settings' ? ' active' : '' ?>" href="<?= e(route('admin.chat')) ?>?tab=settings"><i class="bi bi-gear me-1"></i><?= e(__('chat.settings')) ?></a></li>
    </ul>
    <span class="ms-auto small <?= LiveChat::enabled() ? 'text-success' : 'text-muted-bwa' ?>"><i class="bi bi-circle-fill me-1" style="font-size:.6rem"></i><?= e(__(LiveChat::enabled() ? 'chat.is_on' : 'chat.is_off')) ?></span>
</div>

<?php if ($tab === 'settings'): ?>
    <form method="post" action="<?= e(route('admin.chat.settings')) ?>" class="admin-card" novalidate>
        <?= csrf_field() ?>
        <div class="card-body">
            <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="chat_enabled" value="1" <?= LiveChat::enabled() ? 'checked' : '' ?>><span class="form-check-label fw-semibold"><?= e(__('chat.enable')) ?></span></label>
            <p class="small text-muted-bwa"><?= e(__('chat.enable_help')) ?></p>
            <div class="row g-3">
                <?php foreach (['title' => 60, 'welcome' => 300, 'offline' => 300] as $k => $max): ?>
                    <div class="col-md-6">
                        <label class="form-label small" for="c-<?= $k ?>"><?= e(__('chat.set_' . $k)) ?> (FR)</label>
                        <?php if ($max > 60): ?><textarea class="form-control form-control-sm" rows="2" id="c-<?= $k ?>" name="chat_<?= $k ?>" maxlength="<?= $max ?>" placeholder="<?= e(\App\Core\Translator::get('chat.default_' . $k, [], 'fr')) ?>"><?= e($val('chat_' . $k)) ?></textarea>
                        <?php else: ?><input class="form-control form-control-sm" id="c-<?= $k ?>" name="chat_<?= $k ?>" maxlength="<?= $max ?>" value="<?= e($val('chat_' . $k)) ?>" placeholder="<?= e(\App\Core\Translator::get('chat.default_' . $k, [], 'fr')) ?>"><?php endif; ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small" for="c-<?= $k ?>-ar"><?= e(__('chat.set_' . $k)) ?> (AR)</label>
                        <?php if ($max > 60): ?><textarea class="form-control form-control-sm" rows="2" dir="rtl" id="c-<?= $k ?>-ar" name="chat_<?= $k ?>_ar" maxlength="<?= $max ?>" placeholder="<?= e(\App\Core\Translator::get('chat.default_' . $k, [], 'ar')) ?>"><?= e($val('chat_' . $k . '_ar')) ?></textarea>
                        <?php else: ?><input class="form-control form-control-sm" dir="rtl" id="c-<?= $k ?>-ar" name="chat_<?= $k ?>_ar" maxlength="<?= $max ?>" value="<?= e($val('chat_' . $k . '_ar')) ?>" placeholder="<?= e(\App\Core\Translator::get('chat.default_' . $k, [], 'ar')) ?>"><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="col-md-6">
                    <label class="form-label small" for="c-ask"><?= e(__('chat.ask_contact')) ?></label>
                    <select class="form-select form-select-sm" id="c-ask" name="chat_ask_contact">
                        <?php foreach (LiveChat::CONTACT_MODES as $m): ?><option value="<?= $m ?>" <?= LiveChat::contactMode() === $m ? 'selected' : '' ?>><?= e(__('chat.ask_' . $m)) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small" for="c-ret"><?= e(__('chat.retention')) ?></label>
                    <input class="form-control form-control-sm<?= invalid('chat_retention_days') ?>" type="number" min="30" max="730" id="c-ret" name="chat_retention_days" value="<?= e((string) old('chat_retention_days', (string) LiveChat::retentionDays())) ?>">
                    <div class="form-text"><?= e(__('chat.retention_help')) ?></div>
                </div>
                <div class="col-12">
                    <label class="form-label small" for="c-quick"><?= e(__('chat.quick_replies')) ?></label>
                    <textarea class="form-control form-control-sm" rows="4" id="c-quick" name="chat_quick_replies" maxlength="3000" placeholder="<?= e(__('chat.quick_replies_ph')) ?>"><?= e($val('chat_quick_replies')) ?></textarea>
                    <div class="form-text"><?= e(__('chat.quick_replies_help')) ?></div>
                </div>
            </div>
            <button class="btn btn-bwa mt-3" type="submit"><?= e(__('common.save')) ?></button>
        </div>
    </form>
<?php else: ?>
    <div class="chat-inbox" data-chat-inbox data-poll-url="<?= e(route('admin.chat.poll')) ?>" data-filter="<?= e($filter) ?>" data-id="<?= $conv !== null ? (int) $conv['id'] : 0 ?>"
         data-after="<?= $messages !== [] ? (int) end($messages)['id'] : 0 ?>" data-csrf="<?= e(csrf_token()) ?>" data-base="<?= e(route('admin.chat')) ?>" data-visitor="<?= e(__('chat.visitor')) ?>" data-t-error="<?= e(__('chat.err_network')) ?>">
        <aside class="chat-list admin-card">
            <div class="chat-filters">
                <?php foreach (\App\Controllers\Admin\ChatController::FILTERS as $f): ?>
                    <a class="<?= $filter === $f ? 'active' : '' ?>" href="<?= e(route('admin.chat')) ?>?filter=<?= $f ?>"><?= e(__('chat.filter_' . $f)) ?> <small><?= (int) ($f === 'all' ? ($counts['total'] ?? 0) : ($counts[$f] ?? 0)) ?></small></a>
                <?php endforeach; ?>
            </div>
            <div class="chat-list-items" data-chat-list>
                <?php if ($list === []): ?><div class="empty-state p-4 small"><i class="bi bi-chat-square"></i><?= e(__('chat.none')) ?></div><?php endif; ?>
                <?php foreach ($list as $c): ?>
                    <a class="chat-item<?= $conv !== null && (int) $conv['id'] === (int) $c['id'] ? ' active' : '' ?><?= (int) $c['unread_staff'] > 0 ? ' unread' : '' ?>" href="<?= e(route('admin.chat')) ?>?filter=<?= e($filter) ?>&amp;id=<?= (int) $c['id'] ?>">
                        <span class="ci-top"><strong><?= e((string) ($c['name'] ?: __('chat.visitor') . ' #' . $c['id'])) ?></strong><small><?= $c['last_message_at'] ? e(format_date((string) $c['last_message_at'], true)) : '' ?></small></span>
                        <span class="ci-last"><?= e(mb_substr((string) ($c['last_body'] ?? ''), 0, 90)) ?></span>
                        <?php if ((int) $c['unread_staff'] > 0): ?><span class="ci-badge"><?= (int) $c['unread_staff'] ?></span><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>
        <section class="chat-thread admin-card">
            <?php if ($conv === null): ?>
                <div class="empty-state p-5"><i class="bi bi-chat-dots"></i><?= e(__('chat.pick')) ?><?php if (!LiveChat::enabled()): ?><br><a class="small" href="<?= e(route('admin.chat')) ?>?tab=settings"><?= e(__('chat.turn_on')) ?></a><?php endif; ?></div>
            <?php else: ?>
                <header class="chat-thread-head">
                    <div>
                        <strong><?= e((string) ($conv['name'] ?: __('chat.visitor') . ' #' . $conv['id'])) ?></strong>
                        <span class="small text-muted-bwa d-block">
                            <?php if ($conv['contact']): ?><span dir="ltr"><?= e((string) $conv['contact']) ?></span> · <?php endif; ?>
                            <?= e(strtoupper((string) $conv['locale'])) ?> · <?= e(__('chat.started_at', ['date' => format_date((string) $conv['created_at'], true)])) ?>
                            <?php if ($conv['page']): ?> · <a href="<?= e(url(ltrim((string) $conv['page'], '/'))) ?>" target="_blank" rel="noopener"><?= e(mb_strimwidth((string) $conv['page'], 0, 40, '…')) ?></a><?php endif; ?>
                        </span>
                    </div>
                    <div class="d-flex gap-1 ms-auto">
                        <?php if ($customer !== null): ?><a class="btn btn-sm btn-outline-bwa" href="<?= e(route('admin.customers.show', ['id' => $customer['id']])) ?>"><i class="bi bi-person"></i> <?= e(__('chat.customer')) ?></a><?php endif; ?>
                        <?php foreach (['close' => ['bi-check2-circle', $conv['status'] === 'open'], 'open' => ['bi-arrow-counterclockwise', $conv['status'] === 'closed'], 'delete' => ['bi-trash', true]] as $do => [$icon, $show]): if (!$show) continue; ?>
                            <form method="post" action="<?= e(route('admin.chat.action', ['id' => $conv['id']])) ?>"<?= $do === 'delete' ? ' data-confirm="' . e(__('common.confirm_delete')) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="do" value="<?= $do ?>"><button class="btn btn-sm <?= $do === 'delete' ? 'btn-outline-danger' : 'btn-outline-bwa' ?>" type="submit"><i class="bi <?= $icon ?>"></i> <?= e(__('chat.do_' . $do)) ?></button></form>
                        <?php endforeach; ?>
                    </div>
                </header>
                <?php if ($orders !== []): ?>
                    <div class="chat-orders small"><?= e(__('chat.orders')) ?>: <?php foreach ($orders as $o): ?><a href="<?= e(route('admin.orders.show', ['id' => $o['id']])) ?>"><?= e((string) $o['order_number']) ?></a> <span class="text-muted-bwa">(<?= e(__('orders.status_' . $o['status'])) ?>)</span> <?php endforeach; ?></div>
                <?php endif; ?>
                <div class="chat-messages" data-chat-messages aria-live="polite">
                    <?php foreach ($messages as $m): ?>
                        <div class="chat-msg <?= e($m['from']) ?>" data-id="<?= (int) $m['id'] ?>"><span class="chat-text"><?= e($m['text']) ?></span><time><?= e($m['time']) ?><?= $m['author'] !== '' ? ' · ' . e($m['author']) : '' ?></time></div>
                    <?php endforeach; ?>
                </div>
                <form method="post" action="<?= e(route('admin.chat.reply', ['id' => $conv['id']])) ?>" class="chat-reply" data-chat-reply>
                    <?= csrf_field() ?>
                    <?php if ($quick !== []): ?>
                        <div class="chat-quick"><?php foreach ($quick as $q): ?><button type="button" class="btn btn-sm btn-light border" data-quick="<?= e($q) ?>"><?= e(mb_strimwidth($q, 0, 40, '…')) ?></button><?php endforeach; ?></div>
                    <?php endif; ?>
                    <div class="d-flex gap-2 align-items-end">
                        <textarea class="form-control" name="message" rows="2" maxlength="<?= LiveChat::MAX_LENGTH ?>" placeholder="<?= e(__('chat.reply_ph')) ?>" required></textarea>
                        <button class="btn btn-bwa" type="submit"><i class="bi bi-send"></i><span class="d-none d-md-inline ms-1"><?= e(__('chat.send')) ?></span></button>
                    </div>
                    <p class="small text-danger mb-0 mt-1" data-chat-reply-error hidden></p>
                </form>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
