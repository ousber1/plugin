<?php
declare(strict_types=1);

namespace Tests\Http;

use Tests\Fixtures;
use Tests\Http;
use Tests\TestCase;

/**
 * Affichage mobile et tablette : 19 pages × 2 formats, sans défilement horizontal ni erreur JavaScript.
 * Nécessite Node.js + Playwright (npm i -D playwright && npx playwright install chromium) ; sinon le test est ignoré.
 */
final class MobileLayoutHttpTest extends TestCase
{
    public function testPagesFitPhoneAndTabletScreens(): void
    {
        $node = trim((string) @shell_exec('command -v node 2>/dev/null'));
        if ($node === '' || trim((string) @shell_exec('node -e "require(\'playwright\')" 2>&1; echo $?')) !== '0') {
            $this->skip('Node.js ou Playwright absent (npm i -D playwright)');
        }
        $cmd = escapeshellarg($node) . ' ' . escapeshellarg(BASE_PATH . '/tests/e2e/mobile.js') . ' ' . escapeshellarg(Http::$base)
            . ' t_admin ' . escapeshellarg(Fixtures::PASSWORD) . ' 2>&1';
        $out = (string) shell_exec($cmd);
        $r = json_decode(substr($out, (int) strpos($out, '{')), true);
        if (!is_array($r)) {
            $this->fail('Sortie Playwright illisible : ' . mb_substr($out, 0, 300));
        }
        $this->assertTrue(count($r['pages']) >= 30, 'Pages contrôlées : ' . count($r['pages']));
        if ($r['errors']) {
            $this->fail(count($r['errors']) . " problème(s) d'affichage :\n    - " . implode("\n    - ", array_slice($r['errors'], 0, 15)));
        }
    }

    public function testViewportMetaAndResponsiveAssets(): void
    {
        $h = new Http();
        $h->login('t_cashier');
        foreach (['', 'pos'] as $p) {
            $body = $h->get($p)->body;
            $this->assertContains('name="viewport" content="width=device-width', $body, 'Balise viewport sur /' . $p);
        }
    }
}
