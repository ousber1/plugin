<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;
use App\Services\Stationery\StationeryCatalog;
use App\Services\Stationery\StationeryLayout;
use App\Services\Stationery\StationeryPortal;
use App\Services\Stationery\StationeryProfiles;
use App\Services\Stationery\StationerySvg;
use App\Services\Stationery\StationeryTemplates;

/**
 * Portail B2B papeterie (espace client existant, client/papeterie…) : modèles autorisés, aperçu avec les
 * coordonnées du client, demande de commande, création sur mesure, recommande en un clic, suivi et BAT.
 * Toutes les lectures sont filtrées sur le client du compte connecté.
 */
final class StationeryClientController extends Controller
{
    private array $pc;

    public function __construct()
    {
        parent::__construct();
        if (!Portal::enabled() || !Portal::tablesExist() || !StationeryPortal::enabled()) {
            http_response_code(503);
            exit('Espace papeterie temporairement indisponible.');
        }
        Portal::applyLocale();
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        $pc = PortalAuth::current();
        if (!$pc) {
            Session::set('_portal_intended', Request::route());
            if (Request::isAjax()) {
                $this->json(['success' => false, 'message' => t('op.err.login_required')], 401);
            }
            $this->redirect('client/login');
        }
        $this->pc = $pc;
    }

    private function cid(): int
    {
        return (int) $this->pc['customer_id'];
    }

    private function page(string $view, array $data, string $title): void
    {
        $this->view('portal/client/' . $view, $data + ['pc' => $this->pc, 'title' => $title], 'portal_client');
    }

    private function notFound(): never
    {
        Portal::log('forbidden', 'papeterie ' . Request::route(), (int) $this->pc['id']);
        http_response_code(404);
        $this->page('missing', [], t('op.not_found'));
        exit;
    }

    public function index(): void
    {
        $cid = $this->cid();
        $this->page('stationery', [
            'templates' => StationeryPortal::templates($cid), 'designs' => StationeryPortal::designs($cid), 'requests' => StationeryPortal::requests($cid),
            'perm' => StationeryPortal::permissions($cid), 'types' => array_values(array_filter(StationeryCatalog::types(), static fn($t) => !(int) $t['is_medical'] || self::medicalOk($t, $cid))),
            'profiles' => StationeryProfiles::forCustomer($cid), 'tab' => Request::string('tab') ?: 'templates',
        ], t('st.c.title'));
    }

    private static function medicalOk(array $type, int $cid): bool
    {
        foreach (StationeryProfiles::forCustomer($cid) as $p) {
            if (StationeryProfiles::medicalVerified($p)) {
                return true;
            }
        }
        return false;
    }

    public function template(int $id): void
    {
        try {
            $t = StationeryPortal::template($this->cid(), $id);
        } catch (\DomainException) {
            $this->notFound();
        }
        $this->page('stationery_template', ['t' => $t, 'type' => StationeryCatalog::type((int) $t['document_type_id']), 'perm' => StationeryPortal::permissions($this->cid()),
            'profiles' => StationeryProfiles::forCustomer($this->cid())], $t['name']);
    }

    /** Aperçu SVG du modèle avec le profil du client (filigrane « aperçu »). */
    public function preview(int $id): void
    {
        try {
            $t = StationeryPortal::template($this->cid(), $id);
        } catch (\DomainException) {
            $this->notFound();
        }
        $profiles = StationeryProfiles::forCustomer($this->cid());
        $profile = null;
        foreach ($profiles as $p) {
            if ((int) $p['id'] === Request::int('profile')) {
                $profile = $p;
            }
        }
        // Sans profil de marque : coordonnées de la fiche client POS
        $profile ??= $profiles[0] ?? StationeryProfiles::fromCustomer($this->cid());
        $customer = $this->db->fetch('SELECT * FROM customers WHERE id = ?', [$this->cid()]);
        $values = StationeryProfiles::values($profile, $customer) + ['date' => date('d/m/Y'), 'document_number' => 'N° 000001', 'copy_label' => '', 'copy_label_ar' => ''];
        foreach ($t['layout']['fields'] as $k => $f) {
            $values[$k] = mb_substr((string) (Request::string('f_' . $k) !== '' ? Request::string('f_' . $k) : $f['default']), 0, 500);
        }
        $values['qr_code'] = StationeryLayout::resolve((string) $t['layout']['qr_content'], $values);
        $values['barcode'] = StationeryLayout::resolve((string) $t['layout']['barcode_content'], $values);
        $side = max(0, min(1, Request::int('side')));
        $svg = StationerySvg::render($t['layout'], $side, $values, StationeryProfiles::company($profile), false);
        // Filigrane : l'aperçu n'est pas un fichier d'impression
        $svg = str_replace('</svg>', '<text x="50%" y="50%" text-anchor="middle" font-size="' . round(min($t['layout']['page']['w'], $t['layout']['page']['h']) / 7, 1)
            . '" fill="#d0021b" fill-opacity="0.12" transform="rotate(-30 ' . $t['layout']['page']['w'] / 2 . ' ' . $t['layout']['page']['h'] / 2 . ')" font-family="sans-serif" font-weight="bold">'
            . htmlspecialchars(t('st.c.watermark'), ENT_XML1) . '</text></svg>', $svg);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: default-src \'none\'; img-src data:; style-src \'unsafe-inline\'');
        header('Cache-Control: private, no-store');
        echo $svg;
        exit;
    }

    public function submit(): void
    {
        if (!Portal::allowed('st_request', 15, 60)) {
            $this->fail(t('st.c.rate_limited'), 'client/papeterie');
        }
        $logo = null;
        $f = $_FILES['logo'] ?? null;
        if (is_array($f) && (int) ($f['error'] ?? 4) === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
            $logo = ['tmp' => $f['tmp_name'], 'size' => (int) $f['size']];
        }
        $in = ['kind' => Request::string('kind'), 'template_id' => Request::int('template_id'), 'document_type_id' => Request::int('document_type_id'),
            'design_id' => Request::int('design_id'), 'quantity' => Request::int('quantity'), 'notes' => Request::string('notes'), 'profile_id' => Request::int('profile_id'),
            'fields' => is_array($_POST['fields'] ?? null) ? $_POST['fields'] : []];
        try {
            $r = StationeryPortal::submit($this->pc, $in, $logo);
        } catch (\DomainException $e) {
            Portal::log('st_request_refused', $e->getMessage(), (int) $this->pc['id']);
            $this->fail($e->getMessage(), $in['kind'] === 'template' && $in['template_id'] ? 'client/papeterie/t/' . $in['template_id'] : 'client/papeterie');
        }
        Portal::log('st_request', $r['number'], (int) $this->pc['id']);
        Session::flash('success', t('st.c.submitted', ['n' => $r['number']]));
        $this->redirect('client/papeterie', ['tab' => 'requests']);
    }

    public function cancel(int $id): void
    {
        try {
            StationeryPortal::cancel($id, $this->cid());
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/papeterie', ['tab' => 'requests']);
        }
        Session::flash('success', t('st.request_cancelled'));
        $this->redirect('client/papeterie', ['tab' => 'requests']);
    }

    public function proof(int $id): void
    {
        try {
            $url = StationeryPortal::proofLink($this->cid(), $id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'client/papeterie', ['tab' => 'designs']);
        }
        Portal::log('st_proof_open', 'création ' . $id, (int) $this->pc['id']);
        header('Location: ' . $url);
        exit;
    }
}
