<?php
declare(strict_types=1);

namespace App;

/**
 * Editable content of the customer portal (Admin → Customer portal).
 * Stored as JSON settings; every value is plain text and escaped on output.
 * Defaults are original placeholder copy — operators replace them with their own.
 */
final class Portal
{
    public const ICONS = ['tv', 'fire', 'android', 'phone', 'apple', 'windows', 'monitor', 'globe', 'play', 'bolt', 'shield', 'sparkle', 'mic', 'star', 'lock', 'clock', 'check', 'chat', 'gift', 'card', 'download', 'shop', 'users', 'grid'];

    public static function defaults(): array
    {
        return [
            'notice' => [
                'on' => '1', 'id' => 'n1', 'title' => 'Pay safely',
                'text' => 'Only pay through the checkout inside this portal. We never ask you to send money to an address shared by email or chat.',
            ],
            'web_player_url' => '',
            'gift_days_valid' => '365',
            'release' => [
                'on' => '1', 'version' => '1.0.0', 'badge' => 'Now available', 'title' => '{site}', 'tagline' => 'Watch on every screen',
                'text' => 'A fast, simple player for live TV, movies and series. Install it once on each device — updates arrive inside the app.',
                'stats' => [['label' => 'Devices', 'value' => 'All'], ['label' => 'Quality', 'value' => 'HD / 4K'], ['label' => 'Updates', 'value' => 'Automatic']],
                'qr_url' => '', 'qr_caption' => 'Scan with your phone to open the install page',
            ],
            'login_note' => [
                'title' => 'Which login do I use?',
                'text' => 'Players ask for the Xtream details (server, username, password) or the M3U link shown in My Accounts. Your website email and password are only for this portal.',
            ],
            'devices' => [
                ['name' => 'Fire TV / Android TV', 'icon' => 'fire', 'subtitle' => 'Install with the Downloader app', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Turn on **Apps from Unknown Sources**: on Fire TV open **Settings → My Fire TV → Developer Options**; on Android TV open **Settings → Apps → Security & restrictions**.\nInstall **Downloader** from the Amazon Appstore or Google Play.\nOpen Downloader and enter the code shown on this page.\nTap **Install** when the download finishes, then sign in with your details from **My Accounts**."],
                ['name' => 'Android Phone', 'icon' => 'android', 'subtitle' => 'Phones and tablets', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Open the download link on your phone.\nAllow the installation when Android asks.\nOpen the app and sign in with your details from **My Accounts**."],
                ['name' => 'macOS', 'icon' => 'apple', 'subtitle' => 'Mac computers', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Download the installer from the link on this page.\nOpen the file and drag the app to **Applications**.\nOpen it and sign in with your details from **My Accounts**."],
                ['name' => 'Windows', 'icon' => 'windows', 'subtitle' => 'Windows 10 and 11', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Download the installer from the link on this page.\nRun it and follow the steps.\nOpen the app and sign in with your details from **My Accounts**."],
                ['name' => 'iPhone / iPad', 'icon' => 'phone', 'subtitle' => 'From the App Store', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Install a compatible IPTV player from the App Store.\nChoose **Xtream Codes** or **M3U** login.\nCopy your details from **My Accounts**."],
                ['name' => 'Apple TV', 'icon' => 'tv', 'subtitle' => 'From the App Store', 'code' => '', 'url' => '', 'store_url' => '', 'prev_label' => '', 'prev_url' => '',
                    'steps' => "Install a compatible IPTV player from the Apple TV App Store.\nChoose **Xtream Codes** login.\nEnter the server, username and password from **My Accounts**."],
            ],
            'available' => 'Works on Fire TV, Android TV, Android phones, macOS, Windows, iPhone, iPad and Apple TV.',
            'whats_new' => [
                ['icon' => 'sparkle', 'title' => 'Cleaner interface', 'text' => 'Bigger artwork, clearer menus and smoother navigation with a remote.'],
                ['icon' => 'mic', 'title' => 'Search by voice', 'text' => 'Find a channel, movie or series by speaking, on devices with a microphone.'],
                ['icon' => 'bolt', 'title' => 'Faster start', 'text' => 'The home screen opens from cache and refreshes in the background.'],
                ['icon' => 'shield', 'title' => 'Safer sign-in', 'text' => 'Login details are stored securely on the device.'],
            ],
            'players_note' => 'Other players use your Xtream details or M3U link from My Accounts — never your website email and password.',
            'players' => [
                ['name' => 'Xtream player', 'abbr' => 'XP', 'url' => '', 'status' => 'Guide coming soon'],
                ['name' => 'M3U player', 'abbr' => 'M3', 'url' => '', 'status' => 'Guide coming soon'],
                ['name' => 'Media center', 'abbr' => 'MC', 'url' => '', 'status' => 'Guide coming soon'],
                ['name' => 'Smart TV app', 'abbr' => 'TV', 'url' => '', 'status' => 'Guide coming soon'],
            ],
            'included_title' => "What's included with every plan",
            'included_sub' => 'Live channels, movies, series and more',
            'included' => [
                ['title' => 'Live channels', 'text' => 'Sports, news, entertainment and international'],
                ['title' => 'Movies & series', 'text' => 'New releases, classics and full seasons'],
                ['title' => 'HD & 4K quality', 'text' => 'Sharp picture where the source allows'],
                ['title' => 'Smooth playback', 'text' => 'Stable servers built for busy evenings'],
                ['title' => 'TV guide (EPG)', 'text' => 'See what is on now and next'],
                ['title' => 'Every device', 'text' => 'Fire TV, Android, iPhone, Smart TV, computers'],
                ['title' => 'Instant activation', 'text' => 'Ready minutes after your payment confirms'],
                ['title' => 'Real support', 'text' => 'Tickets answered by our team'],
                ['title' => 'Catch-up', 'text' => 'Replay recent shows on supported channels'],
            ],
            'secure_title' => 'Secure payment',
            'secure_text' => 'You will be taken to a secure crypto payment page. Your subscription activates automatically once the payment is confirmed. No recurring charges — pay once and enjoy the full period.',
            'guides_title' => 'How to buy crypto',
            'guides' => [
                ['name' => 'Bank card', 'icon' => 'card', 'url' => ''],
                ['name' => 'Crypto exchange', 'icon' => 'shop', 'url' => ''],
                ['name' => 'Crypto wallet app', 'icon' => 'lock', 'url' => ''],
            ],
            'sidebar_ref_on' => '1',
            'sidebar_gift_on' => '1',
        ];
    }

    public static function all(): array
    {
        static $c = null;
        if ($c === null) {
            $saved = json_decode((string) Settings::get('portal_json', ''), true);
            $c = is_array($saved) ? array_replace(self::defaults(), $saved) : self::defaults();
        }
        return $c;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    /** Tiny safe markup for guide steps: escapes everything, then **bold** and → arrows. */
    public static function inline(string $s): string
    {
        $h = e($s);
        return preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $h);
    }

    public static function tokens(string $s): string
    {
        return str_replace('{site}', (string) setting('site_name', 'Our service'), $s);
    }

    /** Only http(s) links or site-relative paths. */
    public static function url(string $u): string
    {
        $u = trim($u);
        if ($u === '') {
            return '';
        }
        if (str_starts_with($u, '/') && !str_starts_with($u, '//')) {
            return $u;
        }
        $p = parse_url($u);
        return is_array($p) && in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) && !empty($p['host']) && !isset($p['user']) ? $u : '';
    }

    /** Sanitise a posted config (from the admin form) against the default shape. */
    public static function clean(array $in): array
    {
        $d   = self::defaults();
        $out = [];
        $txt = static fn($v, int $max = 500) => mb_substr(trim(str_replace("\r", '', (string) $v)), 0, $max);
        $icon = static fn($v) => in_array($v, self::ICONS, true) ? $v : 'tv';
        $rows = static function ($list, array $fields, int $max = 20) {
            $r = [];
            foreach (is_array($list) ? array_values($list) : [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $one = [];
                foreach ($fields as $f => $fn) {
                    $one[$f] = $fn($row[$f] ?? '');
                }
                if (implode('', $one) !== '' && ($one['name'] ?? $one['title'] ?? 'x') !== '') {
                    $r[] = $one;
                }
                if (count($r) >= $max) {
                    break;
                }
            }
            return $r;
        };
        $n = $in['notice'] ?? [];
        $out['notice'] = ['on' => !empty($n['on']) ? '1' : '0', 'title' => $txt($n['title'] ?? '', 120), 'text' => $txt($n['text'] ?? '', 600)];
        $out['notice']['id'] = substr(md5($out['notice']['title'] . $out['notice']['text']), 0, 8);
        $out['web_player_url'] = self::url((string) ($in['web_player_url'] ?? ''));
        $out['gift_days_valid'] = (string) max(7, min(1095, (int) ($in['gift_days_valid'] ?? 365)));
        $r = $in['release'] ?? [];
        $out['release'] = [
            'on' => !empty($r['on']) ? '1' : '0', 'version' => $txt($r['version'] ?? '', 20), 'badge' => $txt($r['badge'] ?? '', 40),
            'title' => $txt($r['title'] ?? '', 80), 'tagline' => $txt($r['tagline'] ?? '', 120), 'text' => $txt($r['text'] ?? '', 600),
            'stats' => $rows($r['stats'] ?? [], ['label' => fn($v) => $txt($v, 30), 'value' => fn($v) => $txt($v, 30)], 3),
            'qr_url' => self::url((string) ($r['qr_url'] ?? '')), 'qr_caption' => $txt($r['qr_caption'] ?? '', 120),
        ];
        $out['login_note'] = ['title' => $txt($in['login_note']['title'] ?? '', 120), 'text' => $txt($in['login_note']['text'] ?? '', 600)];
        $out['devices'] = $rows($in['devices'] ?? [], [
            'name' => fn($v) => $txt($v, 40), 'icon' => $icon, 'subtitle' => fn($v) => $txt($v, 80),
            'code' => fn($v) => preg_replace('/[^A-Za-z0-9-]/', '', $txt($v, 20)), 'url' => fn($v) => self::url((string) $v),
            'store_url' => fn($v) => self::url((string) $v), 'prev_label' => fn($v) => $txt($v, 30), 'prev_url' => fn($v) => self::url((string) $v),
            'steps' => fn($v) => $txt($v, 3000),
        ], 12);
        $out['available'] = $txt($in['available'] ?? '', 300);
        $out['whats_new'] = $rows($in['whats_new'] ?? [], ['icon' => $icon, 'title' => fn($v) => $txt($v, 60), 'text' => fn($v) => $txt($v, 240)], 8);
        $out['players_note'] = $txt($in['players_note'] ?? '', 400);
        $out['players'] = $rows($in['players'] ?? [], ['name' => fn($v) => $txt($v, 40), 'abbr' => fn($v) => mb_strtoupper($txt($v, 3)), 'url' => fn($v) => self::url((string) $v), 'status' => fn($v) => $txt($v, 40)], 12);
        foreach (['included_title' => 80, 'included_sub' => 120, 'secure_title' => 60, 'secure_text' => 600, 'guides_title' => 60] as $k => $m) {
            $out[$k] = $txt($in[$k] ?? '', $m);
        }
        $out['included'] = $rows($in['included'] ?? [], ['title' => fn($v) => $txt($v, 60), 'text' => fn($v) => $txt($v, 120)], 18);
        $out['guides'] = $rows($in['guides'] ?? [], ['name' => fn($v) => $txt($v, 40), 'icon' => $icon, 'url' => fn($v) => self::url((string) $v)], 9);
        $out['sidebar_ref_on'] = !empty($in['sidebar_ref_on']) ? '1' : '0';
        $out['sidebar_gift_on'] = !empty($in['sidebar_gift_on']) ? '1' : '0';
        return array_replace($d, $out);
    }
}
