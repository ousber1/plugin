<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ActivityLogger;
use App\Services\Sales\Business;
use App\Services\SettingsService;

/** v2.3 Ventes → Comptes pro & Demandes de devis. */
final class B2bController extends Controller
{
    public function accounts(): Response
    {
        $db = Database::instance();
        $filter = $this->request->str('status', 'pending');
        $where = in_array($filter, ['pending', 'approved', 'rejected'], true) ? 'c.business_status = ?' : "c.business_status <> 'none'";
        $rows = $db->fetchAll(
            "SELECT c.id, c.first_name, c.last_name, c.email, c.phone, c.company_name, c.ice, c.business_status, c.business_discount, c.business_sector, c.business_requested_at,
                    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS orders,
                    (SELECT COALESCE(SUM(o.grand_total), 0) FROM orders o WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS spent
             FROM customers c WHERE c.deleted_at IS NULL AND $where ORDER BY c.business_requested_at DESC, c.id DESC LIMIT 300",
            in_array($filter, ['pending', 'approved', 'rejected'], true) ? [$filter] : []
        );
        $counts = array_column($db->fetchAll("SELECT business_status, COUNT(*) AS n FROM customers WHERE deleted_at IS NULL AND business_status <> 'none' GROUP BY business_status"), 'n', 'business_status');
        return $this->view('admin/b2b/accounts', ['rows' => $rows, 'filter' => $filter, 'counts' => $counts]);
    }

    public function decide(string $id): Response
    {
        $this->request->normalizeDecimals(['business_discount']);
        $d = $this->validate(['business_status' => 'required|in:approved,rejected,pending,none', 'business_discount' => 'nullable|decimal:2|between:0,50']);
        if (Database::instance()->value('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [(int) $id]) === null) {
            throw new HttpException(404);
        }
        Business::decide((int) $id, (string) $d['business_status'], (float) ($d['business_discount'] ?? 0));
        $this->flash('success', __('b2b.decided'));
        return $this->back();
    }

    public function settings(): Response
    {
        $d = $this->validate(['b2b_quote_reply_days' => 'required|integer|between:1,30']);
        SettingsService::set('b2b_enabled', $this->request->bool('b2b_enabled') ? '1' : '0', 'b2b', 'bool');
        SettingsService::set('b2b_quote_reply_days', (string) $d['b2b_quote_reply_days'], 'b2b', 'int');
        ActivityLogger::log('b2b.settings', null, null);
        $this->flash('success', __('settings.saved'));
        return $this->redirectRoute('admin.b2b.accounts');
    }

    public function quotes(): Response
    {
        $filter = $this->request->str('status', '');
        $ok = in_array($filter, Business::QUOTE_STATUSES, true);
        $db = Database::instance();
        return $this->view('admin/b2b/quotes', [
            'rows' => $db->fetchAll('SELECT * FROM quote_requests' . ($ok ? ' WHERE status = ?' : '') . ' ORDER BY id DESC LIMIT 300', $ok ? [$filter] : []),
            'filter' => $filter,
            'counts' => array_column($db->fetchAll('SELECT status, COUNT(*) AS n FROM quote_requests GROUP BY status'), 'n', 'status'),
        ]);
    }

    public function quote(string $id): Response
    {
        $db = Database::instance();
        $r = $db->fetch('SELECT * FROM quote_requests WHERE id = ?', [(int) $id]);
        if ($r === null) {
            throw new HttpException(404);
        }
        // the customer record to prefill the quotation: the account of the request, else one with the same e-mail
        $customerId = $r['customer_id'] !== null ? (int) $r['customer_id'] : (int) ($db->value('SELECT id FROM customers WHERE email = ? AND deleted_at IS NULL', [(string) $r['email']]) ?? 0);
        return $this->view('admin/b2b/quote', [
            'r' => $r, 'customerId' => $customerId,
            'quotation' => $r['quotation_id'] ? $db->fetch('SELECT id, quotation_number, status, grand_total FROM quotations WHERE id = ?', [(int) $r['quotation_id']]) : null,
            'quotations' => $customerId > 0 ? $db->fetchAll('SELECT id, quotation_number, status FROM quotations WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$customerId]) : [],
        ]);
    }

    public function quoteUpdate(string $id): Response
    {
        $db = Database::instance();
        if ($db->value('SELECT id FROM quote_requests WHERE id = ?', [(int) $id]) === null) {
            throw new HttpException(404);
        }
        $d = $this->validate(['status' => 'required|in:' . implode(',', Business::QUOTE_STATUSES), 'admin_notes' => 'nullable|max:5000', 'quotation_id' => 'nullable|integer']);
        $qid = !empty($d['quotation_id']) && $db->value('SELECT id FROM quotations WHERE id = ?', [(int) $d['quotation_id']]) !== null ? (int) $d['quotation_id'] : null;
        $db->update('quote_requests', ['status' => $d['status'], 'admin_notes' => trim((string) ($d['admin_notes'] ?? '')) ?: null, 'quotation_id' => $qid], ['id' => (int) $id]);
        ActivityLogger::log('quote_request.updated', 'quote_request', (int) $id, (string) $d['status']);
        $this->flash('success', __('b2b.quote_updated'));
        return $this->redirectRoute('admin.b2b.quotes.show', ['id' => (int) $id]);
    }
}
