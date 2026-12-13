<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Settings;
use App\Services\WhatsApp\WaAccounts;
use App\Services\WhatsApp\WaAnalytics;
use App\Services\WhatsApp\WaAssistant;
use App\Services\WhatsApp\WaInbox;
use App\Services\WhatsApp\WaMedia;
use App\Services\WhatsApp\WaPhone;
use App\Services\WhatsApp\WaPos;
use App\Services\WhatsApp\WaSender;

/**
 * Messagerie WhatsApp unifiée : boîte de réception (3 colonnes, AJAX), actions sur les conversations,
 * actions du POS, assistant IA et tableau de bord. Toutes les requêtes POST passent le jeton CSRF.
 */
final class WhatsAppController extends Controller
{
    /* ------------------------------------------------------------------ Pages */

    public function index(): void
    {
        $agents = $this->db->fetchAll("SELECT DISTINCT u.id, u.full_name FROM users u
            JOIN role_permissions rp ON rp.role_id = u.role_id JOIN permissions p ON p.id = rp.permission_id AND p.code = 'whatsapp.reply'
            WHERE u.is_active = 1 AND u.deleted_at IS NULL ORDER BY u.full_name");
        $me = $this->db->fetch('SELECT * FROM wa_agents WHERE user_id = ?', [Auth::id()]) ?: ['is_available' => 1, 'signature' => null, 'auto_assign' => 1];
        $this->db->query('INSERT INTO wa_agents (user_id, last_seen_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE last_seen_at = NOW()', [Auth::id()]);
        $this->view('whatsapp/inbox', [
            'title' => t('wa.inbox'), 'account' => WaAccounts::default(), 'agents' => $agents, 'me' => $me,
            'tags' => $this->db->fetchAll('SELECT * FROM wa_tags ORDER BY name'),
            'templates' => WaAccounts::templates(),
            'pollSeconds' => max(3, min(60, (int) Settings::get('wa_poll_seconds', 5))),
            'aiEnabled' => WaAssistant::enabled(),
            'openId' => Request::int('c'), 'startPhone' => Request::string('phone'), 'startCustomer' => Request::int('customer'),
        ]);
    }

    public function dashboard(): void
    {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('from')) ? Request::string('from') : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', Request::string('to')) ? Request::string('to') : date('Y-m-d');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $this->view('whatsapp/dashboard', ['title' => t('wa.dashboard'), 'from' => $from, 'to' => $to] + WaAnalytics::summary($from, $to));
    }

    /* ------------------------------------------------------------------ Lecture (JSON) */

    public function conversations(): void
    {
        $rows = WaInbox::list($_GET);
        $this->json(['success' => true, 'items' => array_map([$this, 'convView'], $rows), 'unread_total' => WaInbox::unreadTotal()]);
    }

    private function convView(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => $r['name'], 'phone' => $r['phone'], 'status' => $r['status'], 'priority' => $r['priority'],
            'assigned_to' => $r['assigned_to'] ? (int) $r['assigned_to'] : null, 'agent' => $r['agent_name'], 'unread' => (int) $r['unread_count'],
            'last_at' => $r['last_message_at'], 'preview' => $r['last_message_preview'], 'last_dir' => $r['last_direction'], 'customer_id' => $r['customer_id'] ? (int) $r['customer_id'] : null,
            'in_window' => $r['in_window'], 'tags' => $r['tags']];
    }

    /** Messages : page précédente (before) ou nouveautés (after). */
    public function messages(int $id): void
    {
        $this->guard(fn() => WaInbox::require($id));
        $before = Request::int('before');
        $after = Request::int('after');
        $where = 'm.conversation_id = ?';
        $params = [$id];
        if ($after > 0) {
            $where .= ' AND m.id > ?';
            $params[] = $after;
            $order = 'ASC';
        } else {
            if ($before > 0) {
                $where .= ' AND m.id < ?';
                $params[] = $before;
            }
            $order = 'DESC';
        }
        $rows = $this->db->fetchAll("SELECT m.*, u.full_name AS sender_name, r.body AS reply_body, r.type AS reply_type, r.direction AS reply_dir
              FROM wa_messages m LEFT JOIN users u ON u.id = m.sent_by LEFT JOIN wa_messages r ON r.id = m.reply_to_id
             WHERE {$where} ORDER BY m.id {$order} LIMIT 40", $params);
        if ($order === 'DESC') {
            $rows = array_reverse($rows);
        }
        $att = [];
        if ($rows) {
            foreach ($this->db->fetchAll('SELECT id, message_id, mime_type, filename, file_size, download_status FROM wa_attachments WHERE message_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ')') as $a) {
                $att[(int) $a['message_id']] = $a;
            }
        }
        if (!$before) {
            WaInbox::markRead($id);
        }
        $this->json(['success' => true, 'items' => array_map(fn($m) => $this->msgView($m, $att[(int) $m['id']] ?? null), $rows), 'has_more' => !$after && count($rows) === 40]);
    }

    private function msgView(array $m, ?array $a): array
    {
        return ['id' => (int) $m['id'], 'dir' => $m['direction'], 'type' => $m['type'], 'body' => $m['body'], 'status' => $m['status'],
            'error' => $m['error_message'], 'at' => $m['created_at'], 'sender' => $m['sender_name'], 'auto' => $m['automation_code'],
            'template' => $m['template_name'], 'forwarded' => (bool) $m['is_forwarded'], 'queued_retry' => $m['status'] === 'queued' && $m['next_attempt_at'] !== null,
            'reply' => $m['reply_to_id'] ? ['id' => (int) $m['reply_to_id'], 'body' => mb_substr((string) $m['reply_body'], 0, 120), 'type' => $m['reply_type'], 'dir' => $m['reply_dir']] : null,
            'media' => $a ? ['id' => (int) $a['id'], 'mime' => $a['mime_type'], 'name' => $a['filename'], 'size' => $a['file_size'] ? (int) $a['file_size'] : null,
                'ready' => in_array($a['download_status'], ['done', 'local'], true), 'failed' => $a['download_status'] === 'failed', 'url' => url('whatsapp/media/' . $a['id'])] : null];
    }

    /**
     * Interrogation périodique : badge, liste si modifiée, nouveaux messages et statuts de la conversation ouverte.
     * Une seule requête légère toutes les quelques secondes.
     */
    public function poll(): void
    {
        $out = ['success' => true, 'unread_total' => WaInbox::unreadTotal()];
        [$vis, $params] = WaInbox::visibilitySql();
        $stamp = (string) $this->db->fetchColumn("SELECT CONCAT(COALESCE(MAX(v.last_message_at), ''), '|', COUNT(*), '|', COALESCE(SUM(v.unread_count), 0), '|', COALESCE(MAX(v.updated_at), ''))
                                                    FROM wa_conversations v WHERE {$vis}", $params);
        $out['stamp'] = md5($stamp);
        $conv = Request::int('conv');
        if ($conv > 0) {
            try {
                WaInbox::require($conv);
                $after = Request::int('after');
                $rows = $this->db->fetchAll('SELECT m.*, u.full_name AS sender_name, r.body AS reply_body, r.type AS reply_type, r.direction AS reply_dir FROM wa_messages m
                    LEFT JOIN users u ON u.id = m.sent_by LEFT JOIN wa_messages r ON r.id = m.reply_to_id WHERE m.conversation_id = ? AND m.id > ? ORDER BY m.id LIMIT 100', [$conv, $after]);
                $att = [];
                if ($rows) {
                    foreach ($this->db->fetchAll('SELECT id, message_id, mime_type, filename, file_size, download_status FROM wa_attachments WHERE message_id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ')') as $a) {
                        $att[(int) $a['message_id']] = $a;
                    }
                    if (array_filter($rows, static fn($r) => $r['direction'] === 'in')) {
                        WaInbox::markRead($conv);
                    }
                }
                $out['messages'] = array_map(fn($m) => $this->msgView($m, $att[(int) $m['id']] ?? null), $rows);
                // Statuts (et médias téléchargés) des 60 derniers messages affichés
                $out['statuses'] = array_map(static fn($r) => ['id' => (int) $r['id'], 'status' => $r['status'], 'error' => $r['error_message'],
                    'media_ready' => $r['download_status'] !== null ? in_array($r['download_status'], ['done', 'local'], true) : null],
                    $this->db->fetchAll('SELECT m.id, m.status, m.error_message, a.download_status FROM wa_messages m LEFT JOIN wa_attachments a ON a.message_id = m.id
                                          WHERE m.conversation_id = ? ORDER BY m.id DESC LIMIT 60', [$conv]));
            } catch (\DomainException) {
                $out['conv_gone'] = true;
            }
        }
        $this->json($out);
    }

    public function panel(int $id): void
    {
        $this->guard(fn() => $this->json(['success' => true] + WaPos::panel($id)));
    }

    public function history(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $this->json(['success' => true, 'items' => array_map(static fn($e) => ['at' => $e['created_at'], 'user' => $e['full_name'] ?? 'Système', 'action' => $e['action'], 'details' => $e['details']],
                WaInbox::history($id))]);
        });
    }

    /** Pièce jointe : accès réservé aux utilisateurs connectés autorisés à voir la conversation. */
    public function media(int $id): void
    {
        $a = $this->db->fetch('SELECT a.*, m.conversation_id FROM wa_attachments a JOIN wa_messages m ON m.id = a.message_id WHERE a.id = ?', [$id]);
        try {
            if (!$a) {
                throw new \DomainException('Introuvable');
            }
            WaInbox::require((int) $a['conversation_id']);
        } catch (\DomainException) {
            http_response_code(404);
            exit;
        }
        $path = WaMedia::absolute($a['path']);
        if (!$path) {
            http_response_code(404);
            exit;
        }
        $mime = (string) ($a['mime_type'] ?: 'application/octet-stream');
        $inline = (bool) preg_match('#^(image/(jpeg|png|webp|gif)|video/mp4|audio/(ogg|mpeg|mp4|aac|amr)|application/pdf)$#', $mime) && !Request::int('download');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
        header('Cache-Control: private, max-age=86400');
        $name = preg_replace('/[^\w.\- ]+/u', '_', (string) ($a['filename'] ?: ('whatsapp-' . $id . '.' . pathinfo($path, PATHINFO_EXTENSION))));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        readfile($path);
        exit;
    }

    /* ------------------------------------------------------------------ Envoi */

    public function send(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $m = WaSender::sendText($id, (string) Request::post('text', ''), ['reply_to_id' => Request::int('reply_to') ?: null]);
            $this->sent($m);
        });
    }

    public function sendFile(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $f = WaMedia::validateUpload($_FILES['file'] ?? []);
            $m = WaSender::sendFile($id, $f['content'], $f['mime'], $f['name'], Request::string('caption') ?: null, ['reply_to_id' => Request::int('reply_to') ?: null]);
            $this->sent($m);
        });
    }

    public function sendTemplate(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $params = Request::post('params', []);
            $m = WaSender::sendTemplate($id, Request::int('template_id'), is_array($params) ? $params : []);
            $this->sent($m);
        });
    }

    public function retry(int $id): void
    {
        $this->guard(function () use ($id): void {
            $conv = (int) $this->db->fetchColumn('SELECT conversation_id FROM wa_messages WHERE id = ?', [$id]);
            WaInbox::require($conv);
            $this->sent(WaSender::retry($id));
        });
    }

    public function forward(int $id): void
    {
        $this->guard(function () use ($id): void {
            $to = Request::int('to');
            WaInbox::require($to);
            $this->sent(WaSender::forward($id, $to));
        });
    }

    private function sent(array $m): never
    {
        if ($m['status'] === 'failed') {
            $this->json(['success' => false, 'message' => 'Non envoyé : ' . $m['error_message'], 'id' => (int) $m['id']], 422);
        }
        $this->json(['success' => true, 'id' => (int) $m['id'], 'status' => $m['status'],
            'message' => $m['status'] === 'queued' ? 'Envoi différé (nouvel essai automatique) : ' . $m['error_message'] : null]);
    }

    /** Nouvelle conversation (numéro libre ou client du POS). */
    public function start(): void
    {
        $this->guard(function (): void {
            $cid = Request::int('customer_id') ?: null;
            $phone = Request::string('phone');
            if ($cid && $phone === '') {
                $c = $this->db->fetch('SELECT whatsapp, phone FROM customers WHERE id = ? AND deleted_at IS NULL', [$cid]);
                $phone = (string) ($c['whatsapp'] ?: ($c['phone'] ?? ''));
            }
            $id = WaInbox::start($phone, $cid);
            $this->json(['success' => true, 'id' => $id]);
        });
    }

    /* ------------------------------------------------------------------ Gestion de la conversation */

    public function read(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::markRead($id);
            $this->ok();
        });
    }

    public function unread(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::markUnread($id);
            $this->ok();
        });
    }

    public function assign(int $id): void
    {
        $this->guard(function () use ($id): void {
            $conv = WaInbox::require($id);
            $to = Request::int('user_id') ?: null;
            // Prendre une conversation libre : droit de réponse suffisant ; sinon droit d'attribution
            $selfTake = $to === Auth::id() && !$conv['assigned_to'];
            if (!$selfTake && !Auth::can('whatsapp.assign')) {
                throw new \DomainException('Seul un responsable peut attribuer ou transférer une conversation.');
            }
            WaInbox::assign($id, $to, (bool) Request::int('transfer'));
            $this->ok();
        });
    }

    public function status(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::setStatus($id, Request::string('status'));
            $this->ok();
        });
    }

    public function priority(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::setPriority($id, Request::string('priority'));
            $this->ok();
        });
    }

    public function tags(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $t = Request::post('tags', []);
            WaInbox::setTags($id, is_array($t) ? $t : []);
            $this->ok();
        });
    }

    public function note(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::addNote($id, (string) Request::post('body', ''));
            $this->ok();
        });
    }

    public function deleteNote(int $id, int $noteId): void
    {
        $this->guard(function () use ($id, $noteId): void {
            WaInbox::require($id);
            WaInbox::deleteNote($id, $noteId);
            $this->ok();
        });
    }

    public function followup(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::addFollowup($id, Request::string('due_at'), Request::string('note'));
            $this->ok();
        });
    }

    public function followupDone(int $id, int $fid): void
    {
        $this->guard(function () use ($id, $fid): void {
            WaInbox::require($id);
            WaInbox::closeFollowup($id, $fid, Request::string('status', 'done'));
            $this->ok();
        });
    }

    public function consent(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::setConsent($id, Request::string('consent'), 'Agent : ' . (Auth::user()['full_name'] ?? ''));
            $this->ok();
        });
    }

    public function linkCustomer(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            WaInbox::linkCustomer($id, Request::int('customer_id') ?: null);
            $this->ok();
        });
    }

    public function createCustomer(int $id): void
    {
        $this->guard(function () use ($id): void {
            if (!Auth::can('customers.create')) {
                throw new \DomainException('Permission insuffisante pour créer un client.');
            }
            WaInbox::require($id);
            $cid = WaInbox::createCustomer($id, $_POST);
            $this->json(['success' => true, 'customer_id' => $cid]);
        });
    }

    /** Disponibilité et signature de l'agent connecté. */
    public function me(): void
    {
        $this->guard(function (): void {
            $sig = mb_substr(trim(Request::string('signature')), 0, 100);
            $this->db->query('INSERT INTO wa_agents (user_id, is_available, signature) VALUES (?,?,?) ON DUPLICATE KEY UPDATE is_available = VALUES(is_available), signature = VALUES(signature)',
                [Auth::id(), Request::int('is_available') ? 1 : 0, $sig !== '' ? $sig : null]);
            $this->ok();
        });
    }

    /** Langue de l'interface (français / arabe). */
    public function locale(): void
    {
        try {
            \App\Core\Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            \App\Core\Session::flash('danger', $e->getMessage());
        }
        $this->redirect('whatsapp');
    }

    /* ------------------------------------------------------------------ POS */

    public function sendDocument(int $id): void
    {
        $this->guard(fn() => $this->sent(WaPos::sendDocument($id, Request::string('type'), Request::int('doc_id'))));
    }

    public function convertQuotation(int $id): void
    {
        $this->guard(function () use ($id): void {
            $so = WaPos::convertQuotation($id, Request::int('quotation_id'));
            $this->json(['success' => true, 'url' => url('sales-orders/' . $so)]);
        });
    }

    public function draftText(int $id): void
    {
        $this->guard(fn() => $this->json(['success' => true, 'text' => WaPos::draftText($id, Request::string('kind'), Request::int('doc_id'))]));
    }

    public function analyze(int $id): void
    {
        $this->guard(function () use ($id): void {
            WaInbox::require($id);
            $this->json(['success' => true, 'analysis' => WaAssistant::analyze($id)]);
        });
    }

    public function draftQuotation(int $id): void
    {
        $this->guard(function () use ($id): void {
            if (!Auth::can('quotations.create')) {
                throw new \DomainException('Permission insuffisante pour créer un devis.');
            }
            WaInbox::require($id);
            $lines = Request::post('lines', []);
            $qid = WaAssistant::draftQuotation($id, is_array($lines) ? $lines : []);
            $this->json(['success' => true, 'url' => url('quotations/' . $qid), 'id' => $qid]);
        });
    }

    /* ------------------------------------------------------------------ */

    private function ok(): never
    {
        $this->json(['success' => true]);
    }

    /** Exécute une action ; les erreurs métier deviennent un message JSON lisible (422). */
    private function guard(callable $fn): void
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
