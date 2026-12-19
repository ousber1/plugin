<?php defined('APP') || exit;
$tabs = ['dashboard' => 'Dashboard & sidebar', 'apps' => 'Apps & Guides', 'plans' => 'Plans & Billing page'];
$tab  = isset($tabs[$tab]) ? $tab : 'dashboard';
$v    = static fn($x) => e((string) $x);
$iconSelect = static function (string $name, string $cur): string {
    $o = '';
    foreach (App\Portal::ICONS as $i) {
        $o .= '<option' . ($i === $cur ? ' selected' : '') . '>' . $i . '</option>';
    }
    return '<select name="' . e($name) . '">' . $o . '</select>';
};
/**
 * Repeater: $fields = [key => [label, type(text|textarea|icon|url), wide?]].
 */
$repeater = static function (string $list, array $rows, array $fields, string $addLabel) use ($iconSelect): string {
    $row = static function (string $idx, array $r) use ($list, $fields, $iconSelect): string {
        $h = '<div class="rp-row" data-rp-row><div class="rp-fields">';
        foreach ($fields as $k => [$label, $type, $wide]) {
            $n = "p[$list][$idx][$k]";
            $val = (string) ($r[$k] ?? '');
            $in = match ($type) {
                'textarea' => '<textarea name="' . e($n) . '" rows="4">' . e($val) . '</textarea>',
                'icon' => $iconSelect($n, $val),
                default => '<input name="' . e($n) . '" value="' . e($val) . '"' . ($type === 'url' ? ' type="text" inputmode="url" placeholder="https://…"' : '') . '>',
            };
            $h .= '<label' . ($wide ? ' class="wide"' : '') . '>' . e($label) . $in . '</label>';
        }
        return $h . '</div><div class="rp-tools"><button type="button" class="btn btn-ghost btn-sm" data-rp-up aria-label="Move up">↑</button><button type="button" class="btn btn-ghost btn-sm" data-rp-down aria-label="Move down">↓</button><button type="button" class="btn btn-ghost btn-sm" data-rp-del>Remove</button></div></div>';
    };
    $out = '<div class="rp" data-rp>';
    foreach (array_values($rows) as $i => $r) {
        $out .= $row((string) $i, $r);
    }
    $out .= '<template data-rp-tpl>' . $row('__i__', []) . '</template><button type="button" class="btn btn-ghost btn-sm" data-rp-add>+ ' . e($addLabel) . '</button></div>';
    return $out;
};
?>
<div class="a-title"><div><h1>Customer portal</h1><p>Texts, notices, app downloads and guides your customers see after they sign in.</p></div>
    <div class="a-title-actions"><a class="btn btn-ghost" href="<?= e(url('account')) ?>" target="_blank" rel="noopener">Open portal ↗</a></div></div>
<nav class="a-tabs"><?php foreach ($tabs as $k => $l) : ?><a href="<?= e(url('admin/portal?tab=' . $k)) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?></nav>

<form class="form portal-form" method="post" action="<?= e(url('admin/portal')) ?>">
<?= App\Csrf::field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>">

<?php if ($tab === 'dashboard') : ?>
<div class="a-grid">
    <section class="a-card">
        <h2>Dashboard notice</h2>
        <p class="muted small">Shown at the top of the dashboard. Customers can dismiss it; changing the text shows it again.</p>
        <label class="check"><input type="checkbox" name="p[notice][on]" value="1"<?= $P['notice']['on'] === '1' ? ' checked' : '' ?>> Show the notice</label>
        <label>Title<input name="p[notice][title]" value="<?= $v($P['notice']['title']) ?>" maxlength="120"></label>
        <label>Text<textarea name="p[notice][text]" rows="3" maxlength="600"><?= $v($P['notice']['text']) ?></textarea></label>
    </section>
    <section class="a-card">
        <h2>Start Watching</h2>
        <p class="muted small">Link to an authorised web player you operate. Leave empty to show “Soon”. Only customers with an active account can open it.</p>
        <label>Web player URL<input name="p[web_player_url]" value="<?= $v($P['web_player_url']) ?>" placeholder="https://…"></label>
        <h2>Sidebar cards</h2>
        <label class="check"><input type="checkbox" name="p[sidebar_ref_on]" value="1"<?= $P['sidebar_ref_on'] === '1' ? ' checked' : '' ?>> “Get free days — Refer a friend” card</label>
        <label class="check"><input type="checkbox" name="p[sidebar_gift_on]" value="1"<?= $P['sidebar_gift_on'] === '1' ? ' checked' : '' ?>> “Gift a Subscription” card</label>
        <p class="muted small">Reward days per referral are set in Settings → General.</p>
    </section>
    <section class="a-card">
        <h2>Gifts & support</h2>
        <label>Gift codes are valid for (days)<input type="number" name="p[gift_days_valid]" min="7" max="1095" value="<?= $v($P['gift_days_valid']) ?>"></label>
        <label>Ticket categories <small class="muted">one per line</small><textarea name="ticket_categories" rows="6"><?= $v($cats) ?></textarea></label>
    </section>
</div>
<?php elseif ($tab === 'apps') : $R = $P['release']; ?>
<div class="a-grid">
    <section class="a-card span2">
        <h2>App release banner</h2>
        <label class="check"><input type="checkbox" name="p[release][on]" value="1"<?= $R['on'] === '1' ? ' checked' : '' ?>> Show the banner at the top of Apps & Guides</label>
        <div class="row2"><label>Version<input name="p[release][version]" value="<?= $v($R['version']) ?>" placeholder="1.0.0"></label><label>Badge text<input name="p[release][badge]" value="<?= $v($R['badge']) ?>" placeholder="Now available"></label></div>
        <div class="row2"><label>Title <small class="muted">{site} = site name</small><input name="p[release][title]" value="<?= $v($R['title']) ?>"></label><label>Tagline<input name="p[release][tagline]" value="<?= $v($R['tagline']) ?>"></label></div>
        <label>Description<textarea name="p[release][text]" rows="3"><?= $v($R['text']) ?></textarea></label>
        <h3>Three numbers</h3>
        <div class="row3"><?php for ($i = 0; $i < 3; $i++) : $s = $R['stats'][$i] ?? ['label' => '', 'value' => '']; ?><div><label>Label<input name="p[release][stats][<?= $i ?>][label]" value="<?= $v($s['label']) ?>"></label><label>Value<input name="p[release][stats][<?= $i ?>][value]" value="<?= $v($s['value']) ?>"></label></div><?php endfor; ?></div>
        <h3>QR code</h3>
        <p class="muted small">Generated in the browser from a public download or guide page. Never use a link that contains login details.</p>
        <div class="row2"><label>QR link<input name="p[release][qr_url]" value="<?= $v($R['qr_url']) ?>" placeholder="https://your-domain.com/download"></label><label>Caption<input name="p[release][qr_caption]" value="<?= $v($R['qr_caption']) ?>"></label></div>
    </section>
    <section class="a-card">
        <h2>Login help box</h2>
        <label>Title<input name="p[login_note][title]" value="<?= $v($P['login_note']['title']) ?>"></label>
        <label>Text<textarea name="p[login_note][text]" rows="5"><?= $v($P['login_note']['text']) ?></textarea></label>
        <label>“Available on” line<textarea name="p[available]" rows="2"><?= $v($P['available']) ?></textarea></label>
    </section>
    <section class="a-card span3">
        <h2>Devices</h2>
        <p class="muted small">One tab per device. Steps: one per line, use **double stars** for bold. If you add a downloader code it is shown with a copy button, also under the first step that mentions “code”. Only add download links you are allowed to distribute.</p>
        <?= $repeater('devices', $P['devices'], ['name' => ['Tab name', 'text', false], 'icon' => ['Icon', 'icon', false], 'subtitle' => ['Subtitle', 'text', false], 'code' => ['Downloader code', 'text', false], 'url' => ['Download URL', 'url', false], 'store_url' => ['App store URL', 'url', false], 'prev_label' => ['Previous version label', 'text', false], 'prev_url' => ['Previous version URL', 'url', false], 'steps' => ['Steps (one per line)', 'textarea', true]], 'Add device') ?>
    </section>
    <section class="a-card span3">
        <h2>What's new</h2>
        <?= $repeater('whats_new', $P['whats_new'], ['icon' => ['Icon', 'icon', false], 'title' => ['Title', 'text', false], 'text' => ['Text', 'text', true]], 'Add item') ?>
    </section>
    <section class="a-card span3">
        <h2>Other players</h2>
        <label>Warning text<textarea name="p[players_note]" rows="2"><?= $v($P['players_note']) ?></textarea></label>
        <?= $repeater('players', $P['players'], ['name' => ['Name', 'text', false], 'abbr' => ['Letters (2–3)', 'text', false], 'status' => ['Small text', 'text', false], 'url' => ['Guide URL (optional)', 'url', false]], 'Add player') ?>
    </section>
</div>
<?php else : ?>
<div class="a-grid">
    <section class="a-card span3">
        <h2>What's included</h2>
        <div class="row2"><label>Title<input name="p[included_title]" value="<?= $v($P['included_title']) ?>"></label><label>Subtitle<input name="p[included_sub]" value="<?= $v($P['included_sub']) ?>"></label></div>
        <?= $repeater('included', $P['included'], ['title' => ['Feature', 'text', false], 'text' => ['Short description', 'text', true]], 'Add feature') ?>
    </section>
    <section class="a-card span2">
        <h2>Secure payment box</h2>
        <label>Title<input name="p[secure_title]" value="<?= $v($P['secure_title']) ?>"></label>
        <label>Text<textarea name="p[secure_text]" rows="4"><?= $v($P['secure_text']) ?></textarea></label>
    </section>
    <section class="a-card span3">
        <h2>Payment guides</h2>
        <label>Section title<input name="p[guides_title]" value="<?= $v($P['guides_title']) ?>"></label>
        <?= $repeater('guides', $P['guides'], ['name' => ['Name', 'text', false], 'icon' => ['Icon', 'icon', false], 'url' => ['Guide URL', 'url', true]], 'Add guide') ?>
    </section>
</div>
<?php endif; ?>
<div class="sticky-save"><button class="btn btn-primary">Save changes</button></div>
</form>
<script src="<?= e(asset('js/admin-portal.js')) ?>" defer></script>
