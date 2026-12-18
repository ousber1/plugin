<?php
/** QR & codes-barres : génération isolée, contrôle de qualité, fichier PDF vectoriel. @var array $types */
use App\Core\Lang;
use App\Core\View;
?>
<div class="bd sr" dir="<?= e(Lang::dir()) ?>" lang="<?= e(Lang::locale()) ?>">
<?php View::partial('sr_head', ['icon' => 'bi-qr-code', 'title' => t('sr.menu.codes'), 'sub' => t('sr.codes_sub'), 'back' => 'serial/codes', 'active' => 'codes']); ?>
<div class="row g-3">
  <div class="col-lg-5">
    <form class="card" id="codeForm"><input type="hidden" name="_csrf" value="<?= e(\App\Core\Csrf::token()) ?>">
      <div class="card-body vstack gap-2">
        <div class="btn-group w-100" role="group"><input type="radio" class="btn-check" name="kind" value="qr" id="kQr" checked><label class="btn btn-outline-primary" for="kQr"><i class="bi bi-qr-code"></i> QR code</label>
          <input type="radio" class="btn-check" name="kind" value="barcode" id="kBc"><label class="btn btn-outline-primary" for="kBc"><i class="bi bi-upc"></i> <?= e(t('sr.barcode')) ?></label></div>
        <div><label class="form-label small"><?= e(t('sr.content')) ?></label><input class="form-control sr-mono" name="value" value="https://hocreative.ma/v/Ab3dE5fG7hJ9kL1mN2pQ4rS6" maxlength="600" required></div>
        <div data-k="qr" class="row g-2">
          <div class="col-6"><label class="form-label small"><?= e(t('sr.ecc')) ?></label><select class="form-select" name="ecc"><option value="L">L · 7 %</option><option value="M" selected>M · 15 %</option><option value="Q">Q · 25 %</option><option value="H">H · 30 %</option></select></div>
          <div class="col-6"><label class="form-label small"><?= e(t('sr.quiet_zone')) ?></label><select class="form-select" name="quiet"><?php foreach ([0, 1, 2, 4] as $q): ?><option value="<?= $q ?>"<?= $q === 2 ? ' selected' : '' ?>><?= $q ?> <?= e(t('sr.modules')) ?></option><?php endforeach; ?></select></div>
          <div class="col-12 sr-chipset"><?php foreach (['https://hocreative.ma', 'HC-000123', 'WIFI:T:WPA;S:HO-Guest;P:motdepasse;;', 'tel:+212661234567', 'mailto:contact@hocreative.ma'] as $ex): ?><button type="button" data-ex="<?= e($ex) ?>"><?= e(mb_strimwidth($ex, 0, 28, '…')) ?></button><?php endforeach; ?></div>
        </div>
        <div data-k="barcode" class="row g-2" hidden>
          <div class="col-8"><label class="form-label small"><?= e(t('sr.symbology')) ?></label><select class="form-select" name="symbology"><?php foreach ($types as $k => $tp): ?><option value="<?= e($k) ?>"><?= e($tp) ?></option><?php endforeach; ?></select></div>
          <div class="col-4 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="text" value="1" id="bTxt" checked><label class="form-check-label small" for="bTxt"><?= e(t('sr.human_text')) ?></label></div></div>
          <div class="col-12 sr-chipset"><?php foreach (['code128' => 'HC-000123', 'ean13' => '590123412345', 'ean8' => '9638507', 'upca' => '03600029145', 'itf14' => '1540014128876', 'code39' => 'HC-123'] as $s => $ex): ?><button type="button" data-ex="<?= e($ex) ?>" data-sym="<?= e($s) ?>"><?= e(strtoupper($s)) ?> · <?= e($ex) ?></button><?php endforeach; ?></div>
        </div>
        <div class="row g-2"><div class="col-4"><label class="form-label small"><?= e(t('sr.width')) ?> (mm)</label><input class="form-control" type="number" step="0.5" min="5" max="200" name="w" value="25"></div>
          <div class="col-4"><label class="form-label small"><?= e(t('sr.height')) ?> (mm)</label><input class="form-control" type="number" step="0.5" min="5" max="200" name="h" value="25"></div>
          <div class="col-4"><label class="form-label small"><?= e(t('sr.color')) ?></label><input class="form-control form-control-color w-100" type="color" name="color" value="#000000"></div></div>
      </div>
      <div class="card-footer d-flex gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-arrow-repeat"></i> <?= e(t('sr.generate')) ?></button>
        <button class="btn btn-outline-secondary" type="button" id="codePdf"><i class="bi bi-filetype-pdf"></i> <?= e(t('sr.vector_pdf')) ?></button></div>
    </form>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-body d-flex flex-column align-items-center justify-content-center gap-3">
      <div id="codeOut" class="p-3 bg-white rounded border" style="width:min(22rem,100%)"></div>
      <div id="codeInfo" class="w-100"></div>
    </div></div>
  </div>
</div>
</div>
<script>
(() => {
  const f = document.getElementById('codeForm'), url = <?= json_encode(url('serial/codes'), JSON_HEX_TAG) ?>;
  const L = <?= json_encode(['modules' => t('sr.modules'), 'module' => t('sr.module_size'), 'x' => t('sr.x_dim'), 'version' => t('sr.qr_version'), 'ok' => t('sr.quality_ok'), 'value' => t('sr.encoded_value')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  const kind = () => f.querySelector('[name=kind]:checked').value;
  const toggle = () => { f.querySelectorAll('[data-k]').forEach((n) => { n.hidden = n.dataset.k !== kind(); });
    if (kind() === 'barcode') { f.w.value = 50; f.h.value = 18; if (f.value.value.startsWith('http')) f.value.value = 'HC-000123'; } else { f.w.value = 25; f.h.value = 25; } };
  const out = document.getElementById('codeOut'), info = document.getElementById('codeInfo');
  async function gen(pdf = false) {
    const fd = new FormData(f); if (!f.text.checked) fd.set('text', '0'); if (pdf) fd.set('format', 'pdf');
    const r = await fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': fd.get('_csrf') } });
    if (pdf && r.ok) { const b = await r.blob(); const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = 'code.pdf'; a.click(); return; }
    const d = await r.json();
    if (!d.success) { out.innerHTML = ''; info.innerHTML = ''; const al = document.createElement('div'); al.className = 'alert alert-danger'; al.textContent = d.message; info.append(al); return; }
    out.innerHTML = d.svg; out.querySelector('svg').style.width = '100%'; out.querySelector('svg').style.height = 'auto';
    const i = d.info, rows = [];
    if (i.kind === 'qr') rows.push([L.version, i.version], [L.modules, i.modules + ' × ' + i.modules], [L.module, i.module_mm + ' mm']);
    else rows.push([i.symbology, ''], [L.value, i.value], [L.modules, i.modules], [L.x, i.x_mm + ' mm']);
    const tbl = document.createElement('table'); tbl.className = 'table table-sm mb-2';
    rows.forEach(([a, b]) => { const tr = tbl.insertRow(); tr.insertCell().textContent = a; tr.insertCell().textContent = b; });
    info.replaceChildren(tbl);
    (i.warnings.length ? i.warnings : [L.ok]).forEach((w) => { const al = document.createElement('div'); al.className = 'alert py-1 px-2 small mb-1 alert-' + (i.warnings.length ? 'warning' : 'success'); al.textContent = w; info.append(al); });
  }
  f.addEventListener('submit', (e) => { e.preventDefault(); gen(); });
  f.querySelectorAll('[name=kind]').forEach((r) => r.addEventListener('change', () => { toggle(); gen(); }));
  f.querySelectorAll('[data-ex]').forEach((b) => b.addEventListener('click', () => { f.value.value = b.dataset.ex; if (b.dataset.sym) f.symbology.value = b.dataset.sym; gen(); }));
  document.getElementById('codePdf').addEventListener('click', () => gen(true));
  gen();
})();
</script>
