<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Session;
use App\Services\Proof\ProofCertificate;
use App\Services\Proof\ProofFiles;
use App\Services\Proof\ProofPortal;
use App\Services\Proof\ProofService;

/**
 * Portail client de validation (sans compte) : aperçu de la maquette (PDF, images, zoom, plein écran),
 * annotations et commentaires, comparaison des versions, accord / demande de modifications / refus.
 * Le lien ne donne accès qu'à SON épreuve ; aucun identifiant séquentiel ni chemin de fichier n'est exposé.
 */
final class ProofPublicController extends Controller
{
    private function headers(): void
    {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: SAMEORIGIN');
    }

    /** Jeton valide ou page d'erreur (lien inconnu, expiré, trop de tentatives). */
    private function access(string $slug, bool $allowExpired = false): array
    {
        $this->headers();
        if (!ProofPortal::allowed('bad_token', ProofPortal::BAD_TOKEN_LIMIT)) {
            $this->page(429, 'limited');
        }
        $r = ProofPortal::resolve($slug);
        if ($r['state'] === 'invalid') {
            $this->page(404, 'invalid');
        }
        $this->useLang($r['token'], $r['proof']);
        if ($r['state'] === 'expired' && !$allowExpired) {
            $this->page(410, 'expired', $r['proof']);
        }
        return $r;
    }

    private function useLang(array $token, array $proof): void
    {
        $l = Session::get('cp_lang_' . $token['id']);
        Lang::use(in_array($l, ['fr', 'ar'], true) ? $l : $proof['lang']);
    }

    private function page(int $code, string $state, ?array $proof = null): never
    {
        if (Request::isAjax()) {
            $this->json(['success' => false, 'message' => t('cp.portal.' . $state . '_title')], $code);
        }
        http_response_code($code);
        $this->view('proofs/public_state', ['title' => t('cp.portal.' . $state . '_title'), 'state' => $state, 'proof' => $proof], 'proof_portal');
        exit;
    }

    private function toPortal(string $slug): never
    {
        $this->redirect('bat/' . $slug);
    }

    public function show(string $slug): void
    {
        $r = $this->access($slug);
        $p = $r['proof'];
        $t = $r['token'];
        $db = Database::instance();
        $versions = $db->fetchAll("SELECT id, version_no, label, note, status, checksum, sent_at, locked_at FROM client_proof_versions
            WHERE proof_id = ? AND status <> 'draft' ORDER BY version_no", [$p['id']]);
        $current = null;
        foreach ($versions as $v) {
            if ((int) $v['id'] === (int) $p['current_version_id']) {
                $current = $v;
            }
        }
        if ($current && in_array($p['status'], ProofService::WAITING, true) && !Session::get('cp_viewed_' . $current['id'])) {
            ProofService::markViewed((int) $p['id'], (int) $current['id']);
            Session::set('cp_viewed_' . $current['id'], 1);
            $p = ProofService::get((int) $p['id']);
        }
        $vs = [];
        foreach ($versions as $v) {
            $files = [];
            foreach (ProofService::files((int) $v['id']) as $f) {
                $files[] = ['id' => (int) $f['id'], 'key' => $f['public_key'], 'name' => $f['original_name'], 'type' => $f['file_type'], 'pages' => (int) ($f['page_count'] ?: 1),
                    'url' => url('bat/' . $slug . '/file', ['k' => $f['public_key']]), 'thumb' => false, 'w' => $f['width_px'], 'h' => $f['height_px']];
            }
            $vs[] = ['id' => (int) $v['id'], 'no' => (int) $v['version_no'], 'label' => $v['label'], 'status' => $v['status'], 'files' => $files];
        }
        $anns = [];
        foreach ($db->fetchAll('SELECT a.*, c.id AS comment_id, c.body FROM client_proof_annotations a JOIN client_proof_comments c ON c.annotation_id = a.id AND c.parent_id IS NULL AND c.is_internal = 0
                WHERE a.proof_id = ? ORDER BY a.id', [$p['id']]) as $a) {
            $anns[] = ['id' => (int) $a['id'], 'version' => (int) $a['version_id'], 'file' => (int) $a['file_id'], 'page' => (int) $a['page_no'], 'kind' => $a['kind'],
                'x' => (float) $a['x'], 'y' => (float) $a['y'], 'w' => $a['w'] !== null ? (float) $a['w'] : null, 'h' => $a['h'] !== null ? (float) $a['h'] : null,
                'color' => $a['color'], 'status' => $a['status'], 'comment' => (int) $a['comment_id'], 'body' => (string) $a['body'], 'author' => (string) ($a['author_name'] ?? '')];
        }
        $open = in_array($p['status'], ProofService::WAITING, true);
        $otpOk = !$p['require_otp'] || Session::get('cp_otp_' . $t['id']);
        $approval = $p['status'] === 'approved' ? $db->fetch("SELECT id, certificate_no, reviewer_name, created_at FROM client_proof_approvals WHERE proof_id = ? AND version_id = ? AND decision = 'approved' ORDER BY id DESC LIMIT 1",
            [$p['id'], $p['approved_version_id']]) : null;
        $lastDecision = $db->fetch('SELECT decision, reviewer_name, created_at, comment FROM client_proof_approvals WHERE proof_id = ? ORDER BY id DESC LIMIT 1', [$p['id']]);
        $this->view('proofs/public', [
            'title' => t('cp.portal.title') . ' — ' . $p['title'], 'pr' => $p, 'slug' => $slug, 'current' => $current, 'versions' => $versions, 'open' => $open,
            'otpOk' => (bool) $otpOk, 'otpChannels' => $p['require_otp'] && !$otpOk ? ProofPortal::otpChannels($p) : [],
            'comments' => ProofService::comments((int) $p['id'], null, false), 'statement' => ProofService::statement(Lang::locale()),
            'approval' => $approval, 'lastDecision' => $lastDecision, 'name' => (string) Session::get('cp_name', ''),
            'viewer' => ['mode' => 'customer', 'versions' => $vs, 'version' => $current ? (int) $current['id'] : 0, 'annotations' => $anns, 'canAnnotate' => $open,
                'commentUrl' => url('bat/' . $slug . '/comment'), 'csrf' => csrf_token(), 'dir' => Lang::dir(), 'download' => (bool) $p['allow_download']]
                + ProofController::CDN + ['i18n' => Lang::prefixed('cp.js.')],
        ], 'proof_portal');
    }

    /** Fichier d'une version publiée de CETTE épreuve (aperçu ; téléchargement si autorisé). */
    public function file(string $slug): void
    {
        $r = $this->access($slug);
        $f = ProofService::fileByKey((int) $r['proof']['id'], Request::string('k'));
        $v = $f ? Database::instance()->fetch('SELECT status FROM client_proof_versions WHERE id = ?', [$f['version_id']]) : null;
        if (!$f || !$v || $v['status'] === 'draft') {
            http_response_code(404);
            exit;
        }
        try {
            $path = ProofFiles::path((string) $f['stored_path']);
        } catch (\DomainException) {
            http_response_code(404);
            exit;
        }
        if (!is_file($path)) {
            http_response_code(404);
            exit;
        }
        ProofFiles::send($path, (string) $f['mime'], (string) $f['original_name'], Request::int('dl') === 1 && (int) $r['proof']['allow_download'] === 1);
    }

    public function lang(string $slug): void
    {
        $r = $this->access($slug, true);
        $l = Request::string('lang');
        Session::set('cp_lang_' . $r['token']['id'], in_array($l, ['fr', 'ar'], true) ? $l : 'fr');
        $this->toPortal($slug);
    }

    private function limitActions(array $token, string $slug): void
    {
        if (!ProofPortal::allowed('action', ProofPortal::ACTION_LIMIT)) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => t('cp.portal.limited_title')], 429);
            }
            Session::flash('danger', t('cp.portal.limited_title'));
            $this->toPortal($slug);
        }
        ProofPortal::attempt('action', (int) $token['id']);
    }

    private function reviewerName(): string
    {
        $name = mb_substr(trim(Request::string('name')), 0, 120);
        if ($name !== '') {
            Session::set('cp_name', $name);
        }
        return $name !== '' ? $name : (string) Session::get('cp_name', '');
    }

    /** Commentaire, réponse ou annotation du client (AJAX ou formulaire). */
    public function comment(string $slug): void
    {
        $r = $this->access($slug);
        $this->limitActions($r['token'], $slug);
        $p = $r['proof'];
        $name = $this->reviewerName();
        $ann = null;
        try {
            if (mb_strlen($name) < 2) {
                throw new \DomainException(t('cp.err.name_required'));
            }
            $versionId = (int) $p['current_version_id'];
            if (Request::string('file')) {
                $f = ProofService::fileByKey((int) $p['id'], Request::string('file'));
                if (!$f || (int) $f['version_id'] !== $versionId) {
                    throw new \DomainException(t('cp.err.outdated_version'));
                }
                $ann = ['file_id' => (int) $f['id'], 'page' => Request::int('page') ?: 1, 'kind' => Request::string('kind'), 'x' => Request::post('x'), 'y' => Request::post('y'),
                    'w' => Request::post('w'), 'h' => Request::post('h'), 'color' => Request::string('color')];
            } elseif (Request::int('file_id')) {
                // La visionneuse envoie l'identifiant interne : on le vérifie contre la version en cours
                $f = Database::instance()->fetch('SELECT id FROM client_proof_files WHERE id = ? AND version_id = ?', [Request::int('file_id'), $versionId]);
                if (!$f) {
                    throw new \DomainException(t('cp.err.outdated_version'));
                }
                $ann = ['file_id' => (int) $f['id'], 'page' => Request::int('page') ?: 1, 'kind' => Request::string('kind'), 'x' => Request::post('x'), 'y' => Request::post('y'),
                    'w' => Request::post('w'), 'h' => Request::post('h'), 'color' => Request::string('color')];
            }
            if (Request::int('version_id') && Request::int('version_id') !== $versionId) {
                throw new \DomainException(t('cp.err.outdated_version'));
            }
            $id = ProofService::addComment((int) $p['id'], $versionId, Request::string('body'), 'customer', $name, Request::int('parent_id') ?: null, $ann);
        } catch (\DomainException $e) {
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            Session::flash('danger', $e->getMessage());
            $this->toPortal($slug);
        }
        if (Request::isAjax()) {
            $this->json(['success' => true, 'id' => $id, 'message' => t('cp.portal.comment_saved')]);
        }
        Session::flash('success', t('cp.portal.comment_saved'));
        $this->toPortal($slug);
    }

    public function decision(string $slug): void
    {
        $r = $this->access($slug);
        $this->limitActions($r['token'], $slug);
        $p = $r['proof'];
        $t = $r['token'];
        $decision = Request::string('decision');
        try {
            if ($p['require_otp'] && !Session::get('cp_otp_' . $t['id'])) {
                throw new \DomainException(t('cp.err.otp_required'));
            }
            $hasAnn = (int) Database::instance()->fetchColumn("SELECT COUNT(*) FROM client_proof_comments WHERE version_id = ? AND author_type = 'customer'", [(int) $p['current_version_id']]) > 0;
            ProofService::decide((int) $p['id'], Request::int('version_id'), $decision, [
                'name' => $this->reviewerName(), 'contact' => Request::string('contact'), 'comment' => Request::string('comment'),
                'confirm' => Request::post('confirm') === '1', 'lang' => Lang::locale(), 'statement_shown' => Request::string('statement'),
                'method' => $p['require_otp'] ? 'portal_otp' : 'portal', 'token_id' => (int) $t['id'], 'ip' => Request::ip(), 'user_agent' => Request::userAgent(),
                'has_annotations' => $hasAnn,
            ]);
        } catch (\DomainException $e) {
            Session::flash('danger', $e->getMessage());
            $this->toPortal($slug);
        }
        Session::flash('success', t('cp.portal.thanks.' . (in_array($decision, ['approved', 'rejected'], true) ? $decision : 'changes_requested')));
        $this->toPortal($slug);
    }

    public function otpSend(string $slug): void
    {
        $r = $this->access($slug);
        try {
            $to = ProofPortal::sendOtp($r['token'], $r['proof'], Request::string('channel'));
        } catch (\DomainException $e) {
            Session::flash('danger', $e->getMessage());
            $this->toPortal($slug);
        }
        Session::flash('success', t('cp.portal.otp_sent', ['to' => $to]));
        Session::set('cp_otp_sent_' . $r['token']['id'], 1);
        $this->toPortal($slug);
    }

    public function otpVerify(string $slug): void
    {
        $r = $this->access($slug);
        if (!ProofPortal::allowed('otp_fail', 10, 30)) {
            Session::flash('danger', t('cp.err.otp_locked'));
            $this->toPortal($slug);
        }
        try {
            $ok = ProofPortal::verifyOtp($r['token'], Request::string('code'));
        } catch (\DomainException $e) {
            Session::flash('danger', $e->getMessage());
            $this->toPortal($slug);
        }
        if (!$ok) {
            Session::flash('danger', t('cp.err.otp_wrong'));
            $this->toPortal($slug);
        }
        Session::set('cp_otp_' . $r['token']['id'], 1);
        Session::flash('success', t('cp.portal.otp_ok'));
        $this->toPortal($slug);
    }

    public function certificate(string $slug): void
    {
        $r = $this->access($slug, true);
        $p = $r['proof'];
        $a = $p['status'] === 'approved' ? Database::instance()->fetch("SELECT id, certificate_no FROM client_proof_approvals WHERE proof_id = ? AND version_id = ? AND decision = 'approved' ORDER BY id DESC LIMIT 1",
            [$p['id'], $p['approved_version_id']]) : null;
        if (!$a) {
            http_response_code(404);
            exit;
        }
        $pdf = ProofCertificate::pdf((int) $a['id']);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="certificat-' . preg_replace('/[^A-Za-z0-9-]/', '-', (string) $a['certificate_no']) . '.pdf"');
        echo $pdf;
        exit;
    }
}
