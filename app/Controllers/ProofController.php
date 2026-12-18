<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Lang;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Uploader;
use App\Services\Proof\ProofAudit;
use App\Services\Proof\ProofCertificate;
use App\Services\Proof\ProofFiles;
use App\Services\Proof\ProofNotifier;
use App\Services\Proof\ProofPortal;
use App\Services\Proof\ProofService;

/**
 * CLIENT PROOF APPROVAL PRO — espace équipe : tableau de bord, création depuis une commande, éditeur
 * d'épreuve (fichiers, versions, aperçu annoté, commentaires, statut, échéance, avis), décisions,
 * dérogation de production, historique des accords et réglages.
 */
final class ProofController extends Controller
{
    public const CDN = [
        'pdfjs' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js',
        'pdfjsWorker' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js',
        'utif' => 'https://cdn.jsdelivr.net/npm/utif@3.1.0/UTIF.js',
        'pako' => 'https://cdn.jsdelivr.net/npm/pako@2.1.0/dist/pako.min.js',
    ];

    private function crumbs(string $label): array
    {
        return [['Production', null], [t('cp.title'), 'proofs'], [$label, null]];
    }

    /** Réponse commune : JSON pour les appels AJAX, sinon message + redirection. */
    private function done(string $message, string $route, array $extra = []): never
    {
        if (Request::isAjax()) {
            $this->json(['success' => true, 'message' => $message] + $extra);
        }
        Session::flash('success', $message);
        $this->redirect($route);
    }

    private function error(string $message, string $route): never
    {
        if (Request::isAjax()) {
            $this->json(['success' => false, 'message' => $message], 422);
        }
        $this->fail($message, $route);
    }

    private function proof(int $id): array
    {
        $p = ProofService::find($id);
        if (!$p) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => t('cp.err.not_found')], 404);
            }
            Session::flash('danger', t('cp.err.not_found'));
            $this->redirect('proofs/list');
        }
        return $p;
    }

    public function locale(): void
    {
        try {
            Lang::save((int) Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'proofs');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^proofs(/[a-z0-9/_-]*)?$#', $back) ? $back : 'proofs');
    }

    /* ================================================================== Tableau de bord et listes */

    public function dashboard(): void
    {
        $this->view('proofs/dashboard', ['title' => t('cp.menu.dashboard'), 'breadcrumbs' => $this->crumbs(t('cp.menu.dashboard')), 'stats' => ProofService::stats(),
            'attention' => ProofService::search(['status' => 'revisions'], 8, 0),
            'waiting' => ProofService::search(['status' => 'waiting'], 8, 0),
            'overdue' => ProofService::search(['deadline' => 'overdue'], 6, 0),
            'recentApprovals' => $this->db->fetchAll("SELECT a.id, a.proof_id, a.decision, a.reviewer_name, a.created_at, a.certificate_no, p.number, p.title, v.version_no
                FROM client_proof_approvals a JOIN client_proofs p ON p.id = a.proof_id JOIN client_proof_versions v ON v.id = a.version_id ORDER BY a.id DESC LIMIT 8")]);
    }

    public function index(): void
    {
        $f = ['q' => Request::string('q'), 'status' => Request::string('status'), 'customer_id' => Request::int('customer_id'), 'user_id' => Request::int('user_id'),
            'category' => Request::string('category'), 'from' => Request::string('from'), 'to' => Request::string('to'), 'deadline' => Request::string('deadline')];
        $total = ProofService::search($f, 0, 0, true);
        $pg = Paginator::fromRequest($total, 24);
        $menu = ['waiting' => 'waiting', 'revisions' => 'revisions', 'approved' => 'approved', 'rejected' => 'rejected'];
        $active = $menu[$f['status']] ?? 'list';
        $this->view('proofs/list', ['title' => t('cp.menu.' . $active), 'breadcrumbs' => $this->crumbs(t('cp.menu.' . $active)), 'rows' => ProofService::search($f, $pg->limit(), $pg->offset()),
            'p' => $pg, 'f' => $f, 'active' => $active,
            'customers' => $f['customer_id'] ? $this->db->fetchAll('SELECT id, full_name, company_name FROM customers WHERE id = ?', [$f['customer_id']]) : [],
            'users' => $this->db->fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name')]);
    }

    public function history(): void
    {
        $where = [];
        $args = [];
        if (in_array(Request::string('decision'), ['approved', 'changes_requested', 'rejected'], true)) {
            $where[] = 'a.decision = ?';
            $args[] = Request::string('decision');
        }
        if (($q = Request::string('q')) !== '') {
            $where[] = '(p.number LIKE ? OR p.title LIKE ? OR a.reviewer_name LIKE ? OR a.certificate_no LIKE ?)';
            array_push($args, ...array_fill(0, 4, '%' . $q . '%'));
        }
        $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM client_proof_approvals a JOIN client_proofs p ON p.id = a.proof_id JOIN client_proof_versions v ON v.id = a.version_id JOIN customers c ON c.id = p.customer_id' . $sqlWhere;
        $pg = Paginator::fromRequest((int) $this->db->fetchColumn('SELECT COUNT(*)' . $from, $args), 30);
        $overrides = $this->db->fetchAll('SELECT p.id, p.number, p.title, p.override_at, p.override_reason, u.full_name, v.version_no FROM client_proofs p
            JOIN users u ON u.id = p.override_by LEFT JOIN client_proof_versions v ON v.id = p.override_version_id WHERE p.override_at IS NOT NULL ORDER BY p.override_at DESC LIMIT 30');
        $this->view('proofs/history', ['title' => t('cp.menu.history'), 'breadcrumbs' => $this->crumbs(t('cp.menu.history')), 'p' => $pg, 'overrides' => $overrides,
            'rows' => $this->db->fetchAll('SELECT a.*, p.number, p.title, v.version_no, c.full_name AS customer_name, c.company_name' . $from . ' ORDER BY a.id DESC LIMIT '
                . $pg->limit() . ' OFFSET ' . $pg->offset(), $args), 'chain' => ProofService::verifyApprovalChain()]);
    }

    /* ================================================================== Création */

    public function create(): void
    {
        try {
            $d = ProofService::defaults(Request::int('production') ?: null, Request::int('sales_order') ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'proofs');
        }
        $d['deadline'] = date('Y-m-d\TH:i', strtotime('+2 days 18:00'));
        $prodFiles = $d['production_order_id'] ? $this->db->fetchAll("SELECT id, original_name, file_size, file_type FROM production_files WHERE production_order_id = ? ORDER BY id DESC", [$d['production_order_id']]) : [];
        $this->view('proofs/create', ['title' => t('cp.menu.create'), 'breadcrumbs' => $this->crumbs(t('cp.menu.create')), 'd' => $d,
            'customer' => $d['customer_id'] ? $this->db->fetch('SELECT id, full_name, company_name, phone, email FROM customers WHERE id = ?', [$d['customer_id']]) : null,
            'production' => $d['production_order_id'] ? $this->db->fetch('SELECT id, number, title, status FROM production_orders WHERE id = ?', [$d['production_order_id']]) : null,
            'salesOrder' => $d['sales_order_id'] ? $this->db->fetch('SELECT id, number FROM sales_orders WHERE id = ?', [$d['sales_order_id']]) : null,
            'prodFiles' => array_values(array_filter($prodFiles, static fn($f) => preg_match('/\.(pdf|png|jpe?g|tiff?|svg)$/i', (string) $f['original_name']))),
            'orders' => $this->db->fetchAll("SELECT po.id, po.number, po.title, c.full_name, c.company_name FROM production_orders po JOIN customers c ON c.id = po.customer_id
                WHERE po.deleted_at IS NULL AND po.status NOT IN ('completed','cancelled') ORDER BY po.id DESC LIMIT 200"),
            'users' => $this->db->fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'),
            'maxMb' => (int) round(ProofFiles::maxBytes() / 1048576), 'otpDefault' => (bool) Settings::get('proof_otp_default', false),
            'downloadDefault' => (bool) Settings::get('proof_download_default', false)]);
    }

    public function store(): void
    {
        $in = $_POST;
        $in['allow_download'] = Request::post('allow_download') ? 1 : 0;
        $in['require_otp'] = Request::post('require_otp') ? 1 : 0;
        try {
            $id = ProofService::create($in);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'proofs/create', array_filter(['production' => Request::int('production_order_id'), 'sales_order' => Request::int('sales_order_id')]));
        }
        $errors = $this->uploadInto($id);
        foreach (array_map('intval', (array) ($_POST['production_files'] ?? [])) as $fid) {
            try {
                ProofService::addProductionFile($id, $fid);
            } catch (\DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($errors) {
            Session::flash('warning', implode(' ', $errors));
        }
        Session::flash('success', t('cp.created'));
        $this->redirect('proofs/' . $id);
    }

    /** Fichiers envoyés (champ files[]) ajoutés à la version brouillon. Retourne les erreurs. */
    private function uploadInto(int $id): array
    {
        $errors = [];
        $f = $_FILES['files'] ?? null;
        if (!$f || !is_array($f['name'])) {
            return [];
        }
        foreach ($f['name'] as $i => $name) {
            if ((int) $f['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ((int) $f['error'][$i] !== UPLOAD_ERR_OK) {
                $errors[] = $name . ' : ' . Uploader::errorMessage((int) $f['error'][$i]);
                continue;
            }
            try {
                ProofService::addFile($id, (string) $f['tmp_name'][$i], (string) $name);
            } catch (\DomainException $e) {
                $errors[] = $name . ' : ' . $e->getMessage();
            }
        }
        return $errors;
    }

    /* ================================================================== Éditeur */

    public function show(int $id): void
    {
        $p = $this->proof($id);
        $versions = ProofService::versions($id);
        $draft = ProofService::draftVersion($id);
        $viewId = Request::int('v') ?: (int) ($p['current_version_id'] ?: ($draft['id'] ?? 0));
        $viewVersion = null;
        foreach ($versions as $v) {
            if ((int) $v['id'] === $viewId) {
                $viewVersion = $v;
            }
        }
        $viewVersion ??= $versions[0] ?? null;
        $prodFiles = $p['production_order_id'] ? $this->db->fetchAll('SELECT id, original_name FROM production_files WHERE production_order_id = ? ORDER BY id DESC', [$p['production_order_id']]) : [];
        $this->view('proofs/show', [
            'title' => $p['number'], 'breadcrumbs' => $this->crumbs($p['number']), 'pr' => $p, 'versions' => $versions, 'draft' => $draft,
            'viewVersion' => $viewVersion, 'draftFiles' => $draft ? ProofService::files((int) $draft['id']) : [],
            'comments' => ProofService::comments($id), 'approvals' => ProofService::approvals($id), 'revisions' => ProofService::revisions($id),
            'timeline' => ProofService::timeline($id), 'chain' => ProofAudit::verifyChain($id), 'notifications' => ProofNotifier::history($id),
            'reminders' => ProofNotifier::reminders($id), 'tokens' => ProofPortal::tokens($id), 'link' => ProofPortal::activeUrl($id),
            'clears' => ProofService::clears($p), 'users' => $this->db->fetchAll('SELECT id, full_name FROM users WHERE is_active = 1 ORDER BY full_name'),
            'prodFiles' => array_values(array_filter($prodFiles, static fn($f) => preg_match('/\.(pdf|png|jpe?g|tiff?|svg)$/i', (string) $f['original_name']))),
            'integrity' => $p['current_version_id'] ? ProofFiles::verify(ProofService::version($id, (int) $p['current_version_id']), ProofService::files((int) $p['current_version_id'])) : [],
            'maxMb' => (int) round(ProofFiles::maxBytes() / 1048576), 'statement' => ProofService::statement($p['lang']),
            'viewer' => $this->viewerConfig($p, $versions, $viewVersion ? (int) $viewVersion['id'] : 0),
            'scripts' => [asset('js/proof-viewer.js')],
        ]);
    }

    /** Configuration de la visionneuse (équipe). */
    private function viewerConfig(array $p, array $versions, int $versionId): array
    {
        $vs = [];
        foreach (array_reverse($versions) as $v) {
            $files = [];
            foreach (ProofService::files((int) $v['id']) as $f) {
                $files[] = ['id' => (int) $f['id'], 'key' => $f['public_key'], 'name' => $f['original_name'], 'type' => $f['file_type'], 'pages' => (int) ($f['page_count'] ?: 1),
                    'url' => url('proofs/' . $p['id'] . '/file/' . $f['id']), 'thumb' => $f['thumb_path'] === null, 'thumbUrl' => url('proofs/' . $p['id'] . '/files/' . $f['id'] . '/thumb'),
                    'w' => $f['width_px'], 'h' => $f['height_px']];
            }
            $vs[] = ['id' => (int) $v['id'], 'no' => (int) $v['version_no'], 'label' => $v['label'], 'status' => $v['status'], 'files' => $files];
        }
        $anns = [];
        foreach ($this->db->fetchAll('SELECT a.*, c.id AS comment_id, c.body, c.author_name AS c_author FROM client_proof_annotations a LEFT JOIN client_proof_comments c ON c.annotation_id = a.id AND c.parent_id IS NULL
                WHERE a.proof_id = ? ORDER BY a.id', [$p['id']]) as $a) {
            $anns[] = ['id' => (int) $a['id'], 'version' => (int) $a['version_id'], 'file' => (int) $a['file_id'], 'page' => (int) $a['page_no'], 'kind' => $a['kind'],
                'x' => (float) $a['x'], 'y' => (float) $a['y'], 'w' => $a['w'] !== null ? (float) $a['w'] : null, 'h' => $a['h'] !== null ? (float) $a['h'] : null,
                'color' => $a['color'], 'status' => $a['status'], 'comment' => (int) $a['comment_id'], 'body' => (string) $a['body'], 'author' => (string) ($a['author_name'] ?? $a['c_author'] ?? '')];
        }
        return ['mode' => 'staff', 'versions' => $vs, 'version' => $versionId, 'annotations' => $anns, 'canAnnotate' => can('proofs.manage'),
            'commentUrl' => url('proofs/' . $p['id'] . '/comments'), 'csrf' => csrf_token(), 'dir' => Lang::dir()] + self::CDN + ['i18n' => Lang::prefixed('cp.js.')];
    }

    public function update(int $id): void
    {
        $this->proof($id);
        $in = $_POST;
        $in['allow_download'] = Request::post('allow_download') ? 1 : 0;
        $in['require_otp'] = Request::post('require_otp') ? 1 : 0;
        try {
            ProofService::update($id, $in);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.saved'), 'proofs/' . $id);
    }

    public function upload(int $id): void
    {
        $this->proof($id);
        $errors = $this->uploadInto($id);
        foreach (array_map('intval', (array) ($_POST['production_files'] ?? [])) as $fid) {
            try {
                ProofService::addProductionFile($id, $fid);
            } catch (\DomainException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($errors) {
            $this->error(implode(' ', $errors), 'proofs/' . $id);
        }
        $this->done(t('cp.files_added'), 'proofs/' . $id);
    }

    public function newDraft(int $id): void
    {
        $this->proof($id);
        try {
            ProofService::ensureDraft($id);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.draft_opened'), 'proofs/' . $id);
    }

    public function fileDelete(int $id, int $fileId): void
    {
        $this->proof($id);
        try {
            ProofService::removeFile($id, $fileId);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.file_removed'), 'proofs/' . $id);
    }

    public function fileMove(int $id, int $fileId): void
    {
        $this->proof($id);
        try {
            ProofService::moveFile($id, $fileId, Request::int('dir') < 0 ? -1 : 1);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.saved'), 'proofs/' . $id);
    }

    public function fileThumb(int $id, int $fileId): void
    {
        $this->proof($id);
        try {
            ProofService::saveThumb($id, $fileId, (string) Request::post('image'));
        } catch (\DomainException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        $this->json(['success' => true]);
    }

    /** Fichier d'une version (aperçu ou téléchargement), réservé à l'équipe. */
    public function file(int $id, int $fileId): void
    {
        $f = $this->db->fetch('SELECT * FROM client_proof_files WHERE id = ? AND proof_id = ?', [$fileId, $id]);
        if (!$f) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        try {
            $path = ProofFiles::path((string) $f['stored_path']);
        } catch (\DomainException) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        if (!is_file($path)) {
            http_response_code(404);
            exit('Fichier introuvable.');
        }
        ProofFiles::send($path, (string) $f['mime'], (string) $f['original_name'], Request::int('dl') === 1);
    }

    public function thumb(int $id, int $fileId): void
    {
        $f = $this->db->fetch('SELECT thumb_path FROM client_proof_files WHERE id = ? AND proof_id = ?', [$fileId, $id]);
        try {
            $path = $f && $f['thumb_path'] ? ProofFiles::path((string) $f['thumb_path']) : '';
        } catch (\DomainException) {
            $path = '';
        }
        if ($path === '' || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        ProofFiles::send($path, 'image/png', 'apercu.png', false);
    }

    /* ================================================================== Cycle de validation */

    public function publish(int $id): void
    {
        $this->proof($id);
        try {
            ProofService::publish($id, Request::string('note'), Request::string('reason'));
            $msg = t('cp.published');
            if (Request::post('send_now')) {
                $r = ProofService::send($id);
                $msg .= ' ' . t('cp.sent_summary', ['wa' => $r['channels']['whatsapp'] ?? '-', 'mail' => $r['channels']['email'] ?? '-']);
            }
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done($msg, 'proofs/' . $id);
    }

    public function send(int $id): void
    {
        $this->proof($id);
        try {
            $r = ProofService::send($id, Request::post('notify') !== '0');
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.sent') . ($r['channels'] ? ' ' . t('cp.sent_summary', ['wa' => $r['channels']['whatsapp'] ?? '-', 'mail' => $r['channels']['email'] ?? '-']) : ''),
            'proofs/' . $id, ['url' => $r['url']]);
    }

    public function link(int $id): void
    {
        $p = $this->proof($id);
        if ($p['status'] === 'cancelled') {
            $this->error(t('cp.err.cancelled'), 'proofs/' . $id);
        }
        $days = max(1, min(180, Request::int('days') ?: (int) Settings::get('proof_link_days', 14)));
        $url = ProofPortal::createLink($id, $days);
        // Épreuve expirée : un nouveau lien la remet en attente du client
        if ($p['status'] === 'expired' && $p['current_version_id']) {
            $this->db->update('client_proofs', ['status' => 'sent', 'closed_at' => null], 'id = :id', ['id' => $id]);
            ProofNotifier::schedule($id, (int) $p['current_version_id']);
            ProofAudit::log($id, 'reopened', 'Épreuve rouverte avec un nouveau lien', (int) $p['current_version_id']);
        }
        $this->done(t('cp.link_created'), 'proofs/' . $id, ['url' => $url]);
    }

    public function revoke(int $id): void
    {
        $this->proof($id);
        ProofPortal::revokeAll($id);
        $this->done(t('cp.link_revoked'), 'proofs/' . $id);
    }

    public function remind(int $id): void
    {
        $p = $this->proof($id);
        if (!in_array($p['status'], ProofService::WAITING, true)) {
            $this->error(t('cp.err.not_waiting'), 'proofs/' . $id);
        }
        $r = ProofNotifier::customer($id, 'reminder', (int) $p['current_version_id'], 'manual', true);
        $this->done(t('cp.sent_summary', ['wa' => $r['whatsapp'] ?? '-', 'mail' => $r['email'] ?? '-']), 'proofs/' . $id);
    }

    public function comment(int $id): void
    {
        $p = $this->proof($id);
        $versionId = Request::int('version_id') ?: (int) $p['current_version_id'];
        $ann = null;
        if (Request::int('file_id')) {
            $ann = ['file_id' => Request::int('file_id'), 'page' => Request::int('page') ?: 1, 'kind' => Request::string('kind'), 'x' => Request::post('x'), 'y' => Request::post('y'),
                'w' => Request::post('w'), 'h' => Request::post('h'), 'color' => Request::string('color')];
        }
        try {
            if (!$versionId) {
                throw new \DomainException(t('cp.err.publish_first'));
            }
            $u = Auth::user();
            $cid = ProofService::addComment($id, $versionId, Request::string('body'), 'staff', (string) ($u['full_name'] ?? ''), Request::int('parent_id') ?: null, $ann,
                Request::post('internal') ? true : false);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.comment_added'), 'proofs/' . $id, ['id' => $cid]);
    }

    public function resolve(int $id, int $commentId): void
    {
        $this->proof($id);
        try {
            ProofService::resolveComment($id, $commentId, Request::post('open') ? false : true);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.saved'), 'proofs/' . $id);
    }

    /** Accord / refus recueilli par l'équipe (téléphone, en boutique) : enregistré comme tel. */
    public function recordDecision(int $id): void
    {
        $p = $this->proof($id);
        try {
            ProofService::decide($id, (int) $p['current_version_id'], Request::string('decision'), [
                'name' => Request::string('name'), 'contact' => Request::string('contact'), 'comment' => Request::string('comment'),
                'confirm' => Request::post('confirm') ? true : false, 'lang' => $p['lang'], 'method' => 'staff_recorded',
                'ip' => null, 'user_agent' => null,
            ]);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.decision_recorded'), 'proofs/' . $id);
    }

    public function revision(int $id): void
    {
        $this->proof($id);
        try {
            ProofService::startRevision($id);
            ProofService::ensureDraft($id);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.revision_started'), 'proofs/' . $id);
    }

    public function override(int $id): void
    {
        $this->proof($id);
        try {
            ProofService::override($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.override_done'), 'proofs/' . $id);
    }

    public function overrideRevoke(int $id): void
    {
        $this->proof($id);
        ProofService::revokeOverride($id);
        $this->done(t('cp.override_revoked'), 'proofs/' . $id);
    }

    public function cancel(int $id): void
    {
        $this->proof($id);
        try {
            ProofService::cancel($id, Request::string('reason'));
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 'proofs/' . $id);
        }
        $this->done(t('cp.cancelled'), 'proofs/' . $id);
    }

    public function certificate(int $id, int $approvalId): void
    {
        $this->proof($id);
        try {
            $a = ProofService::approval($approvalId);
            if ((int) $a['proof_id'] !== $id) {
                throw new \DomainException(t('cp.err.not_found'));
            }
            $pdf = ProofCertificate::pdf($approvalId);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'proofs/' . $id);
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . (Request::int('dl') ? 'attachment' : 'inline') . '; filename="certificat-' . preg_replace('/[^A-Za-z0-9-]/', '-', (string) $a['certificate_no']) . '.pdf"');
        header('Cache-Control: private, no-store');
        echo $pdf;
        exit;
    }

    /* ================================================================== Réglages */

    public function settings(): void
    {
        $keys = ['proof_link_days' => 14, 'proof_reminder_hours' => '24,48', 'proof_escalate_hours' => 72, 'proof_deadline_warn_hours' => 24, 'proof_expire_on_deadline' => true,
            'proof_block_production' => true, 'proof_require_for_production' => false, 'proof_otp_default' => false, 'proof_download_default' => false, 'proof_max_mb' => 100,
            'proof_store_ip' => true, 'proof_statement_fr' => ProofService::statement('fr'), 'proof_statement_ar' => (string) Settings::get('proof_statement_ar', '')];
        $values = [];
        foreach ($keys as $k => $def) {
            $values[$k] = Settings::get($k, $def);
        }
        $this->view('proofs/settings', ['title' => t('cp.menu.settings'), 'breadcrumbs' => $this->crumbs(t('cp.menu.settings')), 'values' => $values,
            'storage' => ProofFiles::storageSize(), 'automations' => $this->db->fetchAll("SELECT code, name, is_enabled, template_name FROM wa_automations WHERE code LIKE 'proof\\_%' ORDER BY id")]);
    }

    public function settingsSave(): void
    {
        $hours = array_filter(array_map(static fn($h) => (int) trim($h), explode(',', Request::string('proof_reminder_hours'))), static fn($h) => $h >= 1 && $h <= 720);
        $fr = trim(Request::string('proof_statement_fr'));
        if (mb_strlen($fr) < 30) {
            $this->fail(t('cp.err.statement_short'), 'proofs/settings');
        }
        Settings::set('proof_link_days', (string) max(1, min(180, Request::int('proof_link_days', 14))), 'proofs', 'int');
        Settings::set('proof_reminder_hours', implode(',', array_unique($hours)), 'proofs', 'string');
        Settings::set('proof_escalate_hours', (string) max(0, min(720, Request::int('proof_escalate_hours', 72))), 'proofs', 'int');
        Settings::set('proof_deadline_warn_hours', (string) max(0, min(240, Request::int('proof_deadline_warn_hours', 24))), 'proofs', 'int');
        Settings::set('proof_max_mb', (string) max(1, min(500, Request::int('proof_max_mb', 100))), 'proofs', 'int');
        foreach (['proof_expire_on_deadline', 'proof_block_production', 'proof_require_for_production', 'proof_otp_default', 'proof_download_default', 'proof_store_ip'] as $k) {
            Settings::set($k, Request::post($k) ? '1' : '0', 'proofs', 'bool');
        }
        Settings::set('proof_statement_fr', mb_substr($fr, 0, 2000), 'proofs', 'string');
        Settings::set('proof_statement_ar', mb_substr(trim(Request::string('proof_statement_ar')), 0, 2000), 'proofs', 'string');
        AuditLog::log('update', 'proofs', null, null, 'Réglages des BAT modifiés');
        Session::flash('success', t('cp.saved'));
        $this->redirect('proofs/settings');
    }
}
