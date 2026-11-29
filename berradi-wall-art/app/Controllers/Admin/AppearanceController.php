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
        Theme::forget();
        ActivityLogger::log('theme.update', null, null, $preset);
        $this->flash('success', __('appearance.theme_saved'));
        return $this->redirectRoute('admin.appearance.theme');
    }

    // ------------------------------------------------------------------ widgets

    public function widgets(): Response
    {
        return $this->view('admin/appearance/widgets', [
            'title' => __('appearance.widgets_title'),
            'socials' => Widgets::socials(),
            'hasWhatsapp' => whatsapp_link() !== '',
        ]);
    }

    public function saveWidgets(): Response
    {
        $d = $this->validate([
            'whatsapp_label' => 'nullable|max:40',
            'whatsapp_label_ar' => 'nullable|max:40',
            'social_youtube' => ['nullable', 'max:255', 'regex:/^https:\/\/[^\s]+$/'],
            'social_pinterest' => ['nullable', 'max:255', 'regex:/^https:\/\/[^\s]+$/'],
        ]);
        foreach (array_keys(Widgets::TOGGLES) as $k) {
            SettingsService::set('widget_' . $k, $this->request->bool($k), 'widgets', 'bool');
        }
        $side = $this->request->str('whatsapp_side', 'end');
        SettingsService::set('widget_whatsapp_side', in_array($side, Widgets::WHATSAPP_SIDES, true) ? $side : 'end', 'widgets', 'string');
        SettingsService::set('widget_whatsapp_label', (string) ($d['whatsapp_label'] ?? ''), 'widgets', 'string');
        SettingsService::set('widget_whatsapp_label_ar', (string) ($d['whatsapp_label_ar'] ?? ''), 'widgets', 'string');
        SettingsService::set('social_youtube', (string) ($d['social_youtube'] ?? ''), 'company', 'string');
        SettingsService::set('social_pinterest', (string) ($d['social_pinterest'] ?? ''), 'company', 'string');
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
