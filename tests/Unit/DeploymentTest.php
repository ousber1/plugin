<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/** Fichiers de protection et de déploiement présents dans le paquet (hébergement Apache / LiteSpeed). */
final class DeploymentTest extends TestCase
{
    public function testPrivateFoldersAreDenied(): void
    {
        foreach (['app', 'config', 'database', 'storage', 'docs', 'install/views', 'vendor', 'tests'] as $dir) {
            $file = BASE_PATH . '/' . $dir . '/.htaccess';
            $this->assertTrue(is_file($file), $dir . '/.htaccess présent');
            $this->assertContains('deny', strtolower((string) file_get_contents($file)), $dir . '/.htaccess interdit l\'accès');
        }
    }

    public function testRootHtaccessBlocksSensitiveFiles(): void
    {
        $h = (string) file_get_contents(BASE_PATH . '/.htaccess');
        foreach (['sql', 'log', 'zip', 'gz', 'env'] as $ext) {
            $this->assertContains($ext, $h, 'Extension .' . $ext . ' bloquée');
        }
        $this->assertContains('RewriteEngine On', $h);
        $this->assertContains('ini', $h, 'Fichiers .ini bloqués (.user.ini)');
        $ini = parse_ini_file(BASE_PATH . '/.user.ini');
        $this->assertTrue(is_array($ini) && ($ini['display_errors'] ?? '') === '', '.user.ini valide, display_errors désactivé');
        $this->assertContains('-Indexes', $h, 'Listing des dossiers désactivé');
    }

    public function testCronIsCliOnlyAndEveryPhpFileCompiles(): void
    {
        $this->assertContains("PHP_SAPI !== 'cli'", (string) file_get_contents(BASE_PATH . '/cron.php'));
        $bad = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(BASE_PATH . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php') {
                $out = [];
                exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($f->getPathname()) . ' 2>&1', $out, $code);
                if ($code !== 0) {
                    $bad[] = str_replace(BASE_PATH . '/', '', $f->getPathname());
                }
            }
        }
        $this->assertSame([], $bad, 'Fichiers PHP avec erreur de syntaxe');
    }

    public function testEveryRouteTargetsAnExistingMethod(): void
    {
        preg_match_all('/\[(\w+)::class,\s*\'(\w+)\'\]/', (string) file_get_contents(BASE_PATH . '/app/routes.php'), $m, PREG_SET_ORDER);
        $missing = [];
        foreach ($m as [, $class, $method]) {
            if (!method_exists('App\\Controllers\\' . $class, $method)) {
                $missing[] = $class . '::' . $method;
            }
        }
        $this->assertTrue(count($m) > 200, 'Routes analysées : ' . count($m));
        $this->assertSame([], $missing, 'Méthodes de contrôleur manquantes');
    }
}
