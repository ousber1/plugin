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
use App\Services\Crypt;
use App\Services\Http\HttpException as ApiException;
use App\Services\Sales\WorkflowException;
use App\Services\SettingsService;
use App\Services\Shipping\YouCanShip;

/** v2.8 YouCan Ship: account settings and choices (shipping.manage); parcels from an order (shipments.manage). */
final class YouCanShipController extends Controller
{
    public function index(): Response
    {
        $recent = Database::instance()->fetchAll(
            'SELECT s.*, o.order_number, o.customer_name, o.shipping_city FROM shipments s JOIN orders o ON o.id = s.order_id
             WHERE s.provider = ? ORDER BY s.id DESC LIMIT 30',
            [YouCanShip::PROVIDER]
        );
        return $this->view('admin/shipping/youcan_ship', [
            'title' => 'YouCan Ship',
            'recent' => $recent,
            'addresses' => YouCanShip::cached('addresses'),
            'companies' => YouCanShip::cached('companies'),
            'citiesCount' => count(YouCanShip::cached('cities')),
        ]);
    }

    public function save(): Response
    {
        $d = $this->validate([
            'ycship_email' => 'nullable|email|max:190',
            'ycship_password' => 'nullable|max:190',
            'ycship_pickup_address_id' => 'nullable|max:40',
            'ycship_company_id' => 'nullable|max:40',
            'ycship_collect_type' => 'required|in:1,2',
            'ycship_note' => 'nullable|max:150',
        ], ['ycship_email' => __('ycship.email')]);
        $email = trim((string) ($d['ycship_email'] ?? ''));
        if ($email !== (string) setting('ycship_email', '')) {
            SettingsService::set('ycship_token', '', 'youcan_ship', 'string');
        }
        SettingsService::set('ycship_email', $email, 'youcan_ship', 'string');
        $pass = (string) ($d['ycship_password'] ?? '');
        if ($this->request->bool('clear_password')) {
            SettingsService::set('ycship_password', '', 'youcan_ship', 'string');
            SettingsService::set('ycship_token', '', 'youcan_ship', 'string');
        } elseif ($pass !== '') {
            // empty field = keep the stored password (never shown again)
            SettingsService::set('ycship_password', Crypt::encrypt($pass), 'youcan_ship', 'string');
            SettingsService::set('ycship_token', '', 'youcan_ship', 'string');
        }
        foreach (['addresses' => 'ycship_pickup_address_id', 'companies' => 'ycship_company_id'] as $list => $key) {
            $v = trim((string) ($d[$key] ?? ''));
            if ($v !== '' && !in_array($v, array_column(YouCanShip::cached($list), 'id'), true)) {
                throw new ValidationException([$key => __('ycship.err_choice')], $this->request->all());
            }
            SettingsService::set($key, $v, 'youcan_ship', 'string');
        }
        SettingsService::set('ycship_collect_type', (string) $d['ycship_collect_type'], 'youcan_ship', 'string');
        SettingsService::set('ycship_note', trim((string) ($d['ycship_note'] ?? '')), 'youcan_ship', 'string');
        $on = $this->request->bool('ycship_enabled');
        if ($on && (!YouCanShip::configured() || (string) setting('ycship_pickup_address_id', '') === '' || (string) setting('ycship_company_id', '') === '')) {
            SettingsService::set('ycship_enabled', false, 'youcan_ship', 'bool');
            $this->flash('warning', __('ycship.err_enable'));
            return $this->redirectRoute('admin.youcan_ship');
        }
        SettingsService::set('ycship_enabled', $on, 'youcan_ship', 'bool');
        ActivityLogger::log('settings.youcan_ship', 'settings', null, $on ? 'on' : 'off');
        $this->flash('success', __('common.saved'));
        return $this->redirectRoute('admin.youcan_ship');
    }

    public function connect(): Response
    {
        try {
            $n = YouCanShip::connect();
            $this->flash('success', __('ycship.connected', ['a' => $n['addresses'], 'c' => $n['companies'], 'v' => $n['cities']]));
        } catch (ApiException $e) {
            $this->flash('danger', $e->getMessage());
        }
        return $this->redirectRoute('admin.youcan_ship');
    }

    public function createForOrder(string $id): Response
    {
        $order = Database::instance()->fetch('SELECT id FROM orders WHERE id = ?', [(int) $id]);
        if ($order === null) {
            throw new HttpException(404);
        }
        $d = $this->validate(['ycship_city' => 'required|max:100', 'ycship_note' => 'nullable|max:150'], ['ycship_city' => __('ycship.city')]);
        try {
            YouCanShip::createForOrder((int) $order['id'], (string) $d['ycship_city'], (string) ($d['ycship_note'] ?? ''), (int) (Auth::user()['id'] ?? 0) ?: null);
            $this->flash('success', __('ycship.created'));
        } catch (ApiException | WorkflowException $e) {
            $this->flash('danger', $e->getMessage());
        }
        return $this->redirect(route('admin.orders.show', ['id' => $order['id']]) . '#shipping');
    }

    public function sync(string $id): Response
    {
        $s = Database::instance()->fetch('SELECT id, order_id FROM shipments WHERE id = ? AND provider = ?', [(int) $id, YouCanShip::PROVIDER]);
        if ($s === null) {
            throw new HttpException(404);
        }
        try {
            $new = YouCanShip::sync((int) $s['id'], (int) (Auth::user()['id'] ?? 0) ?: null);
            $this->flash('success', $new !== null ? __('ycship.synced_new', ['status' => __('orders.ship_' . $new)]) : __('ycship.synced_same'));
        } catch (ApiException | WorkflowException $e) {
            $this->flash('danger', $e->getMessage());
        }
        $back = $this->request->str('back') === 'list' ? route('admin.youcan_ship') : route('admin.orders.show', ['id' => $s['order_id']]) . '#shipping';
        return $this->redirect($back);
    }
}
