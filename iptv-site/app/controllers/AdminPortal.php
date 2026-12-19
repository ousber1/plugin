<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Audit, Auth, DB, Gifts, Mailer, Notify, Portal, Settings};

/** Admin: support tickets, gift codes and the customer portal content editor. */
final class AdminPortal
{
    /* ---------- Support tickets ---------- */

    public static function tickets(): void
    {
        Auth::requireAdmin();
        $st = query('status', 'open');
        $q  = trim(query('q'));
        $w  = [];
        $p  = [];
        if (in_array($st, ['open', 'answered', 'closed'], true)) {
            $w[] = 'm.status = ?';
            $p[] = $st;
        }
        if ($q !== '') {
            $w[] = '(m.subject LIKE ? OR m.email LIKE ? OR m.name LIKE ? OR m.id = ?)';
            array_push($p, "%$q%", "%$q%", "%$q%", (int) ltrim($q, '#'));
        }
        $rows = DB::all('SELECT m.*, (SELECT COUNT(*) FROM message_replies r WHERE r.message_id = m.id AND r.is_staff < 2) replies FROM messages m' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY m.is_read ASC, COALESCE(m.updated_at, m.created_at) DESC LIMIT 200', $p);
        $counts = DB::one("SELECT SUM(status = 'open') o, SUM(status = 'answered') a, SUM(status = 'closed') c, COUNT(*) t FROM messages");
        Admin::render('tickets', 'messages', ['rows' => $rows, 'st' => $st, 'q' => $q, 'tc' => $counts]);
    }

    public static function ticket(string $id): void
    {
        Auth::requireAdmin();
        $t = DB::one('SELECT * FROM messages WHERE id = ?', [(int) $id]);
        if (!$t) {
            redirect('admin/messages');
        }
        DB::update('messages', ['is_read' => 1], 'id = ?', [$t['id']]);
        Admin::render('ticket', 'messages', [
            't' => $t,
            'replies' => DB::all('SELECT r.*, u.name author FROM message_replies r LEFT JOIN users u ON u.id = r.user_id WHERE r.message_id = ? ORDER BY r.id', [$t['id']]),
            'sub' => $t['subscription_id'] ? DB::one('SELECT id, nickname, status, expires_at FROM subscriptions WHERE id = ?', [$t['subscription_id']]) : null,
            'others' => $t['user_id'] ? DB::all('SELECT id, subject, status, created_at FROM messages WHERE user_id = ? AND id <> ? ORDER BY id DESC LIMIT 5', [$t['user_id'], $t['id']]) : [],
        ]);
    }

    public static function ticketAction(string $id): void
    {
        $admin = Auth::requireAdmin();
        $t = DB::one('SELECT * FROM messages WHERE id = ?', [(int) $id]);
        if (!$t) {
            redirect('admin/messages');
        }
        $do   = post('do');
        $body = mb_substr(trim(post('message')), 0, 5000);
        if ($do === 'reply' || $do === 'note') {
            if (mb_strlen($body) < 2) {
                flash('error', 'Write a message first.');
                redirect('admin/messages/' . $t['id']);
            }
            DB::insert('message_replies', ['message_id' => $t['id'], 'user_id' => $admin['id'], 'is_staff' => $do === 'note' ? 2 : 1, 'body' => $body, 'created_at' => now()]);
            if ($do === 'reply') {
                $close = post('close') === '1';
                DB::update('messages', ['status' => $close ? 'closed' : 'answered', 'user_unread' => 1, 'updated_at' => now()], 'id = ?', [$t['id']]);
                $site = (string) setting('site_name');
                if ($t['user_id']) {
                    Notify::user((int) $t['user_id'], 'New reply on ticket #' . $t['id'], mb_substr($body, 0, 140), null, false);
                }
                Mailer::send($t['email'], 'Re: ' . $t['subject'] . ' [#' . $t['id'] . ']', $body . "\n\n— $site support" . ($t['user_id'] ? "\n\nView the ticket: " . abs_url('account/support/' . $t['id']) : ''));
                Audit::log('ticket_replied', 'ticket#' . $t['id']);
                flash('success', 'Reply sent to the customer.');
            } else {
                Audit::log('ticket_note', 'ticket#' . $t['id']);
                flash('success', 'Internal note added (not visible to the customer).');
            }
        } elseif ($do === 'status' && in_array(post('status'), ['open', 'answered', 'closed'], true)) {
            DB::update('messages', ['status' => post('status'), 'updated_at' => now()], 'id = ?', [$t['id']]);
            Audit::log('ticket_status', 'ticket#' . $t['id'], ['status' => post('status')]);
            flash('success', 'Status updated.');
        }
        redirect('admin/messages/' . $t['id']);
    }

    /* ---------- Gift codes ---------- */

    public static function gifts(): void
    {
        Auth::requireAdmin();
        $st = query('status');
        $w  = in_array($st, ['issued', 'redeemed', 'void'], true) ? 'WHERE g.status = ?' : '';
        $rows = DB::all("SELECT g.*, o.number, b.email buyer_email, r.email redeemer_email, ro.number redeem_number FROM gift_codes g JOIN orders o ON o.id = g.order_id JOIN users b ON b.id = g.buyer_id LEFT JOIN users r ON r.id = g.redeemed_by LEFT JOIN orders ro ON ro.id = g.redeemed_order_id $w ORDER BY g.id DESC LIMIT 200", $w ? [$st] : []);
        Admin::render('gifts', 'gifts', ['rows' => $rows, 'st' => $st]);
    }

    public static function giftVoid(string $id): void
    {
        Auth::requireAdmin();
        $reason = mb_substr(trim(post('reason')), 0, 190);
        if ($reason === '') {
            flash('error', 'Add a reason.');
            redirect('admin/gifts');
        }
        $n = DB::update('gift_codes', ['status' => 'void'], "id = ? AND status = 'issued'", [(int) $id]);
        if ($n === 1) {
            Audit::log('gift_voided', 'gift#' . (int) $id, ['reason' => $reason]);
            flash('success', 'Gift code cancelled.');
        } else {
            flash('error', 'Only unused codes can be cancelled.');
        }
        redirect('admin/gifts');
    }

    /* ---------- Customer portal content ---------- */

    public static function portal(): void
    {
        Auth::requireAdmin();
        Admin::render('portal', 'portal', ['P' => Portal::all(), 'tab' => query('tab', 'dashboard'), 'cats' => (string) setting('ticket_categories', "Activation\nBilling & payments\nSetup help\nPlayback issue\nOther")]);
    }

    public static function portalSave(): void
    {
        Auth::requireAdmin();
        $in  = $_POST['p'] ?? [];
        $cur = Portal::all();
        $tab = post('tab', 'dashboard');
        $clean = Portal::clean(is_array($in) ? array_replace($cur, $in) : $cur);
        // Checkboxes of the submitted tab only (others keep their value).
        $boxes = ['dashboard' => [['notice', 'on'], ['sidebar_ref_on'], ['sidebar_gift_on']], 'apps' => [['release', 'on']]][$tab] ?? [];
        foreach ($boxes as $path) {
            $set = count($path) === 2 ? !empty($in[$path[0]][$path[1]]) : !empty($in[$path[0]]);
            if (count($path) === 2) {
                $clean[$path[0]][$path[1]] = $set ? '1' : '0';
            } else {
                $clean[$path[0]] = $set ? '1' : '0';
            }
        }
        // Lists sent by the current tab replace the old ones even when emptied.
        foreach (['apps' => ['devices', 'whats_new', 'players'], 'plans' => ['included', 'guides']][$tab] ?? [] as $list) {
            if (!isset($in[$list])) {
                $clean[$list] = [];
            }
        }
        if ($tab === 'dashboard') {
            Settings::set(['ticket_categories' => mb_substr(trim(str_replace("\r", '', post('ticket_categories'))), 0, 1000)]);
        }
        Settings::set(['portal_json' => json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        Audit::log('portal_saved', $tab);
        flash('success', 'Customer portal saved.');
        redirect('admin/portal?tab=' . rawurlencode($tab));
    }
}
