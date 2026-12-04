<?php

declare(strict_types=1);

namespace App\Controllers\Customer;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\Auth;
use App\Services\Sales\Support;
use App\Services\SeoService;
use App\Services\UploadException;

/** v2.3 Mon compte → Mes demandes: returns, exchanges, reprints and questions. */
final class SupportController extends Controller
{
    private function customerId(): int
    {
        return (int) Auth::customer()['id'];
    }

    private function ticket(string $ref): array
    {
        $t = Database::instance()->fetch('SELECT * FROM support_tickets WHERE reference = ? AND customer_id = ?', [$ref, $this->customerId()]);
        if ($t === null) {
            throw new HttpException(404);
        }
        return $t;
    }

    /** @return list<array> photos sent with the form (photo_1..photo_3) */
    private function files(): array
    {
        $out = [];
        for ($i = 1; $i <= Support::MAX_PHOTOS; $i++) {
            $f = $this->request->file('photo_' . $i);
            if ($f !== null && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[] = $f;
            }
        }
        return $out;
    }

    public function index(): Response
    {
        return $this->view('customer/support/index', [
            'tickets' => Database::instance()->fetchAll(
                'SELECT t.*, o.order_number FROM support_tickets t LEFT JOIN orders o ON o.id = t.order_id WHERE t.customer_id = ? ORDER BY t.last_message_at DESC, t.id DESC',
                [$this->customerId()]
            ),
            'seo' => SeoService::page(__('support.my_requests'), null, ['noindex' => true]),
        ]);
    }

    public function create(): Response
    {
        $id = $this->customerId();
        return $this->view('customer/support/create', [
            'returnable' => Support::returnableOrders($id),
            'orders' => Support::customerOrders($id),
            'type' => in_array($this->request->str('type'), Support::TYPES, true) ? $this->request->str('type') : 'question',
            'preOrder' => $this->request->str('order'),
            'seo' => SeoService::page(__('support.new_title'), null, ['noindex' => true]),
        ]);
    }

    public function store(): Response
    {
        $d = [
            'type' => $this->request->str('type'), 'order_id' => $this->request->int('order_id'), 'order_item_id' => $this->request->int('order_item_id'),
            'reason' => $this->request->str('reason'), 'subject' => $this->request->str('subject'), 'message' => $this->request->str('message'),
        ];
        if ($d['type'] !== 'question') {
            $d['order_id'] = (int) Database::instance()->value('SELECT order_id FROM order_items WHERE id = ?', [$d['order_item_id']]);
        }
        try {
            $r = Support::open($this->customerId(), $d, $this->files());
        } catch (UploadException $e) {
            throw new ValidationException(['photo_1' => $e->getMessage()], $this->request->all());
        }
        if (!$r['ok']) {
            throw new ValidationException($r['errors'], $this->request->all());
        }
        $this->flash('success', __('support.opened', ['ref' => $r['reference']]));
        return $this->redirectRoute('customer.support.show', ['ref' => $r['reference']]);
    }

    public function show(string $ref): Response
    {
        $t = $this->ticket($ref);
        if ((int) $t['customer_unread'] === 1) {
            Database::instance()->update('support_tickets', ['customer_unread' => 0], ['id' => (int) $t['id']]);
        }
        $db = Database::instance();
        return $this->view('customer/support/show', [
            't' => $t,
            'order' => $t['order_id'] ? $db->fetch('SELECT order_number FROM orders WHERE id = ?', [(int) $t['order_id']]) : null,
            'item' => $t['order_item_id'] ? $db->fetch('SELECT title, quantity FROM order_items WHERE id = ?', [(int) $t['order_item_id']]) : null,
            'messages' => Support::messages((int) $t['id'], false),
            'seo' => SeoService::page($t['reference'], null, ['noindex' => true]),
        ]);
    }

    public function reply(string $ref): Response
    {
        $t = $this->ticket($ref);
        $msg = trim($this->request->str('message'));
        if (mb_strlen($msg) < 2 || mb_strlen($msg) > 4000) {
            throw new ValidationException(['message' => __('support.err_message')], $this->request->all());
        }
        try {
            Support::customerReply($t, $msg, $this->files());
        } catch (UploadException $e) {
            throw new ValidationException(['photo_1' => $e->getMessage()], $this->request->all());
        }
        $this->flash('success', __('support.reply_sent'));
        return $this->redirectRoute('customer.support.show', ['ref' => $ref]);
    }

    public function photo(string $ref, string $msg, string $n): Response
    {
        $t = $this->ticket($ref);
        $m = Database::instance()->fetch('SELECT photos FROM support_messages WHERE id = ? AND ticket_id = ? AND is_internal = 0', [(int) $msg, (int) $t['id']]);
        $list = json_decode((string) ($m['photos'] ?? ''), true) ?: [];
        $f = Support::photoFile(is_string($list[(int) $n] ?? null) ? $list[(int) $n] : null);
        if ($f === null) {
            throw new HttpException(404);
        }
        return Response::file($f, (string) (new \finfo(FILEINFO_MIME_TYPE))->file($f))->header('Cache-Control', 'private, max-age=3600');
    }
}
