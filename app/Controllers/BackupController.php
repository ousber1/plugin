<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Settings;
use App\Services\BackupService;
use App\Services\Scheduler;

/**
 * Sauvegardes (permission backups.manage) : création, historique, téléchargement,
 * import, restauration, suppression ; tâches planifiées (cron).
 */
final class BackupController extends Controller
{
    public function index(): void
    {
        try {
            BackupService::dir();
            $dirError = null;
        } catch (\DomainException $e) {
            $dirError = $e->getMessage();
        }
        $this->view('backups/index', [
            'title'      => 'Sauvegardes & tâches planifiées',
            'backups'    => BackupService::all(),
            'dirError'   => $dirError,
            'usage'      => BackupService::diskUsage(),
            'zip'        => BackupService::zipAvailable(),
            'gzip'       => BackupService::gzipAvailable(),
            'lastAuto'   => BackupService::lastAutomatic(),
            'autoOn'     => (bool) Settings::get('auto_backup_enabled', false),
            'frequency'  => (string) Settings::get('auto_backup_frequency', 'daily'),
            'retention'  => (int) Settings::get('backup_retention', 10),
            'lastRun'    => Scheduler::lastRun(),
            'lastReport' => Scheduler::lastReport(),
            'cronUrl'    => Scheduler::cronUrl(),
            'cronCmd'    => '/usr/local/bin/php ' . BASE_PATH . '/cron.php',
            'uploadMax'  => (string) ini_get('upload_max_filesize'),
        ]);
    }

    public function store(): void
    {
        try {
            $b = BackupService::create('manual', Request::post('with_files') === '1', trim(Request::string('notes')) ?: null);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'backups');
        }
        Session::flash('success', 'Sauvegarde créée : ' . $b['filename'] . ' (' . BackupService::humanSize($b['size']) . '). Téléchargez-la et conservez une copie hors du serveur.');
        $this->redirect('backups');
    }

    public function download(int $id): void
    {
        $b = $this->db->fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        $path = $b ? BackupService::pathOf($b['filename']) : null;
        if ($path === null) {
            $this->fail('Fichier de sauvegarde introuvable.', 'backups');
        }
        AuditLog::log('backup_download', 'backups', 'backup', $id, 'Sauvegarde téléchargée : ' . $b['filename']);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        @set_time_limit(0);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $b['filename'] . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function delete(int $id): void
    {
        try {
            $name = BackupService::delete($id);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'backups');
        }
        Session::flash('success', 'Sauvegarde supprimée : ' . $name . '.');
        $this->redirect('backups');
    }

    public function import(): void
    {
        try {
            $b = BackupService::import($_FILES['backup_file'] ?? []);
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'backups');
        }
        Session::flash('success', 'Sauvegarde importée (' . $b['filename'] . '). Vous pouvez maintenant la restaurer depuis l\'historique.');
        $this->redirect('backups');
    }

    public function restore(int $id): void
    {
        $typed = mb_strtoupper(trim(Request::string('confirm_text')));
        if ($typed !== 'RESTAURER') {
            $this->fail('Confirmation incorrecte : tapez RESTAURER.', 'backups');
        }
        $hash = (string) $this->db->fetchColumn('SELECT password_hash FROM users WHERE id = ?', [Auth::id()]);
        if (!password_verify((string) Request::post('password', ''), $hash)) {
            AuditLog::log('backup_restore_denied', 'backups', 'backup', $id, 'Restauration refusée : mot de passe incorrect');
            $this->fail('Mot de passe incorrect : rien n\'a été restauré.', 'backups');
        }
        try {
            $r = BackupService::restore($id, Request::post('restore_files') === '1');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'backups');
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Restauration échouée : ' . $e->getMessage());
            $this->fail('La restauration a échoué : ' . $e->getMessage(), 'backups');
        }
        Settings::flush();
        // Le compte courant peut ne pas exister dans la sauvegarde restaurée
        if (!$this->db->fetchColumn('SELECT id FROM users WHERE id = ? AND is_active = 1', [Auth::id()])) {
            Auth::logout();
            Session::start();
            Session::flash('success', 'Base restaurée. Votre compte n\'existait pas dans cette sauvegarde : connectez-vous avec un compte de la sauvegarde.');
            $this->redirect('login');
        }
        Session::flash('success', 'Base restaurée (' . number_format($r['statements'], 0, ',', ' ') . ' instructions'
            . ($r['files'] ? ', ' . $r['files'] . ' fichier(s) restauré(s)' : '') . '). Une sauvegarde de l\'état précédent a été créée : ' . $r['pre_restore'] . '.');
        $this->redirect('backups');
    }

    /** Lance immédiatement les tâches planifiées (test de la configuration). */
    public function runTasks(): void
    {
        $report = Scheduler::run('manuel');
        AuditLog::log('scheduler_run', 'backups', null, null, 'Tâches planifiées lancées manuellement');
        Session::flash('success', 'Tâches planifiées exécutées : ' . implode(' · ', array_map(static fn($k, $v) => $k . ' : ' . $v, array_keys($report), $report)));
        $this->redirect('backups');
    }

    public function regenerateToken(): void
    {
        Scheduler::regenerateToken();
        AuditLog::log('cron_token', 'backups', null, null, 'Jeton de l\'URL des tâches planifiées régénéré');
        Session::flash('success', 'Nouvelle URL générée : mettez à jour votre tâche cron si elle utilise l\'URL.');
        $this->redirect('backups');
    }

    /** URL publique protégée par jeton (cron « wget » / service externe). Réponse en texte brut. */
    public function cron(string $token): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        if (!hash_equals(Scheduler::token(), $token)) {
            http_response_code(403);
            echo "Jeton invalide.\n";
            exit;
        }
        foreach (Scheduler::run('url') as $task => $result) {
            echo $task . ' : ' . $result . "\n";
        }
        exit;
    }
}
