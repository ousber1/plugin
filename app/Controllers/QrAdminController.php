<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\Qr\QrAssets;
use App\Services\Qr\QrBulk;
use App\Services\Qr\QrCampaigns;
use App\Services\Qr\QrCodes;
use App\Services\Qr\QrDesign;
use App\Services\Qr\QrLog;
use App\Services\Qr\QrPayload;
use App\Services\Qr\QrScans;
use App\Services\Qr\QrSettings;
use App\Services\Qr\QrTemplates;

/**
 * SMART QR CODE GENERATOR — campagnes, génération en lot, statistiques, bibliothèque de modèles et réglages.
 */
final class QrAdminController extends Controller
{
    private function ajaxFail(\Throwable $e): never
    {
        $this->json(QrController::errorPayload($e), 422);
    }

    private function formFail(\Throwable $e, string $route, array $query = []): never
    {
        $this->fail(QrController::errorPayload($e)['message'], $route, $query);
    }

    private function period(): array
    {
        $from = Request::string('from') ?: date('Y-m-d', strtotime('-29 days'));
        $to = Request::string('to') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) || $from > $to) {
            return [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')];
        }
        if ((strtotime($to) - strtotime($from)) > 731 * 86400) {
            $from = date('Y-m-d', strtotime($to . ' -731 days'));
        }
        return [$from, $to];
    }

    private function customers(): array
    {
        return $this->db->fetchAll("SELECT id, COALESCE(NULLIF(company_name, ''), full_name) AS name FROM customers WHERE deleted_at IS NULL AND is_walk_in = 0 ORDER BY name LIMIT 1000");
    }

    private function csv(string $name, array $headers, array $rows): never
    {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: private, no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers, ';');
        foreach ($rows as $r) {
            // Neutralise les formules (injection CSV dans un tableur)
            fputcsv($out, array_map(static fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v, array_values($r)), ';');
        }
        fclose($out);
        exit;
    }

    /* ================================================================== Campagnes */

    public function campaigns(): void
    {
        [$from, $to] = $this->period();
        $this->view('qr/campaigns', [
            'title' => t('qr.menu.campaigns'), 'breadcrumbs' => QrController::crumbs(t('qr.menu.campaigns')),
            'rows' => QrScans::campaignComparison($from, $to), 'all' => QrCampaigns::list(), 'customers' => $this->customers(), 'from' => $from, 'to' => $to,
        ]);
    }

    public function campaign(int $id): void
    {
        $c = QrCampaigns::get($id);
        if (!$c) {
            $this->fail(t('qr.err.not_found'), 'qr/campaigns');
        }
        [$from, $to] = $this->period();
        $this->view('qr/campaign', [
            'title' => $c['number'], 'breadcrumbs' => QrController::crumbs($c['number'], [t('qr.menu.campaigns'), 'qr/campaigns']),
            'c' => $c, 'codes' => QrCodes::list(['campaign_id' => $id], 300), 'customers' => $this->customers(),
            'stats' => can('qr.analytics.view') ? QrScans::stats(['campaign_id' => $id], $from, $to) : null,
            'top' => can('qr.analytics.view') ? QrScans::top($from, $to, 10, $id) : [],
            'free' => QrCodes::list(['status' => ''], 300), 'from' => $from, 'to' => $to,
        ]);
    }

    public function campaignSave(int $id = 0): void
    {
        try {
            $cid = QrCampaigns::save($id ?: null, $_POST);
        } catch (\Throwable $e) {
            $this->formFail($e, $id ? 'qr/campaigns/' . $id : 'qr/campaigns');
        }
        Session::flash('success', t('qr.campaign_saved'));
        $this->redirect('qr/campaigns/' . $cid);
    }

    public function campaignAttach(int $id): void
    {
        try {
            $n = QrCampaigns::attach($id, array_map('intval', (array) ($_POST['qr_ids'] ?? [])));
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/campaigns/' . $id);
        }
        Session::flash('success', t('qr.campaign_attached', ['n' => $n]));
        $this->redirect('qr/campaigns/' . $id);
    }

    public function campaignApply(int $id): void
    {
        try {
            $n = QrCampaigns::applyDestination($id);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/campaigns/' . $id);
        }
        Session::flash('success', t('qr.campaign_applied', ['n' => $n]));
        $this->redirect('qr/campaigns/' . $id);
    }

    public function campaignReport(int $id): void
    {
        $c = QrCampaigns::get($id);
        if (!$c) {
            $this->fail(t('qr.err.not_found'), 'qr/campaigns');
        }
        [$from, $to] = $this->period();
        $rows = QrCampaigns::reportRows($id, $from, $to);
        $this->csv('campagne-' . $c['number'] . '-' . $from . '-' . $to . '.csv', $rows ? array_keys($rows[0]) : ['—'], $rows);
    }

    /* ================================================================== Génération en lot */

    public function bulkIndex(): void
    {
        $this->view('qr/bulk_index', ['title' => t('qr.menu.bulk'), 'breadcrumbs' => QrController::crumbs(t('qr.menu.bulk')),
            'rows' => QrBulk::list(), 'customers' => $this->customers(), 'campaigns' => QrCampaigns::list(), 'types' => QrPayload::TYPES,
            'max' => (int) QrSettings::num('max_bulk_rows')]);
    }

    public function bulkStore(): void
    {
        try {
            $id = QrBulk::create($_POST, $_FILES['file'] ?? null);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/bulk');
        }
        Session::flash('success', t('qr.bulk_imported'));
        $this->redirect('qr/bulk/' . $id);
    }

    public function bulkShow(int $id): void
    {
        $b = QrBulk::get($id);
        if (!$b) {
            $this->fail(t('qr.err.not_found'), 'qr/bulk');
        }
        $status = Request::string('status');
        $counts = [];
        foreach ($this->db->fetchAll('SELECT status, COUNT(*) AS n FROM qr_code_bulk_records WHERE batch_id = ? GROUP BY status', [$id]) as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $this->view('qr/bulk_show', ['title' => $b['number'], 'breadcrumbs' => QrController::crumbs($b['number'], [t('qr.menu.bulk'), 'qr/bulk']),
            'b' => $b, 'records' => QrBulk::records($id, $status, 200), 'status' => $status, 'counts' => $counts,
            'fields' => QrPayload::TYPES[$b['qr_type']]['fields'], 'logos' => QrAssets::logos($b['customer_id'] ? (int) $b['customer_id'] : null)]);
    }

    public function bulkMapping(int $id): void
    {
        try {
            QrBulk::saveMapping($id, (array) ($_POST['mapping'] ?? []), Request::string('name_column') ?: null,
                is_array($_POST['design'] ?? null) ? $_POST['design'] : [], Request::int('logo_asset_id') ?: null);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/bulk/' . $id);
        }
        Session::flash('success', t('qr.bulk_validated'));
        $this->redirect('qr/bulk/' . $id);
    }

    /** Génération par tranches (AJAX) : chaque appel crée et vérifie au plus 20 QR. */
    public function bulkGenerate(int $id): void
    {
        @set_time_limit(120);
        try {
            $r = QrBulk::generate($id, max(1, min(50, Request::int('limit', 20))));
        } catch (\Throwable $e) {
            $this->ajaxFail($e);
        }
        $this->json(['success' => true] + $r);
    }

    public function bulkZip(int $id): void
    {
        $b = QrBulk::get($id);
        if (!$b) {
            $this->fail(t('qr.err.not_found'), 'qr/bulk');
        }
        $formats = array_values(array_intersect((array) ($_POST['formats'] ?? ['svg', 'png']), ['svg', 'png']));
        $sheet = Request::string('sheet') === '1' ? $_POST : null;
        try {
            @set_time_limit(300);
            $path = QrBulk::zip($id, $formats ?: ['svg'], max(72, min(1200, Request::int('dpi', 300))), $sheet);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/bulk/' . $id);
        }
        QrLog::log('bulk_zip', 'Export ZIP du lot ' . $b['number'], null, null, $id);
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $b['number'] . '.zip"');
        header('Cache-Control: private, no-store');
        readfile($path);
        @unlink($path);
        exit;
    }

    public function bulkReport(int $id): void
    {
        $b = QrBulk::get($id);
        if (!$b) {
            $this->fail(t('qr.err.not_found'), 'qr/bulk');
        }
        $this->csv('rapport-' . $b['number'] . '.csv', QrBulk::REPORT_HEADERS, QrBulk::reportRows($id));
    }

    /* ================================================================== Statistiques */

    public function analytics(): void
    {
        [$from, $to] = $this->period();
        $cid = Request::int('campaign_id');
        $k = $this->db->fetch("SELECT SUM(mode = 'dynamic') AS dynamic,
                SUM(mode = 'dynamic' AND is_active = 1 AND status <> 'archived' AND (expires_at IS NULL OR expires_at > NOW())) AS active,
                SUM(mode = 'dynamic' AND expires_at IS NOT NULL AND expires_at <= NOW()) AS expired,
                SUM(mode = 'dynamic' AND is_active = 0) AS inactive
            FROM qr_codes");
        $this->view('qr/analytics', [
            'title' => t('qr.menu.analytics'), 'breadcrumbs' => QrController::crumbs(t('qr.menu.analytics')),
            'stats' => QrScans::stats($cid ? ['campaign_id' => $cid] : [], $from, $to), 'top' => QrScans::top($from, $to, 15, $cid ?: null),
            'comparison' => QrScans::campaignComparison($from, $to), 'k' => $k, 'campaigns' => QrCampaigns::list(), 'campaignId' => $cid,
            'from' => $from, 'to' => $to, 'trusted' => QrSettings::get('trust_country_header') === '1',
        ]);
    }

    /* ================================================================== Modèles */

    public function templates(): void
    {
        QrTemplates::ensure();
        $rows = QrTemplates::list();
        $previews = [];
        foreach ($rows as $t) {
            try {
                $p = QrCodes::preview(['qr_type' => $t['qr_type'], 'mode' => 'static', 'data' => $t['data'] ?: self::sample($t['qr_type']), 'design' => $t['design']]);
                $previews[$t['id']] = $p['svg'];
            } catch (\Throwable) {
            }
        }
        $this->view('qr/templates', ['title' => t('qr.menu.templates'), 'breadcrumbs' => QrController::crumbs(t('qr.menu.templates')),
            'rows' => $rows, 'previews' => $previews]);
    }

    /** Contenu d'exemple pour l'aperçu d'un modèle sans données. */
    public static function sample(string $type): array
    {
        return match ($type) {
            'whatsapp' => ['phone' => '0612345678', 'message' => 'Bonjour'],
            'vcard' => ['first_name' => 'Nom', 'last_name' => 'Prénom', 'phone' => '+212612345678'],
            'wifi' => ['ssid' => 'HO-CREATIVE', 'auth' => 'WPA', 'password' => 'motdepasse'],
            'maps' => ['query' => 'Casablanca'],
            'social' => ['network' => 'instagram', 'handle' => 'hocreative'],
            'event' => ['title' => 'Événement', 'start' => date('Y-m-d') . 'T18:00'],
            'product' => ['name' => 'Produit', 'sku' => 'REF-001'],
            'text' => ['text' => 'HO CREATIVE'],
            default => ['url' => 'https://example.com'],
        };
    }

    public function templateDelete(int $id): void
    {
        try {
            QrTemplates::delete($id);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/templates');
        }
        Session::flash('success', t('qr.template_deleted'));
        $this->redirect('qr/templates');
    }

    /* ================================================================== Réglages */

    public function settings(): void
    {
        $this->view('qr/settings', ['title' => t('qr.menu.settings'), 'breadcrumbs' => QrController::crumbs(t('qr.menu.settings')),
            's' => QrSettings::all(), 'logos' => QrAssets::logos(), 'documents' => QrAssets::documents(), 'example' => QrSettings::redirectUrl('AbCd23EfGh'),
            'log' => $this->db->fetchAll('SELECT l.*, u.full_name AS user_name FROM qr_code_activity_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 40')]);
    }

    public function settingsSave(): void
    {
        try {
            QrSettings::save($_POST);
        } catch (\Throwable $e) {
            $this->formFail($e, 'qr/settings');
        }
        Session::flash('success', t('qr.settings_saved'));
        $this->redirect('qr/settings');
    }

    public function locale(): void
    {
        try {
            \App\Core\Lang::save((int) \App\Core\Auth::id(), Request::string('locale'));
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'qr');
        }
        $back = Request::string('back');
        $this->redirect(preg_match('#^qr(/[a-z0-9/_-]*)?$#', $back) ? $back : 'qr');
    }

    public static function designDefaults(): array
    {
        return QrDesign::normalize(['ecc' => QrSettings::get('default_ecc'), 'size_mm' => QrSettings::num('default_size_mm')]);
    }
}
