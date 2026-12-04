<?php /** Rapport imprimable / PDF. Variables : $title, $period, $r */ ?>
<?php if ($r['kpis']): ?><table class="kpis table table-sm table-bordered mb-3"><tr><?php foreach ($r['kpis'] as [$l, $v]): ?><td><div class="small text-secondary"><?= e($l) ?></div><div class="v fw-bold"><?= e($v) ?></div></td><?php endforeach; ?></tr></table><?php endif; ?>
<?= App\Core\View::partial('report_table', ['r' => $r, 'print' => true]) ?>
<?php if ($r['note']): ?><p class="small text-secondary"><?= e($r['note']) ?></p><?php endif; ?>
<p class="small text-secondary">Montants en DH. Rapport généré par <?= e(setting('business_name')) ?> le <?= e(format_date(date('Y-m-d H:i:s'), true)) ?>.</p>
