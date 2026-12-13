<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\WhatsApp\WaAccounts;
use App\Services\WhatsApp\WaAutomation;
use App\Services\WhatsApp\WaException;
use App\Services\WhatsApp\WaWebhook;

/** Configuration de WhatsApp (droit whatsapp.manage). Les secrets ne sont jamais renvoyés au navigateur. */
final class WhatsAppSettingsController extends Controller
{
    public function index(): void
    {
        $accounts = array_map(static function (array $a): array {
            $a['has_token'] = !empty($a['access_token']);
            $a['has_secret'] = !empty($a['app_secret']);
            unset($a['access_token'], $a['app_secret']);
            return $a;
        }, WaAccounts::all());
        $acc = $accounts[0] ?? null;
        $this->view('whatsapp/settings', [
            'title' => t('wa.settings'), 'tab' => Request::string('tab', 'account'), 'accounts' => $accounts,
            // ?account=0 : formulaire vierge pour ajouter un numéro ; ?account=ID : ce compte ; sinon le premier
            'edit' => isset($_GET['account']) ? (array_values(array_filter($accounts, static fn($a) => (int) $a['id'] === Request::int('account')))[0] ?? null) : $acc,
            'webhookUrl' => url('whatsapp/webhook'),
            'templates' => $acc ? WaAccounts::templates(null, false) : [],
            'automations' => WaAutomation::all(), 'variables' => WaAutomation::VARIABLES,
            'tags' => $this->db->fetchAll('SELECT t.*, (SELECT COUNT(*) FROM wa_conversation_tags ct WHERE ct.tag_id = t.id) AS uses FROM wa_tags t ORDER BY t.name'),
            'agents' => $this->db->fetchAll("SELECT u.id, u.full_name, r.name AS role, a.is_available, a.auto_assign, a.max_open, a.signature, a.last_seen_at,
                    (SELECT COUNT(*) FROM wa_conversations v WHERE v.assigned_to = u.id AND v.status <> 'closed') AS open_count
                   FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN wa_agents a ON a.user_id = u.id
                  WHERE u.deleted_at IS NULL AND u.is_active = 1 AND EXISTS (SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
                        WHERE rp.role_id = u.role_id AND p.code = 'whatsapp.reply') ORDER BY u.full_name"),
            'events' => $this->db->fetchAll('SELECT id, status, error, attempts, created_at, processed_at, LENGTH(payload) AS size FROM wa_webhook_events ORDER BY id DESC LIMIT 50'),
            'hours' => Settings::get('wa_business_hours', []),
        ]);
    }

    public function saveAccount(): void
    {
        $id = Request::int('id') ?: null;
        try {
            $id = WaAccounts::save($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'whatsapp/settings', ['tab' => 'account']);
        }
        Session::flash('success', 'Compte WhatsApp enregistré. Testez la connexion puis synchronisez les modèles.');
        $this->redirect('whatsapp/settings', ['tab' => 'account', 'account' => $id]);
    }

    public function testAccount(int $id): void
    {
        $r = WaAccounts::test($id);
        Session::flash($r['ok'] ? 'success' : 'danger', $r['message']);
        $this->redirect('whatsapp/settings', ['tab' => 'account', 'account' => $id]);
    }

    public function syncTemplates(int $id): void
    {
        try {
            $n = WaAccounts::syncTemplates($id);
            Session::flash('success', $n . ' modèle(s) synchronisé(s) depuis Meta.');
        } catch (WaException | \DomainException $e) {
            Session::flash('danger', 'Synchronisation impossible : ' . $e->getMessage());
        }
        $this->redirect('whatsapp/settings', ['tab' => 'templates']);
    }

    public function saveAutomation(string $code): void
    {
        try {
            WaAutomation::save($code, $_POST, (int) Auth::id());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'whatsapp/settings', ['tab' => 'automations']);
        }
        AuditLog::log('update', 'whatsapp', 'wa_automation', null, 'Automatisation WhatsApp modifiée : ' . $code);
        Session::flash('success', 'Automatisation enregistrée.');
        $this->redirect('whatsapp/settings', ['tab' => 'automations']);
    }

    public function saveTag(): void
    {
        $name = mb_substr(trim(Request::string('name')), 0, 50);
        $color = preg_match('/^#[0-9a-f]{6}$/i', Request::string('color')) ? Request::string('color') : '#6c757d';
        if ($name === '') {
            $this->fail('Nom d\'étiquette obligatoire.', 'whatsapp/settings', ['tab' => 'tags']);
        }
        $this->db->query('INSERT INTO wa_tags (name, color) VALUES (?, ?) ON DUPLICATE KEY UPDATE color = VALUES(color)', [$name, $color]);
        Session::flash('success', 'Étiquette enregistrée.');
        $this->redirect('whatsapp/settings', ['tab' => 'tags']);
    }

    public function deleteTag(int $id): void
    {
        $this->db->query('DELETE FROM wa_tags WHERE id = ?', [$id]);
        Session::flash('success', 'Étiquette supprimée.');
        $this->redirect('whatsapp/settings', ['tab' => 'tags']);
    }

    public function saveAgents(): void
    {
        $rows = Request::post('agents', []);
        foreach (is_array($rows) ? $rows : [] as $uid => $a) {
            if (!ctype_digit((string) $uid)) {
                continue;
            }
            $this->db->query('INSERT INTO wa_agents (user_id, is_available, auto_assign, max_open) VALUES (?,?,?,?)
                              ON DUPLICATE KEY UPDATE is_available = VALUES(is_available), auto_assign = VALUES(auto_assign), max_open = VALUES(max_open)',
                [(int) $uid, !empty($a['is_available']) ? 1 : 0, !empty($a['auto_assign']) ? 1 : 0, max(1, min(500, (int) ($a['max_open'] ?? 30)))]);
        }
        AuditLog::log('update', 'whatsapp', null, null, 'Agents WhatsApp mis à jour');
        Session::flash('success', 'Agents enregistrés.');
        $this->redirect('whatsapp/settings', ['tab' => 'agents']);
    }

    public function saveGeneral(): void
    {
        $hours = [];
        foreach (range(1, 7) as $d) {
            $o = Request::string('open_' . $d);
            $c = Request::string('close_' . $d);
            if (preg_match('/^\d{2}:\d{2}$/', $o) && preg_match('/^\d{2}:\d{2}$/', $c) && $o < $c) {
                $hours[(string) $d] = [$o, $c];
            }
        }
        Settings::set('wa_business_hours', $hours, 'whatsapp', 'json');
        Settings::set('wa_enabled', (bool) Request::int('wa_enabled'), 'whatsapp', 'bool');
        Settings::set('wa_auto_assign', (bool) Request::int('wa_auto_assign'), 'whatsapp', 'bool');
        Settings::set('wa_inbound_consent', (bool) Request::int('wa_inbound_consent'), 'whatsapp', 'bool');
        Settings::set('wa_ai_enabled', (bool) Request::int('wa_ai_enabled'), 'whatsapp', 'bool');
        Settings::set('wa_poll_seconds', max(3, min(60, Request::int('wa_poll_seconds', 5))), 'whatsapp', 'int');
        Settings::set('wa_media_max_mb', max(1, min(100, Request::int('wa_media_max_mb', 16))), 'whatsapp', 'int');
        Settings::set('wa_event_retention_days', max(3, min(365, Request::int('wa_event_retention_days', 30))), 'whatsapp', 'int');
        AuditLog::log('update', 'whatsapp', null, null, 'Réglages WhatsApp modifiés');
        Session::flash('success', 'Réglages enregistrés.');
        $this->redirect('whatsapp/settings', ['tab' => 'general']);
    }

    public function retryEvent(int $id): void
    {
        $this->db->query("UPDATE wa_webhook_events SET status = 'received' WHERE id = ? AND status = 'failed'", [$id]);
        WaWebhook::process($id);
        $st = (string) $this->db->fetchColumn('SELECT status FROM wa_webhook_events WHERE id = ?', [$id]);
        Session::flash($st === 'failed' ? 'danger' : 'success', 'Évènement ' . $id . ' : ' . $st . '.');
        $this->redirect('whatsapp/settings', ['tab' => 'events']);
    }
}
