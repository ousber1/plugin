<?php
declare(strict_types=1);

namespace App;

/** Key/value settings stored in the database, with defaults. */
final class Settings
{
    private static ?array $cache = null;

    public static function defaults(): array
    {
        return [
            'site_name'        => 'Nova Stream TV',
            'tagline'          => 'Premium streaming on every screen',
            'logo_path'        => '',
            'currency'         => 'USD',
            'support_email'    => '',
            'support_whatsapp' => '',
            'telegram_url'     => '',
            'accent'           => '#3b82f6',
            'gold'             => '#e7b85b',
            'hero_title'       => 'Your favourite channels and shows, on every screen',
            'hero_subtitle'    => 'One subscription for TV, phone, tablet and computer. Instant activation after payment, no contract and no automatic renewal.',
            'stat_channels'    => '',
            'stat_vod'         => '',
            'stat_quality'     => 'HD / 4K',
            'stat_devices'     => 'All devices',
            'features'         => "Instant activation|Your account is created automatically as soon as your payment is confirmed.\nEvery device|Smart TV, Fire TV, Android, iPhone, iPad, Mac and Windows.\nHD and 4K|Crisp picture where the source supports it, with adaptive streaming.\nNo contract|Pay once for 1, 3, 6 or 12 months. Nothing renews automatically.\nPrivate crypto checkout|Pay with Bitcoin, USDT, Ethereum and more through a secure checkout.\nReal support|Email and messaging support to help you set up any device.",
            'faq'              => "How fast is activation?|Automatic payments activate within minutes after the network confirms your payment. Manual wallet payments are confirmed by our team.\nWhich devices are supported?|Smart TVs, Fire TV, Android TV, Android and iOS phones and tablets, macOS and Windows. See the Devices page for setup guides.\nDoes my plan renew automatically?|No. Every plan is a one-time payment. We remind you before it expires and you choose whether to renew.\nWhich cryptocurrencies can I use?|The checkout lists every coin currently accepted, such as BTC, USDT, ETH and LTC.\nCan I use several devices?|Each plan shows how many connections it includes. You can also buy additional accounts from your dashboard.\nHow do I get help?|Use the contact page or the support links in your dashboard.",
            'devices'          => "Smart TV / Fire TV|tv|Install a compatible IPTV player from your TV's app store, open it and add your playlist using the details from your dashboard.\nAndroid|android|Install a compatible player from Google Play, then sign in with the Xtream details shown in your dashboard.\niPhone / iPad|phone|Install a compatible player from the App Store and add your M3U or Xtream details.\nWindows / macOS|monitor|Use a desktop IPTV player and paste your M3U address from your dashboard.",
            'about_text'       => "We provide simple, reliable streaming subscriptions with instant activation, private crypto payments and friendly support.\n\nEvery plan is a one-time payment with no automatic renewal, and your dashboard shows your account details, expiry date and setup guides in one place.",
            'terms_text'       => '',
            'privacy_text'     => '',
            'refund_text'      => '',
            'seo_title'        => '',
            'seo_description'  => 'Streaming subscriptions with instant activation, crypto payments and support for every device. Plans from 1 to 12 months, no automatic renewal.',
            'seo_keywords'     => '',
            'og_image'         => 'assets/img/og-image.png',
            'google_verify'    => '',
            'analytics_id'     => '',
            // Payments
            'pay_nowpayments'  => '0',
            'nowp_api_key'     => '',
            'nowp_ipn_secret'  => '',
            'nowp_accept'      => 'finished',
            'nowp_coins'       => '',
            'nowp_checked_at'  => '',
            'pay_btcpay'       => '0',
            'btcpay_url'       => '',
            'btcpay_store'     => '',
            'btcpay_api_key'   => '',
            'btcpay_webhook_secret' => '',
            'btcpay_webhook_id' => '',
            'btcpay_pending_key' => '',
            'btcpay_pending_stores' => '',
            'btcpay_connect_state' => '',
            'pay_manual'       => '0',
            'manual_wallets'   => "USDT (TRC20)|\nBitcoin (BTC)|",
            'manual_note'      => 'Send the exact amount, then paste the transaction ID (TXID). Our team confirms the payment and your account activates.',
            // Provisioning (MegaOTT)
            'prov_mode'        => 'manual',
            'megaott_base'     => 'https://megaott.net/api/v1',
            'megaott_token'    => '',
            'megaott_verified' => '0',
            'megaott_country'  => 'ALL',
            'megaott_adult'    => '0',
            'megaott_contact'  => '',
            // Email
            'mail_from'        => '',
            'smtp_host'        => '',
            'smtp_port'        => '587',
            'smtp_user'        => '',
            'smtp_pass'        => '',
            'smtp_secure'      => 'tls',
            'reminder_days'    => '7,3,1',
            'referral_days'    => '30',
            'db_version'       => '1',
            // Appearance
            'theme_font'       => 'Plus Jakarta Sans',
            'theme_bg'         => '#0a0e17',
            'theme_card'       => '#111a2b',
            'theme_radius'     => '14',
            'header_style'     => 'floating',
            'nav_menu'         => "Home|/\nPlans|/#plans\nDevices|/devices\nBlog|/blog\nFAQ|/#faq\nContact|/contact",
            'header_cta_text'  => 'Start watching',
            'header_cta_url'   => '/#plans',
            'footer_about'     => '',
            'footer_menu'      => "Product|Plans & pricing|/pricing\nProduct|Features|/features\nProduct|Devices & apps|/devices\nProduct|Blog|/blog\nSupport|FAQ|/faq\nSupport|Contact support|/contact\nSupport|Sign in|/login\nSupport|Create account|/register\nLegal|Terms of Service|/terms\nLegal|Privacy Policy|/privacy\nLegal|Refund Policy|/refund-policy\nLegal|About us|/about",
            'social_facebook'  => '',
            'social_instagram' => '',
            'social_x'         => '',
            'social_youtube'   => '',
            'social_tiktok'    => '',
            'announce_on'      => '0',
            'announce_text'    => '',
            'announce_url'     => '',
            'announce_color'   => '#7c5cff',
            'chat_on'          => '1',
            'chat_text'        => "Questions? We're here.",
            'chat_url'         => '/contact',
            'custom_css'       => '',
            'head_code'        => '',
            'body_code'        => '',
            // Analytics
            'analytics_enabled'     => '1',
            'analytics_cookies'     => '1',
            'analytics_dnt'         => '1',
            'analytics_exclude_ips' => '',
            'analytics_retention'   => '395',
            'analytics_ip'          => '1',
            'heatmap_on'            => '1',
            // Speed & UX
            'opt_lazy'              => '1',
            'opt_lazy_skip'         => '1',
            'ux_backtop'            => '1',
            'ux_progress'           => '1',
            'cookie_block'          => '1',
        ];
    }

    /** Keys stored encrypted at rest. */
    public const SECRET_KEYS = ['nowp_api_key', 'nowp_ipn_secret', 'btcpay_api_key', 'btcpay_webhook_secret', 'megaott_token', 'smtp_pass', 'btcpay_pending_key', 'gsc_client_secret', 'gsc_refresh', 'gsc_access', 'bing_api_key', 'psi_key'];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = [];
            try {
                foreach (DB::all('SELECT k, v FROM settings') as $r) {
                    $rows[$r['k']] = $r['v'];
                }
            } catch (\Throwable $e) {
                Log::error('Settings load failed: ' . $e->getMessage());
            }
            self::$cache = array_merge(self::defaults(), $rows);
        }
        return self::$cache;
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (!array_key_exists($key, $all)) {
            return $default;
        }
        if (in_array($key, self::SECRET_KEYS, true)) {
            return Crypt::decrypt((string) $all[$key]);
        }
        return $all[$key];
    }

    public static function set(array $values): void
    {
        foreach ($values as $k => $v) {
            if (in_array($k, self::SECRET_KEYS, true)) {
                $v = $v === '' ? '' : Crypt::encrypt((string) $v);
            }
            DB::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, (string) $v]);
        }
        self::$cache = null;
    }

    /** "Title|Text" lines → list of arrays. */
    public static function lines(string $key, int $parts = 2): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', (string) self::get($key, '')) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $out[] = array_pad(array_map('trim', explode('|', $line, $parts)), $parts, '');
        }
        return $out;
    }
}
