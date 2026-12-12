<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\ActivityLogger;
use App\Services\ImageUploadService;
use App\Services\Marketing\Popups;
use App\Services\Marketing\Widgets;
use App\Services\SettingsService;
use App\Services\Theme;
use App\Services\UploadException;

/**
 * Apparence: storefront theme, site widgets and marketing popups.
 */
final class AppearanceController extends Controller
{
    // ------------------------------------------------------------------ hero studio (v2.4)

    public function hero(): Response
    {
        $db = Database::instance();
        $products = \App\Services\TranslationService::apply('product', $db->fetchAll(
            "SELECT p.id, p.title FROM products p WHERE p.is_active = 1 AND p.deleted_at IS NULL
               AND EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id) ORDER BY p.title LIMIT 600"
        ), ['title']);
        $values = [];
        foreach (\App\Services\HeroStudio::TEXTS as $k) {
            $values[$k] = (string) setting('hero_' . $k, '');
            $values[$k . '_ar'] = (string) setting('hero_' . $k . '_ar', '');
        }
        \App\Services\Csp::allowSelf('frame-src'); // the live preview is the home page of this site
        return $this->view('admin/appearance/hero', [
            'title' => __('hero.admin_title'),
            'saved' => \App\Services\ThemeHomes::heroFollowsTheme() ? 'theme' : \App\Services\HeroStudio::style(),
            'themeHero' => (string) (Theme::current()['hero'] ?? 'classic'),
            'values' => $values,
            'products' => $products,
            'categories' => \App\Services\CatalogService::categories(false),
            'picked' => \App\Services\HeroStudio::pickedIds(),
        ]);
    }

    public function saveHero(): Response
    {
        $H = \App\Services\HeroStudio::class;
        $rules = [
            'hero_style' => 'required|in:theme,' . implode(',', $H::STYLES),
            'hero_source' => 'required|in:' . implode(',', $H::SOURCES),
            'hero_tone' => 'required|in:' . implode(',', $H::TONES),
            'hero_height' => 'required|in:' . implode(',', $H::HEIGHTS),
            'hero_align' => 'required|in:start,center',
            'hero_overlay' => 'nullable|integer|between:0,85',
            'hero_category' => 'nullable|integer',
            'hero_btn1_url' => 'nullable|max:500',
            'hero_btn2_url' => 'nullable|max:500',
            'hero_bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'hero_accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
        $max = ['eyebrow' => 80, 'title' => 140, 'subtitle' => 320, 'btn1_label' => 40, 'btn2_label' => 40, 'points' => 300];
        foreach ($max as $k => $m) {
            $rules['hero_' . $k] = 'nullable|max:' . $m;
            $rules['hero_' . $k . '_ar'] = 'nullable|max:' . $m;
        }
        $d = $this->validate($rules, [
            'hero_btn1_url' => __('hero.btn1_url'), 'hero_btn2_url' => __('hero.btn2_url'), 'hero_bg' => __('hero.bg'), 'hero_accent' => __('hero.accent'),
            'hero_title' => __('hero.f_title'), 'hero_subtitle' => __('hero.f_subtitle'),
        ]);
        $errors = [];
        foreach (['hero_btn1_url', 'hero_btn2_url'] as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v !== '' && $H::safeUrl($v) === '') {
                $errors[$k] = __('hero.err_url');
            }
        }
        $points = [];
        foreach (['hero_points', 'hero_points_ar'] as $k) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($d[$k] ?? '')) ?: [])));
            if (count($lines) > 3) {
                $errors[$k] = __('hero.err_points');
            }
            $points[$k] = implode("\n", array_map(fn ($l) => mb_substr($l, 0, 60), array_slice($lines, 0, 3)));
        }
        $picked = [];
        foreach (array_slice((array) $this->request->input('hero_products', []), 0, $H::MAX_PICKED) as $v) {
            if (is_string($v) && ctype_digit($v) && (int) $v > 0) {
                $picked[] = (int) $v;
            }
        }
        $picked = array_values(array_unique($picked));
        if ($d['hero_source'] === 'picked' && count($picked) < 1) {
            $errors['hero_products'] = __('hero.err_picked');
        }
        if ($d['hero_source'] === 'category' && (int) ($d['hero_category'] ?? 0) <= 0) {
            $errors['hero_category'] = __('hero.err_category');
        }
        if ($d['hero_tone'] === 'custom' && empty($d['hero_bg'])) {
            $errors['hero_bg'] = __('hero.err_bg');
        }
        // images
        $images = [];
        foreach (['hero_image' => 2400, 'hero_image_mobile' => 1200] as $k => $px) {
            $file = $this->request->file($k);
            if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                try {
                    $images[$k] = ImageUploadService::storePublic($file, 'hero', $px);
                } catch (UploadException $e) {
                    $errors[$k] = $e->getMessage();
                }
            } elseif ($this->request->bool($k . '_remove')) {
                $images[$k] = '';
            }
        }
        if ($errors !== []) {
            foreach ($images as $path) {
                ImageUploadService::deletePublic($path !== '' ? $path : null);
            }
            throw new ValidationException($errors, $this->request->all());
        }
        $S = SettingsService::class;
        foreach (['hero_style', 'hero_source', 'hero_tone', 'hero_height', 'hero_align'] as $k) {
            $S::set($k, (string) $d[$k], 'hero', 'string');
        }
        foreach (['eyebrow', 'title', 'subtitle', 'btn1_label', 'btn2_label'] as $k) {
            $S::set('hero_' . $k, trim((string) ($d['hero_' . $k] ?? '')), 'hero', 'string');
            $S::set('hero_' . $k . '_ar', trim((string) ($d['hero_' . $k . '_ar'] ?? '')), 'hero', 'string');
        }
        $S::set('hero_points', $points['hero_points'], 'hero', 'string');
        $S::set('hero_points_ar', $points['hero_points_ar'], 'hero', 'string');
        $S::set('hero_btn1_url', trim((string) ($d['hero_btn1_url'] ?? '')), 'hero', 'string');
        $S::set('hero_btn2_url', trim((string) ($d['hero_btn2_url'] ?? '')), 'hero', 'string');
        $S::set('hero_products', implode(',', $picked), 'hero', 'string');
        $S::set('hero_category', (int) ($d['hero_category'] ?? 0), 'hero', 'int');
        $S::set('hero_overlay', (int) ($d['hero_overlay'] ?? 45), 'hero', 'int');
        $S::set('hero_bg', strtolower((string) ($d['hero_bg'] ?? '')), 'hero', 'string');
        $S::set('hero_accent', $this->request->bool('hero_accent_default') ? '' : strtolower((string) ($d['hero_accent'] ?? '')), 'hero', 'string');
        foreach (['hero_animate', 'hero_show_rating', 'hero_show_search'] as $k) {
            $S::set($k, $this->request->bool($k), 'hero', 'bool');
        }
        foreach ($images as $k => $path) {
            $old = (string) setting($k, '');
            $S::set($k, $path, 'hero', 'string');
            if ($old !== '' && $old !== $path) {
                ImageUploadService::deletePublic($old);
            }
        }
        ActivityLogger::log('hero.update', null, null, (string) $d['hero_style']);
        $this->flash('success', __('hero.saved'));
        return $this->redirectRoute('admin.appearance.hero');
    }

    // ------------------------------------------------------------------ theme

    public function theme(): Response
    {
        return $this->view('admin/appearance/theme', [
            'title' => __('appearance.theme_title'),
            'current' => Theme::current(),
            'saved' => (string) setting('theme_preset', 'classic'),
        ]);
    }

    public function saveTheme(): Response
    {
        $preset = Theme::validKey($this->request->str('preset')) ?? 'classic';
        $values = ['theme_preset' => $preset];
        $errors = [];
        foreach (Theme::CUSTOM as $k) {
            $v = strtolower($this->request->str($k));
            if ($this->request->bool('reset') || $v === '' || $v === strtolower((string) Theme::PRESETS[$preset][$k])) {
                $values['theme_' . $k] = ''; // follow the preset
                continue;
            }
            if (!Theme::validValue($k, $v)) {
                $errors[$k] = __('appearance.err_value');
                continue;
            }
            $values['theme_' . $k] = $v;
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->all());
        }
        foreach ($values as $k => $v) {
            SettingsService::set($k, $v, 'theme', 'string');
        }
        // v3.8: look of the administration (Studio or Classique)
        SettingsService::set('admin_style', $this->request->str('admin_style') === 'classic' ? 'classic' : 'studio', 'theme', 'string');
        // v3.0: home page and hero of the theme
        SettingsService::set('home_source', $this->request->str('home_source') === 'theme' ? 'theme' : 'auto', 'theme', 'string');
        $heroFollows = \App\Services\ThemeHomes::heroFollowsTheme();
        if ($this->request->bool('hero_follow') && !$heroFollows) {
            SettingsService::set('hero_style', 'theme', 'hero', 'string');
        } elseif (!$this->request->bool('hero_follow') && $heroFollows) {
            SettingsService::set('hero_style', (string) (Theme::current()['hero'] ?? 'classic'), 'hero', 'string'); // keep the design shown now
        }
        Theme::forget();
        ActivityLogger::log('theme.update', null, null, $preset);
        $this->flash('success', __('appearance.theme_saved'));
        return $this->redirectRoute('admin.appearance.theme');
    }

    /**
     * v2.9: apply a preset from the website admin bar (after previewing it on the live page). The preset is
     * applied as designed (customisations are reset, as in the preview); the staff member goes back to the page.
     */
    public function applyTheme(): Response
    {
        $preset = Theme::validKey($this->request->str('preset'));
        if ($preset === null) {
            $this->flash('danger', __('appearance.err_value'));
            return $this->redirectRoute('admin.appearance.theme');
        }
        SettingsService::set('theme_preset', $preset, 'theme', 'string');
        foreach (Theme::CUSTOM as $k) {
            SettingsService::set('theme_' . $k, '', 'theme', 'string');
        }
        // v3.0: the whole theme as previewed (its hero, and its home page unless "keep my home page" is chosen)
        SettingsService::set('hero_style', 'theme', 'hero', 'string');
        SettingsService::set('home_source', $this->request->str('home') === 'keep' ? 'auto' : 'theme', 'theme', 'string');
        Theme::forget();
        ActivityLogger::log('theme.update', null, null, $preset);
        $this->flash('success', __('appearance.theme_saved'));
        $back = $this->request->str('back');
        return $this->redirect(preg_match('#^/(?![/\\\\])[^\s]*$#', $back) ? url(ltrim($back, '/')) : url('/'));
    }

    // ------------------------------------------------------------------ widgets

    public function widgets(): Response
    {
        return $this->view('admin/appearance/widgets', [
            'title' => __('appearance.widgets_title'),
            'socials' => Widgets::socials(),
            'hasWhatsapp' => whatsapp_link() !== '',
            'hasPhone' => Widgets::phone() !== '',
            'coupons' => Database::instance()->fetchAll('SELECT code, discount_type, discount_value, ends_at FROM coupons WHERE is_active = 1 AND customer_id IS NULL AND (ends_at IS NULL OR ends_at > NOW()) ORDER BY code'),
            'couponLive' => Widgets::coupon() !== null,
            'salesCount' => count(Widgets::recentSales()),
        ]);
    }

    public function saveWidgets(): Response
    {
        $d = $this->validate([
            'whatsapp_label' => 'nullable|max:40',
            'whatsapp_label_ar' => 'nullable|max:40',
            'social_youtube' => ['nullable', 'max:255', 'regex:/^https:\/\/[^\s]+$/'],
            'social_pinterest' => ['nullable', 'max:255', 'regex:/^https:\/\/[^\s]+$/'],
            // v2.6
            'countdown_text' => 'nullable|max:120',
            'countdown_text_ar' => 'nullable|max:120',
            'countdown_end' => 'nullable|max:20',
            'countdown_link' => ['nullable', 'max:255', 'regex:/^(\/(?!\/)[^\s\\\\]*|https:\/\/[^\s]+)$/'],
            'recent_sales_days' => 'nullable|integer|between:1,30',
            'coupon_code' => 'nullable|max:40',
            'coupon_text' => 'nullable|max:80',
            'coupon_text_ar' => 'nullable|max:80',
            'newsletter_text' => 'nullable|max:120',
            'newsletter_text_ar' => 'nullable|max:120',
            'hours_open' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'hours_close' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            // v3.1
            'wa_greeting' => 'nullable|max:120',
            'wa_greeting_ar' => 'nullable|max:120',
        ], ['countdown_link' => __('appearance.countdown_link'), 'hours_open' => __('appearance.hours_open'), 'hours_close' => __('appearance.hours_close')]);
        $errors = [];
        $end = trim((string) ($d['countdown_end'] ?? ''));
        if ($end !== '' && Widgets::parseDateTime($end) === null) {
            $errors['countdown_end'] = __('appearance.err_countdown_end');
        }
        if ($this->request->bool('countdown') && (trim((string) ($d['countdown_text'] ?? '')) === '' || $end === '')) {
            $errors['countdown_text'] = __('appearance.err_countdown_needed');
        }
        $coupon = strtoupper(trim((string) ($d['coupon_code'] ?? '')));
        if ($coupon !== '' && Database::instance()->value('SELECT id FROM coupons WHERE code = ? AND customer_id IS NULL', [$coupon]) === null) {
            $errors['coupon_code'] = __('appearance.err_coupon');
        }
        $open = (string) ($d['hours_open'] ?? '') !== '' ? (string) $d['hours_open'] : '09:00';
        $close = (string) ($d['hours_close'] ?? '') !== '' ? (string) $d['hours_close'] : '19:00';
        $days = array_values(array_intersect(Widgets::DAYS, array_map('intval', array_filter((array) $this->request->input('hours_days', []), 'is_scalar'))));
        if ($open >= $close) {
            $errors['hours_close'] = __('appearance.err_hours');
        }
        if ($this->request->bool('store_hours') && $days === []) {
            $errors['hours_days'] = __('appearance.err_hours_days');
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->all());
        }
        foreach (array_keys(Widgets::TOGGLES) as $k) {
            SettingsService::set('widget_' . $k, $this->request->bool($k), 'widgets', 'bool');
        }
        $fx = $this->request->str('seasonal_effect', 'snow');
        SettingsService::set('widget_seasonal_effect', in_array($fx, Widgets::SEASONAL, true) ? $fx : 'snow', 'widgets', 'string');
        $side = $this->request->str('whatsapp_side', 'end');
        SettingsService::set('widget_whatsapp_side', in_array($side, Widgets::WHATSAPP_SIDES, true) ? $side : 'end', 'widgets', 'string');
        SettingsService::set('widget_whatsapp_label', (string) ($d['whatsapp_label'] ?? ''), 'widgets', 'string');
        SettingsService::set('widget_whatsapp_label_ar', (string) ($d['whatsapp_label_ar'] ?? ''), 'widgets', 'string');
        SettingsService::set('social_youtube', (string) ($d['social_youtube'] ?? ''), 'company', 'string');
        SettingsService::set('social_pinterest', (string) ($d['social_pinterest'] ?? ''), 'company', 'string');
        foreach (['countdown_text', 'countdown_text_ar', 'countdown_link', 'coupon_text', 'coupon_text_ar', 'newsletter_text', 'newsletter_text_ar', 'wa_greeting', 'wa_greeting_ar'] as $k) {
            SettingsService::set('widget_' . $k, trim((string) ($d[$k] ?? '')), 'widgets', 'string');
        }
        SettingsService::set('widget_countdown_end', str_replace('T', ' ', $end), 'widgets', 'string');
        if (($d['recent_sales_days'] ?? '') !== '' && $d['recent_sales_days'] !== null) {
            SettingsService::set('widget_recent_sales_days', (string) (int) $d['recent_sales_days'], 'widgets', 'string');
        }
        SettingsService::set('widget_coupon_code', $coupon, 'widgets', 'string');
        SettingsService::set('widget_hours_open', $open, 'widgets', 'string');
        SettingsService::set('widget_hours_close', $close, 'widgets', 'string');
        SettingsService::set('widget_hours_days', implode(',', $days), 'widgets', 'string');
        ActivityLogger::log('widgets.update');
        $this->flash('success', __('appearance.widgets_saved'));
        return $this->redirectRoute('admin.appearance.widgets');
    }

    // ------------------------------------------------------------------ popups

    public function popups(): Response
    {
        $db = Database::instance();
        return $this->view('admin/appearance/popups', [
            'title' => __('appearance.popups_title'),
            'rows' => $db->fetchAll('SELECT p.*, c.code AS coupon_code FROM popups p LEFT JOIN coupons c ON c.id = p.coupon_id ORDER BY p.is_active DESC, p.priority DESC, p.id DESC'),
            'coupons' => $db->fetchAll('SELECT id, code, is_active FROM coupons ORDER BY is_active DESC, code'),
        ]);
    }

    public function savePopup(?string $id = null): Response
    {
        $db = Database::instance();
        $row = $id !== null ? $db->fetch('SELECT * FROM popups WHERE id = ?', [(int) $id]) : null;
        if ($id !== null && $row === null) {
            throw new HttpException(404);
        }
        $in = fn (array $list) => 'in:' . implode(',', $list);
        $d = $this->validate([
            'name' => 'required|max:120',
            'kind' => 'required|' . $in(Popups::KINDS),
            'layout' => 'required|' . $in(Popups::LAYOUTS),
            'title' => 'nullable|max:160',
            'title_ar' => 'nullable|max:160',
            'body' => 'nullable|max:600',
            'body_ar' => 'nullable|max:600',
            'button_text' => 'nullable|max:60',
            'button_text_ar' => 'nullable|max:60',
            'button_url' => ['nullable', 'max:500', 'regex:/^(\/[^\s]*|https:\/\/[^\s]+|#[A-Za-z0-9_-]+)$/'],
            'coupon_id' => 'nullable|integer',
            'trigger_type' => 'required|' . $in(Popups::TRIGGERS),
            'trigger_value' => 'nullable|integer|min:0|max:600',
            'pages' => 'required|' . $in(Popups::PAGES),
            'page_path' => ['nullable', 'max:190', 'regex:/^\/[A-Za-z0-9\/_-]*$/'],
            'device' => 'required|' . $in(Popups::DEVICES),
            'frequency' => 'required|' . $in(Popups::FREQUENCIES),
            'frequency_days' => 'nullable|integer|min:1|max:365',
            'priority' => 'nullable|integer|min:-100|max:100',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date',
        ], ['name' => __('appearance.popup_name'), 'button_url' => __('appearance.popup_url'), 'page_path' => __('appearance.popup_path')]);
        if ($d['pages'] === 'custom' && ($d['page_path'] ?? '') === '') {
            throw new ValidationException(['page_path' => __('appearance.err_path')], $this->request->all());
        }
        if ($d['kind'] === 'whatsapp' && whatsapp_link() === '') {
            throw new ValidationException(['kind' => __('appearance.err_whatsapp')], $this->request->all());
        }
        $couponId = !empty($d['coupon_id']) && $db->value('SELECT id FROM coupons WHERE id = ?', [(int) $d['coupon_id']]) !== null ? (int) $d['coupon_id'] : null;
        $dt = fn ($v) => $v !== null && $v !== '' ? date('Y-m-d H:i:s', (int) strtotime((string) $v)) : null;
        $values = [
            'name' => $d['name'],
            'is_active' => $this->request->bool('is_active') ? 1 : 0,
            'kind' => $d['kind'],
            'layout' => $d['layout'],
            'title' => $d['title'] ?? null,
            'title_ar' => $d['title_ar'] ?? null,
            'body' => $d['body'] ?? null,
            'body_ar' => $d['body_ar'] ?? null,
            'button_text' => $d['button_text'] ?? null,
            'button_text_ar' => $d['button_text_ar'] ?? null,
            'button_url' => $d['button_url'] ?? null,
            'coupon_id' => $couponId,
            'trigger_type' => $d['trigger_type'],
            'trigger_value' => (int) ($d['trigger_value'] ?? 0),
            'pages' => $d['pages'],
            'page_path' => $d['pages'] === 'custom' ? $d['page_path'] : null,
            'device' => $d['device'],
            'frequency' => $d['frequency'],
            'frequency_days' => max(1, (int) ($d['frequency_days'] ?? 7)),
            'priority' => (int) ($d['priority'] ?? 0),
            'starts_at' => $dt($d['starts_at'] ?? null),
            'ends_at' => $dt($d['ends_at'] ?? null),
        ];
        $file = $this->request->file('image');
        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $values['image'] = ImageUploadService::storePublic($file, 'popups', 1400);
            } catch (UploadException $e) {
                throw new ValidationException(['image' => $e->getMessage()], $this->request->all());
            }
        } elseif ($this->request->bool('remove_image')) {
            $values['image'] = null;
        }
        if ($row === null) {
            $newId = $db->insert('popups', $values);
            ActivityLogger::log('popup.create', 'popup', $newId, $d['name']);
        } else {
            $db->update('popups', $values, ['id' => (int) $row['id']]);
            ActivityLogger::log('popup.update', 'popup', (int) $row['id'], $d['name']);
        }
        $this->flash('success', __('appearance.popup_saved'));
        return $this->redirectRoute('admin.appearance.popups');
    }

    public function deletePopup(string $id): Response
    {
        $db = Database::instance();
        if ($db->delete('popups', ['id' => (int) $id]) === 0) {
            throw new HttpException(404);
        }
        ActivityLogger::log('popup.delete', 'popup', (int) $id);
        $this->flash('success', __('appearance.popup_deleted'));
        return $this->redirectRoute('admin.appearance.popups');
    }

    /** Reset the counters of a popup (e.g. before an A/B comparison). */
    public function resetPopupStats(string $id): Response
    {
        Database::instance()->query('UPDATE popups SET views = 0, clicks = 0, closes = 0, updated_at = updated_at WHERE id = ?', [(int) $id]);
        $this->flash('success', __('appearance.popup_stats_reset'));
        return $this->redirectRoute('admin.appearance.popups');
    }
}
