<?php
declare(strict_types=1);

namespace App\Services\Nfc;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Services\Proof\ProofService;
use App\Services\Qr\QrEngine;
use App\Services\Qr\QrVerify;
use App\Services\Stationery\StationeryDesigns;
use App\Services\Stationery\StationeryWorkflow;

/**
 * Conception des cartes NFC : une création du studio de papeterie (type « Carte de visite NFC », recto / verso)
 * par commande de cartes. Les champs 1 à 7 sont liés au profil hébergé ; le QR imprimé contient l'URL du profil,
 * la même que celle écrite dans la puce. Les zones antenne / puce sont propres au module NFC.
 * BAT : module « Validation client » existant (lien sécurisé, accord, certificat), rattaché à l'ordre de production.
 */
final class NfcDesigns
{
    public const ZONE_KINDS = ['antenna_zone', 'chip_zone', 'nfc_symbol', 'keep_out'];

    private static function db(): Database
    {
        return Database::instance();
    }

    public static function typeId(): int
    {
        return (int) (self::db()->fetchColumn("SELECT id FROM stationery_document_types WHERE code = 'nfc_business_card'")
            ?: throw new \DomainException(t('nfc.err.type_missing')));
    }

    public static function find(int $id): ?array
    {
        $d = self::db()->fetch('SELECT d.*, s.number AS st_number, s.status AS st_status, s.version AS st_version, s.proof_id, cp.number AS proof_number,
                cp.status AS proof_status, j.number AS job_number, j.profile_id, j.customer_id, j.card_product_id, j.stage AS job_stage
            FROM nfc_card_designs d JOIN stationery_designs s ON s.id = d.stationery_design_id JOIN nfc_card_production_jobs j ON j.id = d.card_job_id
            LEFT JOIN client_proofs cp ON cp.id = s.proof_id WHERE d.id = ?', [$id]);
        if (!$d) {
            return null;
        }
        $d['last_check'] = json_decode((string) ($d['last_check'] ?? 'null'), true);
        $d['zones'] = self::zones((int) $d['id']);
        return $d;
    }

    public static function get(int $id): array
    {
        return self::find($id) ?? throw new \DomainException(t('nfc.err.not_found'));
    }

    /** Création de la commande (synchronisée avec l'état du BAT). */
    public static function forJob(int $jobId): ?array
    {
        $id = (int) self::db()->fetchColumn('SELECT id FROM nfc_card_designs WHERE card_job_id = ?', [$jobId]);
        if (!$id) {
            return null;
        }
        self::sync($id);
        return self::find($id);
    }

    public static function zones(int $designId): array
    {
        return array_map(static fn($z) => ['side' => (int) $z['side'], 'kind' => $z['kind'], 'x' => (float) $z['x_mm'], 'y' => (float) $z['y_mm'],
            'w' => (float) $z['w_mm'], 'h' => (float) $z['h_mm'], 'note' => $z['note']],
            self::db()->fetchAll('SELECT * FROM nfc_card_design_elements WHERE design_id = ? ORDER BY side, id', [$designId]));
    }

    /** Valeurs des champs liés au profil (custom_field_1 … 7). */
    public static function profileValues(array $p): array
    {
        $first = static function (array $kinds) use ($p): string {
            foreach ($kinds as $k) {
                foreach ($p['contacts'] as $c) {
                    if ($c['kind'] === $k) {
                        return (string) $c['value'];
                    }
                }
            }
            return '';
        };
        $site = $first(['website']);
        return ['custom_field_1' => (string) $p['full_name'], 'custom_field_2' => (string) ($p['job_title'] ?? ''), 'custom_field_3' => (string) ($p['company'] ?? ''),
            'custom_field_4' => $first(['mobile', 'phone', 'whatsapp']), 'custom_field_5' => $first(['email']),
            'custom_field_6' => (string) preg_replace('#^https?://(www\.)?#i', '', rtrim($site, '/')), 'custom_field_7' => $p['url']];
    }

    /* ================================================================== Création */

    public static function templates(bool $all = false, ?string $route = null): array
    {
        $rows = self::db()->fetchAll('SELECT * FROM nfc_card_templates' . ($all ? '' : ' WHERE is_active = 1') . ' ORDER BY is_system DESC, name');
        $out = [];
        foreach ($rows as $t) {
            if ($route && $t['route'] !== 'any' && $t['route'] !== $route) {
                continue;
            }
            $t['layout'] = json_decode((string) $t['layout'], true) ?: [];
            $t['zones'] = json_decode((string) $t['zones'], true) ?: [];
            $out[] = $t;
        }
        return $out;
    }

    public static function template(int $id): array
    {
        $t = self::db()->fetch('SELECT * FROM nfc_card_templates WHERE id = ?', [$id]) ?? throw new \DomainException(t('nfc.err.not_found'));
        $t['layout'] = json_decode((string) $t['layout'], true) ?: [];
        $t['zones'] = json_decode((string) $t['zones'], true) ?: [];
        return $t;
    }

    /** Adapte une mise en page 85 × 55 au format du produit (proportions conservées pour le texte et le QR). */
    private static function scale(array $layout, array $zones, float $w, float $h): array
    {
        $W = (float) ($layout['page']['w'] ?? 85);
        $H = (float) ($layout['page']['h'] ?? 55);
        if (abs($W - $w) < 0.01 && abs($H - $h) < 0.01) {
            return [$layout, $zones];
        }
        $sx = $w / $W;
        $sy = $h / $H;
        $k = min($sx, $sy);
        foreach ($layout['pages'] as &$pg) {
            foreach ($pg['elements'] as &$e) {
                $e['x'] = round($e['x'] * $sx, 2);
                $e['y'] = round($e['y'] * $sy, 2);
                if (in_array($e['type'], ['qrcode', 'image'], true)) {
                    $e['w'] = $e['h'] = round(min($e['w'] * $sx, $e['h'] * $sy), 2);
                } else {
                    $e['w'] = round($e['w'] * $sx, 2);
                    $e['h'] = round($e['h'] * $sy, 2);
                }
                if (isset($e['props']['size'])) {
                    $e['props']['size'] = round((float) $e['props']['size'] * $k, 2);
                }
            }
            unset($e);
        }
        unset($pg);
        $layout['page']['w'] = $w;
        $layout['page']['h'] = $h;
        foreach ($zones as &$z) {
            $z['x'] = round($z['x'] * $sx, 2);
            $z['y'] = round($z['y'] * $sy, 2);
            $z['w'] = round($z['w'] * $k, 2);
            $z['h'] = round($z['h'] * $k, 2);
        }
        unset($z);
        return [$layout, $zones];
    }

    /** Création de la carte d'une commande à partir d'un modèle (une seule par commande). */
    public static function createForJob(int $jobId, int $templateId): int
    {
        $j = NfcJobs::get($jobId);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        if (self::db()->fetchColumn('SELECT id FROM nfc_card_designs WHERE card_job_id = ?', [$jobId])) {
            throw new \DomainException(t('nfc.err.design_exists'));
        }
        $tpl = self::template($templateId);
        $product = NfcCatalog::product((int) $j['card_product_id']);
        if ($tpl['route'] !== 'any' && $tpl['route'] !== $j['route']) {
            throw new \DomainException(t('nfc.err.template_route'));
        }
        $profile = NfcProfiles::get((int) $j['profile_id']);
        [$layout, $zones] = self::scale($tpl['layout'], $tpl['zones'], (float) $product['width_mm'], (float) $product['height_mm']);
        $layout['fields'] = NfcSetup::fields();
        foreach (self::profileValues($profile) as $k => $v) {
            $layout['fields'][$k]['default'] = $v;
        }
        $stId = StationeryDesigns::create(['customer_id' => (int) $j['customer_id'], 'document_type_id' => self::typeId(), 'quantity' => (int) $j['quantity'],
            'title' => 'Carte NFC ' . $profile['full_name'] . ' (' . $j['number'] . ')', 'deadline' => $j['deadline'], 'instructions' => 'Commande NFC ' . $j['number']]);
        StationeryDesigns::saveLayout($stId, $layout, null);
        $id = self::db()->transaction(static function (Database $db) use ($jobId, $stId, $tpl, $zones): int {
            $id = (int) $db->insert('nfc_card_designs', ['card_job_id' => $jobId, 'stationery_design_id' => $stId, 'template_id' => $tpl['id'], 'status' => 'draft']);
            self::writeZones($id, $zones);
            return $id;
        });
        if ($j['stage'] === 'new') {
            NfcJobs::advance($jobId, 'design', 'Création ' . $tpl['name']);
        }
        AuditLog::log('create', 'nfc', 'nfc_card_design', $id, 'Carte NFC ' . $j['number'] . ' : modèle ' . $tpl['code']);
        return $id;
    }

    private static function writeZones(int $id, array $zones): void
    {
        $db = self::db();
        $db->query('DELETE FROM nfc_card_design_elements WHERE design_id = ?', [$id]);
        foreach ($zones as $z) {
            $db->insert('nfc_card_design_elements', ['design_id' => $id, 'side' => (int) $z['side'], 'kind' => $z['kind'], 'x_mm' => $z['x'], 'y_mm' => $z['y'],
                'w_mm' => $z['w'], 'h_mm' => $z['h'], 'note' => isset($z['note']) && $z['note'] !== '' ? mb_substr((string) $z['note'], 0, 255) : null]);
        }
    }

    /** Zones antenne / puce modifiées depuis le studio (une carte approuvée repasse en conception). */
    public static function saveZones(int $id, array $zones): array
    {
        $d = self::get($id);
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        if (!in_array($st['status'], StationeryDesigns::EDITABLE, true)) {
            throw new \DomainException(t('st.err.locked'));
        }
        $W = (float) $st['layout']['page']['w'];
        $H = (float) $st['layout']['page']['h'];
        $sides = (int) $st['layout']['page']['sides'];
        $clean = [];
        foreach (array_slice($zones, 0, 12) as $z) {
            if (!is_array($z) || !in_array($z['kind'] ?? '', self::ZONE_KINDS, true)) {
                continue;
            }
            $x = round((float) ($z['x'] ?? 0), 2);
            $y = round((float) ($z['y'] ?? 0), 2);
            $w = round((float) ($z['w'] ?? 0), 2);
            $h = round((float) ($z['h'] ?? 0), 2);
            if ($w < 3 || $h < 3 || $x < -2 || $y < -2 || $x + $w > $W + 2 || $y + $h > $H + 2) {
                throw new \DomainException(t('nfc.err.zone_bounds'));
            }
            $clean[] = ['side' => max(0, min($sides - 1, (int) ($z['side'] ?? 0))), 'kind' => $z['kind'], 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'note' => (string) ($z['note'] ?? '')];
        }
        $before = json_encode($d['zones']);
        self::writeZones($id, $clean);
        if ($before !== json_encode(self::zones($id)) && in_array($d['status'], ['waiting_approval', 'approved'], true)) {
            // Une zone déplacée change la fabrication : nouvel accord requis
            self::db()->update('nfc_card_designs', ['status' => 'draft', 'approved_version_id' => null], 'id = :id', ['id' => $id]);
            if (in_array($st['status'], ['waiting_approval', 'approved'], true)) {
                self::db()->update('stationery_designs', ['status' => 'design', 'approved_version_id' => null, 'approved_at' => null], 'id = :id', ['id' => $st['id']]);
            }
        }
        return self::zones($id);
    }

    /** Profil modifié : les champs liés des cartes encore en conception suivent (les cartes approuvées restent figées). */
    public static function syncProfileFields(int $profileId): int
    {
        if (!NfcSetup::tablesExist()) {
            return 0;
        }
        $n = 0;
        foreach (self::db()->fetchAll("SELECT d.id, d.stationery_design_id, d.card_job_id FROM nfc_card_designs d JOIN nfc_card_production_jobs j ON j.id = d.card_job_id
            WHERE j.profile_id = ? AND j.status = 'open' AND d.status IN ('draft','changes_requested','rejected')", [$profileId]) as $r) {
            try {
                $st = StationeryDesigns::get((int) $r['stationery_design_id']);
                if (!in_array($st['status'], ['draft', 'design', 'waiting_info'], true)) {
                    continue;
                }
                $layout = $st['layout'];
                $vals = self::profileValues(NfcProfiles::get($profileId));
                $changed = false;
                foreach ($vals as $k => $v) {
                    if (isset($layout['fields'][$k]) && $layout['fields'][$k]['default'] !== $v) {
                        $layout['fields'][$k]['default'] = $v;
                        $changed = true;
                    }
                }
                if ($changed) {
                    StationeryDesigns::saveLayout((int) $st['id'], $layout, null);
                    $n++;
                }
            } catch (\Throwable $e) {
                Logger::error('NFC : champs du profil ' . $profileId . ' non synchronisés : ' . $e->getMessage());
            }
        }
        return $n;
    }

    /* ================================================================== Contrôle */

    private static function overlap(array $a, array $b): bool
    {
        return $a['x'] < $b['x'] + $b['w'] && $b['x'] < $a['x'] + $a['w'] && $a['y'] < $b['y'] + $b['h'] && $b['y'] < $a['y'] + $a['h'];
    }

    /**
     * Contrôle de fabrication NFC (en plus du contrôle avant impression du studio) :
     * QR = URL du profil et lisible, taille de module, zones d'antenne, symbole NFC, champs obligatoires, format.
     * $scanPdf : rastérise le PDF de BAT et décode réellement le QR imprimé (pdftoppm requis).
     */
    public static function check(int $id, bool $scanPdf = true): array
    {
        $d = self::get($id);
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        $j = NfcJobs::get((int) $d['card_job_id']);
        $product = NfcCatalog::product((int) $j['card_product_id']);
        $profile = NfcProfiles::get((int) $j['profile_id']);
        $layout = $st['layout'];
        $values = StationeryDesigns::values($st);
        $url = $profile['url'];
        $issues = [];
        $add = static function (string $level, string $code, array $p = []) use (&$issues): void {
            $issues[] = ['level' => $level, 'code' => $code, 'message' => t('nfc.check.' . $code, $p)];
        };
        $pg = $layout['page'];
        if (abs((float) $pg['w'] - (float) $product['width_mm']) > 0.5 || abs((float) $pg['h'] - (float) $product['height_mm']) > 0.5) {
            $add('error', 'size', ['w' => $pg['w'], 'h' => $pg['h'], 'pw' => (float) $product['width_mm'], 'ph' => (float) $product['height_mm']]);
        }
        if (trim((string) ($values['custom_field_1'] ?? '')) === '') {
            $add('error', 'name');
        }
        if (trim((string) ($values['custom_field_7'] ?? '')) !== $url) {
            $add('error', 'url_field', ['url' => $url]);
        }
        $resolve = static fn(string $s): string => (string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', static fn($m) => (string) ($values[$m[1]] ?? ''), $s);
        $qrs = [];
        $nfcSymbol = false;
        $nfcSrc = (string) self::db()->fetchColumn("SELECT src FROM nfc_card_assets WHERE code = 'nfc_symbol'");
        $boxes = [];
        foreach ($layout['pages'] as $side => $page) {
            foreach ($page['elements'] as $e) {
                $box = ['x' => (float) $e['x'], 'y' => (float) $e['y'], 'w' => (float) $e['w'], 'h' => (float) $e['h']];
                $boxes[$side][] = [$e, $box];
                if ($e['type'] === 'qrcode') {
                    $qrs[] = ['side' => $side, 'content' => $resolve((string) ($e['props']['content'] ?? $layout['qr_content'] ?? '')), 'box' => $box];
                }
                if ($e['type'] === 'image' && $nfcSrc !== '' && ($e['props']['src'] ?? '') === $nfcSrc) {
                    $nfcSymbol = true;
                }
            }
        }
        $profileQr = array_values(array_filter($qrs, static fn($q) => $q['content'] === $url));
        if (!$qrs) {
            $add('error', 'qr_missing');
        } elseif (!$profileQr) {
            $add('error', 'qr_url', ['url' => $url]);
        }
        foreach ($profileQr as $q) {
            $m = QrEngine::matrix($url, 'M');
            if ($m) {
                $n = count($m) + 8; // quiet zone of 4 modules each side, as rendered by the studio
                $mod = min($q['box']['w'], $q['box']['h']) / $n;
                if ($mod < 0.25) {
                    $add('error', 'qr_module', ['m' => number_format($mod, 2)]);
                } elseif ($mod < 0.33) {
                    $add('warning', 'qr_module_small', ['m' => number_format($mod, 2)]);
                }
            }
        }
        $zones = $d['zones'];
        $antenna = array_values(array_filter($zones, static fn($z) => in_array($z['kind'], ['antenna_zone', 'chip_zone'], true)));
        if (!$antenna) {
            $add((int) $product['requires_on_metal_chip'] || $j['route'] === 'custom' ? 'error' : 'warning', 'zone_missing');
        }
        foreach ($zones as $z) {
            if (in_array($z['kind'], ['antenna_zone', 'chip_zone', 'keep_out'], true)) {
                foreach ($profileQr as $q) {
                    if (self::overlap($z, $q['box'])) {
                        $add('warning', 'qr_over_antenna');
                    }
                }
            }
        }
        if ($antenna && array_intersect($j['finishings'], ['gold_foil'])) {
            $add('warning', 'foil_antenna');
        }
        if ((int) $product['requires_on_metal_chip']) {
            $add('warning', 'metal');
        }
        if (!$nfcSymbol) {
            $add('warning', 'symbol_missing');
        }
        $scan = ['status' => 'not_run', 'decoded' => [], 'engine' => null];
        if ($scanPdf && $profileQr) {
            $scan = self::scanPdf($st, $url);
            if ($scan['status'] === 'fail') {
                $add('error', 'qr_scan_fail');
            } elseif ($scan['status'] === 'unavailable') {
                $add('warning', 'qr_scan_unavailable');
            }
        }
        $errors = count(array_filter($issues, static fn($i) => $i['level'] === 'error'));
        $res = ['checked_at' => date('Y-m-d H:i:s'), 'url' => $url, 'errors' => $errors, 'warnings' => count($issues) - $errors, 'issues' => $issues, 'scan' => $scan,
            'qr_count' => count($qrs)];
        self::db()->update('nfc_card_designs', ['last_check' => json_encode($res, JSON_UNESCAPED_UNICODE)], 'id = :id', ['id' => $id]);
        return $res;
    }

    /** Rastérise le PDF de BAT (300 dpi) et décode le QR de chaque face : le texte lu doit être exactement l'URL du profil. */
    public static function scanPdf(array $st, string $url): array
    {
        $bin = self::pdftoppm();
        if (!$bin) {
            return ['status' => 'unavailable', 'decoded' => [], 'engine' => null];
        }
        $pdf = StationeryDesigns::pdf($st, 'proof', null, ' ');
        $dir = sys_get_temp_dir() . '/nfcscan_' . bin2hex(random_bytes(6));
        @mkdir($dir, 0700, true);
        file_put_contents($dir . '/in.pdf', $pdf['pdf']);
        @exec(escapeshellarg($bin) . ' -r 300 -png ' . escapeshellarg($dir . '/in.pdf') . ' ' . escapeshellarg($dir . '/p') . ' 2>&1', $out, $code);
        $decoded = [];
        foreach (glob($dir . '/p*.png') ?: [] as $f) {
            $r = QrVerify::decode((string) file_get_contents($f));
            if ($r['text'] !== null) {
                $decoded[] = $r['text'];
            }
            @unlink($f);
        }
        @unlink($dir . '/in.pdf');
        @rmdir($dir);
        if ($code !== 0) {
            return ['status' => 'unavailable', 'decoded' => [], 'engine' => null];
        }
        return ['status' => in_array($url, $decoded, true) ? 'pass' : 'fail', 'decoded' => array_slice($decoded, 0, 4), 'engine' => 'pdftoppm 300 dpi + ' . QrVerify::ENGINE];
    }

    private static function pdftoppm(): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }
        foreach (['/usr/local/bin/pdftoppm', '/usr/bin/pdftoppm', '/bin/pdftoppm'] as $p) {
            if (@is_executable($p)) {
                return $p;
            }
        }
        return null;
    }

    /* ================================================================== BAT */

    /** Contrôle NFC (bloquant), puis BAT client via le studio ; le BAT est rattaché à la commande et à l'ordre de production. */
    public static function sendProof(int $id, bool $notify = true, string $note = ''): array
    {
        $d = self::get($id);
        $j = NfcJobs::get((int) $d['card_job_id']);
        if ($j['status'] !== 'open') {
            throw new \DomainException(t('nfc.err.job_closed'));
        }
        $chk = self::check($id);
        if ($chk['errors'] > 0) {
            $first = array_values(array_filter($chk['issues'], static fn($i) => $i['level'] === 'error'))[0]['message'] ?? '';
            throw new \DomainException(t('nfc.err.check_blocking', ['n' => $chk['errors'], 'm' => $first]));
        }
        $res = StationeryWorkflow::sendProof((int) $d['stationery_design_id'], $notify, $note);
        $db = self::db();
        if ($j['sales_order_id'] || $j['production_order_id']) {
            $db->update('client_proofs', ['sales_order_id' => $j['sales_order_id'], 'production_order_id' => $j['production_order_id']], 'id = :id', ['id' => $res['proof_id']]);
        }
        $stv = (int) $db->fetchColumn('SELECT id FROM stationery_design_versions WHERE design_id = ? ORDER BY id DESC LIMIT 1', [$d['stationery_design_id']]);
        $checksum = $db->fetchColumn('SELECT checksum FROM stationery_design_versions WHERE id = ?', [$stv]) ?: null;
        $no = (int) $db->fetchColumn('SELECT COALESCE(MAX(version_no), 0) + 1 FROM nfc_card_design_versions WHERE design_id = ?', [$id]);
        $vid = (int) $db->insert('nfc_card_design_versions', ['design_id' => $id, 'version_no' => $no, 'stationery_version_id' => $stv ?: null,
            'zones' => json_encode($d['zones']), 'check_result' => json_encode($chk, JSON_UNESCAPED_UNICODE), 'checksum' => $checksum, 'proof_id' => $res['proof_id'],
            'created_by' => Auth::id()]);
        $db->insert('nfc_design_approvals', ['design_id' => $id, 'design_version_id' => $vid, 'proof_id' => $res['proof_id'], 'decision' => 'sent',
            'decided_by' => Auth::user()['full_name'] ?? null, 'note' => mb_substr($note, 0, 500) ?: null]);
        $db->update('nfc_card_designs', ['status' => 'waiting_approval', 'approved_version_id' => null], 'id = :id', ['id' => $id]);
        foreach (['design', 'approval'] as $stage) {
            $j = NfcJobs::get((int) $d['card_job_id']);
            $flow = NfcJobs::ROUTES[$j['route']];
            if (array_search($j['stage'], $flow, true) < array_search($stage, $flow, true)) {
                NfcJobs::advance((int) $j['id'], $stage, 'BAT V' . $no . ' envoyé');
            }
        }
        AuditLog::log('send', 'nfc', 'nfc_card_design', $id, 'BAT carte NFC V' . $no . ' envoyé');
        return $res + ['design_version' => $no, 'check' => $chk];
    }

    /** Aligne l'état de la carte sur le BAT (accord, dérogation, demande de modification, refus). */
    public static function sync(int $id): void
    {
        $db = self::db();
        $d = $db->fetch('SELECT d.*, s.status AS st_status, s.proof_id, s.approved_version_id AS st_approved FROM nfc_card_designs d
            JOIN stationery_designs s ON s.id = d.stationery_design_id WHERE d.id = ?', [$id]);
        if (!$d || !$d['proof_id'] || !in_array($d['status'], ['waiting_approval', 'approved'], true)) {
            return;
        }
        StationeryWorkflow::sync((int) $d['stationery_design_id']);
        $st = $db->fetch('SELECT status, approved_version_id FROM stationery_designs WHERE id = ?', [$d['stationery_design_id']]);
        $p = ProofService::find((int) $d['proof_id']);
        if (!$p) {
            return;
        }
        $v = $db->fetch('SELECT id, version_no FROM nfc_card_design_versions WHERE design_id = ? ORDER BY version_no DESC LIMIT 1', [$id]);
        $to = null;
        $decision = null;
        if ($st['status'] === 'approved' && $st['approved_version_id'] && ProofService::clears($p)) {
            $to = 'approved';
            $decision = $p['status'] === 'approved' ? 'approved' : 'override';
        } elseif ($p['status'] === 'changes_requested') {
            $to = $decision = 'changes_requested';
        } elseif ($p['status'] === 'rejected') {
            $to = $decision = 'rejected';
        } elseif ($d['status'] === 'approved' && $st['status'] !== 'approved') {
            $to = 'draft';
        }
        if (!$to || $to === $d['status']) {
            return;
        }
        $db->update('nfc_card_designs', ['status' => $to, 'approved_version_id' => $to === 'approved' ? ($v['id'] ?? null) : null], 'id = :id', ['id' => $id]);
        if ($decision) {
            $who = $db->fetchColumn('SELECT reviewer_name FROM client_proof_approvals WHERE proof_id = ? ORDER BY id DESC LIMIT 1', [$d['proof_id']]);
            $db->insert('nfc_design_approvals', ['design_id' => $id, 'design_version_id' => $v['id'] ?? null, 'proof_id' => $d['proof_id'], 'decision' => $decision,
                'decided_by' => $who ? mb_substr((string) $who, 0, 150) : null, 'note' => 'BAT ' . ($p['number'] ?? '') . ' : ' . t('cp.status.' . $p['status'])]);
        }
    }

    /** Appelé par ProofService::decide (après la papeterie). */
    public static function onProofDecision(int $proofId): void
    {
        try {
            if (!NfcSetup::tablesExist()) {
                return;
            }
            foreach (self::db()->fetchAll('SELECT d.id FROM nfc_card_designs d JOIN stationery_designs s ON s.id = d.stationery_design_id WHERE s.proof_id = ?', [$proofId]) as $r) {
                self::sync((int) $r['id']);
            }
        } catch (\Throwable $e) {
            Logger::error('NFC : synchronisation BAT ' . $proofId . ' : ' . $e->getMessage());
        }
    }

    public static function approvals(int $id): array
    {
        return self::db()->fetchAll('SELECT a.*, v.version_no FROM nfc_design_approvals a LEFT JOIN nfc_card_design_versions v ON v.id = a.design_version_id
            WHERE a.design_id = ? ORDER BY a.id DESC', [$id]);
    }

    public static function versions(int $id): array
    {
        return self::db()->fetchAll('SELECT v.*, u.full_name FROM nfc_card_design_versions v LEFT JOIN users u ON u.id = v.created_by WHERE v.design_id = ? ORDER BY v.version_no DESC', [$id]);
    }

    /* ================================================================== Impression */

    /** PDF d'impression de la version approuvée (recto / verso, traits de coupe). */
    public static function printPdf(int $jobId): array
    {
        $d = self::forJob($jobId) ?? throw new \DomainException(t('nfc.err.no_design'));
        if ($d['status'] !== 'approved') {
            throw new \DomainException(t('nfc.err.design_not_approved'));
        }
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        if (!$st['approved_version_id']) {
            throw new \DomainException(t('nfc.err.design_not_approved'));
        }
        $v = StationeryDesigns::version((int) $st['id'], (int) $st['approved_version_id']);
        $pdf = StationeryDesigns::pdf($st, 'print', $v['layout']);
        return ['pdf' => $pdf['pdf'], 'pages' => $pdf['pages'], 'name' => StationeryDesigns::fileName($st, 'print', (int) $v['version_no']), 'version' => (int) $v['version_no']];
    }

    /** Joint le PDF d'impression approuvé à l'ordre de production POS (une fois par version). */
    public static function attachPrintFile(int $jobId): ?int
    {
        $j = NfcJobs::get($jobId);
        if (!$j['production_order_id']) {
            return null;
        }
        $pdf = self::printPdf($jobId);
        $desc = 'Cartes NFC ' . $j['number'] . ' — PDF d\'impression V' . $pdf['version'];
        $db = self::db();
        $existing = $db->fetchColumn('SELECT id FROM production_files WHERE production_order_id = ? AND description LIKE ?', [$j['production_order_id'], $desc . ' %']);
        if ($existing) {
            return (int) $existing;
        }
        $folder = 'production/' . (int) $j['production_order_id'];
        $dir = BASE_PATH . '/storage/uploads/' . $folder;
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $name = bin2hex(random_bytes(16)) . '.pdf';
        file_put_contents($dir . '/' . $name, $pdf['pdf']);
        return (int) $db->insert('production_files', ['production_order_id' => $j['production_order_id'], 'file_type' => 'artwork', 'original_name' => $pdf['name'],
            'stored_name' => $folder . '/' . $name, 'mime_type' => 'application/pdf', 'file_size' => strlen($pdf['pdf']),
            'description' => mb_substr($desc . ' (' . $pdf['pages'] . ' pages, SHA-256 ' . substr(hash('sha256', $pdf['pdf']), 0, 12) . '…)', 0, 255), 'uploaded_by' => Auth::id()]);
    }

    /* ================================================================== Modèles */

    /** Enregistre la mise en page d'une carte comme modèle réutilisable (champs du profil vidés). */
    public static function saveAsTemplate(int $id, string $name, string $nameAr = ''): int
    {
        $d = self::get($id);
        $st = StationeryDesigns::get((int) $d['stationery_design_id']);
        $name = mb_substr(trim($name), 0, 120);
        if ($name === '') {
            throw new \DomainException(t('nfc.err.name_required'));
        }
        $layout = $st['layout'];
        $layout['fields'] = NfcSetup::fields();
        $code = 'tpl_' . bin2hex(random_bytes(4));
        $tid = (int) self::db()->insert('nfc_card_templates', ['code' => $code, 'name' => $name, 'name_ar' => mb_substr(trim($nameAr), 0, 120) ?: null, 'route' => 'any',
            'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE), 'zones' => json_encode($d['zones']), 'is_system' => 0, 'created_by' => Auth::id()]);
        AuditLog::log('create', 'nfc', 'nfc_card_template', $tid, 'Modèle de carte NFC : ' . $name);
        return $tid;
    }

    public static function toggleTemplate(int $id): void
    {
        self::template($id);
        self::db()->query('UPDATE nfc_card_templates SET is_active = 1 - is_active WHERE id = ?', [$id]);
    }
}
