<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuditLog;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;

/**
 * Sauvegardes complètes de la base (et, en option, des fichiers envoyés).
 *
 * Formats produits dans storage/backups (dossier interdit au web) :
 *  - hoc-<type>-AAAAMMJJ-HHMMSS-<aléa>.sql.gz : base seule (gzip si zlib, sinon .sql)
 *  - hoc-<type>-…zip : database.sql + files/storage/uploads/… + files/assets/uploads/…
 * Le nom contient une partie aléatoire et le fichier n'est servi que par BackupController (backups.manage).
 *
 * La restauration rejoue le script (DROP / CREATE / INSERT) après avoir créé une
 * sauvegarde « avant restauration » : on peut toujours revenir en arrière.
 */
final class BackupService
{
    public const MARK = '-- HO CREATIVE — sauvegarde';
    private const ROWS_PER_INSERT = 200;
    private const TYPES = ['manuel' => 'manual', 'auto' => 'automatic', 'avant-restauration' => 'pre_restore', 'import' => 'manual'];
    /** Dossier des sauvegardes (sous-dossier distinct pour les tests automatisés). */
    private static function folder(): string
    {
        return BASE_PATH . '/storage/backups' . (defined('HOC_TESTING') ? '/tests' : '');
    }

    /** Dossiers de fichiers inclus dans une sauvegarde complète (relatifs à BASE_PATH). */
    private const FILE_DIRS = ['storage/uploads', 'assets/uploads'];

    public static function dir(): string
    {
        $dir = self::folder();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \DomainException('Le dossier storage/backups ne peut pas être créé : vérifiez les droits (755).');
        }
        if (!is_writable($dir)) {
            throw new \DomainException('Le dossier storage/backups n\'est pas inscriptible : vérifiez les droits (755).');
        }
        // Protection web doublée (le .htaccess racine bloque déjà storage/)
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        return $dir;
    }

    public static function zipAvailable(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    public static function gzipAvailable(): bool
    {
        return function_exists('gzopen');
    }

    /* ================================================================
       Création
       ================================================================ */

    /**
     * @param string $type manual | automatic | pre_restore
     * @return array{id:int, filename:string, size:int}
     */
    public static function create(string $type = 'manual', bool $withFiles = false, ?string $notes = null): array
    {
        @set_time_limit(0);
        $dir = self::dir();
        $prefix = array_search($type, ['manuel' => 'manual', 'auto' => 'automatic', 'avant-restauration' => 'pre_restore'], true) ?: 'manuel';
        $base = 'hoc-' . $prefix . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4));
        $withFiles = $withFiles && self::zipAvailable();

        $sqlPath = $dir . '/' . $base . '.sql';
        try {
            self::dumpDatabase($sqlPath);
            if ($withFiles) {
                $final = $dir . '/' . $base . '.zip';
                self::zipWithFiles($sqlPath, $final);
                @unlink($sqlPath);
            } elseif (self::gzipAvailable()) {
                $final = $sqlPath . '.gz';
                self::gzip($sqlPath, $final);
                @unlink($sqlPath);
            } else {
                $final = $sqlPath;
            }
        } catch (\Throwable $e) {
            @unlink($sqlPath);
            foreach (['.zip', '.sql.gz'] as $ext) {
                @unlink($dir . '/' . $base . $ext);
            }
            Logger::error('Sauvegarde échouée : ' . $e->getMessage());
            throw new \DomainException('La sauvegarde a échoué : ' . $e->getMessage(), 0, $e);
        }

        $name = basename($final);
        $size = (int) filesize($final);
        $id = Database::instance()->insert('backups', [
            'filename' => $name, 'file_size' => $size, 'checksum' => hash_file('sha256', $final),
            'type' => $type, 'status' => 'success', 'created_by' => Auth::id(),
            'notes' => mb_substr($notes ?? ($withFiles ? 'Base de données + fichiers' : 'Base de données'), 0, 255),
        ]);
        AuditLog::log('backup_create', 'backups', 'backup', $id, 'Sauvegarde créée : ' . $name . ' (' . self::humanSize($size) . ')');
        if ($type !== 'pre_restore') {
            self::prune();
        }
        return ['id' => $id, 'filename' => $name, 'size' => $size];
    }

    /** Script SQL complet : structure (DROP + CREATE) puis données par lots. */
    private static function dumpDatabase(string $path): void
    {
        $pdo = Database::instance()->pdo();
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw new \RuntimeException('Impossible d\'écrire ' . basename($path));
        }
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $schema = (string) ($pdo->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() ?: '');
        fwrite($fh, self::MARK . ' complète du ' . date('d/m/Y H:i:s') . "\n"
            . '-- Logiciel : ' . (string) Settings::get('business_name', 'HO CREATIVE') . ' — schéma ' . $schema . "\n"
            . '-- Serveur : MySQL/MariaDB ' . $version . ', PHP ' . PHP_VERSION . "\n"
            . "-- Restauration : Paramètres › Sauvegardes › Restaurer (ou phpMyAdmin › Importer).\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");

        $tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")
            ->fetchAll(\PDO::FETCH_COLUMN);
        // Lecture non tamponnée : une grande table ne charge pas toute la mémoire
        $buffered = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $tz = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
        $pdo->exec("SET time_zone = '+00:00'"); // dates TIMESTAMP écrites en UTC, relues en UTC à la restauration
        try {
            foreach ($tables as $t) {
                $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '``', $t) . '`')->fetch(\PDO::FETCH_NUM)[1];
                fwrite($fh, "-- --------------------------------------------------------\n-- Table `{$t}`\n"
                    . "DROP TABLE IF EXISTS `{$t}`;\n" . $create . ";\n\n");
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '``', $t) . '`');
                $batch = [];
                $cols = null;
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $cols ??= '`' . implode('`, `', array_keys($row)) . '`';
                    $batch[] = '(' . implode(', ', array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
                    if (count($batch) >= self::ROWS_PER_INSERT) {
                        fwrite($fh, "INSERT INTO `{$t}` ({$cols}) VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                }
                $stmt->closeCursor();
                $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
                if ($batch) {
                    fwrite($fh, "INSERT INTO `{$t}` ({$cols}) VALUES\n" . implode(",\n", $batch) . ";\n");
                }
                fwrite($fh, "\n");
            }
        } finally {
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
            $pdo->prepare('SET time_zone = ?')->execute([$tz]);
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS = 1;\n-- Fin de la sauvegarde\n");
        fclose($fh);
    }

    private static function gzip(string $src, string $dest): void
    {
        $in = fopen($src, 'rb');
        $out = gzopen($dest, 'wb6');
        if (!$in || !$out) {
            throw new \RuntimeException('Compression impossible.');
        }
        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
    }

    private static function zipWithFiles(string $sqlPath, string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Création de l\'archive ZIP impossible.');
        }
        $zip->addFile($sqlPath, 'database.sql');
        foreach (self::FILE_DIRS as $rel) {
            $root = BASE_PATH . '/' . $rel;
            if (!is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                /** @var \SplFileInfo $file */
                if ($file->isFile() && !in_array($file->getFilename(), ['.htaccess', 'index.html'], true)) {
                    $inner = 'files/' . $rel . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    $zip->addFile($file->getPathname(), $inner);
                }
            }
        }
        $zip->setArchiveComment(self::MARK . ' ' . date('c'));
        if (!$zip->close()) {
            throw new \RuntimeException('Écriture de l\'archive ZIP impossible.');
        }
    }

    /* ================================================================
       Historique
       ================================================================ */

    /** Liste des sauvegardes (les fichiers présents mais non référencés sont réintégrés). */
    public static function all(): array
    {
        self::syncFiles();
        $rows = Database::instance()->fetchAll(
            'SELECT b.*, u.full_name FROM backups b LEFT JOIN users u ON u.id = b.created_by ORDER BY b.created_at DESC, b.id DESC'
        );
        foreach ($rows as &$r) {
            $path = self::pathOf($r['filename']);
            $r['exists'] = $path !== null;
            $r['partial'] = str_starts_with($r['filename'], 'remise-a-zero-');
            $r['format'] = str_ends_with($r['filename'], '.zip') ? 'zip' : (str_ends_with($r['filename'], '.gz') ? 'gz' : 'sql');
        }
        return $rows;
    }

    /** Chemin du fichier s'il est valide et présent dans storage/backups. */
    public static function pathOf(string $filename): ?string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{5,185}\.(sql|sql\.gz|zip)$/i', $filename) || str_contains($filename, '..')) {
            return null;
        }
        $path = self::folder() . '/' . $filename;
        return is_file($path) ? $path : null;
    }

    /** Réintègre dans l'historique les fichiers de sauvegarde présents sur le disque (après une restauration, un envoi FTP…). */
    public static function syncFiles(): int
    {
        $dir = self::folder();
        if (!is_dir($dir)) {
            return 0;
        }
        $db = Database::instance();
        $known = array_flip(array_column($db->fetchAll('SELECT filename FROM backups'), 'filename'));
        $n = 0;
        foreach (scandir($dir) ?: [] as $f) {
            if (isset($known[$f]) || self::pathOf($f) === null) {
                continue;
            }
            $type = 'manual';
            if (preg_match('/^hoc-(auto|avant-restauration|manuel|import)-/', $f, $m)) {
                $type = self::TYPES[$m[1]];
            }
            $path = $dir . '/' . $f;
            $db->insert('backups', [
                'filename' => $f, 'file_size' => (int) filesize($path), 'checksum' => hash_file('sha256', $path), 'type' => $type,
                'status' => 'success', 'notes' => 'Fichier retrouvé dans storage/backups', 'created_at' => date('Y-m-d H:i:s', (int) filemtime($path)),
            ]);
            $n++;
        }
        return $n;
    }

    /** Applique la durée de conservation : garde les N plus récentes de chaque type automatique. */
    public static function prune(): int
    {
        $keep = max(1, (int) Settings::get('backup_retention', 10));
        $db = Database::instance();
        $deleted = 0;
        foreach (['automatic', 'pre_restore'] as $type) {
            $old = $db->fetchAll("SELECT id, filename FROM backups WHERE type = ? AND filename LIKE 'hoc-%' ORDER BY created_at DESC, id DESC LIMIT 1000 OFFSET {$keep}", [$type]);
            foreach ($old as $b) {
                self::deleteRow((int) $b['id'], $b['filename']);
                $deleted++;
            }
        }
        return $deleted;
    }

    public static function delete(int $id): string
    {
        $b = Database::instance()->fetch('SELECT id, filename FROM backups WHERE id = ?', [$id]);
        if (!$b) {
            throw new \DomainException('Sauvegarde introuvable.');
        }
        self::deleteRow((int) $b['id'], $b['filename']);
        AuditLog::log('backup_delete', 'backups', 'backup', $id, 'Sauvegarde supprimée : ' . $b['filename']);
        return $b['filename'];
    }

    private static function deleteRow(int $id, string $filename): void
    {
        $path = self::pathOf($filename);
        if ($path !== null) {
            @unlink($path);
        }
        Database::instance()->query('DELETE FROM backups WHERE id = ?', [$id]);
    }

    /** Enregistre une sauvegarde envoyée par l'utilisateur (étape préalable à la restauration). */
    public static function import(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $msg = match ((int) ($file['error'] ?? 4)) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Fichier trop volumineux pour l\'hébergeur (limite upload_max_filesize : ' . ini_get('upload_max_filesize') . ').',
                UPLOAD_ERR_NO_FILE => 'Choisissez un fichier de sauvegarde.',
                default => 'Envoi du fichier interrompu.',
            };
            throw new \DomainException($msg);
        }
        $orig = (string) $file['name'];
        $ext = str_ends_with(strtolower($orig), '.sql.gz') ? 'sql.gz' : strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!in_array($ext, ['sql', 'sql.gz', 'zip'], true)) {
            throw new \DomainException('Format non accepté : envoyez un fichier .sql, .sql.gz ou .zip produit par le logiciel.');
        }
        $name = 'hoc-import-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = self::dir() . '/' . $name;
        if (!move_uploaded_file((string) $file['tmp_name'], $dest)) {
            throw new \DomainException('Enregistrement du fichier impossible.');
        }
        try {
            self::assertBackup($dest);
        } catch (\Throwable $e) {
            @unlink($dest);
            throw $e;
        }
        $id = Database::instance()->insert('backups', [
            'filename' => $name, 'file_size' => (int) filesize($dest), 'checksum' => hash_file('sha256', $dest),
            'type' => 'manual', 'status' => 'success', 'created_by' => Auth::id(),
            'notes' => mb_substr('Importée : ' . $orig, 0, 255),
        ]);
        AuditLog::log('backup_import', 'backups', 'backup', $id, 'Sauvegarde importée : ' . $orig . ' → ' . $name);
        return ['id' => $id, 'filename' => $name];
    }

    /* ================================================================
       Restauration
       ================================================================ */

    /**
     * Restaure une sauvegarde de l'historique. Une sauvegarde « avant restauration » est créée d'abord.
     * @return array{statements:int, files:int, pre_restore:string}
     */
    public static function restore(int $id, bool $restoreFiles): array
    {
        @set_time_limit(0);
        $db = Database::instance();
        $b = $db->fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        if (!$b) {
            throw new \DomainException('Sauvegarde introuvable.');
        }
        if (str_starts_with($b['filename'], 'remise-a-zero-')) {
            throw new \DomainException('Ce fichier ne contient que les données effacées par une remise à zéro : importez-le avec phpMyAdmin, il ne remplace pas la base.');
        }
        $path = self::pathOf($b['filename']);
        if ($path === null) {
            throw new \DomainException('Le fichier de cette sauvegarde est introuvable sur le serveur.');
        }
        if ($b['checksum'] && !hash_equals((string) $b['checksum'], (string) hash_file('sha256', $path))) {
            throw new \DomainException('Fichier altéré (empreinte SHA-256 différente) : restauration refusée.');
        }
        self::assertBackup($path);

        $userId = Auth::id();
        $pre = self::create('pre_restore', false, 'Avant restauration de ' . $b['filename']);

        $tmp = null;
        $sqlSource = $path;
        $isZip = str_ends_with($path, '.zip');
        if ($isZip) {
            $tmp = self::dir() . '/.restore-' . bin2hex(random_bytes(6)) . '.sql';
            self::extractSql($path, $tmp);
            $sqlSource = $tmp;
        }
        $pdo = $db->pdo();
        [$tz, $mode] = $pdo->query('SELECT @@session.time_zone, @@session.sql_mode')->fetch(\PDO::FETCH_NUM);
        $count = 0;
        try {
            $fh = str_ends_with($sqlSource, '.gz') ? gzopen($sqlSource, 'rb') : fopen($sqlSource, 'rb');
            if (!$fh) {
                throw new \RuntimeException('Lecture de la sauvegarde impossible.');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            foreach (self::statements($fh) as $sql) {
                try {
                    $pdo->exec($sql);
                } catch (\PDOException $e) {
                    throw new \RuntimeException('Instruction n° ' . ($count + 1) . ' : ' . $e->getMessage()
                        . '. La base peut être partiellement restaurée : restaurez « ' . $pre['filename'] . ' » pour revenir à l\'état précédent.', 0, $e);
                }
                $count++;
            }
            fclose($fh);
        } finally {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                $pdo->prepare('SET time_zone = ?, sql_mode = ?')->execute([(string) $tz, (string) $mode]);
            } catch (\Throwable) {
                // connexion conservée
            }
            if ($tmp !== null) {
                @unlink($tmp);
            }
        }
        $files = $restoreFiles && $isZip ? self::extractFiles($path) : 0;

        // Base éventuellement plus ancienne : les migrations seront rejouées, l'historique des sauvegardes resynchronisé
        @unlink(BASE_PATH . '/storage/cache/schema.version');
        \App\Core\Migrator::migrate($pdo);
        self::syncFiles();
        $db->query("UPDATE backups SET status = 'restored' WHERE filename = ?", [$b['filename']]);
        AuditLog::log('backup_restore', 'backups', 'backup', null, 'Base restaurée depuis ' . $b['filename'] . ' (' . $count . ' instructions'
            . ($files ? ', ' . $files . ' fichier(s)' : '') . '). Sauvegarde préalable : ' . $pre['filename'], null, null,
            $userId && $db->fetchColumn('SELECT id FROM users WHERE id = ?', [$userId]) ? $userId : null);
        return ['statements' => $count, 'files' => $files, 'pre_restore' => $pre['filename']];
    }

    /** Vérifie que le fichier est bien une sauvegarde complète produite par le logiciel. */
    private static function assertBackup(string $path): void
    {
        $head = '';
        if (str_ends_with($path, '.zip')) {
            if (!self::zipAvailable()) {
                throw new \DomainException('L\'extension PHP zip est absente : impossible de lire une sauvegarde .zip.');
            }
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true || $zip->locateName('database.sql') === false) {
                throw new \DomainException('Archive invalide : database.sql absent.');
            }
            $stream = $zip->getStream('database.sql');
            $head = $stream ? (string) fread($stream, 600) : '';
            $stream && fclose($stream);
            $zip->close();
        } elseif (str_ends_with($path, '.gz')) {
            if (!self::gzipAvailable()) {
                throw new \DomainException('L\'extension PHP zlib est absente : impossible de lire une sauvegarde .gz.');
            }
            $gz = gzopen($path, 'rb');
            $head = $gz ? (string) gzread($gz, 600) : '';
            $gz && gzclose($gz);
        } else {
            $head = (string) file_get_contents($path, false, null, 0, 600);
        }
        if (!str_contains($head, self::MARK . ' complète')) {
            throw new \DomainException('Ce fichier n\'est pas une sauvegarde complète du logiciel (en-tête absent).');
        }
    }

    private static function extractSql(string $zipPath, string $dest): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Ouverture de l\'archive impossible.');
        }
        $in = $zip->getStream('database.sql');
        $out = fopen($dest, 'wb');
        if (!$in || !$out) {
            throw new \RuntimeException('Extraction de database.sql impossible.');
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $zip->close();
    }

    /** Restaure les fichiers (uniquement dans les dossiers d'envoi, chemins contrôlés). */
    private static function extractFiles(string $zipPath): int
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return 0;
        }
        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (!str_starts_with($name, 'files/') || str_ends_with($name, '/') || str_contains($name, '..') || str_contains($name, "\0")) {
                continue;
            }
            $rel = substr($name, 6);
            $allowed = false;
            foreach (self::FILE_DIRS as $d) {
                if (str_starts_with($rel, $d . '/')) {
                    $allowed = true;
                }
            }
            if (!$allowed || preg_match('/\.(php\d?|phtml|phar|htaccess|cgi|pl|sh)$/i', $rel)) {
                continue;
            }
            $dest = BASE_PATH . '/' . $rel;
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) {
                continue;
            }
            $in = $zip->getStream($name);
            $out = @fopen($dest, 'wb');
            if ($in && $out) {
                stream_copy_to_stream($in, $out);
                $n++;
            }
            $in && fclose($in);
            $out && fclose($out);
        }
        $zip->close();
        return $n;
    }

    /**
     * Découpe un script SQL en instructions, en flux (gros fichiers) :
     * chaînes entre apostrophes / guillemets / accents graves, échappements « \ » et commentaires « -- » respectés.
     * @param resource $fh
     * @return \Generator<string>
     */
    public static function statements($fh): \Generator
    {
        // gzopen() renvoie un flux PHP : fread / feof décompressent à la volée
        $read = static fn() => fread($fh, 1 << 20);
        $eof = static fn() => feof($fh);
        $buf = '';
        $quote = null;      // caractère de chaîne ouverte
        $comment = false;   // commentaire « -- » en cours
        $stmt = '';
        while (!$eof()) {
            $chunk = $read();
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buf .= $chunk;
            $len = strlen($buf);
            $i = 0;
            $start = 0;
            while ($i < $len) {
                if ($comment) {
                    $nl = strpos($buf, "\n", $i);
                    if ($nl === false) {
                        $i = $len;
                        $start = $len;
                        break;
                    }
                    $comment = false;
                    $i = $nl + 1;
                    $start = $i;
                    continue;
                }
                if ($quote !== null) {
                    // Saute directement au prochain caractère significatif dans la chaîne
                    $skip = strcspn($buf, $quote . '\\', $i);
                    $i += $skip;
                    if ($i >= $len) {
                        break;
                    }
                    if ($buf[$i] === '\\') {
                        if ($i + 1 >= $len) {
                            break; // échappement coupé par le tampon : on attend la suite
                        }
                        $i += 2;
                        continue;
                    }
                    if ($i + 1 < $len && $buf[$i + 1] === $quote) {
                        $i += 2; // '' doublé
                        continue;
                    }
                    if ($i + 1 >= $len && !$eof()) {
                        break; // impossible de savoir si l'apostrophe est doublée
                    }
                    $quote = null;
                    $i++;
                    continue;
                }
                $skip = strcspn($buf, "'\"`;-", $i);
                $i += $skip;
                if ($i >= $len) {
                    break;
                }
                $c = $buf[$i];
                if ($c === '-') {
                    if ($i + 1 >= $len && !$eof()) {
                        break;
                    }
                    if (($buf[$i + 1] ?? '') === '-' && ($i + 2 >= $len || ctype_space($buf[$i + 2]))) {
                        $stmt .= substr($buf, $start, $i - $start);
                        $comment = true;
                        $i += 2;
                        $start = $i;
                        continue;
                    }
                    $i++;
                    continue;
                }
                if ($c === ';') {
                    $stmt .= substr($buf, $start, $i - $start);
                    $sql = trim($stmt);
                    if ($sql !== '') {
                        yield $sql;
                    }
                    $stmt = '';
                    $i++;
                    $start = $i;
                    continue;
                }
                $quote = $c;
                $i++;
            }
            $stmt .= substr($buf, $start, $i - $start);
            $buf = (string) substr($buf, $i);
        }
        $stmt .= $buf;
        $sql = trim($stmt);
        if ($sql !== '' && !$comment) {
            yield $sql;
        }
    }

    /* ================================================================
       Sauvegarde automatique
       ================================================================ */

    public static function lastAutomatic(): ?string
    {
        $v = Database::instance()->fetchColumn("SELECT MAX(created_at) FROM backups WHERE type = 'automatic' AND status <> 'failed'");
        return $v ? (string) $v : null;
    }

    public static function automaticDue(): bool
    {
        if (!(bool) Settings::get('auto_backup_enabled', false)) {
            return false;
        }
        $last = self::lastAutomatic();
        if ($last === null) {
            return true;
        }
        $hours = Settings::get('auto_backup_frequency', 'daily') === 'weekly' ? 24 * 7 : 24;
        return strtotime($last) <= time() - $hours * 3600 + 900; // marge de 15 min
    }

    public static function humanSize(int|float $bytes): string
    {
        $u = ['o', 'Ko', 'Mo', 'Go'];
        $i = 0;
        while ($bytes >= 1024 && $i < 3) {
            $bytes /= 1024;
            $i++;
        }
        return number_format((float) $bytes, $i ? 1 : 0, ',', ' ') . ' ' . $u[$i];
    }

    /** Espace occupé par les sauvegardes. */
    public static function diskUsage(): int
    {
        $total = 0;
        foreach (scandir(self::folder()) ?: [] as $f) {
            if (preg_match('/\.(sql|gz|zip)$/', $f)) {
                $total += (int) filesize(self::folder() . '/' . $f);
            }
        }
        return $total;
    }
}
