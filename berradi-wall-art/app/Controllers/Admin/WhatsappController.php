<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Sales\WhatsappMessages;
use App\Services\SettingsService;

/** v2.3 Ventes → WhatsApp: messages to send at each order step, and their templates. */
final class WhatsappController extends Controller
{
    public function index(): Response
    {
        $tpl = [];
        foreach (WhatsappMessages::STEPS as $s) {
            foreach (['fr', 'ar'] as $l) {
                $tpl[$s][$l] = WhatsappMessages::template($s, $l);
            }
        }
        return $this->view('admin/whatsapp/index', ['due' => WhatsappMessages::due(), 'tpl' => $tpl, 'hasNumber' => (string) setting('company_whatsapp', '') !== '']);
    }

    /** Log the message as sent and open WhatsApp with it. */
    public function open(string $order, string $step): Response
    {
        if (!in_array($step, WhatsappMessages::STEPS, true)) {
            throw new HttpException(404);
        }
        $o = Database::instance()->fetch('SELECT * FROM orders WHERE id = ?', [(int) $order]);
        if ($o === null) {
            throw new HttpException(404);
        }
        $link = WhatsappMessages::link($o, $step);
        if ($link === '') {
            $this->flash('danger', __('whatsapp.no_phone'));
            return $this->back();
        }
        WhatsappMessages::markSent((int) $o['id'], $step, (int) Auth::user()['id']);
        ActivityLogger::log('whatsapp.sent', 'order', (int) $o['id'], $step);
        return $this->redirect($link);
    }

    public function templates(): Response
    {
        foreach (WhatsappMessages::STEPS as $s) {
            foreach (['fr', 'ar'] as $l) {
                $v = trim(str_replace("\r", '', $this->request->str('tpl_' . $s . '_' . $l)));
                $v = mb_substr($v, 0, 1000);
                // the default text is not stored: a later translation update still reaches the shop
                SettingsService::set('wa_tpl_' . $s . '_' . $l, $v === \App\Core\Translator::get('whatsapp.tpl_' . $s, [], $l) ? '' : $v, 'whatsapp', 'string');
            }
        }
        SettingsService::set('whatsapp_review_days', (string) max(0, min(30, $this->request->int('whatsapp_review_days', 3))), 'whatsapp', 'int');
        ActivityLogger::log('whatsapp.templates', null, null);
        $this->flash('success', __('settings.saved'));
        return $this->redirect(route('admin.whatsapp.index') . '#templates');
    }
}
