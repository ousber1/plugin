<?php
declare(strict_types=1);

/**
 * HO CREATIVE — tâches planifiées (ligne de commande uniquement).
 *
 * cPanel › Tâches Cron, par exemple toutes les 30 minutes :
 *   /usr/local/bin/php /home/UTILISATEUR/public_html/cron.php >/dev/null 2>&1
 *
 * Exécute : échéances (factures, devis, production, maintenance, dépenses, fournisseurs),
 * sauvegarde automatique si due, envoi des notifications par e-mail, nettoyage.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Accès refusé : utilisez l'URL des tâches planifiées affichée dans Sauvegardes & tâches.\n");
}

define('BASE_PATH', __DIR__);
$installed = require BASE_PATH . '/app/bootstrap.php';
if ($installed !== true) {
    fwrite(STDERR, "Logiciel non installé.\n");
    exit(1);
}

$report = App\Services\Scheduler::run('cron');
foreach ($report as $task => $result) {
    echo $task . ' : ' . $result . PHP_EOL;
}
exit(str_contains(implode(' ', $report), 'ERREUR') ? 2 : 0);
