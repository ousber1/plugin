<?php
/** Fournisseurs d'IA : clés (chiffrées, jamais réaffichées), test de connexion, disponibilité, modèles et tarifs. Variables : $providers, $operations, $costModes */
use App\Core\Lang;
$stClass = ['ok' => 'success', 'error' => 'danger', 'unknown' => 'secondary'];
?>
<div class="ai-app" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php \App\Core\View::partial('ai_head', ['icon' => 'bi-plug', 'title' => t('ai.menu.providers'), 'sub' => t('ai.prov.sub'), 'back' => 'ai/providers']); ?>
<div class="alert alert-info small"><i class="bi bi-shield-lock"></i> <?= e(t('ai.prov.security')) ?></div>
<div class="vstack gap-3">
<?php foreach ($providers as $pr): ?>
  <section class="card" id="prov-<?= e($pr['code']) ?>">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><h2 class="h6 fw-bold mb-0"><?= e($pr['name']) ?> <span class="badge text-bg-<?= $stClass[$pr['status']] ?? 'secondary' ?>" data-prov-status><?= e(t('ai.prov.status.' . $pr['status'])) ?></span>
        <?= $pr['is_active'] ? '<span class="badge text-bg-dark">' . e(t('ai.prov.active')) . '</span>' : '<span class="badge text-bg-light border">' . e(t('ai.prov.inactive')) . '</span>' ?></h2>
        <div class="small text-body-secondary"><?= e(implode(' · ', array_map(static fn ($o) => t('ai.op.' . $o), $pr['operations']))) ?></div></div>
      <div class="small text-body-secondary text-end">
        <?php if ($pr['last_check_at']): ?><?= e(t('ai.prov.checked', ['date' => format_date($pr['last_check_at'], true)])) ?><?= $pr['last_latency_ms'] ? ' · ' . (int) $pr['last_latency_ms'] . ' ms' : '' ?><br><?php endif; ?>
        <?= e(t('ai.prov.calls24', ['n' => $pr['calls_24h'], 'f' => $pr['failures_24h']])) ?>
      </div>
    </div>
    <div class="card-body">
      <?php if ($pr['last_error'] && $pr['status'] === 'error'): ?><div class="alert alert-danger small py-2"><?= e($pr['last_error']) ?></div><?php endif; ?>
      <p class="small text-body-secondary"><?= e(t('ai.prov.help.' . $pr['code'])) ?></p>
      <form class="row g-2 align-items-end" method="post" action="<?= e(url('ai/providers/' . $pr['id'])) ?>" autocomplete="off"><?= csrf_field() ?>
        <div class="col-md-5"><label class="form-label small" for="k<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.key')) ?></label>
          <input class="form-control form-control-sm" type="password" id="k<?= (int) $pr['id'] ?>" name="api_key" autocomplete="new-password" placeholder="<?= e($pr['has_key'] ? t('ai.prov.key_saved', ['hint' => $pr['key_hint']]) : t('ai.prov.key_ph')) ?>"></div>
        <div class="col-md-4"><label class="form-label small" for="u<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.base_url')) ?></label>
          <input class="form-control form-control-sm" id="u<?= (int) $pr['id'] ?>" name="base_url" value="<?= e((string) $pr['base_url']) ?>" placeholder="<?= e(t('ai.prov.base_url_ph')) ?>"></div>
        <div class="col-md-3 d-flex flex-wrap gap-3">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="a<?= (int) $pr['id'] ?>"<?= $pr['is_active'] ? ' checked' : '' ?>><label class="form-check-label small" for="a<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.active')) ?></label></div>
          <?php if ($pr['has_key']): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="clear_key" value="1" id="c<?= (int) $pr['id'] ?>"><label class="form-check-label small text-danger" for="c<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.clear_key')) ?></label></div><?php endif; ?>
        </div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-sm btn-dark"><?= e(t('ai.save')) ?></button>
          <?php if ($pr['has_key']): ?><button class="btn btn-sm btn-outline-dark" type="button" data-prov-test="<?= e(url('ai/providers/' . $pr['id'] . '/test')) ?>"><i class="bi bi-activity"></i> <?= e(t('ai.prov.test')) ?></button><span class="small align-self-center" data-prov-result></span><?php endif; ?></div>
      </form>

      <h3 class="h6 fw-bold mt-4"><?= e(t('ai.prov.models')) ?></h3>
      <div class="table-responsive"><table class="table table-sm align-middle small mb-2">
        <thead><tr><th><?= e(t('ai.operation')) ?></th><th><?= e(t('ai.prov.model')) ?></th><th><?= e(t('ai.prov.cost_mode')) ?></th><th class="text-end"><?= e(t('ai.prov.cost_in')) ?></th><th class="text-end"><?= e(t('ai.prov.cost_out')) ?></th><th><?= e(t('ai.prov.options')) ?></th><th></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($pr['models'] as $m): $fid = 'm' . (int) $m['id']; ?>
          <tr><td><?= e(t('ai.op.' . $m['operation'])) ?><input type="hidden" form="<?= $fid ?>" name="operation" value="<?= e($m['operation']) ?>"><input type="hidden" form="<?= $fid ?>" name="provider_id" value="<?= (int) $pr['id'] ?>"></td>
            <td><input class="form-control form-control-sm" form="<?= $fid ?>" name="model" value="<?= e($m['model']) ?>" aria-label="<?= e(t('ai.prov.model')) ?>"><input class="form-control form-control-sm mt-1" form="<?= $fid ?>" name="label" value="<?= e($m['label']) ?>" aria-label="<?= e(t('ai.name')) ?>"></td>
            <td><select class="form-select form-select-sm" form="<?= $fid ?>" name="cost_mode" aria-label="<?= e(t('ai.prov.cost_mode')) ?>"><?php foreach ($costModes as $cm): ?><option value="<?= e($cm) ?>"<?= $m['cost_mode'] === $cm ? ' selected' : '' ?>><?= e(t('ai.cost_mode.' . $cm)) ?></option><?php endforeach; ?></select></td>
            <td><input class="form-control form-control-sm text-end" form="<?= $fid ?>" type="number" step="0.0001" min="0" name="cost_input" value="<?= e((string) (float) $m['cost_input']) ?>" aria-label="<?= e(t('ai.prov.cost_in')) ?>"></td>
            <td><input class="form-control form-control-sm text-end" form="<?= $fid ?>" type="number" step="0.0001" min="0" name="cost_output" value="<?= e((string) (float) $m['cost_output']) ?>" aria-label="<?= e(t('ai.prov.cost_out')) ?>"></td>
            <td><input class="form-control form-control-sm font-monospace" form="<?= $fid ?>" name="options" value="<?= e((string) $m['options']) ?>" aria-label="<?= e(t('ai.prov.options')) ?>"></td>
            <td class="text-nowrap"><div class="form-check form-check-inline"><input class="form-check-input" form="<?= $fid ?>" type="checkbox" name="is_active" value="1" id="ma<?= (int) $m['id'] ?>"<?= $m['is_active'] ? ' checked' : '' ?>><label class="form-check-label" for="ma<?= (int) $m['id'] ?>"><?= e(t('ai.prov.on')) ?></label></div>
              <div class="form-check form-check-inline"><input class="form-check-input" form="<?= $fid ?>" type="checkbox" name="is_default" value="1" id="md<?= (int) $m['id'] ?>"<?= $m['is_default'] ? ' checked' : '' ?>><label class="form-check-label" for="md<?= (int) $m['id'] ?>"><?= e(t('ai.prov.default')) ?></label></div></td>
            <td class="text-nowrap"><form id="<?= $fid ?>" class="d-inline" method="post" action="<?= e(url('ai/models/' . $m['id'])) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-dark" aria-label="<?= e(t('ai.save')) ?>" title="<?= e(t('ai.save')) ?>"><i class="bi bi-check2"></i></button></form>
              <form class="d-inline" method="post" action="<?= e(url('ai/models/' . $m['id'] . '/delete')) ?>" data-confirm="<?= e(t('ai.prov.confirm_delete_model')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" aria-label="<?= e(t('ai.delete')) ?>" title="<?= e(t('ai.delete')) ?>"><i class="bi bi-trash"></i></button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <details><summary class="small fw-semibold"><?= e(t('ai.prov.add_model')) ?></summary>
        <form class="row g-2 align-items-end mt-1" method="post" action="<?= e(url('ai/models')) ?>"><?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= (int) $pr['id'] ?>"><input type="hidden" name="is_active" value="1">
          <div class="col-md-2"><label class="form-label small" for="no<?= (int) $pr['id'] ?>"><?= e(t('ai.operation')) ?></label><select class="form-select form-select-sm" id="no<?= (int) $pr['id'] ?>" name="operation"><?php foreach ($pr['operations'] as $o): ?><option value="<?= e($o) ?>"><?= e(t('ai.op.' . $o)) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><label class="form-label small" for="nm<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.model')) ?></label><input class="form-control form-control-sm" id="nm<?= (int) $pr['id'] ?>" name="model" required placeholder="<?= e(t('ai.prov.model_ph')) ?>"></div>
          <div class="col-md-2"><label class="form-label small" for="nc<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.cost_mode')) ?></label><select class="form-select form-select-sm" id="nc<?= (int) $pr['id'] ?>" name="cost_mode"><?php foreach ($costModes as $cm): ?><option value="<?= e($cm) ?>"><?= e(t('ai.cost_mode.' . $cm)) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><label class="form-label small" for="ni<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.cost_in')) ?></label><input class="form-control form-control-sm" id="ni<?= (int) $pr['id'] ?>" type="number" step="0.0001" min="0" name="cost_input" value="0"></div>
          <div class="col-md-2"><label class="form-label small" for="nu<?= (int) $pr['id'] ?>"><?= e(t('ai.prov.cost_out')) ?></label><input class="form-control form-control-sm" id="nu<?= (int) $pr['id'] ?>" type="number" step="0.0001" min="0" name="cost_output" value="0"></div>
          <div class="col-md-1 d-grid"><button class="btn btn-sm btn-dark"><?= e(t('ai.add')) ?></button></div>
        </form></details>
    </div>
  </section>
<?php endforeach; ?>
</div>
<p class="small text-body-secondary mt-3"><i class="bi bi-info-circle"></i> <?= e(t('ai.prov.costs_help')) ?></p>
</div>
<script>
document.querySelectorAll('[data-prov-test]').forEach(function (b) {
  b.addEventListener('click', function () {
    var out = b.parentNode.querySelector('[data-prov-result]');
    b.disabled = true; out.textContent = '…'; out.className = 'small align-self-center';
    fetch(b.dataset.provTest, { method: 'POST', headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content, 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) { out.textContent = j.message + (j.latency_ms ? ' (' + j.latency_ms + ' ms)' : ''); out.classList.add(j.success ? 'text-success' : 'text-danger'); })
      .catch(function () { out.textContent = 'Erreur réseau'; out.classList.add('text-danger'); })
      .finally(function () { b.disabled = false; });
  });
});
</script>
