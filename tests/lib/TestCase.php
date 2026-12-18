<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Database;

/** Échec d'une assertion. */
final class AssertionFailed extends \Exception
{
}

/** Test ignoré (prérequis absent : extension, serveur…). */
final class Skipped extends \Exception
{
}

/**
 * Classe de base des tests : assertions + accès aux données de test.
 * Chaque méthode publique « test… » est un test.
 */
abstract class TestCase
{
    public int $assertions = 0;

    /** Exécuté une fois avant les tests de la classe. */
    public function setUpClass(): void
    {
    }

    /** Exécuté avant chaque test. */
    public function setUp(): void
    {
    }

    /** Exécuté après chaque test, même en cas d'échec. */
    public function tearDown(): void
    {
    }

    protected function db(): Database
    {
        return Database::instance();
    }

    /* ------------------------------------------------------------------
       Assertions
       ------------------------------------------------------------------ */

    protected function assertTrue(mixed $value, string $message = 'La condition devrait être vraie.'): void
    {
        $this->assertions++;
        if ($value !== true) {
            throw new AssertionFailed($message . ' (obtenu : ' . self::export($value) . ')');
        }
    }

    protected function assertFalse(mixed $value, string $message = 'La condition devrait être fausse.'): void
    {
        $this->assertions++;
        if ($value !== false) {
            throw new AssertionFailed($message . ' (obtenu : ' . self::export($value) . ')');
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(($message ? $message . ' — ' : '') . 'attendu ' . self::export($expected) . ', obtenu ' . self::export($actual));
        }
    }

    /** Égalité numérique à 0,005 près (montants en DH). */
    protected function assertMoney(float|int|string $expected, float|int|string|null $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($actual === null || abs((float) $expected - (float) $actual) > 0.005) {
            throw new AssertionFailed(($message ? $message . ' — ' : '') . 'attendu ' . number_format((float) $expected, 2, ',', ' ')
                . ', obtenu ' . ($actual === null ? 'null' : number_format((float) $actual, 2, ',', ' ')));
        }
    }

    protected function assertNotNull(mixed $value, string $message = 'La valeur ne devrait pas être nulle.'): void
    {
        $this->assertions++;
        if ($value === null || $value === false) {
            throw new AssertionFailed($message);
        }
    }

    protected function assertCount(int $expected, array|\Countable $value, string $message = ''): void
    {
        $this->assertSame($expected, count($value), $message ?: 'Nombre d\'éléments');
    }

    protected function assertContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed(($message ? $message . ' — ' : '') . '« ' . $needle . ' » introuvable dans : ' . mb_substr(trim(strip_tags($haystack)), 0, 200));
        }
    }

    protected function assertNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new AssertionFailed(($message ? $message . ' — ' : '') . '« ' . $needle . ' » ne devrait pas apparaître.');
        }
    }

    protected function assertMatches(string $pattern, string $value, string $message = ''): void
    {
        $this->assertions++;
        if (!preg_match($pattern, $value)) {
            throw new AssertionFailed(($message ? $message . ' — ' : '') . self::export($value) . ' ne correspond pas à ' . $pattern);
        }
    }

    /**
     * Vérifie qu'un appel lève une exception (classe et extrait du message facultatif).
     * @return \Throwable l'exception levée
     */
    protected function assertThrows(callable $fn, string $class = \Throwable::class, ?string $messagePart = null): \Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof AssertionFailed) {
                throw $e;
            }
            if (!$e instanceof $class) {
                throw new AssertionFailed('Exception ' . $class . ' attendue, ' . get_class($e) . ' levée : ' . $e->getMessage());
            }
            if ($messagePart !== null && !str_contains(mb_strtolower($e->getMessage()), mb_strtolower($messagePart))) {
                throw new AssertionFailed('Message attendu contenant « ' . $messagePart . ' », obtenu : ' . $e->getMessage());
            }
            return $e;
        }
        $at = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
        throw new AssertionFailed('Une exception ' . $class . ' était attendue, aucune n\'a été levée (ligne ' . ($at['line'] ?? '?') . ').');
    }

    protected function fail(string $message): never
    {
        throw new AssertionFailed($message);
    }

    protected function skip(string $reason): never
    {
        throw new Skipped($reason);
    }

    private static function export(mixed $v): string
    {
        if (is_string($v)) {
            return '« ' . mb_substr($v, 0, 120) . ' »';
        }
        return mb_substr((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 0, 200);
    }
}
