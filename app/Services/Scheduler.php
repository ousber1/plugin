<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Tâches planifiées : contrôles d'échéances, sauvegarde automatique, envoi des
 * notifications par e-mail et nettoyage.
 *
 * Déclenchement :
 *  - tâche cron cPanel : php /chemin/cron.php (recommandé, toutes les 15 min à 1 h) ;
 *  - ou URL secrète : index.php?route=cron/<jeton> (cron « wget » / service externe) ;
 *  - à défaut, automatiquement lors de la navigation d'un utilisateur connecté (au plus une fois par heure).
 */
final class Scheduler
{
    /** Délai minimal entre deux exécutions « web » (sans cron). */
    private const WEB_INTERVAL = 3600;

    /**
     * Exécute toutes les tâches. Retourne le compte rendu par tâche.
     * @return array<string,string>
     */
    public static function run(string $trigger = 'cron'): array
    {
        @set_time_limit(300);
        $db = Database::instance();
        // Une seule exécution à la fois (cron + navigation simultanés)
        if ((int) $db->pdo()->query("SELECT GET_LOCK('hoc_scheduler', 0)")->fetchColumn() !== 1) {
            return ['verrou' => 'Exécution déjà en cours.'];
        }
        $report = [];
        $started = microtime(true);
        try {
            Settings::set('scheduler_last_run', date('Y-m-d H:i:s') . '|' . $trigger, 'advanced', 'string');
            $tasks = [
                'Factures en retard'          => static fn() => InvoiceService::refreshOverdue(),
                'Devis expirés / à relancer'  => static fn() => QuotationService::refreshExpired(),
                'Production (échéances)'      => static fn() => ProductionService::refreshAlerts(),
                'Maintenance des machines'    => static fn() => MachineService::refreshReminders(),
                'Dépenses récurrentes'        => static fn() => ExpenseService::processRecurring(),
                'Factures fournisseurs dues'  => static fn() => PurchaseService::notifyDue(),
                'Sauvegarde automatique'      => static fn() => BackupService::automaticDue()
                    ? BackupService::create('automatic', (bool) Settings::get('backup_include_files', false), 'Sauvegarde automatique (' . $trigger . ')')['filename']
                    : 'non due',
                'Notifications par e-mail'    => static fn() => NotificationService::sendPendingEmails() . ' envoyée(s)',
                'E-mails aux clients'         => static fn() => CustomerMailService::processPending(),
                'WhatsApp : envois en file'   => static fn() => \App\Services\WhatsApp\WaSender::processQueue(),
                'WhatsApp : webhooks'         => static fn() => \App\Services\WhatsApp\WaWebhook::retryFailed(),
                'WhatsApp : médias reçus'     => static fn() => \App\Services\WhatsApp\WaMedia::downloadPending(30),
                'WhatsApp : automatisations'  => static fn() => \App\Services\WhatsApp\WaAutomation::runScheduled(),
                'IA : tâches en attente'      => static fn() => \App\Services\Ai\AiJobs::processPending(),
                'IA : fichiers temporaires'   => static fn() => \App\Services\Ai\AiDesign::cleanup(),
                'Production numérotée'        => static fn() => \App\Services\Serial\SerialProduction::processQueued(20),
                'BAT : relances et échéances' => static fn() => \App\Services\Proof\ProofNotifier::runDue(),
                'Portail client : relances'   => static fn() => \App\Services\Portal\PortalNotifier::runDue(),
                'QR codes : scans anciens'    => static fn() => \App\Services\Qr\QrScans::purge(),
                'Cartes NFC : abonnements, stats, stock' => static fn() => \App\Services\Nfc\NfcSetup::tablesExist()
                    ? \App\Services\Nfc\NfcProfiles::expireSubscriptions() . ' expiré(s), ' . \App\Services\Nfc\NfcAnalytics::purge() . ' visite(s) purgée(s), ' . \App\Services\Nfc\NfcInventory::lowStockAlerts() . ' alerte(s)'
                    : 'module absent',
                'Nettoyage'                   => static fn() => self::cleanup(),
            ];
            foreach ($tasks as $label => $task) {
                try {
                    $r = $task();
                    $report[$label] = is_string($r) ? $r : (is_int($r) ? (string) $r : 'ok');
                } catch (\Throwable $e) {
                    $report[$label] = 'ERREUR : ' . $e->getMessage();
                    Logger::error('Tâche planifiée « ' . $label . ' » : ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
                }
            }
            $report['Durée'] = number_format(microtime(true) - $started, 2, ',', ' ') . ' s';
            Settings::set('scheduler_last_report', json_encode($report, JSON_UNESCAPED_UNICODE), 'advanced', 'text');
        } finally {
            $db->pdo()->query("SELECT RELEASE_LOCK('hoc_scheduler')");
        }
        return $report;
    }

    /** Dernière exécution : [date, déclencheur] ou null. */
    public static function lastRun(): ?array
    {
        $v = (string) Settings::get('scheduler_last_run', '');
        if ($v === '') {
            return null;
        }
        [$at, $trigger] = array_pad(explode('|', $v, 2), 2, 'cron');
        return ['at' => $at, 'trigger' => $trigger];
    }

    public static function lastReport(): array
    {
        $r = json_decode((string) Settings::get('scheduler_last_report', ''), true);
        return is_array($r) ? $r : [];
    }

    /**
     * Repli sans cron : exécute les tâches après l'envoi de la page, au plus une fois par heure.
     * La session est fermée avant, pour ne pas bloquer la navigation.
     */
    public static function runAfterResponseIfDue(): void
    {
        $last = self::lastRun();
        if ($last !== null && strtotime($last['at']) > time() - self::WEB_INTERVAL) {
            return;
        }
        register_shutdown_function(static function (): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);
            try {
                self::run('web');
            } catch (\Throwable $e) {
                Logger::error('Tâches planifiées (navigation) : ' . $e->getMessage());
            }
        });
    }

    /** Purge : journal d'activité, notifications lues, jetons expirés, fichiers temporaires. */
    public static function cleanup(): string
    {
        $db = Database::instance();
        $out = [];
        $logDays = (int) Settings::get('log_retention_days', 365);
        if ($logDays > 0) {
            $n = $db->query('DELETE FROM activity_logs WHERE created_at < (NOW() - INTERVAL ? DAY) LIMIT 50000', [$logDays])->rowCount();
            $out[] = $n . ' entrée(s) de journal';
        }
        $notifDays = (int) Settings::get('notification_retention_days', 90);
        if ($notifDays > 0) {
            $old = 'created_at < (NOW() - INTERVAL ? DAY)';
            $db->query("DELETE nr FROM notification_reads nr JOIN notifications n ON n.id = nr.notification_id WHERE n.{$old}", [$notifDays]);
            $n = $db->query("DELETE FROM notifications WHERE {$old} LIMIT 50000", [$notifDays])->rowCount();
            $out[] = $n . ' notification(s)';
        }
        try {
            $db->query('DELETE FROM password_resets WHERE expires_at < NOW() - INTERVAL 1 DAY');
        } catch (\Throwable) {
            // table absente sur une ancienne installation
        }
        // Fichiers temporaires de restauration oubliés (> 1 jour)
        foreach (glob(BASE_PATH . '/storage/backups/.restore-*') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
        return $out ? implode(', ', $out) . ' supprimée(s)' : 'rien à purger';
    }

    /** URL secrète à appeler par un cron « wget » ou un service externe. */
    public static function cronUrl(): string
    {
        return url('cron/' . self::token());
    }

    public static function token(): string
    {
        $t = (string) Settings::get('cron_token', '');
        if (!preg_match('/^[a-f0-9]{32,64}$/', $t)) {
            $t = bin2hex(random_bytes(20));
            Settings::set('cron_token', $t, 'advanced', 'string');
        }
        return $t;
    }

    public static function regenerateToken(): string
    {
        $t = bin2hex(random_bytes(20));
        Settings::set('cron_token', $t, 'advanced', 'string');
        return $t;
    }
}
