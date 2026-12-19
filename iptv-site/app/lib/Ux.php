<?php
declare(strict_types=1);

namespace App;

/** Visitor-experience tools configured in Admin → User experience. */
final class Ux
{
    public const POPUP_DEFAULT = ['id' => '', 'on' => 0, 'name' => '', 'title' => '', 'text' => '', 'image' => '', 'btn' => '', 'url' => '', 'code' => '',
        'trigger' => 'delay', 'value' => 8, 'pages' => 'all', 'paths' => '', 'device' => 'all', 'days' => 7, 'style' => 'center'];

    public static function popups(): array
    {
        $list = json_decode((string) setting('popups_json', '[]'), true);
        return array_values(array_map(static fn($p) => array_merge(self::POPUP_DEFAULT, (array) $p), is_array($list) ? $list : []));
    }

    public static function consentRequired(): bool
    {
        return setting('cookie_on', '0') === '1' && setting('cookie_block', '1') === '1';
    }

    /** Front-end configuration (only features that are switched on). */
    public static function config(): array
    {
        $path = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
        $c = [];
        if (setting('cookie_on', '0') === '1') {
            $c['cookie'] = ['text' => (string) setting('cookie_text', 'We use cookies to keep you signed in, remember your choices and understand how the site is used.'),
                'link' => Builder::href(Builder::safeUrl((string) setting('cookie_policy', 'privacy'))), 'linkText' => (string) setting('cookie_link_text', 'Privacy policy'),
                'accept' => (string) setting('cookie_accept', 'Accept'), 'reject' => (string) setting('cookie_reject', 'Only necessary'), 'pos' => (string) setting('cookie_pos', 'bottom'), 'v' => (string) setting('cookie_version', '1')];
        }
        $pops = [];
        foreach (self::popups() as $p) {
            if (!$p['on']) {
                continue;
            }
            if ($p['pages'] === 'home' && $path !== '/') {
                continue;
            }
            if ($p['pages'] === 'list') {
                $hit = false;
                foreach (preg_split('/[\r\n,]+/', (string) $p['paths']) as $x) {
                    $x = '/' . trim(trim($x), '/');
                    if ($x !== '/' && ($path === $x || (str_ends_with($x, '*') && str_starts_with($path, rtrim($x, '*')))) || ($x === '/' && $path === '/')) {
                        $hit = true;
                    }
                }
                if (!$hit) {
                    continue;
                }
            }
            $pops[] = ['id' => (string) $p['id'], 'title' => (string) $p['title'], 'text' => (string) $p['text'], 'image' => Builder::img(Builder::safeUrl((string) $p['image'])),
                'btn' => (string) $p['btn'], 'url' => Builder::href(Builder::safeUrl((string) $p['url'])), 'code' => (string) $p['code'], 'trigger' => (string) $p['trigger'],
                'value' => (int) $p['value'], 'device' => (string) $p['device'], 'days' => (int) $p['days'], 'style' => (string) $p['style']];
        }
        if ($pops) {
            $c['popups'] = $pops;
        }
        if (setting('ux_sticky_on', '0') === '1' && setting('ux_sticky_text') !== '' && !Redirects::isProtected($path)) {
            $c['sticky'] = ['text' => (string) setting('ux_sticky_text'), 'btn' => (string) setting('ux_sticky_btn', 'See plans'), 'url' => Builder::href(Builder::safeUrl((string) setting('ux_sticky_url', 'pricing'))), 'mobileOnly' => setting('ux_sticky_mobile', '1') === '1'];
        }
        if (setting('ux_backtop', '1') === '1') {
            $c['backtop'] = 1;
        }
        if (setting('ux_progress', '1') === '1' && str_starts_with($path, '/blog/')) {
            $c['progress'] = 1;
        }
        if (setting('ux_contact_on', '0') === '1') {
            $btns = [];
            $wa = preg_replace('/\D/', '', (string) setting('support_whatsapp'));
            if ($wa !== '') {
                $btns[] = ['k' => 'whatsapp', 'label' => 'WhatsApp', 'url' => 'https://wa.me/' . $wa . (setting('ux_wa_text') ? '?text=' . rawurlencode((string) setting('ux_wa_text')) : '')];
            }
            if (preg_match('#^https://(t\.me|telegram\.me)/#', (string) setting('telegram_url'))) {
                $btns[] = ['k' => 'telegram', 'label' => 'Telegram', 'url' => (string) setting('telegram_url')];
            }
            if (filter_var((string) setting('support_email'), FILTER_VALIDATE_EMAIL)) {
                $btns[] = ['k' => 'email', 'label' => 'Email', 'url' => 'mailto:' . setting('support_email')];
            }
            if ($btns) {
                $c['contact'] = ['label' => (string) setting('ux_contact_label', 'Need help?'), 'buttons' => $btns];
            }
        }
        if (setting('ux_sales_on', '0') === '1') {
            $c['sales'] = ['url' => url('a/recent'), 'text' => (string) setting('ux_sales_text', 'Someone just bought the {plan} plan'), 'every' => max(10, (int) setting('ux_sales_every', '25'))];
        }
        if (setting('pwa_on', '0') === '1') {
            $c['sw'] = url('sw.js');
        } elseif (setting('pwa_was_on', '0') === '1') {
            $c['swOff'] = url('sw.js');
        }
        if ($c) {
            $c['base'] = base_path();
        }
        return $c;
    }
}
