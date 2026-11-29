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

    public function test_new_upload_drops_pages_compiled_from_the_previous_version(): void
    {
        $base = sys_get_temp_dir().'/cg-'.uniqid();
        mkdir($base.'/storage/framework/views', 0777, true);
        mkdir($base.'/bootstrap/cache', 0777, true);
        file_put_contents($base.'/storage/framework/views/old.php', 'compiled v1');
        file_put_contents($base.'/VERSION', 'build-1');

        CacheGuard::checkDeployment($base);
        $this->assertFileDoesNotExist($base.'/storage/framework/views/old.php');

        // Same version: compiled pages are kept.
        file_put_contents($base.'/storage/framework/views/page.php', 'compiled');
        CacheGuard::checkDeployment($base);
        $this->assertFileExists($base.'/storage/framework/views/page.php');

        // New upload: cleared again.
        file_put_contents($base.'/VERSION', 'build-2');
        CacheGuard::checkDeployment($base);
        $this->assertFileDoesNotExist($base.'/storage/framework/views/page.php');
    }
}
