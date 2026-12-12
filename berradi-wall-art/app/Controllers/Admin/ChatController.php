<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Chat\ChatException;
use App\Services\Chat\LiveChat;
use App\Services\SettingsService;

/**
 * v2.7 Ventes → Chat en direct: inbox of the website conversations, answers, settings of the chat bubble.
 */
final class ChatController extends Controller
{
    public const FILTERS = ['open', 'closed', 'all'];

    public function index(): Response
    {
        $filter = in_array($this->request->str('filter'), self::FILTERS, true) ? $this->request->str('filter') : 'open';
        $id = $this->request->int('id');
        $conv = $id > 0 ? $this->find($id) : null;
        if ($conv !== null) {
            LiveChat::readByStaff((int) $conv['id']);
            $conv['unread_staff'] = 0;
        }
        LiveChat::seen();
        return $this->view('admin/chat/index', [
            'title' => __('chat.admin_title'),
            'filter' => $filter,
            'list' => $this->list($filter),
            'conv' => $conv,
            'messages' => $conv !== null ? LiveChat::messages((int) $conv['id'], 0, 'staff') : [],
            'customer' => $conv !== null && $conv['customer_id'] !== null ? Database::instance()->fetch('SELECT id, first_name, last_name, email, phone FROM customers WHERE id = ?', [(int) $conv['customer_id']]) : null,
            'orders' => $conv !== null && $conv['customer_id'] !== null ? Database::instance()->fetchAll('SELECT id, order_number, status, grand_total, placed_at FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 5', [(int) $conv['customer_id']]) : [],
            'counts' => Database::instance()->fetch("SELECT SUM(status = 'open') AS open, SUM(status = 'closed') AS closed, COUNT(*) AS total FROM chat_conversations") ?: [],
        ]);
    }

    /** JSON for the inbox script: conversation list, new messages of the open conversation, presence. */
    public function poll(): Response
    {
        $filter = in_array($this->request->str('filter'), self::FILTERS, true) ? $this->request->str('filter') : 'open';
        LiveChat::seen();
        $id = $this->request->int('id');
        $messages = [];
        if ($id > 0 && ($conv = $this->find($id, false)) !== null) {
            $messages = LiveChat::messages((int) $conv['id'], max(0, $this->request->int('after')), 'staff');
            if ($messages !== []) {
                LiveChat::readByStaff((int) $conv['id']);
            }
        }
        return $this->json([
            'ok' => true,
            'unread' => LiveChat::unreadConversations(),
            'list' => array_map(fn ($c) => [
                'id' => (int) $c['id'], 'name' => (string) ($c['name'] ?: __('chat.visitor') . ' #' . $c['id']), 'last' => mb_substr((string) ($c['last_body'] ?? ''), 0, 90),
                'unread' => (int) $c['unread_staff'], 'status' => (string) $c['status'], 'time' => $c['last_message_at'] ? format_date((string) $c['last_message_at'], true) : '',
            ], $this->list($filter)),
            'messages' => $messages,
        ]);
    }

    public function reply(string $id): Response
    {
        $conv = $this->find((int) $id);
        $user = Auth::user();
        try {
            LiveChat::staffSays((int) $conv['id'], (int) ($user['id'] ?? 0), $this->request->str('message'));
        } catch (ChatException $e) {
            if ($this->request->isAjax()) {
                return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
            }
            $this->flash('danger', $e->getMessage());
            return $this->redirect(route('admin.chat') . '?id=' . (int) $conv['id']);
        }
        if ($this->request->isAjax()) {
            return $this->json(['ok' => true, 'messages' => LiveChat::messages((int) $conv['id'], max(0, $this->request->int('after')), 'staff')]);
        }
        return $this->redirect(route('admin.chat') . '?id=' . (int) $conv['id']);
    }

    public function action(string $id): Response
    {
        $conv = $this->find((int) $id);
        $db = Database::instance();
        switch ($this->request->str('do')) {
            case 'close':
                $db->update('chat_conversations', ['status' => 'closed', 'unread_staff' => 0], ['id' => (int) $conv['id']]);
                $db->insert('chat_messages', ['conversation_id' => (int) $conv['id'], 'sender' => 'system', 'body' => __('chat.closed_note')]);
                break;
            case 'open':
                $db->update('chat_conversations', ['status' => 'open'], ['id' => (int) $conv['id']]);
                break;
            case 'delete':
                $db->delete('chat_conversations', ['id' => (int) $conv['id']]);
                ActivityLogger::log('chat.deleted', 'chat', (int) $conv['id']);
                $this->flash('success', __('chat.deleted'));
                return $this->redirect(route('admin.chat'));
        }
        return $this->redirect(route('admin.chat') . '?id=' . (int) $conv['id']);
    }

    public function settings(): Response
    {
        $d = $this->validate([
            'chat_title' => 'nullable|max:60', 'chat_title_ar' => 'nullable|max:60',
            'chat_welcome' => 'nullable|max:300', 'chat_welcome_ar' => 'nullable|max:300',
            'chat_offline' => 'nullable|max:300', 'chat_offline_ar' => 'nullable|max:300',
            'chat_ask_contact' => 'required|in:' . implode(',', LiveChat::CONTACT_MODES),
            'chat_retention_days' => 'required|integer|between:30,730',
            'chat_quick_replies' => 'nullable|max:3000',
        ], ['chat_retention_days' => __('chat.retention')]);
        foreach (['chat_title', 'chat_title_ar', 'chat_welcome', 'chat_welcome_ar', 'chat_offline', 'chat_offline_ar', 'chat_ask_contact', 'chat_quick_replies'] as $k) {
            SettingsService::set($k, trim((string) ($d[$k] ?? '')), 'chat', 'string');
        }
        SettingsService::set('chat_retention_days', (string) (int) $d['chat_retention_days'], 'chat', 'string');
        SettingsService::set('chat_enabled', $this->request->bool('chat_enabled'), 'chat', 'bool');
        ActivityLogger::log('chat.settings');
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.chat') . '?tab=settings');
    }

    /** @return list<array<string,mixed>> */
    private function list(string $filter): array
    {
        $where = $filter === 'all' ? '1 = 1' : 'c.status = ' . ($filter === 'closed' ? "'closed'" : "'open'");
        return Database::instance()->fetchAll(
            "SELECT c.id, c.name, c.contact, c.status, c.unread_staff, c.last_message_at,
                    (SELECT m.body FROM chat_messages m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_body
               FROM chat_conversations c WHERE {$where} ORDER BY c.unread_staff > 0 DESC, c.last_message_at DESC LIMIT 100"
        );
    }

    /** @return array<string,mixed>|null */
    private function find(int $id, bool $strict = true): ?array
    {
        $c = Database::instance()->fetch('SELECT * FROM chat_conversations WHERE id = ?', [$id]);
        if ($c === null && $strict) {
            throw new HttpException(404);
        }
        return $c;
    }
}
