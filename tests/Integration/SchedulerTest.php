<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\Scheduler;
use Tests\TestCase;

/** Tâches planifiées (cron) : toutes les tâches s'exécutent sans erreur. */
final class SchedulerTest extends TestCase
{
    public function testAllTasksRun(): void
    {
        $report = Scheduler::run('test');
        $this->assertTrue(count($report) >= 9, 'Toutes les tâches sont rapportées');
        foreach ($report as $task => $result) {
            $this->assertFalse(str_starts_with((string) $result, 'ERREUR'), $task . ' : ' . $result);
        }
        $this->assertSame('test', Scheduler::lastRun()['trigger'] ?? null);
        $this->assertMatches('/^[a-f0-9]{40}$/', Scheduler::token(), 'Jeton cron aléatoire');
    }

    public function testCronCliScript(): void
    {
        exec('HOC_TEST_DB=' . escapeshellarg((string) getenv('HOC_TEST_DB')) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/cron.php') . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, 'Code de sortie : ' . implode(' | ', $out));
        $this->assertContains('Durée', implode("\n", $out));
    }
}
