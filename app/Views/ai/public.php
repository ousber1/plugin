<?php
/** Page de validation client d'un design. Variables : $token, $p, $v, $customer */
$pending = $v['status'] === 'sent';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h4 fw-bold mb-0"><?= e($p['title']) ?></h1>
    <span class="text-body-secondary small">Projet <?= e($p['number']) ?> · Version V<?= (int) $v['version_no'] ?><?= $customer ? ' · ' . e($customer) : '' ?>
      <?php if ($p['unit'] === 'mm'): ?> · Format <?= e(rtrim(rtrim(number_format((float) $p['width'], 1, ',', ''), '0'), ',')) ?> × <?= e(rtrim(rtrim(number_format((float) $p['height'], 1, ',', ''), '0'), ',')) ?> mm<?php endif; ?></span>
  </div>
  <a class="btn btn-outline-dark btn-sm" href="<?= e(url('a/' . $token . '/preview')) ?>" target="_blank" rel="noopener"><i class="bi bi-arrows-fullscreen"></i> Agrandir l'aperçu</a>
</div>

<?php if ($v['status'] === 'approved'): ?>
  <div class="alert alert-success"><i class="bi bi-check-circle"></i> Vous avez approuvé cette version le <?= e(format_date($v['decided_at'], true)) ?> (<?= e($v['decided_by_name']) ?>). Elle est verrouillée et part en production.</div>
<?php elseif ($v['status'] === 'changes_requested'): ?>
  <div class="alert alert-warning"><i class="bi bi-pencil"></i> Modifications demandées le <?= e(format_date($v['decided_at'], true)) ?> : « <?= e($v['customer_comment']) ?> ». Le designer prépare une nouvelle version ; vous recevrez un nouveau message.</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card"><div class="card-body text-center bg-body-secondary rounded">
      <img src="<?= e(url('a/' . $token . '/preview')) ?>" alt="Aperçu du design V<?= (int) $v['version_no'] ?>" class="img-fluid shadow-sm" style="max-height:75vh">
    </div></div>
    <p class="small text-body-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> Aperçu de contrôle en basse définition avec filigrane. Les couleurs à l'écran peuvent différer légèrement du rendu imprimé. Vérifiez attentivement les textes, numéros de téléphone, adresses et l'orthographe.</p>
  </div>
  <div class="col-lg-4">
    <?php if ($pending): ?>
    <div class="card border-success mb-3"><div class="card-body">
      <h2 class="h6 fw-bold text-success"><i class="bi bi-check2-circle"></i> Approuver cette version</h2>
      <form method="post" action="<?= e(url('a/' . $token . '/decision')) ?>"><?= csrf_field() ?>
        <input type="hidden" name="decision" value="approved">
        <label class="form-label small" for="n1">Votre nom *</label>
        <input class="form-control mb-2" id="n1" name="name" required minlength="2" maxlength="120">
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="agree" value="1" id="agree" required>
          <label class="form-check-label small" for="agree">J'ai vérifié le contenu (textes, coordonnées, orthographe) et j'autorise l'impression de cette version (« Bon à tirer »).</label></div>
        <button class="btn btn-success w-100">Approuver la version V<?= (int) $v['version_no'] ?></button>
      </form>
    </div></div>
    <div class="card border-warning"><div class="card-body">
      <h2 class="h6 fw-bold text-warning-emphasis"><i class="bi bi-pencil-square"></i> Demander des modifications</h2>
      <form method="post" action="<?= e(url('a/' . $token . '/decision')) ?>"><?= csrf_field() ?>
        <input type="hidden" name="decision" value="changes">
        <label class="form-label small" for="n2">Votre nom *</label>
        <input class="form-control mb-2" id="n2" name="name" required minlength="2" maxlength="120">
        <label class="form-label small" for="c2">Modifications souhaitées *</label>
        <textarea class="form-control mb-2" id="c2" name="comment" rows="4" required minlength="3" maxlength="5000" placeholder="Ex. agrandir le logo, changer le numéro de téléphone…"></textarea>
        <button class="btn btn-warning w-100">Envoyer mes remarques</button>
      </form>
    </div></div>
    <?php endif; ?>
    <?php $contact = trim(setting('business_phone', '') . ' ' . setting('business_email', '')); ?>
    <?php if ($contact !== ''): ?><p class="small text-body-secondary mt-3">Questions : <?= e($contact) ?></p><?php endif; ?>
  </div>
</div>
