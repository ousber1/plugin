<?php
/**
 * Profil public (page autonome, sans gabarit, sans script, compatible CSP stricte). Langue du profil.
 * @var array $p @var bool $preview
 */
$ar = $p['language'] === 'ar';
$L = $ar
    ? ['save' => 'حفظ جهة الاتصال', 'call' => 'اتصال', 'whatsapp' => 'واتساب', 'email' => 'بريد إلكتروني', 'website' => 'الموقع', 'map' => 'الموقع على الخريطة', 'vcard' => 'حفظ جهة الاتصال', 'custom' => 'رابط', 'contact' => 'معلومات الاتصال', 'preview' => 'معاينة داخلية — لا تُحتسب الزيارة']
    : ['save' => 'Enregistrer le contact', 'call' => 'Appeler', 'whatsapp' => 'WhatsApp', 'email' => 'E-mail', 'website' => 'Site web', 'map' => 'Itinéraire', 'vcard' => 'Enregistrer le contact', 'custom' => 'Lien', 'contact' => 'Coordonnées', 'preview' => 'Aperçu interne — visite non comptée'];
$base = $preview ? null : 'p/' . $p['slug'];
$theme = preg_match('/^#[0-9a-f]{6}$/i', $p['theme_color']) ? $p['theme_color'] : '#1f3a93';
$accent = preg_match('/^#[0-9a-f]{6}$/i', $p['accent_color']) ? $p['accent_color'] : '#f15a24';
$photo = $p['photo_media_id'] && !$preview ? url($base . '/media/photo') : null;
$cover = $p['cover_media_id'] && !$preview ? url($base . '/media/cover') : null;
if ($preview) {
    $toData = static function (?int $mid): ?string { $f = \App\Services\Nfc\NfcProfiles::mediaPath($mid); return $f ? 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($f)) : null; };
    $photo = $toData($p['photo_media_id'] ? (int) $p['photo_media_id'] : null);
    $cover = $toData($p['cover_media_id'] ? (int) $p['cover_media_id'] : null);
}
$icons = ['call' => '☎', 'whatsapp' => '✆', 'email' => '✉', 'website' => '🌐', 'map' => '📍', 'vcard' => '＋', 'custom' => '↗'];
$cicons = ['phone' => '☎', 'mobile' => '📱', 'whatsapp' => '✆', 'email' => '✉', 'website' => '🌐', 'address' => '📍', 'map' => '🗺'];
$initials = mb_strtoupper(implode('', array_map(static fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', trim($p['full_name'])) ?: [], 0, 2))));
?><!doctype html>
<html lang="<?= $ar ? 'ar' : 'fr' ?>" dir="<?= $ar ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= e($theme) ?>">
<title><?= e($p['full_name']) ?><?= $p['company'] ? ' — ' . e($p['company']) : '' ?></title>
<style>
:root{--t:<?= e($theme) ?>;--a:<?= e($accent) ?>}
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Arabic",Tahoma,sans-serif;background:#eef1f6;color:#1d2433}
.wrap{max-width:480px;margin:0 auto;min-height:100vh;background:#fff;box-shadow:0 0 40px rgba(0,0,0,.06)}
.cover{height:170px;background:var(--t) center/cover no-repeat;<?= $cover ? 'background-image:url(' . e($cover) . ');' : 'background-image:linear-gradient(135deg,var(--t),var(--a));' ?>}
.style-minimal .cover{height:110px}.style-bold .cover{height:210px}
.head{text-align:center;padding:0 1.25rem 1rem;margin-top:-62px}
.avatar{width:124px;height:124px;border-radius:50%;border:5px solid #fff;margin:0 auto;background:var(--t);color:#fff;display:flex;align-items:center;justify-content:center;font-size:2.6rem;font-weight:700;overflow:hidden;box-shadow:0 6px 20px rgba(0,0,0,.12)}
.avatar img{width:100%;height:100%;object-fit:cover}
h1{font-size:1.5rem;margin:.7rem 0 .15rem}.role{color:#5b6476;margin:0}.org{color:var(--t);font-weight:600;margin:.15rem 0 0}
.desc{padding:0 1.5rem;color:#454e60;line-height:1.55;text-align:center;white-space:pre-line}
.save{display:block;margin:1rem 1.25rem;padding:.95rem;border-radius:14px;background:var(--a);color:#fff;text-align:center;text-decoration:none;font-weight:700;font-size:1.05rem}
.btns{display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;padding:0 1.25rem}
.btns a{display:flex;flex-direction:column;align-items:center;gap:.3rem;padding:.8rem .3rem;border-radius:14px;background:#f3f5fa;color:#1d2433;text-decoration:none;font-size:.82rem;font-weight:600;text-align:center}
.btns a span{width:42px;height:42px;border-radius:50%;background:var(--t);color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.15rem}
.style-bold .btns a{background:var(--t);color:#fff}.style-bold .btns a span{background:rgba(255,255,255,.2)}
.list{margin:1.25rem;border:1px solid #e6e9f0;border-radius:14px;overflow:hidden}
.list h2{font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:#8a93a6;margin:0;padding:.75rem 1rem .25rem}
.list a,.list div.i{display:flex;gap:.8rem;align-items:center;padding:.75rem 1rem;color:#1d2433;text-decoration:none;border-top:1px solid #f0f2f6;word-break:break-word}
.list .ic{width:2rem;text-align:center;font-size:1.1rem}.list small{display:block;color:#8a93a6}
.soc{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem;padding:0 1.25rem 1rem}
.soc a{padding:.45rem .85rem;border-radius:2rem;border:1px solid #dde2ec;color:var(--t);text-decoration:none;font-size:.85rem;font-weight:600}
.foot{text-align:center;color:#a0a8b8;font-size:.75rem;padding:1.5rem 1rem 2rem}
.pv{background:#fff3cd;color:#664d03;text-align:center;font-size:.8rem;padding:.4rem}
</style>
</head>
<body>
<div class="wrap style-<?= e($p['style']) ?>">
<?php if ($preview): ?><div class="pv"><?= e($L['preview']) ?> · <?= e(t('nfc.pstatus.' . $p['status'])) ?></div><?php endif; ?>
<div class="cover"></div>
<div class="head">
  <div class="avatar"><?php if ($photo): ?><img src="<?= e($photo) ?>" alt="<?= e($p['full_name']) ?>"><?php else: ?><?= e($initials) ?><?php endif; ?></div>
  <h1><?= e($p['full_name']) ?></h1>
  <?php if ($p['job_title']): ?><p class="role"><?= e($p['job_title']) ?></p><?php endif; ?>
  <?php if ($p['company']): ?><p class="org"><?= e($p['company']) ?></p><?php endif; ?>
</div>
<?php if ($p['description']): ?><p class="desc"><?= e($p['description']) ?></p><?php endif; ?>
<?php if ((int) $p['show_vcard']): ?><a class="save" href="<?= $preview ? '#' : e(url($base . '/vcard')) ?>"><?= e($L['save']) ?></a><?php endif; ?>
<?php $btns = array_values(array_filter($p['buttons'], static fn($b) => $b['kind'] !== 'vcard' && \App\Controllers\NfcPublicController::target($p, $b) !== null)); ?>
<?php if ($btns): ?><div class="btns">
  <?php foreach ($btns as $b): ?><a href="<?= $preview ? '#' : e(url($base . '/go/' . $b['id'])) ?>" rel="nofollow noopener"><span><?= $icons[$b['kind']] ?? '•' ?></span><?= e($b['label'] ?: $L[$b['kind']]) ?></a><?php endforeach; ?>
</div><?php endif; ?>
<?php if ($p['contacts']): ?><div class="list"><h2><?= e($L['contact']) ?></h2>
  <?php foreach ($p['contacts'] as $c):
      $href = match ($c['kind']) { 'phone', 'mobile' => 'tel:' . preg_replace('/[^\d+]/', '', $c['value']), 'whatsapp' => 'https://wa.me/' . preg_replace('/\D/', '', $c['value']), 'email' => 'mailto:' . $c['value'],
          'website', 'map' => $c['value'], default => null }; ?>
    <<?= $href ? 'a href="' . e($href) . '" rel="nofollow noopener"' : 'div class="i"' ?>><span class="ic"><?= $cicons[$c['kind']] ?? '•' ?></span><span><?php if ($c['label']): ?><small><?= e($c['label']) ?></small><?php endif; ?><?= e(preg_replace('#^https?://#', '', $c['value'])) ?></span></<?= $href ? 'a' : 'div' ?>>
  <?php endforeach; ?>
</div><?php endif; ?>
<?php if ($p['socials']): ?><div class="soc"><?php foreach ($p['socials'] as $s): ?><a href="<?= e($s['url']) ?>" rel="nofollow noopener" target="_blank"><?= e($s['network'] === 'x' ? 'X' : ucfirst($s['network'])) ?></a><?php endforeach; ?></div><?php endif; ?>
<div class="foot">HO CREATIVE · NFC</div>
</div>
</body>
</html>
