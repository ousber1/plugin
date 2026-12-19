<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\AuditLog;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Uploader;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;
use App\Services\Portal\PortalCatalog;
use App\Services\Portal\PortalFiles;
use App\Services\Portal\PortalNotifier;
use App\Services\Portal\PortalOrders;
use App\Services\Portal\PortalPayments;

/**
 * SMART ORDER PORTAL PRO — administration (portal/…) : tableau de bord, demandes en ligne,
 * devis, statuts, fichiers, messages, livraison, vérification des paiements, catalogue et
 * configurateur, comptes clients, modèles de messages, réglages.
 */
final class PortalAdminController extends Controller
{
    private function request(int $id): array
    {
        $r = PortalOrders::find($id);
        if (!$r) {
            $this->fail(t('op.err.not_found'), 'portal/requests');
        }
        return $r;
    }

    public function dashboard(): void
    {
        $days = in_array(Request::int('days'), [7, 30, 90, 365], true) ? Request::int('days') : 30;
        $this->view('portal/admin/dashboard', [
            'title' => t('op.admin.title'), 'k' => PortalOrders::kpis($days),
            'latest' => $this->db->fetchAll('SELECT r.*, c.full_name, c.company_name FROM portal_order_requests r JOIN customers c ON c.id = r.customer_id ORDER BY r.id DESC LIMIT 10'),
            'byStatus' => $this->db->fetchAll('SELECT status, COUNT(*) n FROM portal_order_requests GROUP BY status'),
            'top' => $this->db->fetchAll('SELECT i.label, COUNT(*) n, SUM(i.estimate_ht) ht FROM portal_order_items i JOIN portal_order_requests r ON r.id = i.request_id
                WHERE r.created_at >= ? GROUP BY i.label ORDER BY n DESC LIMIT 6', [date('Y-m-d', strtotime('-' . $days . ' days'))]),
        ]);
    }

    public function index(): void
    {
        $status = Request::string('status');
        $q = mb_substr(Request::string('q'), 0, 80);
        $where = ['1 = 1'];
        $params = [];
        $groups = ['new' => ['submitted', 'awaiting_quote'], 'approval' => ['quote_sent', 'awaiting_approval', 'proof_sent', 'awaiting_proof'],
            'payment' => ['awaiting_deposit'], 'production' => ['confirmed', 'design', 'approved_production', 'production', 'quality_control'],
            'ready' => ['ready', 'out_for_delivery'], 'closed' => ['completed', 'cancelled']];
        if (isset($groups[$status])) {
            $where[] = "r.status IN ('" . implode("','", $groups[$status]) . "')";
        } elseif (in_array($status, Portal::STATUSES, true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if ($q !== '') {
            $where[] = '(r.number LIKE ? OR r.title LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ? OR c.phone LIKE ?)';
            array_push($params, "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%");
        }
        $w = implode(' AND ', $where);
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM portal_order_requests r JOIN customers c ON c.id = r.customer_id WHERE {$w}", $params);
        $p = Paginator::fromRequest($total, 25);
        $rows = $this->db->fetchAll("SELECT r.*, c.full_name, c.company_name, c.phone, q.number AS quote_number, q.total AS quote_total, u.full_name AS assigned_name,
                (SELECT COUNT(*) FROM portal_messages m WHERE m.request_id = r.id AND m.author_type = 'customer' AND m.read_at IS NULL) AS unread,
                (SELECT COUNT(*) FROM portal_order_files f WHERE f.request_id = r.id AND f.superseded_at IS NULL) AS files
            FROM portal_order_requests r JOIN customers c ON c.id = r.customer_id LEFT JOIN quotations q ON q.id = r.quotation_id LEFT JOIN users u ON u.id = r.assigned_to
            WHERE {$w} ORDER BY r.id DESC LIMIT {$p->perPage} OFFSET {$p->offset()}", $params);
        $this->view('portal/admin/requests', ['title' => t('op.admin.requests'), 'rows' => $rows, 'p' => $p, 'status' => $status, 'q' => $q, 'groups' => array_keys($groups)]);
    }

    public function show(int $id): void
    {
        $r = $this->request($id);
        PortalOrders::markMessagesRead($id, 'staff');
        $this->view('portal/admin/request', [
            'title' => $r['number'], 'r' => $r, 'items' => PortalOrders::items($id), 'files' => PortalFiles::files($id),
            'history' => PortalOrders::history($id, false), 'messages' => PortalOrders::messages($id), 'quote' => PortalOrders::quotation($r),
            'pay' => PortalPayments::summary($id), 'payments' => PortalPayments::forRequest($id), 'proofs' => PortalOrders::proofs($r),
            'notifications' => PortalNotifier::log($id), 'users' => $this->db->fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'),
            'methods' => $this->db->fetchAll('SELECT id, name FROM payment_methods WHERE is_active = 1 AND is_credit = 0 ORDER BY sort_order'),
            'po' => $r['production_order_id'] ? $this->db->fetch('SELECT id, number, status FROM production_orders WHERE id = ?', [$r['production_order_id']]) : null,
            'so' => $r['sales_order_id'] ? $this->db->fetch('SELECT id, number, status, total FROM sales_orders WHERE id = ?', [$r['sales_order_id']]) : null,
            'pc' => PortalAuth::find((int) $r['portal_customer_id']), 'depositDefault' => (int) Portal::setting('portal_deposit_percent', 50),
        ]);
    }

    private function act(int $id, callable $fn, string $ok, string $tab = ''): never
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/requests/' . $id, $tab ? ['tab' => $tab] : []);
        }
        Session::flash('success', $ok);
        $this->redirect('portal/requests/' . $id, $tab ? ['tab' => $tab] : []);
    }

    public function status(int $id): void
    {
        $this->request($id);
        $this->act($id, fn() => PortalOrders::setStatus($id, Request::string('status'), 'staff', Request::string('internal_note'), Request::string('customer_message')), t('op.saved'));
    }

    public function assign(int $id): void
    {
        $this->request($id);
        $this->act($id, fn() => PortalOrders::assign($id, Request::int('assigned_to') ?: null, Request::string('internal_notes')), t('op.saved'));
    }

    public function quote(int $id): void
    {
        $this->authorize('quotations.create');
        $this->request($id);
        try {
            $qid = PortalOrders::createQuotation($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/requests/' . $id);
        }
        Session::flash('success', t('op.admin.quote_created'));
        $this->redirect('quotations/' . $qid . '/edit');
    }

    public function sendQuote(int $id): void
    {
        $this->request($id);
        $this->act($id, fn() => PortalOrders::sendQuote($id, (float) Request::string('deposit_percent'), Request::string('message')), t('op.admin.quote_sent'));
    }

    public function production(int $id): void
    {
        $this->authorize('production.create');
        $this->request($id);
        $this->act($id, fn() => PortalOrders::startProduction($id, (bool) Request::post('override')), t('op.admin.production_started'));
    }

    public function delivery(int $id): void
    {
        $this->request($id);
        $this->act($id, fn() => PortalOrders::updateDelivery($id, $_POST), t('op.saved'), 'delivery');
    }

    public function message(int $id): void
    {
        $this->request($id);
        $this->act($id, fn() => PortalOrders::message($id, 'staff', Request::string('body'), Auth::id()), t('op.admin.message_sent'), 'messages');
    }

    public function upload(int $id): void
    {
        $this->request($id);
        $f = $_FILES['file'] ?? null;
        $this->act($id, function () use ($id, $f): void {
            if (!$f || ($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                throw new \DomainException(Uploader::errorMessage((int) ($f['error'] ?? 4)));
            }
            PortalFiles::store($id, Request::int('item_id') ?: null, (string) $f['tmp_name'], (string) $f['name'], false, Request::string('note'), Request::int('replaces') ?: null);
        }, t('op.files_saved'), 'files');
    }

    public function fileNote(int $id, int $fileId): void
    {
        $this->request($id);
        if (!$this->db->fetchColumn('SELECT id FROM portal_order_files WHERE id = ? AND request_id = ?', [$fileId, $id])) {
            $this->fail(t('op.err.not_found'), 'portal/requests/' . $id);
        }
        $this->act($id, fn() => PortalFiles::setDesignerNote($fileId, Request::string('designer_note')), t('op.saved'), 'files');
    }

    public function file(int $id, int $fileId): void
    {
        $f = $this->db->fetch('SELECT * FROM portal_order_files WHERE id = ? AND request_id = ?', [$fileId, $id]);
        if (!$f) {
            http_response_code(404);
            exit;
        }
        PortalFiles::send($f, Request::get('dl') !== null, Request::get('thumb') !== null);
    }

    public function payRecord(int $id): void
    {
        $this->authorize('portal.payments');
        $this->request($id);
        $this->act($id, fn() => PortalPayments::recordByStaff($id, (float) str_replace(',', '.', Request::string('amount')), Request::int('method_id'),
            Request::string('date') ?: date('Y-m-d'), Request::string('reference')), t('op.admin.payment_recorded'), 'payment');
    }

    // ------------------------------------------------------------------ paiements

    public function payments(): void
    {
        $this->view('portal/admin/payments', ['title' => t('op.admin.payments'), 'rows' => PortalPayments::pending(),
            'methods' => $this->db->fetchAll('SELECT id, name, code FROM payment_methods WHERE is_active = 1 AND is_credit = 0 ORDER BY sort_order')]);
    }

    public function payConfirm(int $ppId): void
    {
        try {
            PortalPayments::confirm($ppId, Request::int('method_id'), Request::string('date') ?: date('Y-m-d'), Request::string('reference'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/payments');
        }
        Session::flash('success', t('op.admin.payment_confirmed'));
        $this->redirect('portal/payments');
    }

    public function payReject(int $ppId): void
    {
        try {
            PortalPayments::reject($ppId, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/payments');
        }
        Session::flash('success', t('op.admin.payment_rejected'));
        $this->redirect('portal/payments');
    }

    public function payProof(int $ppId): void
    {
        $f = PortalPayments::proofFile($ppId);
        if (!$f) {
            http_response_code(404);
            exit;
        }
        PortalFiles::send($f, Request::get('dl') !== null);
    }

    // ------------------------------------------------------------------ catalogue

    public function catalogue(): void
    {
        $this->view('portal/admin/catalogue', ['title' => t('op.admin.catalogue'), 'categories' => PortalCatalog::categories(false),
            'products' => PortalCatalog::products(null, '', false, false)]);
    }

    private function catalogueAct(callable $fn, string $route = 'portal/catalogue'): never
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), $route);
        }
        Session::flash('success', t('op.saved'));
        $this->redirect($route);
    }

    public function categorySave(): void
    {
        $this->catalogueAct(fn() => PortalCatalog::saveCategory(Request::int('id') ?: null, $_POST));
    }

    public function move(): void
    {
        $kind = Request::string('kind');
        PortalCatalog::move($kind, Request::int('id'), Request::int('dir'));
        $this->back('portal/catalogue');
    }

    public function remove(): void
    {
        $kind = Request::string('kind');
        $back = Request::string('back');
        $this->catalogueAct(fn() => PortalCatalog::delete($kind, Request::int('id')), preg_match('#^portal/products/\d+$#', $back) ? $back : 'portal/catalogue');
    }

    public function productForm(int $id = 0): void
    {
        $p = $id ? PortalCatalog::productById($id) : null;
        if ($id && !$p) {
            $this->fail(t('op.err.not_found'), 'portal/catalogue');
        }
        $this->view('portal/admin/product', [
            'title' => $p ? $p['name_fr'] : t('op.admin.new_product'), 'p' => $p, 'fields' => $p ? PortalCatalog::fields($id, false) : [],
            'categories' => PortalCatalog::categories(false),
            'posProducts' => $this->db->fetchAll('SELECT p.id, p.code, p.name, p.selling_price, u.symbol FROM products p LEFT JOIN units u ON u.id = p.unit_id WHERE p.deleted_at IS NULL AND p.is_active = 1 ORDER BY p.name LIMIT 1000'),
            'profiles' => $this->db->fetchAll('SELECT id, name FROM preflight_profiles WHERE is_active = 1 ORDER BY sort_order, name'),
            'preview' => $p ? PortalCatalog::estimate($p, ['qty' => (int) $p['min_qty'], 'width' => $p['min_width_cm'] ?: 100, 'height' => $p['min_height_cm'] ?: 100], 0, false) : null,
        ]);
    }

    public function productCreate(): void
    {
        $this->productForm(0);
    }

    public function productEdit(int $id): void
    {
        $this->productForm($id);
    }

    public function productSave(): void
    {
        $id = Request::int('id') ?: null;
        try {
            $pid = PortalCatalog::saveProduct($id, $_POST);
            $p = PortalCatalog::productById($pid);
            $images = $p['images'];
            foreach ((array) Request::post('remove_images', []) as $rm) {
                $images = array_values(array_diff($images, [(string) $rm]));
                Uploader::deletePublic((string) $rm);
            }
            if (Uploader::has('image')) {
                $images[] = Uploader::publicImage('image', 'portal', 3072, 1600);
            }
            PortalCatalog::setImages($pid, $images);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), $id ? 'portal/products/' . $id : 'portal/products/create');
        }
        AuditLog::log($id ? 'update' : 'create', 'portal', 'portal_product', $pid, 'Produit en ligne : ' . Request::string('name_fr'));
        Session::flash('success', t('op.saved'));
        $this->redirect('portal/products/' . $pid);
    }

    public function fieldSave(int $id): void
    {
        $this->catalogueAct(fn() => PortalCatalog::saveField($id, Request::int('field_id') ?: null, $_POST), 'portal/products/' . $id);
    }

    public function optionSave(int $id): void
    {
        $field = Request::int('field_id');
        if (!$this->db->fetchColumn('SELECT id FROM portal_configurator_fields WHERE id = ? AND portal_product_id = ?', [$field, $id])) {
            $this->fail(t('op.err.not_found'), 'portal/products/' . $id);
        }
        $this->catalogueAct(fn() => PortalCatalog::saveOption($field, Request::int('option_id') ?: null, $_POST), 'portal/products/' . $id);
    }

    // ------------------------------------------------------------------ comptes clients

    public function customers(): void
    {
        $q = mb_substr(Request::string('q'), 0, 80);
        $params = [];
        $w = '1 = 1';
        if ($q !== '') {
            $w = '(pc.email LIKE ? OR c.full_name LIKE ? OR c.company_name LIKE ? OR c.phone LIKE ?)';
            $params = ["%{$q}%", "%{$q}%", "%{$q}%", "%{$q}%"];
        }
        $total = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM portal_customers pc JOIN customers c ON c.id = pc.customer_id WHERE {$w}", $params);
        $p = Paginator::fromRequest($total, 30);
        $this->view('portal/admin/customers', ['title' => t('op.admin.customers'), 'q' => $q, 'p' => $p,
            'rows' => $this->db->fetchAll("SELECT pc.*, c.full_name, c.company_name, c.phone, c.code,
                (SELECT COUNT(*) FROM portal_order_requests r WHERE r.portal_customer_id = pc.id) AS orders
                FROM portal_customers pc JOIN customers c ON c.id = pc.customer_id WHERE {$w} ORDER BY pc.id DESC LIMIT {$p->perPage} OFFSET {$p->offset()}", $params),
            'customers' => $this->db->fetchAll('SELECT c.id, c.code, c.full_name, c.company_name, c.email FROM customers c WHERE c.deleted_at IS NULL AND c.is_walk_in = 0
                AND NOT EXISTS (SELECT 1 FROM portal_customers pc WHERE pc.customer_id = c.id) ORDER BY c.full_name LIMIT 2000')]);
    }

    public function invite(): void
    {
        try {
            $url = PortalAuth::invite(Request::int('customer_id'), Request::string('email'), (int) Auth::id());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/customers');
        }
        Session::flash('success', t('op.admin.invited', ['url' => $url]));
        $this->redirect('portal/customers');
    }

    public function customerStatus(int $id): void
    {
        try {
            PortalAuth::setStatus($id, Request::string('status'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'portal/customers');
        }
        AuditLog::log('status', 'portal', 'portal_customer', $id, 'Compte du portail : ' . Request::string('status'));
        Session::flash('success', t('op.saved'));
        $this->redirect('portal/customers');
    }

    // ------------------------------------------------------------------ modèles & réglages

    public function templates(): void
    {
        $this->view('portal/admin/templates', ['title' => t('op.admin.templates'),
            'rows' => $this->db->fetchAll('SELECT * FROM portal_message_templates ORDER BY FIELD(event, ' . implode(',', array_map(static fn($e) => "'" . $e . "'", PortalNotifier::EVENTS)) . '), lang')]);
    }

    public function templateSave(int $id): void
    {
        $subject = trim(Request::string('subject'));
        $body = trim((string) Request::post('body', ''));
        if ($subject === '' || mb_strlen($body) < 5) {
            $this->fail(t('op.err.template'), 'portal/templates');
        }
        $this->db->update('portal_message_templates', ['subject' => mb_substr($subject, 0, 190), 'body' => mb_substr($body, 0, 2000),
            'is_enabled' => Request::post('is_enabled') ? 1 : 0, 'updated_by' => Auth::id()], 'id = :id', ['id' => $id]);
        Session::flash('success', t('op.saved'));
        $this->redirect('portal/templates');
    }

    public const SETTINGS = [
        'portal_enabled' => 'bool', 'portal_registration' => 'bool', 'portal_require_verification' => 'bool', 'portal_max_upload_mb' => 'int', 'portal_max_files' => 'int',
        'portal_min_dpi' => 'int', 'portal_deposit_percent' => 'int', 'portal_block_without_deposit' => 'bool', 'portal_quote_validity_days' => 'int',
        'portal_quote_reminder_hours' => 'int', 'portal_delivery_fee_local' => 'decimal', 'portal_delivery_fee_city' => 'decimal', 'portal_bank_details' => 'text',
        'portal_session_minutes' => 'int', 'portal_welcome_fr' => 'string', 'portal_welcome_ar' => 'string',
    ];

    public function settings(): void
    {
        $this->view('portal/admin/settings', ['title' => t('op.admin.settings'), 's' => Settings::group('portal'), 'url' => url('client'),
            'stats' => $this->db->fetch("SELECT (SELECT COUNT(*) FROM portal_order_files) files, (SELECT COALESCE(SUM(file_size),0) FROM portal_order_files) bytes,
                (SELECT COUNT(*) FROM portal_notifications WHERE status = 'failed') failed")]);
    }

    public function settingsSave(): void
    {
        foreach (self::SETTINGS as $k => $type) {
            $v = match ($type) {
                'bool' => (bool) Request::post($k),
                'int' => max(0, Request::int($k)),
                'decimal' => max(0, round((float) str_replace(',', '.', Request::string($k)), 2)),
                default => mb_substr(trim((string) Request::post($k, '')), 0, 2000),
            };
            if ($k === 'portal_max_upload_mb') {
                $v = min(1024, max(1, $v));
            }
            if ($k === 'portal_deposit_percent') {
                $v = min(100, $v);
            }
            Settings::set($k, $v, 'portal', $type);
        }
        AuditLog::log('settings', 'portal', null, null, 'Réglages du portail client modifiés');
        Session::flash('success', t('op.saved'));
        $this->redirect('portal/settings');
    }
}
