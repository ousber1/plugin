<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\BackupService;
use Tests\Fixtures;
use Tests\TestCase;

/** Sauvegarde complète puis restauration : les données reviennent à l'identique. */
final class BackupTest extends TestCase
{
    public function testBackupAndRestoreRoundTrip(): void
    {
        $marker = Fixtures::customer(['full_name' => 'Avant sauvegarde « é » \'quote\' \\ ; fin']);
        $before = $this->snapshot();
        $b = BackupService::create('manual', false, 'Test automatisé');
        $path = BackupService::pathOf($b['filename']);
        $this->assertNotNull($path, 'Fichier de sauvegarde créé');
        $this->assertContains('/storage/backups/tests/', (string) $path, 'Dossier séparé pendant les tests');
        $this->assertSame(hash_file('sha256', (string) $path), $this->db()->fetchColumn('SELECT checksum FROM backups WHERE id = ?', [$b['id']]));

        // Modifications après la sauvegarde : elles doivent disparaître
        $after = Fixtures::customer(['full_name' => 'Créé après la sauvegarde']);
        $this->db()->query('UPDATE customers SET full_name = ? WHERE id = ?', ['Modifié', $marker]);

        $r = BackupService::restore((int) $b['id'], false);
        $this->assertTrue($r['statements'] > 50, 'Instructions exécutées');
        $this->assertSame(0, (int) $this->db()->fetchColumn('SELECT COUNT(*) FROM customers WHERE id = ?', [$after]));
        $this->assertSame('Avant sauvegarde « é » \'quote\' \\ ; fin', $this->db()->fetchColumn('SELECT full_name FROM customers WHERE id = ?', [$marker]),
            'Caractères spéciaux restaurés à l\'identique');
        $this->assertSame($before, $this->snapshot(), 'Nombre de lignes identique dans chaque table');
        $this->assertNotNull(BackupService::pathOf($r['pre_restore']), 'Sauvegarde de l\'état précédent créée');
    }

    public function testCorruptedBackupIsRefused(): void
    {
        $b = BackupService::create('manual', false, 'Test corruption');
        $path = (string) BackupService::pathOf($b['filename']);
        file_put_contents($path, 'garbage', FILE_APPEND);
        $this->assertThrows(fn() => BackupService::restore((int) $b['id'], false), \DomainException::class);
    }

    public function testRetentionKeepsNewestAutomaticBackups(): void
    {
        \App\Core\Settings::set('backup_retention', 2, 'backup', 'int');
        for ($i = 0; $i < 3; $i++) {
            BackupService::create('automatic', false, 'Rotation ' . $i);
        }
        $this->assertSame(2, (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM backups WHERE type = 'automatic'"));
    }

    public static function cleanup(): void
    {
        foreach (scandir(BASE_PATH . '/storage/backups/tests') ?: [] as $f) {
            if (preg_match('/\.(sql|gz|zip)$/', $f)) {
                @unlink(BASE_PATH . '/storage/backups/tests/' . $f);
            }
        }
    }

    public function setUpClass(): void
    {
        self::cleanup();
        register_shutdown_function([self::class, 'cleanup']);
    }

    /** Nombre de lignes par table (hors journaux qui évoluent pendant l'opération). */
    private function snapshot(): array
    {
        $out = [];
        foreach ($this->db()->fetchAll('SHOW TABLES') as $row) {
            $t = (string) reset($row);
            if (in_array($t, ['activity_logs', 'backups', 'notifications', 'schema_migrations', 'settings'], true)) {
                continue;
            }
            $out[$t] = (int) $this->db()->fetchColumn("SELECT COUNT(*) FROM `{$t}`");
        }
        return $out;
    }
}
