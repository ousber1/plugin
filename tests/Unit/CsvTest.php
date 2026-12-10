<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Csv;
use Tests\TestCase;

/** Exports CSV : format Excel français et protection contre l'injection de formules. */
final class CsvTest extends TestCase
{
    public function testWriteFileFormatAndFormulaInjection(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        $n = Csv::writeFile($path, [
            ['name' => 'Client « A »', 'amount' => '12.50', 'formula' => '=HYPERLINK("http://evil")', 'neg' => '-5', 'at' => '@SUM(A1)'],
        ]);
        $raw = (string) file_get_contents($path);
        @unlink($path);
        $this->assertSame(1, $n);
        $this->assertSame("\xEF\xBB\xBF", substr($raw, 0, 3), 'BOM UTF-8 (Excel)');
        $lines = explode("\n", trim(substr($raw, 3)));
        $this->assertSame('name;amount;formula;neg;at', $lines[0]);
        $this->assertContains('12,50', $lines[1], 'Décimale à virgule');
        $this->assertNotContains(';=HYPERLINK', $lines[1], 'Formule neutralisée');
        $this->assertContains("'=HYPERLINK", $lines[1]);
        $this->assertContains(';-5;', $lines[1], 'Un nombre négatif reste un nombre');
        $this->assertContains("'@SUM", $lines[1]);
    }
}
