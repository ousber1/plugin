<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Langue d'interface (français / arabe) : dictionnaires app/Lang/{fr,ar}.php.
 *
 * L'application est en français ; les modules traduits (Smart imposition) lisent leurs
 * libellés ici. La langue est propre à chaque utilisateur (users.locale) ; un libellé
 * absent du dictionnaire arabe retombe sur le français, puis sur la clé.
 */
final class Lang
{
    public const LOCALES = ['fr' => 'Français', 'ar' => 'العربية'];

    private static ?string $locale = null;
    private static ?int $for = null;
    private static bool $forced = false;
    /** @var array<string, array<string, string>> */
    private static array $dict = [];

    public static function locale(): string
    {
        $id = PHP_SAPI !== 'cli' || defined('HOC_TESTING') ? Auth::id() : null;
        if (self::$locale !== null && (self::$forced || self::$for === $id)) {
            return self::$locale;
        }
        self::$for = $id;
        $locale = 'fr';
        if ($id) {
            try {
                $value = $id ? Database::instance()->fetchColumn('SELECT locale FROM users WHERE id = ?', [$id]) : null;
                $locale = isset(self::LOCALES[(string) $value]) ? (string) $value : 'fr';
            } catch (\Throwable) {
                $locale = 'fr'; // colonne absente avant la migration
            }
        }
        return self::$locale = $locale;
    }

    /** Fixe la langue de la requête (tests, changement de langue). */
    public static function use(?string $locale): void
    {
        self::$locale = $locale !== null && isset(self::LOCALES[$locale]) ? $locale : null;
        self::$forced = self::$locale !== null;
    }

    public static function save(int $userId, string $locale): void
    {
        if (!isset(self::LOCALES[$locale])) {
            throw new \DomainException('Langue non prise en charge.');
        }
        Database::instance()->update('users', ['locale' => $locale], 'id = :id', ['id' => $userId]);
        self::$locale = null;
    }

    public static function dir(): string
    {
        return self::locale() === 'ar' ? 'rtl' : 'ltr';
    }

    /** @return array<string, string> */
    public static function dictionary(?string $locale = null): array
    {
        $locale ??= self::locale();
        if (!isset(self::$dict[$locale])) {
            $file = BASE_PATH . '/app/Lang/' . $locale . '.php';
            $d = is_file($file) ? require $file : [];
            self::$dict[$locale] = is_array($d) ? $d : [];
        }
        return self::$dict[$locale];
    }

    /** Libellés d'un préfixe (ex. « imp. ») pour le JavaScript. */
    public static function prefixed(string $prefix): array
    {
        $out = [];
        foreach (array_merge(self::dictionary('fr'), self::dictionary()) as $k => $v) {
            if (str_starts_with($k, $prefix)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function get(string $key, array $replace = []): string
    {
        $text = self::dictionary()[$key] ?? self::dictionary('fr')[$key] ?? $key;
        foreach ($replace as $k => $v) {
            $text = str_replace('{' . $k . '}', (string) $v, $text);
        }
        return $text;
    }
}
