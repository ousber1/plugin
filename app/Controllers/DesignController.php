<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\DocumentNumber;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Services\NotificationService;
use App\Services\ProductionService;

/**
 * Commandes de design : brief, designer, échéance, versions envoyées au client,
 * retours et nombre de révisions, validation client, livraison des fichiers.
 * La validation fait avancer l'ordre de production lié.
 */
final class DesignController extends Controller
{
    public const STATUSES = [
        'new' => ['Nouveau', 'secondary'], 'in_progress' => ['En cours', 'primary'], 'sent_for_validation' => ['Envoyé au client', 'info'],
        'revision' => ['Révision demandée', 'warning'], 'validated' => ['Validé', 'success'], 'delivered' => ['Livré', 'dark'], 'cancelled' => ['Annulé', 'danger'],
    ];
    public const TYPES = [
        'logo' => 'Logo', 'brand_identity' => 'Identité visuelle', 'business_card' => 'Carte de visite', 'flyer' => 'Flyer', 'poster' => 'Affiche',
        'menu' => 'Menu', 'catalog' => 'Catalogue / brochure', 'social_media' => 'Réseaux sociaux', 'packaging' => 'Packaging', 'vehicle' => 'Habillage véhicule',
        'signage' => 'Signalétique / enseigne', 'photo_editing' => 'Retouche photo', 'video_editing' => 'Montage vidéo', 'campaign' => 'Campagne', 'other' => 'Autre',
    ];

    public static function badge(string $status): string
    {
        [$l, $c] = self::STATUSES[$status] ?? [$status, 'secondary'];
        return '<span class="badge text-bg-' . e($c) . (in_array($c, ['warning', 'info'], true) ? ' text-dark' : '') . '">' . e($l) . '</span>';
    }

    public function index(): void
    {
        $f = [
            'q' => Request::string('q'), 'status' => Request::string('status'), 'designer' => Request::int('designer'),
        ];
        $w = ['d.deleted_at IS NULL'];
        $p = [];
        if ($f['q'] !== '') {
            $w[] = '(d.number LIKE :q1 OR d.title LIKE :q2 OR c.full_name LIKE :q3 OR c.company_name LIKE :q4)';
            $p += ['q1' => "%{$f['q']}%", 'q2' => "%{$f['q']}%", 'q3' => "%{$f['q']}%", 'q4' => "%{$f['q']}%"];
        }
        if ($f['status'] === 'open') {
            $w[] = "d.status NOT IN ('delivered','cancelled')";
        } elseif (isset(self::STATUSES[$f['status']])) {
            $w[] = 'd.status = :st';
            $p['st'] = $f['status'];
        } else {
            $f['status'] = '';
        }
        if ($f['designer']) {
            $w[] = 'd.designer_id = :de';
            $p['de'] = $f['designer'];
        }
        $where = implode(' AND ', $w);
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn("SELECT COUNT(*) FROM design_orders d JOIN customers c ON c.id = d.customer_id WHERE {$where}", $p));
        $this->view('design/index', [
            'title' => 'Commandes de design', 'f' => $f, 'p' => $pg,
            'orders' => $this->db->fetchAll(
                "SELECT d.*, COALESCE(NULLIF(c.company_name,''), c.full_name) AS customer_name, u.full_name AS designer, po.number AS po_number
                   FROM design_orders d JOIN customers c ON c.id = d.customer_id LEFT JOIN users u ON u.id = d.designer_id LEFT JOIN production_orders po ON po.id = d.production_order_id
                  WHERE {$where} ORDER BY FIELD(d.status,'revision','in_progress','new','sent_for_validation','validated','delivered','cancelled'), d.deadline IS NULL, d.deadline
                  LIMIT {$pg->limit()} OFFSET {$pg->offset()}", $p),
            'counts' => array_column($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM design_orders WHERE deleted_at IS NULL GROUP BY status'), 'n', 'status'),
            'designers' => $this->designers(),
        ]);
    }

    public function create(): void
    {
        $po = Request::int('production') ? $this->db->fetch('SELECT id, number, title, customer_id, deadline FROM production_orders WHERE id = ? AND deleted_at IS NULL', [Request::int('production')]) : null;
        $cid = $po['customer_id'] ?? Request::int('customer');
        $this->form(null, $cid ? $this->db->fetch('SELECT id, code, full_name AS name, company_name FROM customers WHERE id = ?', [$cid]) : null, $po);
    }

    public function store(): void
    {
        try {
            $data = $this->input();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'design/create', Request::int('production_order_id') ? ['production' => Request::int('production_order_id')] : []);
        }
        $data += ['status' => 'new', 'created_by' => Auth::id()];
        $id = $this->db->transaction(static function ($db) use (&$data): int {
            $data['number'] = DocumentNumber::next('design');
            return $db->insert('design_orders', $data);
        });
        AuditLog::log('create', 'design', 'design_order', $id, 'Commande de design ' . $data['number'] . ' : ' . $data['title']);
        if ($data['designer_id'] && $data['designer_id'] !== Auth::id()) {
            NotificationService::create('production_new', 'Nouveau design assigné : ' . $data['number'], $data['title'], 'design/' . $id, 'info', $data['designer_id'], null, null, 'design_order', $id);
        }
        // L'ordre de production lié passe à l'étape design
        if ($data['production_order_id']) {
            $st = $this->db->fetchColumn('SELECT status FROM production_orders WHERE id = ?', [$data['production_order_id']]);
            if ($st === 'order') {
                ProductionService::setStatus((int) $data['production_order_id'], 'design', 'Commande de design ' . $data['number']);
            }
        }
        Session::flash('success', 'Commande de design créée.');
        $this->redirect('design/' . $id);
    }

    public function edit(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        $this->form($d, $this->db->fetch('SELECT id, code, full_name AS name, company_name FROM customers WHERE id = ?', [$d['customer_id']]),
            $d['production_order_id'] ? $this->db->fetch('SELECT id, number, title FROM production_orders WHERE id = ?', [$d['production_order_id']]) : null);
    }

    public function update(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        try {
            $data = $this->input();
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'design/' . $id . '/edit');
        }
        $this->db->update('design_orders', $data, 'id = :id', ['id' => $id]);
        AuditLog::log('update', 'design', 'design_order', $id, 'Commande de design ' . $d['number'] . ' modifiée');
        Session::flash('success', 'Commande de design mise à jour.');
        $this->redirect('design/' . $id);
    }

    private function form(?array $d, ?array $customer, ?array $po): void
    {
        $this->view('design/form', [
            'title' => $d ? 'Modifier ' . $d['number'] : 'Nouvelle commande de design', 'd' => $d, 'customer' => $customer, 'po' => $po,
            'designers' => $this->designers(),
            'services' => $this->db->fetchAll("SELECT id, code, name, selling_price FROM products WHERE deleted_at IS NULL AND is_active = 1 AND product_type = 'design' ORDER BY name"),
            'breadcrumbs' => [['Design', 'design'], [$d ? $d['number'] : 'Nouvelle', null]],
        ]);
    }

    private function input(): array
    {
        $cid = Request::int('customer_id');
        if (!$cid || !$this->db->fetchColumn('SELECT id FROM customers WHERE id = ? AND deleted_at IS NULL', [$cid])) {
            throw new \DomainException('Choisissez le client.');
        }
        $title = trim(Request::string('title'));
        if ($title === '') {
            throw new \DomainException('Indiquez l\'intitulé du design.');
        }
        $deadline = trim(Request::string('deadline'));
        $ts = $deadline !== '' ? strtotime(str_replace('T', ' ', $deadline)) : false;
        $po = Request::int('production_order_id') ?: null;
        if ($po && !$this->db->fetchColumn('SELECT id FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$po])) {
            $po = null;
        }
        $type = Request::string('design_type');
        return [
            'customer_id' => $cid, 'title' => mb_substr($title, 0, 190), 'production_order_id' => $po,
            'design_type' => isset(self::TYPES[$type]) ? $type : 'other', 'brief' => Request::string('brief') ?: null,
            'designer_id' => Request::int('designer_id') ?: null, 'product_id' => Request::int('product_id') ?: null,
            'deadline' => $ts ? date('Y-m-d H:i:s', $ts) : null,
            'max_revisions' => max(0, min(50, Request::int('max_revisions', 3))), 'fee' => max(0, round(Request::decimal('fee'), 2)),
        ];
    }

    public function show(int $id): void
    {
        $d = $this->db->fetch(
            "SELECT d.*, u.full_name AS designer, po.number AS po_number, po.status AS po_status, p.name AS service_name
               FROM design_orders d LEFT JOIN users u ON u.id = d.designer_id LEFT JOIN production_orders po ON po.id = d.production_order_id
               LEFT JOIN products p ON p.id = d.product_id WHERE d.id = ? AND d.deleted_at IS NULL", [$id]);
        if (!$d) {
            Session::flash('danger', 'Commande de design introuvable.');
            $this->redirect('design');
        }
        $this->view('design/show', [
            'title' => $d['number'], 'd' => $d,
            'customer' => $this->db->fetch('SELECT id, code, full_name AS name, company_name, phone, whatsapp, email FROM customers WHERE id = ?', [$d['customer_id']]),
            'revisions' => $this->db->fetchAll(
                'SELECT r.*, u.full_name, f.original_name, f.mime_type, f.id AS fid FROM design_revisions r LEFT JOIN users u ON u.id = r.user_id
                   LEFT JOIN production_files f ON f.id = r.file_id WHERE r.design_order_id = ? ORDER BY r.revision_number DESC', [$id]),
            'files' => $this->db->fetchAll('SELECT f.*, u.full_name FROM production_files f LEFT JOIN users u ON u.id = f.uploaded_by WHERE f.design_order_id = ? ORDER BY f.created_at DESC', [$id]),
            'designers' => $this->designers(),
            'breadcrumbs' => [['Design', 'design'], [$d['number'], null]],
        ]);
    }

    /** Changement de statut manuel (démarrer, valider, livrer, annuler). */
    public function status(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        $to = Request::string('status');
        if (!isset(self::STATUSES[$to])) {
            $this->redirect('design/' . $id);
        }
        $this->setStatus($d, $to, Request::string('note'));
        Session::flash('success', 'Statut : ' . self::STATUSES[$to][0] . '.');
        $this->redirect('design/' . $id);
    }

    private function setStatus(array $d, string $to, string $note = ''): void
    {
        $upd = ['status' => $to];
        if ($to === 'validated') {
            $upd['validated_at'] = date('Y-m-d H:i:s');
        }
        if ($to === 'delivered') {
            $upd['delivered_at'] = date('Y-m-d H:i:s');
            $upd['validated_at'] = $d['validated_at'] ?: date('Y-m-d H:i:s');
        }
        $this->db->update('design_orders', $upd, 'id = :id', ['id' => $d['id']]);
        AuditLog::log('status', 'design', 'design_order', (int) $d['id'], 'Design ' . $d['number'] . ' : ' . self::STATUSES[$d['status']][0] . ' → ' . self::STATUSES[$to][0] . ($note !== '' ? ' (' . $note . ')' : ''));

        // Synchronisation avec l'ordre de production lié
        if ($d['production_order_id']) {
            $po = $this->db->fetch('SELECT status FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$d['production_order_id']]);
            if ($po) {
                $target = match ($to) {
                    'in_progress', 'revision' => in_array($po['status'], ['order', 'design_validation'], true) ? 'design' : null,
                    'sent_for_validation' => in_array($po['status'], ['order', 'design'], true) ? 'design_validation' : null,
                    'validated', 'delivered' => in_array($po['status'], ['order', 'design', 'design_validation'], true) ? 'production' : null,
                    default => null,
                };
                if ($target) {
                    ProductionService::setStatus((int) $d['production_order_id'], $target, 'Design ' . $d['number'] . ' : ' . self::STATUSES[$to][0]);
                }
            }
        }
        if ($to === 'validated' && $d['designer_id']) {
            NotificationService::create('design_validation', 'Design validé par le client : ' . $d['number'], $d['title'], 'design/' . $d['id'], 'success', (int) $d['designer_id'], null, null, 'design_order', (int) $d['id']);
        }
    }

    /** Nouvelle version envoyée au client (fichier + commentaire du designer). */
    public function revision(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        if (in_array($d['status'], ['delivered', 'cancelled'], true)) {
            $this->fail('Cette commande est clôturée.', 'design/' . $id);
        }
        $fileId = null;
        try {
            if (\App\Core\Uploader::has('file')) {
                $fileId = ProductionController::storeFile('design', $id, ['design_order_id' => $id], 'proof');
            }
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 'design/' . $id);
        }
        $comment = trim(Request::string('designer_comment'));
        if (!$fileId && $comment === '') {
            $this->fail('Joignez la maquette ou ajoutez un commentaire.', 'design/' . $id);
        }
        $n = (int) $this->db->fetchColumn('SELECT COALESCE(MAX(revision_number), 0) FROM design_revisions WHERE design_order_id = ?', [$id]) + 1;
        $this->db->insert('design_revisions', ['design_order_id' => $id, 'revision_number' => $n, 'designer_comment' => $comment ?: null, 'file_id' => $fileId, 'user_id' => Auth::id()]);
        $this->setStatus($d, 'sent_for_validation', 'Version ' . $n);
        NotificationService::create('design_validation', 'Design à valider : ' . $d['number'] . ' (V' . $n . ')', $d['title'], 'design/' . $id, 'info', null, null, null, 'design_order', $id);
        Session::flash('success', 'Version ' . $n . ' enregistrée : en attente de validation du client.');
        $this->redirect('design/' . $id);
    }

    /** Réponse du client sur la dernière version : validation ou demande de modification. */
    public function feedback(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        $decision = Request::string('decision');
        $feedback = trim(Request::string('customer_feedback'));
        $last = $this->db->fetch('SELECT id, revision_number FROM design_revisions WHERE design_order_id = ? ORDER BY revision_number DESC LIMIT 1', [$id]);
        if ($last && $feedback !== '') {
            $this->db->update('design_revisions', ['customer_feedback' => mb_substr($feedback, 0, 5000)], 'id = :id', ['id' => $last['id']]);
        }
        if ($decision === 'validate') {
            $this->setStatus($d, 'validated', $feedback);
            Session::flash('success', 'Design validé par le client.' . ($d['production_order_id'] ? ' L\'ordre de production passe en fabrication.' : ''));
        } else {
            if ($feedback === '') {
                $this->fail('Décrivez les modifications demandées par le client.', 'design/' . $id);
            }
            $count = (int) $d['revisions_count'] + 1;
            $this->db->update('design_orders', ['revisions_count' => $count], 'id = :id', ['id' => $id]);
            $this->setStatus($d, 'revision', $feedback);
            if ($d['designer_id']) {
                NotificationService::create('design_validation', 'Révision demandée : ' . $d['number'], mb_substr($feedback, 0, 200), 'design/' . $id, 'warning', (int) $d['designer_id'], null, null, 'design_order', $id);
            }
            $over = (int) $d['max_revisions'] > 0 && $count > (int) $d['max_revisions'];
            Session::flash($over ? 'warning' : 'success', 'Révision n° ' . $count . ' demandée.' . ($over ? ' Attention : le forfait de ' . (int) $d['max_revisions'] . ' révision(s) incluse(s) est dépassé — prévoyez un supplément.' : ''));
        }
        $this->redirect('design/' . $id);
    }

    public function upload(int $id): void
    {
        $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        try {
            ProductionController::storeFile('design', $id, ['design_order_id' => $id]);
        } catch (\Throwable $e) {
            $this->fail($e->getMessage(), 'design/' . $id);
        }
        Session::flash('success', 'Fichier ajouté.');
        $this->redirect('design/' . $id);
    }

    public function delete(int $id): void
    {
        $d = $this->findOrFail('design_orders', $id, 'design', 'Commande de design');
        $this->db->update('design_orders', ['deleted_at' => date('Y-m-d H:i:s')], 'id = :id', ['id' => $id]);
        AuditLog::log('delete', 'design', 'design_order', $id, 'Commande de design ' . $d['number'] . ' supprimée');
        Session::flash('success', 'Commande de design supprimée.');
        $this->redirect('design');
    }

    private function designers(): array
    {
        return $this->db->fetchAll(
            "SELECT u.id, u.full_name, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id
              WHERE u.deleted_at IS NULL AND u.is_active = 1 ORDER BY (r.code = 'designer') DESC, u.full_name"
        );
    }
}

