<?php defined('APP') || exit;
/** Public theme variables, web font and admin custom CSS. */
$fonts = ['Plus Jakarta Sans' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800', 'Inter' => 'Inter:wght@400;500;600;700;800', 'Poppins' => 'Poppins:wght@400;500;600;700;800', 'Manrope' => 'Manrope:wght@400;500;600;700;800', 'Outfit' => 'Outfit:wght@400;500;600;700;800', 'Montserrat' => 'Montserrat:wght@400;500;600;700;800', 'Cairo' => 'Cairo:wght@400;500;600;700;800', 'Tajawal' => 'Tajawal:wght@400;500;700;800'];
$font = (string) setting('theme_font', 'Plus Jakarta Sans');
$hex = static fn(string $k, string $d) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) setting($k)) ? (string) setting($k) : $d;
if (isset($fonts[$font])) : ?>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=<?= e($fonts[$font]) ?>&display=swap">
<?php endif; ?>
    <script>document.documentElement.classList.add('js')</script>
    <style>:root{--bg:<?= $hex('theme_bg', '#0a0e17') ?>;--card:<?= $hex('theme_card', '#111a2b') ?>;--r:<?= max(0, min(28, (int) setting('theme_radius', '14'))) ?>px<?= isset($fonts[$font]) ? ";--font:'" . e($font) . "',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif" : '' ?>}</style>
<?php if (trim((string) setting('custom_css')) !== '') : ?>
    <style><?= str_ireplace('</style', '<\/style', (string) setting('custom_css')) ?></style>
<?php endif; ?>
<?= (string) setting('head_code') /* admin-provided tracking/chat code */ ?>
