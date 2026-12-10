<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Migrator;
use App\Services\BackupService;
use Tests\TestCase;

/** Découpage des scripts SQL (migrations et restauration des sauvegardes). */
final class SqlSplitterTest extends TestCase
{
    private const SQL = "-- commentaire ; ignoré\nINSERT INTO t VALUES ('a;b', 'l''apostrophe');\n"
        . "INSERT INTO t VALUES ('anti\\\\slash \\' ; quote');\n\nUPDATE t SET x = 1;\n";

    public function testMigratorSplit(): void
    {
        $s = Migrator::split(self::SQL);
        $this->assertCount(3, $s);
        $this->assertContains("'a;b'", $s[0]);
        $this->assertContains("l''apostrophe", $s[0]);
    }

    public function testBackupStatementsStreaming(): void
    {
        $fh = fopen('php://memory', 'w+b');
        fwrite($fh, self::SQL);
        rewind($fh);
        $s = iterator_to_array(BackupService::statements($fh), false);
        fclose($fh);
        $this->assertCount(3, $s, 'Instructions : ' . json_encode($s));
        $this->assertContains("\\' ; quote", $s[1], 'Apostrophe échappée par antislash conservée');
        $this->assertSame('UPDATE t SET x = 1', rtrim(trim($s[2]), ';'));
    }

    public function testBackupStatementsGzip(): void
    {
        if (!function_exists('gzopen')) {
            $this->skip('Extension zlib absente');
        }
        $path = tempnam(sys_get_temp_dir(), 'sqlgz');
        $gz = gzopen($path, 'wb');
        // Gros volume : franchit la taille du tampon de lecture (1 Mo)
        for ($i = 0; $i < 30000; $i++) {
            gzwrite($gz, "INSERT INTO t VALUES ({$i}, 'texte ; avec point-virgule {$i}', 'l''a');\n");
        }
        gzclose($gz);
        $fh = gzopen($path, 'rb');
        $n = 0;
        $last = '';
        foreach (BackupService::statements($fh) as $st) {
            $n++;
            $last = $st;
        }
        gzclose($fh);
        @unlink($path);
        $this->assertSame(30000, $n);
        $this->assertContains('29999', $last);
    }
}
