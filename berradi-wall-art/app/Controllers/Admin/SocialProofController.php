<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Marketing\SocialProof;
use App\Services\SettingsService;

/**
 * Marketing → Achats récents: how the notice looks and behaves, and the real sales made outside the website
 * (WhatsApp, shop, phone, social networks, fairs) the team adds so they appear next to the website orders.
 */
final class SocialProofController extends Controller
{
    public function index(): Response
    {
        $db = Database::instance();
        return $this->view('admin/marketing/social_proof', [
            'title' => __('proof.title'),
            'entries' => $db->fetchAll(
                'SELECT e.*, p.title AS product_title, p.slug, p.is_active AS product_active, p.deleted_at AS product_deleted, u.name AS author
                   FROM social_proof_entries e JOIN products p ON p.id = e.product_id LEFT JOIN users u ON u.id = e.created_by
                  ORDER BY e.sold_at DESC, e.id DESC LIMIT 300'
            ),
            'products' => $db->fetchAll('SELECT id, title FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY title LIMIT 2000'),
            'preview' => SocialProof::notices(8),
            'ordersCount' => (int) $db->value(
                "SELECT COUNT(*) FROM orders WHERE placed_at >= NOW() - INTERVAL ? DAY AND status NOT IN ('cancelled', 'returned')",
                [SocialProof::days()]
            ),
        ]);
    }

    public function settings(): Response
    {
        $rules = [
            'sp_source' => 'required|in:' . implode(',', SocialProof::SOURCES),
            'sp_pages' => 'required|in:' . implode(',', SocialProof::PAGES),
            'sp_position' => 'required|in:' . implode(',', SocialProof::SIDES),
            'recent_sales_days' => 'required|integer|between:1,30',
            'sp_text_city' => 'nullable|max:120', 'sp_text_city_ar' => 'nullable|max:120',
            'sp_text_nocity' => 'nullable|max:120', 'sp_text_nocity_ar' => 'nullable|max:120',
        ];
        foreach (SocialProof::TIMING as $k => [$def, $min, $max]) {
            $rules[$k] = 'required|integer|between:' . $min . ',' . $max;
        }
        $d = $this->validate($rules, ['recent_sales_days' => __('appearance.recent_sales_days')]);
        foreach (['sp_text_city', 'sp_text_city_ar'] as $k) {
            if (trim((string) ($d[$k] ?? '')) !== '' && !str_contains((string) $d[$k], ':city')) {
                throw new ValidationException([$k => __('proof.err_city_tag')], $this->request->all());
            }
        }
        foreach (['sp_source', 'sp_pages', 'sp_position', 'sp_text_city', 'sp_text_city_ar', 'sp_text_nocity', 'sp_text_nocity_ar'] as $k) {
            SettingsService::set($k, trim((string) ($d[$k] ?? '')), 'widgets', 'string');
        }
        foreach (array_keys(SocialProof::TIMING) as $k) {
            SettingsService::set($k, (string) (int) $d[$k], 'widgets', 'string');
        }
        foreach (array_keys(SocialProof::FLAGS) as $k) {
            SettingsService::set($k, $this->request->bool($k), 'widgets', 'bool');
        }
        SettingsService::set('widget_recent_sales_days', (string) (int) $d['recent_sales_days'], 'widgets', 'string');
        SettingsService::set('widget_recent_sales', $this->request->bool('enabled'), 'widgets', 'bool');
        ActivityLogger::log('social_proof.settings');
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.social_proof'));
    }

    /** A real sale made outside the website. */
    public function store(): Response
    {
        $d = $this->validate([
            'product_id' => 'required|integer',
            'city' => 'nullable|max:80',
            'channel' => 'required|in:' . implode(',', SocialProof::CHANNELS),
            'sold_at' => 'required|max:20',
            'reference' => 'nullable|max:120',
            'confirm_real' => 'required',
        ], ['product_id' => __('proof.product'), 'sold_at' => __('proof.sold_at'), 'confirm_real' => __('proof.confirm_real_short')]);
        $db = Database::instance();
        if ($db->value('SELECT id FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [(int) $d['product_id']]) === null) {
            throw new ValidationException(['product_id' => __('proof.err_product')], $this->request->all());
        }
        $raw = str_replace('T', ' ', trim((string) $d['sold_at']));
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw);
        if ($dt === false || $dt->format('Y-m-d H:i') !== $raw) {
            throw new ValidationException(['sold_at' => __('proof.err_date')], $this->request->all());
        }
        if ($dt->getTimestamp() > time() + 60) {
            throw new ValidationException(['sold_at' => __('proof.err_future')], $this->request->all());
        }
        if ($dt->getTimestamp() < time() - 90 * 86400) {
            throw new ValidationException(['sold_at' => __('proof.err_old')], $this->request->all());
        }
        $user = Auth::user();
        $city = trim((string) ($d['city'] ?? ''));
        $id = $db->insert('social_proof_entries', [
            'product_id' => (int) $d['product_id'],
            'city' => $city !== '' ? $city : null,
            'channel' => (string) $d['channel'],
            'sold_at' => $dt->format('Y-m-d H:i:s'),
            'reference' => trim((string) ($d['reference'] ?? '')) ?: null,
            'is_active' => 1,
            'created_by' => isset($user['id']) ? (int) $user['id'] : null,
        ]);
        ActivityLogger::log('social_proof.entry_added', 'social_proof_entry', $id, (string) $d['channel']);
        $this->flash('success', __('proof.added'));
        return $this->redirect(route('admin.social_proof') . '#entries');
    }

    public function action(string $id): Response
    {
        $db = Database::instance();
        $e = $db->fetch('SELECT id, is_active FROM social_proof_entries WHERE id = ?', [(int) $id]);
        if ($e === null) {
            throw new HttpException(404);
        }
        if ($this->request->str('do') === 'delete') {
            $db->delete('social_proof_entries', ['id' => (int) $e['id']]);
            ActivityLogger::log('social_proof.entry_deleted', 'social_proof_entry', (int) $e['id']);
        } else {
            $db->update('social_proof_entries', ['is_active' => (int) $e['is_active'] === 1 ? 0 : 1], ['id' => (int) $e['id']]);
        }
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.social_proof') . '#entries');
    }
}
