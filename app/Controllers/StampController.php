<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Csv;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Uploader;
use App\Services\CustomerService;
use App\Services\StampService;

/**
 * Registre des cachets : commandes de cachets, justificatifs légaux du client,
 * validation, remise tracée et fiche de commande signée par le client.
 */
final class StampController extends Controller
{
    private const FROM = 'FROM stamp_orders s JOIN customers c ON c.id = s.customer_id LEFT JOIN users u ON u.id = s.created_by';

    private function filters(): array
    {
        $from = Request::string('from');
        $to = Request::string('to');
        $status = Request::string('status');
        return [
            'q' => Request::string('q'),
            'status' => isset(StampService::STATUSES[$status]) ? $status : '',
            'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : '',
            'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : '',
        ];
    }

    private function where(array $f): array
    {
        $w = ['1=1'];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = '(s.number LIKE :q1 OR s.legal_name LIKE :q2 OR s.ice LIKE :q3 OR s.rc LIKE :q4 OR s.requester_cin LIKE :q5 OR s.delivered_cin LIKE :q6 OR c.full_name LIKE :q7 OR c.company_name LIKE :q8 OR s.stamp_text LIKE :q9)';
            for ($i = 1; $i <= 9; $i++) {
                $p['q' . $i] = '%' . $f['q'] . '%';
            }
        }
        if ($f['status'] !== '') {
            $w[] = 's.status = :status';
            $p['status'] = $f['status'];
        }
        if ($f['from'] !== '') {
            $w[] = 's.created_at >= :from';
            $p['from'] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $w[] = 's.created_at <= :to';
            $p['to'] = $f['to'] . ' 23:59:59';
        }
        return [implode(' AND ', $w), $p];
    }

    public function index(): void
    {
        $f = $this->filters();
        [$where, $params] = $this->where($f);
        $p = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*) ' . self::FROM . " WHERE {$where}", $params));
        $this->view('stamps/index', [
            'title' => 'Registre des cachets', 'f' => $f, 'p' => $p, 'counts' => StampService::counts(),
            'rows' => $this->db->fetchAll('SELECT s.*, c.full_name, c.company_name, c.code AS customer_code, u.full_name AS creator,
                    (SELECT COUNT(*) FROM stamp_order_documents d WHERE d.stamp_order_id = s.id) AS docs ' . self::FROM
                . " WHERE {$where} ORDER BY s.id DESC LIMIT {$p->limit()} OFFSET {$p->offset()}", $params),
        ]);
    }

    public function export(): void
    {
        [$where, $params] = $this->where($this->filters());
        $rows = $this->db->fetchAll('SELECT s.*, c.code AS customer_code, u.full_name AS creator, v.full_name AS verifier,
                (SELECT GROUP_CONCAT(CONCAT(f.doc_type, IFNULL(CONCAT(\' \', f.doc_number), \'\')) SEPARATOR \' | \') FROM stamp_order_documents d JOIN customer_files f ON f.id = d.customer_file_id WHERE d.stamp_order_id = s.id) AS docs '
            . self::FROM . ' LEFT JOIN users v ON v.id = s.verified_by' . " WHERE {$where} ORDER BY s.id", $params);
        foreach ($rows as &$r) {
            $r['type_label'] = StampService::typeLabel($r['stamp_type']);
            $r['status_label'] = StampService::STATUSES[$r['status']][0];
            $r['date'] = format_date($r['created_at'], true);
            $r['delivered'] = $r['delivered_at'] ? format_date($r['delivered_at'], true) : '';
        }
        unset($r);
        Csv::download('registre-cachets-' . date('Y-m-d') . '.csv', [
            'number' => 'N°', 'date' => 'Date', 'customer_code' => 'Client', 'legal_name' => 'Nom sur le cachet', 'type_label' => 'Type',
            'quantity' => 'Qté', 'stamp_text' => 'Texte', 'ice' => 'ICE', 'rc' => 'RC', 'if_number' => 'IF', 'ae_number' => 'N° auto-entrepreneur',
            'requester_name' => 'Demandeur', 'requester_cin' => 'CIN demandeur', 'requester_quality' => 'Qualité', 'docs' => 'Justificatifs',
            'status_label' => 'Statut', 'verifier' => 'Validé par', 'verification_note' => 'Dérogation', 'delivered' => 'Livré le',
            'delivered_to' => 'Remis à', 'delivered_cin' => 'CIN', 'creator' => 'Saisi par',
        ], $rows);
    }

    public function create(): void
    {
        $customer = null;
        if ($cid = Request::int('customer')) {
            $customer = $this->db->fetch('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL AND is_walk_in = 0', [$cid]);
        }
        $this->view('stamps/form', ['title' => 'Nouveau cachet', 's' => null, 'customer' => $customer,
            'breadcrumbs' => [['Registre des cachets', 'stamps'], ['Nouveau', null]]]);
    }

    public function store(): void
    {
        try {
            $id = StampService::create(Request::int('customer_id'), $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/create', Request::int('customer_id') ? ['customer' => Request::int('customer_id')] : []);
        }
        Session::flash('success', 'Cachet enregistré. Ajoutez maintenant les justificatifs légaux du client.');
        $this->redirect('stamps/' . $id);
    }

    private function load(int $id): array
    {
        try {
            return StampService::find($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps');
        }
    }

    public function show(int $id): void
    {
        $s = $this->load($id);
        $customer = $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]);
        $attached = StampService::attachedDocuments($id);
        [$ok, $problems] = StampService::checkDocuments($s, $attached);
        $this->view('stamps/show', [
            'title' => 'Cachet ' . $s['number'], 's' => $s, 'customer' => $customer, 'attached' => $attached,
            'available' => array_values(array_filter(StampService::customerDocuments((int) $s['customer_id']),
                static fn($d) => !in_array((int) $d['id'], array_map('intval', array_column($attached, 'id')), true))),
            'ok' => $ok, 'problems' => $problems,
            'people' => $this->db->fetch('SELECT
                    (SELECT full_name FROM users WHERE id = ?) AS creator, (SELECT full_name FROM users WHERE id = ?) AS verifier,
                    (SELECT full_name FROM users WHERE id = ?) AS deliverer', [$s['created_by'], $s['verified_by'], $s['delivered_by']]),
            'sale' => $s['sale_id'] ? $this->db->fetch('SELECT id, number, total FROM sales WHERE id = ?', [$s['sale_id']]) : null,
            'breadcrumbs' => [['Registre des cachets', 'stamps'], [$s['number'], null]],
        ]);
    }

    public function edit(int $id): void
    {
        $s = $this->load($id);
        if (in_array($s['status'], ['delivered', 'cancelled'], true)) {
            $this->fail('Ce cachet est clôturé : il ne peut plus être modifié.', 'stamps/' . $id);
        }
        $this->view('stamps/form', ['title' => 'Modifier le cachet ' . $s['number'], 's' => $s,
            'customer' => $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]),
            'breadcrumbs' => [['Registre des cachets', 'stamps'], [$s['number'], 'stamps/' . $id], ['Modifier', null]]]);
    }

    public function update(int $id): void
    {
        try {
            StampService::update($id, $_POST);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id . '/edit');
        }
        Session::flash('success', 'Cachet mis à jour.');
        $this->redirect('stamps/' . $id);
    }

    /** Envoi d'un nouveau justificatif : enregistré dans les fichiers du client et rattaché au cachet. */
    public function upload(int $id): void
    {
        $s = $this->load($id);
        if (in_array($s['status'], ['delivered', 'cancelled'], true)) {
            $this->fail('Ce cachet est clôturé.', 'stamps/' . $id);
        }
        $stored = null;
        try {
            $stored = Uploader::privateFile('file', 'customers/' . $s['customer_id'], \App\Core\Receipt::TYPES, 10 * 1024);
            $fid = StampService::addCustomerDocument((int) $s['customer_id'], Request::string('doc_type'), Request::string('doc_number'),
                Request::string('expires_at'), $stored);
            StampService::attach($id, [$fid]);
        } catch (\DomainException | \RuntimeException $e) {
            if ($stored) {
                @unlink(BASE_PATH . '/storage/uploads/' . $stored[0]);
            }
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash('success', 'Justificatif ajouté au dossier du client et rattaché au cachet.');
        $this->redirect('stamps/' . $id);
    }

    public function attach(int $id): void
    {
        try {
            $n = StampService::attach($id, (array) Request::post('files', []));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash($n ? 'success' : 'warning', $n ? $n . ' justificatif(s) rattaché(s).' : 'Aucun justificatif sélectionné.');
        $this->redirect('stamps/' . $id);
    }

    public function detach(int $id, int $fileId): void
    {
        try {
            StampService::detach($id, $fileId);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash('success', 'Justificatif retiré du cachet (il reste dans le dossier du client).');
        $this->redirect('stamps/' . $id);
    }

    public function document(int $id, int $fileId): void
    {
        $s = $this->load($id);
        $f = $this->db->fetch('SELECT * FROM customer_files WHERE id = ? AND customer_id = ? AND doc_type IS NOT NULL', [$fileId, $s['customer_id']]);
        $path = $f ? BASE_PATH . '/storage/uploads/' . $f['stored_name'] : '';
        if (!$f || !preg_match('#^customers/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $f['stored_name']) || !is_file($path)) {
            $this->fail('Fichier introuvable.', 'stamps/' . $id);
        }
        $inline = in_array($f['mime_type'], ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'], true) && Request::get('inline');
        header('Content-Type: ' . ($inline ? $f['mime_type'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($f['original_name']) . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'");
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function verify(int $id): void
    {
        try {
            StampService::verify($id, Request::string('override_reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash('success', 'Justificatifs validés : le cachet peut être fabriqué et livré.');
        $this->redirect('stamps/' . $id);
    }

    public function deliver(int $id): void
    {
        try {
            StampService::deliver($id, Request::string('delivered_to'), Request::string('delivered_cin'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash('success', 'Remise du cachet enregistrée.');
        $this->redirect('stamps/' . $id);
    }

    public function cancel(int $id): void
    {
        try {
            StampService::cancel($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        Session::flash('success', 'Cachet annulé.');
        $this->redirect('stamps/' . $id);
    }

    /** BAT / empreinte du cachet (image ou PDF privé). */
    public function proof(int $id): void
    {
        $s = $this->load($id);
        if (in_array($s['status'], ['delivered', 'cancelled'], true)) {
            $this->fail('Ce cachet est clôturé.', 'stamps/' . $id);
        }
        try {
            $file = \App\Core\Receipt::store('proof', 'stamps');
            if (!$file) {
                throw new \RuntimeException('Choisissez une image ou un PDF.');
            }
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage(), 'stamps/' . $id);
        }
        \App\Core\Receipt::delete($s['proof_file'], 'stamps');
        $this->db->update('stamp_orders', ['proof_file' => $file], 'id = :id', ['id' => $id]);
        \App\Core\AuditLog::log('update', 'stamps', 'stamp_order', $id, 'BAT / empreinte ajouté au cachet ' . $s['number']);
        Session::flash('success', 'BAT / empreinte enregistré.');
        $this->redirect('stamps/' . $id);
    }

    public function proofFile(int $id): void
    {
        $s = $this->load($id);
        if (!\App\Core\Receipt::send($s['proof_file'], 'stamps', 'bat-' . $s['number'])) {
            $this->fail('Fichier introuvable.', 'stamps/' . $id);
        }
    }

    /** Fiche de commande à faire signer par le client (déclaration sur l'honneur). */
    public function print(int $id): void
    {
        $s = $this->load($id);
        $proof = null;
        if ($s['proof_file'] && preg_match('/\.(png|jpg|webp)$/', $s['proof_file']) && is_file(BASE_PATH . '/storage/uploads/' . $s['proof_file'])) {
            $ext = pathinfo($s['proof_file'], PATHINFO_EXTENSION);
            $proof = 'data:image/' . ($ext === 'jpg' ? 'jpeg' : $ext) . ';base64,' . base64_encode((string) file_get_contents(BASE_PATH . '/storage/uploads/' . $s['proof_file']));
        }
        $this->printable('stamps/print', [
            'title' => 'Commande de cachet ' . $s['number'], 's' => $s, 'proof' => $proof,
            'customer' => $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$s['customer_id']]),
            'attached' => StampService::attachedDocuments($id),
            'people' => $this->db->fetch('SELECT (SELECT full_name FROM users WHERE id = ?) AS creator, (SELECT full_name FROM users WHERE id = ?) AS verifier,
                (SELECT full_name FROM users WHERE id = ?) AS deliverer', [$s['created_by'], $s['verified_by'], $s['delivered_by']]),
        ], 'cachet-' . $s['number']);
    }
}
