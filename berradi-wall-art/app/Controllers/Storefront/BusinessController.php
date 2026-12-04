<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\Auth;
use App\Services\Sales\Business;
use App\Services\SeoService;

/** v2.3 business customers: landing, pro account request, bulk order form, quote request. */
final class BusinessController extends Controller
{
    private function guard(): void
    {
        if (!Business::enabled()) {
            throw new HttpException(404);
        }
    }

    public function index(): Response
    {
        $this->guard();
        $c = Auth::customer();
        return $this->view('storefront/business/index', [
            'account' => $c !== null ? Business::account((int) $c['id']) : null,
            'sectors' => Business::SECTORS,
            'seo' => SeoService::page(__('b2b.page_title', ['brand' => brand()]), __('b2b.page_intro'), ['canonical' => '/business']),
        ]);
    }

    public function apply(): Response
    {
        $this->guard();
        $c = Auth::customer();
        if ($c === null) {
            return $this->redirectRoute('customer.login');
        }
        $d = $this->validate([
            'company_name' => 'required|max:150', 'ice' => ['nullable', 'regex:/^[0-9]{15}$/'], 'business_sector' => 'required|in:' . implode(',', Business::SECTORS),
        ], ['company_name' => __('b2b.company'), 'ice' => 'ICE', 'business_sector' => __('b2b.sector')]);
        $acc = Business::account((int) $c['id']);
        if (($acc['business_status'] ?? 'none') === 'approved') {
            return $this->redirectRoute('business.index');
        }
        Business::apply((int) $c['id'], trim((string) $d['company_name']), $d['ice'] ?? null, (string) $d['business_sector']);
        $this->flash('success', __('b2b.request_sent'));
        return $this->redirectRoute('business.index');
    }

    public function quoteForm(): Response
    {
        $this->guard();
        $c = Auth::customer();
        $acc = $c !== null ? Business::account((int) $c['id']) : null;
        return $this->view('storefront/business/quote', [
            'prefill' => [
                'company_name' => $acc['company_name'] ?? '', 'ice' => $acc['ice'] ?? '',
                'contact_name' => $c !== null ? trim($c['first_name'] . ' ' . $c['last_name']) : '', 'email' => $c['email'] ?? '', 'phone' => $c['phone'] ?? '',
            ],
            'seo' => SeoService::page(__('b2b.quote_title'), __('b2b.quote_intro'), ['canonical' => '/business/quote']),
        ]);
    }

    public function quoteSend(): Response
    {
        $this->guard();
        if (trim((string) $this->request->input('website', '')) !== '') { // honeypot
            $this->flash('success', __('b2b.quote_sent', ['ref' => '—']));
            return $this->redirectRoute('business.quote');
        }
        $d = $this->validate([
            'company_name' => 'required|max:150', 'ice' => ['nullable', 'regex:/^[0-9]{15}$/'], 'contact_name' => 'required|max:150',
            'email' => 'required|email', 'phone' => 'required|phone', 'city' => 'nullable|max:100',
            'product_type' => 'nullable|in:' . implode(',', Business::PRODUCT_TYPES), 'quantity' => 'required|integer|between:1,100000',
            'budget' => 'nullable|max:60', 'needed_by' => 'nullable|date', 'message' => 'required|min:15|max:4000',
        ], [
            'company_name' => __('b2b.company'), 'contact_name' => __('b2b.contact'), 'quantity' => __('b2b.quantity'),
            'needed_by' => __('b2b.needed_by'), 'message' => __('b2b.message'),
        ]);
        if (!empty($d['needed_by']) && strtotime((string) $d['needed_by']) < strtotime('today')) {
            throw new \App\Core\ValidationException(['needed_by' => __('b2b.err_past')], $this->request->all());
        }
        $c = Auth::customer();
        $ref = Business::createQuoteRequest($d, $c !== null ? (int) $c['id'] : null, $this->request->ip());
        $this->flash('success', __('b2b.quote_sent', ['ref' => $ref]));
        return $this->redirectRoute('business.quote');
    }

    public function bulkForm(): Response
    {
        $this->guard();
        $c = Auth::customer();
        return $this->view('storefront/business/bulk', [
            'catalogue' => Business::bulkCatalogue(),
            'pro' => Business::discountPercent($c),
            'seo' => SeoService::page(__('b2b.bulk_title'), __('b2b.bulk_intro'), ['canonical' => '/business/order', 'noindex' => true]),
        ]);
    }

    public function bulkAdd(): Response
    {
        $this->guard();
        $rows = [];
        $pick = (array) $this->request->input('line', []);
        $qty = (array) $this->request->input('qty', []);
        foreach (array_slice($pick, 0, 30, true) as $k => $v) {
            if (is_string($v) && preg_match('/^(\d{1,10})(?::(\d{1,10}))?$/', $v, $m)) {
                $rows[] = ['product_id' => (int) $m[1], 'variant_id' => isset($m[2]) ? (int) $m[2] : null, 'quantity' => (int) ($qty[$k] ?? 0)];
            }
        }
        $r = Business::addBulk($rows);
        if ($r['added'] === 0) {
            $this->flash('danger', $r['errors'] !== [] ? implode(' ', array_unique($r['errors'])) : __('b2b.err_bulk_empty'));
            return $this->redirectRoute('business.order');
        }
        if ($r['errors'] !== []) {
            $this->flash('warning', implode(' ', array_unique($r['errors'])));
        } else {
            $this->flash('success', __('packs.added', ['n' => $r['added']]));
        }
        return $this->redirectRoute('cart.index');
    }
}
