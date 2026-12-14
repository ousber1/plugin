<?php
declare(strict_types=1);

namespace App\Services\Preflight;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\DocumentNumber;
use App\Core\Settings;
use App\Services\NotificationService;
use App\Services\Preflight\Pdf\PdfBleedWriter;
use App\Services\Preflight\Pdf\PdfDocument;
use App\Services\Preflight\Pdf\PdfException;
use App\Services\Preflight\Pdf\PdfInspector;

/**
 * Smart File Preflight : dossiers de contrôle, versions de fichiers, inspection, corrections, décision,
 * liens avec clients / devis / ordres de production et blocage de la production.
 *
 * Les fichiers clients sont rangés dans storage/preflight (interdit au web), sous un nom aléatoire ;
 * l'original n'est jamais modifié : chaque correction ou remplacement crée une nouvelle version.
 */
final class PreflightService
{
    public const TYPES = ['pdf', 'png', 'jpg', 'tiff', 'svg'];
    public const MIMES = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'tiff' => 'image/tiff', 'svg' => 'image/svg+xml'];
    private const EXT = ['pdf' => ['pdf'], 'png' => ['png'], 'jpg' => ['jpg', 'jpeg'], 'tiff' => ['tif', 'tiff'], 'svg' => ['svg']];
    public const CORRECTIONS = ['bleed_mirror', 'bleed_scale', 'set_boxes', 'set_dpi', 'grayscale', 'convert_cmyk'];
    /** Corrections qui changent les couleurs : confirmation explicite obligatoire. */
    public const NEEDS_CONFIRM = ['grayscale', 'convert_cmyk', 'bleed_scale'];
    /** Statuts de production à partir desquels un fichier en erreur bloque. */
    public const BLOCKING_FROM = ['production', 'finishing', 'quality_control', 'ready', 'delivery', 'completed'];

    /* ================================================================== Stockage */

    public static function dir(): string
    {
        $d = BASE_PATH . '/storage/preflight' . (defined('HOC_TESTING') ? '/tests' : '');
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        $root = BASE_PATH . '/storage/preflight';
        if (!is_file($root . '/.htaccess')) {
            @file_put_contents($root . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
            @file_put_contents($root . '/index.html', '');
        }
        return $d;
    }

    public static function path(string $relative): string
    {
        if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}(_prev)?\.(pdf|png|jpg|tiff|svg)$#', $relative)) {
            throw new \DomainException('Chemin de fichier invalide.');
        }
        return self::dir() . '/' . $relative;
    }

    private static function newRelative(string $type, bool $preview = false): string
    {
        $sub = date('Y/m');
        if (!is_dir(self::dir() . '/' . $sub)) {
            @mkdir(self::dir() . '/' . $sub, 0750, true);
        }
        return $sub . '/' . bin2hex(random_bytes(16)) . ($preview ? '_prev' : '') . '.' . $type;
    }

    public static function maxBytes(?array $profile = null): int
    {
        $mb = (int) Settings::get('preflight_max_mb', 100);
        if ($profile) {
            $mb = min($mb, (int) $profile['max_file_mb']);
        }
        $mb = max(1, $mb);
        return $mb * 1024 * 1024;
    }

    /**
     * Valide un fichier (contenu réel + extension + signatures dangereuses) et renvoie son type.
     * @throws \DomainException
     */
    public static function detect(string $path, string $originalName): string
    {
        if (!is_file($path) || filesize($path) === 0) {
            throw new \DomainException('Fichier vide ou introuvable.');
        }
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $type = null;
        if (str_starts_with($head, '%PDF-') || ($mime === 'application/pdf' && str_contains(substr($head, 0, 1024), '%PDF-'))) {
            $type = 'pdf';
        } elseif (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            $type = 'png';
        } elseif (str_starts_with($head, "\xFF\xD8\xFF")) {
            $type = 'jpg';
        } elseif (str_starts_with($head, "II*\0") || str_starts_with($head, "MM\0*")) {
            $type = 'tiff';
        } elseif (in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true) && preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $head)) {
            $type = 'svg';
        }
        if ($type === null) {
            throw new \DomainException('Format non accepté : seuls les fichiers PDF, PNG, JPG, TIFF et SVG sont contrôlés.');
        }
        if (!in_array($ext, self::EXT[$type], true)) {
            throw new \DomainException('L\'extension « .' . $ext . ' » ne correspond pas au contenu réel du fichier (' . strtoupper($type) . ').');
        }
        // Contenus exécutables déguisés
        if (str_starts_with($head, 'MZ') || str_starts_with($head, "\x7fELF") || str_starts_with($head, '#!') || preg_match('/<\?php|<\?=/i', $head)) {
            throw new \DomainException('Fichier refusé : contenu exécutable détecté.');
        }
        return $type;
    }

    /* ================================================================== Dossiers */

    /**
     * Crée un dossier de contrôle à partir d'un fichier local (upload déjà validé par detect()).
     * @param array $data title, customer_id, quotation_id, production_order_id, profile_id, expected_w_mm, expected_h_mm
     */
    public static function createJob(array $data, string $file, string $originalName, string $origin = 'upload'): int
    {
        $db = Database::instance();
        $data = self::normalizeLinks($data);
        $profile = self::profile((int) ($data['profile_id'] ?? 0));
        $type = self::detect($file, $originalName);
        if (filesize($file) > self::maxBytes($profile)) {
            throw new \DomainException('Fichier trop volumineux pour ce profil (max ' . round(self::maxBytes($profile) / 1048576) . ' Mo).');
        }
        $id = $db->transaction(static function (Database $db) use ($data, $profile, $originalName): int {
            return (int) $db->insert('preflight_jobs', [
                'number' => DocumentNumber::next('preflight'),
                'title' => mb_substr(trim((string) ($data['title'] ?? '')) ?: pathinfo($originalName, PATHINFO_FILENAME), 0, 190),
                'customer_id' => $data['customer_id'], 'quotation_id' => $data['quotation_id'], 'production_order_id' => $data['production_order_id'],
                'profile_id' => $profile['id'], 'expected_w_mm' => $data['expected_w_mm'], 'expected_h_mm' => $data['expected_h_mm'],
                'status' => 'inspected', 'created_by' => Auth::id(),
            ]);
        });
        self::history($id, 'created', 'Dossier créé (profil « ' . $profile['name'] . ' »).');
        try {
            self::addVersion($id, $file, $originalName, $type, $origin, null);
        } catch (\Throwable $e) {
            $db->query('DELETE FROM preflight_jobs WHERE id = ?', [$id]);
            throw $e;
        }
        $job = self::job($id);
        AuditLog::log('create', 'preflight', 'preflight_job', $id, 'Contrôle ' . $job['number'] . ' : ' . $job['title']);
        return $id;
    }

    /** Remplacement du fichier par le client / le graphiste : nouvelle version, nouvelle inspection. */
    public static function replaceFile(int $jobId, string $file, string $originalName): int
    {
        $job = self::job($jobId);
        if ($job['status'] === 'cancelled') {
            throw new \DomainException('Dossier annulé.');
        }
        $type = self::detect($file, $originalName);
        if (filesize($file) > self::maxBytes(self::profile((int) $job['profile_id']))) {
            throw new \DomainException('Fichier trop volumineux pour ce profil.');
        }
        return self::addVersion($jobId, $file, $originalName, $type, 'replacement', (int) $job['current_result_id'] ?: null);
    }

    /** Range le fichier, l'inspecte et enregistre la nouvelle version. Remet le dossier « à valider ». */
    public static function addVersion(int $jobId, string $file, string $originalName, string $type, string $origin, ?int $parent, bool $move = true): int
    {
        $db = Database::instance();
        $job = self::job($jobId);
        $profile = self::profile((int) $job['profile_id']);
        $rel = self::newRelative($type);
        $dest = self::dir() . '/' . $rel;
        if ($move && is_uploaded_file($file)) {
            $ok = move_uploaded_file($file, $dest);
        } elseif ($move) {
            $ok = @rename($file, $dest) || (copy($file, $dest) && (@unlink($file) || true));
        } else {
            $ok = copy($file, $dest);
        }
        if (!$ok || !is_file($dest)) {
            throw new \RuntimeException('Impossible d\'enregistrer le fichier.');
        }
        @chmod($dest, 0640);
        $insp = self::inspectFile($dest, $type, $profile, $job['expected_w_mm'] !== null ? (float) $job['expected_w_mm'] : null, $job['expected_h_mm'] !== null ? (float) $job['expected_h_mm'] : null);
        $original = mb_substr(preg_replace('/[^\p{L}\p{N}._\- ()]/u', '_', basename($originalName)) ?: 'fichier', 0, 200);
        $resultId = $db->transaction(static function (Database $db) use ($jobId, $job, $rel, $dest, $original, $type, $origin, $parent, $insp, $profile): int {
            $version = (int) $db->fetchColumn('SELECT COALESCE(MAX(version), 0) + 1 FROM preflight_results WHERE job_id = ? FOR UPDATE', [$jobId]);
            $rid = (int) $db->insert('preflight_results', [
                'job_id' => $jobId, 'version' => $version, 'origin' => $origin, 'parent_result_id' => $parent,
                'file_path' => $rel, 'original_name' => $original, 'file_type' => $type, 'mime_type' => self::MIMES[$type],
                'file_size' => (int) filesize($dest), 'sha256' => hash_file('sha256', $dest),
                'page_count' => $insp['pages'], 'width_mm' => $insp['w_mm'], 'height_mm' => $insp['h_mm'],
                'analysis' => json_encode($insp['analysis'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                'profile_snapshot' => json_encode(self::snapshot($profile, $job), JSON_UNESCAPED_UNICODE),
                'score' => $insp['check']['score'], 'status' => $insp['check']['status'], 'errors_count' => $insp['check']['errors'],
                'warnings_count' => $insp['check']['warnings'], 'passed_count' => $insp['check']['passed'],
                'duration_ms' => $insp['ms'], 'inspected_by' => Auth::id(),
            ]);
            self::saveIssues($rid, $insp['check']['issues']);
            // Nouvelle version = nouvelle décision : la validation précédente ne vaut plus pour ce fichier
            $db->update('preflight_jobs', ['current_result_id' => $rid, 'status' => 'inspected', 'override_errors' => 0], 'id = :id', ['id' => $jobId]);
            return $rid;
        });
        $label = ['upload' => 'Fichier déposé', 'replacement' => 'Fichier remplacé', 'correction' => 'Copie corrigée', 'production_file' => 'Fichier repris de l\'ordre de production'][$origin];
        self::history($jobId, $origin === 'upload' ? 'inspected' : $origin, $label . ' : ' . $original . ' — score ' . $insp['check']['score'] . '/100, '
            . $insp['check']['errors'] . ' erreur(s), ' . $insp['check']['warnings'] . ' avertissement(s).', $resultId);
        if ($insp['check']['errors'] > 0 && $origin !== 'correction') {
            NotificationService::create('preflight_failed', 'Fichier à corriger : ' . $job['number'], $job['title'] . ' — ' . $insp['check']['errors'] . ' erreur(s) bloquante(s)',
                'preflight/' . $jobId, 'warning', $job['created_by'] ? (int) $job['created_by'] : null, null, null, 'preflight_job', $jobId);
        }
        return $resultId;
    }

    /** Analyse technique + contrôles, sans rien enregistrer. */
    public static function inspectFile(string $path, string $type, array $profile, ?float $ew, ?float $eh): array
    {
        $t0 = microtime(true);
        @set_time_limit(120);
        $analysis = match ($type) {
            'pdf' => self::analyzePdf($path),
            'svg' => SvgInspector::analyze($path, (string) $profile['cut_spot_name']),
            default => RasterInspector::analyze($path, $type),
        };
        $check = PreflightChecker::run($analysis, $type, $profile, $ew, $eh);
        [$w, $h, $pages] = self::dims($analysis, $type, $ew, $eh);
        return ['analysis' => $analysis, 'check' => $check, 'w_mm' => $w, 'h_mm' => $h, 'pages' => $pages, 'ms' => (int) round((microtime(true) - $t0) * 1000)];
    }

    private static function analyzePdf(string $path): array
    {
        $data = (string) file_get_contents($path);
        try {
            return (new PdfInspector($data))->analyze();
        } catch (PdfException $e) {
            return ['version' => null, 'encrypted' => false, 'pages' => [], 'fonts' => [], 'images' => [], 'colors' => [], 'spots' => [], 'external' => [],
                'problems' => ['pagetree'], 'truncated' => !str_contains(substr($data, -1024), '%%EOF'), 'error' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    private static function dims(array $a, string $type, ?float $ew, ?float $eh): array
    {
        if ($type === 'pdf') {
            $p = $a['pages'][0] ?? null;
            return [$p ? $p['w_mm'] : null, $p ? $p['h_mm'] : null, max(1, count($a['pages']))];
        }
        if ($type === 'svg') {
            return [$a['width_mm'], $a['height_mm'], 1];
        }
        $dpi = $a['dpi_x'] && $a['dpi_x'] > 1 ? $a['dpi_x'] : null;
        return [$dpi ? round($a['width'] / $dpi * 25.4, 2) : null, $dpi ? round($a['height'] / $dpi * 25.4, 2) : null, (int) $a['pages']];
    }

    private static function saveIssues(int $resultId, array $issues): void
    {
        $db = Database::instance();
        $db->query('DELETE FROM preflight_issues WHERE result_id = ?', [$resultId]);
        foreach ($issues as $i) {
            $db->insert('preflight_issues', [
                'result_id' => $resultId, 'severity' => $i['severity'], 'category' => $i['category'], 'code' => $i['code'], 'page' => $i['page'],
                'params' => $i['params'] ? json_encode($i['params'], JSON_UNESCAPED_UNICODE) : null, 'fixable' => $i['fixable'],
            ]);
        }
    }

    /** Relance les contrôles du fichier actuel (après changement de profil ou de format attendu). */
    public static function reinspect(int $jobId): int
    {
        $db = Database::instance();
        $job = self::job($jobId);
        $r = self::result((int) $job['current_result_id']);
        $profile = self::profile((int) $job['profile_id']);
        $insp = self::inspectFile(self::path($r['file_path']), $r['file_type'], $profile, $job['expected_w_mm'] !== null ? (float) $job['expected_w_mm'] : null, $job['expected_h_mm'] !== null ? (float) $job['expected_h_mm'] : null);
        $db->transaction(static function (Database $db) use ($r, $insp, $profile, $job, $jobId): void {
            $db->update('preflight_results', [
                'analysis' => json_encode($insp['analysis'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                'profile_snapshot' => json_encode(self::snapshot($profile, $job), JSON_UNESCAPED_UNICODE),
                'score' => $insp['check']['score'], 'status' => $insp['check']['status'], 'errors_count' => $insp['check']['errors'],
                'warnings_count' => $insp['check']['warnings'], 'passed_count' => $insp['check']['passed'], 'width_mm' => $insp['w_mm'], 'height_mm' => $insp['h_mm'],
                'duration_ms' => $insp['ms'], 'inspected_by' => Auth::id(), 'inspected_at' => date('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $r['id']]);
            self::saveIssues((int) $r['id'], $insp['check']['issues']);
            if ($job['status'] === 'approved') {
                $db->update('preflight_jobs', ['status' => 'inspected', 'override_errors' => 0], 'id = :id', ['id' => $jobId]);
            }
        });
        self::history($jobId, 'reinspected', 'Contrôle relancé (profil « ' . $profile['name'] . ' ») — score ' . $insp['check']['score'] . '/100, '
            . $insp['check']['errors'] . ' erreur(s), ' . $insp['check']['warnings'] . ' avertissement(s).', (int) $r['id']);
        return (int) $r['id'];
    }

    /** Modifie profil / format attendu / liens, puis relance le contrôle. */
    public static function updateJob(int $jobId, array $data): void
    {
        $job = self::job($jobId);
        $data = self::normalizeLinks($data + ['customer_id' => $job['customer_id']]);
        $profile = self::profile((int) ($data['profile_id'] ?? $job['profile_id']));
        Database::instance()->update('preflight_jobs', [
            'title' => mb_substr(trim((string) ($data['title'] ?? $job['title'])) ?: $job['title'], 0, 190),
            'customer_id' => $data['customer_id'], 'quotation_id' => $data['quotation_id'], 'production_order_id' => $data['production_order_id'],
            'profile_id' => $profile['id'], 'expected_w_mm' => $data['expected_w_mm'], 'expected_h_mm' => $data['expected_h_mm'],
        ], 'id = :id', ['id' => $jobId]);
        self::history($jobId, 'updated', 'Paramètres du contrôle modifiés.');
        AuditLog::log('update', 'preflight', 'preflight_job', $jobId, 'Contrôle ' . $job['number'] . ' modifié');
        self::reinspect($jobId);
    }

    /* ================================================================== Corrections */

    /**
     * Applique une correction sur la version actuelle et crée une nouvelle version (l'original reste intact).
     * @return array{status:string, message:string, result_id:?int}
     */
    public static function correct(int $jobId, string $type, bool $confirmed, array $params = []): array
    {
        if (!in_array($type, self::CORRECTIONS, true)) {
            throw new \DomainException('Correction inconnue.');
        }
        if (in_array($type, self::NEEDS_CONFIRM, true) && !$confirmed) {
            throw new \DomainException('Cette correction modifie l\'apparence ou les couleurs : confirmez-la explicitement.');
        }
        $job = self::job($jobId);
        if (in_array($job['status'], ['cancelled'], true)) {
            throw new \DomainException('Dossier annulé.');
        }
        $src = self::result((int) $job['current_result_id']);
        $profile = self::profile((int) $job['profile_id']);
        $in = self::path($src['file_path']);
        $ft = $src['file_type'];
        $bleed = (float) ($params['bleed_mm'] ?? $profile['bleed_mm']);
        if ($bleed <= 0 && in_array($type, ['bleed_mirror', 'bleed_scale', 'set_boxes'], true)) {
            $bleed = 3.0;
        }
        $bleed = min(50, $bleed);
        $analysis = json_decode((string) $src['analysis'], true) ?: [];
        $tmp = self::dir() . '/' . bin2hex(random_bytes(8)) . '.tmp';
        $status = 'done';
        $message = '';
        try {
            switch ($type) {
                case 'bleed_mirror':
                case 'bleed_scale':
                case 'set_boxes':
                    if ($ft === 'pdf') {
                        $doc = new PdfDocument((string) file_get_contents($in));
                        $trims = [];
                        // Pas de TrimBox : format attendu centré (cas « page = format + fond perdu »)
                        if ($type === 'set_boxes') {
                            if (!$job['expected_w_mm'] || !$job['expected_h_mm']) {
                                throw new \DomainException('Indiquez le format fini attendu pour définir le format de coupe (TrimBox).');
                            }
                            foreach ($analysis['pages'] ?? [] as $i => $pg) {
                                $c = $pg['crop'];
                                $w = (float) $job['expected_w_mm'] * 72 / 25.4;
                                $h = (float) $job['expected_h_mm'] * 72 / 25.4;
                                if (($c[2] - $c[0] > $c[3] - $c[1]) !== ($w > $h) && abs($w - $h) > 0.1) {
                                    [$w, $h] = [$h, $w];
                                }
                                $cx = ($c[0] + $c[2]) / 2;
                                $cy = ($c[1] + $c[3]) / 2;
                                $trims[$i] = ['x0' => $cx - $w / 2, 'y0' => $cy - $h / 2, 'x1' => $cx + $w / 2, 'y1' => $cy + $h / 2];
                            }
                        }
                        $out = (new PdfBleedWriter($doc))->build(['bleed_mirror' => 'mirror', 'bleed_scale' => 'scale', 'set_boxes' => 'boxes'][$type], $bleed * 72 / 25.4, $trims);
                        file_put_contents($tmp, $out);
                        $message = match ($type) {
                            'bleed_mirror' => 'Fond perdu de ' . PreflightChecker::f($bleed) . ' mm ajouté par symétrie des bords (contenu vectoriel conservé, format fini inchangé).',
                            'bleed_scale' => 'Contenu agrandi depuis le centre pour couvrir ' . PreflightChecker::f($bleed) . ' mm de fond perdu (les bords sont légèrement rognés).',
                            default => 'Format de coupe (TrimBox) et fond perdu (BleedBox) définis, contenu inchangé.',
                        };
                        if (array_sum(array_column($analysis['pages'] ?? [], 'annotations')) > 0) {
                            $message .= ' Les annotations / liens du PDF ne sont pas repris dans la copie.';
                        }
                    } elseif ($type === 'bleed_mirror' && in_array($ft, ['png', 'jpg'], true)) {
                        $dpi = self::effectiveDpi($analysis, $job, true);
                        if (!$dpi) {
                            throw new \DomainException('Résolution inconnue : indiquez le format fini attendu ou corrigez d\'abord la résolution.');
                        }
                        $px = (int) round($bleed / 25.4 * $dpi);
                        RasterCorrector::bleedMirror($in, $ft, $tmp, $px, $dpi);
                        $message = 'Fond perdu de ' . PreflightChecker::f($bleed) . ' mm (' . $px . ' px) ajouté par symétrie des bords à ' . (int) round($dpi) . ' ppp.';
                        if ((int) ($analysis['bits'] ?? 8) === 16) {
                            $message .= ' L\'image 16 bits est enregistrée en 8 bits.';
                        }
                    } else {
                        $status = 'unavailable';
                        $message = 'Correction non disponible pour un fichier ' . strtoupper($ft) . (($analysis['color'] ?? '') === 'cmyk' ? ' CMJN (aucune conversion implicite des couleurs).' : '.');
                    }
                    break;
                case 'set_dpi':
                    if (!in_array($ft, ['png', 'jpg'], true)) {
                        $status = 'unavailable';
                        $message = 'Écriture de la résolution disponible pour PNG et JPEG uniquement.';
                        break;
                    }
                    $dpi = (float) ($params['dpi'] ?? 0) ?: self::effectiveDpi($analysis, $job, true);
                    if (!$dpi || $dpi < 10 || $dpi > 4800) {
                        throw new \DomainException('Indiquez une résolution valide (ou le format fini attendu pour la calculer).');
                    }
                    RasterCorrector::setDpi($in, $ft, $tmp, $dpi);
                    $message = 'Résolution ' . (int) round($dpi) . ' ppp écrite dans le fichier (pixels inchangés, aucun rééchantillonnage).';
                    break;
                case 'grayscale':
                    if (!in_array($ft, ['png', 'jpg'], true) || ($analysis['color'] ?? '') === 'cmyk') {
                        $status = 'unavailable';
                        $message = 'Conversion en niveaux de gris disponible pour les images PNG / JPEG RVB.';
                        break;
                    }
                    RasterCorrector::grayscale($in, $ft, $tmp, self::effectiveDpi($analysis, $job, true));
                    $message = 'Image convertie en niveaux de gris (conversion confirmée par l\'utilisateur).';
                    break;
                case 'convert_cmyk':
                    $status = 'unavailable';
                    $message = self::cmykAvailable()
                        ? 'Conversion CMJN non réalisée : aucun profil ICC de sortie n\'est installé (storage/preflight/icc/cmyk.icc). Le fichier n\'a pas été modifié.'
                        : 'Conversion CMJN impossible sur ce serveur (extension Imagick absente). Aucune conversion approximative n\'est faite : convertissez le fichier avec un logiciel gérant les profils ICC.';
                    if ($ft === 'pdf' || $ft === 'svg') {
                        $message = 'Conversion CMJN des fichiers ' . strtoupper($ft) . ' non prise en charge : convertissez-les dans le logiciel de mise en page (profil ICC de l\'imprimeur).';
                    } elseif (self::cmykAvailable() && is_file(self::iccPath())) {
                        self::convertCmyk($in, $ft, $tmp);
                        $status = 'done';
                        $message = 'Converti en CMJN avec le profil ICC installé (conversion confirmée par l\'utilisateur).';
                    }
                    break;
            }
        } catch (\DomainException $e) {
            @unlink($tmp);
            throw $e;
        } catch (\Throwable $e) {
            @unlink($tmp);
            $status = 'failed';
            $message = 'Correction impossible : ' . mb_substr($e->getMessage(), 0, 300);
        }
        $outId = null;
        if ($status === 'done') {
            $name = pathinfo($src['original_name'], PATHINFO_FILENAME) . '_corrige.' . (self::EXT[$ft][0]);
            $outId = self::addVersion($jobId, $tmp, $name, $ft, 'correction', (int) $src['id']);
        }
        Database::instance()->insert('preflight_corrections', [
            'job_id' => $jobId, 'source_result_id' => $src['id'], 'output_result_id' => $outId, 'type' => $type,
            'params' => json_encode(['bleed_mm' => $bleed] + $params, JSON_UNESCAPED_UNICODE), 'confirmed' => $confirmed ? 1 : 0,
            'status' => $status, 'message' => mb_substr($message, 0, 500), 'user_id' => Auth::id(),
        ]);
        self::history($jobId, 'correction', '[' . $type . '] ' . $message, $outId ?? (int) $src['id']);
        AuditLog::log('correct', 'preflight', 'preflight_job', $jobId, 'Correction ' . $type . ' (' . $status . ') sur ' . $job['number']);
        return ['status' => $status, 'message' => $message, 'result_id' => $outId];
    }

    private static function effectiveDpi(array $a, array $job, bool $preferExpected = false): ?float
    {
        $meta = !empty($a['dpi_x']) && $a['dpi_x'] > 1 ? (float) $a['dpi_x'] : null;
        $exp = null;
        if ($job['expected_w_mm'] && $job['expected_h_mm'] && !empty($a['width'])) {
            $w = (float) $job['expected_w_mm'];
            $h = (float) $job['expected_h_mm'];
            if (($a['width'] > $a['height']) !== ($w > $h)) {
                [$w, $h] = [$h, $w];
            }
            $exp = $a['width'] / ($w / 25.4);
        }
        return $preferExpected ? ($exp ?? $meta) : ($meta ?? $exp);
    }

    public static function cmykAvailable(): bool
    {
        return extension_loaded('imagick');
    }

    public static function iccPath(): string
    {
        return BASE_PATH . '/storage/preflight/icc/cmyk.icc';
    }

    /** Conversion ICC réelle (Imagick + profil installé). Non disponible sur la plupart des hébergements. */
    private static function convertCmyk(string $in, string $ft, string $out): void
    {
        $class = 'Imagick';
        $im = new $class($in);
        $im->profileImage('icc', (string) file_get_contents(self::iccPath()));
        $im->setImageFormat($ft === 'jpg' ? 'jpeg' : ($ft === 'tiff' ? 'tiff' : 'jpeg'));
        $im->writeImage($out);
    }

    /* ================================================================== Décision */

    /**
     * @param string $action approve | reject | request_correction
     */
    public static function decide(int $jobId, string $action, ?string $note, bool $override = false): void
    {
        $db = Database::instance();
        $job = self::job($jobId);
        if ($job['status'] === 'cancelled') {
            throw new \DomainException('Dossier annulé.');
        }
        $r = self::result((int) $job['current_result_id']);
        $note = trim((string) $note);
        if ($action === 'approve') {
            if (!Auth::can('preflight.approve')) {
                throw new \DomainException('Validation réservée aux responsables.');
            }
            if ((int) $r['errors_count'] > 0) {
                if (!$override) {
                    throw new \DomainException('Le fichier contient ' . $r['errors_count'] . ' erreur(s) bloquante(s) : corrigez-le ou demandez une correction au client.');
                }
                if (!Auth::can('preflight.override')) {
                    throw new \DomainException('Vous n\'êtes pas autorisé à valider un fichier comportant des erreurs.');
                }
                if (mb_strlen($note) < 5) {
                    throw new \DomainException('Indiquez le motif de la validation malgré les erreurs.');
                }
            }
            $db->update('preflight_jobs', ['status' => 'approved', 'approved_result_id' => $r['id'], 'approved_by' => Auth::id(), 'approved_at' => date('Y-m-d H:i:s'),
                'decision_note' => $note ?: null, 'override_errors' => (int) $r['errors_count'] > 0 ? 1 : 0], 'id = :id', ['id' => $jobId]);
            $attached = $job['production_order_id'] ? self::attachToProduction($job, $r) : false;
            self::history($jobId, 'approved', 'Fichier v' . $r['version'] . ' validé pour la production' . ((int) $r['errors_count'] > 0 ? ' MALGRÉ ' . $r['errors_count'] . ' erreur(s)' : '')
                . ($note ? ' — ' . $note : '') . ($attached ? ' — ajouté aux fichiers de l\'ordre de production.' : '.'), (int) $r['id']);
            NotificationService::create('preflight_approved', 'Fichier validé : ' . $job['number'], $job['title'], 'preflight/' . $jobId, 'success',
                $job['created_by'] ? (int) $job['created_by'] : null, null, null, 'preflight_job', $jobId);
        } elseif ($action === 'reject' || $action === 'request_correction') {
            if (!Auth::can('preflight.approve')) {
                throw new \DomainException('Décision réservée aux responsables.');
            }
            if (mb_strlen($note) < 3) {
                throw new \DomainException($action === 'reject' ? 'Indiquez le motif du refus.' : 'Indiquez ce que le client doit corriger.');
            }
            $db->update('preflight_jobs', ['status' => $action === 'reject' ? 'rejected' : 'correction_requested', 'approved_result_id' => null, 'approved_by' => Auth::id(),
                'approved_at' => date('Y-m-d H:i:s'), 'decision_note' => $note, 'override_errors' => 0], 'id = :id', ['id' => $jobId]);
            self::history($jobId, $action === 'reject' ? 'rejected' : 'correction_requested', ($action === 'reject' ? 'Fichier refusé : ' : 'Correction demandée : ') . $note, (int) $r['id']);
        } else {
            throw new \DomainException('Action inconnue.');
        }
        AuditLog::log($action, 'preflight', 'preflight_job', $jobId, 'Contrôle ' . $job['number'] . ' : ' . $action . ($note ? ' — ' . mb_substr($note, 0, 120) : ''));
    }

    public static function cancel(int $jobId, string $reason): void
    {
        $job = self::job($jobId);
        if (mb_strlen(trim($reason)) < 3) {
            throw new \DomainException('Indiquez le motif de l\'annulation.');
        }
        Database::instance()->update('preflight_jobs', ['status' => 'cancelled', 'decision_note' => trim($reason)], 'id = :id', ['id' => $jobId]);
        self::history($jobId, 'cancelled', 'Dossier annulé : ' . trim($reason));
        AuditLog::log('cancel', 'preflight', 'preflight_job', $jobId, 'Contrôle ' . $job['number'] . ' annulé');
    }

    /** Copie le fichier validé dans les fichiers de l'ordre de production (« artwork »), une seule fois par version. */
    private static function attachToProduction(array $job, array $r): bool
    {
        $db = Database::instance();
        $desc = 'Fichier validé preflight ' . $job['number'] . ' v' . $r['version'];
        if ($db->fetchColumn('SELECT id FROM production_files WHERE production_order_id = ? AND description = ?', [$job['production_order_id'], $desc])) {
            return true;
        }
        $folder = 'production/' . (int) $job['production_order_id'];
        $dir = BASE_PATH . '/storage/uploads/' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        $ext = $r['file_type'] === 'tiff' ? 'tif' : $r['file_type'];
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!@copy(self::path($r['file_path']), $dir . '/' . $name)) {
            return false;
        }
        $db->insert('production_files', [
            'production_order_id' => $job['production_order_id'], 'file_type' => 'artwork', 'original_name' => $r['original_name'],
            'stored_name' => $folder . '/' . $name, 'mime_type' => $r['mime_type'], 'file_size' => $r['file_size'], 'description' => $desc, 'uploaded_by' => Auth::id(),
        ]);
        return true;
    }

    /* ================================================================== Blocage de la production */

    /** Contrôles liés à un ordre de production qui empêchent de lancer la fabrication. */
    public static function blockingJobs(int $productionOrderId): array
    {
        return Database::instance()->fetchAll(
            "SELECT j.id, j.number, j.title, j.status, r.errors_count FROM preflight_jobs j
             JOIN preflight_results r ON r.id = j.current_result_id
             WHERE j.production_order_id = ? AND j.status NOT IN ('approved','cancelled')
               AND (r.errors_count > 0 OR j.status IN ('rejected','correction_requested'))
             ORDER BY j.id",
            [$productionOrderId]
        );
    }

    /**
     * Appelé avant un changement de statut de production : refuse le passage en fabrication (ou au-delà)
     * tant qu'un fichier lié comporte des erreurs bloquantes non validées.
     * @throws \DomainException
     */
    public static function assertProductionAllowed(int $productionOrderId, string $to): void
    {
        if (!in_array($to, self::BLOCKING_FROM, true) || !self::tablesExist()) {
            return;
        }
        if (Settings::get('preflight_block_production', true)) {
            $block = self::blockingJobs($productionOrderId);
            if ($block) {
                $list = implode(', ', array_map(static fn($j) => $j['number'] . ' (' . ($j['errors_count'] > 0 ? $j['errors_count'] . ' erreur(s)' : ($j['status'] === 'rejected' ? 'refusé' : 'correction demandée')) . ')', $block));
                throw new \DomainException('Production bloquée par le contrôle des fichiers : ' . $list . '. Corrigez ou faites valider le fichier (Preflight) avant de lancer la fabrication.');
            }
        }
        if (Settings::get('preflight_require_for_production', false)) {
            $ok = Database::instance()->fetchColumn("SELECT COUNT(*) FROM preflight_jobs WHERE production_order_id = ? AND status = 'approved'", [$productionOrderId]);
            if (!(int) $ok) {
                throw new \DomainException('Production bloquée : aucun fichier validé par le contrôle preflight pour cet ordre.');
            }
        }
    }

    private static function tablesExist(): bool
    {
        static $ok = null;
        return $ok ??= (bool) Database::instance()->fetchColumn("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'preflight_jobs'");
    }

    /* ================================================================== Liens POS */

    /** Valeurs par défaut d'un nouveau contrôle depuis un ordre de production / un devis / un fichier d'ordre. */
    public static function defaults(?int $productionOrderId, ?int $quotationId): array
    {
        $db = Database::instance();
        $d = ['customer_id' => null, 'quotation_id' => $quotationId, 'production_order_id' => $productionOrderId, 'profile_id' => null,
            'expected_w_mm' => null, 'expected_h_mm' => null, 'title' => ''];
        if ($productionOrderId) {
            $o = $db->fetch('SELECT id, customer_id, quotation_id, title FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$productionOrderId]);
            if (!$o) {
                throw new \DomainException('Ordre de production introuvable.');
            }
            $d['customer_id'] = (int) $o['customer_id'];
            $d['quotation_id'] = $o['quotation_id'] ? (int) $o['quotation_id'] : $quotationId;
            $d['title'] = $o['title'];
            $item = $db->fetch('SELECT i.width, i.height, i.dimension_unit, p.preflight_profile_id FROM production_order_items i
                LEFT JOIN products p ON p.id = i.product_id WHERE i.production_order_id = ? ORDER BY (i.width IS NULL), i.id LIMIT 1', [$productionOrderId]);
            if ($item) {
                $d['profile_id'] = $item['preflight_profile_id'] ? (int) $item['preflight_profile_id'] : null;
                if ($item['width'] && $item['height']) {
                    $f = ['mm' => 1, 'cm' => 10, 'm' => 1000][$item['dimension_unit'] ?? 'cm'] ?? 10;
                    $d['expected_w_mm'] = round((float) $item['width'] * $f, 2);
                    $d['expected_h_mm'] = round((float) $item['height'] * $f, 2);
                }
            }
        } elseif ($quotationId) {
            $q = $db->fetch('SELECT id, customer_id, title, number FROM quotations WHERE id = ?', [$quotationId]);
            if (!$q) {
                throw new \DomainException('Devis introuvable.');
            }
            $d['customer_id'] = (int) $q['customer_id'];
            $d['title'] = $q['title'] ?: ('Devis ' . $q['number']);
            $item = $db->fetch('SELECT i.width, i.height, i.dimension_unit, p.preflight_profile_id FROM quotation_items i
                LEFT JOIN products p ON p.id = i.product_id WHERE i.quotation_id = ? ORDER BY (i.width IS NULL), i.id LIMIT 1', [$quotationId]);
            if ($item) {
                $d['profile_id'] = $item['preflight_profile_id'] ? (int) $item['preflight_profile_id'] : null;
                if (!empty($item['width']) && !empty($item['height'])) {
                    $f = ['mm' => 1, 'cm' => 10, 'm' => 1000][$item['dimension_unit'] ?? 'cm'] ?? 10;
                    $d['expected_w_mm'] = round((float) $item['width'] * $f, 2);
                    $d['expected_h_mm'] = round((float) $item['height'] * $f, 2);
                }
            }
        }
        return $d;
    }

    /** Contrôle le fichier « artwork » déjà déposé sur un ordre de production. */
    public static function createFromProductionFile(int $fileId, array $data): int
    {
        $db = Database::instance();
        $f = $db->fetch('SELECT * FROM production_files WHERE id = ? AND production_order_id IS NOT NULL', [$fileId]);
        if (!$f || !preg_match('#^(production|design)/\d+/[a-f0-9]{32}\.[a-z]{2,4}$#', $f['stored_name'])) {
            throw new \DomainException('Fichier introuvable.');
        }
        $src = BASE_PATH . '/storage/uploads/' . $f['stored_name'];
        if (!is_file($src)) {
            throw new \DomainException('Fichier introuvable sur le serveur.');
        }
        $tmp = self::dir() . '/' . bin2hex(random_bytes(8)) . '.tmp';
        copy($src, $tmp);
        $data = self::defaults((int) $f['production_order_id'], null) + $data;
        $data['production_order_id'] = (int) $f['production_order_id'];
        try {
            return self::createJob($data, $tmp, $f['original_name'], 'production_file');
        } finally {
            @unlink($tmp);
        }
    }

    /** Vérifie la cohérence client ↔ devis ↔ ordre de production et convertit les valeurs. */
    private static function normalizeLinks(array $d): array
    {
        $db = Database::instance();
        $int = static fn($v) => ($v = (int) $v) > 0 ? $v : null;
        $num = static fn($v) => is_numeric($v) && (float) $v > 0 ? round(min(100000, (float) $v), 2) : null;
        $out = ['title' => $d['title'] ?? null, 'profile_id' => $int($d['profile_id'] ?? null), 'customer_id' => $int($d['customer_id'] ?? null),
            'quotation_id' => $int($d['quotation_id'] ?? null), 'production_order_id' => $int($d['production_order_id'] ?? null),
            'expected_w_mm' => $num($d['expected_w_mm'] ?? null), 'expected_h_mm' => $num($d['expected_h_mm'] ?? null)];
        if (($out['expected_w_mm'] === null) !== ($out['expected_h_mm'] === null)) {
            throw new \DomainException('Indiquez la largeur ET la hauteur du format fini (ou aucune des deux).');
        }
        if ($out['production_order_id']) {
            $o = $db->fetch('SELECT customer_id, quotation_id FROM production_orders WHERE id = ? AND deleted_at IS NULL', [$out['production_order_id']]);
            if (!$o) {
                throw new \DomainException('Ordre de production introuvable.');
            }
            if ($out['customer_id'] && (int) $o['customer_id'] !== $out['customer_id']) {
                throw new \DomainException('L\'ordre de production appartient à un autre client.');
            }
            $out['customer_id'] = (int) $o['customer_id'];
            $out['quotation_id'] ??= $o['quotation_id'] ? (int) $o['quotation_id'] : null;
        }
        if ($out['quotation_id']) {
            $q = $db->fetch('SELECT customer_id FROM quotations WHERE id = ?', [$out['quotation_id']]);
            if (!$q) {
                throw new \DomainException('Devis introuvable.');
            }
            if ($out['customer_id'] && (int) $q['customer_id'] !== $out['customer_id']) {
                throw new \DomainException('Le devis appartient à un autre client.');
            }
            $out['customer_id'] = (int) $q['customer_id'];
        }
        if ($out['customer_id'] && !$db->fetchColumn('SELECT id FROM customers WHERE id = ?', [$out['customer_id']])) {
            throw new \DomainException('Client introuvable.');
        }
        return $out;
    }

    /* ================================================================== Aperçu, lecture */

    /** Vignette PNG générée par le navigateur (pdf.js), utilisée dans le rapport. */
    public static function savePreview(int $resultId, string $dataUrl): void
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw new \DomainException('Aperçu invalide.');
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) > 3_000_000 || !str_starts_with($bin, "\x89PNG") || !@getimagesizefromstring($bin)) {
            throw new \DomainException('Aperçu invalide.');
        }
        $r = self::result($resultId);
        $rel = $r['preview_path'] ?: self::newRelative('png', true);
        file_put_contents(self::dir() . '/' . $rel, $bin);
        Database::instance()->update('preflight_results', ['preview_path' => $rel], 'id = :id', ['id' => $resultId]);
    }

    public static function job(int $id): array
    {
        $j = Database::instance()->fetch(
            "SELECT j.*, c.full_name AS customer_name, c.company_name, q.number AS quotation_number, po.number AS production_number, po.status AS production_status,
                    p.name AS profile_name, p.code AS profile_code, u.full_name AS approved_by_name, cu.full_name AS created_by_name
             FROM preflight_jobs j
             JOIN preflight_profiles p ON p.id = j.profile_id
             LEFT JOIN customers c ON c.id = j.customer_id
             LEFT JOIN quotations q ON q.id = j.quotation_id
             LEFT JOIN production_orders po ON po.id = j.production_order_id
             LEFT JOIN users u ON u.id = j.approved_by
             LEFT JOIN users cu ON cu.id = j.created_by
             WHERE j.id = ?",
            [$id]
        );
        if (!$j) {
            throw new \DomainException('Contrôle introuvable.');
        }
        return $j;
    }

    public static function result(int $id): array
    {
        $r = Database::instance()->fetch('SELECT r.*, u.full_name AS inspected_by_name FROM preflight_results r LEFT JOIN users u ON u.id = r.inspected_by WHERE r.id = ?', [$id]);
        if (!$r) {
            throw new \DomainException('Version introuvable.');
        }
        return $r;
    }

    public static function issues(int $resultId): array
    {
        $rows = Database::instance()->fetchAll("SELECT * FROM preflight_issues WHERE result_id = ? ORDER BY FIELD(severity,'error','warning','info','pass'), page, id", [$resultId]);
        foreach ($rows as &$r) {
            $r['params'] = $r['params'] ? (json_decode($r['params'], true) ?: []) : [];
        }
        return $rows;
    }

    public static function versions(int $jobId): array
    {
        return Database::instance()->fetchAll('SELECT r.id, r.version, r.origin, r.parent_result_id, r.original_name, r.file_type, r.file_size, r.score, r.status, r.errors_count, r.warnings_count,
            r.inspected_at, r.page_count, r.width_mm, r.height_mm, u.full_name AS inspected_by_name FROM preflight_results r LEFT JOIN users u ON u.id = r.inspected_by WHERE r.job_id = ? ORDER BY r.version DESC', [$jobId]);
    }

    public static function historyRows(int $jobId): array
    {
        return Database::instance()->fetchAll('SELECT h.*, u.full_name AS user_name FROM preflight_history h LEFT JOIN users u ON u.id = h.user_id WHERE h.job_id = ? ORDER BY h.id DESC', [$jobId]);
    }

    public static function corrections(int $jobId): array
    {
        return Database::instance()->fetchAll('SELECT c.*, u.full_name AS user_name, o.version AS output_version FROM preflight_corrections c LEFT JOIN users u ON u.id = c.user_id
            LEFT JOIN preflight_results o ON o.id = c.output_result_id WHERE c.job_id = ? ORDER BY c.id DESC', [$jobId]);
    }

    public static function history(int $jobId, string $action, string $details, ?int $resultId = null): void
    {
        Database::instance()->insert('preflight_history', ['job_id' => $jobId, 'result_id' => $resultId, 'action' => $action,
            'details' => mb_substr($details, 0, 1000), 'user_id' => Auth::id()]);
    }

    /* ================================================================== Profils */

    public static function profiles(bool $activeOnly = true): array
    {
        return Database::instance()->fetchAll('SELECT * FROM preflight_profiles' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY sort_order, name');
    }

    public static function profile(int $id): array
    {
        $db = Database::instance();
        $p = $id ? $db->fetch('SELECT * FROM preflight_profiles WHERE id = ?', [$id]) : null;
        $p ??= $db->fetch('SELECT * FROM preflight_profiles WHERE is_active = 1 ORDER BY is_default DESC, sort_order LIMIT 1');
        if (!$p) {
            throw new \DomainException('Aucun profil de contrôle disponible.');
        }
        return $p;
    }

    private static function snapshot(array $p, array $job): array
    {
        $keep = ['code', 'name', 'min_dpi', 'recommended_dpi', 'bleed_mm', 'safe_mm', 'tolerance_mm', 'color_mode', 'rgb_policy', 'spot_policy', 'font_policy',
            'transparency_policy', 'overprint_policy', 'require_alpha', 'vector_required', 'cut_required', 'cut_spot_name', 'hairline_max_mm', 'min_line_mm', 'max_pages'];
        return array_intersect_key($p, array_flip($keep)) + ['expected_w_mm' => $job['expected_w_mm'], 'expected_h_mm' => $job['expected_h_mm']];
    }

    public static function saveProfile(array $in, ?int $id): int
    {
        $db = Database::instance();
        $pol = static fn($v) => in_array($v, ['ignore', 'warning', 'error'], true) ? $v : 'warning';
        $dec = static fn($v, $max) => is_numeric($v) ? max(0, min($max, round((float) $v, 3))) : null;
        $types = array_values(array_intersect(self::TYPES, (array) ($in['allowed_types'] ?? [])));
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            throw new \DomainException('Le nom du profil est obligatoire.');
        }
        if (!$types) {
            throw new \DomainException('Choisissez au moins un type de fichier accepté.');
        }
        $data = [
            'name' => mb_substr($name, 0, 120), 'process' => mb_substr(preg_replace('/[^a-z_]/', '', (string) ($in['process'] ?? 'digital')) ?: 'digital', 0, 40),
            'description' => mb_substr(trim((string) ($in['description'] ?? '')), 0, 255) ?: null,
            'min_dpi' => max(10, min(4800, (int) ($in['min_dpi'] ?? 150))), 'recommended_dpi' => max(10, min(4800, (int) ($in['recommended_dpi'] ?? 300))),
            'bleed_mm' => $dec($in['bleed_mm'] ?? 0, 100) ?? 0, 'safe_mm' => $dec($in['safe_mm'] ?? 0, 200) ?? 0, 'tolerance_mm' => $dec($in['tolerance_mm'] ?? 1, 50) ?? 1,
            'color_mode' => in_array($in['color_mode'] ?? '', ['cmyk', 'rgb', 'any'], true) ? $in['color_mode'] : 'any',
            'rgb_policy' => $pol($in['rgb_policy'] ?? ''), 'spot_policy' => $pol($in['spot_policy'] ?? ''), 'font_policy' => $pol($in['font_policy'] ?? ''),
            'transparency_policy' => $pol($in['transparency_policy'] ?? ''), 'overprint_policy' => $pol($in['overprint_policy'] ?? ''),
            'require_alpha' => !empty($in['require_alpha']) ? 1 : 0, 'vector_required' => !empty($in['vector_required']) ? 1 : 0, 'cut_required' => !empty($in['cut_required']) ? 1 : 0,
            'cut_spot_name' => mb_substr(trim((string) ($in['cut_spot_name'] ?? 'CutContour')) ?: 'CutContour', 0, 60),
            'hairline_max_mm' => ($in['hairline_max_mm'] ?? '') === '' ? null : $dec($in['hairline_max_mm'], 10),
            'min_line_mm' => ($in['min_line_mm'] ?? '') === '' ? null : $dec($in['min_line_mm'], 10),
            'max_pages' => ($in['max_pages'] ?? '') === '' ? null : max(1, min(9999, (int) $in['max_pages'])),
            'allowed_types' => implode(',', $types), 'max_file_mb' => max(1, min(2000, (int) ($in['max_file_mb'] ?? 100))),
            'is_active' => !empty($in['is_active']) ? 1 : 0, 'sort_order' => (int) ($in['sort_order'] ?? 0),
        ];
        if ($data['recommended_dpi'] < $data['min_dpi']) {
            $data['recommended_dpi'] = $data['min_dpi'];
        }
        $isDefault = !empty($in['is_default']);
        return $db->transaction(static function (Database $db) use ($data, $id, $isDefault, $in): int {
            if ($id) {
                if (!$db->fetchColumn('SELECT id FROM preflight_profiles WHERE id = ?', [$id])) {
                    throw new \DomainException('Profil introuvable.');
                }
                $db->update('preflight_profiles', $data, 'id = :id', ['id' => $id]);
            } else {
                $code = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim((string) ($in['code'] ?? '')))) ?: 'profil_' . bin2hex(random_bytes(3));
                if ($db->fetchColumn('SELECT id FROM preflight_profiles WHERE code = ?', [$code])) {
                    $code .= '_' . bin2hex(random_bytes(2));
                }
                $id = (int) $db->insert('preflight_profiles', $data + ['code' => mb_substr($code, 0, 40)]);
            }
            if ($isDefault) {
                $db->query('UPDATE preflight_profiles SET is_default = (id = ?)', [$id]);
                $db->query('UPDATE preflight_profiles SET is_active = 1 WHERE id = ?', [$id]);
            } elseif (!$db->fetchColumn('SELECT COUNT(*) FROM preflight_profiles WHERE is_default = 1 AND is_active = 1')) {
                $db->query('UPDATE preflight_profiles SET is_default = 1 WHERE id = (SELECT id FROM (SELECT id FROM preflight_profiles WHERE is_active = 1 ORDER BY sort_order LIMIT 1) x)');
            }
            AuditLog::log('update', 'preflight', 'preflight_profile', $id, 'Profil de contrôle « ' . $data['name'] . ' » enregistré');
            return $id;
        });
    }
}
