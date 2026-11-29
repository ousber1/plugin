<?php

namespace Tests\Unit;

use App\Support\CacheGuard;
use PHPUnit\Framework\TestCase;

class CacheGuardTest extends TestCase
{
    public function test_stale_caches_from_a_previous_version_are_removed(): void
    {
        $base = sys_get_temp_dir().'/cg-'.uniqid();
        mkdir($base.'/bootstrap/cache', 0777, true);
        mkdir($base.'/routes');
        mkdir($base.'/config');
        file_put_contents($base.'/routes/web.php', '<?php // v1');
        file_put_contents($base.'/config/app.php', '<?php return [];');
        file_put_contents($base.'/bootstrap/cache/routes-v7.php', 'cached');

        // No fingerprint (cache made by an older version) → removed.
        CacheGuard::check($base);
        $this->assertFileDoesNotExist($base.'/bootstrap/cache/routes-v7.php');

        // Fingerprinted cache matching the files → kept.
        file_put_contents($base.'/bootstrap/cache/routes-v7.php', 'cached');
        CacheGuard::stamp($base);
        CacheGuard::check($base);
        $this->assertFileExists($base.'/bootstrap/cache/routes-v7.php');

        // New files uploaded → removed again.
        file_put_contents($base.'/routes/web.php', '<?php // v2');
        CacheGuard::check($base);
        $this->assertFileDoesNotExist($base.'/bootstrap/cache/routes-v7.php');
        $this->assertFileDoesNotExist($base.'/bootstrap/cache/academy-cache.stamp');
    }
}
