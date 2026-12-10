<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\DocumentNumber;
use App\Core\Request;
use App\Core\Session;
use App\Services\ResetService;

/**
 * État technique de l'installation (base, schéma, séquences, activité).
 */
final class SystemController extends Controller
{
    public function status(): void
    {
        $this->view('system/status', $this->collectStatus() + ['title' => 'État du système']);
    }

    /** Écran de remise à zéro (aperçu des volumes concernés). */
    public function reset(): void
    {
        $this->view('system/reset', [
            'title'   => 'Remise à zéro des données',
            'groups'  => ResetService::GROUPS,
            'counts'  => ResetService::counts(),
            'backups' => $this->db->fetchAll(
                "SELECT b.filename, b.file_size, b.created_at, u.full_name FROM backups b LEFT JOIN users u ON u.id = b.created_by
                  WHERE b.filename LIKE 'remise-a-zero-%' ORDER BY b.id DESC LIMIT 10"
            ),
        ]);
    }

    public function resetRun(): void
    {
        $groups = array_map('strval', (array) Request::post('groups', []));
        if (!$groups) {
            $this->fail('Cochez au moins une catégorie de données à remettre à zéro.', 'system/reset');
        }
        // Accents, casse et espaces ignorés : « Remise à zéro » est accepté
        $typed = strtr(mb_strtoupper(trim(preg_replace('/\s+/u', ' ', Request::string('confirm_text')) ?? ''), 'UTF-8'),
            ['À' => 'A', 'Â' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E']);
        if ($typed !== 'REMISE A ZERO') {
            $this->fail('Confirmation incorrecte : tapez REMISE A ZERO.', 'system/reset');
        }
        $hash = (string) $this->db->fetchColumn('SELECT password_hash FROM users WHERE id = ?', [\App\Core\Auth::id()]);
        if (!password_verify((string) Request::post('password', ''), $hash)) {
            \App\Core\AuditLog::log('data_reset_denied', 'system', null, null, 'Remise à zéro refusée : mot de passe incorrect');
            $this->fail('Mot de passe incorrect : aucune donnée n\'a été supprimée.', 'system/reset');
        }
        @set_time_limit(300);
        try {
            $r = ResetService::run($groups, Request::post('reset_numbering') === '1');
        } catch (\DomainException $e) {
            $this->fail($e->getMessage(), 'system/reset');
        } catch (\Throwable $e) {
            // Erreur technique (droits MySQL, dossier non inscriptible…) : message réel affiché et journalisé, rien n'est validé
            \App\Core\Logger::error('Remise à zéro échouée : ' . $e->getMessage());
            $this->fail('La remise à zéro a échoué et aucune donnée n\'a été supprimée : ' . $e->getMessage(), 'system/reset');
        }
        Session::flash('success', 'Remise à zéro effectuée : ' . number_format(array_sum($r['tables']), 0, ',', ' ')
            . ' ligne(s) supprimée(s) ou remise(s) à 0. Sauvegarde : storage/backups/' . $r['backup']);
        $this->redirect('system/reset');
    }

    /** Contrôles qui expliquent une « Erreur 500 » : fichiers manquants, base non à jour, extensions, droits, journal. */
    private function diagnostics(): array
    {
        $checks = [];
        // 1. Chaque route pointe vers un contrôleur et une méthode présents (détecte un envoi de fichiers incomplet)
        $routes = (string) file_get_contents(BASE_PATH . '/app/routes.php');
        preg_match_all('/^use App\\\\Controllers\\\\(\w+);/m', $routes, $uses);
        $map = [];
        foreach ($uses[1] as $short) {
            $map[$short] = 'App\\Controllers\\' . $short;
        }
        preg_match_all("/\\[(\\w+)::class,\\s*'(\\w+)'\\]/", $routes, $m, PREG_SET_ORDER);
        $missing = [];
        foreach ($m as [, $short, $method]) {
            $class = $map[$short] ?? ('App\\Controllers\\' . $short);
            if (!class_exists($class)) {
                $missing['app/Controllers/' . $short . '.php'] = 'fichier absent';
            } elseif (!method_exists($class, $method)) {
                $missing['app/Controllers/' . $short . '.php'] = 'ancienne version (méthode ' . $method . ' absente)';
            }
        }
        foreach (['app/Views/layouts/app.php', 'app/Views/layouts/pos.php', 'app/Views/partials/drawer.php', 'assets/js/pos.js', 'assets/css/pos.css', 'assets/js/drawer.js'] as $f) {
            if (!is_file(BASE_PATH . '/' . $f)) {
                $missing[$f] = 'fichier absent';
            }
        }
        $checks[] = ['Fichiers du logiciel', !$missing, $missing
            ? count($missing) . ' fichier(s) manquant(s) ou ancien(s) : renvoyez le ZIP complet par-dessus l\'installation.'
            : 'Tous les contrôleurs et méthodes appelés par les routes sont présents.', $missing];
        // 2. Mises à jour de la base
        $done = array_flip($this->db->pdo()->query('SELECT version FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN));
        $pending = array_values(array_diff(array_keys(\App\Core\Migrator::available()), array_keys($done)));
        $migError = \App\Core\Migrator::lastError();
        $checks[] = ['Mises à jour de la base', !$pending && !$migError,
            $migError ? 'Échec : ' . $migError : ($pending ? count($pending) . ' mise(s) à jour en attente.' : 'Base de données à jour.'),
            array_fill_keys($pending, 'en attente')];
        // 3. Extensions PHP
        $ext = [];
        foreach (['pdo_mysql', 'mbstring', 'json', 'fileinfo', 'gd', 'zip', 'intl', 'curl', 'dom'] as $e) {
            if (!extension_loaded($e)) {
                $ext[$e] = in_array($e, ['pdo_mysql', 'mbstring', 'json', 'fileinfo'], true) ? 'obligatoire' : 'recommandée';
            }
        }
        $checks[] = ['Version et extensions PHP', version_compare(PHP_VERSION, '8.1.0', '>=') && !array_filter($ext, static fn($v) => $v === 'obligatoire'),
            'PHP ' . PHP_VERSION . ($ext ? ' — extension(s) absente(s) : ' . implode(', ', array_keys($ext)) : ' — toutes les extensions sont chargées.'), $ext];
        // 4. Dossiers inscriptibles
        $dirs = [];
        foreach (['storage', 'storage/logs', 'storage/cache', 'storage/uploads', 'storage/backups', 'assets/uploads'] as $d) {
            if (is_dir(BASE_PATH . '/' . $d) && !is_writable(BASE_PATH . '/' . $d)) {
                $dirs[$d] = 'non inscriptible (droits 755 requis)';
            }
        }
        $checks[] = ['Droits d\'écriture', !$dirs, $dirs ? 'Certains dossiers ne sont pas inscriptibles.' : 'Les dossiers de stockage sont inscriptibles.', $dirs];

        // 5. Dernières erreurs du journal technique
        $errors = [];
        foreach (array_slice(array_reverse(glob(BASE_PATH . '/storage/logs/app-*.log') ?: []), 0, 2) as $file) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES) ?: [];
            foreach (array_reverse($lines) as $line) {
                if (str_contains($line, '] ERROR:')) {
                    $errors[] = mb_substr(str_replace(BASE_PATH . '/', '', str_replace('\\/', '/', $line)), 0, 400);
                    if (count($errors) >= 15) {
                        break 2;
                    }
                }
            }
        }
        return ['checks' => $checks, 'logErrors' => $errors];
    }

    private function collectStatus(): array
    {
        $dbName = (string) Config::get('db.name');
        $tables = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?',
            [$dbName]
        );
        $counts = [];
        foreach ([
            'users' => 'Utilisateurs', 'roles' => 'Rôles', 'permissions' => 'Permissions',
            'units' => 'Unités', 'taxes' => 'Taux de TVA', 'categories' => 'Catégories',
            'machines' => 'Machines', 'cost_parameters' => 'Paramètres de coûts',
            'document_sequences' => 'Séquences de numérotation', 'customers' => 'Clients',
        ] as $table => $label) {
            $counts[$label] = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM `$table`");
        }
        $sequences = [];
        foreach ($this->db->fetchAll('SELECT doc_type, label FROM document_sequences ORDER BY id') as $s) {
            $sequences[] = ['label' => $s['label'], 'next' => DocumentNumber::preview($s['doc_type'])];
        }
        return $this->diagnostics() + [
            'tables'     => $tables,
            'counts'     => $counts,
            'sequences'  => $sequences,
            'dbVersion'  => (string) $this->db->fetchColumn('SELECT VERSION()'),
            'schema'     => (string) $this->db->fetchColumn('SELECT MAX(version) FROM schema_migrations'),
            'phpVersion' => PHP_VERSION,
            'installedAt'=> (string) Config::get('app.installed_at', ''),
            'lastLogs'   => $this->db->fetchAll(
                'SELECT l.created_at, l.action, l.description, u.full_name
                   FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id
                  ORDER BY l.id DESC LIMIT 8'
            ),
        ];
    }
}
