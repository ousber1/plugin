<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Services\CustomerMailService;
use App\Services\DeliveryNoteService;

/**
 * Générateur de bons de livraison : depuis une facture, un ticket, un bon de commande,
 * un ordre de production, ou saisie manuelle. Impression A4 / A5 / PDF avec QR code de suivi.
 */
final class DeliveryNoteController extends Controller
{
    private const FROM = 'FROM deliveries d JOIN customers c ON c.id = d.customer_id';

    public function index(): void
    {
        $status = Request::string('status', 'open');
        $statuses = status_map('delivery');
        $status = isset($statuses[$status]) || in_array($status, ['open', 'all'], true) ? $status : 'open';
        $q = trim(Request::string('q'));
        $w = ['1=1'];
        $p = [];
        if ($status === 'open') {
            $w[] = "d.status IN ('to_prepare','ready','in_delivery','installation_planned')";
        } elseif ($status !== 'all') {
            $w[] = 'd.status = :st';
            $p['st'] = $status;
        }
        if ($q !== '') {
            // QR scanné : lien de suivi complet ou numéro
            if (preg_match('#/t/([a-f0-9]{32})#', $q, $m)) {
                $w[] = 'd.tracking_token = :tok';
                $p['tok'] = $m[1];
            } else {
                $w[] = '(d.number LIKE :q0 OR c.full_name LIKE :q1 OR c.company_name LIKE :q2 OR d.contact_name LIKE :q3 OR d.recipient_name LIKE :q4)';
                $p += ['q0' => "%{$q}%", 'q1' => "%{$q}%", 'q2' => "%{$q}%", 'q3' => "%{$q}%", 'q4' => "%{$q}%"];
            }
        }
        $where = implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . self::FROM . " WHERE {$where}", $p));
        $rows = $this->db->fetchAll('SELECT d.*, c.full_name, c.company_name, c.is_walk_in,
                (SELECT COUNT(*) FROM delivery_items di WHERE di.delivery_id = d.id) AS lines_count ' . self::FROM
            . " WHERE {$where} ORDER BY FIELD(d.status, 'to_prepare', 'ready', 'in_delivery', 'installation_planned', 'delivered', 'installed', 'cancelled'), d.delivery_date DESC, d.id DESC LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p);
        if ($q !== '' && count($rows) === 1 && (strcasecmp($rows[0]['number'], $q) === 0 || isset($p['tok']))) {
            $this->redirect('deliveries/' . $rows[0]['id']);
        }
        $this->view('delivery_notes/index', [
            'title' => 'Bons de livraison', 'rows' => $rows, 'p' => $pg, 'status' => $status, 'q' => $q, 'statuses' => $statuses,
            'counts' => $this->db->fetch("SELECT SUM(status IN ('to_prepare','ready')) AS ready, SUM(status = 'in_delivery') AS in_delivery,
                SUM(status = 'delivered' AND DATE(delivered_at) = CURDATE()) AS today FROM deliveries"),
        ]);
    }

    /** Formulaire : ?from=invoice|sale|sales_order|production&id=… ou ?customer=… (manuel). */
    public function create(): void
    {
        $from = Request::string('from');
        $src = null;
        $customer = null;
        if ($from !== '') {
            try {
                $src = DeliveryNoteService::source($from, Request::int('id'));
            } catch (\DomainException $e) {
                $this->fail($e->getMessage(), 'deliveries');
            }
            $customer = $src['customer'];
            if (!array_filter($src['items'], static fn($i) => $i['remaining'] > 0)) {
                Session::flash('warning', 'Tout a déjà été livré pour ce document. Vous pouvez saisir un bon manuel si nécessaire.');
            }
        } elseif (Request::int('customer')) {
            $customer = $this->db->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL', [Request::int('customer')]);
        }
        $this->view('delivery_notes/form', [
            'title' => $src ? 'Bon de livraison — ' . $src['label'] : 'Nouveau bon de livraison',
            'src' => $src, 'customer' => $customer,
            'walkInId' => (int) $this->db->fetchColumn('SELECT id FROM customers WHERE is_walk_in = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1'),
            'products' => $this->db->fetchAll('SELECT p.id, p.name, u.symbol FROM products p LEFT JOIN units u ON u.id = p.unit_id WHERE p.deleted_at IS NULL AND p.is_active = 1 ORDER BY p.name LIMIT 2000'),
            'breadcrumbs' => [['Bons de livraison', 'deliveries'], ['Nouveau', null]],
        ]);
    }

    public function store(): void
    {
        $items = $_POST['items'] ?? [];
        $in = [
            'source_type' => Request::string('source_type'), 'source_id' => Request::int('source_id'),
            'customer_id' => Request::int('customer_id'), 'delivery_date' => Request::string('delivery_date'),
            'address' => Request::string('address'), 'contact_name' => Request::string('contact_name'),
            'contact_phone' => Request::string('contact_phone'), 'driver_name' => Request::string('driver_name'), 'notes' => Request::string('notes'),
        ];
        $back = $in['source_type'] !== '' ? url('deliveries/create', ['from' => $in['source_type'], 'id' => $in['source_id']])
            : url('deliveries/create', $in['customer_id'] ? ['customer' => $in['customer_id']] : []);
        try {
            $id = DeliveryNoteService::create($in, is_array($items) ? array_values($items) : []);
        } catch (\DomainException $e) {
            Session::flash('danger', $e->getMessage());
            Session::flashInput($_POST);
            header('Location: ' . $back);
            exit;
        }
        Session::flash('success', 'Bon de livraison créé.');
        $this->redirect('deliveries/' . $id, ['print' => 1]);
    }

    public function show(int $id): void
    {
        try {
            $data = DeliveryNoteService::printData($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'deliveries');
        }
        $dn = $data['dn'];
        $this->view('delivery_notes/show', $data + [
            'title' => $dn['number'], 'emails' => CustomerMailService::history('delivery', $id),
            'people' => $this->db->fetch('SELECT (SELECT full_name FROM users WHERE id = ?) AS creator, (SELECT full_name FROM users WHERE id = ?) AS deliverer',
                [$dn['created_by'], $dn['delivered_by']]),
            'customerEmail' => CustomerMailService::customerEmail((int) $dn['customer_id']),
            'breadcrumbs' => [['Bons de livraison', 'deliveries'], [$dn['number'], null]],
        ]);
    }

    /** Impression A4 (défaut) ou A5 ; ?pdf=1 pour le PDF. */
    public function print(int $id): void
    {
        $format = Request::string('format') === 'a5' ? 'a5' : 'a4';
        try {
            $data = DeliveryNoteService::printData($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'deliveries');
        }
        if (Request::get('pdf')) {
            $pdf = DeliveryNoteService::pdf($id, $format);
            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . (Request::get('download') ? 'attachment' : 'inline') . '; filename="bon-livraison-' . preg_replace('/[^A-Za-z0-9._-]/', '-', $data['dn']['number']) . '.pdf"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            exit;
        }
        echo View::render('delivery_notes/print', $data + ['format' => $format, 'forPdf' => false, 'title' => 'Bon de livraison ' . $data['dn']['number']], null);
        exit;
    }

    public function ship(int $id): void
    {
        $this->act($id, fn() => DeliveryNoteService::ship($id, Request::string('driver_name')), 'Bon parti en livraison.');
    }

    public function deliver(int $id): void
    {
        $this->act($id, fn() => DeliveryNoteService::deliver($id, Request::string('recipient_name'), Request::string('delivered_at') ?: null), 'Livraison confirmée.');
    }

    public function cancel(int $id): void
    {
        $this->act($id, fn() => DeliveryNoteService::cancel($id, Request::string('reason')), 'Bon annulé.');
    }

    public function email(int $id): void
    {
        $this->act($id, fn() => CustomerMailService::sendManual('delivery', $id, Request::string('to')), 'Bon de livraison envoyé par e-mail au client.');
    }

    private function act(int $id, callable $fn, string $ok): void
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'deliveries/' . $id);
        }
        Session::flash('success', $ok);
        $this->redirect('deliveries/' . $id);
    }
}
