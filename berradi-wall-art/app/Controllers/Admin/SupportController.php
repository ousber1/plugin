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
use App\Services\Sales\Support;
use App\Services\SettingsService;

/** v2.3 Ventes → Service client: returns, exchanges, reprints, questions. */
final class SupportController extends Controller
{
    private function find(string $id): array
    {
        $t = Database::instance()->fetch(
            'SELECT t.*, c.first_name, c.last_name, c.email, c.phone, o.order_number FROM support_tickets t
             JOIN customers c ON c.id = t.customer_id LEFT JOIN orders o ON o.id = t.order_id WHERE t.id = ?',
            [(int) $id]
        );
        if ($t === null) {
            throw new HttpException(404);
        }
        return $t;
    }

    public function index(): Response
    {
        $db = Database::instance();
        $f = $this->request->str('status', 'active');
        $type = $this->request->str('type');
        $where = [];
        $params = [];
        if ($f === 'active') {
            $where[] = "t.status IN ('open','in_progress','waiting_customer')";
        } elseif (in_array($f, Support::STATUSES, true)) {
            $where[] = 't.status = ?';
            $params[] = $f;
        }
        if (in_array($type, Support::TYPES, true)) {
            $where[] = 't.ticket_type = ?';
            $params[] = $type;
        }
        $rows = $db->fetchAll(
            'SELECT t.*, c.first_name, c.last_name, o.order_number FROM support_tickets t JOIN customers c ON c.id = t.customer_id LEFT JOIN orders o ON o.id = t.order_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.staff_unread DESC, t.last_message_at DESC LIMIT 300',
            $params
        );
        $stats = $db->fetch(
            "SELECT SUM(status IN ('open','in_progress','waiting_customer')) AS active, SUM(staff_unread = 1 AND status NOT IN ('resolved','closed')) AS unread,
                    SUM(ticket_type <> 'question' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS claims30,
                    AVG(CASE WHEN closed_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, closed_at) END) AS avg_hours
             FROM support_tickets"
        );
        $reasons = $db->fetchAll("SELECT reason, COUNT(*) AS n FROM support_tickets WHERE reason IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY) GROUP BY reason ORDER BY n DESC");
        return $this->view('admin/support/index', ['rows' => $rows, 'f' => $f, 'type' => $type, 'stats' => $stats, 'reasons' => $reasons]);
    }

    public function show(string $id): Response
    {
        $t = $this->find($id);
        $db = Database::instance();
        if ((int) $t['staff_unread'] === 1) {
            $db->update('support_tickets', ['staff_unread' => 0], ['id' => (int) $t['id']]);
        }
        return $this->view('admin/support/show', [
            't' => $t,
            'messages' => Support::messages((int) $t['id'], true),
            'item' => $t['order_item_id'] ? $db->fetch('SELECT id, title, quantity, unit_price, product_type FROM order_items WHERE id = ?', [(int) $t['order_item_id']]) : null,
            'history' => $db->fetchAll('SELECT reference, subject, status, created_at, id FROM support_tickets WHERE customer_id = ? AND id <> ? ORDER BY id DESC LIMIT 10', [(int) $t['customer_id'], (int) $t['id']]),
        ]);
    }

    public function reply(string $id): Response
    {
        $t = $this->find($id);
        $msg = trim($this->request->str('message'));
        $status = $this->request->str('status', (string) $t['status']);
        $resolution = $this->request->str('resolution');
        if (mb_strlen($msg) > 4000) {
            throw new ValidationException(['message' => __('support.err_message')], $this->request->all());
        }
        if ($msg === '' && $status === $t['status'] && ($resolution === '' || $resolution === $t['resolution'])) {
            throw new ValidationException(['message' => __('support.err_nothing')], $this->request->all());
        }
        Support::staffReply($t, (int) Auth::user()['id'], $msg, $this->request->bool('internal'), $status, $resolution !== '' ? $resolution : null);
        $this->flash('success', __('support.saved'));
        return $this->redirectRoute('admin.support.show', ['id' => (int) $t['id']]);
    }

    public function photo(string $id, string $msg, string $n): Response
    {
        $m = Database::instance()->fetch('SELECT photos FROM support_messages WHERE id = ? AND ticket_id = ?', [(int) $msg, (int) $id]);
        $list = json_decode((string) ($m['photos'] ?? ''), true) ?: [];
        $f = Support::photoFile(is_string($list[(int) $n] ?? null) ? $list[(int) $n] : null);
        if ($f === null) {
            throw new HttpException(404);
        }
        return Response::file($f, (string) (new \finfo(FILEINFO_MIME_TYPE))->file($f))->header('Cache-Control', 'private, max-age=3600');
    }

    public function settings(): Response
    {
        $d = $this->validate(['returns_window_days' => 'required|integer|between:0,90']);
        SettingsService::set('returns_window_days', (string) $d['returns_window_days'], 'support', 'int');
        SettingsService::set('returns_photo_required', $this->request->bool('returns_photo_required') ? '1' : '0', 'support', 'bool');
        ActivityLogger::log('support.settings', null, null);
        $this->flash('success', __('settings.saved'));
        return $this->redirectRoute('admin.support.index');
    }
}
