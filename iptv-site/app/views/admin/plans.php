<?php defined('APP') || exit; $blank = ['id' => '', 'name' => '', 'months' => 1, 'price' => '', 'baseline_monthly' => '', 'connections' => 1, 'package_id' => '', 'features' => '', 'badge' => '', 'featured' => 0, 'sort' => 0, 'active' => 1]; ?>
<div class="a-title"><div><h1>Plans & prices</h1><p>Each order keeps a snapshot of the plan, so editing never changes past orders.</p></div>
    <form method="post" action="<?= e(url('admin/provider')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="back" value="plans"><button class="btn btn-ghost btn-sm" name="do" value="packages"><?= icon('refresh', 16) ?> Load MegaOTT packages</button></form></div>
<?php if (!$packages) : ?><p class="a-alert">No MegaOTT packages loaded. Add your token in Settings → MegaOTT, then click “Load MegaOTT packages”. Plans without a package go to staff review after payment.</p><?php endif; ?>
<div class="plan-admin">
<?php foreach (array_merge($plans, [$blank]) as $p) : ?>
    <form class="a-card form" method="post" action="<?= e(url('admin/plans')) ?>"><?= App\Csrf::field() ?><input type="hidden" name="id" value="<?= e($p['id']) ?>">
        <h2><?= $p['id'] ? e($p['name']) : 'Add a plan' ?><?php if ($p['id'] && !$p['active']) : ?> <span class="pill pill-muted">hidden</span><?php endif; ?></h2>
        <div class="row3"><label>Name<input name="name" value="<?= e($p['name']) ?>" required></label><label>Months<input type="number" name="months" min="1" value="<?= (int) $p['months'] ?>"></label><label>Price (<?= e(setting('currency', 'USD')) ?>)<input type="number" step="0.01" min="0.01" name="price" value="<?= e($p['price']) ?>" required></label></div>
        <div class="row3"><label>Connections<input type="number" name="connections" min="1" value="<?= (int) $p['connections'] ?>"></label><label>Badge<input name="badge" value="<?= e($p['badge']) ?>" placeholder="Best value"></label><label>Baseline / month <small>(for “Save %”)</small><input type="number" step="0.01" name="baseline" value="<?= e($p['baseline_monthly']) ?>"></label></div>
        <label>MegaOTT package
            <?php if ($packages) : ?><select name="package_id"><option value="">— not mapped (manual) —</option><?php foreach ($packages as $id => $name) : ?><option value="<?= e($id) ?>"<?= (string) $p['package_id'] === (string) $id ? ' selected' : '' ?>><?= e($id . ' · ' . $name) ?></option><?php endforeach; ?></select>
            <?php else : ?><input name="package_id" value="<?= e($p['package_id']) ?>" inputmode="numeric" placeholder="Package ID"><?php endif; ?>
        </label>
        <label>Features (one per line)<textarea name="features" rows="3"><?= e($p['features']) ?></textarea></label>
        <div class="row3 checks-row"><label class="check"><input type="checkbox" name="featured" value="1"<?= $p['featured'] ? ' checked' : '' ?>> Featured</label><label class="check"><input type="checkbox" name="active" value="1"<?= $p['active'] ? ' checked' : '' ?>> Visible</label><label>Order<input type="number" name="sort" value="<?= (int) $p['sort'] ?>"></label></div>
        <div class="btn-row"><button class="btn btn-primary btn-sm"><?= $p['id'] ? 'Save' : 'Add plan' ?></button><?php if ($p['id'] && $p['active']) : ?><button class="btn btn-ghost btn-sm" name="do" value="delete" formnovalidate>Hide</button><?php endif; ?></div>
    </form>
<?php endforeach; ?>
</div>
