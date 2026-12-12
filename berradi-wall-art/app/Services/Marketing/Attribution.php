<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;

/**
 * v3.2 first-party campaign attribution (no cookie of its own, no personal data).
 *
 * The traffic source of a visit is read once per browsing session from the landing URL (utm_source / utm_medium /
 * utm_campaign, or the click ids added by Google Ads, Meta, TikTok and Microsoft Ads) or from the referring site
 * (search engines, social networks, other sites). It is kept in the PHP session, counted as one visit per day and
 * source in `campaign_visits` (counts only) and copied on the order when the visitor buys. A later visit through
 * another campaign in the same session replaces it ("last non-direct click").
 */
final class Attribution
{
    public const SESSION_KEY = 'bwa_attr';

    /** referrer host fragment => [source, medium] */
    private const SEARCH = ['google.' => 'google', 'bing.' => 'bing', 'yahoo.' => 'yahoo', 'duckduckgo.' => 'duckduckgo',
        'yandex.' => 'yandex', 'ecosia.' => 'ecosia', 'qwant.' => 'qwant', 'baidu.' => 'baidu'];
    private const SOCIAL = ['facebook.' => 'facebook', 'fb.me' => 'facebook', 'instagram.' => 'instagram', 'tiktok.' => 'tiktok',
        't.co' => 'twitter', 'twitter.' => 'twitter', 'x.com' => 'twitter', 'pinterest.' => 'pinterest', 'linkedin.' => 'linkedin',
        'lnkd.in' => 'linkedin', 'youtube.' => 'youtube', 'snapchat.' => 'snapchat', 'whatsapp.' => 'whatsapp', 'wa.me' => 'whatsapp',
        'telegram.' => 'telegram', 't.me' => 'telegram', 'reddit.' => 'reddit'];
    /** ad click id => [source, medium] */
    private const CLICK_IDS = ['gclid' => ['google', 'cpc'], 'gbraid' => ['google', 'cpc'], 'wbraid' => ['google', 'cpc'],
        'msclkid' => ['bing', 'cpc'], 'ttclid' => ['tiktok', 'cpc'], 'fbclid' => ['facebook', 'social'],
        'twclid' => ['twitter', 'cpc'], 'ScCid' => ['snapchat', 'cpc'], 'epik' => ['pinterest', 'cpc']];

    public const CHANNELS = ['paid_search', 'paid_social', 'organic_search', 'social', 'email', 'referral', 'direct', 'other'];

    /** Reads the source of this request; true when a new visit was counted. */
    public static function capture(Request $request): bool
    {
        if ($request->method() !== 'GET' || self::isBot((string) $request->header('User-Agent', ''))) {
            return false;
        }
        $found = self::detect($request->allQuery(), (string) $request->header('Referer', ''), (string) $request->header('Host', ''));
        $current = Session::get(self::SESSION_KEY);
        if ($found === null) {
            if (is_array($current)) {
                return false;
            }
            $found = ['source' => '(direct)', 'medium' => '(none)', 'campaign' => ''];
        } elseif (is_array($current) && ($current['source'] ?? '') === $found['source'] && ($current['medium'] ?? '') === $found['medium']
            && ($current['campaign'] ?? '') === $found['campaign']) {
            return false; // same campaign again in this session (reload, another page with the same tags)
        }
        $found['landing'] = mb_substr('/' . ltrim($request->path(), '/'), 0, 191);
        Session::put(self::SESSION_KEY, $found);
        if (function_exists('auth_user') && auth_user() !== null) {
            return false; // the team browsing its own shop is not traffic
        }
        try {
            Database::instance()->query(
                'INSERT INTO campaign_visits (visit_date, source, medium, campaign, visits) VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE visits = visits + 1',
                [date('Y-m-d'), $found['source'], $found['medium'], $found['campaign']]
            );
        } catch (\Throwable) {
            return false; // before the v3.2 migration
        }
        return true;
    }

    /**
     * @param array<string,mixed> $query
     * @return array{source:string,medium:string,campaign:string}|null
     */
    public static function detect(array $query, string $referer, string $ownHost): ?array
    {
        $clean = fn ($v, int $max = 100) => is_string($v) ? mb_substr(mb_strtolower(trim(preg_replace('/[^\p{L}\p{N} ._\-\/+()]/u', '', $v) ?? '')), 0, $max) : '';
        $source = $clean($query['utm_source'] ?? '');
        if ($source !== '') {
            $medium = $clean($query['utm_medium'] ?? '');
            return ['source' => $source, 'medium' => $medium !== '' ? $medium : '(none)', 'campaign' => $clean($query['utm_campaign'] ?? '', 150)];
        }
        foreach (self::CLICK_IDS as $param => [$s, $m]) {
            if (is_string($query[$param] ?? null) && $query[$param] !== '') {
                return ['source' => $s, 'medium' => $m, 'campaign' => ''];
            }
        }
        $host = mb_strtolower((string) parse_url($referer, PHP_URL_HOST));
        $own = mb_strtolower(preg_replace('/:\d+$/', '', $ownHost) ?? '');
        if ($host === '' || $host === $own || preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $own)) {
            return null;
        }
        foreach (self::SEARCH as $frag => $name) {
            if (str_contains($host, $frag)) {
                return ['source' => $name, 'medium' => 'organic', 'campaign' => ''];
            }
        }
        foreach (self::SOCIAL as $frag => $name) {
            if (str_ends_with($frag, '.') ? str_contains($host, $frag) : ($host === $frag || str_ends_with($host, '.' . $frag))) {
                return ['source' => $name, 'medium' => 'social', 'campaign' => ''];
            }
        }
        return ['source' => mb_substr(preg_replace('/^(www|m|l|lm)\./', '', $host) ?? $host, 0, 100), 'medium' => 'referral', 'campaign' => ''];
    }

    /** Columns copied on a new storefront order. @return array<string,string|null> */
    public static function forOrder(): array
    {
        $a = Session::get(self::SESSION_KEY);
        if (!is_array($a)) {
            return ['utm_source' => '(direct)', 'utm_medium' => '(none)', 'utm_campaign' => null, 'landing_page' => null];
        }
        return [
            'utm_source' => mb_substr((string) ($a['source'] ?? ''), 0, 100) ?: null,
            'utm_medium' => mb_substr((string) ($a['medium'] ?? ''), 0, 100) ?: null,
            'utm_campaign' => mb_substr((string) ($a['campaign'] ?? ''), 0, 150) ?: null,
            'landing_page' => mb_substr((string) ($a['landing'] ?? ''), 0, 191) ?: null,
        ];
    }

    /** Marketing channel of a source / medium pair (same grouping idea as the common analytics tools). */
    public static function channel(?string $source, ?string $medium): string
    {
        $s = mb_strtolower((string) $source);
        $m = mb_strtolower((string) $medium);
        if ($s === '' || $s === '(direct)') {
            return 'direct';
        }
        $isSearch = in_array($s, self::SEARCH, true);
        $isSocial = in_array($s, self::SOCIAL, true) || in_array($s, ['meta', 'ig', 'fb'], true);
        $paid = (bool) preg_match('/^(cpc|ppc|paid.*|cpm|cpv|display|ads?)$/', $m);
        if ($paid || $m === 'paid_social' || $m === 'paidsocial') {
            return $isSocial || str_contains($m, 'social') ? 'paid_social' : ($isSearch || in_array($m, ['cpc', 'ppc'], true) ? 'paid_search' : 'other');
        }
        if (in_array($m, ['email', 'e-mail', 'newsletter', 'mail'], true)) {
            return 'email';
        }
        if ($m === 'organic' || ($isSearch && $m === '(none)')) {
            return 'organic_search';
        }
        if ($m === 'social' || $isSocial) {
            return 'social';
        }
        if ($m === 'referral') {
            return 'referral';
        }
        return 'other';
    }

    public static function isBot(string $ua): bool
    {
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|pingdom|monitor|curl|wget|python|java\//i', $ua);
    }
}
