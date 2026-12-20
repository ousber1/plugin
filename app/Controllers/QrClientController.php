<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\Portal\Portal;
use App\Services\Portal\PortalAuth;
use App\Services\Qr\QrCodes;
use App\Services\Qr\QrRender;
use App\Services\Qr\QrScans;

/**
 * Espace client B2B (client/qr…) : les QR codes du client connecté, leurs statistiques (QR dynamiques)
 * et le téléchargement des fichiers vérifiés. Lecture seule, toujours filtrée sur le client du compte.
 */
final class QrClientController extends Controller
{
    private array $pc;

    public function __construct()
    {
        parent::__construct();
        if (!Portal::enabled() || !Portal::tablesExist()) {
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
        $q = QrCodes::get($id);
        if (!$q || (int) $q['customer_id'] !== (int) $this->pc['customer_id'] || $q['status'] === 'archived') {
            Portal::log('forbidden', 'qr ' . Request::route(), (int) $this->pc['id']);
            http_response_code(404);
            $this->view('portal/client/missing', ['pc' => $this->pc, 'title' => t('op.not_found')], 'portal_client');
            exit;
        }
        return $q;
    }

    public function index(): void
    {
        $cid = (int) $this->pc['customer_id'];
        $from = date('Y-m-d', strtotime('-29 days'));
        $to = date('Y-m-d');
        $this->view('qr/client_index', ['pc' => $this->pc, 'title' => t('qr.c.title'),
            'rows' => QrCodes::list(['customer_id' => $cid], 200), 'stats' => QrScans::stats(['customer_id' => $cid], $from, $to)], 'portal_client');
    }

    public function show(int $id): void
    {
        $q = $this->own($id);
        $svg = null;
        try {
            [$g, $logo] = QrCodes::geometry($q);
            $svg = QrRender::svg($g, $logo, $q['design']['size_mm'] / $g['n'], false);
        } catch (\Throwable) {
        }
        $this->view('qr/client_show', ['pc' => $this->pc, 'title' => $q['name'], 'q' => $q, 'svg' => $svg,
            'stats' => $q['mode'] === 'dynamic' ? QrScans::stats(['qr_id' => $id], date('Y-m-d', strtotime('-89 days')), date('Y-m-d')) : null], 'portal_client');
    }

    public function export(int $id): void
    {
        $q = $this->own($id);
        if (!$q['ready']) {
            Session::flash('error', t('qr.err.not_ready'));
            $this->redirect('client/qr/' . $id);
        }
        $fmt = in_array(Request::string('f'), ['svg', 'png', 'pdf'], true) ? Request::string('f') : 'png';
        $f = QrCodes::export($q, $fmt, []);
        Portal::log('qr_download', $q['number'] . ' ' . $fmt, (int) $this->pc['id']);
        QrController::fileOut($f['content'], $f['mime'], $f['name']);
    }
}
