<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\ActivityLogger;
use App\Services\Marketing\Bundles;
use App\Services\SettingsService;
use App\Services\TranslationService;

/** v2.3 Marketing → Packs & ventes additionnelles: product packs with a discount, cart add-ons, "bought together". */
final class PackController extends Controller
{
    public function index(): Response
    {
        $db = Database::instance();
        $packs = $db->fetchAll('SELECT * FROM bundles ORDER BY is_active DESC, id DESC');
        foreach ($packs as &$b) {
            $b['items'] = $db->fetchAll('SELECT product_id, product_variant_id, quantity FROM bundle_items WHERE bundle_id = ? ORDER BY sort_order, id', [(int) $b['id']]);
            $tr = $db->fetchAll("SELECT field, value FROM translations WHERE entity_type = 'bundle' AND entity_id = ? AND locale = 'ar'", [(int) $b['id']]);
            $b['ar'] = array_column($tr, 'value', 'field');
            // orders that got this pack discount (discount_details JSON)
            $b['uses'] = (int) $db->value("SELECT COUNT(*) FROM orders WHERE status <> 'cancelled' AND discount_details IS NOT NULL AND JSON_CONTAINS(discount_details, ?)", [json_encode(['kind' => 'bundle', 'id' => (int) $b['id']])]);
        }
        unset($b);
        return $this->view('admin/marketing/packs', [
            'packs' => $packs,
            'choices' => $this->choices(),
            'addons' => array_values(array_filter(array_map('intval', explode(',', (string) setting('upsell_cart_products', ''))))),
            'products' => $db->fetchAll('SELECT id, title FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY title'),
        ]);
    }

    /** Products and their sizes for the pack item lists: "12" (any size) or "12:40". @return list<array{value:string,label:string}> */
    private function choices(): array
    {
        $db = Database::instance();
        $out = [];
        $variants = [];
        foreach ($db->fetchAll('SELECT v.id, v.product_id, v.name FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL AND v.is_active = 1 ORDER BY v.sort_order, v.id') as $v) {
            $variants[(int) $v['product_id']][] = $v;
        }
        foreach ($db->fetchAll('SELECT id, title FROM products WHERE deleted_at IS NULL AND is_active = 1 ORDER BY title') as $p) {
            $vs = $variants[(int) $p['id']] ?? [];
            $out[] = ['value' => (string) $p['id'], 'label' => $p['title'] . (count($vs) > 1 ? ' — ' . __('packs.any_size') : '')];
            if (count($vs) > 1) {
                foreach ($vs as $v) {
                    $out[] = ['value' => $p['id'] . ':' . $v['id'], 'label' => '   ' . $p['title'] . ' — ' . $v['name']];
                }
            }
        }
        return $out;
    }

    public function save(?string $id = null): Response
    {
        $this->request->normalizeDecimals(['discount_percent']);
        $d = $this->validate([
            'name' => 'required|max:150', 'name_ar' => 'nullable|max:150', 'description' => 'nullable|max:500', 'description_ar' => 'nullable|max:500',
            'discount_percent' => 'required|decimal:2|between:1,70', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date',
        ], ['name' => __('packs.name'), 'discount_percent' => __('packs.discount')]);
        $db = Database::instance();
        $items = [];
        $raw = $this->request->input('item', []);
        $qty = $this->request->input('qty', []);
        foreach (is_array($raw) ? array_slice($raw, 0, Bundles::MAX_ITEMS, true) : [] as $k => $v) {
            if (!is_string($v) || !preg_match('/^(\d{1,10})(?::(\d{1,10}))?$/', $v, $m)) {
                continue;
            }
            $pid = (int) $m[1];
            $vid = isset($m[2]) ? (int) $m[2] : null;
            $ok = $vid === null
                ? $db->value('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$pid]) !== null
                : $db->value('SELECT id FROM product_variants WHERE id = ? AND product_id = ?', [$vid, $pid]) !== null;
            if ($ok) {
                $items[] = ['product_id' => $pid, 'product_variant_id' => $vid, 'quantity' => max(1, min(20, (int) (is_array($qty) ? ($qty[$k] ?? 1) : 1)))];
            }
        }
        $errors = [];
        if (count($items) < 2) {
            $errors['item'] = __('packs.err_items');
        }
        if (!empty($d['starts_at']) && !empty($d['ends_at']) && strtotime((string) $d['ends_at']) <= strtotime((string) $d['starts_at'])) {
            $errors['ends_at'] = __('promo.err_dates');
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $this->request->all());
        }
        $dt = fn ($v) => $v !== null && $v !== '' ? date('Y-m-d H:i:s', (int) strtotime((string) $v)) : null;
        $row = [
            'name' => trim((string) $d['name']), 'description' => trim((string) ($d['description'] ?? '')) ?: null,
            'discount_percent' => number_format((float) $d['discount_percent'], 2, '.', ''),
            'starts_at' => $dt($d['starts_at'] ?? null), 'ends_at' => $dt($d['ends_at'] ?? null), 'is_active' => $this->request->bool('is_active') ? 1 : 0,
        ];
        $db->transaction(function (Database $db) use (&$id, $row, $items, $d): void {
            if ($id === null) {
                $id = (string) $db->insert('bundles', $row);
            } else {
                if ($db->value('SELECT id FROM bundles WHERE id = ?', [(int) $id]) === null) {
                    throw new HttpException(404);
                }
                $db->update('bundles', $row, ['id' => (int) $id]);
                $db->delete('bundle_items', ['bundle_id' => (int) $id]);
            }
            foreach ($items as $i => $it) {
                $db->insert('bundle_items', $it + ['bundle_id' => (int) $id, 'sort_order' => $i]);
            }
            TranslationService::save('bundle', (int) $id, 'ar', ['name' => (string) ($d['name_ar'] ?? ''), 'description' => (string) ($d['description_ar'] ?? '')]);
        });
        Bundles::forget();
        ActivityLogger::log('pack.saved', 'bundle', (int) $id, $row['name']);
        $this->flash('success', __('packs.saved'));
        return $this->redirect(route('admin.packs') . '#pack-' . (int) $id);
    }

    public function delete(string $id): Response
    {
        $db = Database::instance();
        $db->delete('bundles', ['id' => (int) $id]);
        $db->query("DELETE FROM translations WHERE entity_type = 'bundle' AND entity_id = ?", [(int) $id]);
        ActivityLogger::log('pack.deleted', 'bundle', (int) $id);
        $this->flash('success', __('packs.deleted'));
        return $this->redirectRoute('admin.packs');
    }

    /** Cart add-ons and the product page block. */
    public function settings(): Response
    {
        $raw = $this->request->input('addons', []);
        $ids = [];
        foreach (is_array($raw) ? array_slice($raw, 0, 8) : [] as $v) {
            $v = (int) $v;
            if ($v > 0 && !in_array($v, $ids, true) && Database::instance()->value('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [$v]) !== null) {
                $ids[] = $v;
            }
        }
        SettingsService::set('upsell_cart_products', implode(',', $ids), 'marketing', 'string');
        SettingsService::set('upsell_product_enabled', $this->request->bool('upsell_product_enabled') ? '1' : '0', 'marketing', 'bool');
        ActivityLogger::log('upsell.settings', null, null, implode(',', $ids));
        $this->flash('success', __('packs.settings_saved'));
        return $this->redirect(route('admin.packs') . '#upsell');
    }
}
