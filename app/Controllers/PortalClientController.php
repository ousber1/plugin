<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Session;
use App\Services\DocumentRenderer;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;
use App\Services\Portal\PortalCatalog;
use App\Services\Portal\PortalFiles;
use App\Services\Portal\PortalNotifier;
use App\Services\Portal\PortalOrders;
use App\Services\Portal\PortalPayments;

/**
 * SMART ORDER PORTAL PRO — espace client (client/…) : catalogue, configurateur, panier,
 * compte, demandes, devis, fichiers, paiements, documents et suivi public par QR code.
 * Le client n'accède qu'à ses propres demandes (jeton + identifiant du compte).
 */
final class PortalClientController extends Controller
{
    private ?array $pc = null;

    public function __construct()
    {
        parent::__construct();
        if (!Portal::enabled() || !Portal::tablesExist()) {
            http_response_code(503);
            exit('Espace client temporairement indisponible.');
        }
        $this->pc = PortalAuth::current();
        Portal::applyLocale();
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
    }

    private function page(string $view, array $data, string $title): void
    {
        $this->view('portal/client/' . $view, $data + ['pc' => $this->pc, 'title' => $title], 'portal_client');
    }

    private function requireLogin(): array
    {
        if (!$this->pc) {
            Session::set('_portal_intended', Request::route());
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => t('op.err.login_required')], 401);
            }
            $this->redirect('client/login');
        }
        return $this->pc;
    }

    private function order(string $token): array
    {
        $pc = $this->requireLogin();
        $r = PortalOrders::forCustomer($token, (int) $pc['id']);
        if (!$r) {
            Portal::log('forbidden', 'demande ' . $token, (int) $pc['id']);
            http_response_code(404);
            $this->page('missing', [], t('op.not_found'));
            exit;
        }
        return $r;
    }

    private function cart(): array
    {
        $c = Session::get('portal_cart', []);
        return is_array($c) ? $c : [];
    }

    // ------------------------------------------------------------------ langue, connexion

    public function lang(): void
    {
        $l = Request::string('lang') === 'ar' ? 'ar' : 'fr';
        Session::set('portal_lang', $l);
        if ($this->pc) {
            $this->db->query('UPDATE portal_customers SET lang = ? WHERE id = ?', [$l, $this->pc['id']]);
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^client(/[A-Za-z0-9_\-/]*)?$#', $back) ? $back : 'client');
    }

    public function loginForm(): void
    {
        if ($this->pc) {
            $this->redirect('client/dashboard');
        }
        $this->page('login', [], t('op.login'));
    }

    public function login(): void
    {
        try {
            PortalAuth::attempt(Request::string('email'), (string) Request::post('password', ''));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/login');
        }
        $to = (string) Session::get('_portal_intended', '');
        Session::forget('_portal_intended');
        $this->redirect(str_starts_with($to, 'client/') ? $to : 'client/dashboard');
    }

    public function logout(): void
    {
        PortalAuth::logout();
        Session::flash('success', t('op.logged_out'));
        $this->redirect('client');
    }

    public function registerForm(): void
    {
        if ($this->pc) {
            $this->redirect('client/dashboard');
        }
        $this->page('register', ['open' => (bool) Portal::setting('portal_registration', true)], t('op.register'));
    }

    public function register(): void
    {
        try {
            $r = PortalAuth::register($_POST + ['lang' => Lang::locale()]);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/register');
        }
        if ($r['active']) {
            PortalAuth::login($r['pc_id']);
            Session::flash('success', t('op.welcome'));
            $this->redirect(count($this->cart()) ? 'client/cart' : 'client/dashboard');
        }
        Session::flash('success', t($r['linked'] ? 'op.verify_sent_linked' : 'op.verify_sent'));
        $this->redirect('client/login');
    }

    public function verify(string $token): void
    {
        $id = PortalAuth::verify($token);
        if (!$id) {
            $this->fail(t('op.err.link_invalid'), 'client/login');
        }
        PortalAuth::login($id);
        Session::flash('success', t('op.verified'));
        $this->redirect('client/dashboard');
    }

    public function forgotForm(): void
    {
        $this->page('forgot', [], t('op.forgot'));
    }

    public function forgot(): void
    {
        try {
            PortalAuth::forgot(Request::string('email'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/forgot');
        }
        Session::flash('success', t('op.reset_sent'));
        $this->redirect('client/login');
    }

    public function resetForm(string $token): void
    {
        $pc = PortalAuth::resetTarget($token);
        if (!$pc) {
            $this->fail(t('op.err.link_invalid'), 'client/forgot');
        }
        $this->page('reset', ['token' => $token, 'invited' => $pc['password_hash'] === null, 'email' => $pc['email']], t('op.reset'));
    }

    public function reset(string $token): void
    {
        try {
            $id = PortalAuth::resetPassword($token, (string) Request::post('password', ''), (string) Request::post('password_confirm', ''));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/reset/' . $token);
        }
        PortalAuth::login($id);
        Session::flash('success', t('op.password_saved'));
        $this->redirect('client/dashboard');
    }

    // ------------------------------------------------------------------ catalogue

    public function home(): void
    {
        $this->page('home', [
            'categories' => PortalCatalog::categories(),
            'featured' => PortalCatalog::products(null, '', true),
            'favorites' => $this->pc ? PortalCatalog::favoriteIds((int) $this->pc['id']) : [],
            'customerId' => (int) ($this->pc['customer_id'] ?? 0),
        ], t('op.catalogue'));
    }

    public function category(string $slug): void
    {
        $cat = PortalCatalog::category($slug);
        if (!$cat) {
            http_response_code(404);
            $this->page('missing', [], t('op.not_found'));
            return;
        }
        $this->page('category', [
            'cat' => $cat, 'categories' => PortalCatalog::categories(), 'products' => PortalCatalog::products((int) $cat['id']),
            'favorites' => $this->pc ? PortalCatalog::favoriteIds((int) $this->pc['id']) : [], 'customerId' => (int) ($this->pc['customer_id'] ?? 0),
        ], Portal::localized($cat, 'name'));
    }

    public function search(): void
    {
        $q = mb_substr(Request::string('q'), 0, 80);
        $this->page('category', [
            'cat' => null, 'q' => $q, 'categories' => PortalCatalog::categories(), 'products' => $q !== '' ? PortalCatalog::products(null, $q) : [],
            'favorites' => $this->pc ? PortalCatalog::favoriteIds((int) $this->pc['id']) : [], 'customerId' => (int) ($this->pc['customer_id'] ?? 0),
        ], t('op.search'));
    }

    public function product(string $slug): void
    {
        $p = PortalCatalog::product($slug);
        if (!$p) {
            http_response_code(404);
            $this->page('missing', [], t('op.not_found'));
            return;
        }
        $edit = null;
        $key = Request::string('edit');
        if ($key !== '' && isset($this->cart()[$key]) && (int) $this->cart()[$key]['product_id'] === (int) $p['id']) {
            $edit = $this->cart()[$key] + ['key' => $key];
        }
        $this->page('product', [
            'p' => $p, 'fields' => PortalCatalog::fields((int) $p['id']), 'edit' => $edit,
            'fav' => $this->pc && in_array((int) $p['id'], PortalCatalog::favoriteIds((int) $this->pc['id']), true),
            'from' => PortalCatalog::startingPrice($p, (int) ($this->pc['customer_id'] ?? 0)),
            'scripts' => [asset('js/portal.js')],
        ], Portal::localized($p, 'name'));
    }

    /** Estimation en direct (AJAX) — aucune donnée enregistrée. */
    public function estimate(): void
    {
        $p = PortalCatalog::productById(Request::int('product_id'));
        if (!$p || !(int) $p['is_active']) {
            $this->json(['success' => false, 'message' => t('op.err.product_unavailable')], 404);
        }
        $e = PortalCatalog::estimate($p, $_POST, (int) ($this->pc['customer_id'] ?? 0));
        $fmt = static fn($v) => Portal::money((float) $v);
        $this->json(['success' => true, 'ok' => $e['ok'], 'errors' => $e['errors'], 'quote_only' => $e['quote_only'],
            'ht' => $fmt($e['ht']), 'tax' => $fmt($e['tax']), 'ttc' => $fmt($e['ttc']), 'base' => $fmt($e['base_total']), 'options_total' => $fmt($e['options_total']),
            'area' => $e['area_m2'] > 0 ? number_format($e['area_m2'], 2, ',', ' ') . ' m²' : null, 'unit' => $e['qty'] > 0 && !$e['quote_only'] ? $fmt($e['ttc'] / $e['qty']) : null,
            'options' => array_map(static fn($o) => ['label' => $o['label'], 'value' => $o['value'], 'effect' => $o['effect'] != 0 ? $fmt($o['effect']) : null], $e['options']),
            'days' => $e['production_days']]);
    }

    public function favorite(int $id): void
    {
        $pc = $this->requireLogin();
        $on = PortalCatalog::toggleFavorite((int) $pc['id'], $id);
        if (Request::isAjax()) {
            $this->json(['success' => true, 'on' => $on]);
        }
        $this->back('client/favorites');
    }

    // ------------------------------------------------------------------ panier & commande

    public function cartAdd(): void
    {
        $p = PortalCatalog::productById(Request::int('product_id'));
        if (!$p || !(int) $p['is_active']) {
            $this->fail(t('op.err.product_unavailable'), 'client');
        }
        $in = ['product_id' => (int) $p['id'], 'qty' => Request::int('qty'), 'width' => Request::string('width'), 'height' => Request::string('height'),
            'f' => is_array($_POST['f'] ?? null) ? $_POST['f'] : [], 'instructions' => mb_substr(Request::string('instructions'), 0, 2000)];
        $e = PortalCatalog::estimate($p, $in, (int) ($this->pc['customer_id'] ?? 0));
        if (!$e['ok']) {
            $this->fail(implode(' ', $e['errors']), 'client/p/' . $p['slug']);
        }
        $cart = $this->cart();
        if (count($cart) >= 30) {
            $this->fail(t('op.err.cart_size'), 'client/cart');
        }
        $key = Request::string('key');
        $key = isset($cart[$key]) ? $key : bin2hex(random_bytes(6));
        $cart[$key] = $in;
        Session::set('portal_cart', $cart);
        Session::flash('success', t('op.cart_added', ['p' => Portal::localized($p, 'name')]));
        $this->redirect('client/cart');
    }

    public function cartRemove(): void
    {
        $cart = $this->cart();
        unset($cart[Request::string('key')]);
        Session::set('portal_cart', $cart);
        $this->redirect('client/cart');
    }

    public function cartView(): void
    {
        $lines = [];
        $total = 0.0;
        foreach ($this->cart() as $key => $c) {
            $p = PortalCatalog::productById((int) $c['product_id']);
            if (!$p || !(int) $p['is_active']) {
                continue;
            }
            $e = PortalCatalog::estimate($p, $c, (int) ($this->pc['customer_id'] ?? 0));
            $lines[$key] = ['p' => $p, 'c' => $c, 'e' => $e];
            $total += $e['ttc'];
        }
        $this->page('cart', ['lines' => $lines, 'total' => $total,
            'addresses' => $this->pc ? $this->db->fetchAll('SELECT * FROM portal_addresses WHERE portal_customer_id = ? ORDER BY is_default DESC, id', [$this->pc['id']]) : [],
            'fees' => ['local' => (float) Portal::setting('portal_delivery_fee_local', 30), 'city' => (float) Portal::setting('portal_delivery_fee_city', 60)],
            'maxMb' => (int) Portal::setting('portal_max_upload_mb', 100), 'scripts' => [asset('js/portal.js')]], t('op.cart'));
    }

    /** Validation du panier : crée la demande puis enregistre les fichiers envoyés avec. */
    public function checkout(): void
    {
        $pc = $this->requireLogin();
        $cart = $this->cart();
        try {
            $out = PortalOrders::submit($pc, $cart, $_POST);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            $this->fail($e->getMessage(), 'client/cart');
        }
        Session::set('portal_cart', []);
        $errors = $this->storeUploads($out['id'], array_values(array_keys($cart)), $out['items']);
        if ($errors) {
            Session::flash('warning', implode(' ', $errors));
        }
        Session::flash('success', t('op.submitted'));
        $r = PortalOrders::get($out['id']);
        if (Request::isAjax()) {
            $this->json(['success' => true, 'redirect' => url('client/orders/' . $r['tracking_token'])]);
        }
        $this->redirect('client/orders/' . $r['tracking_token']);
    }

    /**
     * Fichiers envoyés : files[cle_panier][] (commande) ou files[item_id][] (page de la demande).
     * @param array $keys clés du panier dans l'ordre ; $map index → item_id
     */
    private function storeUploads(int $requestId, array $keys, array $map): array
    {
        $errors = [];
        $f = $_FILES['files'] ?? null;
        if (!is_array($f) || !is_array($f['name'] ?? null)) {
            return [];
        }
        $notes = is_array($_POST['file_notes'] ?? null) ? $_POST['file_notes'] : [];
        foreach ($f['name'] as $slot => $names) {
            $idx = array_search((string) $slot, array_map('strval', $keys), true);
            $itemId = $idx !== false ? ($map[$idx] ?? null) : (ctype_digit((string) $slot) ? (int) $slot : null);
            foreach ((array) $names as $n => $name) {
                $err = is_array($f['error'][$slot]) ? $f['error'][$slot][$n] : $f['error'][$slot];
                $tmp = is_array($f['tmp_name'][$slot]) ? $f['tmp_name'][$slot][$n] : $f['tmp_name'][$slot];
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $tmp)) {
                    $errors[] = $name . ' : ' . \App\Core\Uploader::errorMessage((int) $err);
                    continue;
                }
                try {
                    PortalFiles::store($requestId, $itemId, (string) $tmp, (string) $name, true, (string) ($notes[$slot] ?? ''));
                } catch (\Throwable $e) {
                    $errors[] = $name . ' : ' . $e->getMessage();
                }
            }
        }
        if (!$errors && $requestId) {
            $r = $this->db->fetch('SELECT number, assigned_to FROM portal_order_requests WHERE id = ?', [$requestId]);
            \App\Services\NotificationService::create('portal_file', t('op.notif.file', ['n' => $r['number']]), '', 'portal/requests/' . $requestId, 'info',
                $r['assigned_to'] ? (int) $r['assigned_to'] : null, $r['assigned_to'] ? null : 5, 'portal_file:' . $requestId . ':' . date('YmdHi'), 'portal_request', $requestId);
        }
        return $errors;
    }

    // ------------------------------------------------------------------ espace client

    public function dashboard(): void
    {
        $pc = $this->requireLogin();
        $this->page('dashboard', [
            'stats' => PortalOrders::customerStats((int) $pc['id']),
            'orders' => array_slice(PortalOrders::forPortalCustomer((int) $pc['id'], 'active'), 0, 6),
            'notifications' => PortalNotifier::inbox((int) $pc['id'], 8),
            'activity' => $this->db->fetchAll("SELECT h.*, r.number, r.tracking_token FROM portal_order_status_history h JOIN portal_order_requests r ON r.id = h.request_id
                WHERE r.portal_customer_id = ? ORDER BY h.id DESC LIMIT 8", [$pc['id']]),
        ], t('op.dashboard'));
    }

    public function orders(): void
    {
        $pc = $this->requireLogin();
        $filter = in_array(Request::string('f'), ['active', 'done'], true) ? Request::string('f') : null;
        $this->page('orders', ['orders' => PortalOrders::forPortalCustomer((int) $pc['id'], $filter), 'filter' => $filter], t('op.my_orders'));
    }

    public function show(string $token): void
    {
        $r = $this->order($token);
        if (in_array($r['status'], ['quote_sent'], true)) {
            PortalOrders::markQuoteViewed((int) $r['id']);
            $r = PortalOrders::get((int) $r['id']);
        }
        PortalOrders::markMessagesRead((int) $r['id'], 'customer');
        $quote = PortalOrders::quotation($r);
        $this->page('order', [
            'r' => $r, 'items' => PortalOrders::items((int) $r['id']), 'files' => PortalFiles::files((int) $r['id']),
            'history' => PortalOrders::history((int) $r['id'], true), 'messages' => PortalOrders::messages((int) $r['id']),
            'quote' => $quote && $quote['status'] !== 'draft' ? $quote : null,
            'quoteItems' => $quote && $quote['status'] !== 'draft' ? $this->db->fetchAll('SELECT description, quantity, unit_price, line_total, tax_rate FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order', [$quote['id']]) : [],
            'pay' => PortalPayments::summary((int) $r['id']), 'payments' => PortalPayments::forRequest((int) $r['id']),
            'docs' => PortalOrders::documents($r), 'proofs' => PortalOrders::proofs($r),
            'bank' => (string) Portal::setting('portal_bank_details', ''), 'maxMb' => (int) Portal::setting('portal_max_upload_mb', 100),
            'trackUrl' => url('client/suivi/' . $r['tracking_token']), 'qr' => DocumentRenderer::qr(url('client/suivi/' . $r['tracking_token'])),
            'scripts' => [asset('js/portal.js')],
        ], $r['number']);
    }

    public function upload(string $token): void
    {
        $r = $this->order($token);
        if (!Portal::allowed('upload', 60, 60)) {
            $this->fail(t('op.err.too_many'), 'client/orders/' . $token);
        }
        Portal::log('upload', '', (int) $this->pc['id'], (int) $r['id']);
        $replaces = Request::int('replaces');
        $errors = [];
        if ($replaces > 0 && isset($_FILES['file'])) {
            $f = $_FILES['file'];
            try {
                if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                    throw new \DomainException(\App\Core\Uploader::errorMessage((int) ($f['error'] ?? 4)));
                }
                PortalFiles::store((int) $r['id'], null, (string) $f['tmp_name'], (string) $f['name'], true, Request::string('note'), $replaces);
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        } else {
            $errors = $this->storeUploads((int) $r['id'], [], []);
        }
        if (Request::isAjax()) {
            $this->json(['success' => !$errors, 'message' => $errors ? implode(' ', $errors) : t('op.files_saved')], $errors ? 422 : 200);
        }
        Session::flash($errors ? 'danger' : 'success', $errors ? implode(' ', $errors) : t('op.files_saved'));
        $this->redirect('client/orders/' . $token, ['tab' => 'files']);
    }

    public function file(string $token, int $id): void
    {
        $r = $this->order($token);
        $f = $this->db->fetch('SELECT * FROM portal_order_files WHERE id = ? AND request_id = ?', [$id, $r['id']]);
        if (!$f) {
            http_response_code(404);
            exit;
        }
        PortalFiles::send($f, Request::get('dl') !== null, Request::get('thumb') !== null);
    }

    public function message(string $token): void
    {
        $r = $this->order($token);
        try {
            PortalOrders::message((int) $r['id'], 'customer', Request::string('body'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/orders/' . $token, ['tab' => 'messages']);
        }
        $this->redirect('client/orders/' . $token, ['tab' => 'messages']);
    }

    public function decide(string $token): void
    {
        $r = $this->order($token);
        $decision = Request::string('decision');
        if ($decision === 'accept' && !Request::post('agree')) {
            $this->fail(t('op.err.agree'), 'client/orders/' . $token, ['tab' => 'quote']);
        }
        try {
            PortalOrders::decideQuote((int) $r['id'], (int) $this->pc['id'], $decision, Request::string('note'), Request::string('signer'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/orders/' . $token, ['tab' => 'quote']);
        }
        Session::flash('success', t('op.decision_' . (in_array($decision, ['accept', 'reject', 'clarify'], true) ? $decision : 'accept')));
        $this->redirect('client/orders/' . $token);
    }

    public function cancel(string $token): void
    {
        $r = $this->order($token);
        try {
            PortalOrders::cancelByCustomer((int) $r['id'], (int) $this->pc['id'], Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/orders/' . $token);
        }
        Session::flash('success', t('op.cancelled'));
        $this->redirect('client/orders/' . $token);
    }

    public function pay(string $token): void
    {
        $r = $this->order($token);
        try {
            PortalPayments::declare((int) $r['id'], (int) $this->pc['id'], (float) str_replace(',', '.', Request::string('amount')), Request::string('method') ?: 'transfer',
                Request::string('reference'), Request::string('note'), $_FILES['proof'] ?? null);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 'client/orders/' . $token, ['tab' => 'payment']);
        }
        Session::flash('success', t('op.payment_declared'));
        $this->redirect('client/orders/' . $token, ['tab' => 'payment']);
    }

    /** Documents autorisés uniquement (devis envoyé, bon de commande, factures validées, reçus). */
    public function document(string $token, string $type, int $id): void
    {
        $r = $this->order($token);
        if (!in_array($type, ['quotation', 'sales_order', 'invoice', 'payment'], true) || !PortalOrders::canDownload($r, $type, $id)) {
            http_response_code(404);
            exit;
        }
        Portal::log('download', $type . ' ' . $id, (int) $this->pc['id'], (int) $r['id']);
        DocumentController::sendPdf(DocumentRenderer::pdf($type, $id), Request::get('dl') !== null);
    }

    public function account(): void
    {
        $pc = $this->requireLogin();
        $this->page('account', [
            'addresses' => $this->db->fetchAll('SELECT * FROM portal_addresses WHERE portal_customer_id = ? ORDER BY is_default DESC, id', [$pc['id']]),
            'sessions' => $this->db->fetchAll('SELECT * FROM portal_customer_sessions WHERE portal_customer_id = ? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 10', [$pc['id']]),
        ], t('op.account'));
    }

    public function accountSave(): void
    {
        $pc = $this->requireLogin();
        $name = trim(Request::string('full_name'));
        $phone = preg_replace('/[^0-9+ ]/', '', Request::string('phone'));
        if (mb_strlen($name) < 3 || strlen(preg_replace('/\D/', '', $phone)) < 9) {
            $this->fail(t('op.err.profile'), 'client/account');
        }
        $this->db->update('customers', ['full_name' => mb_substr($name, 0, 150), 'company_name' => mb_substr(trim(Request::string('company_name')), 0, 150) ?: null,
            'phone' => mb_substr($phone, 0, 30), 'whatsapp' => mb_substr(preg_replace('/[^0-9+ ]/', '', Request::string('whatsapp')) ?: $phone, 0, 30),
            'address' => mb_substr(trim(Request::string('address')), 0, 255) ?: null, 'city' => mb_substr(trim(Request::string('city')), 0, 80) ?: null,
            'ice' => mb_substr(preg_replace('/\D/', '', Request::string('ice')), 0, 15) ?: null], 'id = :id', ['id' => $pc['customer_id']]);
        $lang = Request::string('lang') === 'ar' ? 'ar' : 'fr';
        $this->db->update('portal_customers', ['lang' => $lang, 'notify_email' => Request::post('notify_email') ? 1 : 0,
            'notify_whatsapp' => Request::post('notify_whatsapp') ? 1 : 0, 'notify_inapp' => 1], 'id = :id', ['id' => $pc['id']]);
        Session::set('portal_lang', $lang);
        Portal::log('profile', '', (int) $pc['id']);
        Session::flash('success', t('op.saved'));
        $this->redirect('client/account');
    }

    public function password(): void
    {
        $pc = $this->requireLogin();
        try {
            PortalAuth::changePassword((int) $pc['id'], (string) Request::post('current', ''), (string) Request::post('password', ''), (string) Request::post('password_confirm', ''));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/account', ['tab' => 'security']);
        }
        Session::flash('success', t('op.password_saved'));
        $this->redirect('client/account', ['tab' => 'security']);
    }

    public function addressSave(): void
    {
        $pc = $this->requireLogin();
        $d = ['label' => mb_substr(trim(Request::string('label')), 0, 60) ?: t('op.address'), 'recipient' => mb_substr(trim(Request::string('recipient')), 0, 120),
            'phone' => mb_substr(preg_replace('/[^0-9+ ]/', '', Request::string('phone')), 0, 30), 'address' => mb_substr(trim(Request::string('address')), 0, 255),
            'city' => mb_substr(trim(Request::string('city')), 0, 80), 'instructions' => mb_substr(trim(Request::string('instructions')), 0, 255) ?: null,
            'is_default' => Request::post('is_default') ? 1 : 0];
        if ($d['recipient'] === '' || $d['phone'] === '' || $d['address'] === '' || $d['city'] === '') {
            $this->fail(t('op.err.delivery_address'), 'client/account', ['tab' => 'addresses']);
        }
        if ((int) $this->db->fetchColumn('SELECT COUNT(*) FROM portal_addresses WHERE portal_customer_id = ?', [$pc['id']]) >= 10 && !Request::int('id')) {
            $this->fail(t('op.err.address_limit'), 'client/account', ['tab' => 'addresses']);
        }
        if ($d['is_default']) {
            $this->db->query('UPDATE portal_addresses SET is_default = 0 WHERE portal_customer_id = ?', [$pc['id']]);
        }
        if (Request::int('id')) {
            $this->db->update('portal_addresses', $d, 'id = :id AND portal_customer_id = :pc', ['id' => Request::int('id'), 'pc' => $pc['id']]);
        } else {
            $this->db->insert('portal_addresses', $d + ['portal_customer_id' => $pc['id']]);
        }
        Session::flash('success', t('op.saved'));
        $this->redirect('client/account', ['tab' => 'addresses']);
    }

    public function addressDelete(int $id): void
    {
        $pc = $this->requireLogin();
        $this->db->query('DELETE FROM portal_addresses WHERE id = ? AND portal_customer_id = ?', [$id, $pc['id']]);
        $this->redirect('client/account', ['tab' => 'addresses']);
    }

    public function sessionsRevoke(): void
    {
        $pc = $this->requireLogin();
        $n = PortalAuth::revokeSessions((int) $pc['id'], true);
        Session::flash('success', t('op.sessions_revoked', ['n' => $n]));
        $this->redirect('client/account', ['tab' => 'security']);
    }

    public function favorites(): void
    {
        $pc = $this->requireLogin();
        $this->page('category', ['cat' => null, 'favoritesPage' => true, 'categories' => PortalCatalog::categories(),
            'products' => PortalCatalog::favorites((int) $pc['id']), 'favorites' => PortalCatalog::favoriteIds((int) $pc['id']), 'customerId' => (int) $pc['customer_id']], t('op.favorites'));
    }

    public function files(): void
    {
        $pc = $this->requireLogin();
        $this->page('files', ['files' => $this->db->fetchAll('SELECT f.*, r.number, r.tracking_token, i.label AS item_label FROM portal_order_files f
            JOIN portal_order_requests r ON r.id = f.request_id LEFT JOIN portal_order_items i ON i.id = f.item_id
            WHERE r.portal_customer_id = ? ORDER BY f.id DESC LIMIT 300', [$pc['id']])], t('op.my_files'));
    }

    public function notifications(): void
    {
        $pc = $this->requireLogin();
        $list = PortalNotifier::inbox((int) $pc['id'], 100);
        PortalNotifier::markRead((int) $pc['id']);
        $this->page('notifications', ['list' => $list], t('op.notifications'));
    }

    // ------------------------------------------------------------------ suivi public (QR)

    /** Suivi sans connexion : étape et dates uniquement, aucune donnée personnelle ni montant. */
    public function track(string $token): void
    {
        $r = $this->db->fetch('SELECT id, number, status, created_at, delivery_mode, updated_at FROM portal_order_requests WHERE tracking_token = ?', [$token]);
        if (!$r) {
            if (!Portal::allowed('bad_token', 30, 10)) {
                http_response_code(429);
                exit;
            }
            Portal::log('bad_token', mb_substr($token, 0, 12));
            http_response_code(404);
            $this->page('missing', [], t('op.not_found'));
            return;
        }
        $this->page('track', ['r' => $r, 'token' => $token, 'history' => $this->db->fetchAll('SELECT to_status, created_at, customer_message FROM portal_order_status_history WHERE request_id = ? ORDER BY id', [$r['id']]),
            'own' => $this->pc && (int) $this->db->fetchColumn('SELECT portal_customer_id FROM portal_order_requests WHERE id = ?', [$r['id']]) === (int) $this->pc['id']], t('op.tracking'));
    }
}
