<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\ActivityLogger;
use App\Services\Auth;
use App\Services\Marketing\CampaignReport;
use App\Services\Sales\ConfirmationDesk;
use App\Services\Sales\OrderRisk;
use App\Services\Sales\WorkflowException;

/** v3.3 Ventes → Confirmation: confirm new orders, log calls, see the risk, block fake numbers, delivery performance. */
final class ConfirmationController extends Controller
{
    public const TABS = ['queue', 'performance', 'blocked'];

    public function index(): Response
    {
        $tab = in_array($this->request->str('tab'), self::TABS, true) ? $this->request->str('tab') : 'queue';
        $data = ['tab' => $tab];
        if ($tab === 'queue') {
            $filter = in_array($this->request->str('filter'), ['all', 'todo', 'risky'], true) ? $this->request->str('filter') : 'all';
            $data += ['filter' => $filter, 'orders' => ConfirmationDesk::queue($filter), 'counts' => ConfirmationDesk::counts()];
        } elseif ($tab === 'performance') {
            $days = (int) $this->request->query('days', 30);
            $range = CampaignReport::range($days, $this->request->str('from') ?: null, $this->request->str('to') ?: null);
            $data += ['days' => in_array($days, CampaignReport::PERIODS, true) ? $days : 30, 'range' => $range, 'custom' => $this->request->str('from') !== '',
                'perf' => ConfirmationDesk::performance($range['from'], $range['to'])];
        } else {
            $data['blocked'] = Database::instance()->fetchAll('SELECT b.*, u.name AS user_name, o.order_number FROM blocked_phones b
                LEFT JOIN users u ON u.id = b.created_by LEFT JOIN orders o ON o.id = b.order_id ORDER BY b.created_at DESC LIMIT 300');
        }
        return $this->view('admin/confirmation/index', $data + ['title' => __('confirm.title')]);
    }

    public function call(string $id): Response
    {
        $outcome = $this->request->str('outcome');
        $back = (string) $this->request->input('back', '');
        $back = preg_match('#^/[A-Za-z0-9/_\-?=&%.]*$#', $back) && !str_starts_with($back, '//') ? $back : route('admin.confirmation');
        try {
            $status = ConfirmationDesk::log((int) $id, $outcome, mb_substr($this->request->str('note'), 0, 255), $this->request->str('callback_at') ?: null,
                (int) (Auth::user()['id'] ?? 0) ?: null, $this->request->bool('block'));
        } catch (\InvalidArgumentException $e) {
            throw new ValidationException([$e->getMessage() === 'callback_at' ? 'callback_at' : 'outcome' => __('confirm.err_' . ($e->getMessage() === 'callback_at' ? 'callback' : 'outcome'))], $this->request->all());
        } catch (WorkflowException $e) {
            $this->flash('error', $e->getMessage());
            return $this->redirect($back);
        }
        ActivityLogger::log('confirm.' . $outcome, 'order', (int) $id, $status);
        $this->flash('success', __('confirm.logged_' . $outcome));
        return $this->redirect($back);
    }

    public function block(): Response
    {
        $d = $this->validate(['phone' => 'required|phone', 'reason' => 'nullable|max:255'], ['phone' => __('auth.phone')]);
        if (!OrderRisk::block((string) $d['phone'], $d['reason'] ?? null, null, (int) (Auth::user()['id'] ?? 0) ?: null)) {
            throw new ValidationException(['phone' => __('confirm.err_phone')], $this->request->all());
        }
        ActivityLogger::log('confirm.blocked', null, null, OrderRisk::phoneKey((string) $d['phone']));
        $this->flash('success', __('confirm.blocked_ok'));
        return $this->redirect(route('admin.confirmation') . '?tab=blocked');
    }

    public function unblock(): Response
    {
        $phone = mb_substr($this->request->str('phone'), 0, 30);
        OrderRisk::unblock($phone);
        ActivityLogger::log('confirm.unblocked', null, null, OrderRisk::phoneKey($phone));
        $this->flash('success', __('confirm.unblocked_ok'));
        return $this->redirect(route('admin.confirmation') . '?tab=blocked');
    }
}
