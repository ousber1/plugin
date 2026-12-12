<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\ActivityLogger;
use App\Services\Catalog\Occasions;
use App\Services\SettingsService;
use App\Services\TranslationService;

/** v2.3 Marketing → Occasions & saisons: date of each occasion, countdown period, message, shop-wide strip. */
final class OccasionController extends Controller
{
    public function index(): Response
    {
        $db = Database::instance();
        $rows = $db->fetchAll("SELECT id, slug, name, icon, is_active, event_date, yearly, countdown_days, intro FROM product_tags WHERE tag_type = 'occasion' ORDER BY sort_order, name");
        foreach ($rows as &$r) {
            $r['intro_ar'] = (string) $db->value("SELECT value FROM translations WHERE entity_type = 'product_tag' AND entity_id = ? AND locale = 'ar' AND field = 'intro'", [(int) $r['id']]);
            $r['products'] = (int) $db->value('SELECT COUNT(*) FROM product_tag_map m JOIN products p ON p.id = m.product_id WHERE m.tag_id = ? AND p.deleted_at IS NULL', [(int) $r['id']]);
            $r['state'] = Occasions::state($r);
            $r['next'] = Occasions::nextDate($r);
        }
        unset($r);
        return $this->view('admin/marketing/occasions', ['rows' => $rows]);
    }

    public function save(): Response
    {
        $db = Database::instance();
        $dates = (array) $this->request->input('event_date', []);
        $days = (array) $this->request->input('countdown_days', []);
        $intro = (array) $this->request->input('intro', []);
        $introAr = (array) $this->request->input('intro_ar', []);
        $yearly = (array) $this->request->input('yearly', []);
        $errors = [];
        $ids = array_map('intval', array_column($db->fetchAll("SELECT id FROM product_tags WHERE tag_type = 'occasion'"), 'id'));
        $updates = [];
        foreach ($ids as $id) {
            $date = trim((string) ($dates[$id] ?? ''));
            if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
                $errors['event_date.' . $id] = __('validation.date', ['attribute' => __('occasions.date')]);
                continue;
            }
            $txt = mb_substr(trim((string) ($intro[$id] ?? '')), 0, 500);
            $updates[$id] = [
                'event_date' => $date !== '' ? $date : null,
                'yearly' => !empty($yearly[$id]) ? 1 : 0,
                'countdown_days' => max(1, min(120, (int) ($days[$id] ?? 30))),
                'intro' => $txt !== '' ? $txt : null,
                '_ar' => mb_substr(trim((string) ($introAr[$id] ?? '')), 0, 500),
            ];
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->all());
        }
        $db->transaction(function (Database $db) use ($updates): void {
            foreach ($updates as $id => $u) {
                $ar = $u['_ar'];
                unset($u['_ar']);
                $db->update('product_tags', $u, ['id' => $id]);
                TranslationService::save('product_tag', $id, 'ar', ['intro' => $ar]);
            }
        });
        SettingsService::set('occasion_banner_enabled', $this->request->bool('occasion_banner_enabled') ? '1' : '0', 'marketing', 'bool');
        Occasions::forget();
        \App\Services\Catalog\Tags::forget();
        ActivityLogger::log('occasions.saved', null, null);
        $this->flash('success', __('occasions.saved'));
        return $this->redirectRoute('admin.occasions');
    }
}
