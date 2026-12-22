<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\Nfc\NfcAnalytics;
use App\Services\Nfc\NfcProfiles;
use App\Services\Nfc\NfcSetup;
use App\Services\Nfc\NfcValidationException;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;

/**
 * Espace client (client/nfc…) : le client connecté modifie SES profils hébergés (sans réécrire les puces),
 * consulte statistiques et commandes, télécharge son QR et peut demander une suspension.
 * Chaque accès est filtré sur le client du compte ; un profil d'un autre client renvoie 404.
 */
final class NfcClientController extends Controller
{
    private array $pc;

    public function __construct()
    {
        parent::__construct();
        if (!Portal::enabled() || !Portal::tablesExist() || !NfcSetup::tablesExist()) {
            http_response_code(503);
            exit('Espace client temporairement indisponible.');
        }
        Portal::applyLocale();
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        $pc = PortalAuth::current();
        if (!$pc) {
            Session::set('_portal_intended', Request::route());
            $this->redirect('client/login');
        }
        $this->pc = $pc;
    }

    private function own(int $id): array
    {
        $p = NfcProfiles::find($id);
        if (!$p || (int) $p['customer_id'] !== (int) $this->pc['customer_id'] || $p['status'] === 'revoked') {
            Portal::log('forbidden', 'nfc ' . Request::route(), (int) $this->pc['id']);
            http_response_code(404);
            $this->view('portal/client/missing', ['pc' => $this->pc, 'title' => t('op.not_found')], 'portal_client');
            exit;
        }
        return $p;
    }

    public function index(): void
    {
        $cid = (int) $this->pc['customer_id'];
        $this->view('nfc/client_index', ['pc' => $this->pc, 'title' => t('nfc.c.title'),
            'rows' => array_values(array_filter(NfcProfiles::list(['customer_id' => $cid], 200), static fn($p) => $p['status'] !== 'revoked')),
            'jobs' => $this->db->fetchAll("SELECT j.id, j.number, j.quantity, j.stage, j.route, j.created_at, pr.name AS product FROM nfc_card_production_jobs j
                JOIN nfc_card_products pr ON pr.id = j.card_product_id WHERE j.customer_id = ? ORDER BY j.id DESC LIMIT 50", [$cid]),
            'stats' => NfcAnalytics::stats(['customer_id' => $cid], date('Y-m-d', strtotime('-29 days')), date('Y-m-d'))], 'portal_client');
    }

    public function show(int $id): void
    {
        $p = $this->own($id);
        $this->view('nfc/client_show', ['pc' => $this->pc, 'title' => $p['full_name'], 'p' => $p,
            'stats' => NfcAnalytics::stats(['profile_id' => $id], date('Y-m-d', strtotime('-29 days')), date('Y-m-d')),
            'errors' => Session::get('_nfc_errors') ?? []], 'portal_client');
        Session::forget('_nfc_errors');
    }

    public function update(int $id): void
    {
        $p = $this->own($id);
        if (!Portal::allowed('nfc_profile_update', 30, 60)) {
            Session::flash('error', t('nfc.err.rate'));
            $this->redirect('client/nfc/' . $id);
        }
        try {
            NfcProfiles::update($id, NfcAdminController::profileInput(), 'portal', (int) $this->pc['id']);
            Portal::log('nfc_profile_update', $p['number'], (int) $this->pc['id']);
            Session::flash('success', t('nfc.flash.profile_saved'));
        } catch (NfcValidationException $e) {
            Session::set('_nfc_errors', $e->errors);
            Session::flash('error', t('nfc.err.validation'));
        } catch (\DomainException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->redirect('client/nfc/' . $id);
    }

    public function media(int $id): void
    {
        $this->own($id);
        try {
            NfcProfiles::uploadMedia($id, Request::string('kind'), $_FILES['file'] ?? []);
            Session::flash('success', t('nfc.flash.saved'));
        } catch (\DomainException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->redirect('client/nfc/' . $id);
    }

    public function suspend(int $id): void
    {
        $p = $this->own($id);
        try {
            NfcProfiles::requestSuspension($id, (int) $this->pc['id'], mb_substr(Request::string('reason'), 0, 250) ?: '—');
            Portal::log('nfc_suspend_request', $p['number'], (int) $this->pc['id']);
            Session::flash('success', t('nfc.c.suspend_sent'));
        } catch (\DomainException $e) {
            Session::flash('error', $e->getMessage());
        }
        $this->redirect('client/nfc/' . $id);
    }

    public function qr(int $id): void
    {
        $p = $this->own($id);
        try {
            $f = NfcProfiles::qrFile($p, Request::string('format', 'png'));
        } catch (\Throwable $e) {
            Session::flash('error', t('nfc.err.qr_unreadable'));
            $this->redirect('client/nfc/' . $id);
        }
        header('Content-Type: ' . $f['mime']);
        header('Content-Disposition: attachment; filename="qr-' . $p['number'] . '.' . $f['ext'] . '"');
        header('Cache-Control: private, no-store');
        echo $f['body'];
    }
}
