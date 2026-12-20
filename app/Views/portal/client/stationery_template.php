<?php
/** Espace client — commande d'un modèle avec aperçu à ses coordonnées. @var array $t @var array $type @var array $perm @var array $profiles */
$ar = \App\Core\Lang::dir() === 'rtl';
$fields = array_filter($t['layout']['fields'] ?? [], static fn($f) => !empty($f['portal']));
$sides = (int) ($t['layout']['page']['sides'] ?? 1);
$base = url('client/papeterie/t/' . $t['id'] . '/preview');
?>
<div class="op-title"><div><h1><?= e($ar && $t['name_ar'] ? $t['name_ar'] : $t['name']) ?></h1><p><?= e($ar && $type['name_ar'] ? $type['name_ar'] : $type['name']) ?> · <?= e((float) $t['layout']['page']['w'] . ' × ' . (float) $t['layout']['page']['h']) ?> mm</p></div>
  <a class="btn btn-outline-secondary" href="<?= e(url('client/papeterie')) ?>"><i class="bi bi-arrow-left"></i> <?= e(t('st.c.back')) ?></a></div>
<div class="row g-3">
  <div class="col-lg-7"><div class="op-card">
    <?php if ($sides > 1): ?><div class="btn-group btn-group-sm mb-2" id="stSide"><button type="button" class="btn btn-outline-secondary active" data-side="0"><?= e(t('st.recto')) ?></button><button type="button" class="btn btn-outline-secondary" data-side="1"><?= e(t('st.verso')) ?></button></div><?php endif; ?>
    <div class="border rounded bg-white p-2 text-center"><img id="stPrev" src="<?= e($base) ?>" alt="<?= e(t('st.preview')) ?>" style="max-width:100%;max-height:70vh"></div>
    <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> <?= e(t('st.c.preview_help')) ?></p></div></div>
  <div class="col-lg-5"><form class="op-card" id="stOrder" method="post" action="<?= e(url('client/papeterie/request')) ?>"><?= csrf_field() ?>
    <input type="hidden" name="kind" value="template"><input type="hidden" name="template_id" value="<?= (int) $t['id'] ?>">
    <h2><i class="bi bi-cart-plus"></i> <?= e(t('st.c.order_title')) ?></h2>
    <?php if (count($profiles) > 1): ?><label class="form-label small"><?= e(t('st.profile')) ?></label><select class="form-select mb-2" name="profile_id" data-prev="profile"><?php foreach ($profiles as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['label']) ?></option><?php endforeach; ?></select>
    <?php elseif ($profiles): ?><input type="hidden" name="profile_id" value="<?= (int) $profiles[0]['id'] ?>"><?php endif; ?>
    <?php foreach ($fields as $k => $f): ?><label class="form-label small"><?= e($ar && $f['label_ar'] !== '' ? $f['label_ar'] : ($f['label'] ?: $k)) ?></label><input class="form-control mb-2" dir="auto" name="fields[<?= e($k) ?>]" data-prev="f_<?= e($k) ?>" maxlength="500" value="<?= e((string) $f['default']) ?>"><?php endforeach; ?>
    <label class="form-label small"><?= e(t('st.qty')) ?></label><input class="form-control mb-2" type="number" name="quantity" min="1" value="<?= (int) ($type['default_qty'] ?: 500) ?>" required>
    <label class="form-label small"><?= e(t('st.notes')) ?></label><textarea class="form-control mb-2" name="notes" rows="3" maxlength="2000"></textarea>
    <?php if (!$profiles): ?><div class="alert alert-info small py-2"><?= e(t('st.c.no_profile')) ?></div><?php endif; ?>
    <button class="btn op-btn-brand w-100" <?= $perm['can_order'] ? '' : 'disabled' ?>><i class="bi bi-send"></i> <?= e(t('st.c.send')) ?></button>
    <p class="small text-body-secondary mt-2 mb-0"><?= e(t('st.c.order_help')) ?></p>
  </form></div>
</div>
<script>
(() => {
  const img = document.getElementById('stPrev'), form = document.getElementById('stOrder'), base = <?= json_encode($base) ?>;
  let side = 0, timer;
  const refresh = () => {
    const q = new URLSearchParams({ side: String(side) });
    form.querySelectorAll('[data-prev]').forEach(el => q.set(el.dataset.prev, el.value));
    img.src = base + (base.includes('?') ? '&' : '?') + q.toString();
  };
  form.addEventListener('input', e => { if (e.target.dataset.prev) { clearTimeout(timer); timer = setTimeout(refresh, 450); } });
  form.addEventListener('change', e => { if (e.target.dataset.prev) refresh(); });
  document.querySelectorAll('#stSide [data-side]').forEach(b => b.addEventListener('click', () => {
    side = +b.dataset.side; document.querySelectorAll('#stSide .btn').forEach(x => x.classList.toggle('active', x === b)); refresh();
  }));
})();
</script>
