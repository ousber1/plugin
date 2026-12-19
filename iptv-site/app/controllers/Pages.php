<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{DB, Seo, View, Settings, Mailer, RateLimit, Auth, Builder};

/** Public marketing pages, blog, sitemap and robots. */
final class Pages
{
    public static function plans(): array
    {
        return DB::all('SELECT * FROM plans WHERE active = 1 ORDER BY sort, months');
    }

    private static function offerSchema(array $plans): void
    {
        foreach ($plans as $p) {
            Seo::schema([
                '@type' => 'Product', 'name' => setting('site_name') . ' — ' . $p['name'],
                'description' => $p['months'] . '-month streaming subscription, ' . $p['connections'] . ' connection(s), no automatic renewal.',
                'brand' => ['@type' => 'Brand', 'name' => setting('site_name')],
                'offers' => ['@type' => 'Offer', 'price' => number_format((float) $p['price'], 2, '.', ''), 'priceCurrency' => setting('currency', 'USD'), 'availability' => 'https://schema.org/InStock', 'url' => abs_url('pricing')],
            ]);
        }
    }

    private static function faqSchema(?array $lines = null): void
    {
        $items = [];
        foreach ($lines ?? Settings::lines('faq') as [$q, $a]) {
            $items[] = ['@type' => 'Question', 'name' => $q, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a]];
        }
        if ($items) {
            Seo::schema(['@type' => 'FAQPage', 'mainEntity' => $items]);
        }
    }

    public static function home(): void
    {
        $page = DB::one("SELECT * FROM pages WHERE is_home = 1 AND status = 'published' LIMIT 1");
        if ($page && $page['sections']) {
            Seo::set((string) (setting('seo_title') ?: setting('site_name')), (string) setting('seo_description'));
            self::renderPage($page, json_decode((string) $page['sections'], true) ?: []);
            return;
        }
        $plans = self::plans();
        Seo::set((string) setting('site_name'), (string) setting('seo_description'));
        self::offerSchema($plans);
        self::faqSchema();
        View::render('pages/home', ['plans' => $plans, 'posts' => DB::all('SELECT slug, title, excerpt, published_at FROM posts WHERE published = 1 ORDER BY published_at DESC LIMIT 3')]);
    }

    /** Render a builder page (published or, for the editor, a draft). */
    public static function renderPage(array $page, array $sections, bool $editor = false): void
    {
        $plans = self::plans();
        if (!$page['is_home']) {
            Seo::set($page['seo_title'] ?: $page['title'], $page['seo_description'], ['robots' => $page['noindex'] || $editor ? 'noindex,nofollow' : 'index,follow'] + ($page['og_image'] ? ['image' => $page['og_image']] : []));
            Seo::breadcrumbs(['Home' => '', $page['title'] => $page['slug']]);
        }
        foreach ($sections as $s) {
            if (($s['type'] ?? '') === 'plans' && empty($s['hidden'])) {
                self::offerSchema($plans);
                break;
            }
        }
        if ($faq = Builder::faqItems($sections)) {
            self::faqSchema($faq);
        }
        $first = $sections[0] ?? null;
        View::render('pages/builder', [
            'html'      => Builder::render($sections, ['plans' => $plans], $editor),
            'overlay'   => $first && $first['type'] === 'hero' && empty($first['hidden']),
            'editor'    => $editor,
        ]);
    }

    /** Custom builder pages at /{slug}. */
    public static function custom(string $slug): void
    {
        $page = DB::one("SELECT * FROM pages WHERE slug = ? AND status = 'published' AND is_home = 0", [$slug]);
        if (!$page) {
            http_response_code(404);
            Seo::noindex('Page not found');
            View::render('pages/404', []);
            return;
        }
        self::renderPage($page, json_decode((string) $page['sections'], true) ?: []);
    }

    public static function pricing(): void
    {
        $plans = self::plans();
        $min   = $plans ? min(array_map(static fn($p) => (float) $p['price'], $plans)) : 0;
        Seo::set('Pricing & Plans', 'Streaming subscription plans from ' . money($min) . '. 1, 3, 6 and 12 months, instant activation, crypto payments and no automatic renewal.');
        Seo::breadcrumbs(['Home' => '', 'Pricing' => 'pricing']);
        self::offerSchema($plans);
        View::render('pages/pricing', ['plans' => $plans]);
    }

    public static function features(): void
    {
        Seo::set('Features', 'Everything included with every plan: instant activation, all devices, HD and 4K where available, crypto payments and support.');
        Seo::breadcrumbs(['Home' => '', 'Features' => 'features']);
        View::render('pages/features', []);
    }

    public static function devices(): void
    {
        Seo::set('Supported Devices & Setup Guides', 'Set up your subscription on Smart TV, Fire TV, Android, iPhone, iPad, Windows and macOS in a few steps.');
        Seo::breadcrumbs(['Home' => '', 'Devices' => 'devices']);
        View::render('pages/devices', []);
    }

    public static function faq(): void
    {
        Seo::set('Frequently Asked Questions', 'Answers about activation, payments, devices, renewals and support.');
        Seo::breadcrumbs(['Home' => '', 'FAQ' => 'faq']);
        self::faqSchema();
        View::render('pages/faq', []);
    }

    public static function about(): void
    {
        Seo::set('About Us', 'Who we are and how our streaming subscriptions work.');
        Seo::breadcrumbs(['Home' => '', 'About' => 'about']);
        View::render('pages/text', ['title' => 'About ' . setting('site_name'), 'text' => (string) setting('about_text')]);
    }

    public static function contact(): void
    {
        Seo::set('Contact Us', 'Questions about plans, payments or setup? Contact our support team.');
        Seo::breadcrumbs(['Home' => '', 'Contact' => 'contact']);
        View::render('pages/contact', ['user' => Auth::user()]);
    }

    public static function contactSend(): void
    {
        if (post('website') !== '') { // Honeypot.
            redirect('contact');
        }
        if (!RateLimit::hit('contact', 5, 3600)) {
            flash('error', 'Too many messages. Please try again later.');
            redirect('contact');
        }
        $name = mb_substr(post('name'), 0, 80);
        $email = post('email');
        $subject = mb_substr(post('subject'), 0, 190);
        $body = mb_substr(post('message'), 0, 5000);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($body) < 10) {
            flash('error', 'Please fill in your name, a valid email and a message.');
            redirect('contact');
        }
        DB::insert('messages', ['user_id' => Auth::id(), 'name' => $name, 'email' => $email, 'subject' => $subject ?: 'Contact form', 'body' => $body, 'created_at' => now()]);
        if ($to = (string) setting('support_email')) {
            Mailer::send($to, 'New contact message: ' . ($subject ?: 'Contact form'), "From: $name <$email>\n\n$body");
        }
        flash('success', 'Thanks! Your message was sent. We usually reply within a few hours.');
        redirect('contact');
    }

    private static function legal(string $key, string $title, string $path): void
    {
        Seo::set($title, $title . ' for ' . setting('site_name') . ': how our streaming subscriptions, crypto payments and your data are handled.');
        Seo::breadcrumbs(['Home' => '', $title => $path]);
        $text = (string) setting($key);
        if ($text === '') {
            $text = View::partial('pages/legal-' . $key, []);
            View::render('pages/text', ['title' => $title, 'html' => $text]);
            return;
        }
        View::render('pages/text', ['title' => $title, 'text' => $text]);
    }

    public static function terms(): void
    {
        self::legal('terms_text', 'Terms of Service', 'terms');
    }

    public static function privacy(): void
    {
        self::legal('privacy_text', 'Privacy Policy', 'privacy');
    }

    public static function refund(): void
    {
        self::legal('refund_text', 'Refund Policy', 'refund-policy');
    }

    public static function blog(): void
    {
        $page  = max(1, (int) query('page', '1'));
        $posts = DB::all('SELECT slug, title, excerpt, published_at FROM posts WHERE published = 1 ORDER BY published_at DESC LIMIT 12 OFFSET ' . (($page - 1) * 12));
        $total = (int) DB::val('SELECT COUNT(*) FROM posts WHERE published = 1');
        Seo::set('Blog — Guides & News', 'Setup guides, tips and news about streaming on every device.', $page > 1 ? ['robots' => 'noindex,follow'] : []);
        Seo::breadcrumbs(['Home' => '', 'Blog' => 'blog']);
        View::render('pages/blog', ['posts' => $posts, 'page' => $page, 'pages' => max(1, (int) ceil($total / 12))]);
    }

    public static function post(string $slug): void
    {
        $p = DB::one('SELECT * FROM posts WHERE slug = ? AND published = 1', [$slug]);
        if (!$p) {
            http_response_code(404);
            Seo::noindex('Page not found');
            View::render('pages/404', []);
            return;
        }
        Seo::set($p['meta_title'] ?: $p['title'], $p['meta_description'] ?: $p['excerpt'], ['type' => 'article']);
        Seo::breadcrumbs(['Home' => '', 'Blog' => 'blog', $p['title'] => 'blog/' . $p['slug']]);
        Seo::schema(['@type' => 'BlogPosting', 'headline' => $p['title'], 'description' => $p['excerpt'], 'datePublished' => gmdate('c', strtotime($p['published_at'] . ' UTC')), 'dateModified' => gmdate('c', strtotime($p['updated_at'] . ' UTC')), 'mainEntityOfPage' => abs_url('blog/' . $p['slug']), 'author' => ['@type' => 'Organization', 'name' => setting('site_name')], 'publisher' => ['@id' => abs_url('#org')]]);
        View::render('pages/post', ['post' => $p]);
    }

    public static function sitemap(): void
    {
        header('Content-Type: application/xml; charset=UTF-8');
        $urls = [];
        $ov   = Seo::routeOverrides();
        $legal = setting('sitemap_legal', '1') === '1';
        foreach (['' => '1.0', 'pricing' => '0.9', 'features' => '0.8', 'devices' => '0.8', 'faq' => '0.7', 'blog' => '0.7', 'about' => '0.5', 'contact' => '0.5', 'terms' => '0.2', 'privacy' => '0.2', 'refund-policy' => '0.2'] as $path => $prio) {
            if (!empty($ov['/' . $path]['noindex']) || (!$legal && $prio === '0.2')) {
                continue;
            }
            $urls[] = [abs_url($path), null, $prio];
        }
        if (setting('sitemap_pages', '1') === '1') {
            foreach (DB::all("SELECT slug, updated_at FROM pages WHERE status = 'published' AND is_home = 0 AND noindex = 0") as $p) {
                $urls[] = [abs_url($p['slug']), gmdate('Y-m-d', strtotime($p['updated_at'] . ' UTC')), '0.7'];
            }
        }
        if (setting('sitemap_posts', '1') === '1') {
            foreach (DB::all('SELECT slug, updated_at FROM posts WHERE published = 1 AND noindex = 0') as $p) {
                $urls[] = [abs_url('blog/' . $p['slug']), gmdate('Y-m-d', strtotime($p['updated_at'] . ' UTC')), '0.6'];
            }
        }
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$loc, $mod, $prio]) {
            echo '  <url><loc>' . e($loc) . '</loc>' . ($mod ? '<lastmod>' . $mod . '</lastmod>' : '') . '<priority>' . $prio . "</priority></url>\n";
        }
        echo '</urlset>';
    }

    public static function robots(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        $b = base_path();
        $out = "User-agent: *\nDisallow: $b/account\nDisallow: $b/admin\nDisallow: $b/checkout\nDisallow: $b/order\nDisallow: $b/install\nDisallow: $b/webhook\nDisallow: $b/btcpay-connect\nDisallow: $b/a/\nAllow: $b/\n";
        $extra = trim(str_replace("\r", '', (string) setting('robots_extra', '')));
        if ($extra !== '') {
            $out .= "\n" . mb_substr($extra, 0, 5000) . "\n";
        }
        if (setting('robots_block_ai', '0') === '1') {
            foreach (['GPTBot', 'ChatGPT-User', 'CCBot', 'Google-Extended', 'anthropic-ai', 'ClaudeBot', 'Bytespider', 'PerplexityBot'] as $bot) {
                $out .= "\nUser-agent: $bot\nDisallow: /\n";
            }
        }
        echo $out . "\nSitemap: " . abs_url('sitemap.xml') . "\n";
    }

    /** Bing ownership file (filled automatically when Bing Webmaster Tools is connected). */
    public static function bingAuth(): void
    {
        $code = (string) setting('bing_auth_code');
        if ($code === '') {
            self::notFound();
            return;
        }
        header('Content-Type: application/xml; charset=UTF-8');
        echo '<?xml version="1.0"?>' . "\n<users>\n\t<user>" . e($code) . "</user>\n</users>";
    }

    /** IndexNow key file: /{key}.txt */
    public static function indexNowKey(string $key): void
    {
        $k = (string) setting('indexnow_key');
        if ($k === '' || !hash_equals($k, $key)) {
            self::notFound();
            return;
        }
        header('Content-Type: text/plain; charset=UTF-8');
        echo $k;
    }

    private static function notFound(): void
    {
        http_response_code(404);
        Seo::noindex('Page not found');
        View::render('pages/404', []);
    }

    /** Installable app (PWA) manifest. */
    public static function manifest(): void
    {
        if (setting('pwa_on', '0') !== '1') {
            self::notFound();
            return;
        }
        $icon  = (string) setting('pwa_icon');
        $icons = $icon !== '' ? [['src' => abs_url($icon), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'], ['src' => abs_url($icon), 'sizes' => '192x192', 'type' => 'image/png']] : [['src' => abs_url('assets/img/favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml']];
        header('Content-Type: application/manifest+json; charset=UTF-8');
        echo json_encode([
            'name' => (string) (setting('pwa_name') ?: setting('site_name')), 'short_name' => mb_substr((string) (setting('pwa_short') ?: setting('site_name')), 0, 12),
            'start_url' => url('') . '?source=pwa', 'scope' => url(''), 'display' => 'standalone', 'background_color' => (string) setting('pwa_bg', '#0a0e17'),
            'theme_color' => (string) setting('pwa_color', '#0a0e17'), 'description' => (string) setting('seo_description'), 'icons' => $icons,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /** Service worker: caches static assets, shows an offline page; never caches account, admin or checkout pages. */
    public static function serviceWorker(): void
    {
        header('Content-Type: application/javascript; charset=UTF-8');
        header('Cache-Control: no-cache');
        if (setting('pwa_on', '0') !== '1') {
            echo "self.addEventListener('install',function(){self.skipWaiting()});self.addEventListener('activate',function(e){e.waitUntil(caches.keys().then(function(k){return Promise.all(k.map(function(n){return caches.delete(n)}))}).then(function(){return self.registration.unregister()}))});";
            return;
        }
        $v = substr(md5((string) setting('pwa_version', '1') . filemtime(APP_ROOT . '/assets/css/site.css')), 0, 8);
        $base = json_encode(base_path());
        echo "var C='site-$v',B=$base,OFF=B+'/offline';\n";
        echo <<<'JS'
self.addEventListener('install',function(e){e.waitUntil(caches.open(C).then(function(c){return c.addAll([OFF,B+'/assets/css/base.css',B+'/assets/css/site.css'])}).then(function(){return self.skipWaiting()}))});
self.addEventListener('activate',function(e){e.waitUntil(caches.keys().then(function(k){return Promise.all(k.filter(function(n){return n!==C}).map(function(n){return caches.delete(n)}))}).then(function(){return self.clients.claim()}))});
self.addEventListener('fetch',function(e){var r=e.request,u=new URL(r.url);if(r.method!=='GET'||u.origin!==location.origin)return;
var p=u.pathname.slice(B.length);if(/^\/(admin|account|checkout|order|login|register|logout|a\/|webhook|install)/.test(p))return;
if(/^\/(assets|uploads)\//.test(p)){e.respondWith(caches.match(r).then(function(m){return m||fetch(r).then(function(res){if(res.ok){var cp=res.clone();caches.open(C).then(function(c){c.put(r,cp)})}return res})}));return}
if(r.mode==='navigate'){e.respondWith(fetch(r).catch(function(){return caches.match(OFF)}))}});
JS;
    }

    public static function offline(): void
    {
        Seo::noindex('Offline');
        View::render('pages/offline', [], 'auth');
    }

    /** Real recent paid orders for the optional "recent purchases" popups (no names, no emails). */
    public static function recentSales(): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: public, max-age=300');
        if (setting('ux_sales_on', '0') !== '1') {
            echo '[]';
            return;
        }
        $rows = DB::all("SELECT o.paid_at, p.name plan FROM orders o JOIN plans p ON p.id = o.plan_id WHERE o.status = 'paid' AND o.amount > 0 AND o.paid_at > ? ORDER BY o.paid_at DESC LIMIT 8", [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
        echo json_encode(array_map(static fn($r) => ['plan' => $r['plan'], 'ago' => max(60, time() - strtotime($r['paid_at'] . ' UTC'))], $rows));
    }
}
