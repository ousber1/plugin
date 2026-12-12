<?php

declare(strict_types=1);

/*
 * HTTP end-to-end tests against a running instance on a FRESH (empty) database:
 * walks the 10-step installer, then exercises storefront, auth, RBAC, settings and security behaviour.
 *
 *   php -S 127.0.0.1:8099 -t public tests/server-router.php   (with no .env / installed.lock)
 *   BWA_HTTP_URL=http://127.0.0.1:8099 BWA_TEST_DB_DATABASE=bwa_install BWA_TEST_DB_USERNAME=u BWA_TEST_DB_PASSWORD=p php tests/http.php
 */

require __DIR__ . '/TestRunner.php';

final class Browser
{
    private string $jar;
    public int $status = 0;
    public string $body = '';
    /** @var array<string,string> */
    public array $headers = [];

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'bwajar');
    }

    /** @param array<string,mixed>|null $post */
    public function request(string $method, string $path, ?array $post = null, array $files = [], array $extraHeaders = []): self
    {
        $ch = curl_init(str_starts_with($path, 'http') ? $path : $this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'BWA-HTTP-Tests',
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => $extraHeaders,
        ]);
        if ($post !== null) {
            $fields = $post;
            foreach ($files as $k => $f) {
                $fields[$k] = new CURLFile($f[0], $f[1], $f[2]);
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $files ? $fields : http_build_query($fields));
        }
        $raw = (string) curl_exec($ch);
        $this->status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $this->headers = [];
        foreach (explode("\r\n", substr($raw, 0, $hsize)) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $this->headers[strtolower(trim($k))] = trim($v);
            }
        }
        $this->body = substr($raw, $hsize);
        return $this;
    }

    /** POST a JSON body (AJAX style) with the CSRF header. @param array<string,mixed> $data */
    public function json(string $path, array $data, ?string $token = null): self
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => (string) json_encode($data), CURLOPT_USERAGENT => 'BWA-HTTP-Tests', CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . ($token ?? $this->token())],
        ]);
        $raw = (string) curl_exec($ch);
        $this->status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $this->body = substr($raw, $hsize);
        return $this;
    }

    /** POST a raw body (signed provider webhooks). @param list<string> $headers */
    public function raw(string $path, string $body, array $headers = []): self
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_USERAGENT => 'BWA-HTTP-Tests', CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        ]);
        $raw = (string) curl_exec($ch);
        $this->status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $this->headers = [];
        foreach (explode("\r\n", substr($raw, 0, $hsize)) as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $this->headers[strtolower(trim($k))] = trim($v);
            }
        }
        $this->body = substr($raw, $hsize);
        return $this;
    }

    /** @return array<string,mixed> */
    public function data(): array
    {
        return (array) json_decode($this->body, true);
    }

    public function get(string $path): self
    {
        return $this->request('GET', $path);
    }

    /** POST with the CSRF token taken from the last page (or from $tokenPage). */
    public function post(string $path, array $data = [], ?string $tokenPage = null, array $files = []): self
    {
        if (!array_key_exists('_token', $data)) {
            if ($tokenPage !== null) {
                $this->get($tokenPage);
            }
            $data['_token'] = $this->token();
        }
        // a browser always sends the page the form came from (validation errors redirect back to it)
        $headers = $tokenPage !== null ? ['Referer: ' . $this->base . $tokenPage] : [];
        return $this->request('POST', $path, $data, $files, $headers);
    }

    /** Add a cookie to this browser's jar (as if set by the site's own JavaScript). */
    public function setCookie(string $name, string $value): void
    {
        $host = (string) parse_url($this->base, PHP_URL_HOST);
        file_put_contents($this->jar, $host . "\tFALSE\t/\tFALSE\t0\t" . $name . "\t" . $value . "\n", FILE_APPEND);
    }

    public function token(): string
    {
        preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $this->body, $m);
        return $m[1] ?? '';
    }

    public function location(): string
    {
        $loc = $this->headers['location'] ?? '';
        return (string) preg_replace('#^https?://[^/]+#', '', $loc);
    }

    public function follow(): self
    {
        $i = 0;
        while (in_array($this->status, [301, 302, 303], true) && $i++ < 5) {
            $this->get($this->location());
        }
        return $this;
    }
}

$base = rtrim((string) (getenv('BWA_HTTP_URL') ?: 'http://127.0.0.1:8099'), '/');
$dbName = (string) getenv('BWA_TEST_DB_DATABASE');
if ($dbName === '') {
    fwrite(STDERR, "BWA_TEST_DB_DATABASE is required (fresh database used by the installer)\n");
    exit(2);
}
$db = [
    'host' => getenv('BWA_TEST_DB_HOST') ?: 'localhost',
    'port' => (string) (getenv('BWA_TEST_DB_PORT') ?: '3306'),
    'name' => $dbName,
    'user' => getenv('BWA_TEST_DB_USERNAME') ?: 'root',
    'pass' => getenv('BWA_TEST_DB_PASSWORD') ?: '',
];
$t = new TestRunner();
$b = new Browser($base);
$adminPass = 'Admin2026!x';

$t->section('Installer (fresh database) — ' . $base);
$t->test('every page redirects to the installer before installation', function (TestRunner $t) use ($b): void {
    $b->get('/');
    $t->equals(302, $b->status);
    $t->equals('/install', $b->location());
    $b->get('/admin/login');
    $t->equals('/install', $b->location());
});
$t->test('step 1 welcome → choose Arabic → RTL installer', function (TestRunner $t) use ($b): void {
    $b->get('/install')->follow();
    $t->equals(200, $b->status);
    $t->contains('Assistant d’installation', $b->body);
    $b->post('/install/1', ['locale' => 'ar']);
    $t->equals('/install/2', $b->location());
    $b->get('/install/2');
    $t->contains('dir="rtl"', $b->body);
    $t->contains('bootstrap.rtl.min.css', $b->body);
    $b->post('/install/1', ['locale' => 'fr'], '/install/1');
});
$t->test('cannot skip ahead to later steps', function (TestRunner $t) use ($b): void {
    $b->get('/install/8');
    $t->equals(302, $b->status);
    $t->equals('/install/2', $b->location());
});
$t->test('steps 2-3 server, extensions & permission checks pass', function (TestRunner $t) use ($b): void {
    $b->get('/install/2');
    $t->contains(PHP_VERSION, $b->body, 'real PHP version shown');
    $b->post('/install/2');
    $t->equals('/install/3', $b->location());
    $b->get('/install/3');
    $t->contains('pdo_mysql', $b->body);
    $b->post('/install/3');
    $t->equals('/install/4', $b->location());
});
$t->test('step 4-5 wrong DB credentials are reported, then the correct ones pass', function (TestRunner $t) use ($b, $db, $base): void {
    $b->post('/install/4', ['db_host' => $db['host'], 'db_port' => $db['port'], 'db_database' => $db['name'], 'db_username' => $db['user'], 'db_password' => 'wrong-password', 'app_url' => $base], '/install/4');
    $b->get('/install/5');
    $t->contains('Connexion impossible', $b->body);
    $t->assert(!str_contains($b->body, 'wrong-password'), 'password never echoed');
    $b->post('/install/5');
    $t->equals('/install/5', $b->location(), 'cannot continue');
    $b->post('/install/4', ['db_host' => $db['host'], 'db_port' => $db['port'], 'db_database' => $db['name'], 'db_username' => $db['user'], 'db_password' => $db['pass'], 'app_url' => $base], '/install/4');
    $b->get('/install/5');
    $t->contains('Connexion réussie', $b->body);
    $b->post('/install/5');
    $t->equals('/install/6', $b->location());
});
$t->test('step 4 validation errors keep the user on the form', function (TestRunner $t) use ($b): void {
    $b->post('/install/4', ['db_host' => 'bad host!', 'db_port' => 'abc', 'db_database' => '', 'db_username' => '', 'app_url' => 'nope'], '/install/4');
    $t->equals(302, $b->status);
    $b->get('/install/4');
    $t->contains('is-invalid', $b->body);
});
$t->test('step 6 creates .env, tables and seed data', function (TestRunner $t) use ($b, $db, $base): void {
    // restore valid credentials after the validation test
    $b->post('/install/4', ['db_host' => $db['host'], 'db_port' => $db['port'], 'db_database' => $db['name'], 'db_username' => $db['user'], 'db_password' => $db['pass'], 'app_url' => $base], '/install/4');
    $b->post('/install/5', [], '/install/5');
    $b->post('/install/6', [], '/install/6');
    $t->equals('/install/6', $b->location());
    $b->get('/install/6');
    $t->contains('Migrated: 2026_01_01_000008_marketing_content', $b->body);
    $t->contains('Seeded: 06_print_options', $b->body);
    $t->contains('/install/7', $b->body);
});
$t->test('step 7 company settings with logo upload', function (TestRunner $t) use ($b): void {
    $img = imagecreatetruecolor(300, 120);
    imagefill($img, 0, 0, imagecolorallocate($img, 23, 23, 23));
    $logo = tempnam(sys_get_temp_dir(), 'logo') . '.png';
    imagepng($img, $logo);
    $b->post('/install/7', [
        'company_name' => 'BERRADI WALL ART', 'company_email' => 'contact@berradi.test', 'company_phone' => '+212 5 22 00 00 00',
        'company_whatsapp' => '+212 6 61 00 00 00', 'company_address' => '12 Rue Exemple', 'company_city' => 'Casablanca',
        'currency_code' => 'MAD', 'currency_symbol' => 'DH', 'default_language' => 'fr', 'tax_default_rate' => '20',
        'invoice_prefix' => 'FAC', 'quotation_prefix' => 'DEV', 'order_prefix' => 'BWA', 'shipping_flat_rate' => '40.00', 'shipping_free_threshold' => '1000.00',
    ], '/install/7', ['company_logo' => [$logo, 'image/png', 'logo.png']]);
    $t->equals('/install/8', $b->location());
});
$t->test('step 8 rejects weak password, then creates the super admin', function (TestRunner $t) use ($b, $adminPass): void {
    $b->post('/install/8', ['name' => 'Owner', 'email' => 'owner@berradi.test', 'password' => 'short', 'password_confirmation' => 'short'], '/install/8');
    $t->equals('/install/8', $b->location());
    $b->post('/install/8', ['name' => 'Owner Berradi', 'email' => 'owner@berradi.test', 'password' => $adminPass, 'password_confirmation' => $adminPass], '/install/8');
    $t->equals('/install/9', $b->location());
});
$t->test('step 9-10 finish (with demo catalogue) locks the installer permanently', function (TestRunner $t) use ($b): void {
    $b->get('/install/9');
    $t->contains('cron:run', $b->body);
    $t->contains('name="install_demo"', $b->body);
    $b->post('/install/9', ['install_demo' => '1']);
    $t->equals(200, $b->status);
    $t->contains('verrouillé de façon permanente', $b->body);
    $t->contains('19 produits', $b->body, 'demo installed');
    $b->get('/install/1');
    $t->equals(404, $b->status, 'installer locked');
    $b->get('/install');
    $t->equals(404, $b->status);
});

$t->section('Storefront, languages & security headers');
$t->test('home page renders in French (LTR) with real categories', function (TestRunner $t) use ($b): void {
    $b->get('/');
    $t->equals(200, $b->status);
    $t->contains('<html lang="fr" dir="ltr">', $b->body);
    $t->contains('Transformez vos souvenirs', $b->body);
    $t->contains('Calligraphie arabe', $b->body);
    $t->contains('wa.me/212661000000', $b->body, 'WhatsApp click-to-chat');
    $t->contains('/uploads/branding/', $b->body, 'uploaded logo used');
});
$t->test('language switch to Arabic gives RTL layout and Arabic content', function (TestRunner $t) use ($b): void {
    $b->get('/lang/ar');
    $t->equals(302, $b->status);
    $b->get('/');
    $t->contains('<html lang="ar" dir="rtl">', $b->body);
    $t->contains('حوّل ذكرياتك', $b->body);
    $t->contains('الخط العربي', $b->body);
    $t->contains('bootstrap.rtl.min.css', $b->body);
    $b->get('/lang/fr');
});
$t->test('security headers are sent', function (TestRunner $t) use ($b): void {
    $b->get('/');
    $t->equals('nosniff', $b->headers['x-content-type-options'] ?? '');
    $t->equals('SAMEORIGIN', $b->headers['x-frame-options'] ?? '');
    $t->contains("script-src 'self'", $b->headers['content-security-policy'] ?? '');
    $t->equals('strict-origin-when-cross-origin', $b->headers['referrer-policy'] ?? '');
});
$t->test('session cookie is HttpOnly + SameSite', function (TestRunner $t) use ($base): void {
    $c = new Browser($base);
    $c->get('/');
    $cookie = $c->headers['set-cookie'] ?? '';
    $t->contains('bwa_session=', $cookie);
    $t->contains('HttpOnly', $cookie);
    $t->contains('SameSite=Lax', $cookie);
});
$t->test('404 page is branded and non-existent routes return 404', function (TestRunner $t) use ($b): void {
    $b->get('/this-page-does-not-exist');
    $t->equals(404, $b->status);
    $t->contains('Page introuvable', $b->body);
});
$t->test('POST without CSRF token is refused (419)', function (TestRunner $t) use ($b): void {
    $b->request('POST', '/account/login', ['email' => 'x@y.ma', 'password' => 'x', '_token' => 'forged']);
    $t->equals(419, $b->status);
});
$t->test('private folders and dotfiles are not served', function (TestRunner $t) use ($b): void {
    $b->get('/.env');
    $t->assert(in_array($b->status, [403, 404], true), '.env status ' . $b->status);
    $t->assert(!str_contains($b->body, 'DB_PASSWORD'));
    $b->get('/../.env');
    $t->assert(!str_contains($b->body, 'DB_PASSWORD'));
});

$t->section('Catalogue storefront (Phase 2)');
$t->test('homepage shows real catalogue sections and JSON-LD', function (TestRunner $t) use ($b): void {
    $b->get('/');
    foreach (['Nos collections', 'Meilleures ventes', 'Nouveautés', 'Offres spéciales', 'Comment ça marche', 'Questions fréquentes', 'Inspirations &amp; avant-premières', 'Héritage Marocain', '/product/arches-de-marrakech'] as $needle) {
        $t->contains($needle, $b->body);
    }
    $t->assert(!str_contains($b->body, 'Avis clients'), 'no review section without real reviews');
    $t->assert(!str_contains($b->body, 'Nos œuvres installées'), 'no gallery section without real installations');
    $t->assert(str_contains($b->body, '"@type":"Organization"') || str_contains($b->body, '"@type":"Store"'), 'Organization (or Store when an address is set) schema');
    $t->contains('<link rel="canonical"', $b->body);
    $t->contains('property="og:title"', $b->body);
});
$t->test('shop listing, filters, sorting, search and pagination', function (TestRunner $t) use ($b): void {
    $b->get('/shop');
    $t->equals(200, $b->status);
    $t->contains('19 produit(s)', $b->body);
    $t->equals(19, substr_count($b->body, '<article class="product-card">'), 'all 19 cards on one page (24 per page)');
    $b->get('/shop?q=dunes');
    $t->contains('2 produit(s)', $b->body);
    $t->contains('noindex', $b->body, 'filtered pages not indexed');
    $b->get('/shop?type=framed&sort=price_desc');
    $t->contains('3 produit(s)', $b->body);
    $b->get('/shop?min=abc&max=%27%20OR%201=1&sort=%3Cscript%3E&type=zzz');
    $t->equals(200, $b->status, 'garbage filters are ignored safely');
    $t->assert(!str_contains($b->body, '<script>'), 'no reflected script');
    $b->get('/shop?q=%3Cscript%3Ealert(1)%3C/script%3E');
    $t->assert(!str_contains($b->body, '<script>alert(1)</script>'), 'search term escaped');
    $t->contains('&lt;script&gt;', $b->body);
});
$t->test('category, best sellers, new arrivals, offers and collections pages', function (TestRunner $t) use ($b): void {
    foreach (['/shop/category/nature-landscapes' => 'Nature &amp; Paysages', '/best-sellers' => 'Meilleures ventes', '/new-arrivals' => 'Nouveautés', '/offers' => 'Offres spéciales',
        '/collections' => 'Lumière d’Atlas', '/collections/noir-et-or' => 'Édition limitée'] as $url => $needle) {
        $b->get($url);
        $t->equals(200, $b->status, $url);
        $t->contains($needle, $b->body, $url);
        $t->contains('"@type":"BreadcrumbList"', $b->body, $url);
    }
    $b->get('/shop/category/unknown-cat');
    $t->equals(404, $b->status);
    $b->get('/collections/unknown');
    $t->equals(404, $b->status);
});
$t->test('product page: variants, price, structured data, WhatsApp order', function (TestRunner $t) use ($b): void {
    $b->get('/product/vallee-du-dades');
    $t->equals(200, $b->status);
    $t->contains('<h1 class="product-name mt-2">Vallée du Dadès</h1>', $b->body);
    $t->contains('"@type":"Product"', $b->body);
    $t->contains('"@type":"AggregateOffer"', $b->body);
    $t->contains('"priceCurrency":"MAD"', $b->body);
    $t->contains('data-variants=', $b->body);
    $t->contains('Cadre doré', $b->body);
    $t->contains('wa.me/212661000000?text=', $b->body);
    $t->contains('Vous aimerez aussi', $b->body);
    $t->contains('og:type" content="product"', $b->body);
    $b->get('/product/does-not-exist');
    $t->equals(404, $b->status);
});
$t->test('product page in Arabic (RTL, translated content)', function (TestRunner $t) use ($base): void {
    $a = new Browser($base);
    $a->get('/lang/ar');
    $a->get('/product/zellige-de-fes');
    $t->contains('dir="rtl"', $a->body);
    $t->contains('زليج فاس', $a->body);
    $t->contains('الفن الإسلامي', $a->body);
    $a->get('/shop?q=' . rawurlencode('شفشاون'));
    $t->contains('الباب الأزرق بشفشاون', $a->body);
});
$t->test('about and FAQ pages (FAQPage schema)', function (TestRunner $t) use ($b): void {
    $b->get('/about');
    $t->equals(200, $b->status);
    $t->contains('L’art de transformer vos souvenirs', $b->body);
    $b->get('/faq');
    $t->contains('"@type":"FAQPage"', $b->body);
    $t->contains('Comment accrocher mon tableau', $b->body);
});
$t->test('contact form: validation, honeypot, stored + e-mailed', function (TestRunner $t) use ($b, $db): void {
    $b->post('/contact', ['name' => '', 'email' => 'x', 'subject' => 'hack', 'message' => 'short'], '/contact');
    $b->get('/contact');
    $t->contains('is-invalid', $b->body);
    $b->post('/contact', ['name' => 'Bot', 'email' => 'bot@spam.test', 'subject' => 'other', 'message' => 'Buy cheap things now!!!', 'website' => 'http://spam'], '/contact');
    $t->equals('/contact', $b->location());
    $b->post('/contact', ['name' => 'Karim Test', 'email' => 'karim@client.test', 'phone' => '0611223344', 'subject' => 'b2b', 'message' => 'Bonjour, nous équipons un hôtel de 40 chambres.'], '/contact');
    $b->follow();
    $t->contains('Votre message a bien été envoyé', $b->body);
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
    $t->equals(1, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE event = 'contact_message'")->fetchColumn(), 'honeypot message not stored, real one stored');
    $t->contains('40 chambres', (string) $pdo->query("SELECT body FROM notifications WHERE event = 'contact_message'")->fetchColumn());
});
$t->test('newsletter: consent required, JSON for AJAX, one-click unsubscribe', function (TestRunner $t) use ($b, $db): void {
    $b->get('/');
    $token = $b->token();
    $b->request('POST', '/newsletter', ['email' => 'fan@client.test', '_token' => $token], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->equals(422, $b->status, 'consent missing');
    $b->request('POST', '/newsletter', ['email' => 'fan@client.test', 'consent' => '1', '_token' => $token], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->equals(200, $b->status);
    $t->contains('"ok":true', $b->body);
    $b->request('POST', '/newsletter', ['email' => 'FAN@client.test', 'consent' => '1', '_token' => $token], [], ['Accept: application/json']);
    $t->contains('"ok":true', $b->body, 'same answer for known address');
    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
    $t->equals(1, (int) $pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE email = 'fan@client.test'")->fetchColumn());
    $tok = (string) $pdo->query("SELECT unsubscribe_token FROM newsletter_subscribers WHERE email = 'fan@client.test'")->fetchColumn();
    $b->get('/newsletter/unsubscribe/' . $tok);
    $t->equals(200, $b->status);
    $t->contains('Désinscription confirmée', $b->body);
    $t->equals('unsubscribed', (string) $pdo->query("SELECT status FROM newsletter_subscribers WHERE email = 'fan@client.test'")->fetchColumn());
    $b->get('/newsletter/unsubscribe/' . str_repeat('0', 64));
    $t->equals(404, $b->status);
});

$t->section('Custom Wall Art Builder (Phase 3)');
$mkJpeg = function (int $w, int $h): string {
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 60, 110, 170));
    imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($w, 2), imagecolorallocate($im, 240, 210, 140));
    $f = tempnam(sys_get_temp_dir(), 'bwaimg') . '.jpg';
    imagejpeg($im, $f, 90);
    return $f;
};
$guest = new Browser($base);
$state = [];
$t->test('builder page renders with JSON config (FR & AR)', function (TestRunner $t) use ($guest, $base): void {
    $guest->get('/custom-wall-art');
    $t->equals(200, $guest->status);
    $t->contains('id="builder-config"', $guest->body);
    $t->contains('cropper.min.js', $guest->body);
    $t->contains('bwa_owner=', $guest->headers['set-cookie'] ?? '', 'ownership cookie');
    preg_match('#<script type="application/json" id="builder-config">(.*?)</script>#s', $guest->body, $m);
    $cfg = json_decode($m[1] ?? '', true);
    $t->assert(is_array($cfg) && count($cfg['materials']) === 5 && count($cfg['frames']) === 9 && count($cfg['mats']) === 4, 'materials, frames (6 + 3 in v2.2) and passe-partout');
    $t->assert(count($cfg['layouts']) === 5 && isset($cfg['i18n']['save']), 'layouts + i18n');
    $a = new Browser($base);
    $a->get('/lang/ar');
    $a->get('/custom-wall-art?product=toile-photo-personnalisee');
    $t->contains('dir="rtl"', $a->body);
    $t->contains('لوحة كانفاس بصورتك', $a->body, 'product title translated');
    $t->contains('كانفاس مشدود', $a->body, 'material description translated');
});
$t->test('price API: server-side pricing and validation', function (TestRunner $t) use ($guest): void {
    $guest->get('/custom-wall-art');
    $tok = $guest->token();
    preg_match('#"materials":\[\{"id":(\d+),"code":"canvas"#', $guest->body, $m);
    $guest->json('/builder/price', ['material_id' => (int) ($m[1] ?? 0), 'layout' => 'triptych', 'panel_width_cm' => 40, 'panel_height_cm' => 30, 'border' => 'wrap', 'quantity' => 2], $tok);
    $t->equals(200, $guest->status);
    $t->equals('687.00', $guest->data()['unit_price'] ?? null);
    $t->equals('1374.00', $guest->data()['total'] ?? null);
    $guest->json('/builder/price', ['material_id' => (int) ($m[1] ?? 0), 'panel_width_cm' => 999, 'panel_height_cm' => 30], $tok);
    $t->equals(422, $guest->status);
    $guest->request('POST', '/builder/price', ['material_id' => 1], [], ['Accept: application/json']);
    $t->equals(419, $guest->status, 'CSRF required');
});
$t->test('photo upload: stored privately, served only to its owner', function (TestRunner $t) use ($guest, $base, $mkJpeg, &$state): void {
    $guest->get('/custom-wall-art');
    $guest->request('POST', '/builder/upload', ['_token' => $guest->token()], ['photo' => [$mkJpeg(2400, 1600), 'image/jpeg', 'souvenir.jpg']], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->equals(200, $guest->status, $guest->body);
    $img = $guest->data()['image'] ?? [];
    $t->equals(2400, $img['width'] ?? null);
    $state['uuid'] = $img['uuid'] ?? '';
    $guest->get('/builder/image/' . $state['uuid'] . '/preview');
    $t->equals(200, $guest->status);
    $t->equals('image/jpeg', $guest->headers['content-type'] ?? '');
    $t->contains('no-store', $guest->headers['cache-control'] ?? '');
    $guest->get('/builder/image/' . $state['uuid'] . '/original');
    $t->equals(403, $guest->status, 'originals only for the workshop');
    $other = new Browser($base);
    $other->get('/builder/image/' . $state['uuid'] . '/preview');
    $t->equals(404, $other->status, 'other visitor');
    $other->get('/builder/image/../../.env/preview');
    $t->assert(in_array($other->status, [400, 403, 404], true), 'path traversal refused (' . $other->status . ')');
    $t->assert(!str_contains($other->body, 'DB_PASSWORD'));
    $guest->get('/custom-wall-art');
    $t->contains($state['uuid'], $guest->body, 'recent photos restored after reload');
});
$t->test('upload rejects fake, tiny and non-image files', function (TestRunner $t) use ($guest, $mkJpeg): void {
    $php = tempnam(sys_get_temp_dir(), 'bwa') . '.jpg';
    file_put_contents($php, '<?php system($_GET["c"]); ?>');
    foreach ([[$php, 'shell.jpg'], [$mkJpeg(120, 90), 'tiny.jpg']] as [$file, $name]) {
        $guest->get('/custom-wall-art');
        $guest->request('POST', '/builder/upload', ['_token' => $guest->token()], ['photo' => [$file, 'image/jpeg', $name]], ['Accept: application/json']);
        $t->equals(422, $guest->status, $name);
    }
    $t->contains('trop petite', $guest->data()['message'] ?? '');
});
$t->test('design save → private design page → WhatsApp order → delete', function (TestRunner $t) use ($guest, $base, &$state): void {
    $guest->get('/custom-wall-art');
    preg_match('#"materials":\[\{"id":(\d+),"code":"canvas"#', $guest->body, $m);
    $tok = $guest->token();
    $guest->json('/builder/design', [
        'material_id' => (int) $m[1], 'layout' => 'single', 'mode' => 'span', 'panel_width_cm' => 60, 'panel_height_cm' => 40, 'border' => 'mirror', 'quantity' => 1,
        'images' => [['uuid' => $state['uuid'], 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 2400, 'height' => 1600, 'rotate' => 0]]],
        'price' => '1.00', // ignored: the server always prices
    ], $tok);
    $t->equals(200, $guest->status, $guest->body);
    $d = $guest->data()['design'] ?? [];
    $t->equals('199.00', $d['unit_price'] ?? null);
    $state['design'] = $d['uuid'] ?? '';
    $guest->get('/builder/design/' . $state['design']);
    $t->equals(200, $guest->status);
    $t->contains('60 × 40 cm', $guest->body);
    $t->contains('Bords miroir', $guest->body);
    $t->contains('wa.me/212661000000?text=', $guest->body);
    $t->contains('noindex', $guest->body);
    $other = new Browser($base);
    $other->get('/builder/design/' . $state['design']);
    $t->equals(404, $other->status, 'designs are private');
    $guest->json('/builder/design', ['material_id' => (int) $m[1], 'layout' => 'single', 'panel_width_cm' => 60, 'panel_height_cm' => 40,
        'images' => [['uuid' => $state['uuid'], 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 2400, 'height' => 600, 'rotate' => 0]]]], $tok);
    $t->equals(422, $guest->status, 'tampered crop ratio');
});
$t->test('workshop staff can open customer photos and originals', function (TestRunner $t) use ($base, $adminPass, &$state): void {
    $a = new Browser($base);
    $a->post('/admin/login', ['email' => 'owner@berradi.test', 'password' => $adminPass], '/admin/login');
    $a->get('/builder/image/' . $state['uuid'] . '/original');
    $t->equals(200, $a->status);
    $t->contains('attachment', $a->headers['content-disposition'] ?? '');
    $a->get('/builder/design/' . $state['design']);
    $t->equals(200, $a->status);
});
$t->test('customer account: claimed photos & designs, delete photo now', function (TestRunner $t) use ($guest, &$state): void {
    $guest->post('/account/register', ['first_name' => 'Imane', 'last_name' => 'B', 'email' => 'imane@client.test', 'phone' => '0612000000', 'password' => 'Client2026', 'password_confirmation' => 'Client2026', 'accept_terms' => '1'], '/account/register');
    $guest->get('/account/designs');
    $t->equals(200, $guest->status);
    $t->contains($state['design'], $guest->body, 'guest design now in the account');
    $t->contains('souvenir.jpg', $guest->body);
    $guest->post('/builder/design/' . $state['design'] . '/delete', [], '/account/designs');
    $guest->get('/account/designs');
    $t->assert(!str_contains($guest->body, $state['design']), 'design deleted');
    $guest->post('/builder/image/' . $state['uuid'] . '/delete', [], '/account/designs');
    $guest->follow();
    $t->contains('supprimée définitivement', $guest->body);
    $guest->get('/builder/image/' . $state['uuid'] . '/preview');
    $t->equals(404, $guest->status, 'purged');
});

$t->section('Cart, checkout & orders (Phase 4)');
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
$pdo->exec("INSERT INTO coupons (code, discount_type, discount_value, is_active) VALUES ('ATELIER10', 'percent', 10, 1)");
$shopper = new Browser($base);
$ord = [];
$t->test('add to cart from the product page, header badge, cart page', function (TestRunner $t) use ($shopper): void {
    $shopper->get('/product/vallee-du-dades');
    preg_match('/name="product_id" value="(\d+)"/', $shopper->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $shopper->body, $v);
    $t->contains('Ajouter au panier', $shopper->body);
    $shopper->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '2']);
    $t->equals('/cart', $shopper->location());
    $shopper->get('/cart');
    $t->contains('Vallée du Dadès', $shopper->body);
    $t->contains('data-cart-count>2<', $shopper->body);
    $shopper->get('/product/toile-photo-personnalisee');
    $t->assert(!str_contains($shopper->body, 'data-buy') && !str_contains($shopper->body, 'data-sticky-cart'), 'customizable product: builder only (no add-to-cart form, no sticky bar)');
    $t->contains('/custom-wall-art?product=toile-photo-personnalisee', $shopper->body);
});
$t->test('coupon, live shipping estimate and quantity update', function (TestRunner $t) use ($shopper): void {
    $shopper->post('/cart/coupon', ['code' => 'nope'], '/cart');
    $shopper->get('/cart');
    $t->contains('n’existe pas', $shopper->body);
    $shopper->post('/cart/coupon', ['code' => 'atelier10'], '/cart');
    $shopper->get('/cart');
    $t->contains('ATELIER10', $shopper->body);
    $shopper->json('/cart/shipping', ['city' => 'Marrakech']);
    $t->equals('40,00 DH', $shopper->data()['shipping'] ?? null);
    $shopper->get('/cart');
    $shopper->json('/cart/shipping', ['city' => 'Tata']);
    $t->equals('40,00 DH', $shopper->data()['shipping'] ?? null, 'unknown city → flat rate');
    $shopper->get('/cart');
    preg_match('#action="[^"]*/cart/item/(\d+)"#', $shopper->body, $m);
    $shopper->post('/cart/item/' . $m[1], ['quantity' => '1'], '/cart');
    $shopper->get('/cart');
    $t->contains('data-cart-count>1<', $shopper->body);
});
$t->test('checkout validation keeps input and shows errors', function (TestRunner $t) use ($shopper): void {
    $shopper->get('/checkout');
    $t->equals(200, $shopper->status);
    $t->contains('Paiement à la livraison', $shopper->body);
    $t->contains('Virement bancaire', $shopper->body);
    $t->assert(!str_contains($shopper->body, 'Carte bancaire (CMI)'), 'online payment not offered');
    $shopper->post('/checkout', ['full_name' => 'Al', 'phone' => 'abc', 'country' => 'MA', 'city' => 'Rabat', 'address' => '', 'payment_method' => 'cod'], '/checkout');
    $shopper->get('/checkout');
    $t->contains('is-invalid', $shopper->body);
    $t->contains('value="Rabat"', $shopper->body);
});
$t->test('guest order → confirmation page (private) → e-mail tracking link', function (TestRunner $t) use ($shopper, $base, $pdo, &$ord): void {
    $shopper->post('/checkout', [
        'full_name' => 'Hind Bennani', 'phone' => '0662 11 22 33', 'email' => 'hind@client.test', 'country' => 'MA', 'city' => 'Rabat',
        'address' => '8 Avenue Fal Ould Oumeir, Agdal', 'postal_code' => '10090', 'payment_method' => 'bank_transfer', 'accept_terms' => '1',
    ], '/checkout');
    $t->assert(str_starts_with($shopper->location(), '/order/confirmation/BWA-'), 'redirect ' . $shopper->location());
    $ord['number'] = substr($shopper->location(), strlen('/order/confirmation/'));
    $shopper->get($shopper->location());
    $t->equals(200, $shopper->status);
    $t->contains('Merci pour votre commande', $shopper->body);
    $t->contains($ord['number'], $shopper->body);
    $t->contains('Paiement par virement', $shopper->body);
    $t->contains('ATELIER10', $shopper->body);
    $t->contains('data-cart-count>0<', str_replace('d-none" data-cart-count', '" data-cart-count', $shopper->body), 'cart emptied');
    preg_match('#href="([^"]*/track/' . preg_quote($ord['number'], '#') . '/([a-f0-9]{48}))"#', $shopper->body, $m);
    $ord['token'] = $m[2] ?? '';
    $other = new Browser($base);
    $other->get('/order/confirmation/' . $ord['number']);
    $t->equals(404, $other->status, 'confirmation is private to the buyer');
    $other->get('/track/' . $ord['number'] . '/' . $ord['token']);
    $t->equals(200, $other->status);
    $t->contains('Reçue', $other->body);
    $t->assert(!str_contains($other->body, 'Fal Ould Oumeir'), 'tracking page does not expose the address');
    $row = $pdo->query("SELECT status, payment_status, grand_total FROM orders WHERE order_number = " . $pdo->quote($ord['number']))->fetch(PDO::FETCH_ASSOC);
    $t->equals(['new', 'unpaid'], [$row['status'], $row['payment_status']]);
    $t->equals(2, (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE related_type = 'order' AND event IN ('order_placed','order_new_admin')")->fetchColumn(), 'customer + admin e-mails recorded');
});
$t->test('public tracking by number + phone; wrong contact refused', function (TestRunner $t) use ($base, &$ord): void {
    $v = new Browser($base);
    $v->post('/track', ['number' => $ord['number'], 'contact' => '+212 662 11 22 33'], '/track');
    $t->equals(200, $v->status);
    $t->contains('Statut actuel', $v->body);
    $v->post('/track', ['number' => $ord['number'], 'contact' => '0600000000'], '/track');
    $v->get('/track');
    $t->contains('Aucune commande ne correspond', $v->body);
});
$t->test('logged-in customer: order with saved address, history, detail, cancel', function (TestRunner $t) use ($base, $pdo): void {
    $c = new Browser($base);
    $c->post('/account/register', ['first_name' => 'Rachid', 'last_name' => 'Tazi', 'email' => 'rachid@client.test', 'phone' => '0612121212', 'password' => 'Client2026', 'password_confirmation' => 'Client2026', 'accept_terms' => '1'], '/account/register');
    $c->post('/account/addresses', ['label' => 'Maison', 'full_name' => 'Rachid Tazi', 'phone' => '0612121212', 'city' => 'Tanger', 'address_line1' => '3 Rue de Fès, Malabata'], '/account/addresses');
    $c->get('/account/addresses');
    $t->contains('Malabata', $c->body);
    $c->get('/product/orbites');
    preg_match('/name="product_id" value="(\d+)"/', $c->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $c->body, $v);
    $c->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $c->get('/checkout');
    $t->contains('Malabata', $c->body, 'saved address offered');
    $t->contains('value="rachid@client.test"', $c->body);
    $c->post('/checkout', ['full_name' => 'Rachid Tazi', 'phone' => '0612121212', 'email' => 'attacker@evil.test', 'country' => 'MA', 'city' => 'Tanger', 'address' => '3 Rue de Fès, Malabata', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $number = substr($c->location(), strlen('/order/confirmation/'));
    $t->equals('rachid@client.test', (string) $pdo->query("SELECT customer_email FROM orders WHERE order_number = " . $pdo->quote($number))->fetchColumn(), 'account e-mail cannot be overridden');
    $c->get('/account/orders');
    $t->contains($number, $c->body);
    $c->get('/account/orders/' . $number);
    $t->contains('Annuler la commande', $c->body);
    $c->post('/account/orders/' . $number . '/cancel', ['reason' => 'Changement d’avis'], '/account/orders/' . $number);
    $c->follow();
    $t->contains('Votre commande a été annulée', $c->body);
    $t->assert(!str_contains($c->body, 'Annuler la commande'), 'no second cancel');
    $other = new Browser($base);
    $other->post('/account/register', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'other@client.test', 'phone' => '0613131313', 'password' => 'Client2026', 'password_confirmation' => 'Client2026', 'accept_terms' => '1'], '/account/register');
    $other->get('/account/orders/' . $number);
    $t->equals(404, $other->status, 'orders are private to their customer');
});
$t->test('a saved design goes to the cart from its page', function (TestRunner $t) use ($base, $mkJpeg): void {
    $g = new Browser($base);
    $g->get('/custom-wall-art');
    $g->request('POST', '/builder/upload', ['_token' => $g->token()], ['photo' => [$mkJpeg(2400, 1600), 'image/jpeg', 'p.jpg']], ['Accept: application/json']);
    $uuid = $g->data()['image']['uuid'] ?? '';
    $g->get('/custom-wall-art');
    preg_match('#"materials":\[\{"id":(\d+),"code":"canvas"#', $g->body, $m);
    $g->json('/builder/design', ['material_id' => (int) $m[1], 'layout' => 'single', 'panel_width_cm' => 60, 'panel_height_cm' => 40, 'border' => 'wrap',
        'images' => [['uuid' => $uuid, 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 2400, 'height' => 1600, 'rotate' => 0]]]]);
    $design = $g->data()['design']['uuid'] ?? '';
    $g->get('/builder/design/' . $design);
    $t->contains('Ajouter au panier', $g->body);
    $g->post('/cart/add', ['design' => $design]);
    $g->get('/cart');
    $t->contains('Création personnalisée', $g->body);
    $t->contains('60 × 40 cm', $g->body);
});
$t->test('empty cart redirects from checkout; terms page; payment webhook inactive', function (TestRunner $t) use ($base): void {
    $e = new Browser($base);
    $e->get('/checkout');
    $t->equals('/cart', $e->location());
    $e->get('/terms');
    $t->equals(200, $e->status);
    $t->contains('Créations personnalisées', $e->body);
    $e->request('POST', '/webhooks/payments/cmi', ['order' => 'x', 'amount' => '999']);
    $t->equals(404, $e->status, 'no gateway → cannot mark anything paid');
});

$t->section('Admin authentication, RBAC & settings');
$t->test('protected admin pages redirect to login', function (TestRunner $t) use ($b): void {
    $b->get('/admin/settings');
    $t->equals('/admin/login', $b->location());
});
$t->test('wrong admin password shows a generic error', function (TestRunner $t) use ($b): void {
    $b->post('/admin/login', ['email' => 'owner@berradi.test', 'password' => 'bad'], '/admin/login');
    $t->equals(302, $b->status);
    $b->get('/admin/login');
    $t->contains('Ces identifiants ne correspondent', $b->body);
});
$t->test('admin login → intended page → dashboard', function (TestRunner $t) use ($b, $adminPass): void {
    $b->post('/admin/login', ['email' => 'owner@berradi.test', 'password' => $adminPass], '/admin/login');
    $t->equals('/admin/settings', $b->location(), 'redirect to intended URL');
    $b->get('/admin');
    $t->equals(200, $b->status);
    $t->contains('Bonjour, Owner Berradi', $b->body);
    $t->contains('Configuration de la boutique', $b->body);
    $t->assert(!preg_match('/chiffre d.affaires\s*:\s*\d/i', $b->body), 'no fake statistics');
});
$t->test('all settings tabs render and company tab saves', function (TestRunner $t) use ($b): void {
    foreach (['company', 'localization', 'taxes', 'documents', 'shipping', 'orders', 'mail', 'seo'] as $tab) {
        $b->get('/admin/settings/' . $tab);
        $t->equals(200, $b->status, "tab {$tab}");
    }
    $b->post('/admin/settings/taxes', ['tax_enabled' => '1', 'tax_default_rate' => '14', 'tax_prices_include_tax' => '0', 'tax_label' => 'TVA'], '/admin/settings/taxes');
    $t->equals('/admin/settings/taxes', $b->location());
    $b->get('/admin/settings/taxes');
    $t->contains('value="14"', $b->body);
    $t->contains('Modifications enregistrées', $b->body);
    $b->post('/admin/settings/taxes', ['tax_default_rate' => '150', 'tax_label' => 'TVA'], '/admin/settings/taxes');
    $b->get('/admin/settings/taxes');
    $t->contains('is-invalid', $b->body, 'rate > 100 rejected');
});
$t->test('SMTP password is stored encrypted and never re-displayed', function (TestRunner $t) use ($b): void {
    $b->post('/admin/settings/mail', ['mail_driver' => 'log', 'mail_host' => 'mail.berradi.test', 'mail_port' => '465', 'mail_encryption' => 'ssl', 'mail_username' => 'noreply', 'mail_password' => 'Sup3rSecretSMTP'], '/admin/settings/mail');
    $b->get('/admin/settings/mail');
    $t->assert(!str_contains($b->body, 'Sup3rSecretSMTP'), 'not in HTML');
    $t->contains('Laisser vide pour conserver', $b->body);
    $b->post('/admin/settings-test-mail', [], '/admin/settings/mail');
    $b->follow();
    $t->contains('E-mail de test envoyé', $b->body);
});
$t->test('create a Designer staff account', function (TestRunner $t) use ($b): void {
    $b->get('/admin/users/create');
    preg_match('/<option value="(\d+)"[^>]*>Designer<\/option>/', $b->body, $m);
    $t->assert(isset($m[1]), 'designer role option');
    $b->post('/admin/users', ['name' => 'Yasmine Designer', 'email' => 'designer@berradi.test', 'phone' => '0600000000', 'role_id' => $m[1] ?? '0', 'locale' => 'fr', 'is_active' => '1', 'password' => 'Design2026', 'password_confirmation' => 'Design2026']);
    $t->equals('/admin/users', $b->location());
    $b->get('/admin/users');
    $t->contains('designer@berradi.test', $b->body);
});
$t->test('duplicate e-mail is rejected', function (TestRunner $t) use ($b): void {
    $b->post('/admin/users', ['name' => 'X', 'email' => 'designer@berradi.test', 'role_id' => '1', 'locale' => 'fr', 'password' => 'Design2026', 'password_confirmation' => 'Design2026'], '/admin/users/create');
    $b->get('/admin/users/create');
    $t->contains('déjà utilisée', $b->body);
});
$t->test('roles matrix renders; super admin role is locked', function (TestRunner $t) use ($b): void {
    $b->get('/admin/roles');
    $t->equals(200, $b->status);
    $t->contains('Production Manager', $b->body);
    $b->get('/admin/roles/1/edit');
    $b->post('/admin/roles/1', ['name' => 'Hacked', 'permissions' => []]);
    $b->follow();
    $t->contains('ne peut pas être modifié', $b->body);
});
$t->test('activity log records the actions', function (TestRunner $t) use ($b): void {
    $b->get('/admin/activity-logs');
    $t->equals(200, $b->status);
    $t->contains('settings.updated', $b->body);
    $t->contains('user.created', $b->body);
    $t->contains('auth.failed', $b->body);
});
$t->test('logout requires POST + CSRF and ends the session', function (TestRunner $t) use ($b): void {
    $b->get('/admin/logout');
    $t->equals(405, $b->status, 'GET logout not allowed');
    $b->post('/admin/logout', [], '/admin');
    $t->equals('/admin/login', $b->location());
    $b->get('/admin');
    $t->equals('/admin/login', $b->location());
});
$t->test('designer cannot access settings, users or roles (403)', function (TestRunner $t) use ($base): void {
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    $t->equals('/admin', $d->location());
    $d->get('/admin');
    $t->equals(200, $d->status);
    $t->assert(!str_contains($d->body, '/admin/settings"'), 'settings hidden in menu');
    foreach (['/admin/settings', '/admin/users', '/admin/roles', '/admin/activity-logs'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $d->post('/admin/settings/company', ['company_name' => 'Hacked'], '/admin');
    $t->equals(403, $d->status, 'POST settings forbidden');
});
$t->test('admin password reset request + invalid token refused', function (TestRunner $t) use ($base): void {
    $r = new Browser($base);
    $r->post('/admin/forgot-password', ['email' => 'designer@berradi.test'], '/admin/forgot-password');
    $t->equals('/admin/login', $r->location());
    $r->get('/admin/reset-password/' . str_repeat('a', 64));
    $t->equals('/admin/forgot-password', $r->location(), 'invalid token refused');
});

$t->section('Customer accounts');
$t->test('registration validates, creates the account and logs in', function (TestRunner $t) use ($base): void {
    $c = new Browser($base);
    $c->post('/account/register', ['first_name' => 'Salma', 'last_name' => 'Alaoui', 'email' => 'bad', 'phone' => '0612', 'password' => 'x', 'password_confirmation' => 'y'], '/account/register');
    $c->get('/account/register');
    $t->contains('is-invalid', $c->body);
    $t->contains('value="Salma"', $c->body, 'old input kept');
    $t->assert(!str_contains($c->body, 'value="x"'), 'password not re-filled');
    $c->post('/account/register', ['first_name' => 'Salma', 'last_name' => 'Alaoui', 'email' => 'salma@client.test', 'phone' => '0612345678', 'password' => 'Client2026', 'password_confirmation' => 'Client2026', 'accept_terms' => '1'], '/account/register');
    $t->equals('/account', $c->location());
    $c->get('/account');
    $t->contains('Bonjour Salma', $c->body);
    $c->post('/account/profile', ['first_name' => 'Salma', 'last_name' => 'Alaoui', 'email' => 'salma@client.test', 'phone' => '0612345678', 'locale' => 'ar', 'ice' => '001234567000089'], '/account/profile');
    $c->get('/account/profile');
    $t->contains('001234567000089', $c->body);
    $c->post('/account/logout', [], '/account');
    $c->get('/account');
    $t->equals('/account/login', $c->location());
});
$t->test('customer login works; customer cannot reach admin', function (TestRunner $t) use ($base): void {
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $t->equals('/account', $c->location());
    $c->get('/admin');
    $t->equals('/admin/login', $c->location());
    $c->post('/admin/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/admin/login');
    $c->get('/admin');
    $t->equals('/admin/login', $c->location(), 'customer credentials are not staff credentials');
});
$t->test('XSS payloads are escaped on output', function (TestRunner $t) use ($base): void {
    $c = new Browser($base);
    $c->post('/account/register', ['first_name' => '<script>alert(1)</script>', 'last_name' => 'X', 'email' => 'xss@client.test', 'phone' => '0612345679', 'password' => 'Client2026', 'password_confirmation' => 'Client2026', 'accept_terms' => '1'], '/account/register');
    $c->get('/account');
    $t->assert(!str_contains($c->body, '<script>alert(1)</script>'), 'raw script not present');
    $t->contains('&lt;script&gt;alert(1)&lt;/script&gt;', $c->body);
});

$t->section('Admin catalogue, customers & dashboard (Phase 5)');
$pdo5 = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass']);
$q = fn (string $sql) => $pdo5->query($sql)->fetchColumn();
$o = new Browser($base);
$o->post('/admin/login', ['email' => 'owner@berradi.test', 'password' => $adminPass], '/admin/login');
$jpeg = sys_get_temp_dir() . '/bwa-admin-test.jpg';
$im = imagecreatetruecolor(900, 1200);
imagefilledrectangle($im, 0, 0, 900, 1200, (int) imagecolorallocate($im, 198, 166, 107));
imagejpeg($im, $jpeg, 85);
imagedestroy($im);
$pid = 0;

$t->test('dashboard: real KPIs, chart data as JSON (no inline script), profit formula, quick actions', function (TestRunner $t) use ($o, $q): void {
    $o->get('/admin');
    $t->equals(200, $o->status);
    $t->contains('<script type="application/json" id="dashboard-data">', $o->body);
    preg_match('#<script type="application/json" id="dashboard-data">(.*?)</script>#s', $o->body, $m);
    $data = json_decode($m[1] ?? '', true);
    $t->assert(is_array($data) && count($data['monthlySales']['values'] ?? []) === 12, '12 months of sales');
    $t->equals((int) $q('SELECT COUNT(*) FROM orders'), array_sum(array_column($data['ordersByStatus'] ?? [], 'value')), 'status chart matches orders table');
    $t->contains('Bénéfice estimé =', $o->body);
    $t->contains('/admin/products/create', $o->body);
    $t->contains('js/dashboard.js', $o->body);
    $t->assert(!preg_match('#<script>(?!</script>)#', $o->body), 'no inline executable script');
});
$t->test('product list: filters, search and sorting', function (TestRunner $t) use ($o): void {
    $o->get('/admin/products');
    $t->equals(200, $o->status);
    $t->contains('19 produit(s)', $o->body);
    $o->get('/admin/products?q=orbites');
    $t->contains('1 produit(s)', $o->body);
    $o->get('/admin/products?type=multi_panel&sort=price&dir=asc');
    $t->equals(200, $o->status);
});
$t->test('create product with image upload and Arabic translation', function (TestRunner $t) use ($o, $jpeg, $q, &$pid): void {
    $o->post('/admin/products', [
        'title' => 'Atlas Bleu', 'product_type' => 'canvas', 'selling_price' => '590,00', 'cost_price' => '140', 'min_panels' => '1', 'max_panels' => '1',
        'is_active' => '1', 'is_new' => '1', 'short_description' => 'Montagnes au crépuscule', 'ar_title' => 'الأطلس الأزرق',
    ], '/admin/products/create', ['images[0]' => [$jpeg, 'image/jpeg', 'atlas.jpg']]);
    $t->assert(preg_match('#^/admin/products/(\d+)/edit$#', $o->location(), $m) === 1, 'redirect to editor: ' . $o->location());
    $pid = (int) ($m[1] ?? 0);
    $t->equals('atlas-bleu', (string) $q("SELECT slug FROM products WHERE id = {$pid}"));
    $t->equals('590.00', (string) $q("SELECT selling_price FROM products WHERE id = {$pid}"));
    $t->equals(1, (int) $q("SELECT COUNT(*) FROM product_images WHERE product_id = {$pid}"));
    $main = (string) $q("SELECT main_image FROM products WHERE id = {$pid}");
    $t->assert($main !== '' && str_starts_with($main, 'products/'), 'main image set: ' . $main);
    $o->get('/product/atlas-bleu');
    $t->equals(200, $o->status);
    $t->contains('Atlas Bleu', $o->body);
    $o->get('/lang/ar');
    $o->get('/product/atlas-bleu');
    $t->contains('الأطلس الأزرق', $o->body);
    $o->get('/lang/fr');
});
$t->test('validation: promo price must be lower than the selling price', function (TestRunner $t) use ($o, &$pid): void {
    $o->post('/admin/products/' . $pid, ['title' => 'Atlas Bleu', 'product_type' => 'canvas', 'selling_price' => '590', 'promo_price' => '600', 'min_panels' => '1', 'max_panels' => '1', 'tab' => 'pricing'], '/admin/products/' . $pid . '/edit');
    $o->follow();
    $t->contains('Le prix promo doit être inférieur au prix de vente.', $o->body);
});
$t->test('variants: generate from print options, then edit default and delete one', function (TestRunner $t) use ($o, $q, &$pid): void {
    $canvas = (int) $q("SELECT id FROM product_materials WHERE code = 'canvas'");
    $sizes = $o->get('/admin/products/' . $pid . '/edit')->body;
    preg_match_all('#name="g_sizes\[\]" value="([^"]+)"#', $sizes, $m);
    $t->assert(count($m[1]) >= 2, 'size options listed');
    $o->post('/admin/products/' . $pid . '/variants/generate', ['g_sizes' => array_slice($m[1], 0, 2), 'g_materials' => [$canvas], 'g_frames' => ['none'], 'g_panels' => '1']);
    $o->follow();
    $t->contains('2 variante(s) créée(s).', $o->body);
    $ids = $o->body;
    preg_match_all('#name="variants\[(\d+)\]\[name\]"#', $ids, $v);
    $t->equals(2, count($v[1]));
    [$a, $b2] = $v[1];
    $fields = ['default_variant' => $b2];
    foreach ([$a, $b2] as $id) {
        $fields["variants[$id][name]"] = 'V' . $id;
        $fields["variants[$id][price]"] = $id === $a ? '399' : '799';
        $fields["variants[$id][cost_price]"] = '50';
        $fields["variants[$id][stock_quantity]"] = '0';
        $fields["variants[$id][sort_order]"] = '1';
        $fields["variants[$id][is_active]"] = '1';
    }
    $fields["variants[$a][delete]"] = '1';
    $o->post('/admin/products/' . $pid . '/variants', $fields, '/admin/products/' . $pid . '/edit');
    $t->equals(1, (int) $q("SELECT COUNT(*) FROM product_variants WHERE product_id = {$pid}"));
    $t->equals('799.00', (string) $q("SELECT price FROM product_variants WHERE product_id = {$pid} AND is_default = 1"));
    $t->equals('799.00', (string) $q("SELECT selling_price FROM products WHERE id = {$pid}"), 'from-price follows variants');
});
$t->test('duplicate → inactive copy; bulk deactivate hides products; delete keeps orders', function (TestRunner $t) use ($o, $q, &$pid): void {
    $o->post('/admin/products/' . $pid . '/duplicate', [], '/admin/products/' . $pid . '/edit');
    $copy = (int) $q("SELECT id FROM products WHERE slug = 'atlas-bleu-copie'");
    $t->assert($copy > 0, 'copy exists');
    $t->equals(0, (int) $q("SELECT is_active FROM products WHERE id = {$copy}"));
    $o->get('/product/atlas-bleu-copie');
    $t->equals(404, $o->status, 'inactive copy hidden');
    $orb = (int) $q("SELECT id FROM products WHERE slug = 'orbites'");
    $o->post('/admin/products/bulk', ['bulk_action' => 'deactivate', 'ids' => [$orb, $pid]], '/admin/products');
    $o->follow();
    $t->contains('2 produit(s) mis à jour.', $o->body);
    $o->get('/product/orbites');
    $t->equals(404, $o->status);
    $o->post('/admin/products/bulk', ['bulk_action' => 'activate', 'ids' => [$orb, $pid]], '/admin/products');
    $o->get('/product/orbites');
    $t->equals(200, $o->status);
    $ordered = (int) $q('SELECT product_id FROM order_items WHERE product_id IS NOT NULL LIMIT 1');
    $lines = (int) $q("SELECT COUNT(*) FROM order_items WHERE product_id = {$ordered}");
    $o->post('/admin/products/' . $ordered . '/delete', [], '/admin/products');
    $t->assert($q("SELECT deleted_at FROM products WHERE id = {$ordered}") !== null, 'soft deleted');
    $t->equals($lines, (int) $q("SELECT COUNT(*) FROM order_items WHERE product_id = {$ordered}"), 'order lines intact');
});
$t->test('categories: create with Arabic name, cycle refused, reorder, delete needs confirmation', function (TestRunner $t) use ($o, $q): void {
    $o->post('/admin/categories', ['name' => 'Paysages marocains', 'ar_name' => 'مناظر مغربية', 'is_active' => '1'], '/admin/categories/create');
    $parent = (int) $q("SELECT id FROM categories WHERE slug = 'paysages-marocains'");
    $t->assert($parent > 0);
    $o->post('/admin/categories', ['name' => 'Désert', 'parent_id' => (string) $parent, 'is_active' => '1'], '/admin/categories/create');
    $child = (int) $q("SELECT id FROM categories WHERE slug = 'desert'");
    $o->post('/admin/categories/' . $parent, ['name' => 'Paysages marocains', 'parent_id' => (string) $child, 'is_active' => '1'], '/admin/categories/' . $parent . '/edit');
    $o->follow();
    $t->contains('ne peut pas être son propre parent', $o->body);
    $t->equals(null, $q("SELECT parent_id FROM categories WHERE id = {$parent}") ?: null);
    $ids = array_map('intval', $o->get('/admin/categories')->body ? (preg_match_all('#name="order\[\]" value="(\d+)"#', $o->body, $m) ? $m[1] : []) : []);
    $t->assert(count($ids) >= 3, 'sortable list');
    $o->post('/admin/categories/reorder', ['order' => array_reverse($ids)], '/admin/categories');
    $t->equals(10, (int) $q('SELECT sort_order FROM categories WHERE id = ' . end($ids)));
    $withProducts = (int) $q('SELECT category_id FROM products WHERE category_id IS NOT NULL AND deleted_at IS NULL LIMIT 1');
    $o->post('/admin/categories/' . $withProducts . '/delete', [], '/admin/categories');
    $t->assert((int) $q("SELECT COUNT(*) FROM categories WHERE id = {$withProducts}") === 1, 'refused without confirmation');
    $o->post('/admin/categories/' . $child . '/delete', ['confirm_detach' => '1'], '/admin/categories');
    $t->equals(0, (int) $q("SELECT COUNT(*) FROM categories WHERE id = {$child}"));
    $o->get('/lang/ar');
    $o->get('/shop/category/paysages-marocains');
    $t->contains('مناظر مغربية', $o->body);
    $o->get('/lang/fr');
});
$t->test('collections: limited edition with date order validation', function (TestRunner $t) use ($o, $q): void {
    $o->post('/admin/collections', ['name' => 'Ramadan 2027', 'is_limited' => '1', 'starts_at' => '2027-02-10T00:00', 'ends_at' => '2027-02-01T00:00', 'is_active' => '1'], '/admin/collections/create');
    $o->follow();
    $t->contains('La date de fin doit être après la date de début.', $o->body);
    $o->post('/admin/collections', ['name' => 'Ramadan 2027', 'is_limited' => '1', 'starts_at' => '2027-02-01T00:00', 'ends_at' => '2027-03-10T00:00', 'is_active' => '1'], '/admin/collections/create');
    $t->equals(1, (int) $q("SELECT is_limited FROM collections WHERE slug = 'ramadan-2027'"));
});
$t->test('customers: list with spend, profile, create, anonymize', function (TestRunner $t) use ($o, $q): void {
    $o->get('/admin/customers?sort=spent');
    $t->equals(200, $o->status);
    $t->contains('Salma', $o->body);
    $o->post('/admin/customers', ['first_name' => 'Karim', 'last_name' => 'Bennani', 'phone' => '0661234567', 'email' => 'karim@b2b.test', 'company_name' => 'Hôtel Atlas', 'ice' => '001525252000077', 'locale' => 'fr', 'is_active' => '1'], '/admin/customers/create');
    $t->assert(preg_match('#^/admin/customers/(\d+)$#', $o->location(), $m) === 1, 'redirect to profile');
    $o->get($o->location());
    $t->contains('Hôtel Atlas', $o->body);
    $t->contains('001525252000077', $o->body);
    $o->post('/admin/customers', ['first_name' => 'Dup', 'phone' => '0661234568', 'email' => 'karim@b2b.test', 'locale' => 'fr'], '/admin/customers/create');
    $o->follow();
    $t->contains('déjà utilisée', $o->body);
    $o->post('/admin/customers/' . $m[1] . '/anonymize', [], '/admin/customers/' . $m[1]);
    $t->equals(null, $q('SELECT email FROM customers WHERE id = ' . (int) $m[1]) ?: null);
    $t->assert($q('SELECT deleted_at FROM customers WHERE id = ' . (int) $m[1]) !== null, 'flagged deleted');
    $o->get('/admin/customers?q=karim');
    $t->assert(!str_contains($o->body, 'Hôtel Atlas'), 'gone from the list');
});
$t->test('print options: a price change drives the builder price API', function (TestRunner $t) use ($o, $q, $base): void {
    $canvas = (int) $q("SELECT id FROM product_materials WHERE code = 'canvas'");
    $o->get('/admin/print-options?tab=materials');
    $t->equals(200, $o->status);
    $t->contains('id="row-product_material-' . $canvas . '"', $o->body);
    $g = new Browser($base);
    $g->get('/custom-wall-art');
    $tok = $g->token();
    $g->json('/builder/price', ['material_id' => $canvas, 'panel_width_cm' => 100, 'panel_height_cm' => 100], $tok);
    $before = (string) ($g->data()['unit_price'] ?? '');
    $cur = $o->body;
    $field = fn (string $n) => preg_match('#<details[^>]+id="row-product_material-' . $canvas . '".*?name="' . $n . '" value="([^"]*)"#s', $cur, $mm) ? html_entity_decode($mm[1]) : '';
    $post = [];
    foreach (['code', 'name', 'description', 'minimum_price', 'cost_per_m2', 'consumption_factor', 'min_width_cm', 'max_width_cm', 'min_height_cm', 'max_height_cm', 'sort_order', 'ar_name'] as $n) {
        $post[$n] = $field($n);
    }
    $post += ['material_type' => 'canvas', 'price_per_m2' => '1000.00', 'supports_frame' => '1', 'is_active' => '1'];
    $o->post('/admin/print-options/materials/' . $canvas, $post, '/admin/print-options');
    $t->equals('/admin/print-options?tab=materials', strtok($o->location(), '#'));
    $t->equals('1000.00', (string) $q("SELECT price_per_m2 FROM product_materials WHERE id = {$canvas}"));
    $g->json('/builder/price', ['material_id' => $canvas, 'panel_width_cm' => 100, 'panel_height_cm' => 100], $tok);
    $after = (string) ($g->data()['unit_price'] ?? '');
    $t->assert($after !== '' && $after !== $before && (float) $after >= 1000.0, "builder price follows ({$before} → {$after})");
    $o->post('/admin/print-options/materials/' . $canvas, ['price_per_m2' => 'abc'] + $post, '/admin/print-options');
    $o->follow();
    $t->contains('Non enregistré', $o->body);
});
$t->test('maintenance page: migrations status, system info and safe re-run', function (TestRunner $t) use ($o): void {
    $o->get('/admin/maintenance');
    $t->equals(200, $o->status);
    $t->contains('La base de données est à jour.', $o->body);
    $t->contains('cron:run', $o->body);
    $o->post('/admin/maintenance/update', [], '/admin/maintenance');
    $o->follow();
    $t->contains('Mise à jour terminée (0 migration(s)).', $o->body);
});
$t->test('RBAC: designer manages the catalogue but not customers, finance or maintenance', function (TestRunner $t) use ($base): void {
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    $d->get('/admin');
    $t->equals(200, $d->status);
    $t->assert(!str_contains($d->body, 'Bénéfice du mois'), 'no finance KPIs');
    $t->assert(!str_contains($d->body, 'monthlyProfit'), 'no profit chart data');
    foreach (['/admin/products', '/admin/products/create', '/admin/categories', '/admin/print-options'] as $p) {
        $d->get($p);
        $t->equals(200, $d->status, $p);
    }
    foreach (['/admin/customers', '/admin/maintenance'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $d->post('/admin/maintenance/update', [], '/admin/products');
    $t->equals(403, $d->status);
});
$t->test('admin pages render in Arabic (RTL)', function (TestRunner $t) use ($o): void {
    $o->get('/lang/ar');
    foreach (['/admin', '/admin/products', '/admin/customers', '/admin/print-options', '/admin/maintenance', '/admin/categories'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});
@unlink($jpeg);

$t->section('Orders, artwork proofs, production & inventory (Phase 6)');
$p6 = ['order' => 0, 'number' => '', 'item' => 0];
$q6 = fn (string $sql) => $pdo5->query($sql)->fetchColumn();
$t->test('a customer orders a custom design (photo stays private)', function (TestRunner $t) use ($base, $mkJpeg, $q6, &$p6): void {
    $g = new Browser($base);
    $g->get('/custom-wall-art');
    $g->request('POST', '/builder/upload', ['_token' => $g->token()], ['photo' => [$mkJpeg(3000, 2000), 'image/jpeg', 'famille.jpg']], ['Accept: application/json']);
    $uuid = $g->data()['image']['uuid'] ?? '';
    $g->get('/custom-wall-art');
    preg_match('#"materials":\[\{"id":(\d+),"code":"canvas"#', $g->body, $m);
    $g->json('/builder/design', ['material_id' => (int) ($m[1] ?? 0), 'layout' => 'single', 'panel_width_cm' => 60, 'panel_height_cm' => 40, 'border' => 'wrap',
        'images' => [['uuid' => $uuid, 'panel' => 0, 'crop' => ['x' => 0, 'y' => 0, 'width' => 3000, 'height' => 2000, 'rotate' => 0]]]]);
    $g->post('/cart/add', ['design' => $g->data()['design']['uuid'] ?? ''], '/cart');
    $g->post('/checkout', ['full_name' => 'Nadia Chraibi', 'phone' => '0661 77 88 99', 'email' => 'nadia@client.test', 'country' => 'MA', 'city' => 'Casablanca',
        'address' => '25 Boulevard d’Anfa', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $t->assert(str_starts_with($g->location(), '/order/confirmation/BWA-'), 'order placed: ' . $g->location());
    $p6['number'] = substr($g->location(), strlen('/order/confirmation/'));
    $p6['order'] = (int) $q6("SELECT id FROM orders WHERE order_number = '{$p6['number']}'");
    $p6['item'] = (int) $q6("SELECT id FROM order_items WHERE order_id = {$p6['order']} AND custom_design_id IS NOT NULL");
    $t->assert($p6['item'] > 0, 'custom line');
    $anon = new Browser($base);
    $anon->get('/admin/artwork/' . $p6['item']);
    $t->equals('/admin/login', $anon->location(), 'artwork pages need staff login');
});
$t->test('order back office: list, detail, artwork review, private preview & original download', function (TestRunner $t) use ($o, &$p6): void {
    $o->get('/admin/orders?status=open&q=' . urlencode('Nadia'));
    $t->equals(200, $o->status);
    $t->contains($p6['number'], $o->body);
    $t->contains('1 visuel(s) à valider', $o->body);
    $o->get('/admin/orders/' . $p6['order']);
    $t->equals(200, $o->status);
    $t->contains('Vérifier', $o->body);
    $t->contains('value="awaiting_confirmation"', $o->body, 'allowed next statuses offered');
    $t->assert(!str_contains($o->body, 'value="shipped"'), 'impossible transitions not offered');
    $o->get('/admin/orders/' . $p6['order'] . '/items/' . $p6['item'] . '/preview');
    $t->equals(200, $o->status);
    $t->equals('image/jpeg', $o->headers['content-type'] ?? '');
    $o->get('/admin/artwork?status=open');
    $t->contains($p6['number'], $o->body);
    $o->get('/admin/artwork/' . $p6['item']);
    $t->equals(200, $o->status);
    $t->contains('Envoyer l’épreuve au client', $o->body);
    preg_match('#/admin/artwork/' . $p6['item'] . '/original/(\d+)"#', $o->body, $m);
    $o->get('/admin/artwork/' . $p6['item'] . '/original/' . ($m[1] ?? 0));
    $t->equals(200, $o->status);
    $t->contains('attachment', $o->headers['content-disposition'] ?? '', 'original is a download');
    $o->get('/admin/orders/' . $p6['order'] . '/print');
    $t->contains($p6['number'], $o->body);
    $t->contains('Bon de préparation', $o->body);
});
$t->test('status workflow: confirm, refuse an impossible jump', function (TestRunner $t) use ($o, $q6, &$p6): void {
    $o->post('/admin/orders/' . $p6['order'] . '/status', ['status' => 'shipped'], '/admin/orders/' . $p6['order']);
    $o->follow();
    $t->contains('Passage impossible', $o->body);
    $o->post('/admin/orders/' . $p6['order'] . '/status', ['status' => 'confirmed', 'comment' => 'Confirmé par téléphone', 'notify' => '1'], '/admin/orders/' . $p6['order']);
    $t->equals('confirmed', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM notifications WHERE event = 'order_status_confirmed' AND related_id = {$p6['order']}"), 'customer e-mail queued/sent');
    $o->post('/admin/orders/' . $p6['order'] . '/status', ['status' => 'approved_for_production'], '/admin/orders/' . $p6['order']);
    $o->follow();
    $t->contains('ne sont pas encore validés', $o->body, 'artwork must be approved first');
});
$t->test('proof link: customer sees the mock-up, asks for a change, then approves a new proof (single-use links)', function (TestRunner $t) use ($o, $base, $q6, &$p6): void {
    $o->post('/admin/artwork/' . $p6['item'] . '/proof', ['message' => 'Voici votre visuel'], '/admin/artwork/' . $p6['item']);
    $o->follow();
    $t->assert(preg_match('#value="https?://[^"]+/artwork/([a-f0-9]{64})"#', $o->body, $m) === 1, 'link shown once to staff');
    $raw = $m[1] ?? '';
    $t->equals('awaiting_artwork_approval', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $o->get('/admin/artwork/' . $p6['item']);
    $t->assert(!str_contains($o->body, $raw), 'link not shown again');
    $c = new Browser($base);
    $c->get('/artwork/' . $raw);
    $t->equals(200, $c->status);
    $t->contains('noindex', strtolower($c->headers['x-robots-tag'] ?? ''));
    $t->contains($p6['number'], $c->body);
    $c->get('/artwork/' . $raw . '/preview');
    $t->equals('image/jpeg', $c->headers['content-type'] ?? '');
    $c->post('/artwork/' . $raw, ['decision' => 'changes', 'feedback' => 'ok'], '/artwork/' . $raw);
    $c->follow();
    $t->contains('5 caractères minimum', $c->body, 'feedback required');
    $c->post('/artwork/' . $raw, ['decision' => 'changes', 'feedback' => 'Recentrer sur les visages svp'], '/artwork/' . $raw);
    $t->contains('Demande bien reçue', $c->body);
    $c->get('/artwork/' . $raw);
    $t->equals(404, $c->status, 'used link is dead');
    $o->get('/admin/artwork/' . $p6['item']);
    $t->contains('Recentrer sur les visages svp', $o->body, 'feedback visible to the studio');
    $o->post('/admin/artwork/' . $p6['item'] . '/proof', [], '/admin/artwork/' . $p6['item']);
    $o->follow();
    preg_match('#/artwork/([a-f0-9]{64})"#', $o->body, $m2);
    $c->post('/artwork/' . ($m2[1] ?? 'x'), ['decision' => 'approve'], '/artwork/' . ($m2[1] ?? 'x'));
    $t->contains('Merci, c’est validé', $c->body);
    $t->equals('approved_for_production', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM production_jobs WHERE order_id = {$p6['order']}"), 'production job created');
});
$t->test('inventory: create a stocked material, link it to canvas, movement refused below zero', function (TestRunner $t) use ($o, $pdo5, $q6): void {
    $o->post('/admin/inventory', ['sku' => 'CANVAS-380', 'name' => 'Toile canvas 380 g', 'category' => 'canvas', 'unit' => 'm2', 'min_stock' => '5', 'initial_stock' => '25,5', 'unit_cost' => '48', 'is_active' => '1'], '/admin/inventory/create');
    $mid = (int) $q6("SELECT id FROM materials WHERE sku = 'CANVAS-380'");
    $t->equals('/admin/inventory/' . $mid, $o->location());
    $t->equals('25.500', (string) $q6("SELECT stock_quantity FROM materials WHERE id = {$mid}"));
    $pdo5->exec("UPDATE product_materials SET inventory_material_id = {$mid} WHERE code = 'canvas'");
    $o->post('/admin/inventory/' . $mid . '/movements', ['type' => 'out', 'quantity' => '99'], '/admin/inventory/' . $mid);
    $o->follow();
    $t->contains('Stock insuffisant', $o->body);
    $o->post('/admin/inventory/' . $mid . '/movements', ['type' => 'waste', 'quantity' => '0,5', 'notes' => 'Chute'], '/admin/inventory/' . $mid);
    $t->equals('25.000', (string) $q6("SELECT stock_quantity FROM materials WHERE id = {$mid}"));
    $o->get('/admin/inventory');
    $t->contains('Toile canvas 380 g', $o->body);
});
$t->test('production board: work the stages, print consumes stock, order becomes ready to ship', function (TestRunner $t) use ($o, $q6, $pdo5, &$p6): void {
    $o->post('/admin/machines', ['code' => 'EPS-P9', 'name' => 'Epson P9500', 'machine_type' => 'printer', 'status' => 'active', 'hourly_cost' => '120'], '/admin/machines');
    $machine = (int) $q6("SELECT id FROM machines WHERE code = 'EPS-P9'");
    $job = (int) $q6("SELECT id FROM production_jobs WHERE order_id = {$p6['order']}");
    $o->get('/admin/production');
    $t->equals(200, $o->status);
    $t->contains((string) $q6("SELECT job_number FROM production_jobs WHERE id = {$job}"), $o->body);
    $o->post('/admin/production/jobs/' . $job, ['priority' => 'urgent', 'machine_id' => (string) $machine, 'labor_cost' => '35'], '/admin/production/jobs/' . $job);
    $t->equals('urgent', (string) $q6("SELECT priority FROM production_jobs WHERE id = {$job}"));
    $before = (float) $q6("SELECT stock_quantity FROM materials WHERE sku = 'CANVAS-380'");
    $guard = 0;
    while ($guard++ < 12) {
        $task = $pdo5->query("SELECT id, stage, status FROM production_tasks WHERE production_job_id = {$job} AND status IN ('pending','in_progress') ORDER BY sort_order LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$task || $task['stage'] === 'ship') {
            break;
        }
        if ($task['status'] === 'pending') {
            $o->post('/admin/production/jobs/' . $job . '/tasks/' . $task['id'], ['action' => 'start'], '/admin/production/jobs/' . $job);
        }
        $o->post('/admin/production/jobs/' . $job . '/tasks/' . $task['id'], ['action' => 'done'], '/admin/production/jobs/' . $job);
    }
    $after = (float) $q6("SELECT stock_quantity FROM materials WHERE sku = 'CANVAS-380'");
    $t->assert($after < $before, "canvas consumed ({$before} → {$after})");
    $t->assert((float) $q6("SELECT material_cost FROM production_jobs WHERE id = {$job}") > 0, 'material cost booked');
    $t->equals('ready_for_shipping', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $o->get('/admin/production/jobs/' . $job);
    $t->contains('Se termine automatiquement', $o->body);
});
$t->test('shipping with tracking e-mail, COD cash recorded, delivery', function (TestRunner $t) use ($o, $base, $q6, &$p6): void {
    $due = (string) $q6("SELECT balance_due FROM orders WHERE id = {$p6['order']}");
    $o->post('/admin/orders/' . $p6['order'] . '/shipments', ['courier' => 'Amana', 'tracking_number' => 'CB000111222MA', 'tracking_url' => 'http://insecure.example', 'cod_amount' => $due, 'mark_shipped' => '1', 'notify' => '1'], '/admin/orders/' . $p6['order']);
    $o->follow();
    $t->contains('https://', $o->body, 'validation message for non-https tracking link');
    $o->post('/admin/orders/' . $p6['order'] . '/shipments', ['courier' => 'Amana', 'tracking_number' => 'CB000111222MA', 'shipping_cost' => '40', 'cod_amount' => $due, 'mark_shipped' => '1', 'notify' => '1'], '/admin/orders/' . $p6['order']);
    $t->equals('shipped', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $t->contains('CB000111222MA', (string) $q6("SELECT body FROM notifications WHERE event = 'order_status_shipped' AND related_id = {$p6['order']}"), 'tracking number e-mailed');
    $t->equals('completed', (string) $q6("SELECT status FROM production_jobs WHERE order_id = {$p6['order']}"));
    $sid = (int) $q6("SELECT id FROM shipments WHERE order_id = {$p6['order']}");
    $o->post('/admin/orders/' . $p6['order'] . '/shipments/' . $sid, ['status' => 'delivered'], '/admin/orders/' . $p6['order']);
    $t->equals('delivered', (string) $q6("SELECT status FROM orders WHERE id = {$p6['order']}"));
    $o->post('/admin/orders/' . $p6['order'] . '/payments', ['amount' => '999999', 'payment_method_id' => (string) $q6("SELECT id FROM payment_methods WHERE code = 'cod'")], '/admin/orders/' . $p6['order']);
    $o->follow();
    $t->contains('dépasse le reste à payer', $o->body);
    $o->post('/admin/orders/' . $p6['order'] . '/payments', ['amount' => $due, 'payment_method_id' => (string) $q6("SELECT id FROM payment_methods WHERE code = 'cod'"), 'reference' => 'Amana COD'], '/admin/orders/' . $p6['order']);
    $t->equals('paid', (string) $q6("SELECT payment_status FROM orders WHERE id = {$p6['order']}"));
    $c = new Browser($base);
    $c->post('/track', ['number' => $p6['number'], 'contact' => 'nadia@client.test'], '/track');
    $c->follow();
    $t->contains('Livrée', $c->body, 'customer tracking reflects delivery');
});
$t->test('phone order with a catalogue line and a custom line', function (TestRunner $t) use ($o, $q6): void {
    $o->get('/admin/orders/create');
    $t->equals(200, $o->status);
    preg_match('#<option value="(\d+:\d*)"[^>]*>#', $o->body, $m);
    $o->post('/admin/orders', [
        'source' => 'phone', 'full_name' => 'Hôtel Oasis', 'phone' => '0522 33 44 55', 'email' => 'achat@oasis.test', 'city' => 'Marrakech', 'address' => 'Route de l’Ourika km 7',
        'locale' => 'fr', 'shipping' => '0', 'lines' => [
            ['product' => $m[1] ?? '', 'quantity' => '4', 'unit_price' => ''],
            ['product' => '', 'title' => 'Triptyque lobby 3×(60×90)', 'width_cm' => '190', 'height_cm' => '90', 'quantity' => '1', 'unit_price' => '4500'],
            ['product' => '', 'title' => '', 'quantity' => '1'],
        ],
    ], '/admin/orders/create');
    $t->assert(preg_match('#^/admin/orders/(\d+)$#', $o->location(), $mm) === 1, 'redirect to the order: ' . $o->location());
    $id = (int) ($mm[1] ?? 0);
    $t->equals('phone', (string) $q6("SELECT source FROM orders WHERE id = {$id}"));
    $t->equals('confirmed', (string) $q6("SELECT status FROM orders WHERE id = {$id}"));
    $t->equals(2, (int) $q6("SELECT COUNT(*) FROM order_items WHERE order_id = {$id}"), 'empty row ignored');
});
$t->test('suppliers & purchases: reception adds stock at purchase cost', function (TestRunner $t) use ($o, $q6): void {
    $o->post('/admin/suppliers', ['name' => 'Toiles du Maroc', 'city' => 'Casablanca', 'phone' => '0522000000', 'is_active' => '1'], '/admin/suppliers');
    $sup = (int) $q6("SELECT id FROM suppliers WHERE name = 'Toiles du Maroc'");
    $mid = (int) $q6("SELECT id FROM materials WHERE sku = 'CANVAS-380'");
    $stock = (float) $q6("SELECT stock_quantity FROM materials WHERE id = {$mid}");
    $o->post('/admin/purchases', ['supplier_id' => (string) $sup, 'purchase_date' => date('Y-m-d'), 'status' => 'ordered', 'lines' => [
        ['material_id' => (string) $mid, 'description' => '', 'quantity' => '50', 'unit_cost' => '52', 'tax_rate' => '20'],
    ]], '/admin/purchases/create');
    $t->assert(preg_match('#^/admin/purchases/(\d+)$#', $o->location(), $m) === 1, 'purchase saved');
    $pid = (int) ($m[1] ?? 0);
    $t->equals('3120.00', (string) $q6("SELECT total FROM purchases WHERE id = {$pid}"));
    $o->post('/admin/purchases/' . $pid . '/receive', [], '/admin/purchases/' . $pid);
    $t->equals(number_format($stock + 50, 3, '.', ''), (string) $q6("SELECT stock_quantity FROM materials WHERE id = {$mid}"));
    $o->post('/admin/purchases/' . $pid . '/pay', ['amount' => '3120', 'payment_method' => 'bank_transfer', 'paid_at' => date('Y-m-d')], '/admin/purchases/' . $pid);
    $t->equals('3120.00', (string) $q6("SELECT amount_paid FROM purchases WHERE id = {$pid}"));
    $o->get('/admin/suppliers');
    $t->contains('Toiles du Maroc', $o->body);
});
$t->test('RBAC: designer reviews artwork but cannot change orders, run production or see stock', function (TestRunner $t) use ($base, &$p6): void {
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    foreach (['/admin/orders', '/admin/orders/' . $p6['order'], '/admin/artwork', '/admin/production'] as $p) {
        $d->get($p);
        $t->equals(200, $d->status, $p);
    }
    foreach (['/admin/inventory', '/admin/purchases', '/admin/suppliers', '/admin/machines', '/admin/orders/create'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $d->post('/admin/orders/' . $p6['order'] . '/status', ['status' => 'returned'], '/admin/orders');
    $t->equals(403, $d->status, 'status change forbidden');
    $d->post('/admin/orders/' . $p6['order'] . '/payments', ['amount' => '1', 'payment_method_id' => '1'], '/admin/orders');
    $t->equals(403, $d->status, 'payments forbidden');
});
$t->test('Phase 6 admin pages render in Arabic (RTL)', function (TestRunner $t) use ($o, &$p6): void {
    $o->get('/lang/ar');
    foreach (['/admin/orders', '/admin/orders/' . $p6['order'], '/admin/artwork/' . $p6['item'], '/admin/production', '/admin/inventory', '/admin/purchases', '/admin/suppliers', '/admin/machines', '/admin/orders/create'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});

$t->section('Quotations, invoices, credit notes, payments & finance (Phase 7)');
$p7 = ['quote' => 0, 'order' => 0, 'invoice' => 0];
$t->test('quotation: create, send, customer views the PDF and accepts online, converted into an order', function (TestRunner $t) use ($o, $base, $q6, &$p7): void {
    $o->post('/admin/quotations', [
        'customer_name' => 'Yassine Alami', 'customer_company' => 'Hôtel Kasbah', 'customer_ice' => '001234567000088', 'customer_email' => 'yassine@kasbah.test',
        'customer_phone' => '0524 11 22 33', 'customer_address' => 'Route d’Amizmiz, Marrakech', 'issue_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d', strtotime('+15 days')),
        'locale' => 'fr', 'terms' => 'Acompte 50 %', 'lines' => [
            ['description' => 'Toiles chambres 40×60', 'specifications' => 'Toile canvas, bords miroir', 'quantity' => '20', 'unit_price' => '250', 'tax_rate' => '20'],
            ['description' => 'Grand format lobby 150×100', 'quantity' => '1', 'unit_price' => '2 400,00', 'discount' => '200', 'tax_rate' => '20'],
            ['description' => '', 'unit_price' => ''],
        ],
    ], '/admin/quotations/create');
    $t->assert(preg_match('#^/admin/quotations/(\d+)$#', $o->location(), $m) === 1, 'saved: ' . $o->location());
    $p7['quote'] = (int) ($m[1] ?? 0);
    $t->equals('8640.00', (string) $q6("SELECT total FROM quotations WHERE id = {$p7['quote']}"), '(5000 + 2200) × 1.2');
    $o->get('/admin/quotations/' . $p7['quote'] . '/pdf');
    $t->equals('application/pdf', $o->headers['content-type'] ?? '');
    $t->assert(str_starts_with($o->body, '%PDF-'), 'quotation PDF');
    $o->post('/admin/quotations/' . $p7['quote'] . '/send', ['message' => 'Comme convenu au téléphone.'], '/admin/quotations/' . $p7['quote']);
    $o->follow();
    $t->assert(preg_match('#value="https?://[^"]+/quote/([a-f0-9]{64})"#', $o->body, $mm) === 1, 'share link shown once');
    $raw = $mm[1] ?? '';
    $t->contains('/quote/' . $raw, (string) $q6("SELECT body FROM notifications WHERE event = 'quotation_sent' AND related_id = {$p7['quote']}"), 'e-mailed link');
    $c = new Browser($base);
    $c->get('/quote/' . $raw);
    $t->equals(200, $c->status);
    $t->contains('Toiles chambres 40×60', $c->body);
    $t->contains('noindex', strtolower($c->headers['x-robots-tag'] ?? ''));
    $c->get('/quote/' . $raw . '/pdf');
    $t->assert(str_starts_with($c->body, '%PDF-'), 'customer PDF');
    $c->get('/quote/' . str_repeat('0', 64));
    $t->equals(404, $c->status);
    $c->post('/quote/' . $raw, ['decision' => 'accept', 'comment' => 'Livraison avant le 15 svp'], '/quote/' . $raw);
    $c->follow();
    $t->contains('Merci !', $c->body);
    $t->equals('accepted', (string) $q6("SELECT status FROM quotations WHERE id = {$p7['quote']}"));
    $o->post('/admin/quotations/' . $p7['quote'] . '/convert', ['address' => 'Route d’Amizmiz km 12', 'city' => 'Marrakech', 'phone' => '0524112233'], '/admin/quotations/' . $p7['quote']);
    $t->assert(preg_match('#^/admin/orders/(\d+)$#', $o->location(), $om) === 1, 'converted: ' . $o->location());
    $p7['order'] = (int) ($om[1] ?? 0);
    $t->equals('8640.00', (string) $q6("SELECT grand_total FROM orders WHERE id = {$p7['order']}"));
    $t->equals('converted', (string) $q6("SELECT status FROM quotations WHERE id = {$p7['quote']}"));
});
$t->test('invoice from the order: draft without number, issue + e-mail, integrity badge, PDF, private customer link', function (TestRunner $t) use ($o, $base, $q6, &$p7): void {
    $o->get('/admin/orders/' . $p7['order']);
    $t->contains('Créer la facture', $o->body);
    $o->post('/admin/invoices/from-order/' . $p7['order'], [], '/admin/orders/' . $p7['order']);
    $t->assert(preg_match('#^/admin/invoices/(\d+)$#', $o->location(), $m) === 1, 'draft: ' . $o->location());
    $p7['invoice'] = (int) ($m[1] ?? 0);
    $t->equals(null, $q6("SELECT invoice_number FROM invoices WHERE id = {$p7['invoice']}") ?: null);
    $o->post('/admin/invoices/' . $p7['invoice'], ['customer_name' => 'Yassine Alami', 'customer_company' => 'Hôtel Kasbah SARL', 'customer_ice' => '001234567000088', 'customer_email' => 'yassine@kasbah.test', 'locale' => 'fr'], '/admin/invoices/' . $p7['invoice'] . '/edit');
    $t->equals('Hôtel Kasbah SARL', (string) $q6("SELECT customer_company FROM invoices WHERE id = {$p7['invoice']}"));
    $o->post('/admin/invoices/' . $p7['invoice'] . '/issue', ['send' => '1'], '/admin/invoices/' . $p7['invoice']);
    $o->follow();
    $number = (string) $q6("SELECT invoice_number FROM invoices WHERE id = {$p7['invoice']}");
    $t->assert(preg_match('/^FAC-' . date('Y') . '-\d{6}$/', $number) === 1, 'numbered at issue: ' . $number);
    $t->contains('Intègre', $o->body);
    $t->equals('8640.00', (string) $q6("SELECT total_ttc FROM invoices WHERE id = {$p7['invoice']}"));
    $o->get('/admin/invoices/' . $p7['invoice'] . '/pdf');
    $t->assert(str_starts_with($o->body, '%PDF-'), 'invoice PDF');
    $body = (string) $q6("SELECT body FROM notifications WHERE event = 'invoice_sent' AND related_id = {$p7['invoice']}");
    $t->assert(preg_match('#/invoice/' . $p7['invoice'] . '/([a-f0-9]{64})#', $body, $lm) === 1, 'download link e-mailed');
    $c = new Browser($base);
    $c->get('/invoice/' . $p7['invoice'] . '/' . ($lm[1] ?? ''));
    $t->equals('application/pdf', $c->headers['content-type'] ?? '');
    $c->get('/invoice/' . $p7['invoice'] . '/' . str_repeat('a', 64));
    $t->equals(404, $c->status, 'wrong token');
    $o->post('/admin/invoices/' . $p7['invoice'] . '/delete', [], '/admin/invoices/' . $p7['invoice']);
    $o->follow();
    $t->contains('un document émis se corrige par un avoir', $o->body);
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM invoices WHERE id = {$p7['invoice']}"), 'issued invoice kept');
    $o->post('/admin/invoices/from-order/' . $p7['order'], [], '/admin/orders/' . $p7['order']);
    $o->follow();
    $t->contains('déjà une facture', $o->body, 'one invoice per order');
});
$t->test('payment on the order updates the invoice; partial then final credit note; refund capped', function (TestRunner $t) use ($o, $q6, &$p7): void {
    $bank = (string) $q6("SELECT id FROM payment_methods WHERE code = 'bank_transfer'");
    $o->post('/admin/orders/' . $p7['order'] . '/payments', ['amount' => '4320', 'payment_method_id' => $bank, 'reference' => 'Acompte 50 %'], '/admin/orders/' . $p7['order']);
    $t->equals('partially_paid', (string) $q6("SELECT status FROM invoices WHERE id = {$p7['invoice']}"));
    $o->post('/admin/invoices/' . $p7['invoice'] . '/credit', ['mode' => 'partial', 'amount' => '240', 'reason' => 'Geste commercial'], '/admin/invoices/' . $p7['invoice']);
    $t->assert(preg_match('#^/admin/invoices/(\d+)$#', $o->location(), $m) === 1 && (int) $m[1] !== $p7['invoice'], 'credit note page');
    $t->assert(preg_match('/^AV-' . date('Y') . '-\d{6}$/', (string) $q6('SELECT invoice_number FROM invoices WHERE id = ' . (int) $m[1])) === 1, 'AV number');
    $o->post('/admin/orders/' . $p7['order'] . '/refunds', ['amount' => '5000', 'payment_method_id' => $bank, 'reason' => 'Trop'], '/admin/orders/' . $p7['order']);
    $o->follow();
    $t->contains('ne peut pas dépasser le montant encaissé', $o->body);
    $o->post('/admin/orders/' . $p7['order'] . '/refunds', ['amount' => '240', 'payment_method_id' => $bank, 'reason' => 'Geste commercial remboursé'], '/admin/orders/' . $p7['order']);
    $t->equals('partially_refunded', (string) $q6("SELECT payment_status FROM orders WHERE id = {$p7['order']}"));
    $o->post('/admin/invoices/' . $p7['invoice'] . '/credit', ['mode' => 'partial', 'amount' => '8400', 'reason' => 'Annulation du solde'], '/admin/invoices/' . $p7['invoice']);
    $t->equals('cancelled', (string) $q6("SELECT status FROM invoices WHERE id = {$p7['invoice']}"), 'fully credited → cancelled, never deleted');
    $o->get('/admin/invoices/' . $p7['invoice']);
    $t->contains('Facture annulée par avoir', $o->body);
    $o->get('/admin/payments?type=refund');
    $t->contains('Geste commercial remboursé', $o->body);
});
$t->test('standalone invoice: typed lines, issue, payment on the invoice, customer download from the account', function (TestRunner $t) use ($o, $base, $q6): void {
    $salma = (int) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $o->post('/admin/invoices', ['customer_id' => (string) $salma, 'customer_name' => 'Salma Alaoui', 'customer_email' => 'salma@client.test', 'locale' => 'ar', 'lines' => [
        ['description' => 'Atelier décoration (2 h)', 'quantity' => '2', 'unit_price' => '300', 'tax_rate' => '20'],
    ]], '/admin/invoices/create');
    $t->assert(preg_match('#^/admin/invoices/(\d+)$#', $o->location(), $m) === 1, 'draft saved');
    $id = (int) ($m[1] ?? 0);
    $o->post('/admin/invoices/' . $id . '/issue', [], '/admin/invoices/' . $id);
    $t->equals('720.00', (string) $q6("SELECT total_ttc FROM invoices WHERE id = {$id}"));
    $o->get('/admin/invoices/' . $id . '/pdf');
    $t->assert(str_starts_with($o->body, '%PDF-'), 'Arabic invoice PDF');
    $o->post('/admin/invoices/' . $id . '/payments', ['amount' => '720', 'payment_method_id' => (string) $q6("SELECT id FROM payment_methods WHERE code = 'cod'")], '/admin/invoices/' . $id);
    $t->equals('paid', (string) $q6("SELECT status FROM invoices WHERE id = {$id}"));
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $c->get('/account/invoices/' . $id);
    $t->equals('application/pdf', $c->headers['content-type'] ?? '', 'own invoice');
    $x = new Browser($base);
    $x->post('/account/login', ['email' => 'other@client.test', 'password' => 'Client2026'], '/account/login');
    $x->get('/account/invoices/' . $id);
    $t->equals(404, $x->status, 'not another customer\'s');
});
$t->test('expenses with a private receipt; finance overview from recorded documents', function (TestRunner $t) use ($o, $q6): void {
    $pdf = sys_get_temp_dir() . '/bwa-receipt.pdf';
    file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    $o->post('/admin/expenses', ['expense_date' => date('Y-m-d'), 'category' => 'rent', 'description' => 'Loyer atelier', 'amount' => '6 000,00', 'tax_amount' => '1000', 'payment_method' => 'bank_transfer'],
        '/admin/expenses', ['receipt' => [$pdf, 'application/pdf', 'loyer.pdf']]);
    $id = (int) $q6("SELECT id FROM expenses WHERE description = 'Loyer atelier' ORDER BY id DESC LIMIT 1");
    $t->assert($id > 0, 'expense saved');
    $t->equals('6000.00', (string) $q6("SELECT amount FROM expenses WHERE id = {$id}"));
    $o->get('/admin/expenses/' . $id . '/receipt');
    $t->equals('application/pdf', $o->headers['content-type'] ?? '');
    $o->post('/admin/expenses', ['expense_date' => date('Y-m-d'), 'category' => 'rent', 'description' => 'Erreur', 'amount' => '100', 'tax_amount' => '100'], '/admin/expenses');
    $o->follow();
    $t->contains('La TVA doit être inférieure', $o->body);
    $o->get('/admin/finance');
    $t->equals(200, $o->status);
    $t->contains('TVA collectée', $o->body);
    $t->contains('id="dashboard-data"', $o->body);
    $t->contains('Loyer', $o->body);
    $o->get('/admin/finance?period=year');
    $t->equals(200, $o->status);
    @unlink($pdf);
});
$t->test('RBAC: designer has no access to documents and finance; Arabic rendering of Phase 7 pages', function (TestRunner $t) use ($base, $o, &$p7): void {
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    foreach (['/admin/quotations', '/admin/invoices', '/admin/payments', '/admin/expenses', '/admin/finance', '/admin/invoices/' . $p7['invoice'] . '/pdf'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $o->get('/lang/ar');
    foreach (['/admin/quotations', '/admin/quotations/' . $p7['quote'], '/admin/quotations/create', '/admin/invoices', '/admin/invoices/' . $p7['invoice'], '/admin/invoices/create', '/admin/payments', '/admin/expenses', '/admin/finance'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});

$t->section('SEO, reports, notifications, backups & security (Phase 8)');
$p8 = (string) $q6("SELECT p.slug FROM products p WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) ORDER BY p.id LIMIT 1");
$t->test('SEO: hreflang + localized canonical, sitemap.xml, robots.txt, noindex on private areas', function (TestRunner $t) use ($base, $p8): void {
    $g = new Browser($base);
    $g->get('/product/' . $p8);
    $t->contains('hreflang="ar" href="' . $base . '/product/' . $p8 . '?lang=ar"', $g->body);
    $t->contains('rel="canonical" href="' . $base . '/product/' . $p8 . '"', $g->body);
    $g->get('/product/' . $p8 . '?lang=ar');
    $t->contains('rel="canonical" href="' . $base . '/product/' . $p8 . '?lang=ar"', $g->body, 'Arabic page canonical');
    $t->contains('dir="rtl"', $g->body);
    $g->get('/lang/fr');
    $g->get('/sitemap.xml');
    $t->equals(200, $g->status);
    $t->contains('application/xml', $g->headers['content-type'] ?? '');
    $t->assert(simplexml_load_string($g->body) !== false, 'valid XML');
    $t->contains('/product/' . $p8 . '?lang=ar</loc>', $g->body);
    $g->get('/robots.txt');
    $t->contains('Sitemap: ' . $base . '/sitemap.xml', $g->body);
    $t->assert(!str_contains($g->body, 'Disallow: /admin'), 'admin path not advertised');
    $g->get('/cart');
    $t->contains('noindex', $g->headers['x-robots-tag'] ?? '');
    $g->get('/admin/login');
    $t->contains('noindex', $g->headers['x-robots-tag'] ?? '');
    $g->get('/shop');
    $t->assert(!isset($g->headers['x-robots-tag']), 'shop indexable');
});
$t->test('open redirect via a look-alike Referer is refused', function (TestRunner $t) use ($base): void {
    $g = new Browser($base);
    $g->request('GET', '/lang/ar', null, [], ['Referer: ' . $base . '.evil.example/phish']);
    $t->assert(!str_contains($g->location(), 'evil'), 'stays on the site: ' . ($g->headers['location'] ?? ''));
    $g->request('GET', '/lang/fr', null, [], ['Referer: ' . $base . '/shop']);
    $t->equals('/shop', $g->location());
});
$t->test('reports: every tab renders, CSV export downloads', function (TestRunner $t) use ($o): void {
    foreach (['sales', 'products', 'categories', 'customers', 'cities', 'channels', 'production', 'inventory', 'expenses', 'catalogue'] as $r) {
        $o->get('/admin/reports?report=' . $r . '&period=year');
        $t->equals(200, $o->status, $r);
    }
    $o->get('/admin/reports?report=sales&period=year&group=month');
    $t->contains('id="dashboard-data"', $o->body);
    $o->get('/admin/reports?report=products&period=year&export=csv');
    $t->contains('text/csv', $o->headers['content-type'] ?? '');
    $t->contains('attachment', $o->headers['content-disposition'] ?? '');
    $t->assert(str_starts_with($o->body, "\xEF\xBB\xBF"), 'BOM for Excel');
    $t->contains(';', $o->body);
});
$t->test('notifications: a storefront order alerts the team; opening marks it read and lands on the order', function (TestRunner $t) use ($o, $base, $q6, $p8): void {
    $o->post('/admin/notifications/read-all', [], '/admin');
    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY sort_order LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->post('/checkout', ['full_name' => 'Omar Tazi', 'phone' => '0661 00 11 22', 'email' => 'omar@client.test', 'country' => 'MA', 'city' => 'Fès',
        'address' => '3 rue Talaa Kebira', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $number = substr($g->location(), strlen('/order/confirmation/'));
    $t->assert(str_starts_with($number, 'BWA-'), 'order placed');
    $o->get('/admin');
    $t->contains('class="notif-count"', $o->body, 'unread badge');
    $t->contains($number, $o->body, 'listed in the bell');
    $nid = (string) $q6("SELECT n.id FROM notifications n JOIN users u ON u.id = n.user_id WHERE u.email = 'owner@berradi.test' AND n.event = 'order_new' ORDER BY n.id DESC LIMIT 1");
    $o->get('/admin/notifications/' . $nid);
    $t->assert(preg_match('#^/admin/orders/\d+$#', $o->location()) === 1, 'goes to the order: ' . $o->location());
    $t->equals('read', (string) $q6("SELECT status FROM notifications WHERE id = {$nid}"));
    $o->get('/admin/notifications');
    $t->contains($number, $o->body);
    $o->get('/admin/notifications/emails');
    $t->equals(200, $o->status);
    $t->contains('omar@client.test', $o->body, 'customer confirmation logged');
    $eid = (string) $q6("SELECT id FROM notifications WHERE channel = 'email' AND recipient = 'omar@client.test' ORDER BY id DESC LIMIT 1");
    $o->get('/admin/notifications/emails/' . $eid);
    $t->contains($number, $o->body);
    $t->assert(!str_contains($o->body, '<table role="presentation"'), 'stored HTML shown as text, not rendered');
});
$t->test('backups: create, list, download (gzip), delete; customer data export', function (TestRunner $t) use ($o, $q6): void {
    $o->post('/admin/backups', [], '/admin/backups');
    $o->follow();
    $t->assert(preg_match('#(bwa-db-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz)#', $o->body, $m) === 1, 'listed');
    $o->get('/admin/backups/' . $m[1]);
    $t->equals('application/gzip', $o->headers['content-type'] ?? '');
    $t->assert(str_contains((string) gzdecode($o->body), 'CREATE TABLE `orders`'), 'real dump');
    $o->get('/admin/backups/..%2F..%2F.env');
    $t->assert(in_array($o->status, [403, 404], true), 'no traversal (' . $o->status . ')');
    $o->get('/admin/backups/bwa-db-20200101-000000-deadbeef.sql.gz');
    $t->equals(404, $o->status, 'unknown backup');
    $o->post('/admin/backups/' . $m[1] . '/delete', [], '/admin/backups');
    $o->get('/admin/backups');
    $t->assert(!str_contains($o->body, $m[1]), 'deleted');
    $o->post('/admin/backups/settings', ['backup_auto' => '1', 'backup_keep' => '7', 'retention_unordered_days' => '30', 'retention_ordered_days' => '365', 'retention_logs_days' => '365', 'retention_notifications_days' => '180', 'retention_carts_days' => '60'], '/admin/backups');
    $t->equals('60', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'retention_carts_days'"));
    $cid = (string) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $o->get('/admin/customers/' . $cid . '/export');
    $t->contains('application/json', $o->headers['content-type'] ?? '');
    $data = json_decode($o->body, true);
    $t->equals('salma@client.test', $data['customer']['email'] ?? null);
    $t->assert(!str_contains($o->body, 'password_hash'), 'no password hash');
});
$t->test('maintenance shows the security self-check; RBAC on Phase 8 pages; Arabic rendering', function (TestRunner $t) use ($o, $base): void {
    $o->get('/admin/maintenance');
    $t->contains('Contrôle de sécurité', $o->body);
    $t->contains('Installateur verrouillé', $o->body);
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    foreach (['/admin/reports', '/admin/backups', '/admin/notifications/emails'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $d->get('/admin/notifications');
    $t->equals(200, $d->status, 'own notifications');
    $o->get('/lang/ar');
    foreach (['/admin/reports', '/admin/reports?report=inventory', '/admin/notifications', '/admin/notifications/emails', '/admin/backups', '/admin/maintenance'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});

$t->section('Shipping, coupons, reviews, content & newsletter back office (Phase 9)');
$t->test('shipping: new zone + city rate drives the cart estimate; duplicate city (accents ignored) refused', function (TestRunner $t) use ($o, $base, $q6, $p8): void {
    $o->post('/admin/shipping/zones', ['name' => 'Moyen Atlas', 'default_price' => '50', 'min_days' => '2', 'max_days' => '4', 'is_active' => '1'], '/admin/shipping');
    $zone = (string) $q6("SELECT id FROM shipping_zones WHERE name = 'Moyen Atlas'");
    $t->assert($zone !== '', 'zone created');
    $o->post('/admin/shipping/rates', ['shipping_zone_id' => $zone, 'city' => 'Ifrane', 'price' => '55,00', 'free_shipping_threshold' => '', 'min_days' => '2', 'max_days' => '4', 'is_active' => '1'], '/admin/shipping');
    $t->equals('55.00', (string) $q6("SELECT price FROM shipping_rates WHERE city = 'Ifrane'"));
    $existing = (string) $q6('SELECT city FROM shipping_rates WHERE id <> (SELECT id FROM shipping_rates WHERE city = \'Ifrane\') ORDER BY id LIMIT 1');
    $o->post('/admin/shipping/rates', ['shipping_zone_id' => $zone, 'city' => mb_strtoupper(strtr($existing, ['è' => 'e', 'é' => 'e'])), 'price' => '10', 'min_days' => '1', 'max_days' => '2', 'is_active' => '1'], '/admin/shipping');
    $o->follow();
    $t->contains('a déjà un tarif', $o->body);
    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->get('/cart');
    $g->json('/cart/shipping', ['city' => 'ifrane']);
    $t->equals('55,00 DH', $g->data()['shipping'] ?? null, 'rate applied');
});
$t->test('coupons: create, validation, customer applies it in the cart; used code can only be deactivated', function (TestRunner $t) use ($o, $base, $q6, $p8): void {
    $o->post('/admin/coupons', ['code' => 'ete15', 'discount_type' => 'percent', 'discount_value' => '150', 'is_active' => '1'], '/admin/coupons');
    $o->follow();
    $t->contains('Pourcentage entre 0 et 100', $o->body);
    $o->post('/admin/coupons', ['code' => 'ete15', 'description' => 'Soldes d’été', 'discount_type' => 'percent', 'discount_value' => '15', 'max_discount_amount' => '200', 'usage_limit' => '100', 'is_active' => '1'], '/admin/coupons');
    $t->equals('ETE15', (string) $q6("SELECT code FROM coupons WHERE code = 'ETE15'"));
    $o->post('/admin/coupons', ['code' => 'Ete15', 'discount_type' => 'fixed', 'discount_value' => '10', 'is_active' => '1'], '/admin/coupons');
    $o->follow();
    $t->contains('existe déjà', $o->body);
    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->post('/cart/coupon', ['code' => 'ete15'], '/cart');
    $g->get('/cart');
    $t->contains('ETE15', $g->body, 'applied');
    $used = (string) $q6("SELECT c.id FROM coupons c JOIN coupon_redemptions r ON r.coupon_id = c.id LIMIT 1");
    if ($used !== '') {
        $o->post('/admin/coupons/' . $used . '/delete', [], '/admin/coupons');
        $t->equals(1, (int) $q6("SELECT COUNT(*) FROM coupons WHERE id = {$used}"), 'kept');
        $t->equals(0, (int) $q6("SELECT is_active FROM coupons WHERE id = {$used}"), 'deactivated');
    }
});
$t->test('reviews: a delivered customer reviews a product, moderation publishes it on the product page', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $mkJpeg): void {
    $salma = (string) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $prod = $pdo5->query("SELECT p.id, p.slug, p.title FROM products p WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) ORDER BY p.id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $o->post('/admin/orders', ['source' => 'phone', 'full_name' => 'Salma Alaoui', 'phone' => '0612345678', 'email' => 'salma@client.test', 'city' => 'Rabat', 'address' => '1 rue Test', 'locale' => 'fr', 'shipping' => '0',
        'lines' => [['product' => $prod['id'] . ':' . $q6("SELECT id FROM product_variants WHERE product_id = {$prod['id']} AND is_active = 1 LIMIT 1"), 'quantity' => '1', 'unit_price' => '']]], '/admin/orders/create');
    $oid = (int) substr($o->location(), strlen('/admin/orders/'));
    $number = (string) $q6("SELECT order_number FROM orders WHERE id = {$oid}");
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $c->post('/account/orders/' . $number . '/review', ['product_id' => (string) $prod['id'], 'rating' => '5', 'body' => 'Superbe qualité'], '/account/orders/' . $number);
    $t->equals(404, $c->status, 'not delivered yet: no review');
    $pdo5->exec("UPDATE orders SET status = 'delivered', delivered_at = NOW() WHERE id = {$oid}");
    $c->get('/account/orders/' . $number);
    $t->contains('Donnez votre avis', $c->body);
    $c->post('/account/orders/' . $number . '/review', ['product_id' => (string) $prod['id'], 'rating' => '4', 'body' => 'Photo refusée'], '/account/orders/' . $number, ['photo' => [__FILE__, 'image/jpeg', 'faux.jpg']]);
    $t->equals('0', (string) $q6("SELECT COUNT(*) FROM reviews WHERE order_id = {$oid}"), 'a fake photo is refused (review not stored)');
    $c->post('/account/orders/' . $number . '/review', ['product_id' => (string) $prod['id'], 'rating' => '4', 'title' => 'Très belle toile', 'body' => 'Couleurs fidèles, emballage soigné, livrée en 3 jours.'], '/account/orders/' . $number, ['photo' => [$mkJpeg(1600, 1200), 'image/jpeg', 'chez-moi.jpg']]);
    $rid = (string) $q6("SELECT id FROM reviews WHERE order_id = {$oid}");
    $t->assert((bool) preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', (string) $q6("SELECT image_path FROM reviews WHERE id = {$rid}")), 'photo stored privately (random name)');
    $c->get('/review-photo/' . $rid . '/thumb');
    $t->equals(404, $c->status, 'photo not public before moderation');
    $o->get('/admin/reviews/' . $rid . '/photo/thumb');
    $t->equals(200, $o->status, 'staff can see it');
    $t->equals('image/jpeg', explode(';', (string) ($o->headers['content-type'] ?? ''))[0]);
    $t->assert($rid !== '', 'stored');
    $t->equals('0', (string) $q6("SELECT is_approved FROM reviews WHERE id = {$rid}"), 'pending moderation');
    $t->equals('1', (string) $q6("SELECT is_verified_purchase FROM reviews WHERE id = {$rid}"));
    $c->post('/account/orders/' . $number . '/review', ['product_id' => (string) $prod['id'], 'rating' => '1', 'body' => 'Deuxième avis interdit'], '/account/orders/' . $number);
    $t->equals(404, $c->status, 'one review per product and order');
    $g = new Browser($base);
    $g->get('/product/' . $prod['slug']);
    $t->assert(!str_contains($g->body, 'Couleurs fidèles'), 'not published before moderation');
    $o->get('/admin/reviews');
    $t->contains('Couleurs fidèles', $o->body);
    $o->post('/admin/reviews/' . $rid, ['action' => 'approve'], '/admin/reviews');
    $g->get('/product/' . $prod['slug']);
    $t->contains('Couleurs fidèles', $g->body, 'published');
    $t->contains('/review-photo/' . $rid . '/thumb', $g->body, 'customer photo shown with the review');
    $t->contains('Photos de nos clients (1)', $g->body);
    $g->get('/review-photo/' . $rid . '/full');
    $t->equals(200, $g->status);
    $t->assert(!str_contains($g->body, 'Exif'), 'metadata removed (re-encoded)');
    $g->get('/review-photo/' . $rid . '/original');
    $t->equals(404, $g->status, 'unknown size');
    $file = (string) $q6("SELECT image_path FROM reviews WHERE id = {$rid}");
    $g->get('/storage/reviews/' . $file);
    $t->assert($g->status !== 200, 'storage never served');
    $o->post('/admin/reviews/' . $rid, ['action' => 'remove_photo'], '/admin/reviews?status=approved');
    $t->equals('', (string) $q6("SELECT COALESCE(image_path, '') FROM reviews WHERE id = {$rid}"), 'photo removed, review kept');
    $g->get('/review-photo/' . $rid . '/thumb');
    $t->equals(404, $g->status);
});
$t->test('content: FAQ in French and Arabic, banner with image, gallery hidden without consent', function (TestRunner $t) use ($o, $base, $q6, $jpeg, $mkJpeg): void {
    $o->post('/admin/content/faqs', ['question' => 'Puis-je choisir la taille exacte ?', 'answer' => 'Oui, au centimètre près dans le configurateur.', 'ar_question' => 'هل يمكنني اختيار المقاس بالضبط؟', 'ar_answer' => 'نعم، بالسنتيمتر في أداة التخصيص.', 'sort_order' => '1', 'is_active' => '1'], '/admin/content?tab=faqs');
    $g = new Browser($base);
    $g->get('/faq');
    $t->contains('Puis-je choisir la taille exacte', $g->body);
    $g->get('/faq?lang=ar');
    $t->contains('هل يمكنني اختيار المقاس بالضبط', $g->body);
    $o->post('/admin/content/banners', ['position' => 'hero', 'title' => 'Collection Ramadan', 'link_url' => 'javascript:alert(1)', 'is_active' => '1'], '/admin/content', ['image' => [$mkJpeg(2000, 900), 'image/jpeg', 'b.jpg']]);
    $o->follow();
    $t->assert(str_contains($o->body, 'is-invalid') || str_contains($o->body, 'alert-danger'), 'unsafe link refused');
    $o->post('/admin/content/banners', ['position' => 'hero', 'title' => 'Collection Ramadan', 'subtitle' => 'Nouvelles toiles', 'button_text' => 'Découvrir', 'link_url' => '/collections', 'sort_order' => '0', 'is_active' => '1'], '/admin/content', ['image' => [$mkJpeg(2000, 900), 'image/jpeg', 'b.jpg']]);
    $t->assert((int) $q6("SELECT COUNT(*) FROM banners WHERE title = 'Collection Ramadan'") === 1, 'banner saved');
    $g->get('/lang/fr');
    $g->get('/');
    $t->contains('Collection Ramadan', $g->body, 'shown on the home page');
    $o->post('/admin/content/gallery', ['title' => 'Salon à Casablanca', 'city' => 'Casablanca', 'is_active' => '1'], '/admin/content', ['image' => [$mkJpeg(1200, 900), 'image/jpeg', 'g.jpg']]);
    $t->equals(0, (int) $q6("SELECT customer_consent FROM gallery_items WHERE title = 'Salon à Casablanca'"));
    $g->get('/');
    $t->assert(!str_contains($g->body, 'Salon à Casablanca'), 'not published without consent');
});
$t->test('newsletter list, CSV export, unsubscribe; RBAC and Arabic on the new pages', function (TestRunner $t) use ($o, $base, $q6): void {
    $g = new Browser($base);
    $g->get('/');
    $g->request('POST', '/newsletter', ['email' => 'amina.news@client.test', 'consent' => '1', '_token' => $g->token()], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $o->get('/admin/newsletter');
    $t->equals(200, $o->status);
    $t->contains('amina.news@client.test', $o->body);
    $t->assert(!str_contains($o->body, 'fan@client.test'), 'unsubscribed addresses are in their own tab');
    $o->get('/admin/newsletter?status=unsubscribed');
    $t->contains('fan@client.test', $o->body);
    $o->get('/admin/newsletter?export=csv');
    $t->contains('text/csv', $o->headers['content-type'] ?? '');
    $t->contains('amina.news@client.test', $o->body);
    $sid = (string) $q6("SELECT id FROM newsletter_subscribers WHERE email = 'amina.news@client.test'");
    $o->post('/admin/newsletter/' . $sid . '/unsubscribe', [], '/admin/newsletter');
    $t->equals('unsubscribed', (string) $q6("SELECT status FROM newsletter_subscribers WHERE id = {$sid}"));
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    foreach (['/admin/shipping', '/admin/coupons', '/admin/reviews', '/admin/content', '/admin/newsletter'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $o->get('/lang/ar');
    foreach (['/admin/shipping', '/admin/coupons', '/admin/reviews?status=all', '/admin/content', '/admin/content?tab=faqs', '/admin/newsletter'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});

$t->section('v1.1: payment methods & CMI card payment, "Sur mon mur", SEO tools, tracking & consent');
$cmiKey = 'TESTKEY|123';
// the signing function is used as the bank would (pure function, no framework needed)
require_once __DIR__ . '/../app/Services/Payments/PaymentGatewayInterface.php';
require_once __DIR__ . '/../app/Services/Payments/CmiGateway.php';
$t->test('payment methods page: FR/AR texts, limits, new offline method, used methods only deactivated', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $p8): void {
    $o->get('/admin/payment-methods');
    $t->equals(200, $o->status);
    $t->contains('Paiement à la livraison', $o->body);
    $t->contains('PayPal n’accepte pas le dirham', $o->body);
    $cod = (int) $q6("SELECT id FROM payment_methods WHERE code = 'cod'");
    $o->post('/admin/payment-methods/' . $cod, ['name' => 'Paiement à la livraison', 'ar_name' => 'الدفع عند الاستلام', 'description' => 'Espèces au livreur.', 'max_order_amount' => '5', 'sort_order' => '1', 'is_active' => '1'], '/admin/payment-methods');
    $t->equals('5.00', (string) $q6("SELECT max_order_amount FROM payment_methods WHERE id = {$cod}"));
    $t->equals('الدفع عند الاستلام', (string) $q6("SELECT value FROM translations WHERE entity_type = 'payment_method' AND entity_id = {$cod} AND field = 'name'"));
    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->get('/checkout');
    $t->assert(!str_contains($g->body, 'value="cod"'), 'cash on delivery hidden above its maximum');
    $g->post('/checkout', ['full_name' => 'Test Limite', 'phone' => '0611111111', 'email' => 'limite@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '1 rue des Limites', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM orders WHERE customer_email = 'limite@client.test'"), 'refused on the server too');
    $o->post('/admin/payment-methods/' . $cod, ['name' => 'Paiement à la livraison', 'ar_name' => 'الدفع عند الاستلام', 'max_order_amount' => '', 'sort_order' => '1', 'is_active' => '1'], '/admin/payment-methods');
    $o->post('/admin/payment-methods', ['name' => 'Cash Plus / Wafacash', 'description' => 'Envoi au nom de la société.', 'instructions' => 'Envoyez le reçu par WhatsApp.', 'sort_order' => '5', 'is_active' => '1'], '/admin/payment-methods');
    $new = (int) $q6("SELECT id FROM payment_methods WHERE code = 'cash_plus_wafacash'");
    $t->assert($new > 0, 'code generated from the name');
    $g->get('/checkout');
    $t->contains('Cash Plus / Wafacash', $g->body);
    $o->post('/admin/payment-methods/' . $new . '/delete', [], '/admin/payment-methods');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM payment_methods WHERE id = {$new}"), 'unused: deleted');
    $o->post('/admin/payment-methods/' . $cod . '/delete', [], '/admin/payment-methods');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM payment_methods WHERE id = {$cod}"), 'used: kept');
    $t->equals(0, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$cod}"), 'deactivated');
    // the last active offline method cannot be switched off
    $pdo5->exec("UPDATE payment_methods SET is_active = 0 WHERE is_online = 0 AND code <> 'bank_transfer'");
    $bt = (int) $q6("SELECT id FROM payment_methods WHERE code = 'bank_transfer'");
    $o->post('/admin/payment-methods/' . $bt, ['name' => 'Virement bancaire', 'sort_order' => '2'], '/admin/payment-methods');
    $o->follow();
    $t->contains('Gardez au moins un moyen de paiement hors ligne actif', $o->body);
    $t->equals(1, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$bt}"));
    $pdo5->exec("UPDATE payment_methods SET is_active = 1 WHERE code IN ('cod','manual')");
});
$t->test('CMI: cannot be activated without credentials; credentials stored encrypted and never shown', function (TestRunner $t) use ($o, $q6, $cmiKey): void {
    $cmi = (int) $q6("SELECT id FROM payment_methods WHERE code = 'cmi'");
    $o->post('/admin/payment-methods/' . $cmi, ['name' => 'Carte bancaire (CMI)', 'sort_order' => '4', 'is_active' => '1', 'test_mode' => '1'], '/admin/payment-methods');
    $o->follow();
    $t->contains('Renseignez les identifiants', $o->body);
    $t->equals(0, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$cmi}"));
    $o->post('/admin/payment-methods/' . $cmi, ['name' => 'Carte bancaire (CMI)', 'ar_name' => 'البطاقة البنكية', 'sort_order' => '4', 'is_active' => '1', 'test_mode' => '1', 'cfg_client_id' => '600000123', 'cfg_store_key' => $cmiKey], '/admin/payment-methods');
    $t->equals(1, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$cmi}"));
    $t->assert(!str_contains((string) $q6("SELECT config FROM payment_methods WHERE id = {$cmi}"), 'TESTKEY'), 'encrypted at rest');
    $o->get('/admin/payment-methods');
    $t->assert(!str_contains($o->body, 'TESTKEY'), 'store key never displayed');
    $t->contains('600000123', $o->body);
    $t->contains('/webhooks/payments/cmi', $o->body);
    $t->contains('Mode test', $o->body);
    // saving again with an empty secret field keeps the stored key
    $o->post('/admin/payment-methods/' . $cmi, ['name' => 'Carte bancaire (CMI)', 'sort_order' => '4', 'is_active' => '1', 'test_mode' => '1', 'cfg_client_id' => '600000123', 'cfg_store_key' => ''], '/admin/payment-methods');
    $t->equals(1, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$cmi}"), 'key kept');
});
$t->test('CMI card payment: signed form to the bank, signed callback records the payment once, tampering and replays refused', function (TestRunner $t) use ($base, $q6, $p8, $cmiKey): void {
    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->get('/checkout');
    $t->contains('value="cmi"', $g->body);
    $g->post('/checkout', ['full_name' => 'Yasmine Carte', 'phone' => '0677889900', 'email' => 'yasmine@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '12 avenue de France, Agdal', 'payment_method' => 'cmi', 'accept_terms' => '1'], '/checkout');
    $t->assert(preg_match('#^/checkout/pay/(BWA-\d{4}-\d+)/([a-f0-9]{48})$#', $g->location(), $m) === 1, 'straight to the payment page: ' . $g->location());
    [$_, $number, $token] = $m;
    $g->get($g->location());
    $t->equals(200, $g->status);
    $t->contains('action="https://testpayment.cmi.co.ma/fim/est3Dgate"', $g->body);
    $t->contains('https://testpayment.cmi.co.ma', $g->headers['content-security-policy'] ?? '', 'CSP allows posting to the bank');
    preg_match_all('#<input type="hidden" name="([^"]+)" value="([^"]*)">#', $g->body, $mm, PREG_SET_ORDER);
    $fields = [];
    foreach ($mm as $f) { $fields[html_entity_decode($f[1])] = html_entity_decode($f[2], ENT_QUOTES); }
    $hash = $fields['HASH']; unset($fields['HASH']);
    $t->equals(\App\Services\Payments\CmiGateway::hash($fields, $cmiKey), $hash, 'form signed with the store key');
    $order = ['id' => (int) $q6("SELECT id FROM orders WHERE order_number = '{$number}'"), 'total' => (string) $q6("SELECT grand_total FROM orders WHERE order_number = '{$number}'")];
    $t->equals($order['total'], $fields['amount']);
    $t->equals($number, $fields['oid']);
    $t->contains('/payment-return/cmi/ok/' . $number . '/' . $token, $fields['okUrl']);
    $t->equals('unpaid', (string) $q6("SELECT payment_status FROM orders WHERE id = {$order['id']}"));
    // the bank's server-to-server callback
    $cb = ['clientid' => '600000123', 'oid' => $number, 'amount' => $fields['amount'], 'currency' => '504', 'Response' => 'Approved', 'ProcReturnCode' => '00', 'TransId' => 'TX' . $order['id'], 'AuthCode' => 'AUTH42', 'MaskedPan' => '4111********1111', 'rnd' => 'r'];
    $sign = function (array $p) use ($cmiKey) { $p['HASH'] = \App\Services\Payments\CmiGateway::hash($p, $cmiKey); return $p; };
    $bank = new Browser($base);
    $forged = $cb; $forged['HASH'] = 'AAAA';
    $bank->request('POST', '/webhooks/payments/cmi', $forged);
    $t->equals(400, $bank->status, 'bad signature');
    $t->equals('FAILURE', trim($bank->body));
    $cheap = $sign(array_merge($cb, ['amount' => '1.00']));
    $cheap['amount'] = $fields['amount'];
    $bank->request('POST', '/webhooks/payments/cmi', $cheap);
    $t->equals(400, $bank->status, 'amount altered after signing');
    $bank->request('POST', '/webhooks/payments/cmi', $sign(array_merge($cb, ['Response' => 'Declined', 'ProcReturnCode' => '05', 'TransId' => 'TXdeclined'])));
    $t->equals('APPROVED', trim($bank->body), 'declined: acknowledged, nothing recorded');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM payments WHERE order_id = {$order['id']}"));
    $bank->request('POST', '/webhooks/payments/cmi', $sign($cb));
    $t->equals(200, $bank->status);
    $t->equals('ACTION=POSTAUTH', trim($bank->body));
    $t->assert(!isset($bank->headers['set-cookie']), 'no session for the bank');
    $t->equals('paid', (string) $q6("SELECT payment_status FROM orders WHERE id = {$order['id']}"));
    $t->equals('cmi:TX' . $order['id'], (string) $q6("SELECT provider_transaction_id FROM payments WHERE order_id = {$order['id']}"));
    $bank->request('POST', '/webhooks/payments/cmi', $sign($cb));
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM payments WHERE order_id = {$order['id']}"), 'retry is idempotent');
    $t->assert((int) $q6("SELECT COUNT(*) FROM notifications WHERE event = 'payment.received' AND related_id = {$order['id']}") > 0, 'team alerted');
    // the browser coming back from the bank (cross-site POST, no CSRF token, no session cookie replaced)
    $back = new Browser($base);
    $back->request('POST', '/payment-return/cmi/ok/' . $number . '/' . $token, ['oid' => $number, 'Response' => 'Approved']);
    $t->equals(303, $back->status);
    $t->equals('/track/' . $number . '/' . $token . '?payment=ok', $back->location());
    $t->assert(!isset($back->headers['set-cookie']), 'session cookie untouched');
    $back->get($back->location());
    $t->contains('Votre paiement est confirmé', $back->body);
    $t->assert(!str_contains($back->body, 'Payer par carte'), 'nothing left to pay');
    $back->request('POST', '/payment-return/cmi/ok/' . $number . '/' . str_repeat('0', 48), []);
    $t->equals(404, $back->status, 'wrong token');
    $g->get('/checkout/pay/' . $number . '/' . $token);
    $t->equals(302, $g->status, 'paid: pay page sends back to the order');
});
$t->test('"Sur mon mur" studio on product pages; camera allowed only there', function (TestRunner $t) use ($base, $p8): void {
    $g = new Browser($base);
    $g->get('/product/' . $p8);
    $t->contains('data-wall-studio', $g->body);
    $t->contains('js/wall-studio.js', $g->body);
    $t->contains('data-ws-mode="camera"', $g->body);
    $t->contains('camera=(self)', $g->headers['permissions-policy'] ?? '');
    $g->get('/lang/ar');
    $g->get('/product/' . $p8);
    $t->contains('على جداري', $g->body);
    $g->get('/lang/fr');
    $g->get('/shop');
    $t->contains('camera=()', $g->headers['permissions-policy'] ?? '');
});
$t->test('SEO tools: verification tags, robots rules, per-page titles (FR/AR), noindex, redirects and the 404 monitor', function (TestRunner $t) use ($o, $base, $q6): void {
    $general = ['seo_meta_title' => 'BERRADI WALL ART — Tableaux personnalisés', 'seo_meta_description' => 'Toiles et cadres imprimés au Maroc.', 'seo_google_verification' => 'abcDEF123_-xyz', 'seo_twitter_site' => '@berradi',
        'seo_business_type' => 'HomeGoodsStore', 'seo_opening_hours' => 'Mo-Fr 09:00-19:00, Sa 10:00-18:00', 'seo_geo_lat' => '33.5731', 'seo_geo_lng' => '-7.5898', 'seo_price_range' => '$$', 'seo_robots_extra' => "Disallow: /shop?sort=", 'seo_log_404' => '1'];
    $o->post('/admin/seo/general', array_merge($general, ['seo_robots_extra' => "Disallow: /x\n<script>"]), '/admin/seo?tab=general');
    $o->follow();
    $t->contains('Chaque ligne doit commencer', $o->body);
    $o->post('/admin/seo/general', array_merge($general, ['seo_opening_hours' => 'tous les jours']), '/admin/seo?tab=general');
    $o->follow();
    $t->contains('is-invalid', $o->body, 'opening hours format');
    $o->post('/admin/seo/general', $general, '/admin/seo?tab=general');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('<meta name="google-site-verification" content="abcDEF123_-xyz">', $g->body);
    $t->contains('<meta name="twitter:site" content="@berradi">', $g->body);
    $t->contains('"openingHours":["Mo-Fr 09:00-19:00","Sa 10:00-18:00"]', $g->body);
    $g->get('/robots.txt');
    $t->contains('Disallow: /shop?sort=', $g->body);
    $o->post('/admin/seo/pages', ['page' => '/collections', 'title_fr' => 'Collections de tableaux muraux | BERRADI', 'description_fr' => 'Nos séries de toiles.', 'title_ar' => 'مجموعات اللوحات الجدارية', 'description_ar' => '', 'noindex_ar' => '1'], '/admin/seo?tab=pages');
    $g->get('/collections');
    $t->contains('<title>Collections de tableaux muraux | BERRADI</title>', $g->body);
    $t->contains('content="Nos séries de toiles."', $g->body);
    $g->get('/collections?lang=ar');
    $t->contains('<title>مجموعات اللوحات الجدارية</title>', $g->body);
    $t->contains('<meta name="robots" content="noindex, follow">', $g->body);
    $o->post('/admin/seo/pages', ['page' => '/offers', 'title_fr' => '', 'description_fr' => '', 'noindex_fr' => '1', 'title_ar' => '', 'description_ar' => '', 'noindex_ar' => '1'], '/admin/seo?tab=pages');
    $g->get('/sitemap.xml');
    $t->assert(!str_contains($g->body, '/offers</loc>'), 'noindex page left out of the sitemap');
    // 404 monitor → redirect
    $g->get('/ancienne-collection-2024');
    $t->equals(404, $g->status);
    $g->get('/ancienne-collection-2024');
    $t->equals(2, (int) $q6("SELECT hits FROM seo_not_found WHERE path = '/ancienne-collection-2024'"));
    $g->get('/wp-login.php');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM seo_not_found WHERE path LIKE '%wp-login%'"), 'bot probes not logged');
    $o->get('/admin/seo?tab=not_found');
    $t->contains('/ancienne-collection-2024', $o->body);
    $o->post('/admin/seo/redirects', ['source_path' => '/ancienne-collection-2024', 'target_url' => '/ancienne-collection-2024/', 'status_code' => '301'], '/admin/seo?tab=redirects');
    $o->follow();
    $t->contains('différente de l’ancienne', $o->body);
    $o->post('/admin/seo/redirects', ['source_path' => '/ancienne-collection-2024', 'target_url' => '/collections', 'status_code' => '301', 'note' => 'Refonte'], '/admin/seo?tab=redirects');
    $g->get('/ancienne-collection-2024?utm_source=fb');
    $t->equals(301, $g->status);
    $t->equals('/collections?utm_source=fb', $g->location(), 'query string kept');
    $t->equals(1, (int) $q6("SELECT hits FROM seo_redirects WHERE source_path = '/ancienne-collection-2024'"));
    $o->post('/admin/seo/redirects', ['source_path' => '/autre', 'target_url' => '/ancienne-collection-2024', 'status_code' => '301'], '/admin/seo?tab=redirects');
    $o->follow();
    $t->contains('elle-même redirigée', $o->body, 'no redirect chains');
    $g->get('/collections');
    $t->equals(200, $g->status, 'live pages are never redirected');
    $o->get('/admin/seo?tab=audit');
    $t->equals(200, $o->status);
    $t->contains('Score SEO', $o->body);
    $o->get('/admin/seo?tab=pages');
    $t->contains('data-serp-form', $o->body);
});
$t->test('tracking: IDs validated, tags only after consent, e-commerce events, CSP limited to enabled providers, Conversions API queued with consent', function (TestRunner $t) use ($o, $base, $q6, $p8): void {
    $o->post('/admin/tracking', ['track_meta_pixel_id' => 'abc', 'track_consent_enabled' => '1'], '/admin/tracking');
    $o->follow();
    $t->contains('is-invalid', $o->body, 'bad pixel id');
    $o->post('/admin/tracking', ['track_extra_hosts' => "javascript:alert(1)", 'track_consent_enabled' => '1'], '/admin/tracking');
    $o->follow();
    $t->contains('Adresse invalide', $o->body);
    $o->post('/admin/tracking', ['track_ga4_id' => 'G-ABC123XYZ9', 'track_meta_pixel_id' => '123456789012345', 'track_tiktok_id' => 'CABCDEFGHIJ1234567890', 'track_meta_capi_token' => 'EAAGabcdefghijklmnopqrstuvwxyz0123', 'track_consent_enabled' => '1', 'track_privacy_url' => '/terms'], '/admin/tracking');
    $t->equals('123456789012345', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'track_meta_pixel_id'"));
    $t->assert(!str_contains((string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'track_meta_capi_token'"), 'EAAG'), 'token encrypted');
    $o->get('/admin/tracking');
    $t->assert(!str_contains($o->body, 'EAAGabcdef'), 'token never displayed');
    $g = new Browser($base);
    $g->get('/product/' . $p8);
    $t->contains('id="bwa-tracking"', $g->body);
    $t->contains('js/tracking.js', $g->body);
    $t->contains('data-consent', $g->body, 'consent banner');
    $t->contains('"view_item"', $g->body);
    $t->assert(!str_contains($g->body, 'connect.facebook.net/en_US'), 'no vendor script in the HTML (loaded by tracking.js after consent)');
    $csp = $g->headers['content-security-policy'] ?? '';
    $t->contains('https://connect.facebook.net', $csp);
    $t->contains('https://analytics.tiktok.com', $csp);
    $t->assert(!str_contains($csp, 'sc-static.net') && !str_contains($csp, "'unsafe-inline' https://www.googletagmanager.com"), 'only enabled providers');
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '2'], '/product/' . $p8);
    $g->get('/cart');
    $t->contains('"add_to_cart"', $g->body);
    $t->contains('"quantity":2', $g->body);
    $g->get('/cart');
    $t->assert(!str_contains($g->body, '"add_to_cart"'), 'fired once');
    $g->get('/checkout');
    $t->contains('"begin_checkout"', $g->body);
    // order without consent: no server event; with marketing consent: Purchase queued with the pixel's event id
    $g->post('/checkout', ['full_name' => 'Sans Consentement', 'phone' => '0600000001', 'email' => 'nocons@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '1 rue Sans Cookie', 'payment_method' => 'bank_transfer', 'accept_terms' => '1'], '/checkout');
    $n1 = substr($g->location(), strlen('/order/confirmation/'));
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM tracking_events e JOIN orders o ON o.id = e.order_id WHERE o.order_number = '{$n1}'"));
    $g->get($g->location());
    $t->contains('"purchase"', $g->body);
    $t->contains('"order-' . $n1 . '"', $g->body, 'event id shared with the server');
    $g->get('/order/confirmation/' . $n1);
    $t->assert(!str_contains($g->body, '"purchase"'), 'reload does not count twice');
    $c = new Browser($base);
    $c->setCookie('bwa_consent', 'v1.a1.m1');
    $c->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $c->post('/checkout', ['full_name' => 'Avec Consentement', 'phone' => '0600000002', 'email' => 'cons@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '2 rue Cookie', 'payment_method' => 'bank_transfer', 'accept_terms' => '1'], '/checkout');
    $n2 = substr($c->location(), strlen('/order/confirmation/'));
    $t->equals('order-' . $n2, (string) $q6("SELECT e.event_id FROM tracking_events e JOIN orders o ON o.id = e.order_id WHERE o.order_number = '{$n2}'"));
    $g->get('/shop?q=lion');
    $t->contains('"search_term":"lion"', $g->body);
    // switching everything off: nothing left on the storefront
    $o->post('/admin/tracking', ['track_consent_enabled' => '1'], '/admin/tracking');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'bwa-tracking') && !str_contains($g->body, 'data-consent'), 'no tags, no banner');
});
$t->test('RBAC and Arabic on the v1.1 back-office pages', function (TestRunner $t) use ($o, $base): void {
    $d = new Browser($base);
    $d->post('/admin/login', ['email' => 'designer@berradi.test', 'password' => 'Design2026'], '/admin/login');
    foreach (['/admin/payment-methods', '/admin/seo', '/admin/tracking'] as $p) {
        $d->get($p);
        $t->equals(403, $d->status, $p);
    }
    $o->get('/lang/ar');
    foreach (['/admin/payment-methods', '/admin/seo', '/admin/seo?tab=pages', '/admin/seo?tab=redirects', '/admin/seo?tab=not_found', '/admin/seo?tab=audit', '/admin/tracking'] as $p) {
        $o->get($p);
        $t->equals(200, $o->status, $p);
        $t->contains('dir="rtl"', $o->body, $p);
    }
    $o->get('/lang/fr');
});

$t->section('v1.2 print shop: gifts & laser templates, personalisation, price breaks, universes');
$v12 = [];
$t->test('templates library: create a mug and a laser keychain (hidden, complete), configure fields, tiers, materials, variants', function (TestRunner $t) use ($o, $q6, $pdo5, &$v12): void {
    $o->get('/admin/products/templates');
    $t->equals(200, $o->status);
    $t->contains('Lampe LED acrylique personnalisée', $o->body);
    $t->contains('Porte-clés en bois gravé', $o->body);
    foreach (['mug_ceramic' => 'MUG-PHOTO', 'keychain_wood' => 'PORTE-CLES-BOIS', 'name_sign_wood' => 'PRENOM-BOIS'] as $key => $sku) {
        $o->post('/admin/products/templates', ['template' => $key], '/admin/products/templates');
        $t->assert(preg_match('#^/admin/products/(\d+)/edit$#', $o->location(), $m) === 1, $key . ' → edit page');
        $v12[$key] = (int) $m[1];
        $t->equals(0, (int) $q6("SELECT is_active FROM products WHERE id = {$m[1]}"), 'created hidden');
    }
    $o->get('/admin/products/' . $v12['keychain_wood'] . '/edit');
    $t->contains('id="gift"', $o->body);
    $t->contains('Prénom / texte à graver', $o->body);
    $t->contains('Surface du laser : 40 × 40 cm', $o->body);
    // personalisation fields: add a date field, keep the others
    $fields = [];
    foreach ($pdo5->query("SELECT * FROM product_personalization_fields WHERE product_id = {$v12['keychain_wood']}")->fetchAll(PDO::FETCH_ASSOC) as $f) {
        $fields[$f['id']] = ['field_type' => $f['field_type'], 'label' => $f['label'], 'field_key' => $f['field_key'], 'max_length' => (string) $f['max_length'], 'price_add' => $f['price_add'],
            'is_required' => $f['is_required'] ? '1' : '', 'sort_order' => $f['sort_order'], 'choices' => implode("\n", json_decode((string) $f['choices'], true) ?: [])];
    }
    $fields['new'] = ['field_type' => 'date', 'label' => 'Date de l’événement', 'ar_label' => 'تاريخ المناسبة', 'price_add' => '0', 'sort_order' => '9'];
    $o->post('/admin/products/' . $v12['keychain_wood'] . '/personalization', ['fields' => $fields], '/admin/products/' . $v12['keychain_wood'] . '/edit');
    $t->equals(4, (int) $q6("SELECT COUNT(*) FROM product_personalization_fields WHERE product_id = {$v12['keychain_wood']}"));
    $t->equals('تاريخ المناسبة', (string) $q6("SELECT t.value FROM translations t JOIN product_personalization_fields f ON f.id = t.entity_id WHERE t.entity_type = 'personalization_field' AND f.product_id = {$v12['keychain_wood']} AND f.field_type = 'date'"));
    // price breaks must grow with quantity
    $o->post('/admin/products/' . $v12['keychain_wood'] . '/tiers', ['tiers' => [['min_qty' => '10', 'discount_percent' => '15'], ['min_qty' => '50', 'discount_percent' => '5']]], '/admin/products/' . $v12['keychain_wood'] . '/edit');
    $o->follow();
    $t->contains('doivent augmenter avec la quantité', $o->body);
    $o->post('/admin/products/' . $v12['keychain_wood'] . '/tiers', ['tiers' => [['min_qty' => '10', 'discount_percent' => '10'], ['min_qty' => '50', 'discount_percent' => '20']]], '/admin/products/' . $v12['keychain_wood'] . '/edit');
    $t->equals(2, (int) $q6("SELECT COUNT(*) FROM product_price_tiers WHERE product_id = {$v12['keychain_wood']}"));
    // option variants; a piece bigger than the bed gets a warning
    $o->post('/admin/products/' . $v12['keychain_wood'] . '/option-variants', ['ov_values1' => 'Étoile, Maison', 'ov_price' => '39', 'ov_width' => '5', 'ov_height' => '5'], '/admin/products/' . $v12['keychain_wood'] . '/edit');
    $t->equals(5, (int) $q6("SELECT COUNT(*) FROM product_variants WHERE product_id = {$v12['keychain_wood']}"), '3 shapes + 2 new');
    $o->post('/admin/products/' . $v12['name_sign_wood'] . '/option-variants', ['ov_values1' => 'Acrylique miroir', 'ov_values2' => '60 cm', 'ov_price' => '450', 'ov_width' => '60', 'ov_height' => '20'], '/admin/products/' . $v12['name_sign_wood'] . '/edit');
    $o->follow();
    $t->contains('dépasse la surface du laser', $o->body);
    // bill of materials
    $ply = (string) $q6("SELECT id FROM materials WHERE sku = 'WOOD-PLY3-4040'");
    $o->post('/admin/products/' . $v12['keychain_wood'] . '/components', ['components' => [['material_id' => $ply, 'quantity' => '0,025'], ['material_id' => '', 'quantity' => '']]], '/admin/products/' . $v12['keychain_wood'] . '/edit');
    $t->equals('0.025', (string) $q6("SELECT quantity FROM product_components WHERE product_id = {$v12['keychain_wood']}"));
    $pdo5->exec("UPDATE products SET is_active = 1 WHERE id IN ({$v12['mug_ceramic']}, {$v12['keychain_wood']})");
    $o->get('/lang/ar');
    $o->get('/admin/products/' . $v12['mug_ceramic'] . '/edit');
    $t->equals(200, $o->status);
    $t->contains('dir="rtl"', $o->body);
    $o->get('/admin/products/templates');
    $t->contains('إنشاء منتج من نموذج', $o->body);
    $o->get('/lang/fr');
});
$t->test('storefront: universes, gift page with personalisation and price breaks, no "Sur mon mur" on a mug', function (TestRunner $t) use ($base, $q6, &$v12): void {
    $g = new Browser($base);
    $g->get('/personalized-gifts');
    $t->equals(200, $g->status);
    $t->contains('Mug photo personnalisé', $g->body);
    $t->assert(!str_contains($g->body, 'Porte-clés en bois gravé'), 'laser products in their own universe');
    $g->get('/laser-engraving');
    $t->contains('Porte-clés en bois gravé', $g->body);
    $g->get('/wall-art');
    $t->assert(!str_contains($g->body, 'Mug photo personnalisé'));
    $g->get('/');
    $t->contains('href="/personalized-gifts"', $g->body);
    $t->contains('universe-card', $g->body, 'universes on the home page');
    $t->contains('Gravure laser', $g->body, 'menu');
    $slug = (string) $q6("SELECT slug FROM products WHERE id = {$v12['mug_ceramic']}");
    $g->get('/product/' . $slug);
    $t->contains('data-perso', $g->body);
    $t->contains('name="perso[photo]"', $g->body);
    $t->contains('Dès 10 pièces : −5 %', $g->body);
    $t->contains('maquette à valider', $g->body);
    $t->assert(!str_contains($g->body, 'data-open-wall'), 'no wall studio for a mug');
    $g->get('/lang/ar');
    $g->get('/product/' . $slug);
    $t->contains('كوب بصورة مخصصة', $g->body);
    $t->contains('صورتك', $g->body);
    $g->get('/lang/fr');
    $g->get('/sitemap.xml?fresh=1');
});
$t->test('ordering personalised gifts: required photo, private upload, extras, price breaks, separate lines, order and artwork', function (TestRunner $t) use ($base, $o, $q6, $mkJpeg, &$v12): void {
    $c = new Browser($base);
    $mugSlug = (string) $q6("SELECT slug FROM products WHERE id = {$v12['mug_ceramic']}");
    $mugVar = (string) $q6("SELECT id FROM product_variants WHERE product_id = {$v12['mug_ceramic']} ORDER BY sort_order LIMIT 1");
    $c->post('/cart/add', ['product_id' => (string) $v12['mug_ceramic'], 'variant_id' => $mugVar, 'quantity' => '1', 'perso' => ['text' => 'Pour Maman']], '/product/' . $mugSlug);
    $c->follow();
    $t->contains('« Votre photo » est obligatoire', $c->body, 'photo required');
    $t->contains('value="Pour Maman"', $c->body, 'typed text kept');
    $c->post('/builder/upload', [], '/product/' . $mugSlug, ['photo' => [$mkJpeg(2400, 1100), 'image/jpeg', 'maman.jpg']]);
    $up = json_decode($c->body, true);
    $t->assert(!empty($up['image']['uuid']), 'uploaded privately');
    $c->post('/cart/add', ['product_id' => (string) $v12['mug_ceramic'], 'variant_id' => $mugVar, 'quantity' => '10', 'perso' => ['photo' => $up['image']['uuid'], 'text' => 'Pour Maman', 'font' => 'Manuscrite']], '/product/' . $mugSlug);
    $keySlug = (string) $q6("SELECT slug FROM products WHERE id = {$v12['keychain_wood']}");
    $keyVar = (string) $q6("SELECT id FROM product_variants WHERE product_id = {$v12['keychain_wood']} AND option1 = 'Cœur'");
    foreach (['Lina', 'Adam'] as $n) {
        $c->post('/cart/add', ['product_id' => (string) $v12['keychain_wood'], 'variant_id' => $keyVar, 'quantity' => '1', 'perso' => ['name' => $n, 'back' => '2026']], '/product/' . $keySlug);
    }
    $c->get('/cart');
    $t->contains('Pour Maman', $c->body);
    $t->contains('Lina', $c->body);
    $t->contains('Adam', $c->body);
    $t->contains('75,05 DH', $c->body, 'mug 79 − 5 % from 10 pieces');
    $t->contains('40,00 DH', $c->body, 'keychain 35 + 5 back engraving');
    $t->contains('830,50', $c->body, '10 × 75.05 + 2 × 40');
    // someone else cannot use this photo
    $x = new Browser($base);
    $x->post('/cart/add', ['product_id' => (string) $v12['mug_ceramic'], 'variant_id' => $mugVar, 'quantity' => '1', 'perso' => ['photo' => $up['image']['uuid']]], '/product/' . $mugSlug);
    $x->follow();
    $t->contains('ajoutez votre photo', $x->body, 'photo of another visitor refused');
    $c->post('/checkout', ['full_name' => 'Nadia Cadeaux', 'phone' => '0661234567', 'email' => 'nadia@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '5 rue des Cadeaux, Agdal', 'payment_method' => 'bank_transfer', 'accept_terms' => '1'], '/checkout');
    $number = substr($c->location(), strlen('/order/confirmation/'));
    $c->get($c->location());
    $t->contains('Lina', $c->body, 'confirmation lists the personalisation');
    $oid = (int) $q6("SELECT id FROM orders WHERE order_number = '{$number}'");
    $mugItem = (int) $q6("SELECT id FROM order_items WHERE order_id = {$oid} AND product_id = {$v12['mug_ceramic']}");
    $t->equals('photo', (string) $q6("SELECT field_key FROM order_customizations WHERE order_item_id = {$mugItem}"));
    $o->get('/admin/orders/' . $oid);
    $t->contains('Pour Maman', $o->body);
    $t->contains('Manuscrite', $o->body);
    $o->get('/admin/artwork/' . $mugItem);
    $t->equals(200, $o->status, 'gift photo in the artwork queue');
    $o->get('/admin/orders/' . $oid . '/print');
    $t->contains('Adam', $o->body, 'work order shows what to engrave');
});

$t->section('v1.3 gift-shop style: header, mega menus, recipients & occasions, landing pages, card buttons');
$t->test('announcement strip edited in the back office (FR/AR, safe links)', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/content-announcements', ['promo_bar_1_text' => '−10 % sur les mugs avec MUG10', 'promo_bar_1_text_ar' => 'تخفيض 10 % على الأكواب', 'promo_bar_1_link' => 'javascript:alert(1)'], '/admin/content');
    $o->follow();
    $t->assert(str_contains($o->body, 'is-invalid') || str_contains($o->body, 'alert-danger'), 'unsafe link refused');
    $o->post('/admin/content-announcements', ['promo_bar_1_text' => '−10 % sur les mugs avec MUG10', 'promo_bar_1_text_ar' => 'تخفيض 10 % على الأكواب', 'promo_bar_1_link' => '/personalized-gifts', 'promo_bar_2_text' => 'Livraison partout au Maroc'], '/admin/content');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('−10 % sur les mugs avec MUG10', $g->body);
    $t->contains('class="promo-strip"', $g->body);
    $t->contains('Livraison partout au Maroc', $g->body);
    $g->get('/lang/ar');
    $g->get('/');
    $t->contains('تخفيض 10 % على الأكواب', $g->body);
    $g->get('/lang/fr');
});
$t->test('header: big search, mega menus built from the catalogue, recipients and occasions with products', function (TestRunner $t) use ($base): void {
    $g = new Browser($base);
    $g->get('/');
    $t->contains('class="header-search"', $g->body);
    $t->contains('data-mega-menu', $g->body);
    $t->contains('href="/gifts-for/maman"', $g->body, 'mug (active, for Maman) makes the recipient appear');
    $t->contains('href="/occasion/anniversaire"', $g->body);
    $t->assert(!str_contains($g->body, 'href="/gifts-for/enseignants"'), 'recipient without active products hidden');
    $t->contains('Mugs &amp; gourdes', $g->body, 'gift sub-category in the menu');
});
$t->test('recipient and occasion pages, filters, unknown tags 404', function (TestRunner $t) use ($base, &$v12): void {
    $g = new Browser($base);
    $g->get('/gifts-for/maman');
    $t->equals(200, $g->status);
    $t->contains('Cadeau pour maman', $g->body);
    $t->contains('Mug photo personnalisé', $g->body);
    $t->assert(!str_contains($g->body, 'Porte-clés en bois gravé'), 'keychain is not tagged for Maman');
    $t->contains('pill is-active', $g->body);
    $g->get('/occasion/mariage');
    $t->contains('Porte-clés en bois gravé', $g->body);
    $g->get('/gifts-for/inconnu');
    $t->equals(404, $g->status);
    $g->get('/shop?occasion=fete-des-meres');
    $t->contains('Mug photo personnalisé', $g->body);
    $t->contains('Fête des mères <i class="bi bi-x">', $g->body, 'readable filter chip');
    $g->get('/sitemap.xml');
    $g->get('/lang/ar');
    $g->get('/gifts-for/maman');
    $t->contains('هدية لماما', $g->body);
    $g->get('/lang/fr');
});
$t->test('gift landing page and product cards: hero, recipient pills, types, info tabs, FAQ, buttons', function (TestRunner $t) use ($base, $o, $q6, $pdo5, &$v12): void {
    $g = new Browser($base);
    $g->get('/personalized-gifts');
    $t->contains('landing-hero', $g->body);
    $t->contains('Ajoutez une photo', $g->body);
    $t->contains('Pour Maman', $g->body);
    $t->contains('type-circle', $g->body);
    $t->contains('info-tabs', $g->body);
    $t->contains('Personnaliser', $g->body, 'personalised product: button opens the product');
    // a simple product without options can go straight to the basket from its card
    $o->post('/admin/products', ['title' => 'Carte cadeau papier', 'product_type' => 'gift_other', 'selling_price' => '50', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'tags' => [(string) $q6("SELECT id FROM product_tags WHERE slug = 'amis'")]], '/admin/products/create');
    $pid = (int) $q6("SELECT id FROM products WHERE title = 'Carte cadeau papier'");
    $t->assert($pid > 0, 'created');
    $t->equals('amis', (string) $q6("SELECT g.slug FROM product_tag_map m JOIN product_tags g ON g.id = m.tag_id WHERE m.product_id = {$pid}"), 'tag saved from the product form');
    $g->get('/gifts-for/amis');
    $t->assert(preg_match('#<form method="post" action="[^"]*/cart/add">.*?name="product_id" value="' . $pid . '"#s', $g->body) === 1, 'direct add-to-basket form on the card');
    $g->post('/cart/add', ['product_id' => (string) $pid, 'quantity' => '1'], '/gifts-for/amis');
    $g->get('/cart');
    $t->contains('Carte cadeau papier', $g->body);
    $t->contains('Paiement à la livraison', (function () use ($base) { $x = new Browser($base); $x->get('/'); return $x->body; })(), 'payment methods in the footer');
});

$t->section('v1.4 page builder: editor, drafts, preview, publishing, landing pages, product templates');
$t->test('access: staff only, CSRF on autosave, the editor frames its own preview', function (TestRunner $t) use ($o, $base): void {
    $g = new Browser($base);
    $g->get('/admin/pages');
    $t->equals(302, $g->status, 'guests are sent to the login page');
    $o->get('/admin/pages');
    $t->equals(200, $o->status);
    $t->contains('Éditeur de pages', $o->body);
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Offres de mai', 'slug' => 'Mauvais Slug!', 'starter' => 'promo'], '/admin/pages/new?kind=landing');
    $o->follow();
    $t->contains('is-invalid', $o->body, 'invalid address refused');
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Offres de mai', 'slug' => '', 'starter' => 'promo', 'show_in_footer' => '1'], '/admin/pages/new?kind=landing');
    $t->equals(302, $o->status);
    $edit = $o->location();
    $t->assert((bool) preg_match('#^/admin/pages/(\d+)/edit$#', $edit), 'redirected to the editor');
    $o->get($edit);
    $t->equals(200, $o->status);
    $t->contains('id="pb-config"', $o->body);
    $t->contains("frame-src https://www.google.com https://maps.google.com 'self'", $o->headers['content-security-policy'] ?? '', 'preview frame allowed on the editor only');
    $o->get('/');
    $t->assert(!str_contains($o->headers['content-security-policy'] ?? '', "frame-src https://www.google.com https://maps.google.com 'self'"), 'not on the shop');
    $id = (int) preg_replace('#\D#', '', $edit);
    $o->get($edit);
    $o->json('/admin/pages/' . $id . '/draft', ['layout' => ['sections' => []]], 'forged-token');
    $t->equals(419, $o->status, 'autosave needs the CSRF token');
});
$t->test('landing page: draft autosave (sanitized), preview, publish, live page, footer, sitemap, unpublish', function (TestRunner $t) use ($o, $base, $mkJpeg): void {
    $o->get('/admin/pages');
    preg_match('#/admin/pages/(\d+)/edit#', $o->body, $m);
    $id = (int) $m[1];
    $o->get('/admin/pages/' . $id . '/edit');
    $token = $o->token();
    // image upload from the editor
    $o->post('/admin/pages/upload', [], '/admin/pages/' . $id . '/edit', ['image' => [$mkJpeg(1600, 900), 'image/jpeg', 'hero.jpg']]);
    $up = $o->data();
    $t->equals(true, $up['ok'] ?? false, 'image uploaded');
    $t->assert((bool) preg_match('#^pages/\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', (string) ($up['path'] ?? '')));
    $fake = tempnam(sys_get_temp_dir(), 'pb') . '.jpg';
    file_put_contents($fake, '<?php echo 1;');
    $o->post('/admin/pages/upload', [], '/admin/pages/' . $id . '/edit', ['image' => [$fake, 'image/jpeg', 'x.jpg']]);
    $t->equals(422, $o->status, 'fake image refused');
    $layout = ['sections' => [
        ['id' => 'bhero00001', 'type' => 'hero', 'data' => ['title' => ['fr' => 'Fête des mères chez BERRADI', 'ar' => 'عيد الأم عند برادي'], 'subtitle' => ['fr' => '<script>alert(1)</script>', 'ar' => ''],
            'button' => ['fr' => 'Voir', 'ar' => ''], 'url' => 'javascript:alert(1)', 'image' => $up['path'], 'heading' => 'h1']],
        ['id' => 'bprod00001', 'type' => 'products', 'data' => ['title' => ['fr' => 'Mugs personnalisés', 'ar' => ''], 'source' => 'family', 'family' => 'gift', 'count' => 4]],
        ['id' => 'btext00001', 'type' => 'text', 'data' => ['body' => ['fr' => "**Livraison offerte** dès 500 DH. [Contact](/contact)", 'ar' => '']]],
        ['id' => 'bhide00001', 'type' => 'heading', 'hidden' => true, 'data' => ['title' => ['fr' => 'Bloc masqué secret', 'ar' => '']]],
        ['id' => 'bvid000001', 'type' => 'video', 'data' => ['video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],
    ]];
    $o->json('/admin/pages/' . $id . '/draft', ['layout' => $layout], $token);
    $t->equals(200, $o->status);
    $saved = $o->data()['layout']['sections'];
    $t->equals('', $saved[0]['data']['url'], 'unsafe link removed by the server');
    $t->equals($up['path'], $saved[0]['data']['image']);
    $o->get('/admin/pages/' . $id . '/preview');
    $t->equals(200, $o->status);
    $t->contains('noindex', $o->headers['x-robots-tag'] ?? '', 'preview never indexed');
    $t->contains('data-pb-id="bhero00001"', $o->body, 'blocks selectable in the preview');
    $t->contains('Bloc masqué secret', $o->body, 'hidden block visible (dimmed) to staff');
    $t->contains('page-preview.js', $o->body);
    $t->assert(!str_contains($o->body, 'bwa-tracking'), 'no tracking in the preview');
    $g = new Browser($base);
    $g->get('/p/offres-de-mai');
    $t->equals(404, $g->status, 'not online before publishing');
    $o->json('/admin/pages/' . $id . '/publish', ['label' => 'Mai'], $token);
    $t->equals(true, $o->data()['ok'] ?? false);
    $g->get('/p/offres-de-mai');
    $t->equals(200, $g->status);
    $t->contains('<h1 class="pb-hero-title">Fête des mères chez BERRADI</h1>', $g->body);
    $t->contains('&lt;script&gt;alert(1)&lt;/script&gt;', $g->body, 'text escaped');
    $t->contains('<strong>Livraison offerte</strong>', $g->body);
    $t->contains('Mugs personnalisés', $g->body);
    $t->contains('product-card', $g->body, 'real products listed');
    $t->assert(!str_contains($g->body, 'Bloc masqué secret'), 'hidden block not shown to visitors');
    $t->assert(!str_contains($g->body, 'data-pb-id'), 'no editor markers online');
    $t->contains('data-pb-video="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $g->body, 'video loaded only on click');
    $t->contains('https://www.youtube-nocookie.com', $g->headers['content-security-policy'] ?? '', 'player host allowed on this page');
    $t->contains('href="/p/offres-de-mai"', $g->body, 'footer link');
    $t->contains('rel="canonical" href="' . $base . '/p/offres-de-mai"', $g->body);
    $g->get('/lang/ar');
    $g->get('/p/offres-de-mai');
    $t->contains('عيد الأم عند برادي', $g->body, 'Arabic version');
    $g->get('/lang/fr');
    $g->get('/sitemap.xml');
    $t->contains('/p/offres-de-mai', $g->body);
    $o->get('/admin/pages/' . $id . '/revisions');
    $t->equals('Mai', $o->data()['revisions'][0]['label'] ?? null);
    $o->post('/admin/pages/' . $id . '/unpublish', [], '/admin/pages');
    $g->get('/p/offres-de-mai');
    $t->equals(404, $g->status, 'offline again');
});
$t->test('home page: sections reordered and hidden, new block, published, default sections when unpublished', function (TestRunner $t) use ($o, $base): void {
    $g = new Browser($base);
    $g->get('/');
    $defaultBody = $g->body;
    $t->contains('trust-bar', $defaultBody, 'default home before any edit');
    $o->post('/admin/pages', ['kind' => 'home', 'title' => 'Accueil'], '/admin/pages/new?kind=home');
    $edit = $o->location();
    $id = (int) preg_replace('#\D#', '', $edit);
    $o->get($edit);
    preg_match('#<script type="application/json" id="pb-config">(.*?)</script>#s', $o->body, $m);
    $cfg = json_decode($m[1], true);
    $t->equals(15, count($cfg['layout']['sections']), 'editor starts from the current home sections');
    $t->assert(isset($cfg['blocks']['types']['home_best']) && !isset($cfg['blocks']['types']['product_main']), 'home blocks only');
    $sections = $cfg['layout']['sections'];
    foreach ($sections as &$s) {
        if ($s['type'] === 'home_trust') {
            $s['hidden'] = true;
        }
    }
    unset($s);
    array_unshift($sections, ['id' => 'bctahome01', 'type' => 'cta', 'data' => ['title' => ['fr' => 'Soldes d’hiver -20 %', 'ar' => ''], 'code' => 'HIVER20', 'button' => ['fr' => 'J’en profite', 'ar' => ''], 'url' => '/offers'], 'style' => ['bg' => 'gold', 'hide_mobile' => true, 'animation' => 'fade-up']]);
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => $sections]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false);
    $g->get('/');
    $t->contains('Soldes d’hiver -20 %', $g->body);
    $t->contains('data-pb-copy="HIVER20"', $g->body);
    $t->contains('pb-hide-mobile', $g->body);
    $t->contains('pb-anim-fade-up', $g->body);
    $t->assert(!str_contains($g->body, 'trust-bar'), 'hidden section removed');
    $t->assert(strpos($g->body, 'Soldes d’hiver') < strpos($g->body, 'section-head'), 'new block first');
    $o->post('/admin/pages', ['kind' => 'home', 'title' => 'Encore'], '/admin/pages/new?kind=home');
    $o->follow();
    $t->contains('existe déjà', $o->body, 'only one home page');
    $o->post('/admin/pages/' . $id . '/unpublish', [], '/admin/pages');
    $g->get('/');
    $t->contains('trust-bar', $g->body, 'back to the default home');
});
$t->test('product template: applies to its universe only, {product} placeholder, buy box always kept', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/pages', ['kind' => 'product', 'title' => 'Fiche cadeaux', 'target' => 'family:gift'], '/admin/pages/new?kind=product');
    $edit = $o->location();
    $id = (int) preg_replace('#\D#', '', $edit);
    $o->get($edit);
    $sections = [
        ['id' => 'bcta000001', 'type' => 'cta', 'data' => ['title' => ['fr' => 'Offrez {product} à vos proches', 'ar' => ''], 'button' => ['fr' => 'Contact', 'ar' => ''], 'url' => '/contact']],
        ['id' => 'brel000001', 'type' => 'product_related'],
    ];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => $sections]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false);
    $g = new Browser($base);
    $g->get('/personalized-gifts');
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    $g->get('/product/' . $m[1]);
    $t->equals(200, $g->status);
    preg_match('#<h1[^>]*>(.*?)</h1>#s', $g->body, $h);
    $t->contains('Offrez ' . trim(strip_tags($h[1])) . ' à vos proches', $g->body, 'product name inserted');
    $t->contains('data-product-form', $g->body, 'buy box kept even though it was left out');
    $t->assert(!str_contains($g->body, 'tab-desc'), 'description tabs removed by the template');
    $g->get('/wall-art');
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $m2);
    $g->get('/product/' . $m2[1]);
    $t->assert(!str_contains($g->body, 'à vos proches'), 'other universes keep their layout');
    $t->contains('tab-desc', $g->body);
    $o->get('/admin/pages/' . $id . '/preview');
    $t->contains('Offrez', $o->body, 'template preview with a sample product');
    $o->get('/admin/pages/lookup?q=mug');
    $t->assert(count($o->data()['items'] ?? []) > 0, 'product search for the picker');
    $o->post('/admin/pages/' . $id . '/delete', [], '/admin/pages');
    $g->get('/product/' . $m[1]);
    $t->contains('tab-desc', $g->body, 'template deleted → default layout');
});

$t->section('v1.5 themes, widgets, popups, more blocks');
/** A live product that can be added to the cart directly (earlier tests delete or hide some demo products). */
$simpleProduct = function () use ($base): string {
    $g = new Browser($base);
    $g->get('/shop?sort=newest');
    preg_match_all('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    foreach (array_unique($m[1]) as $slug) {
        $g->get('/product/' . $slug);
        if ($g->status === 200 && str_contains($g->body, 'data-buy') && str_contains($g->body, 'name="variant_id"') && !str_contains($g->body, 'data-buy disabled')) {
            return $slug;
        }
    }
    return '';
};
$t->test('theme: saved from the back office, applied to the shop, staff-only preview, invalid colour refused', function (TestRunner $t) use ($o, $base): void {
    $o->get('/admin/appearance/theme');
    $t->equals(200, $o->status);
    $t->contains('Atelier artisan', $o->body);
    $o->post('/admin/appearance/theme', ['preset' => 'artisan', 'accent' => 'red;}body{display:none'], '/admin/appearance/theme');
    $o->follow();
    $t->contains('is-invalid', $o->body, 'invalid colour refused');
    $o->post('/admin/appearance/theme', ['preset' => 'artisan', 'buttons' => 'pill'], '/admin/appearance/theme');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('theme-artisan', $g->body);
    $t->contains('--bwa-gold:#f1641e', $g->body, 'theme colours in the page');
    $t->contains('family=Poppins', $g->body, 'theme fonts loaded');
    $t->contains('<meta name="theme-color" content="#222222">', $g->body);
    $g->get('/?theme_preview=minimal');
    $t->contains('theme-artisan', $g->body, 'visitors cannot switch the theme');
    $o->get('/?theme_preview=minimal');
    $t->contains('theme-minimal', $o->body, 'staff preview');
    $o->get('/admin/dashboard');
    $t->assert(!str_contains($o->body, 'bwa-theme'), 'the back office keeps its own look');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1'], '/admin/appearance/theme');
    $g->get('/');
    $t->contains('theme-classic', $g->body);
});
$t->test('widgets: WhatsApp side and label, back to top, share, payments, sticky cart, recently viewed, free-shipping bar', function (TestRunner $t) use ($o, $base, $simpleProduct): void {
    $slug = $simpleProduct();
    $t->assert($slug !== '', 'a purchasable product exists');
    $o->post('/admin/appearance/widgets', ['back_to_top' => '1', 'sticky_cart' => '1', 'whatsapp' => '1', 'recently_viewed' => '1', 'trust_payments' => '1', 'free_shipping_bar' => '1', 'share' => '1',
        'whatsapp_side' => 'start', 'whatsapp_label' => 'Besoin d’aide ?', 'social_youtube' => 'javascript:alert(1)'], '/admin/appearance/widgets');
    $o->follow();
    $t->contains('is-invalid', $o->body, 'unsafe social link refused');
    $o->post('/admin/appearance/widgets', ['back_to_top' => '1', 'sticky_cart' => '1', 'whatsapp' => '1', 'recently_viewed' => '1', 'trust_payments' => '1', 'free_shipping_bar' => '1', 'share' => '1', 'social_float' => '1',
        'whatsapp_side' => 'start', 'whatsapp_label' => 'Besoin d’aide ?', 'social_youtube' => 'https://youtube.com/@berradi'], '/admin/appearance/widgets');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('whatsapp-fab side-start has-label', $g->body);
    $t->contains('Besoin d’aide ?', $g->body);
    $t->contains('data-back-to-top', $g->body);
    $t->contains('href="https://youtube.com/@berradi"', $g->body, 'social link in the footer / floating bar');
    $g->get('/product/' . $slug);
    $t->contains('data-sticky-cart', $g->body);
    $t->contains('share-row', $g->body);
    $t->contains('https://www.facebook.com/sharer/sharer.php?u=', $g->body);
    $t->contains('trust-payments', $g->body);
    $g->get('/shop');
    preg_match_all('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    $other = array_values(array_filter(array_unique($m[1]), fn ($x) => $x !== $slug))[0];
    $g->get('/product/' . $other);
    $t->contains('Vus récemment', $g->body, 'recently viewed products');
    $t->contains('href="/product/' . $slug . '"', $g->body, 'the first product is listed');
    $g->get('/product/' . $slug);
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->get('/cart');
    $t->contains('data-free-ship-bar', $g->body, 'free-shipping progress in the cart');
    $o->post('/admin/appearance/widgets', ['back_to_top' => '1', 'whatsapp' => '', 'whatsapp_side' => 'end'], '/admin/appearance/widgets');
    $g->get('/product/' . $slug);
    $t->assert(!str_contains($g->body, 'whatsapp-fab'), 'WhatsApp button switched off');
    $t->assert(!str_contains($g->body, 'data-sticky-cart'), 'sticky cart switched off');
    $t->assert(!str_contains($g->body, 'share-row'));
    $o->post('/admin/appearance/widgets', array_fill_keys(['back_to_top', 'sticky_cart', 'whatsapp', 'recently_viewed', 'trust_payments', 'free_shipping_bar', 'share'], '1') + ['whatsapp_side' => 'end', 'social_youtube' => 'https://youtube.com/@berradi'], '/admin/appearance/widgets');
});
$t->test('popups: created with coupon, targeted, never on the cart, counted anonymously, unsafe link refused', function (TestRunner $t) use ($o, $base, $simpleProduct): void {
    $slug = $simpleProduct();
    $o->get('/admin/popups');
    $t->equals(200, $o->status);
    $base_ = ['name' => 'Bienvenue', 'kind' => 'promo', 'layout' => 'modal', 'title' => 'Bienvenue chez BERRADI', 'title_ar' => 'مرحباً بكم', 'body' => '−10 % sur votre première commande',
        'button_text' => 'J’en profite', 'trigger_type' => 'delay', 'trigger_value' => '3', 'pages' => 'all', 'device' => 'all', 'frequency' => 'days', 'frequency_days' => '7', 'priority' => '1', 'is_active' => '1'];
    $o->post('/admin/popups', $base_ + ['button_url' => 'javascript:alert(1)'], '/admin/popups');
    $o->follow();
    $t->contains('is-invalid', $o->body . (str_contains($o->body, 'alert-danger') ? 'is-invalid' : ''), 'unsafe link refused');
    $o->get('/admin/popups');
    preg_match('#<option value="(\d+)"[^>]*>([A-Z0-9]+)</option>#', $o->body, $cm);
    [$coupon, $code] = [$cm[1] ?? '', $cm[2] ?? ''];
    $t->assert($code !== '', 'an active coupon to show');
    $o->post('/admin/popups', $base_ + ['button_url' => '/offers', 'coupon_id' => $coupon], '/admin/popups');
    $o->post('/admin/popups', ['name' => 'Barre fête', 'kind' => 'announcement', 'layout' => 'bar_top', 'title' => 'Fête des mères : commandez avant le 20', 'trigger_type' => 'load', 'pages' => 'product',
        'device' => 'all', 'frequency' => 'session', 'is_active' => '1'], '/admin/popups');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('class="bwa-popup is-modal kind-promo"', $g->body);
    $t->contains('Bienvenue chez BERRADI', $g->body);
    $t->contains('data-pb-copy="' . $code . '"', $g->body, 'coupon code to copy');
    $t->assert(!str_contains($g->body, 'Fête des mères : commandez'), 'bar only on product pages');
    $g->get('/product/' . $slug);
    $t->contains('is-bar_top', $g->body);
    $g->get('/cart');
    $t->assert(!str_contains($g->body, 'bwa-popup'), 'never on the cart');
    $g->get('/lang/ar');
    $g->get('/');
    $t->contains('مرحباً بكم', $g->body);
    $g->get('/lang/fr');
    $g->get('/');
    preg_match('#data-event-url="[^"]*/popup/(\d+)"#', $g->body, $m);
    $id = $m[1];
    $tok = $g->token();
    $g->json('/popup/' . $id . '/view', [], $tok);
    $t->equals(true, $g->data()['ok'] ?? false);
    $g->json('/popup/' . $id . '/click', [], $tok);
    $g->json('/popup/' . $id . '/steal', [], $tok);
    $t->equals(404, $g->status);
    $g->json('/popup/' . $id . '/view', [], 'bad-token');
    $t->equals(419, $g->status, 'CSRF protected');
    $o->get('/admin/popups');
    $t->contains('<strong>100,0 %</strong>', $o->body, 'click-through rate: 1 view, 1 click');
    $o->post('/admin/popups/' . $id . '/delete', [], '/admin/popups');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'Bienvenue chez BERRADI'), 'deleted');
});
$t->test('new blocks on a published page: tabs, columns, timeline, pricing, marquee, tiles, notice, quote, WhatsApp, social, contact form, map', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Blocs v15', 'slug' => 'blocs-v15', 'starter' => 'blank'], '/admin/pages/new?kind=landing');
    $id = (int) preg_replace('#\D#', '', $o->location());
    $o->get('/admin/pages/' . $id . '/edit');
    preg_match('#<script type="application/json" id="pb-config">(.*?)</script>#s', $o->body, $m);
    $cfg = json_decode($m[1], true);
    foreach (['tabs', 'columns', 'icon_list', 'quote', 'notice', 'marquee', 'promo_tiles', 'pricing', 'timeline', 'contact_form', 'whatsapp', 'social', 'before_after', 'map', 'spotlight', 'recent'] as $type) {
        $t->assert(isset($cfg['blocks']['types'][$type]), 'block in the editor: ' . $type);
    }
    $T = fn (string $fr) => ['fr' => $fr, 'ar' => ''];
    $sections = [
        ['id' => 'btabs00001', 'type' => 'tabs', 'data' => ['items' => [['title' => $T('Bois'), 'body' => $T('**Hêtre** massif')], ['title' => $T('Acrylique'), 'body' => $T('3 mm')]]]],
        ['id' => 'bprice0001', 'type' => 'pricing', 'data' => ['items' => [['name' => $T('Pack 10 mugs'), 'price' => '690 DH', 'features' => $T("Logo imprimé\nMaquette offerte"), 'featured' => true, 'button' => $T('Devis'), 'url' => '/contact']]]],
        ['id' => 'bmarq00001', 'type' => 'marquee'],
        ['id' => 'btiles0001', 'type' => 'promo_tiles'],
        ['id' => 'bnotic0001', 'type' => 'notice'],
        ['id' => 'bquote0001', 'type' => 'quote', 'data' => ['author' => 'Atelier BERRADI']],
        ['id' => 'btime00001', 'type' => 'timeline'],
        ['id' => 'bcontac001', 'type' => 'contact_form'],
        ['id' => 'bmap000001', 'type' => 'map', 'data' => ['address' => 'Casablanca, Maroc']],
        ['id' => 'bwhats0001', 'type' => 'whatsapp'],
        ['id' => 'bsocial001', 'type' => 'social'],
    ];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => $sections]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false);
    $g = new Browser($base);
    $g->get('/p/blocs-v15');
    $t->equals(200, $g->status);
    foreach (['<strong>Hêtre</strong> massif', 'Pack 10 mugs', 'Maquette offerte', 'pb-marquee', 'pb-tiles', 'Livraison offerte', 'Atelier BERRADI', 'pb-timeline',
        'name="website"', 'data-pb-map="https://www.google.com/maps?q=Casablanca%2C%20Maroc&amp;output=embed"', 'pb-social'] as $needle) {
        $t->contains($needle, $g->body);
    }
    $t->assert(!str_contains($g->body, '<iframe'), 'no third-party frame before a click');
    $o->post('/admin/pages/' . $id . '/delete', [], '/admin/pages');
});

$t->section('v1.6 structural themes, professional product page, more blocks');
$t->test('product page: gallery, savings, stock / made-to-order, delivery dates, buy now → checkout, reviews summary', function (TestRunner $t) use ($base, $simpleProduct): void {
    $slug = $simpleProduct();
    $g = new Browser($base);
    $g->get('/product/' . $slug);
    $t->equals(200, $g->status);
    if (str_contains($g->body, 'data-main-image')) {
        $t->contains('data-lightbox-open', $g->body, 'photos open in a light box');
    }
    foreach (['data-lightbox-images=', 'pdp-facts', 'data-stock-line', 'Livraison estimée', 'data-buy-now', 'name="buy_now"', 'data-saving'] as $needle) {
        $t->contains($needle, $g->body);
    }
    $t->contains('id="tab-desc"', $g->body, 'classic theme: details in tabs');
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1', 'buy_now' => '1'], '/product/' . $slug);
    $t->equals('/checkout', $g->location(), 'buy now goes straight to checkout');
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1'], '/product/' . $slug);
    $t->equals('/cart', $g->location(), 'add to cart still goes to the cart');
});
$t->test('structural themes: header, cards, product layout, accordion details, footer on the shop', function (TestRunner $t) use ($o, $base, $simpleProduct): void {
    $slug = $simpleProduct();
    $o->post('/admin/appearance/theme', ['preset' => 'artisan'], '/admin/appearance/theme');
    $g = new Browser($base);
    $g->get('/product/' . $slug);
    foreach (['hdr-bold', 'card-marketplace', 'pdp-marketplace', 'layout-marketplace'] as $c) {
        $t->contains($c, $g->body);
    }
    $t->contains('pdp-accordion', $g->body, 'artisan: details beside the buy button');
    $t->assert(!str_contains($g->body, 'id="tab-desc"'), 'no tabs in accordion mode');
    $t->contains('pdp-reviews-section', $g->body);
    $o->post('/admin/appearance/theme', ['preset' => 'luxe', 'product' => 'grid', 'header' => 'compact', 'footer_layout' => 'minimal', 'card' => 'nope'], '/admin/appearance/theme');
    $o->follow();
    $t->contains('is-invalid', $o->body . (str_contains($o->body, 'alert-danger') ? 'is-invalid' : ''), 'unknown layout refused');
    $o->post('/admin/appearance/theme', ['preset' => 'luxe', 'product' => 'grid', 'header' => 'compact', 'footer_layout' => 'minimal'], '/admin/appearance/theme');
    $g->get('/');
    foreach (['theme-luxe', 'hdr-compact', 'ftr-minimal', 'data-search-toggle'] as $c) {
        $t->contains($c, $g->body);
    }
    $o->get('/admin/appearance/theme');
    $t->contains('Mise en page', $o->body);
    $t->contains('tc-layout', $o->body, 'layout preview on each theme card');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1'], '/admin/appearance/theme');
    $g->get('/');
    $t->contains('hdr-classic', $g->body);
});
$t->test('v1.6 blocks on a published page: slider, product tabs, comparison, gift finder, collections, reviews carousel', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Blocs v16', 'slug' => 'blocs-v16', 'starter' => 'blank'], '/admin/pages/new?kind=landing');
    $id = (int) preg_replace('#\D#', '', $o->location());
    $o->get('/admin/pages/' . $id . '/edit');
    $sections = [
        ['id' => 'bslide0001', 'type' => 'slider'],
        ['id' => 'bptabs0001', 'type' => 'tabbed_products'],
        ['id' => 'bcompa0001', 'type' => 'comparison'],
        ['id' => 'bfind00001', 'type' => 'gift_finder'],
        ['id' => 'bcoll00001', 'type' => 'collections'],
        ['id' => 'brevca0001', 'type' => 'reviews_carousel', 'data' => ['min_rating' => 1]],
        ['id' => 'bhots00001', 'type' => 'hotspots'],
    ];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => $sections]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false);
    $g = new Browser($base);
    $g->get('/p/blocs-v16');
    $t->equals(200, $g->status);
    foreach (['data-pb-slides', 'Personnalisez votre cadeau', 'pb-ptabs', 'product-card', 'pb-compare', 'bi-check-circle-fill', 'pb-finder-form', 'name="occasion"', 'Jusqu’à 200,00 DH'] as $needle) {
        $t->contains($needle, $g->body);
    }
    $t->assert(!str_contains($g->body, 'pb-hotspots'), 'empty "shop the look" hidden from visitors');
    $g->get('/shop?for=maman&max=200');
    $t->equals(200, $g->status, 'gift finder target works');
    $o->post('/admin/pages/' . $id . '/delete', [], '/admin/pages');
});

$t->section('v1.7 product creation in one step, customer photo switch, wall preview for wall art only, page styles, optimisation');
$t->test('add a gift product with everything at once: customer photo + text, Colour × Size variants, price breaks', function (TestRunner $t) use ($o, $base): void {
    $o->get('/admin/products/create');
    $t->contains('name="client_photo"', $o->body);
    $t->contains('name="ov_values1"', $o->body, 'variants at creation');
    $t->contains('name="page_layout"', $o->body);
    $o->post('/admin/products', [
        'title' => 'Mug photo prénom v17', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'cp_required' => '1', 'cp_width' => '20', 'cp_height' => '9', 'cp_price' => '0',
        'client_text' => '1', 'ct_label' => 'Prénom', 'ct_max' => '15', 'ct_price' => '5',
        'option1_name' => 'Couleur', 'option2_name' => 'Taille', 'ov_values1' => 'Blanc, Noir', 'ov_values2' => '330 ml, 450 ml',
        'tiers' => [['min_qty' => '10', 'discount_percent' => '10'], ['min_qty' => '50', 'discount_percent' => '20']],
        'page_layout' => 'centered',
    ], '/admin/products/create');
    $t->equals(302, $o->status);
    $edit = $o->location();
    $t->assert((bool) preg_match('#/admin/products/(\d+)/edit#', $edit), 'created → edit page');
    $o->follow();
    $t->contains('4 variante', $o->body, '2 × 2 variants generated');
    $g = new Browser($base);
    $g->get('/shop?q=' . rawurlencode('Mug photo prénom v17'));
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    $g->get('/product/' . $m[1]);
    $t->equals(200, $g->status);
    $t->contains('perso[client_photo]', $g->body, 'photo upload on the product page');
    $t->contains('Prénom', $g->body);
    $t->contains('maxlength="15"', $g->body);
    $t->contains('Noir', $g->body);
    $t->contains('450 ml', $g->body);
    $t->contains('pdp-layout-centered', $g->body, 'own page style');
    $t->contains('art-wall is-large is-photo', $g->body, 'gift shown as a real photo, not on a wall');
    $t->assert(!str_contains($g->body, 'data-open-wall'), 'no "Sur mon mur" for a gift');
    // switch the photo off from the form: the field disappears
    preg_match('#/admin/products/(\d+)/edit#', $edit, $mm);
    $o->get($edit);
    $o->post('/admin/products/' . $mm[1], ['title' => 'Mug photo prénom v17', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_text' => '1', 'ct_label' => 'Prénom', 'ct_max' => '15'], $edit);
    $g->get('/product/' . $m[1]);
    $t->assert(!str_contains($g->body, 'perso[client_photo]'), 'photo switched off');
    $t->contains('Prénom', $g->body, 'text kept');
});
$t->test('wall art keeps its wall preview; the photo switch turns the photo builder on', function (TestRunner $t) use ($o, $base): void {
    $g = new Browser($base);
    $g->get('/wall-art');
    preg_match_all('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    foreach (array_unique($m[1]) as $slug) {
        $g->get('/product/' . $slug);
        if (str_contains($g->body, 'data-open-wall')) {
            break;
        }
    }
    $t->contains('data-open-wall', $g->body, 'wall art: "Sur mon mur" available');
    $t->assert(!str_contains($g->body, 'art-wall is-large is-photo'), 'wall art keeps the wall mock-up');
    $o->post('/admin/products', ['title' => 'Toile photo v17', 'product_type' => 'canvas', 'selling_price' => '249.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1'], '/admin/products/create');
    preg_match('#/admin/products/(\d+)/edit#', $o->location(), $mm);
    $o->get('/admin/products/' . $mm[1] . '/edit');
    $t->contains('name="client_photo" value="1" form="product-form" data-reveal="#cp-opts" checked', $o->body, 'wall art: switch kept on');
    // default mode: the customer uploads the photo right on the product page (with the wall preview kept)
    $g->get('/shop?q=' . rawurlencode('Toile photo v17'));
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $sm);
    $g->get('/product/' . $sm[1]);
    $t->contains('perso[client_photo]', $g->body, 'wall art: "add my photo" on the product page');
    $t->contains('data-photo-input', $g->body);
    $t->contains('data-buy', $g->body, 'still added to the cart from the product page');
    // builder mode: the photo builder instead of the upload field
    $o->post('/admin/products/' . $mm[1], ['title' => 'Toile photo v17', 'product_type' => 'canvas', 'selling_price' => '249.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'cp_mode' => 'builder'], '/admin/products/' . $mm[1] . '/edit');
    $g->get('/product/' . $sm[1]);
    $t->contains('custom-wall-art?product=' . $sm[1], $g->body, 'builder mode: "Personnaliser" opens the photo builder');
    $t->assert(!str_contains($g->body, 'perso[client_photo]'), 'no upload field in builder mode');
    $o->get('/admin/products/' . $mm[1] . '/edit');
    $t->contains('value="builder" selected', $o->body, 'mode remembered');
});
$t->test('optimisation page: score, checks and every action', function (TestRunner $t) use ($o): void {
    $o->get('/admin/optimize');
    $t->equals(200, $o->status);
    $t->contains('opt-score', $o->body);
    $t->contains('Qualité du catalogue', $o->body);
    foreach (['clear_cache', 'optimize_db', 'fill_alt', 'fill_seo', 'cleanup', 'optimize_images'] as $a) {
        $o->post('/admin/optimize', ['action' => $a], '/admin/optimize');
        $t->equals('/admin/optimize', $o->location(), $a);
        $o->follow();
        $t->contains('alert-success', $o->body, $a . ' done');
    }
    $o->post('/admin/optimize', ['action' => 'rm -rf'], '/admin/optimize');
    $o->follow();
    $t->contains('Action inconnue', $o->body);
});

$t->test('v1.7.2: photo settings typed naturally ("20 cm", "20,5", "5 DH") never block the save; errors are listed', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/products', ['title' => 'Coussin photo v172', 'product_type' => 'gift_print', 'selling_price' => '149.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'cp_width' => '40 cm', 'cp_height' => '40,5', 'cp_price' => '10 DH', 'client_text' => '1', 'ct_max' => '20 caractères'], '/admin/products/create');
    $t->equals(302, $o->status);
    $t->assert(str_contains($o->location(), '/edit'), 'saved (not sent back with an error)');
    $o->follow();
    $t->contains('Ajouter ma photo', $o->body, 'confirmation that the button is shown');
    $t->contains('name="cp_width" form="product-form" inputmode="decimal" value="40"', $o->body);
    $t->contains('value="40.5"', $o->body);
    $g = new Browser($base);
    $g->get('/shop?q=' . rawurlencode('Coussin photo v172'));
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    $g->get('/product/' . $m[1]);
    $t->contains('data-photo-input', $g->body, 'upload button on the product page');
    $t->contains('maxlength="20"', $g->body);
    $o->post('/admin/products', ['title' => '', 'product_type' => 'gift_print', 'selling_price' => 'abc', 'min_panels' => '1', 'max_panels' => '1'], '/admin/products/create');
    $o->follow();
    $t->contains('<ul class="mb-0 mt-1 ps-3 small"><li>', $o->body, 'each problem listed in the error message');
});

$t->test('v1.7.3: product without variants keeps its photo upload (the price script only targets the price)', function (TestRunner $t) use ($o, $base): void {
    $o->post('/admin/products', ['title' => 'Mug sans variante v173', 'product_type' => 'gift_print', 'selling_price' => '99.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'cp_price' => '10'], '/admin/products/create');
    $g = new Browser($base);
    $g->get('/shop?q=' . rawurlencode('Mug sans variante v173'));
    preg_match('#href="/product/([a-z0-9-]+)"#', $g->body, $m);
    $g->get('/product/' . $m[1]);
    $t->contains('data-photo-input', $g->body);
    $t->assert((bool) preg_match('#data-price-box>\s*<span class="now" data-price>#', $g->body), 'the real price is marked even without variants');
    $t->assert(!preg_match('#data-perso-field data-price=#', $g->body), 'personalisation fields never carry the price marker');
    $t->contains('data-perso-price="10.00"', $g->body);
    $js = (string) file_get_contents(__DIR__ . '/../public/assets/js/storefront.js');
    $t->assert(str_contains(str_replace('"', "'", $js), "querySelector('[data-price-box] [data-price]')"), 'price updates only touch the price (source or minified)');
});

$t->section('v1.8 photo-gift catalogue: one-click shop');
$t->test('v1.8: install the priority catalogue from the admin (hidden products, categories, home layout draft), product pages work once activated', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $o->get('/admin/products/templates');
    $t->equals(200, $o->status);
    foreach (['Boutique « cadeaux photo » en un clic', 'Coque de téléphone personnalisée', 'Affiche de naissance', 'Portrait de famille illustré', 'Coffret anniversaire', 'Prioritaire'] as $s) {
        $t->contains($s, $o->body);
    }
    $before = (int) $q6('SELECT COUNT(*) FROM products');
    $o->post('/admin/products/templates/install', ['scope' => 'bogus'], '/admin/products/templates');
    $t->equals(422, $o->status, 'unknown scope refused');
    $o->post('/admin/products/templates/install', ['scope' => 'priority', 'home' => '1'], '/admin/products/templates');
    $t->equals('/admin/products?status=inactive', $o->location());
    $o->follow();
    $t->contains('produits créés (masqués)', $o->body);
    $after = (int) $q6('SELECT COUNT(*) FROM products');
    $t->assert($after > $before, 'products created: ' . ($after - $before));
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM products WHERE sku IN ('CASE-PHOTO','POSTER-BIRTH','PORTRAIT-FAMILY','BOX-BIRTHDAY') AND is_active = 1"), 'all hidden');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM categories WHERE slug = 'phone-cases'"));
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM pages WHERE is_published = 0 AND (title = 'Boutique cadeaux photo' OR title = 'Accueil — cadeaux photo')"), 'home layout prepared as a draft');
    $o->post('/admin/products/templates/install', ['scope' => 'priority'], '/admin/products/templates');
    $t->equals($after, (int) $q6('SELECT COUNT(*) FROM products'), 'second install creates no duplicate');
    $pdo5->exec("UPDATE products SET is_active = 1 WHERE sku IN ('CASE-PHOTO','POSTER-BIRTH','PORTRAIT-FAMILY','BOX-BIRTHDAY')");
    $g = new Browser($base);
    foreach (['CASE-PHOTO' => ['data-photo-input', '<select'], 'POSTER-BIRTH' => ['type="date"', 'data-photo-input'], 'PORTRAIT-FAMILY' => ['data-photo-input', 'data-wall-studio'], 'BOX-BIRTHDAY' => ['data-photo-input', '<textarea']] as $sku => $needles) {
        $slug = (string) $q6("SELECT slug FROM products WHERE sku = '{$sku}'");
        $g->get('/product/' . $slug);
        $t->equals(200, $g->status, $sku);
        foreach ($needles as $n) {
            $t->contains($n, $g->body, $sku . ' shows ' . $n);
        }
    }
    $g->get('/shop/category/phone-cases');
    $t->equals(200, $g->status);
    $t->contains('Coque de téléphone personnalisée', $g->body);
    $g->get('/shop/category/phone-cases?lang=ar');
    $t->equals(200, $g->status);
    $pdo5->exec("UPDATE products SET is_active = 0 WHERE sku IN ('CASE-PHOTO','POSTER-BIRTH','PORTRAIT-FAMILY','BOX-BIRTHDAY')");
});

$t->section('v1.9 live photo preview, favourites, comparison, tracking');
$t->test('v1.9: live photo preview on personalised products, chosen per product in the admin', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->post('/admin/products', ['title' => 'Mug aperçu v19', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'client_text' => '1', 'ct_label' => 'Prénom', 'ct_max' => '20'], '/admin/products/create');
    $id = (int) $q6("SELECT id FROM products WHERE title = 'Mug aperçu v19'");
    $slug = (string) $q6("SELECT slug FROM products WHERE id = {$id}");
    $g = new Browser($base);
    $g->get('/product/' . $slug);
    $t->contains('data-mockup="mug"', $g->body, 'found from the title');
    $t->contains('js/mockup.js', $g->body);
    $t->contains('data-mockup-line="1"', $g->body, 'the text field is written on the mock-up');
    $t->contains('Aperçu en direct', $g->body);
    $o->get('/admin/products/' . $id . '/edit');
    $t->contains('Automatique ( Mug )', $o->body);
    $o->post('/admin/products/' . $id, ['title' => 'Mug aperçu v19', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1', 'mockup' => 'evil'], '/admin/products/' . $id . '/edit');
    $t->assert($q6("SELECT COALESCE(mockup, '') FROM products WHERE id = {$id}") === '', 'unknown mock-up refused');
    $o->post('/admin/products/' . $id, ['title' => 'Mug aperçu v19', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'mockup' => 'phone'], '/admin/products/' . $id . '/edit');
    $t->equals('phone', (string) $q6("SELECT mockup FROM products WHERE id = {$id}"));
    $g->get('/product/' . $slug);
    $t->contains('data-mockup="phone"', $g->body, 'owner choice wins');
    $o->post('/admin/products/' . $id, ['title' => 'Mug aperçu v19', 'product_type' => 'gift_print', 'selling_price' => '89.00', 'min_panels' => '1', 'max_panels' => '1', 'is_active' => '1',
        'client_managed' => '1', 'client_photo' => '1', 'mockup' => 'none'], '/admin/products/' . $id . '/edit');
    $g->get('/product/' . $slug);
    $t->assert(!str_contains($g->body, 'data-mockup='), 'turned off');
    $t->assert(!str_contains($g->body, 'js/mockup.js'), 'script not loaded');
    $g->get('/product/' . $q6("SELECT slug FROM products WHERE is_active = 1 AND deleted_at IS NULL AND id NOT IN (SELECT product_id FROM product_personalization_fields) ORDER BY id LIMIT 1"));
    $t->assert(!str_contains($g->body, 'data-mockup='), 'no preview without personalisation');
});
$t->test('v1.9: favourites for visitors (cookie) merged into the account at login; comparison page', function (TestRunner $t) use ($base, $q6): void {
    $g = new Browser($base);
    $g->get('/wishlist');
    $t->equals(200, $g->status);
    $t->contains('Aucun favori', $g->body);
    $t->contains('noindex', $g->body);
    $ids = array_map('intval', explode(',', (string) $q6("SELECT GROUP_CONCAT(id ORDER BY id) FROM (SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 3) x")));
    $g->request('POST', '/wishlist/toggle', ['_token' => $g->token(), 'product_id' => (string) $ids[0]], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $res = json_decode($g->body, true);
    $t->equals(true, $res['in'] ?? null, 'added');
    $t->equals(1, $res['count'] ?? null);
    $g->post('/wishlist/toggle', ['product_id' => (string) $ids[1]], '/shop');
    $g->get('/wishlist');
    $t->contains('2 produit(s) dans vos favoris', $g->body);
    $t->contains('data-wish-count>2<', $g->body, 'header counter');
    $t->contains('wish-btn is-on', $g->body);
    $g->request('POST', '/wishlist/toggle', ['_token' => $g->token(), 'product_id' => (string) $ids[1]], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->equals(false, json_decode($g->body, true)['in'] ?? null, 'removed');
    $g->get('/wishlist');
    $g->request('POST', '/wishlist/toggle', ['_token' => $g->token(), 'product_id' => '999999'], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->equals(404, $g->status, 'unknown product');
    $g->request('POST', '/wishlist/toggle', ['product_id' => (string) $ids[2]], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->assert($g->status >= 400, 'CSRF required');
    $t->equals(1, (int) $q6('SELECT COUNT(*) FROM wishlist_items WHERE token IS NOT NULL AND customer_id IS NULL AND product_id = ' . $ids[0]), 'only the hash of the visitor cookie is stored');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM wishlist_items WHERE token NOT REGEXP \'^[a-f0-9]{64}$\''));
    // login: the visitor's favourites join the account
    $g->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $salma = (int) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM wishlist_items WHERE customer_id = {$salma} AND product_id = {$ids[0]}"), 'merged into the account');
    $g->get('/wishlist');
    $t->contains('1 produit(s) dans vos favoris', $g->body);
    $other = new Browser($base);
    $other->get('/wishlist');
    $t->contains('Aucun favori', $other->body, 'another visitor sees nothing');
    // comparison
    $other->get('/compare?ids=' . implode(',', $ids) . ',abc,999999');
    $t->equals(200, $other->status);
    $t->equals(3, substr_count($other->body, 'data-compare-remove='), 'only real products, unknown ids ignored');
    foreach (['Prix', 'Formats / options', 'Personnalisation', 'Fabrication'] as $row) {
        $t->contains('<th scope="row">' . $row . '</th>', $other->body);
    }
    $other->get('/compare?ids=1,2,3,4,5,6');
    $t->assert(substr_count($other->body, 'data-compare-remove=') <= 4, 'at most 4');
    $other->get('/compare');
    $t->contains('Aucun produit à comparer', $other->body);
    $other->get('/product/' . $q6("SELECT slug FROM products WHERE id = {$ids[0]}"));
    $t->contains('data-compare-add="' . $ids[0] . '"', $other->body);
    $t->contains('data-compare-bar', $other->body);
});
$t->test('v1.9: tracking page shows the progress, dates and what happens next', function (TestRunner $t) use ($base, $q6, $pdo5): void {
    $row = $pdo5->query("SELECT id, order_number, customer_email AS email, status FROM orders WHERE customer_email IS NOT NULL AND status NOT IN ('cancelled','returned') ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $g = new Browser($base);
    $g->post('/track', ['number' => $row['order_number'], 'contact' => $row['email']], '/track');
    $t->equals(200, $g->status);
    $t->contains('class="order-progress"', $g->body);
    $t->contains('class="order-next"', $g->body);
    $t->contains('Statut actuel', $g->body);
    $t->assert((bool) preg_match('#<span class="when">#', $g->body), 'date of the steps reached');
});

$t->section('v2.0 marketing, loyalty, admin productivity, blog');
$t->test('v2.0: promotion and gift card created in the admin, used in the cart; gift card balance page', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    foreach (['/admin/marketing/promotions', '/admin/marketing/gift-cards', '/admin/marketing/carts', '/admin/marketing/loyalty', '/admin/posts', '/admin/products/import', '/admin'] as $url) {
        $o->get($url);
        $t->equals(200, $o->status, $url);
    }
    $o->post('/admin/marketing/promotions', ['name' => 'Test −10 % v20', 'promo_type' => 'percent', 'value' => '150', 'scope' => 'all', 'is_active' => '1'], '/admin/marketing/promotions');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM promotions WHERE name = 'Test −10 % v20'"), '150 % refused');
    $o->post('/admin/marketing/promotions', ['name' => 'Test −10 % v20', 'promo_type' => 'percent', 'value' => '10', 'scope' => 'all', 'badge_text' => '−10 %', 'is_active' => '1'], '/admin/marketing/promotions');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM promotions WHERE name = 'Test −10 % v20'"));
    $o->post('/admin/marketing/gift-cards', ['amount' => '5000', 'recipient_name' => 'Test'], '/admin/marketing/gift-cards');
    $gid = (int) $q6("SELECT id FROM gift_cards WHERE recipient_name = 'Test' ORDER BY id DESC LIMIT 1");
    $t->assert($gid > 0, 'gift card created');
    $code = (string) $q6("SELECT code FROM gift_cards WHERE id = {$gid}");
    $o->get('/admin/marketing/gift-cards/' . $gid);
    $t->contains($code, $o->body);
    $g = new Browser($base);
    $g->get('/shop');
    $t->contains('pbadge is-promo', $g->body, 'promotion badge on cards');
    $prod = $pdo5->query("SELECT p.id, v.id AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1 WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND p.track_stock = 0 AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $g->post('/cart/add', ['product_id' => (string) $prod['id'], 'variant_id' => (string) $prod['vid'], 'quantity' => '1'], '/shop');
    $g->post('/cart/coupon', ['code' => $code], '/cart');
    $g->follow();
    $t->contains('Carte cadeau ajoutée', $g->body);
    $t->contains('Promotion : Test −10 % v20', $g->body, 'automatic promotion line');
    $t->contains('Reste à payer', $g->body);
    $g->post('/cart/coupon', ['remove' => 'gift'], '/cart');
    $g->get('/cart');
    $t->assert(!str_contains($g->body, 'Reste à payer'), 'gift card removed');
    $g->get('/gift-card');
    $t->equals(200, $g->status);
    $g->post('/gift-card', ['code' => $code], '/gift-card');
    $t->contains('Solde disponible : 5 000,00 DH', str_replace(["\u{202F}", "\u{00A0}"], ' ', $g->body));
    $g->post('/gift-card', ['code' => 'BWA-ZZZZ-ZZZZ-ZZZZ'], '/gift-card');
    $g->follow();
    $t->contains('n’existe pas', $g->body);
    $pdo5->exec("DELETE FROM promotions WHERE name = 'Test −10 % v20'");
});
$t->test('v2.0: loyalty settings, customer loyalty page with referral link, /r/CODE link; invalid recovery link', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->post('/admin/marketing/loyalty', ['loyalty_enabled' => '1', 'referral_enabled' => '1', 'loyalty_dh_per_point' => '10', 'loyalty_point_value' => '0,10', 'loyalty_min_redeem' => '100',
        'loyalty_max_percent' => '50', 'referral_discount_percent' => '10', 'referral_reward_points' => '200', 'birthday_discount_percent' => '15', 'birthday_valid_days' => '30', 'cart_reminder_hours' => '3'], '/admin/marketing/loyalty');
    $t->equals('1', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'loyalty_enabled'"));
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $c->get('/account/loyalty');
    $t->equals(200, $c->status);
    $t->assert((bool) preg_match('#/r/(AMI[A-Z0-9]{6})#', $c->body, $m), 'referral link shown');
    $salma = (int) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $o->post('/admin/customers/' . $salma . '/points', ['points' => '150', 'note' => 'Geste'], '/admin/customers/' . $salma);
    $c->get('/account/loyalty');
    $t->contains('150', $c->body);
    $n = new Browser($base);
    $n->get('/r/' . $m[1]);
    $t->equals('/', $n->location(), 'link goes to the shop');
    $n->follow();
    $t->contains('Bienvenue', $n->body);
    $n->get('/cart/recover/1/' . str_repeat('a', 48));
    $t->equals('/cart', $n->location(), 'invalid link: back to the cart without taking anything');
    $o->post('/admin/marketing/loyalty', ['loyalty_dh_per_point' => '10', 'loyalty_point_value' => '0,10', 'loyalty_min_redeem' => '100',
        'loyalty_max_percent' => '50', 'referral_discount_percent' => '10', 'referral_reward_points' => '200', 'birthday_discount_percent' => '15', 'birthday_valid_days' => '30', 'cart_reminder_hours' => '3'], '/admin/marketing/loyalty');
    $t->equals('0', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'loyalty_enabled'"), 'turned off again');
});
$t->test('v2.0: CSV export download and import with preview, bulk price change', function (TestRunner $t) use ($o, $q6): void {
    $o->get('/admin/products/export');
    $t->equals(200, $o->status);
    $t->contains('text/csv', (string) ($o->headers['content-type'] ?? ''));
    $t->contains('selling_price', $o->body);
    $sku = (string) $q6('SELECT sku FROM products WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
    $tmp = tempnam(sys_get_temp_dir(), 'csv') . '.csv';
    file_put_contents($tmp, "sku;stock_quantity\n{$sku};42\nHTTP-CSV-NEW;5\n");
    $o->post('/admin/products/import', [], '/admin/products/import', ['csv' => [$tmp, 'text/csv', 'produits.csv']]);
    $t->equals(200, $o->status);
    $t->contains('1 à modifier', $o->body);
    $t->contains('1 ligne(s) refusée(s)', $o->body, 'new product without title refused');
    $t->equals('0', (string) $q6("SELECT COUNT(*) FROM products WHERE sku = '{$sku}' AND stock_quantity = 42"), 'nothing written before confirmation');
    preg_match('#name="token" value="([a-f0-9]{32})"#', $o->body, $m);
    $o->post('/admin/products/import/apply', ['token' => $m[1]], '/admin/products/import');
    $t->equals('1', (string) $q6("SELECT COUNT(*) FROM products WHERE sku = '{$sku}' AND stock_quantity = 42"));
    $o->post('/admin/products/import/apply', ['token' => $m[1]], '/admin/products/import');
    $o->follow();
    $t->contains('expiré', $o->body, 'a preview is applied only once');
    $id = (int) $q6("SELECT id FROM products WHERE sku = '{$sku}'");
    $before = (float) $q6("SELECT selling_price FROM products WHERE id = {$id}");
    $o->post('/admin/products/bulk', ['ids' => [(string) $id], 'bulk_action' => 'price', 'bulk_price_mode' => 'up', 'bulk_value' => '10'], '/admin/products');
    $t->equals((string) round($before * 1.1), (string) (float) $q6("SELECT selling_price FROM products WHERE id = {$id}"), '+10 % rounded to the dirham');
    $o->post('/admin/products/bulk', ['ids' => [(string) $id], 'bulk_action' => 'price', 'bulk_price_mode' => 'down', 'bulk_value' => '150'], '/admin/products');
    $t->equals((string) round($before * 1.1), (string) (float) $q6("SELECT selling_price FROM products WHERE id = {$id}"), '−150 % refused');
    @unlink($tmp);
});
$t->test('v2.0: blog article written in the admin, published, shown with products; inspiration page; sitemap', function (TestRunner $t) use ($o, $base, $q6): void {
    $pid = (int) $q6('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1');
    $o->post('/admin/posts', ['title' => 'Dix idées de cadeaux personnalisés', 'excerpt' => 'Nos coups de cœur', 'body' => "## Pour maman\n\nUn **mug photo** <b>x</b>.", 'category' => 'guides', 'status' => 'draft', 'products' => [(string) $pid]], '/admin/posts/create');
    $id = (int) $q6("SELECT id FROM posts WHERE title = 'Dix idées de cadeaux personnalisés'");
    $t->assert($id > 0);
    $g = new Browser($base);
    $g->get('/blog/dix-idees-de-cadeaux-personnalises');
    $t->equals(404, $g->status, 'draft not public');
    $o->get('/admin/posts/' . $id . '/preview');
    $t->equals(200, $o->status, 'staff preview');
    $o->post('/admin/posts/' . $id, ['title' => 'Dix idées de cadeaux personnalisés', 'excerpt' => 'Nos coups de cœur', 'body' => "## Pour maman\n\nUn **mug photo** <b>x</b>.", 'category' => 'guides', 'status' => 'published', 'products' => [(string) $pid], 'ar_title' => 'عشر أفكار'], '/admin/posts/' . $id . '/edit');
    $g->get('/blog');
    $t->contains('Dix idées de cadeaux personnalisés', $g->body);
    $g->get('/blog/dix-idees-de-cadeaux-personnalises');
    $t->equals(200, $g->status);
    $t->contains('<strong>mug photo</strong>', $g->body);
    $t->contains('&lt;b&gt;x&lt;/b&gt;', $g->body, 'HTML typed in the article is shown as text');
    $t->contains('"@type":"BlogPosting"', $g->body);
    $t->contains('product-card', $g->body, 'linked product shown');
    $g->get('/blog/dix-idees-de-cadeaux-personnalises?lang=ar');
    $t->contains('عشر أفكار', $g->body);
    $g->get('/inspiration');
    $t->equals(200, $g->status);
    $g->get('/sitemap.xml');
    $t->contains('/blog/dix-idees-de-cadeaux-personnalises', $g->body);
    $g->get('/');
    $t->contains('href="/blog"', $g->body, 'footer link');
});

$t->test('2.0.1: after uploading new files, the database update runs by itself on the first visit (no server error)', function (TestRunner $t) use ($base, $pdo5): void {
    $root = dirname(__DIR__);
    $pdo5->exec("DELETE FROM migrations WHERE migration = '2026_01_01_000017_marketing_loyalty_blog'");
    foreach (['post_products', 'posts', 'referrals', 'loyalty_ledger', 'gift_card_transactions'] as $tb) {
        $pdo5->exec("DROP TABLE IF EXISTS {$tb}");
    }
    $pdo5->exec('ALTER TABLE carts DROP FOREIGN KEY fk_carts_gift_card');
    $pdo5->exec('ALTER TABLE carts DROP COLUMN recovery_token, DROP COLUMN referral_code, DROP COLUMN use_points, DROP COLUMN gift_card_id');
    $pdo5->exec('DROP TABLE IF EXISTS gift_cards');
    $pdo5->exec('DROP TABLE IF EXISTS promotions');
    $pdo5->exec('ALTER TABLE orders DROP COLUMN gift_card_amount, DROP COLUMN points_used, DROP COLUMN discount_details');
    $pdo5->exec('ALTER TABLE coupons DROP FOREIGN KEY fk_coupons_customer');
    $pdo5->exec('ALTER TABLE coupons DROP COLUMN customer_id');
    $pdo5->exec('ALTER TABLE customers DROP INDEX uq_customers_referral, DROP COLUMN birthday_coupon_year, DROP COLUMN birth_date, DROP COLUMN referral_code');
    @unlink($root . '/storage/cache/schema_version');
    $g = new Browser($base);
    $g->get('/blog');
    $t->equals(200, $g->status, 'first visit: updated, no 500');
    $t->equals('1', (string) $pdo5->query("SELECT COUNT(*) FROM migrations WHERE migration = '2026_01_01_000017_marketing_loyalty_blog'")->fetchColumn());
    $t->assert(is_file($root . '/storage/cache/schema_version'), 'remembered: no work on the next requests');
    $g->get('/inspiration');
    $t->equals(200, $g->status);
});

$t->test('2.0.2: changing Nom commercial in the settings changes the whole site and the e-mails', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/settings?tab=company');
    preg_match('#name="company_email"[^>]*value="([^"]*)"#', $o->body, $em);
    preg_match('#name="company_phone"[^>]*value="([^"]*)"#', $o->body, $ph);
    $o->post('/admin/settings/company', ['company_name' => 'Atelier Nour Déco', 'company_email' => $em[1] ?? 'contact@example.ma', 'company_phone' => $ph[1] ?? '0522000000'], '/admin/settings?tab=company');
    $t->equals('Atelier Nour Déco', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'company_name'"));
    $from = (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'mail_from_name'");
    $t->equals('Atelier Nour Déco', $from !== '' ? $from : 'Atelier Nour Déco', 'e-mail sender: renamed, or empty = the trade name');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('ATELIER', $g->body, 'logo text');
    $t->contains('Atelier Nour Déco', $g->body, 'footer / title');
    $t->assert(!str_contains($g->body, 'BERRADI WALL ART'), 'old name gone from the home page');
    $g->get('/?lang=ar');
    $t->assert(!str_contains($g->body, 'BERRADI WALL ART'), 'gone in Arabic too');
    $o->get('/admin');
    $t->contains('Atelier Nour Déco · v', $o->body, 'admin footer');
});

$t->test('2.1: square product photos with second photo on hover, animations; options in Apparence → Thème', function (TestRunner $t) use ($o, $base, $q6): void {
    $g = new Browser($base);
    $g->get('/shop');
    $t->assert((bool) preg_match('#<body[^>]*class="[^"]*photo-square[^"]*hover-swap[^"]*motion-on#', $g->body), 'defaults of the classic theme');
    $o->get('/admin/appearance/theme');
    $t->contains('name="photo"', $o->body);
    $t->contains('name="hover"', $o->body);
    $t->contains('name="motion"', $o->body);
    $pid = (int) $q6('SELECT p.id FROM products p WHERE p.is_active = 1 AND p.deleted_at IS NULL AND (SELECT COUNT(*) FROM product_images i WHERE i.product_id = p.id) >= 2 LIMIT 1');
    if ($pid > 0) {
        $g->get('/shop?q=' . rawurlencode((string) $q6("SELECT title FROM products WHERE id = {$pid}")));
        $t->contains('art-piece art-hover', $g->body, 'second photo for the hover');
    }
});

$t->section('v2.2 gifts, wall art, workshop');
$t->test('v2.2: gift checkout (wrap, card, no prices, recipient, date), gift slip; gallery wall; batch view; print file', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $o->post('/admin/marketing/loyalty', ['loyalty_dh_per_point' => '10', 'loyalty_point_value' => '0,10', 'loyalty_min_redeem' => '100', 'loyalty_max_percent' => '50',
        'referral_discount_percent' => '10', 'referral_reward_points' => '200', 'birthday_discount_percent' => '15', 'birthday_valid_days' => '30', 'cart_reminder_hours' => '3',
        'gift_wrap_enabled' => '1', 'gift_wrap_price' => '25', 'gift_message_enabled' => '1', 'gift_delivery_date_enabled' => '1', 'gallery_wall_enabled' => '1'], '/admin/marketing/loyalty');
    $t->equals('25.00', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'gift_wrap_price'"), 'gift options saved');
    $pdo5->exec("DELETE FROM login_attempts WHERE throttle_key LIKE 'throttle:%checkout%'"); // many orders were placed by the suite from this IP
    $g = new Browser($base);
    $prod = $pdo5->query("SELECT p.id, v.id AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1 WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND p.track_stock = 0 AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $g->post('/cart/add', ['product_id' => (string) $prod['id'], 'variant_id' => (string) $prod['vid'], 'quantity' => '1'], '/shop');
    $g->get('/checkout');
    $t->contains('name="is_gift"', $g->body);
    $t->contains('data-gift-wrap', $g->body);
    $g->request('POST', '/cart/gift-wrap', ['_token' => $g->token(), 'on' => '1', 'city' => 'Rabat'], [], ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']);
    $t->contains('Emballage cadeau', (string) (json_decode($g->body, true)['html'] ?? ''), 'totals refreshed with the wrap');
    $common = ['full_name' => 'Karim Test', 'phone' => '0612121212', 'email' => 'gift.http@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '5 Rue des Fleurs', 'payment_method' => 'cod', 'accept_terms' => '1',
        'is_gift' => '1', 'gift_wrap' => '1', 'gift_message' => 'Bonne fête Papa !', 'gift_hide_prices' => '1', 'recipient_name' => 'Papa', 'recipient_phone' => '0611111111'];
    $g->post('/checkout', $common + ['requested_delivery_date' => date('Y-m-d')], '/checkout');
    $g->follow();
    $t->contains('Choisissez une date à partir du', $g->body, 'delivery date too early refused');
    $g->post('/checkout', $common + ['requested_delivery_date' => date('Y-m-d', strtotime('+15 days'))], '/checkout');
    $oid = (int) $q6("SELECT id FROM orders WHERE customer_email = 'gift.http@client.test' ORDER BY id DESC LIMIT 1");
    $t->assert($oid > 0, 'order placed');
    $t->equals('1', (string) $q6("SELECT CONCAT(is_gift, gift_wrap, gift_hide_prices) = '111' FROM orders WHERE id = {$oid}"));
    $t->equals('Papa', (string) $q6("SELECT recipient_name FROM orders WHERE id = {$oid}"));
    $o->get('/admin/orders/' . $oid);
    $t->contains('Commande cadeau', $o->body);
    $t->contains('Bonne fête Papa', $o->body);
    $o->get('/admin/orders/' . $oid . '/gift-slip');
    $t->equals(200, $o->status);
    $t->contains('Pour Papa', $o->body, 'message card');
    $t->contains('les prix ne sont pas indiqués', $o->body);
    // gallery wall
    $g->get('/gallery-wall');
    $t->equals(200, $g->status);
    $t->contains('data-gallery-data', $g->body);
    preg_match('#<script type="application/json" data-gallery-data>(.*?)</script>#s', $g->body, $m);
    $data = json_decode(html_entity_decode($m[1] ?? '{}'), true);
    $a = $data['artworks'][0] ?? null;
    $t->assert($a !== null, 'artworks listed');
    $g->post('/gallery-wall', ['items' => [['product_id' => (string) $a['id'], 'variant_id' => (string) $a['variants'][0]['id']]]], '/gallery-wall');
    $t->equals('/cart', $g->location());
    // workshop
    $o->get('/admin/production/batch');
    $t->equals(200, $o->status);
    $t->contains('À produire', $o->body);
    $o->get('/admin/marketing/loyalty');
    $t->contains('name="gift_wrap_price"', $o->body);
    $cid = (int) $q6('SELECT oc.id FROM order_customizations oc JOIN uploaded_images u ON u.id = oc.uploaded_image_id WHERE u.status <> \'purged\' ORDER BY oc.id DESC LIMIT 1');
    if ($cid > 0) {
        $item = (int) $q6("SELECT order_item_id FROM order_customizations WHERE id = {$cid}");
        $o->get('/admin/artwork/' . $item . '/auto-print/' . $cid);
        $t->equals(200, $o->status, 'print file generated');
        $t->contains('image/jpeg', (string) ($o->headers['content-type'] ?? ''));
        $t->contains('dpi.jpg', (string) ($o->headers['content-disposition'] ?? ''));
    }
    // passe-partout offered in the builder settings
    $g->get('/custom-wall-art');
    $t->contains('data-mat-block', $g->body);
});

$t->section('v2.3 packs, occasions, business, support, WhatsApp, SEO, reports');
$t->test('v2.3: pack created in the back office and added in one click with its discount; occasion countdown; product feed', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $rows = $pdo5->query("SELECT p.id, MIN(v.id) AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1 WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.min_qty <= 1 AND p.track_stock = 0 AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) GROUP BY p.id ORDER BY p.id LIMIT 2")->fetchAll(PDO::FETCH_ASSOC);
    $t->assert(count($rows) === 2, 'two simple products');
    $o->get('/admin/marketing/packs');
    $t->equals(200, $o->status);
    $o->post('/admin/marketing/packs', ['name' => 'Duo test', 'discount_percent' => '1', 'item' => [$rows[0]['id'] . ':' . $rows[0]['vid'], '', ''], 'qty' => ['1', '1', '1']], '/admin/marketing/packs');
    $o->follow();
    $t->contains('au moins 2 produits', $o->body, 'one product refused');
    $o->post('/admin/marketing/packs', ['name' => 'Duo test', 'discount_percent' => '15', 'is_active' => '1', 'item' => [$rows[0]['id'] . ':' . $rows[0]['vid'], $rows[1]['id'] . ':' . $rows[1]['vid']], 'qty' => ['1', '1']], '/admin/marketing/packs');
    $bid = (int) $q6("SELECT id FROM bundles WHERE name = 'Duo test'");
    $t->assert($bid > 0, 'pack saved');
    $t->equals('2', (string) $q6("SELECT COUNT(*) FROM bundle_items WHERE bundle_id = {$bid}"));
    $g = new Browser($base);
    $slug = (string) $q6("SELECT slug FROM products WHERE id = " . (int) $rows[0]['id']);
    $g->get('/product/' . $slug);
    $t->contains('pack-card', $g->body, 'pack block on the product page (replaces "bought together")');
    $t->contains('Duo test', $g->body, 'pack shown on the product page');
    $g->post('/cart/add-many', ['pack' => (string) $bid], '/product/' . $slug);
    $t->equals('/cart', parse_url((string) $g->location(), PHP_URL_PATH) ?: '/cart');
    $g->get('/cart');
    $t->contains('Pack Duo test', $g->body, 'pack discount in the cart totals');
    $o->post('/admin/marketing/packs/' . $bid . '/delete', [], '/admin/marketing/packs');
    $t->equals('0', (string) $q6("SELECT COUNT(*) FROM bundles WHERE id = {$bid}"));
    // occasions: date in 12 days -> countdown strip everywhere
    $o->get('/admin/marketing/occasions');
    $t->equals(200, $o->status);
    $tag = $pdo5->query("SELECT id, name, slug FROM product_tags WHERE tag_type = 'occasion' AND is_active = 1 ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $date = date('Y-m-d', strtotime('+12 days'));
    $o->post('/admin/marketing/occasions', ['occasion_banner_enabled' => '1', 'event_date' => [$tag['id'] => $date], 'countdown_days' => [$tag['id'] => '30'], 'intro' => [$tag['id'] => 'Un cadeau pour elle'], 'intro_ar' => [$tag['id'] => '']], '/admin/marketing/occasions');
    $t->equals($date, (string) $q6("SELECT event_date FROM product_tags WHERE id = " . (int) $tag['id']));
    $g->get('/');
    $t->contains('occasion-strip', $g->body, 'countdown strip');
    $t->contains('data-countdown', $g->body);
    $g->get('/occasion/' . $tag['slug']);
    if ($g->status === 200) {
        $t->contains('occasion-hero', $g->body, 'occasion page countdown');
    }
    $o->post('/admin/marketing/occasions', ['event_date' => [$tag['id'] => ''], 'countdown_days' => [$tag['id'] => '30']], '/admin/marketing/occasions');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'occasion-strip'), 'no date, no strip; banner switch off');
    // product feed: off = 404, on = XML
    $g->get('/feed/products.xml');
    $t->equals(404, $g->status, 'feed off by default');
    $o->get('/admin/seo');
    $t->contains('name="product_feed_enabled"', $o->body);
    $pdo5->exec("UPDATE settings SET setting_value = '1' WHERE setting_key = 'product_feed_enabled'");
    @unlink(dirname(__DIR__) . '/storage/cache/product-feed.xml');
    $g->get('/feed/products.xml');
    if ($g->status === 404) { // the settings cache of the running app
        $o->post('/admin/optimize', ['action' => 'clear_cache'], '/admin/optimize');
        $g->get('/feed/products.xml');
    }
    $t->equals(200, $g->status, 'feed on');
    $t->contains('<g:price>', $g->body);
    $pdo5->exec("UPDATE settings SET setting_value = '0' WHERE setting_key = 'product_feed_enabled'");
});
$t->test('v2.3: business page, quote request, pro account request and approval; bulk order form', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $g = new Browser($base);
    $g->get('/business');
    $t->equals(200, $g->status);
    $t->contains('/business/quote', $g->body);
    $g->get('/business/quote');
    $t->equals(200, $g->status);
    $form = ['company_name' => 'Riad Bleu', 'ice' => '12345', 'contact_name' => 'Samir', 'email' => 'samir@riad.test', 'phone' => '0661223344', 'quantity' => '40', 'message' => 'Tableaux pour 12 chambres, format 50x70.'];
    $g->post('/business/quote', $form, '/business/quote');
    $g->follow();
    $t->contains('ICE', $g->body, 'ICE must have 15 digits');
    $g->post('/business/quote', ['ice' => '001234567000089'] + $form, '/business/quote');
    $ref = (string) $q6("SELECT reference FROM quote_requests WHERE email = 'samir@riad.test' ORDER BY id DESC LIMIT 1");
    $t->assert(str_starts_with($ref, 'DQ-'), 'quote request saved');
    $g->follow();
    $t->contains($ref, $g->body, 'reference shown');
    $o->get('/admin/b2b/quotes');
    $t->contains($ref, $o->body);
    $qid = (int) $q6("SELECT id FROM quote_requests WHERE reference = '{$ref}'");
    $o->get('/admin/b2b/quotes/' . $qid);
    $t->contains('Riad Bleu', $o->body);
    $o->post('/admin/b2b/quotes/' . $qid, ['status' => 'in_progress', 'admin_notes' => 'Rappeler lundi'], '/admin/b2b/quotes/' . $qid);
    $t->equals('in_progress', (string) $q6("SELECT status FROM quote_requests WHERE id = {$qid}"));
    // pro account
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $c->post('/account/business', ['company_name' => 'Salma Events', 'business_sector' => 'events'], '/business');
    $cid = (int) $q6("SELECT id FROM customers WHERE email = 'salma@client.test'");
    $t->equals('pending', (string) $q6("SELECT business_status FROM customers WHERE id = {$cid}"));
    $o->get('/admin/b2b/accounts');
    $t->contains('Salma Events', $o->body);
    $o->post('/admin/b2b/accounts/' . $cid, ['business_status' => 'approved', 'business_discount' => '10'], '/admin/b2b/accounts');
    $t->equals('approved', (string) $q6("SELECT business_status FROM customers WHERE id = {$cid}"));
    $c->get('/business');
    $t->contains('Compte professionnel actif', $c->body);
    $c->get('/business/order');
    $t->equals(200, $c->status);
    $line = $pdo5->query("SELECT p.id, MIN(v.id) AS vid FROM products p JOIN product_variants v ON v.product_id = p.id AND v.is_active = 1 WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.is_customizable = 0 AND p.track_stock = 0 AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) GROUP BY p.id ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $c->post('/business/order', ['line' => [$line['id'] . ':' . $line['vid']], 'qty' => ['12']], '/business/order');
    $c->get('/cart');
    $t->contains('Remise professionnelle (10 %)', $c->body, 'pro discount in the cart');
    $o->post('/admin/b2b/accounts/' . $cid, ['business_status' => 'rejected', 'business_discount' => '0'], '/admin/b2b/accounts');
});
$t->test('v2.3: customer support request with photo, staff answer and internal note; WhatsApp page; profit report', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'salma@client.test', 'password' => 'Client2026'], '/account/login');
    $c->get('/account/support');
    $t->equals(200, $c->status);
    $c->get('/account/support/new?type=question');
    $t->contains('data-support-form', $c->body);
    $c->post('/account/support', ['type' => 'question', 'subject' => 'Délai de livraison', 'message' => 'Bonjour, quand arrivera ma commande ?'], '/account/support/new');
    $ref = (string) $q6("SELECT t.reference FROM support_tickets t JOIN customers c ON c.id = t.customer_id WHERE c.email = 'salma@client.test' ORDER BY t.id DESC LIMIT 1");
    $t->assert(str_starts_with($ref, 'SAV-'), 'request opened');
    $tid = (int) $q6("SELECT id FROM support_tickets WHERE reference = '{$ref}'");
    $o->get('/admin/support');
    $t->contains($ref, $o->body);
    $o->post('/admin/support/' . $tid, ['message' => 'Vérifier avec le transporteur', 'internal' => '1', 'status' => 'in_progress'], '/admin/support/' . $tid);
    $o->post('/admin/support/' . $tid, ['message' => 'Votre colis arrive jeudi.', 'status' => 'waiting_customer'], '/admin/support/' . $tid);
    $c->get('/account/support/' . $ref);
    $t->equals(200, $c->status);
    $t->contains('Votre colis arrive jeudi.', $c->body);
    $t->assert(!str_contains($c->body, 'Vérifier avec le transporteur'), 'internal note hidden from the customer');
    $c->post('/account/support/' . $ref, ['message' => 'Merci beaucoup !'], '/account/support/' . $ref);
    $t->equals('open', (string) $q6("SELECT status FROM support_tickets WHERE id = {$tid}"), 'customer answer re-opens');
    $other = new Browser($base);
    $other->get('/account/support/' . $ref);
    $t->equals('/account/login', $other->location(), 'login required');
    // a damage claim on a delivered order needs a photo; with a photo it is accepted and the photo stays private
    $oid = (int) $q6("SELECT o.id FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.email = 'salma@client.test' ORDER BY o.id DESC LIMIT 1");
    if ($oid > 0) {
        $pdo5->exec("UPDATE orders SET status = 'delivered', delivered_at = NOW() WHERE id = {$oid}");
        $item = (int) $q6("SELECT id FROM order_items WHERE order_id = {$oid} AND (product_type IS NULL OR product_type <> 'service') ORDER BY id LIMIT 1");
        $claim = ['type' => 'reprint', 'order_item_id' => (string) $item, 'reason' => 'damaged', 'message' => 'Le cadre est arrivé cassé dans un coin.'];
        $c->post('/account/support', $claim, '/account/support/new');
        $c->follow();
        $t->contains('photo', $c->body, 'photo required');
        $img = imagecreatetruecolor(400, 300);
        ob_start();
        imagejpeg($img, null, 80);
        $tmpJpg = sys_get_temp_dir() . '/bwa_claim_' . bin2hex(random_bytes(3)) . '.jpg';
        file_put_contents($tmpJpg, (string) ob_get_clean());
        $c->post('/account/support', $claim, '/account/support/new', ['photo_1' => [$tmpJpg, 'image/jpeg', 'casse.jpg']]);
        @unlink($tmpJpg);
        $ref2 = (string) $q6("SELECT reference FROM support_tickets WHERE order_item_id = {$item} ORDER BY id DESC LIMIT 1");
        $t->assert(str_starts_with($ref2, 'SAV-'), 'claim with photo accepted');
        $photos = json_decode((string) $q6("SELECT m.photos FROM support_messages m JOIN support_tickets t ON t.id = m.ticket_id WHERE t.reference = '{$ref2}' ORDER BY m.id LIMIT 1"), true);
        $t->assert(is_array($photos) && count($photos) === 1, 'photo stored');
        $g = new Browser($base);
        $g->get('/storage/support/' . $photos[0]);
        $t->assert($g->status === 403 || $g->status === 404, 'photo not public');
        $mid = (int) $q6("SELECT m.id FROM support_messages m JOIN support_tickets t ON t.id = m.ticket_id WHERE t.reference = '{$ref2}' ORDER BY m.id LIMIT 1");
        $c->get('/account/support/' . $ref2 . '/photo/' . $mid . '/0');
        $t->equals(200, $c->status, 'owner sees the photo');
    }
    // WhatsApp
    $o->get('/admin/whatsapp');
    $t->equals(200, $o->status);
    $t->contains('{name}', $o->body, 'templates with placeholders');
    $wo = (int) $q6("SELECT id FROM orders WHERE customer_phone <> '' AND status NOT IN ('cancelled','returned') ORDER BY id DESC LIMIT 1");
    $o->get('/admin/orders/' . $wo);
    $t->contains('wa-menu', $o->body);
    $o->post('/admin/whatsapp/' . $wo . '/confirm', [], '/admin/orders/' . $wo);
    $t->contains('https://wa.me/212', (string) ($o->headers['location'] ?? ''), 'opens WhatsApp');
    $t->equals('1', (string) $q6("SELECT COUNT(*) FROM whatsapp_log WHERE order_id = {$wo} AND step = 'confirm'"));
    // reports
    $o->get('/admin/reports?report=profit&from=' . date('Y-m-01') . '&to=' . date('Y-m-d'));
    $t->equals(200, $o->status);
    $t->contains('Bénéfice', $o->body);
    $o->get('/admin/reports?report=purchase_list');
    $t->equals(200, $o->status);
    $t->contains('Quantité conseillée', $o->body);
    $o->get('/admin/optimize');
    $t->contains('make_webp', $o->body);
});

$t->section('v2.4 home page hero studio');
$t->test('v2.4: hero studio page with live preview, design saved and shown on the home page, unsafe link refused, visitors cannot preview', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/appearance/hero');
    $t->equals(200, $o->status);
    $t->contains('data-hero-iframe', $o->body);
    $t->assert((bool) preg_match("/frame-src [^;]*'self'/", (string) ($o->headers['content-security-policy'] ?? '')), 'preview allowed in a frame of the same site');
    $o->get('/?hero_preview=wall');
    $t->contains('hs-wall', $o->body, 'staff preview');
    $form = ['hero_style' => 'gallery', 'hero_source' => 'best', 'hero_tone' => 'gold', 'hero_height' => 'normal', 'hero_align' => 'start', 'hero_overlay' => '40',
        'hero_title' => 'Votre *mur*, votre histoire', 'hero_title_ar' => 'جدارك، *قصتك*', 'hero_subtitle' => 'Des tableaux faits main.', 'hero_btn1_label' => 'Créer',
        'hero_btn1_url' => 'javascript:alert(1)', 'hero_points' => "Un\nDeux", 'hero_animate' => '1', 'hero_show_search' => '1'];
    $o->post('/admin/appearance/hero', $form, '/admin/appearance/hero');
    $o->follow();
    $t->contains('Lien non accepté', $o->body, 'unsafe link refused');
    $o->post('/admin/appearance/hero', ['hero_btn1_url' => '/custom-wall-art'] + $form, '/admin/appearance/hero');
    $t->equals('gallery', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'hero_style'"));
    $g = new Browser($base);
    $g->get('/');
    $t->contains('hs-gallery', $g->body);
    $t->contains('hs-tone-gold', $g->body);
    $t->contains('Votre <em>mur</em>, votre histoire', $g->body, 'title with the highlighted word');
    $t->contains('href="/custom-wall-art"', $g->body);
    $t->contains('class="hs-search', $g->body, 'search bar');
    $g->get('/?hero_preview=mosaic');
    $t->assert(!str_contains($g->body, 'hs-mosaic') && str_contains($g->body, 'hs-gallery'), 'visitors see the saved design only');
    $g->get('/lang/ar');
    $g->get('/');
    $t->contains('جدارك، <em>قصتك</em>', $g->body, 'Arabic title');
    $o->post('/admin/appearance/hero', ['hero_style' => 'classic', 'hero_btn1_url' => ''] + $form, '/admin/appearance/hero');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-hero-studio'), 'back to the classic hero');
});

$t->section('v2.5 payment settings, product videos, product page');
$t->test('v2.5: payment charge / discount, label, logo and default method set in the back office, shown and charged at checkout', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $mkJpeg): void {
    $o->get('/admin/payment-methods');
    $t->equals(200, $o->status);
    $t->contains('Frais ou remise', $o->body);
    $t->contains('Paramètres généraux du paiement', $o->body);
    $cod = (int) $q6("SELECT id FROM payment_methods WHERE code = 'cod'");
    $form = ['name' => 'Paiement à la livraison', 'ar_name' => 'الدفع عند الاستلام', 'sort_order' => '1', 'adjust' => 'fee_percent', 'adjust_value' => '30', 'customer_scope' => 'all', 'is_active' => '1', 'badge' => 'Le plus choisi'];
    $o->post('/admin/payment-methods/' . $cod, $form, '/admin/payment-methods');
    $o->follow();
    $t->contains('ne peut pas dépasser 20 %', $o->body, 'charge over 20 % refused');
    $logo = $mkJpeg(120, 60);
    $o->post('/admin/payment-methods/' . $cod, ['adjust' => 'fee_fixed', 'adjust_value' => '20'] + $form, '/admin/payment-methods', ['logo' => [$logo, 'image/jpeg', 'logo.jpg']]);
    @unlink($logo);
    $t->equals('fixed|20.00|0', (string) $q6("SELECT CONCAT(fee_type, '|', fee_value, '|', fee_is_discount) FROM payment_methods WHERE code = 'cod'"));
    $t->assert((bool) preg_match('#^payments/\d{4}/\d{2}/[a-f0-9]{32}\.jpg$#', (string) $q6("SELECT logo FROM payment_methods WHERE code = 'cod'")), 'logo stored with a random name');
    $o->post('/admin/payment-methods-settings', ['payment_default_method' => 'bank_transfer', 'payment_checkout_note' => 'Payez à la réception, en toute confiance.'], '/admin/payment-methods');
    $t->equals('bank_transfer', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'payment_default_method'"));
    $slug = (string) $q6("SELECT p.slug FROM products p WHERE p.deleted_at IS NULL AND p.is_active = 1 AND p.is_customizable = 0 AND p.track_stock = 0 AND p.product_type IN ('canvas', 'framed') AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id) AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) ORDER BY p.id LIMIT 1");
    $g = new Browser($base);
    $g->get('/product/' . $slug);
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->get('/checkout');
    $t->contains('+20,00 DH de frais', $g->body, 'charge shown next to the method');
    $t->contains('Le plus choisi', $g->body);
    $t->contains('class="po-logo"', $g->body);
    $t->contains('Payez à la réception, en toute confiance.', $g->body);
    $t->assert((bool) preg_match('/value="bank_transfer"\s+checked/', $g->body), 'default method preselected');
    $g->json('/checkout/totals', ['city' => 'Casablanca', 'payment_method' => 'cod']);
    $d = $g->data();
    $t->equals('cod', $d['selected'] ?? null);
    $t->contains('Frais de paiement', (string) ($d['html'] ?? ''), 'live totals with the charge');
    $t->assert(in_array('bank_transfer', $d['methods'] ?? [], true));
    $g->get('/checkout');
    $g->post('/checkout', ['full_name' => 'Salma Bennani', 'phone' => '0612345678', 'email' => 'salma@client.test', 'country' => 'MA', 'city' => 'Casablanca', 'address' => '8 Rue Ibnou Sina, Maârif', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $t->contains('/order/confirmation/', $g->location());
    $t->equals('20.00', (string) $q6("SELECT payment_fee FROM orders WHERE customer_email = 'salma@client.test' ORDER BY id DESC LIMIT 1"), 'charge on the order');
    $pdo5->exec("UPDATE payment_methods SET fee_type = 'none', fee_value = 0, badge = NULL WHERE code = 'cod'");
    $pdo5->exec("UPDATE settings SET setting_value = '' WHERE setting_key IN ('payment_default_method', 'payment_checkout_note')");
});
$t->test('v2.5: product videos (file checked by its content, YouTube link), gallery player, highlights, image alt text', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $slug = (string) $q6("SELECT p.slug FROM products p WHERE p.deleted_at IS NULL AND p.is_active = 1 AND p.is_customizable = 0 AND p.track_stock = 0 AND p.product_type IN ('canvas', 'framed') AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id) AND NOT EXISTS (SELECT 1 FROM product_personalization_fields f WHERE f.product_id = p.id) ORDER BY p.id LIMIT 1");
    $pid = (int) $q6("SELECT id FROM products WHERE slug = " . $pdo5->quote($slug));
    $o->get('/admin/products/' . $pid . '/edit');
    $t->contains('data-video-form', $o->body, 'Vidéos tab');
    $fake = tempnam(sys_get_temp_dir(), 'bwav') . '.mp4';
    file_put_contents($fake, 'not a video at all');
    $o->post('/admin/products/' . $pid . '/videos', ['kind' => 'file'], '/admin/products/' . $pid . '/edit', ['video' => [$fake, 'video/mp4', 'clip.mp4']]);
    $o->follow();
    $t->contains('Format non accepté', $o->body, 'renamed text file refused');
    file_put_contents($fake, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2\x00\x00\x00\x08free" . str_repeat("\x00", 64));
    $o->post('/admin/products/' . $pid . '/videos', ['kind' => 'file', 'title' => 'Vue de près', 'autoplay' => '1'], '/admin/products/' . $pid . '/edit', ['video' => [$fake, 'video/mp4', 'clip.mp4']]);
    @unlink($fake);
    $o->post('/admin/products/' . $pid . '/videos', ['kind' => 'link', 'url' => 'https://evil.example/watch?v=dQw4w9WgXcQ'], '/admin/products/' . $pid . '/edit');
    $o->follow();
    $t->contains('pas une vidéo YouTube ou Vimeo valide', $o->body);
    $o->post('/admin/products/' . $pid . '/videos', ['kind' => 'link', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'], '/admin/products/' . $pid . '/edit');
    $t->equals(2, (int) $q6("SELECT COUNT(*) FROM product_videos WHERE product_id = {$pid}"));
    $o->post('/admin/products/' . $pid . '/videos-position', ['video_position' => 'last'], '/admin/products/' . $pid . '/edit');
    $t->equals('last', (string) $q6("SELECT video_position FROM products WHERE id = {$pid}"));
    $img = (int) $q6("SELECT id FROM product_images WHERE product_id = {$pid} ORDER BY id LIMIT 1");
    if ($img > 0) {
        $o->post('/admin/products/' . $pid . '/images/' . $img, ['action' => 'alt', 'alt' => 'Toile de la vallée accrochée au salon'], '/admin/products/' . $pid . '/edit');
        $t->equals('Toile de la vallée accrochée au salon', (string) $q6("SELECT alt FROM product_images WHERE id = {$img}"));
    }
    $pdo5->exec("UPDATE products SET highlights = 'Prête à accrocher\nFabriquée au Maroc' WHERE id = {$pid}");
    $g = new Browser($base);
    $g->get('/product/' . $slug);
    $t->contains('data-stage-video="0"', $g->body);
    $t->contains('.mp4" type="video/mp4"', $g->body, 'uploaded file played by the browser');
    $t->contains('muted loop', $g->body, 'autoplay video is muted');
    $t->contains('data-gv-play="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $g->body, 'YouTube only after a click, no-cookie player');
    $t->assert(!str_contains($g->body, '<iframe src="https://www.youtube'), 'no YouTube frame before the click');
    $t->contains('youtube-nocookie.com', (string) ($g->headers['content-security-policy'] ?? ''), 'player host allowed on this page');
    $t->contains('"@type":"VideoObject"', $g->body);
    $t->contains('class="pdp-highlights"', $g->body);
    $t->contains('Fabriquée au Maroc', $g->body);
    $vid = (int) $q6("SELECT id FROM product_videos WHERE product_id = {$pid} AND kind = 'file'");
    $path = (string) $q6("SELECT path FROM product_videos WHERE id = {$vid}");
    $o->post('/admin/products/' . $pid . '/videos/' . $vid, ['do' => 'delete'], '/admin/products/' . $pid . '/edit');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM product_videos WHERE id = {$vid}"));
    $g->get('/uploads/' . $path);
    $t->equals(404, $g->status, 'file deleted with the video');
    $pdo5->exec("DELETE FROM product_videos WHERE product_id = {$pid}");
    $pdo5->exec("UPDATE products SET highlights = NULL, video_position = 'second' WHERE id = {$pid}");
});

$t->section('v2.6 more site widgets');
$t->test('v2.6 widgets: countdown bar, opening hours, call button, coupon tab, recent purchases, basket reminder, reading progress', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $simpleProduct): void {
    $on = array_fill_keys(['back_to_top', 'whatsapp', 'countdown', 'recent_sales', 'coupon_tab', 'store_hours', 'call_button', 'cart_reminder', 'reading_progress'], '1') + ['whatsapp_side' => 'end'];
    $o->get('/admin/appearance/widgets');
    $t->contains('Compte à rebours', $o->body);
    $t->contains('Réglages des widgets', $o->body);
    $o->post('/admin/appearance/widgets', $on + ['countdown_text' => 'Soldes', 'countdown_end' => '2026-02-31T10:00', 'hours_open' => '18:00', 'hours_close' => '09:00', 'coupon_code' => 'NOPE-404'], '/admin/appearance/widgets');
    $o->follow();
    $t->contains('Date de fin invalide', $o->body);
    $t->contains('après l’heure d’ouverture', $o->body);
    $t->contains('Ce code promo n’existe pas', $o->body);
    $o->post('/admin/appearance/widgets', $on + ['countdown_link' => '//evil.example'], '/admin/appearance/widgets');
    $o->follow();
    $t->contains('id="cd-link" name="countdown_link"', $o->body);
    $t->assert((bool) preg_match('/is-invalid"\s+id="cd-link"|is-invalid" id="cd-link"/', $o->body), 'unsafe link refused');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM settings WHERE setting_key = 'widget_countdown' AND setting_value = '1'"), 'nothing saved');
    $o->post('/admin/appearance/widgets', $on + ['countdown_end' => date('Y-m-d\TH:i', time() + 86400 * 2)], '/admin/appearance/widgets');
    $o->follow();
    $t->contains('indiquez un texte et une date de fin', $o->body, 'countdown needs a text');

    $pdo5->exec("DELETE FROM coupons WHERE code = 'BIENVENUE26'");
    $pdo5->exec("INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, is_active, used_count) VALUES ('BIENVENUE26', 'percent', 10, 300, 1, 0)");
    $pdo5->exec("UPDATE settings SET setting_value = '+212 522 00 00 00' WHERE setting_key = 'company_phone'");
    if ((int) $q6("SELECT COUNT(*) FROM settings WHERE setting_key = 'company_phone'") === 0) {
        $pdo5->exec("INSERT INTO settings (setting_key, setting_value, setting_group, value_type) VALUES ('company_phone', '+212 522 00 00 00', 'company', 'string')");
    }
    $o->post('/admin/appearance/widgets', $on + ['countdown_text' => 'Soldes d’hiver -20 %', 'countdown_text_ar' => 'تخفيضات الشتاء', 'countdown_end' => date('Y-m-d\TH:i', time() + 86400 * 2 + 300), 'countdown_link' => '/shop',
        'coupon_code' => 'bienvenue26', 'coupon_text' => 'Votre cadeau de bienvenue', 'hours_open' => '00:00', 'hours_close' => '23:59', 'hours_days' => ['1', '2', '3', '4', '5', '6', '7'], 'recent_sales_days' => '30'], '/admin/appearance/widgets');
    $t->equals('BIENVENUE26', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_coupon_code'"));
    $g = new Browser($base);
    $g->get('/');
    $t->contains('class="countdown-bar"', $g->body);
    $t->contains('Soldes d’hiver -20 %', $g->body);
    $t->contains('data-cd="d">02<', $g->body, 'two days left');
    $t->contains('href="/shop"', $g->body);
    $t->contains('store-hours is-open', $g->body, 'open now');
    $t->contains('class="call-fab', $g->body);
    $t->contains('href="tel:+212522000000"', $g->body);
    $t->contains('data-coupon-tab', $g->body);
    $t->contains('data-pb-copy="BIENVENUE26"', $g->body);
    $t->contains('-10 %', $g->body);
    $t->contains('dès 300,00', $g->body, 'minimum order shown');
    $t->contains('data-cart-reminder=', $g->body);
    $orders = (int) $q6("SELECT COUNT(*) FROM orders WHERE placed_at >= NOW() - INTERVAL 30 DAY AND status NOT IN ('cancelled', 'returned')");
    if ($orders > 0) {
        $t->contains('data-sales=', $g->body, 'recent purchases from real orders');
        preg_match("/data-sales='([^']*)'/", $g->body, $m);
        $list = json_decode(html_entity_decode($m[1] ?? '[]', ENT_QUOTES), true);
        $t->assert(is_array($list) && $list !== [], 'notices decoded');
        $t->assert(!str_contains($m[1] ?? '', '@'), 'no e-mail address');
    }
    $g->get('/lang/ar');
    $g->get('/');
    $t->contains('تخفيضات الشتاء', $g->body, 'Arabic countdown text');
    $g->get('/lang/fr');
    $slug = $simpleProduct();
    $g->get('/product/' . $slug);
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->get('/checkout');
    $t->assert(!str_contains($g->body, 'data-sales=') && !str_contains($g->body, 'data-coupon-tab'), 'calm checkout: no notice, no coupon tab');
    $pdo5->exec("DELETE FROM posts WHERE slug = 'lire-widget-v26'");
    $pdo5->exec("INSERT INTO posts (slug, title, body, category, status, published_at, created_at) VALUES ('lire-widget-v26', 'Choisir sa toile', 'Un texte pour lire.', 'guides', 'published', NOW() - INTERVAL 1 HOUR, NOW())");
    $g->get('/blog/lire-widget-v26');
    $t->equals(200, $g->status);
    $t->contains('data-reading-progress', $g->body, 'reading progress on articles');
    $pdo5->exec("DELETE FROM posts WHERE slug = 'lire-widget-v26'");
    $pdo5->exec("UPDATE coupons SET is_active = 0 WHERE code = 'BIENVENUE26'");
    $pdo5->exec("UPDATE settings SET setting_value = '" . date('Y-m-d H:i', time() - 60) . "' WHERE setting_key = 'widget_countdown_end'");
    $g->get('/');
    $t->assert(!str_contains($g->body, 'class="countdown-bar"'), 'countdown ended: bar gone');
    $t->assert(!str_contains($g->body, 'data-coupon-tab'), 'coupon disabled: tab gone');
    $o->get('/admin/appearance/widgets');
    $t->contains('n’est pas valable actuellement', $o->body, 'admin warned about the coupon');
    $o->post('/admin/appearance/widgets', array_fill_keys(['back_to_top', 'sticky_cart', 'whatsapp', 'recently_viewed', 'trust_payments', 'free_shipping_bar', 'share', 'reading_progress'], '1') + ['whatsapp_side' => 'end'], '/admin/appearance/widgets');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'store-hours') && !str_contains($g->body, 'call-fab'), 'switched off');
    $pdo5->exec("DELETE FROM coupons WHERE code = 'BIENVENUE26'");
});

$t->section('v2.7 recent purchases settings, offline sales, live chat');
$t->test('v2.7 recent purchases: settings page, real offline sale (no future date, confirmation required) shown with its channel', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $simpleProduct): void {
    $o->get('/admin/marketing/recent-purchases');
    $t->equals(200, $o->status);
    $t->contains('Achats récents', $o->body);
    $spSet = ['enabled' => '1', 'sp_source' => 'both', 'recent_sales_days' => '30', 'sp_pages' => 'all', 'sp_position' => 'start', 'sp_first_delay' => '2', 'sp_show' => '7', 'sp_gap' => '18', 'sp_max' => '3', 'sp_show_image' => '1', 'sp_show_city' => '1', 'sp_show_time' => '1', 'sp_show_channel' => '1', 'sp_mobile' => '1'];
    $o->post('/admin/marketing/recent-purchases/settings', ['enabled' => '1', 'sp_source' => 'both', 'recent_sales_days' => '30', 'sp_pages' => 'all', 'sp_position' => 'start', 'sp_first_delay' => '2', 'sp_show' => '7', 'sp_gap' => '18', 'sp_max' => '3', 'sp_show_image' => '1', 'sp_show_city' => '1', 'sp_show_time' => '1', 'sp_show_channel' => '1', 'sp_mobile' => '1'], '/admin/marketing/recent-purchases');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM settings WHERE setting_key = 'widget_recent_sales' AND setting_value = '1'"), 'enabled from this page');
    $slug = $simpleProduct();
    $pid = (int) $q6("SELECT id FROM products WHERE slug = " . $pdo5->quote($slug));
    $pdo5->exec('DELETE FROM social_proof_entries');
    $sale = ['product_id' => (string) $pid, 'channel' => 'whatsapp', 'city' => 'Essaouira', 'reference' => 'WA du jour'];
    $o->post('/admin/marketing/recent-purchases', $sale + ['sold_at' => date('Y-m-d\TH:i', time() + 3 * 86400), 'confirm_real' => '1'], '/admin/marketing/recent-purchases');
    $o->follow();
    $t->contains('ne peut pas être dans le futur', $o->body);
    $o->post('/admin/marketing/recent-purchases', $sale + ['sold_at' => date('Y-m-d\TH:i', time() - 100 * 86400), 'confirm_real' => '1'], '/admin/marketing/recent-purchases');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM social_proof_entries'), 'more than 90 days old: refused');
    $o->post('/admin/marketing/recent-purchases', $sale + ['sold_at' => date('Y-m-d\TH:i', time() - 3600)], '/admin/marketing/recent-purchases');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM social_proof_entries'), 'not saved without confirming the sale is real');
    $o->post('/admin/marketing/recent-purchases', $sale + ['sold_at' => date('Y-m-d\TH:i', time() - 3600), 'confirm_real' => '1'], '/admin/marketing/recent-purchases');
    $o->follow();
    $t->contains('Vente ajoutée', $o->body);
    $t->contains('Essaouira', $o->body);
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM social_proof_entries WHERE channel = 'whatsapp' AND reference = 'WA du jour'"));
    // only manual entries for this check (orders placed by the earlier tests are more recent)
    $o->post('/admin/marketing/recent-purchases/settings', ['sp_source' => 'manual'] + $spSet, '/admin/marketing/recent-purchases');
    $g = new Browser($base);
    $g->get('/');
    preg_match("/data-sales='([^']*)'/", $g->body, $m);
    $list = json_decode(html_entity_decode($m[1] ?? '[]', ENT_QUOTES), true);
    $hit = array_values(array_filter((array) $list, fn ($n) => ($n['city'] ?? '') === 'Essaouira'));
    $t->assert($hit !== [], 'offline sale in the notices');
    $t->equals('via WhatsApp', $hit[0]['via'] ?? '', 'with where it was sold');
    $t->contains('data-sales-config=', $g->body);
    $id = (int) $q6('SELECT id FROM social_proof_entries LIMIT 1');
    $o->post('/admin/marketing/recent-purchases/' . $id, ['do' => 'toggle'], '/admin/marketing/recent-purchases');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'Essaouira'), 'hidden entry not shown');
    $o->post('/admin/marketing/recent-purchases/' . $id, ['do' => 'delete'], '/admin/marketing/recent-purchases');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM social_proof_entries'));
    $o->post('/admin/marketing/recent-purchases/settings', ['recent_sales_days' => '7'] + $spSet, '/admin/marketing/recent-purchases');
    $t->equals('7', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_recent_sales_days'"), 'settings saved');
});
$t->test('v2.7 live chat: settings, visitor bubble, conversation by cookie, contact rule, team inbox and reply, close, off switch', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pdo5->exec('DELETE FROM chat_conversations');
    $o->get('/admin/chat?tab=settings');
    $t->equals(200, $o->status);
    $t->contains('Afficher le chat sur le site', $o->body);
    $g = new Browser($base);
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-chat '), 'off by default');
    $o->post('/admin/chat/settings', ['chat_enabled' => '1', 'chat_title' => 'Parlons de votre cadre', 'chat_ask_contact' => 'required', 'chat_retention_days' => '180', 'chat_quick_replies' => "Merci, je regarde tout de suite.\nLa livraison prend 2 à 4 jours."], '/admin/chat?tab=settings');
    $g->get('/');
    $t->contains('data-chat ', $g->body, 'bubble on the site');
    $t->contains('Parlons de votre cadre', $g->body);
    $t->contains('name="contact"', $g->body, 'asks for a way to answer');
    $g->json('/chat/send', ['message' => 'Bonjour', 'name' => 'Salma']);
    $t->equals(422, $g->status);
    $t->contains('Indiquez votre prénom', (string) ($g->data()['error'] ?? ''));
    $g->get('/');
    $g->json('/chat/send', ['message' => 'Bonjour, <script>x</script> le cadre est-il inclus ?', 'name' => 'Salma', 'contact' => '0612345678', 'page' => '/product/x', 'website' => '']);
    $t->equals(200, $g->status);
    $d = $g->data();
    $t->equals(true, $d['ok'] ?? null);
    $t->equals('me', $d['messages'][0]['from'] ?? '');
    $conv = (int) $q6('SELECT id FROM chat_conversations ORDER BY id DESC LIMIT 1');
    $t->assert($conv > 0, 'conversation created');
    $t->equals('0612345678', (string) $q6('SELECT contact FROM chat_conversations WHERE id = ' . $conv));
    $other = new Browser($base);
    $other->get('/');
    $other->json('/chat/state', ['after' => 0]);
    $t->equals([], $other->data()['messages'] ?? null, 'another visitor sees nothing');
    $o->get('/admin');
    $t->contains('data-chat-nav-badge', $o->body, 'unread badge in the menu');
    $o->get('/admin/chat?id=' . $conv);
    $t->contains('Salma', $o->body);
    $t->contains('&lt;script&gt;', $o->body, 'visitor text escaped');
    $t->assert(!str_contains($o->body, '<script>x</script>'), 'no raw HTML');
    $t->contains('data-quick=', $o->body, 'quick replies');
    $o->post('/admin/chat/' . $conv . '/reply', ['message' => 'Oui, le cadre est inclus.'], '/admin/chat?id=' . $conv);
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM chat_messages WHERE conversation_id = $conv AND sender = 'staff'"));
    $g->get('/');
    $g->json('/chat/state', ['after' => 0, 'open' => 1]);
    $d = $g->data();
    $t->equals(['me', 'them'], array_column((array) ($d['messages'] ?? []), 'from'));
    $t->equals('Oui, le cadre est inclus.', $d['messages'][1]['text'] ?? '');
    $t->equals(true, $d['online'] ?? null, 'team shown online while the inbox is open');
    $t->equals(0, (int) $q6('SELECT unread_visitor FROM chat_conversations WHERE id = ' . $conv), 'read by the visitor');
    $o->post('/admin/chat/' . $conv . '/action', ['do' => 'close'], '/admin/chat?id=' . $conv);
    $t->equals('closed', (string) $q6('SELECT status FROM chat_conversations WHERE id = ' . $conv));
    $g->get('/checkout');
    $t->assert(!str_contains($g->body, 'data-chat '), 'not on the checkout');
    $o->post('/admin/chat/' . $conv . '/action', ['do' => 'delete'], '/admin/chat?id=' . $conv);
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM chat_messages WHERE conversation_id = ' . $conv), 'deleted with its messages');
    $o->post('/admin/chat/settings', ['chat_ask_contact' => 'optional', 'chat_retention_days' => '180'], '/admin/chat?tab=settings');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-chat '), 'switched off');
    $g->json('/chat/state', ['after' => 0]);
    $t->equals(404, $g->status, 'endpoints closed when the chat is off');
});

$t->section('v2.8 YouCan Pay and YouCan Ship (against a local stand-in of their APIs)');
$mock = (string) getenv('BWA_MOCK_URL');
$ycpKey = 'pri_sandbox_e2e' . str_repeat('k', 20);
$t->test('v2.8 YouCan Pay: keys checked per mode, hosted payment form, payment confirmed with YouCan Pay, signed webhook once', function (TestRunner $t) use ($o, $base, $q6, $p8, $mock, $ycpKey): void {
    if ($mock === '') {
        $t->assert(false, 'run through tests/e2e.sh (needs the API stand-in)');
        return;
    }
    $id = (int) $q6("SELECT id FROM payment_methods WHERE code = 'youcanpay'");
    $t->assert($id > 0, 'YouCan Pay method added by the update');
    $o->get('/admin/payment-methods');
    $t->contains('Carte bancaire (YouCan Pay)', $o->body);
    $t->contains('/webhooks/payments/youcanpay', $o->body, 'webhook address shown');
    $form = ['name' => 'Carte bancaire (YouCan Pay)', 'sort_order' => '5', 'is_active' => '1', 'cfg_private_key' => $ycpKey, 'cfg_public_key' => 'pub_sandbox_e2e' . str_repeat('p', 20)];
    $o->post('/admin/payment-methods/' . $id, $form, '/admin/payment-methods');
    $o->follow();
    $t->contains('En mode test, utilisez les clés pri_sandbox_', $o->body, 'sandbox key refused in live mode');
    $t->equals(0, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$id}"));
    $o->post('/admin/payment-methods/' . $id, $form + ['test_mode' => '1'], '/admin/payment-methods');
    $t->equals(1, (int) $q6("SELECT is_active FROM payment_methods WHERE id = {$id}"));
    $t->assert(!str_contains((string) $q6("SELECT config FROM payment_methods WHERE id = {$id}"), 'pri_sandbox'), 'key encrypted at rest');
    $o->get('/admin/payment-methods');
    $t->assert(!str_contains($o->body, $ycpKey), 'private key never shown again');

    $g = new Browser($base);
    $pid = (string) $q6("SELECT id FROM products WHERE slug = '{$p8}'");
    $g->post('/cart/add', ['product_id' => $pid, 'variant_id' => (string) $q6("SELECT id FROM product_variants WHERE product_id = {$pid} AND is_active = 1 ORDER BY price LIMIT 1"), 'quantity' => '1'], '/product/' . $p8);
    $g->get('/checkout');
    $t->contains('value="youcanpay"', $g->body);
    $g->post('/checkout', ['full_name' => 'Nadia Paiement', 'phone' => '0677001122', 'email' => 'nadia@client.test', 'country' => 'MA', 'city' => 'Rabat', 'address' => '3 rue Oued Fès, Agdal', 'payment_method' => 'youcanpay', 'accept_terms' => '1'], '/checkout');
    $t->assert(preg_match('#^/checkout/pay/(BWA-\d{4}-\d+)/([a-f0-9]{48})$#', $g->location(), $m) === 1, 'payment page: ' . $g->location());
    [$_, $number, $token] = $m;
    $g->get($g->location());
    $t->equals(200, $g->status);
    $t->contains('method="get" action="' . $mock . '/sandbox/payment-form/tok_e2e_', $g->body, 'sent to the YouCan Pay form');
    $t->contains('name="lang" value="fr"', $g->body);
    $sent = json_decode((string) file_get_contents($mock . '/__state'), true)['tokenize'] ?? [];
    $total = (string) $q6("SELECT grand_total FROM orders WHERE order_number = '{$number}'");
    $t->equals((string) (int) round((float) $total * 100), (string) ($sent['amount'] ?? ''), 'amount in centimes');
    $t->equals('MAD', $sent['currency'] ?? '');
    $t->equals($number, $sent['order_id'] ?? '');
    $t->contains('/payment-return/youcanpay/ok/' . $number . '/' . $token, (string) ($sent['success_url'] ?? ''));
    $oid = (int) $q6("SELECT id FROM orders WHERE order_number = '{$number}'");
    // forged / unsigned webhook
    $hook = new Browser($base);
    $evt = (string) json_encode(['id' => 'evt-1', 'event_name' => 'transaction.paid', 'sandbox' => true, 'payload' => ['transaction' => ['id' => 'tx-e2e-1', 'order_id' => $number, 'amount' => $sent['amount'], 'currency' => 'MAD', 'status' => 1]]]);
    $hook->raw('/webhooks/payments/youcanpay', $evt, ['X-YouCanPay-Signature: ' . hash_hmac('sha256', $evt, 'pri_sandbox_wrong')]);
    $t->equals(400, $hook->status, 'bad signature refused');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM payments WHERE order_id = {$oid}"));
    // back from YouCan Pay: the transaction is checked with YouCan Pay before anything is recorded
    $back = new Browser($base);
    $back->get('/payment-return/youcanpay/ok/' . $number . '/' . $token . '?transaction_id=tx-e2e-1');
    $t->equals(303, $back->status);
    $t->equals('paid', (string) $q6("SELECT payment_status FROM orders WHERE id = {$oid}"), 'confirmed by YouCan Pay');
    $t->equals('youcanpay:tx-e2e-1', (string) $q6("SELECT provider_transaction_id FROM payments WHERE order_id = {$oid}"));
    $back->get($back->location());
    $t->contains('Votre paiement est confirmé', $back->body);
    // the signed webhook for the same transaction arrives afterwards: acknowledged, not counted twice
    $hook->raw('/webhooks/payments/youcanpay', $evt, ['X-YouCanPay-Signature: ' . hash_hmac('sha256', $evt, $ycpKey)]);
    $t->equals(200, $hook->status);
    $t->equals('OK', trim($hook->body));
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM payments WHERE order_id = {$oid}"), 'recorded once');
    $t->assert((int) $q6("SELECT COUNT(*) FROM notifications WHERE event = 'payment.received' AND related_id = {$oid}") > 0, 'team alerted');
    $o->post('/admin/payment-methods/' . $id, ['name' => 'Carte bancaire (YouCan Pay)', 'sort_order' => '5', 'test_mode' => '1'], '/admin/payment-methods');
});
$t->test('v2.8 YouCan Ship: account, connection test, choices, parcel from the order (cash on delivery), status followed', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $mock): void {
    if ($mock === '') {
        $t->assert(false, 'run through tests/e2e.sh (needs the API stand-in)');
        return;
    }
    $o->get('/admin/shipping');
    $t->contains('/admin/shipping/youcan-ship', $o->body, 'linked from Livraison');
    $o->get('/admin/shipping/youcan-ship');
    $t->equals(200, $o->status);
    $t->contains('Réglages YouCan Ship', $o->body);
    $o->post('/admin/shipping/youcan-ship', ['ycship_email' => 'atelier@exemple.ma', 'ycship_password' => 'Faux-mot', 'ycship_collect_type' => '1'], '/admin/shipping/youcan-ship');
    $o->post('/admin/shipping/youcan-ship/connect', [], '/admin/shipping/youcan-ship');
    $o->follow();
    $t->contains('YouCan Ship refuse la connexion', $o->body, 'wrong password explained');
    $o->post('/admin/shipping/youcan-ship', ['ycship_email' => 'atelier@exemple.ma', 'ycship_password' => 'Ship2026!', 'ycship_collect_type' => '1', 'ycship_enabled' => '1'], '/admin/shipping/youcan-ship');
    $o->follow();
    $t->contains('testez la connexion puis choisissez', $o->body, 'cannot be turned on before the choices');
    $t->assert(!str_contains($o->body, 'Ship2026!'), 'password never shown');
    $t->assert(!str_contains((string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'ycship_password'"), 'Ship2026'), 'password encrypted');
    $o->post('/admin/shipping/youcan-ship/connect', [], '/admin/shipping/youcan-ship');
    $o->follow();
    $t->contains('Connexion réussie : 1 adresse(s) de ramassage, 1 société(s) de livraison, 3 villes', $o->body);
    $t->contains('Livraison Express', $o->body);
    $o->post('/admin/shipping/youcan-ship', ['ycship_email' => 'atelier@exemple.ma', 'ycship_collect_type' => '1', 'ycship_pickup_address_id' => '999', 'ycship_company_id' => '4'], '/admin/shipping/youcan-ship');
    $o->follow();
    $t->contains('Choix inconnu', $o->body, 'only addresses from the account');
    $o->post('/admin/shipping/youcan-ship', ['ycship_email' => 'atelier@exemple.ma', 'ycship_collect_type' => '1', 'ycship_pickup_address_id' => '31', 'ycship_company_id' => '4', 'ycship_note' => 'Fragile : tableau', 'ycship_enabled' => '1'], '/admin/shipping/youcan-ship');
    $t->equals('1', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'ycship_enabled'"));

    $oid = (int) $q6("SELECT id FROM orders WHERE status NOT IN ('cancelled', 'returned', 'delivered') AND payment_status = 'unpaid' AND shipping_address IS NOT NULL AND shipping_address <> '' ORDER BY id DESC LIMIT 1");
    $pdo5->exec("DELETE FROM shipments WHERE order_id = {$oid}");
    $pdo5->exec("UPDATE orders SET status = 'ready_for_shipping', shipping_city = 'rabat' WHERE id = {$oid}");
    $due = (string) $q6("SELECT balance_due FROM orders WHERE id = {$oid}");
    $o->get('/admin/orders/' . $oid);
    $t->contains('Expédier avec YouCan Ship', $o->body);
    $t->contains('value="Rabat"', $o->body, 'city matched with the YouCan Ship list');
    $o->post('/admin/orders/' . $oid . '/youcan-ship', ['ycship_city' => 'Rabat', 'ycship_note' => 'Fragile : tableau'], '/admin/orders/' . $oid);
    $o->follow();
    $t->contains('Colis créé chez YouCan Ship', $o->body);
    $pkg = json_decode((string) file_get_contents($mock . '/__state'), true)['package'] ?? [];
    $t->equals(1, (int) ($pkg['payment_method'] ?? 0), 'cash on delivery');
    $t->equals($due, (string) ($pkg['collect_money'] ?? ''), 'amount to collect = balance due');
    $t->equals(['31', '4', 'Rabat'], [(string) ($pkg['pickup_address_id'] ?? ''), (string) ($pkg['shipping_company_id'] ?? ''), (string) ($pkg['customer_city'] ?? '')]);
    $sid = (int) $q6("SELECT id FROM shipments WHERE order_id = {$oid} AND provider = 'youcan_ship'");
    $t->assert($sid > 0, 'shipment recorded');
    $t->equals('7001', (string) $q6("SELECT provider_ref FROM shipments WHERE id = {$sid}"));
    $t->assert(!str_contains($o->body, 'Expédier avec YouCan Ship'), 'one parcel per order');
    file_get_contents($mock . '/__set?delivery_status=3');
    $o->post('/admin/shipments/' . $sid . '/youcan-ship-sync', [], '/admin/orders/' . $oid);
    $o->follow();
    $t->contains('Statut mis à jour', $o->body);
    $t->equals('shipped', (string) $q6("SELECT status FROM orders WHERE id = {$oid}"), 'picked up: order shipped');
    file_get_contents($mock . '/__set?delivery_status=4');
    $o->post('/admin/shipments/' . $sid . '/youcan-ship-sync', ['back' => 'list'], '/admin/shipping/youcan-ship');
    $t->equals('/admin/shipping/youcan-ship', $o->location());
    $t->equals('delivered', (string) $q6("SELECT status FROM orders WHERE id = {$oid}"), 'delivered');
    $o->get('/admin/shipping/youcan-ship');
    $t->contains('Livré', $o->body);
    $o->post('/admin/shipping/youcan-ship', ['ycship_email' => 'atelier@exemple.ma', 'ycship_collect_type' => '1', 'ycship_pickup_address_id' => '31', 'ycship_company_id' => '4'], '/admin/shipping/youcan-ship');
    $t->equals('0', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'ycship_enabled'"), 'switched off');
});

$t->section('v2.9 website admin bar, new blocks, new widgets, new themes');
$t->test('v2.9 admin bar: only for logged-in staff, edit links for the page shown, theme preview applied from the site, safe return', function (TestRunner $t) use ($o, $base, $q6, $pdo5, $simpleProduct): void {
    // earlier widget tests saved the widget page without this (new) switch
    $pdo5->exec("DELETE FROM settings WHERE setting_key = 'widget_admin_bar'");
    $g = new Browser($base);
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-adminbar'), 'visitors never see the bar');
    $t->assert(!str_contains($g->body, 'has-adminbar'), 'no body offset for visitors');
    $o->get('/');
    $t->contains('data-adminbar', $o->body, 'staff see the bar');
    $t->contains('has-adminbar', $o->body);
    $t->contains('Modifier la page d&apos;accueil', $o->body);
    $t->contains('href="/admin/appearance/theme"', $o->body, 'theme link');
    $t->contains('href="/admin/appearance/widgets"', $o->body, 'widgets link');
    $t->contains('data-ab-seo', $o->body, 'page analysis');
    $t->contains('href="/admin/seo?tab=pages#page-' . md5('/') . '"', $o->body, 'SEO of this page');
    $t->contains('action="/admin/logout"', $o->body, 'logout form');
    $t->contains('?theme_preview=pop', $o->body, 'new themes in the switcher');
    $slug = $simpleProduct();
    $t->assert($slug !== '', 'a product to open');
    $o->get('/product/' . $slug);
    $pid = (int) $q6("SELECT id FROM products WHERE slug = '" . addslashes($slug) . "'");
    $t->contains('href="/admin/products/' . $pid . '/edit"', $o->body, 'edit this product');
    $t->contains('Modifier ce produit', $o->body);
    $cat = (string) $q6('SELECT slug FROM categories WHERE is_active = 1 ORDER BY id LIMIT 1');
    if ($cat !== '') {
        $o->get('/shop/category/' . $cat);
        $t->contains('Modifier cette catégorie', $o->body, 'edit this category');
    }
    // theme preview on the live page, then applied
    $o->get('/shop?theme_preview=riad');
    $t->contains('theme-riad', $o->body);
    $t->contains('tex-zellige', $o->body, 'texture class');
    $t->contains('ttl-ornament', $o->body, 'title style class');
    $t->contains('ab-preview-banner', $o->body, 'preview banner');
    $t->contains('name="back" value="/shop"', $o->body);
    $g->get('/shop?theme_preview=riad');
    $t->assert(!str_contains($g->body, 'theme-riad'), 'visitors cannot preview');
    $o->post('/admin/appearance/theme/apply', ['preset' => 'riad', 'back' => '/shop'], '/shop?theme_preview=riad');
    $t->equals('/shop', $o->location(), 'back to the page');
    $t->equals('riad', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_preset'"));
    $g->get('/');
    $t->contains('theme-riad', $g->body, 'applied for visitors');
    $o->post('/admin/appearance/theme/apply', ['preset' => 'classic', 'back' => '//evil.example/x'], '/');
    $t->assert(!str_contains((string) $o->location(), 'evil.example'), 'no redirect to another site');
    $o->post('/admin/appearance/theme/apply', ['preset' => 'nope', 'back' => '/'], '/');
    $t->equals('classic', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_preset'"), 'unknown preset ignored');
    $g->post('/admin/appearance/theme/apply', ['preset' => 'pop', 'back' => '/'], '/');
    $t->equals('classic', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_preset'"), 'visitors cannot apply a theme');
});
$t->test('v2.9 blocks: twelve new blocks published on a landing page, real data only (articles, shop details, live coupon)', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Blocs v29', 'slug' => 'blocs-v29', 'starter' => 'blank'], '/admin/pages/new?kind=landing');
    $edit = (string) $o->location();
    $id = (int) preg_replace('#\D#', '', $edit);
    $t->assert($id > 0, 'page created');
    $o->get($edit);
    preg_match('#<script type="application/json" id="pb-config">(.*?)</script>#s', $o->body, $m);
    $cfg = json_decode($m[1] ?? '{}', true);
    foreach (['steps', 'blog_posts', 'trust_badges', 'team', 'image_cards', 'divider', 'video_hero', 'flip_cards', 'parallax', 'store_info', 'progress', 'coupon'] as $type) {
        $t->assert(isset($cfg['blocks']['types'][$type]), "block {$type} offered in the editor");
    }
    $pdo5->exec("DELETE FROM coupons WHERE code IN ('BLOC29', 'FINI29')");
    $pdo5->exec("INSERT INTO coupons (code, discount_type, discount_value, is_active, used_count) VALUES ('BLOC29', 'percent', 15, 1, 0)");
    $pdo5->exec("INSERT INTO coupons (code, discount_type, discount_value, is_active, used_count, ends_at) VALUES ('FINI29', 'percent', 15, 1, 0, '2020-01-01 00:00:00')");
    $L = fn (string $fr) => ['fr' => $fr, 'ar' => ''];
    $sections = [
        ['id' => 'v29steps01', 'type' => 'steps', 'data' => ['look' => 'circles']],
        ['id' => 'v29blog001', 'type' => 'blog_posts', 'data' => ['count' => 3]],
        ['id' => 'v29trust01', 'type' => 'trust_badges', 'data' => ['look' => 'pills']],
        ['id' => 'v29team001', 'type' => 'team', 'data' => ['items' => [['name' => 'Samira', 'role' => $L('Graveuse'), 'text' => $L('')]]]],
        ['id' => 'v29cards01', 'type' => 'image_cards', 'data' => ['look' => 'framed', 'items' => [['title' => $L('Toiles'), 'text' => $L('Grand format'), 'button' => $L('Voir'), 'url' => '/wall-art']]]],
        ['id' => 'v29divid01', 'type' => 'divider', 'data' => ['look' => 'wave', 'color' => '#ff0000']],
        ['id' => 'v29video01', 'type' => 'video_hero', 'data' => ['title' => $L('Atelier en vidéo'), 'video_url' => 'https://evil.example/x.mp4']],
        ['id' => 'v29flip001', 'type' => 'flip_cards', 'data' => []],
        ['id' => 'v29paral01', 'type' => 'parallax', 'data' => ['title' => $L('Parallaxe test')]],
        ['id' => 'v29store01', 'type' => 'store_info', 'data' => ['show_map' => true]],
        ['id' => 'v29progr01', 'type' => 'progress', 'data' => ['items' => [['label' => $L('Commandes livrées à temps'), 'value' => 150]]]],
        ['id' => 'v29coupo01', 'type' => 'coupon', 'data' => ['code' => 'bloc29']],
        ['id' => 'v29coupo02', 'type' => 'coupon', 'data' => ['code' => 'FINI29', 'title' => $L('Coupon expiré visible ?')]],
    ];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => $sections]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false, 'published');
    $g = new Browser($base);
    $g->get('/p/blocs-v29');
    $t->equals(200, $g->status);
    $t->contains('pb-steps is-circles', $g->body, 'steps');
    $t->contains('Comment ça marche', $g->body, 'steps default title');
    $t->contains('pb-badges is-pills', $g->body, 'trust badges');
    $t->contains('Samira', $g->body, 'team member');
    $t->contains('pb-member-initial', $g->body, 'initial when no photo');
    $t->contains('pb-icards', $g->body);
    $t->contains('href="/wall-art"', $g->body, 'card link');
    $t->contains('pb-divider is-wave', $g->body);
    $t->contains('--pb-div:#ff0000', $g->body, 'divider colour');
    $t->contains('Atelier en vidéo', $g->body);
    $t->assert(!str_contains($g->body, 'evil.example'), 'outside video address refused');
    $t->contains('pb-flip', $g->body, 'flip cards with their defaults');
    $t->contains('Parallaxe test', $g->body);
    $t->contains('aria-valuenow="100"', $g->body, 'progress capped at 100 %');
    $t->contains('data-pb-copy="BLOC29"', $g->body, 'live coupon shown (code normalised)');
    $t->contains('-15 %', $g->body);
    $t->assert(!str_contains($g->body, 'FINI29') && !str_contains($g->body, 'Coupon expiré visible'), 'expired coupon hidden');
    $posts = (int) $q6("SELECT COUNT(*) FROM posts WHERE status = 'published' AND published_at <= NOW()");
    $t->assert($posts > 0 ? str_contains($g->body, 'pb-posts') : !str_contains($g->body, 'pb-posts'), 'articles block follows the real articles (' . $posts . ')');
    $address = trim((string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'company_address'"));
    if ($address !== '') {
        $t->contains('pb-store', $g->body, 'shop details from the settings');
    }
    $o->get('/p/blocs-v29');
    $t->contains('Modifier cette page', $o->body, 'admin bar: edit this builder page');
    $t->contains('href="/admin/pages/' . $id . '/edit"', $o->body);
    $o->post('/admin/pages/' . $id . '/unpublish', [], '/admin/pages');
});
$t->test('v2.9 widgets: admin bar switch, accessibility menu, newsletter bar, smart header, image protection', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/appearance/widgets');
    foreach (['Barre d’administration sur le site', 'Menu accessibilité', 'Barre newsletter', 'En-tête intelligent', 'Protection des images'] as $label) {
        $t->contains($label, $o->body, $label);
    }
    $on = array_fill_keys(['back_to_top', 'accessibility', 'newsletter_bar', 'smart_header', 'image_protect'], '1') + ['whatsapp_side' => 'end'];
    $o->post('/admin/appearance/widgets', $on + ['newsletter_text' => 'Rejoignez le club de l’atelier', 'hours_days' => ['1']], '/admin/appearance/widgets');
    $o->follow();
    $t->contains('Rejoignez le club de l’atelier', $o->body, 'text saved');
    $o->get('/');
    $t->assert(!str_contains($o->body, 'data-adminbar'), 'admin bar switched off');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('data-a11y-panel', $g->body, 'accessibility menu');
    $t->contains('data-nl-bar', $g->body, 'newsletter bar');
    $t->contains('Rejoignez le club de l’atelier', $g->body);
    $t->contains('name="consent"', $g->body, 'consent required');
    $t->contains('smart-header', $g->body);
    $t->contains('img-protect', $g->body);
    $g->get('/cart');
    $t->assert(!str_contains($g->body, 'data-nl-bar'), 'no newsletter bar on the basket');
    $o->post('/admin/appearance/widgets', array_fill_keys(['back_to_top', 'admin_bar', 'whatsapp', 'recently_viewed', 'trust_payments', 'free_shipping_bar', 'share', 'sticky_cart', 'reading_progress'], '1') + ['whatsapp_side' => 'end', 'hours_days' => ['1']], '/admin/appearance/widgets');
    $o->get('/');
    $t->contains('data-adminbar', $o->body, 'admin bar back');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-nl-bar') && !str_contains($g->body, 'smart-header'), 'widgets off again');
});
$t->test('v2.9 themes: 21 presets in the back office, new style options validated and applied', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/appearance/theme');
    foreach (['Corporate', 'Prestige', 'Scandinave', 'Studio', 'Riad', 'Pop', 'Coucher de soleil', 'Océan', 'Kraft', 'Néo'] as $name) {
        $t->contains($name, $o->body, $name);
    }
    $t->contains('name="texture"', $o->body);
    $t->contains('name="titles"', $o->body);
    $o->post('/admin/appearance/theme', ['preset' => 'modern', 'texture' => 'dots', 'titles' => 'marker', 'hover' => 'tilt', 'buttons' => 'soft', 'fonts' => 'syne_inter', 'font_ar' => 'readex'], '/admin/appearance/theme');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('theme-modern', $g->body);
    $t->contains('tex-dots', $g->body);
    $t->contains('ttl-marker', $g->body);
    $t->contains('hover-tilt', $g->body);
    $t->contains('btn-soft', $g->body);
    $t->contains('family=Syne', $g->body, 'new font loaded');
    $t->contains('Readex+Pro', $g->body, 'new Arabic font');
    $o->post('/admin/appearance/theme', ['preset' => 'modern', 'texture' => 'stripes'], '/admin/appearance/theme');
    $t->equals('dots', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_texture'"), 'unknown texture refused');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1'], '/admin/appearance/theme');
    $g->get('/');
    $t->contains('tex-none', $g->body);
});

$t->section('v3.0 structural themes, new blocks, new widgets');
$t->test('v3.0 themes: each theme changes the home page, hero, header, cards and footer; preview, apply, keep my home page', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pdo5->exec("UPDATE pages SET is_published = 0 WHERE kind = 'home'");
    $o->post('/admin/appearance/theme/apply', ['preset' => 'classic', 'back' => '/'], '/');
    $g = new Browser($base);
    $g->get('/');
    $t->contains('data-home-design="store"', $g->body, 'classic: full store home page');
    $o->get('/?theme_preview=galerie');
    $t->contains('data-home-design="gallery"', $o->body, 'preview: gallery home page');
    $t->contains('hdr-split', $o->body, 'one-row header');
    $t->contains('card-framed', $o->body, 'framed product cards');
    $t->contains('hs-wall', $o->body, 'hero of the theme');
    $o->get('/?theme_preview=pop');
    $t->contains('data-home-design="gifts"', $o->body, 'pop: gift shop home page');
    $t->contains('hdr-boxed', $o->body);
    $t->contains('card-polaroid', $o->body);
    $t->contains('ftr-big', $o->body);
    $t->contains('hs-gifts', $o->body);
    $t->contains('Appliquer ce thème', $o->body);
    $o->get('/?theme_preview=modern');
    $t->contains('data-home-design="modern"', $o->body);
    $t->contains('hs-mosaic', $o->body);
    $g->get('/?theme_preview=galerie');
    $t->contains('data-home-design="store"', $g->body, 'visitors still see the live theme');
    // apply the whole theme
    $o->post('/admin/appearance/theme/apply', ['preset' => 'galerie', 'back' => '/'], '/?theme_preview=galerie');
    $g->get('/');
    $t->contains('data-home-design="gallery"', $g->body, 'applied: gallery home page for visitors');
    $t->contains('hdr-split', $g->body);
    $t->equals('theme', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'hero_style'"), 'hero follows the theme');
    // a published home page of the owner: kept with "keep my home page"
    $o->post('/admin/pages', ['kind' => 'home', 'title' => 'Mon accueil', 'starter' => 'home'], '/admin/pages/new?kind=home');
    $id = (int) $q6("SELECT id FROM pages WHERE kind = 'home' ORDER BY id DESC LIMIT 1");
    $t->assert($id > 0, 'home page exists');
    $o->get('/admin/pages/' . $id . '/edit');
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => [
        ['id' => 'v30home01', 'type' => 'heading', 'data' => ['title' => ['fr' => 'Accueil du propriétaire', 'ar' => '']]],
    ]]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false, 'owner home published');
    $o->get('/?theme_preview=luxe');
    $t->contains('Appliquer sans changer ma page d', $o->body, 'keep-home choice offered');
    $o->post('/admin/appearance/theme/apply', ['preset' => 'luxe', 'back' => '/', 'home' => 'keep'], '/?theme_preview=luxe');
    $g->get('/');
    $t->contains('Accueil du propriétaire', $g->body, 'owner home page kept');
    $t->contains('theme-luxe', $g->body, 'theme applied');
    $o->post('/admin/appearance/theme/apply', ['preset' => 'luxe', 'back' => '/'], '/?theme_preview=luxe');
    $g->get('/');
    $t->contains('data-home-design="luxe"', $g->body, 'full apply shows the theme home page');
    $t->assert(!str_contains($g->body, 'Accueil du propriétaire'), 'owner page not shown');
    $t->equals(1, (int) $q6("SELECT is_published FROM pages WHERE id = " . $id), 'owner page kept in the builder');
    // theme page options
    $o->get('/admin/appearance/theme');
    $t->contains('name="home_source"', $o->body);
    $t->contains('name="hero_follow"', $o->body);
    foreach (['name="menu"', 'name="sections"', 'name="home"', 'name="hero"', 'name="hero_tone"', 'name="width"'] as $f) {
        $t->contains($f, $o->body, $f);
    }
    $t->contains('Galerie d’art', $o->body, 'home design shown on theme cards');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'home_source' => 'auto', 'hero_follow' => '1', 'home' => 'magazine', 'header' => 'bold', 'card' => 'gallery', 'menu' => 'pill', 'sections' => 'cards', 'footer_layout' => 'big', 'width' => 'wide'], '/admin/appearance/theme');
    $g->get('/');
    $t->contains('Accueil du propriétaire', $g->body, '"auto": published owner home page');
    foreach (['hdr-bold', 'card-gallery', 'menu-pill', 'sec-cards', 'ftr-big', 'width-wide'] as $c) {
        $t->contains($c, $g->body, $c);
    }
    $pdo5->exec("UPDATE pages SET is_published = 0 WHERE kind = 'home'");
    $g->get('/');
    $t->contains('data-home-design="magazine"', $g->body, 'home design chosen on its own');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1', 'hero_follow' => '1', 'home_source' => 'auto'], '/admin/appearance/theme');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'home' => 'disco'], '/admin/appearance/theme');
    $t->equals('', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_home'"), 'unknown home design refused');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1', 'hero_follow' => '1', 'home_source' => 'auto'], '/admin/appearance/theme');
    // hero page: "follow the theme"
    $o->get('/admin/appearance/hero');
    $t->contains('value="theme"', $o->body, 'hero can follow the theme');
});
$t->test('v3.0 blocks: eight new blocks published on a landing page', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Blocs v30', 'slug' => 'blocs-v30', 'starter' => 'blank'], '/admin/pages/new?kind=landing');
    $id = (int) preg_replace('#\D#', '', (string) $o->location());
    $t->assert($id > 0, 'page created');
    $o->get('/admin/pages/' . $id . '/edit');
    preg_match('#<script type="application/json" id="pb-config">(.*?)</script>#s', $o->body, $m);
    $cfg = json_decode($m[1] ?? '{}', true);
    foreach (['announcement', 'split_banner', 'product_slider', 'big_marquee', 'photo_wall', 'budget_links', 'category_grid', 'feature_rows'] as $type) {
        $t->assert(isset($cfg['blocks']['types'][$type]), "block {$type} offered in the editor");
    }
    $L = fn (string $fr) => ['fr' => $fr, 'ar' => ''];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => [
        ['id' => 'v30ann001', 'type' => 'announcement', 'data' => ['text' => $L('Atelier ouvert samedi'), 'button' => $L('Contact'), 'url' => '/contact', 'look' => 'dark']],
        ['id' => 'v30split01', 'type' => 'split_banner', 'data' => []],
        ['id' => 'v30slide01', 'type' => 'product_slider', 'data' => ['source' => 'new', 'count' => 6]],
        ['id' => 'v30bigmq01', 'type' => 'big_marquee', 'data' => ['outline' => true]],
        ['id' => 'v30photo01', 'type' => 'photo_wall', 'data' => ['title' => $L('Mur vide visible ?')]],
        ['id' => 'v30budge01', 'type' => 'budget_links', 'data' => ['budgets' => '150, 300']],
        ['id' => 'v30catgr01', 'type' => 'category_grid', 'data' => ['look' => 'list']],
        ['id' => 'v30rows001', 'type' => 'feature_rows', 'data' => ['items' => [['image' => '', 'eyebrow' => $L(''), 'title' => $L('Notre histoire'), 'text' => $L('Un atelier familial.'), 'button' => $L(''), 'url' => '']]]],
    ]]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false, 'published');
    $g = new Browser($base);
    $g->get('/p/blocs-v30');
    $t->equals(200, $g->status);
    $t->contains('pb-announce is-dark', $g->body);
    $t->contains('Atelier ouvert samedi', $g->body);
    $t->contains('pb-splitban', $g->body, 'split banners with their defaults');
    $t->contains('href="/wall-art"', $g->body);
    $hasNew = (int) $q6('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL AND is_new = 1') > 0;
    $t->assert($hasNew ? str_contains($g->body, 'data-pslider') : !str_contains($g->body, 'data-pslider'), 'slider follows the real products');
    $t->contains('pb-bigmq', $g->body);
    $t->contains('is-outline', $g->body);
    $t->assert(!str_contains($g->body, 'Mur vide visible'), 'photo wall without photos hidden');
    $t->contains('/shop?max=150', $g->body, 'budget links to the shop');
    $t->contains('/shop?min=150&amp;max=300', $g->body);
    $t->contains('/shop?min=300', $g->body);
    $t->contains('Notre histoire', $g->body);
    $t->contains('pb-frow no-image', $g->body);
    $g->get('/shop?max=150');
    $t->equals(200, $g->status, 'budget link works');
    $o->post('/admin/pages/' . $id . '/unpublish', [], '/admin/pages');
});
$t->test('v3.0 widgets: mobile bar, scroll reveal, floating basket, seasonal decoration', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/appearance/widgets');
    foreach (['Barre de navigation mobile', 'Apparition au défilement', 'Panier flottant', 'Décor saisonnier', 'Croissants de lune'] as $label) {
        $t->contains($label, $o->body, $label);
    }
    $on = array_fill_keys(['back_to_top', 'mobile_bar', 'scroll_reveal', 'floating_cart', 'seasonal'], '1') + ['whatsapp_side' => 'end', 'seasonal_effect' => 'moons', 'hours_days' => ['1']];
    $o->post('/admin/appearance/widgets', $on, '/admin/appearance/widgets');
    $t->equals('moons', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_seasonal_effect'"));
    $g = new Browser($base);
    $g->get('/');
    $t->contains('class="mobile-bar"', $g->body, 'mobile bar');
    $t->contains('has-mobilebar', $g->body);
    $t->contains('scroll-reveal', $g->body);
    $t->contains('data-floating-cart', $g->body, 'floating basket');
    $t->contains('seasonal-fx fx-moons', $g->body, 'seasonal decoration');
    $g->get('/cart');
    $t->assert(!str_contains($g->body, 'class="mobile-bar"') && !str_contains($g->body, 'data-floating-cart'), 'not on the basket page');
    $o->post('/admin/appearance/widgets', ['whatsapp_side' => 'end', 'seasonal_effect' => 'fireworks', 'back_to_top' => '1', 'hours_days' => ['1']], '/admin/appearance/widgets');
    $t->equals('snow', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_seasonal_effect'"), 'unknown decoration refused');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'seasonal-fx') && !str_contains($g->body, 'class="mobile-bar"'), 'switched off');
});


$t->section('v3.1 more home pages, blocks and widgets');
$t->test('v3.1 home pages: picker of 15 home pages, staff preview, admin bar, themes using the new pages', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pdo5->exec("UPDATE pages SET is_published = 0 WHERE kind = 'home'");
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1', 'hero_follow' => '1', 'home_source' => 'auto'], '/admin/appearance/theme');
    $o->get('/admin/appearance/theme');
    $t->contains('id="home-picker"', $o->body, 'home page picker');
    $t->contains('16 pages d’accueil prêtes', $o->body);
    $t->equals(17, substr_count($o->body, 'type="radio" name="home"'), 'follow the theme + 16 home pages');
    foreach (['photo', 'laser', 'promo', 'story', 'business', 'lookbook', 'express'] as $d) {
        $t->contains('?home_preview=' . $d, $o->body, "{$d}: preview link");
    }
    $t->contains('Cadeaux photo', $o->body);
    $t->contains('Atelier gravure', $o->body);
    $g = new Browser($base);
    foreach (['photo', 'laser', 'promo', 'story', 'business', 'lookbook', 'express'] as $d) {
        $o->get('/?home_preview=' . $d);
        $t->equals(200, $o->status, "{$d}: preview works");
        $t->contains('data-home-design="' . $d . '"', $o->body, "{$d}: shown to the owner");
        $t->contains('home-' . $d, $o->body);
        $t->assert(!str_contains($o->body, 'Fatal') && !str_contains($o->body, 'Warning:'), "{$d}: no PHP error");
    }
    $g->get('/?home_preview=lookbook');
    $t->contains('data-home-design="store"', $g->body, 'visitors cannot preview');
    $o->get('/?home_preview=disco');
    $t->contains('data-home-design="store"', $o->body, 'unknown home page ignored');
    $o->post('/admin/appearance/widgets', ['admin_bar' => '1', 'back_to_top' => '1', 'whatsapp_side' => 'end', 'seasonal_effect' => 'snow', 'hours_days' => ['1']], '/admin/appearance/widgets');
    $o->get('/');
    $t->contains('Pages d’accueil', $o->body, 'admin bar: home pages menu');
    $t->contains('?home_preview=express', $o->body);
    $t->contains('/admin/appearance/theme#home-picker', $o->body);
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'home_source' => 'auto', 'hero_follow' => '1', 'home' => 'story'], '/admin/appearance/theme');
    $g->get('/');
    $t->contains('data-home-design="story"', $g->body, 'chosen home page for visitors');
    $t->contains('pb-bigmq', $g->body, 'story: big marquee');
    $o->post('/admin/appearance/theme', ['preset' => 'classic', 'reset' => '1', 'hero_follow' => '1', 'home_source' => 'auto'], '/admin/appearance/theme');
    $o->get('/?theme_preview=corporate');
    $t->contains('data-home-design="business"', $o->body, 'corporate theme → business home page');
    $o->get('/?theme_preview=ocean');
    $t->contains('data-home-design="express"', $o->body, 'ocean theme → express home page');
    $g->get('/');
    $t->contains('data-home-design="store"', $g->body, 'back to the classic home page');
});
$t->test('v3.1 blocks: eight new blocks published on a landing page', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->post('/admin/pages', ['kind' => 'landing', 'title' => 'Blocs v31', 'slug' => 'blocs-v31', 'starter' => 'blank'], '/admin/pages/new?kind=landing');
    $id = (int) preg_replace('#\D#', '', (string) $o->location());
    $t->assert($id > 0, 'page created');
    $o->get('/admin/pages/' . $id . '/edit');
    preg_match('#<script type="application/json" id="pb-config">(.*?)</script>#s', $o->body, $m);
    $cfg = json_decode($m[1] ?? '{}', true);
    foreach (['contact_cards', 'promo_products', 'masonry', 'shop_numbers', 'video_grid', 'gift_card_promo', 'button_group', 'table'] as $type) {
        $t->assert(isset($cfg['blocks']['types'][$type]), "block {$type} offered in the editor");
    }
    $L = fn (string $fr) => ['fr' => $fr, 'ar' => ''];
    $o->json('/admin/pages/' . $id . '/publish', ['layout' => ['sections' => [
        ['id' => 'v31cont01', 'type' => 'contact_cards', 'data' => ['look' => 'row']],
        ['id' => 'v31prom01', 'type' => 'promo_products', 'data' => ['source' => 'new', 'title' => $L('Nouveautés atelier'), 'side' => 'end']],
        ['id' => 'v31maso01', 'type' => 'masonry', 'data' => ['title' => $L('Mosaïque vide visible ?')]],
        ['id' => 'v31numb01', 'type' => 'shop_numbers', 'data' => []],
        ['id' => 'v31vgri01', 'type' => 'video_grid', 'data' => ['items' => [['video_url' => 'https://vimeo.com/76979871', 'poster' => '', 'title' => $L('Dans l’atelier')]]]],
        ['id' => 'v31gift01', 'type' => 'gift_card_promo', 'data' => []],
        ['id' => 'v31btns01', 'type' => 'button_group', 'data' => ['size' => 'l']],
        ['id' => 'v31tabl01', 'type' => 'table', 'data' => ['title' => $L('Formats'), 'head1' => $L('Format'), 'head2' => $L('Prix'), 'items' => [['c1' => $L('A4'), 'c2' => $L('150 DH'), 'c3' => $L('')], ['c1' => $L('A3'), 'c2' => $L('250 DH'), 'c3' => $L('')]]]],
    ]]], $o->token());
    $t->equals(true, $o->data()['ok'] ?? false, 'published');
    $g = new Browser($base);
    $g->get('/p/blocs-v31');
    $t->equals(200, $g->status);
    $t->contains('pb-contacts is-row', $g->body, 'contact cards');
    $t->assert(!str_contains($g->body, 'https://wa.me/'), 'no WhatsApp card without a WhatsApp number');
    $t->contains('mailto:', $g->body, 'e-mail card from the settings');
    $hasNew = (int) $q6('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL AND is_new = 1') > 0;
    $t->assert($hasNew ? str_contains($g->body, 'pb-promoprod is-end') : !str_contains($g->body, 'pb-promoprod'), 'promo + products follows the real products');
    $t->assert(!str_contains($g->body, 'Mosaïque vide visible'), 'masonry without images hidden');
    $products = (int) $q6('SELECT COUNT(*) FROM products WHERE is_active = 1 AND deleted_at IS NULL');
    $t->contains('<strong>' . $products . '</strong>', $g->body, 'real number of products');
    $t->contains('player.vimeo.com/video/76979871', $g->body, 'video grid');
    $t->contains('Dans l’atelier', $g->body);
    $t->contains('pb-giftcard', $g->body, 'gift card block');
    $t->contains('href="/gift-card"', $g->body);
    $t->contains('pb-btngroup size-l', $g->body);
    $t->contains('btn-lg', $g->body);
    $t->contains('<th scope="col">Format</th>', $g->body, 'table head');
    $t->contains('250 DH', $g->body);
    $g->get('/lang/ar');
    $g->get('/p/blocs-v31');
    $t->equals(200, $g->status, 'Arabic page');
    $t->contains('pb-contacts', $g->body);
    $o->post('/admin/pages/' . $id . '/unpublish', [], '/admin/pages');
});
$t->test('v3.1 widgets: language suggestion, page progress, WhatsApp greeting, category chips, help button', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pdo5->exec("UPDATE settings SET setting_value = '+212 6 61 00 00 00' WHERE setting_key = 'company_whatsapp'");
    $o->get('/admin/appearance/widgets');
    foreach (['Suggestion de langue', 'Barre de défilement', 'Message d’accueil WhatsApp', 'Catégories rapides (mobile)', 'Bouton d’aide'] as $label) {
        $t->contains($label, $o->body, $label);
    }
    $t->contains('name="wa_greeting"', $o->body);
    $on = array_fill_keys(['whatsapp', 'language_suggest', 'page_progress', 'whatsapp_greeting', 'category_chips', 'help_button'], '1')
        + ['whatsapp_side' => 'end', 'seasonal_effect' => 'snow', 'hours_days' => ['1'], 'wa_greeting' => 'Bienvenue à l’atelier !', 'wa_greeting_ar' => str_repeat('x', 121)];
    $o->post('/admin/appearance/widgets', $on, '/admin/appearance/widgets');
    $t->assert($o->status >= 300 && $o->status < 400, 'redirect after validation');
    $t->equals('', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_wa_greeting'"), 'too long text refused, nothing saved');
    $on['wa_greeting_ar'] = 'مرحباً';
    $o->post('/admin/appearance/widgets', $on, '/admin/appearance/widgets');
    $t->equals('Bienvenue à l’atelier !', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'widget_wa_greeting'"));
    $g = new Browser($base);
    $g->get('/');
    $t->contains('data-page-progress', $g->body, 'page progress');
    $t->contains('data-wa-greeting', $g->body, 'WhatsApp greeting');
    $t->contains('Bienvenue à l’atelier !', $g->body);
    $t->contains('data-help', $g->body, 'help button');
    $t->contains('href="/track"', $g->body, 'help: order tracking');
    $t->contains('href="/faq"', $g->body);
    $t->contains('data-lang-suggest="ar"', $g->body, 'language suggestion (Arabic offered on the French site)');
    $t->contains('href="/lang/ar"', $g->body);
    $withCats = (int) $q6('SELECT COUNT(*) FROM categories c WHERE c.is_active = 1 AND EXISTS (SELECT 1 FROM products p WHERE p.category_id = c.id AND p.is_active = 1 AND p.deleted_at IS NULL)') > 0;
    $t->assert($withCats ? str_contains($g->body, 'class="cat-chips"') : !str_contains($g->body, 'class="cat-chips"'), 'category chips from the real catalogue');
    $t->contains('has-catchips', $g->body);
    $g->get('/lang/fr');
    $g->get('/');
    $t->assert(!str_contains($g->body, 'data-lang-suggest'), 'no suggestion once the visitor chose a language');
    $g->get('/lang/ar');
    $g->get('/');
    $t->contains('مرحباً', $g->body, 'Arabic greeting');
    $g->get('/checkout');
    $t->assert(!str_contains($g->body, 'data-wa-greeting'), 'no greeting during checkout');
    $o->post('/admin/appearance/widgets', ['whatsapp' => '1', 'back_to_top' => '1', 'whatsapp_side' => 'end', 'seasonal_effect' => 'snow', 'hours_days' => ['1']], '/admin/appearance/widgets');
    $g->get('/');
    foreach (['data-page-progress', 'data-wa-greeting', 'data-help', 'data-lang-suggest', 'class="cat-chips"'] as $c) {
        $t->assert(!str_contains($g->body, $c), "{$c} switched off");
    }
    $pdo5->exec("UPDATE settings SET setting_value = '' WHERE setting_key = 'company_whatsapp'");
});

$t->test('v3.2 store settings: per page, default sort, SKU, minimum order, e-mail required, notes, thanks message', function (TestRunner $t) use ($o, $base, $q6): void {
    $o->get('/admin/settings/store');
    $t->equals(200, $o->status);
    foreach (['name="catalog_per_page"', 'name="catalog_default_sort"', 'name="min_order_amount"', 'name="checkout_require_email"', 'name="order_thanks_message_ar"', 'Boutique &amp; commande'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $base32 = ['catalog_per_page' => '24', 'catalog_default_sort' => 'featured', 'product_show_sku' => '1', 'checkout_notes_enabled' => '1', 'min_order_amount' => '', 'order_thanks_message' => '', 'order_thanks_message_ar' => '', 'risk_high_amount' => '1500.00', 'confirm_max_attempts' => '0', 'risk_block_mode' => 'cod', 'checkout_remember_details' => '1', 'stock_alerts_enabled' => '1', 'reorder_enabled' => '1'];
    $o->post('/admin/settings/store', ['catalog_per_page' => '5'] + $base32, '/admin/settings/store');
    $t->assert((string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'catalog_per_page'") !== '5', 'out of range refused');
    $o->post('/admin/settings/store', ['catalog_per_page' => '12', 'min_order_amount' => '99999.00', 'checkout_require_email' => '1', 'checkout_notes_enabled' => '0', 'order_thanks_message' => 'Merci v32, on prépare votre tableau avec soin.'] + $base32, '/admin/settings/store');
    $t->equals('12', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'catalog_per_page'"), 'saved');
    $g = new Browser($base);
    $g->get('/shop');
    $t->assert(substr_count($g->body, 'class="product-card') <= 12, 'at most 12 products per page');
    $g->get('/product/orbites');
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->get('/cart');
    $t->contains('Commande minimum', $g->body, 'minimum shown in the cart');
    $g->get('/checkout');
    $t->equals('/cart', $g->location(), 'checkout blocked under the minimum');
    $o->post('/admin/settings/store', ['catalog_per_page' => '12', 'min_order_amount' => '', 'checkout_require_email' => '1', 'checkout_notes_enabled' => '0', 'order_thanks_message' => 'Merci v32, on prépare votre tableau avec soin.'] + $base32, '/admin/settings/store');
    $g->get('/checkout');
    $t->equals(200, $g->status, 'checkout open without minimum');
    $t->assert(!str_contains($g->body, 'name="customer_notes"'), 'notes field hidden');
    $order = ['full_name' => 'Imane Alaoui', 'phone' => '0661 44 55 66', 'country' => 'MA', 'city' => 'Fès', 'address' => '12 Rue Talaa Kebira', 'payment_method' => 'cod', 'accept_terms' => '1'];
    $g->post('/checkout', $order, '/checkout');
    $t->assert(!str_starts_with($g->location(), '/order/confirmation/'), 'e-mail required');
    $g->post('/checkout', $order + ['email' => 'imane@client.test'], '/checkout');
    $t->assert(str_starts_with($g->location(), '/order/confirmation/'), 'order placed ' . $g->location());
    $g->get($g->location());
    $t->contains('Merci v32, on prépare votre tableau avec soin.', $g->body, 'thanks message');
    $o->post('/admin/settings/store', $base32, '/admin/settings/store');
    $t->equals('24', (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'catalog_per_page'"));
});
$t->test('v3.2 campaigns: UTM visit → order attributed → report, CSV, ad spend, ROAS, link builder', function (TestRunner $t) use ($o, $base, $q6): void {
    $before = (int) $q6("SELECT COALESCE(SUM(visits), 0) FROM campaign_visits WHERE campaign = 'test_v32'");
    $g = new Browser($base);
    $g->get('/?utm_source=Facebook&utm_medium=cpc&utm_campaign=test_v32&fbclid=zz');
    $g->get('/shop');
    $g->get('/?utm_source=facebook&utm_medium=cpc&utm_campaign=test_v32');
    $t->equals($before + 1, (int) $q6("SELECT COALESCE(SUM(visits), 0) FROM campaign_visits WHERE campaign = 'test_v32'"), 'one visit per session and campaign');
    $o->get('/?utm_source=facebook&utm_medium=cpc&utm_campaign=test_v32');
    $t->equals($before + 1, (int) $q6("SELECT COALESCE(SUM(visits), 0) FROM campaign_visits WHERE campaign = 'test_v32'"), 'team visits are not counted');
    $g->get('/product/orbites');
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->post('/checkout', ['full_name' => 'Yassine Idrissi', 'phone' => '0670 10 20 30', 'email' => 'yassine@client.test', 'country' => 'MA', 'city' => 'Marrakech', 'address' => '5 Derb Dabachi', 'payment_method' => 'cod', 'accept_terms' => '1'], '/checkout');
    $number = substr($g->location(), strlen('/order/confirmation/'));
    $t->assert($number !== '', 'order placed');
    $row = $q6("SELECT CONCAT_WS('|', utm_source, utm_medium, utm_campaign, landing_page) FROM orders WHERE order_number = '" . addslashes($number) . "'");
    $t->equals('facebook|cpc|test_v32|/', (string) $row, 'order keeps its campaign');
    $o->get('/admin/analytics');
    $t->equals(200, $o->status);
    foreach (['Campagnes &amp; pubs', 'Par canal', 'Réseaux sociaux payants', 'test_v32', 'data-analytics-kpis', 'Pages d’arrivée'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $o->get('/admin/analytics?tab=campaigns&export=csv');
    $t->contains('text/csv', $o->headers['content-type'] ?? '', 'CSV');
    $t->contains('test_v32', $o->body);
    // ad spend
    $o->get('/admin/analytics?tab=spend');
    $t->contains('name="spend_date"', $o->body);
    $o->post('/admin/analytics/spend', ['spend_date' => date('Y-m-d', strtotime('+3 days')), 'source' => 'facebook', 'amount' => '50.00'], '/admin/analytics?tab=spend');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM ad_spend WHERE spend_date > CURDATE()"), 'no future spend');
    $o->post('/admin/analytics/spend', ['spend_date' => date('Y-m-d'), 'source' => 'Facebook', 'campaign' => 'test_v32', 'amount' => '-5', 'notes' => ''], '/admin/analytics?tab=spend');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM ad_spend WHERE campaign = 'test_v32'"), 'negative amount refused');
    $o->post('/admin/analytics/spend', ['spend_date' => date('Y-m-d'), 'source' => 'Facebook', 'campaign' => 'test_v32', 'amount' => '40.00', 'notes' => 'Boost'], '/admin/analytics?tab=spend');
    $t->equals('/admin/analytics?tab=spend', $o->location());
    $id = (int) $q6("SELECT id FROM ad_spend WHERE campaign = 'test_v32' AND source = 'facebook'");
    $t->assert($id > 0, 'spend saved (source lower-cased)');
    $o->get('/admin/analytics');
    $t->contains('×', $o->body, 'ROAS shown once spend exists');
    $o->get('/admin/analytics?tab=spend');
    $t->contains('Boost', $o->body);
    $o->post('/admin/analytics/spend/' . $id . '/delete', [], '/admin/analytics?tab=spend');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM ad_spend WHERE id = ' . $id), 'deleted');
    // link builder
    $o->get('/admin/analytics?tab=links&url=' . rawurlencode($base . '/shop') . '&source=Instagram&medium=paid_social&campaign=Ete+2027');
    $t->contains('utm_source=instagram&amp;utm_medium=paid_social&amp;utm_campaign=ete_2027', $o->body, 'tagged link');
    $t->contains('Réseaux sociaux payants', $o->body, 'channel preview');
    $o->get('/admin/analytics?tab=links&url=javascript%3Aalert(1)&source=x');
    $t->contains('Adresse invalide', $o->body);
    // access
    $g2 = new Browser($base);
    $g2->get('/admin/analytics');
    $t->assert($g2->status >= 300 && $g2->status < 400 && !str_contains($g2->body, 'test_v32'), 'staff only');
});
$t->test('v3.2 search: live suggestions, search terms report (zero results), SEO focus keywords, Ctrl+K palette', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $g = new Browser($base);
    $g->get('/search/suggest?q=orbi');
    $t->equals(200, $g->status);
    $t->contains('application/json', $g->headers['content-type'] ?? '');
    $d = json_decode($g->body, true);
    $t->assert(is_array($d) && in_array('Orbites', array_column($d['products'], 'title'), true), 'product suggested');
    $t->assert(str_contains((string) $d['products'][0]['url'], '/product/') && str_contains((string) $d['products'][0]['price'], 'DH'), 'url and price');
    $t->contains('/shop?q=orbi', (string) $d['all_url']);
    $g->get('/search/suggest?q=a');
    $t->equals([], json_decode($g->body, true)['products'], 'too short');
    $g->get('/');
    $t->contains('data-suggest="/search/suggest"', $g->body, 'header search wired');
    // site search terms
    $pdo5->exec("DELETE FROM search_terms WHERE term IN ('licorne violette', 'vallee')");
    $g->get('/shop?q=Licorne+violette');
    $g->get('/shop?q=licorne+violette');
    $g->get('/shop?q=licorne+violette&page=2');
    $t->equals('2|0', (string) $q6("SELECT CONCAT(searches, '|', last_results) FROM search_terms WHERE term = 'licorne violette'"), 'counted twice, page 2 ignored, zero results');
    $o->get('/shop?q=vallee');
    $t->equals(false, $q6("SELECT term FROM search_terms WHERE term = 'vallee'"), 'team searches not counted');
    $o->get('/admin/analytics?tab=search');
    $t->contains('licorne violette', $o->body);
    $t->contains('Recherches sans résultat', $o->body);
    $o->post('/admin/analytics/search/clear', [], '/admin/analytics?tab=search');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM search_terms'), 'history cleared');
    // keywords
    $pid = (int) $q6("SELECT id FROM products WHERE slug = 'orbites'");
    $o->get('/admin/analytics?tab=keywords');
    $t->contains('name="kw[' . $pid . ']"', $o->body);
    $o->post('/admin/analytics/keywords', ['lang' => 'fr', 'kw' => [$pid => 'Orbites']], '/admin/analytics?tab=keywords');
    $t->equals('Orbites', (string) $q6("SELECT keyword FROM seo_keywords WHERE product_id = {$pid} AND locale = 'fr'"));
    $o->get('/admin/analytics?tab=keywords');
    $t->contains('value="Orbites"', $o->body);
    $t->contains('/100</span>', $o->body, 'score shown');
    $o->post('/admin/analytics/keywords', ['lang' => 'ar', 'kw' => [$pid => 'مدارات']], '/admin/analytics?tab=keywords');
    $t->equals('/admin/analytics?tab=keywords&lang=ar', $o->location());
    $o->get('/admin/analytics?tab=keywords&lang=ar');
    $t->contains('value="مدارات"', $o->body);
    $pdo5->exec("DELETE FROM seo_keywords WHERE product_id = {$pid}");
    // palette
    $o->get('/admin');
    $t->contains('data-palette-open', $o->body, 'palette button');
    $t->contains('data-url="/admin/palette"', $o->body);
    $num = (string) $q6('SELECT order_number FROM orders ORDER BY id DESC LIMIT 1');
    $o->get('/admin/palette?q=' . rawurlencode($num));
    $p = json_decode($o->body, true);
    $t->assert(is_array($p) && str_starts_with((string) ($p['orders'][0]['label'] ?? ''), $num), 'order found by number');
    $t->contains('/admin/orders/', (string) ($p['orders'][0]['url'] ?? ''));
    $o->get('/admin/palette?q=Orbi');
    $t->assert(in_array('Orbites', array_column(json_decode($o->body, true)['products'], 'label'), true), 'product found');
    $o->get('/admin/palette?q=imane');
    $t->assert(count(json_decode($o->body, true)['customers']) + count(json_decode($o->body, true)['orders']) > 0, 'customer / order by name');
    $g->get('/admin/palette?q=' . rawurlencode($num));
    $t->assert(!str_contains($g->body, $num), 'palette is staff only');
});

$t->test('v3.3 confirmation desk: queue with risk, calls (no answer → confirmed), blocked number refused for cash on delivery, performance, staff only', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pdo5->exec("DELETE FROM blocked_phones");
    $o->get('/lang/fr');
    $order = function (string $phone, string $method) use ($base): array {
        $g = new Browser($base);
        $g->get('/product/orbites');
        preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
        preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
        $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
        $g->post('/checkout', ['full_name' => 'Karima Benali', 'phone' => $phone, 'email' => 'karima@client.test', 'country' => 'MA', 'city' => 'Agadir', 'address' => '4 Avenue Hassan II', 'payment_method' => $method, 'accept_terms' => '1'], '/checkout');
        return [$g, str_starts_with($g->location(), '/order/confirmation/') ? substr($g->location(), strlen('/order/confirmation/')) : ''];
    };
    [, $num] = $order('0655 33 44 55', 'cod');
    $t->assert($num !== '', 'order placed');
    $id = (int) $q6("SELECT id FROM orders WHERE order_number = '" . addslashes($num) . "'");
    $o->get('/admin/confirmation');
    $t->equals(200, $o->status);
    foreach ([$num, 'Confirmer sur WhatsApp', 'wa.me/212655334455', 'Risque faible', 'name="outcome" value="confirmed"', 'href="tel:0655334455"'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $o->post('/admin/confirmation/' . $id . '/call', ['outcome' => 'no_answer', 'note' => 'répondeur', 'back' => '/admin/confirmation?filter=all'], '/admin/confirmation');
    $t->equals('/admin/confirmation?filter=all', $o->location());
    $t->equals('awaiting_confirmation', (string) $q6("SELECT status FROM orders WHERE id = {$id}"));
    $o->post('/admin/confirmation/' . $id . '/call', ['outcome' => 'callback', 'callback_at' => date('Y-m-d\TH:i', time() - 3600), 'back' => '/admin/confirmation'], '/admin/confirmation');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM order_calls WHERE order_id = {$id}"), 'call-back in the past refused');
    $o->post('/admin/confirmation/' . $id . '/call', ['outcome' => 'confirmed', 'back' => 'https://evil.test/'], '/admin/confirmation');
    $t->equals('/admin/confirmation', $o->location(), 'no redirect outside the admin');
    $t->equals('confirmed', (string) $q6("SELECT status FROM orders WHERE id = {$id}"));
    $o->get('/admin/orders/' . $id);
    $t->contains('data-order-risk', $o->body, 'risk card on the order');
    $t->contains('répondeur', $o->body, 'call history');
    // block a number
    $o->post('/admin/confirmation-block', ['phone' => 'abc', 'reason' => ''], '/admin/confirmation?tab=blocked');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM blocked_phones'), 'invalid number refused');
    $o->post('/admin/confirmation-block', ['phone' => '06 99 88 77 66', 'reason' => 'Colis refusé 2 fois'], '/admin/confirmation?tab=blocked');
    $t->equals('212699887766', (string) $q6('SELECT phone FROM blocked_phones'));
    $o->get('/admin/confirmation?tab=blocked');
    $t->contains('Colis refusé 2 fois', $o->body);
    [$g, $num2] = $order('+212 699-887766', 'cod');
    $t->equals('', $num2, 'cash on delivery refused for a blocked number');
    $g->get('/checkout');
    $t->contains('n’est pas disponible pour ce numéro', $g->body, 'clear message');
    [, $num3] = $order('0699887766', 'bank_transfer');
    $t->assert($num3 !== '', 'bank transfer still possible');
    $o->get('/admin/confirmation');
    $t->contains('Numéro bloqué', $o->body, 'blocked signal on the new order');
    $o->post('/admin/confirmation-unblock', ['phone' => '212699887766'], '/admin/confirmation?tab=blocked');
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM blocked_phones'), 'unblocked');
    $id3 = (int) $q6("SELECT id FROM orders WHERE order_number = '" . addslashes($num3) . "'");
    $o->post('/admin/confirmation/' . $id3 . '/call', ['outcome' => 'refused', 'block' => '1', 'back' => '/admin/confirmation'], '/admin/confirmation');
    $t->equals('cancelled', (string) $q6("SELECT status FROM orders WHERE id = {$id3}"));
    $t->equals('212699887766', (string) $q6('SELECT phone FROM blocked_phones'), 'blocked from the call');
    $pdo5->exec("DELETE FROM blocked_phones");
    $o->get('/admin/confirmation?tab=performance');
    $t->equals(200, $o->status);
    foreach (['Taux de confirmation', 'Taux de livraison', 'Agadir'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $g2 = new Browser($base);
    $g2->get('/admin/confirmation');
    $t->assert($g2->status >= 300 && $g2->status < 400, 'staff only');
    $g2->post('/admin/confirmation-block', ['phone' => '0611111111']);
    $t->equals(0, (int) $q6('SELECT COUNT(*) FROM blocked_phones'), 'guests cannot block');
});
$t->test('v3.3 customer experience: back-in-stock request, reorder, remember details at checkout, new settings', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $pid = (int) $q6("SELECT id FROM products WHERE slug = 'orbites'");
    $pdo5->exec("UPDATE products SET track_stock = 1, stock_quantity = 0 WHERE id = {$pid}");
    $g = new Browser($base);
    $g->get('/product/orbites');
    $t->contains('data-stock-alert', $g->body, 'notify-me form on an out-of-stock product');
    $g->post('/stock-alert', ['product_id' => (string) $pid, 'email' => 'nadia@client.test'], '/product/orbites');
    $t->equals('nadia@client.test', (string) $q6("SELECT email FROM stock_alerts WHERE product_id = {$pid}"));
    $g->post('/stock-alert', ['product_id' => (string) $pid, 'email' => 'nope'], '/product/orbites');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM stock_alerts WHERE product_id = {$pid}"), 'invalid e-mail refused');
    $pdo5->exec("UPDATE products SET track_stock = 0 WHERE id = {$pid}");
    $g->get('/product/orbites');
    $t->assert(!str_contains($g->body, 'data-stock-alert'), 'no form when available');
    $pdo5->exec("DELETE FROM stock_alerts");
    // reorder
    $c = new Browser($base);
    $c->post('/account/login', ['email' => 'rachid@client.test', 'password' => 'Client2026'], '/account/login');
    $number = (string) $q6("SELECT o.order_number FROM orders o JOIN customers c ON c.id = o.customer_id WHERE c.email = 'rachid@client.test' AND o.status NOT IN ('new', 'awaiting_confirmation') ORDER BY o.id DESC LIMIT 1");
    $t->assert($number !== '', 'customer has a past order');
    $c->get('/account/orders/' . $number);
    $t->contains('data-reorder', $c->body, 'reorder button');
    $c->post('/account/orders/' . $number . '/reorder', [], '/account/orders/' . $number);
    $t->equals('/cart', $c->location(), 'back to the cart');
    $c->get('/cart');
    $t->contains('Orbites', $c->body, 'item back in the cart');
    $t->contains('ajouté', $c->body, 'message');
    $g3 = new Browser($base);
    $g3->post('/account/orders/' . $number . '/reorder', [], '/');
    $t->assert($g3->status >= 300 && str_contains((string) $g3->location(), '/account/login'), 'reorder needs the account');
    // remember details (guests only, opt-in)
    $g->get('/product/orbites');
    preg_match('/name="product_id" value="(\d+)"/', $g->body, $p);
    preg_match('/name="variant_id" value="(\d+)"/', $g->body, $v);
    $g->post('/cart/add', ['product_id' => $p[1], 'variant_id' => $v[1], 'quantity' => '1']);
    $g->get('/checkout');
    $t->contains('data-remember-box', $g->body, 'remember box for guests');
    $c->get('/checkout');
    $t->assert(!str_contains($c->body, 'data-remember-box'), 'not for logged-in customers (saved addresses)');
    // settings
    $o->get('/admin/settings/store');
    foreach (['name="risk_high_amount"', 'name="confirm_max_attempts"', 'name="risk_block_mode"', 'name="stock_alerts_enabled"', 'name="reorder_enabled"', 'name="checkout_remember_details"'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $o->get('/admin');
    $t->contains('href="/admin/confirmation"', $o->body, 'menu entry');
});

$t->test('v3.4 linen & LED pack: admin library, one-click install, product page with pictures, clip and live preview', function (TestRunner $t) use ($o, $base, $q6, $pdo5): void {
    $o->get('/lang/fr');
    $o->get('/admin/products/templates');
    $t->equals(200, $o->status);
    foreach (['data-template-group="bath"', 'data-template-group="led"', 'Peignoir éponge à capuche brodé', 'Veilleuse LED photo gravée', 'Linge brodé &amp; lampes LED (12)', 'data-template-media', 'value="bath_led"'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $o->post('/admin/products/templates/install', ['scope' => 'bath_led'], '/admin/products/templates');
    $t->assert(str_contains((string) $o->location(), '/admin/products'), 'back to the products');
    $skus = "'ROBE-COUPLE','ROBE-HOODED','ROBE-KIDS','ROBE-SATIN','TOWEL-SET','BOX-SPA','LED-NIGHT-PHOTO','LED-MOON','LED-HEART-HER','LED-NAME','LED-LIGHTBOX','LED-CRYSTAL'";
    $t->equals(12, (int) $q6("SELECT COUNT(DISTINCT sku) FROM products WHERE sku IN ({$skus}) AND deleted_at IS NULL"), 'the 12 products exist');
    $t->equals(0, (int) $q6("SELECT COUNT(*) FROM products WHERE sku IN ({$skus}) AND is_active = 1"), 'all hidden until checked');
    $o->post('/admin/products/templates/install', ['scope' => 'bath_led'], '/admin/products/templates');
    $t->equals(12, (int) $q6("SELECT COUNT(*) FROM products WHERE sku IN ({$skus}) AND deleted_at IS NULL"), 'second click: nothing duplicated');
    $pid = (int) $q6("SELECT id FROM products WHERE sku = 'ROBE-HOODED' AND deleted_at IS NULL");
    $t->equals(3, (int) $q6("SELECT COUNT(*) FROM product_images WHERE product_id = {$pid}"), 'three pictures');
    $t->equals(1, (int) $q6("SELECT COUNT(*) FROM product_videos WHERE product_id = {$pid}"), 'one clip');
    $pdo5->exec("UPDATE products SET is_active = 1 WHERE id = {$pid}");
    $slug = (string) $q6("SELECT slug FROM products WHERE id = {$pid}");
    $shop = new Browser($base);
    $shop->get('/lang/fr');
    $shop->get('/shop/category/embroidered-bath');
    $t->contains('Peignoir éponge à capuche brodé', $shop->body, 'listed in its category');
    $t->contains('products/templates/', $shop->body, 'card shows the drawn picture');
    $g = new Browser($base);
    $g->get('/lang/fr');
    $g->get('/product/' . $slug);
    $t->equals(200, $g->status);
    foreach (['Peignoir éponge à capuche brodé', 'data-mockup="robe"', 'products/templates/', '<video', '.mp4', 'Couleur du fil', 'Prénom brodé', 'Capuche doublée', '399'] as $s) {
        $t->contains($s, $g->body, 'product page: ' . $s);
    }
    preg_match('#/uploads/(products/videos/[0-9/]+[0-9a-f]+\.mp4)#', $g->body, $m);
    $t->assert(isset($m[1]), 'clip URL on the page');
    $clip = new Browser($base);
    $clip->get('/uploads/' . ($m[1] ?? 'x'));
    $t->equals(200, $clip->status, 'clip served');
    $t->equals('ftyp', substr($clip->body, 4, 4), 'MP4 file');
    preg_match('#/uploads/(products/templates/[0-9/]+[a-z0-9-]+\.jpg)#', $g->body, $im);
    $img = new Browser($base);
    $img->get('/uploads/' . ($im[1] ?? 'x'));
    $t->equals(200, $img->status, 'picture served');
    $g->get('/lang/ar');
    $g->get('/product/' . $slug);
    $t->contains('برنس إسفنجي بقلنسوة مطرز', $g->body, 'Arabic title');
    $t->contains('لون الخيط', $g->body, 'Arabic field label');
    $pdo5->exec("UPDATE products SET is_active = 0 WHERE id = {$pid}");
});

$t->test('v3.5 occasions drop-down menu, "see everything" pages and marketplace product page', function (TestRunner $t) use ($base, $q6, $pdo5): void {
    $skus = "'ROBE-COUPLE','ROBE-HOODED','ROBE-KIDS','LED-NIGHT-PHOTO','LED-MOON','LED-NAME'";
    $pdo5->exec("UPDATE products SET is_active = 1 WHERE sku IN ({$skus}) AND deleted_at IS NULL");
    $g = new Browser($base);
    $g->get('/lang/fr');
    $g->get('/');
    $t->equals(200, $g->status);
    foreach (['data-menu-drop="occasion"', 'data-menu-drop="recipient"', 'Cadeau pour qui ?', 'Voir toute la sélection', 'Cadeaux de Noël', 'Cadeaux de naissance', 'Relation à distance', 'href="' . '/occasions"'] as $s) {
        $t->contains($s, $g->body, $s);
    }
    $g->get('/occasions');
    $t->equals(200, $g->status, 'all occasions page');
    $t->contains('data-tag-index="occasion"', $g->body);
    $t->contains('/occasion/noel', $g->body, 'Noël card');
    $t->contains('/uploads/products/', $g->body, 'cards show a product picture');
    $g->get('/gifts-for');
    $t->equals(200, $g->status, 'all recipients page');
    $t->contains('Cadeau pour bébé', $g->body);
    $g->get('/occasion/noel');
    $t->equals(200, $g->status);
    $t->contains('Cadeaux de Noël', $g->body, 'occasion page title');
    $pid = (int) $q6("SELECT id FROM products WHERE sku = 'ROBE-HOODED' AND deleted_at IS NULL");
    $slug = (string) $q6("SELECT slug FROM products WHERE id = {$pid}");
    $pdo5->exec("UPDATE products SET page_layout = 'marketplace' WHERE id = {$pid}");
    $g->get('/product/' . $slug);
    $t->equals(200, $g->status);
    foreach (['pdp-layout-marketplace', 'mp-shop-line', 'Détails de l’article', 'Découvrez la boutique', 'data-buy', 'id="reviews"'] as $s) {
        $t->contains($s, $g->body, $s);
    }
    $g->get('/lang/ar');
    $g->get('/product/' . $slug);
    $t->contains('تعرّف على المتجر', $g->body, 'Arabic shop panel');
    $g->get('/occasions');
    $t->contains('هدايا رأس السنة', $g->body, 'Arabic labels');
    $pdo5->exec("UPDATE products SET page_layout = NULL WHERE id = {$pid}");
    $pdo5->exec("UPDATE products SET is_active = 0 WHERE sku IN ({$skus}) AND deleted_at IS NULL");
});

$t->test('v3.6 "Émeraude" theme: boutique header, slide hero, home blocks, 3-column product page, footer', function (TestRunner $t) use ($o, $q6, $pdo5): void {
    $skus = "'ROBE-COUPLE','ROBE-HOODED','ROBE-KIDS','LED-NIGHT-PHOTO','LED-MOON','LED-NAME'";
    $pdo5->exec("UPDATE products SET is_active = 1 WHERE sku IN ({$skus}) AND deleted_at IS NULL");
    $o->get('/lang/fr');
    $o->get('/?theme_preview=emeraude');
    $t->equals(200, $o->status);
    foreach (['theme-emeraude', 'hdr-boutique', 'home-boutique', 'ftr-boutique', 'topbar-trust', 'data-menu-drop="all"', 'Toutes les catégories', 'hs-slides', 'data-pb-slides',
        'Nos catégories', 'Découvrez notre sélection', 'Nos idées cadeaux', 'card-boutique', 'pc-cta-ico', 'ttl-lines', 'qui vient du cœur', 'Pourquoi choisir <em>', 'occ-band', 'Autres occasions', 'Restez informé', 'ftr-guarantees'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $t->assert(!str_contains($o->body, 'clients satisfaits'), 'no invented customer figure');
    $t->equals(1, substr_count($o->body, 'data-newsletter'), 'one newsletter form on the home page');
    $o->get('/shop?theme_preview=emeraude');
    $t->contains('Restez connectés', $o->body, 'footer newsletter on other pages');
    $pid = (int) $q6("SELECT id FROM products WHERE sku = 'ROBE-HOODED' AND deleted_at IS NULL");
    $slug = (string) $q6("SELECT slug FROM products WHERE id = {$pid}");
    $pdo5->exec("UPDATE products SET page_layout = NULL WHERE id = {$pid}");
    $o->get('/product/' . $slug . '?theme_preview=emeraude');
    $t->equals(200, $o->status);
    foreach (['pdp-layout-studio', 'studio-row', 'studio-card', 'Personnalisez votre cadeau', 'pill-tabs', 'data-buy', 'id="reviews"'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    if ((string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'company_phone'") !== '') {
        $t->contains('Besoin d’aide ?', $o->body, 'help card');
    }
    $o->get('/lang/ar');
    $o->get('/?theme_preview=emeraude');
    $t->contains('كل الفئات', $o->body, 'Arabic all categories');
    $o->get('/product/' . $slug . '?theme_preview=emeraude');
    $t->contains('خصص هديتك', $o->body, 'Arabic card title');
    $o->get('/lang/fr');
    $pdo5->exec("UPDATE products SET is_active = 0 WHERE sku IN ({$skus}) AND deleted_at IS NULL");
});

$t->section('v3.8 cart, checkout and administration in the boutique style');
$t->test('v3.8 cart page (summary, trust card, gift wrap), checkout steps and city shortcuts, Studio admin look', function (TestRunner $t) use ($base, $adminPass, $q6, $pdo5): void {
    $b = new Browser($base);
    $b->get('/cart');
    $t->contains('cart-empty', $b->body, 'empty cart card');
    $p = $v = [];
    foreach ($pdo5->query("SELECT slug FROM products WHERE is_active = 1 AND deleted_at IS NULL AND is_customizable = 0 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        $b->get('/product/' . $slug);
        if (preg_match('/name="product_id" value="(\d+)"/', $b->body, $p) && preg_match('/name="variant_id" value="(\d+)"/', $b->body, $v) && !str_contains($b->body, 'data-perso-field')) {
            break;
        }
        $p = $v = [];
    }
    $t->assert($p !== [], 'a product that goes straight to the cart');
    $b->post('/cart/add', ['product_id' => $p[1] ?? '0', 'variant_id' => $v[1] ?? '0', 'quantity' => '1']);
    $t->equals('/cart', $b->location(), 'added');
    $wrapWas = (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'gift_wrap_enabled'");
    $pdo5->exec("INSERT INTO settings (setting_key, setting_value, setting_group) VALUES ('gift_wrap_enabled', '1', 'gift') ON DUPLICATE KEY UPDATE setting_value = '1'");
    $b->get('/cart');
    $t->equals(200, $b->status);
    foreach (['Récapitulatif de la commande', '1 article dans votre panier', 'Achetez en toute confiance', 'Estimation de livraison', 'data-autosubmit-change', 'Supprimer', 'data-shipping-estimator'] as $s) {
        $t->contains($s, $b->body, $s);
    }
    // gift wrap ticked in the cart: saved on the cart, added to the totals, gift box opened at checkout
    $b->post('/cart/gift-wrap', ['on' => '1'], '/cart');
    $b->get('/cart');
    $t->contains('Emballage cadeau</dt>', $b->body, 'gift wrap line in the totals');
    $b->get('/checkout');
    $t->equals(200, $b->status);
    foreach (['co-steps', 'id="co-contact"', 'id="co-address"', 'id="co-payment"', 'Informations de contact', 'Adresse de livraison', 'data-city-chip=', 'Villes principales', 'Récapitulatif de la commande', 'co-info'] as $s) {
        $t->contains($s, $b->body, $s);
    }
    $t->assert((bool) preg_match('/id="is_gift"[^>]*checked/', $b->body), 'gift switch on when the cart has gift wrap');
    $t->equals(1, substr_count($b->body, 'name="full_name"'), 'one name field');
    $b->post('/cart/gift-wrap', ['on' => '0'], '/cart');
    $pdo5->exec("UPDATE settings SET setting_value = " . $pdo5->quote($wrapWas) . " WHERE setting_key = 'gift_wrap_enabled'");
    $b->get('/lang/ar');
    $b->get('/checkout');
    $t->contains('عنوان التوصيل', $b->body, 'Arabic checkout');
    $b->get('/lang/fr');
    // administration look: Studio by default, Classique on request
    $a = new Browser($base);
    $a->post('/admin/login', ['email' => 'owner@berradi.test', 'password' => $adminPass], '/admin/login');
    $a->get('/admin');
    foreach (['admin-studio', 'dash-hello', 'Voici un aperçu de votre boutique', 'kpi-ico', 'dash-quick', 'admin-shop-btn'] as $s) {
        $t->contains($s, $a->body, $s);
    }
    $a->get('/admin/appearance/theme');
    $t->contains('name="admin_style"', $a->body, 'admin look choice');
    preg_match('/name="preset" value="([a-z_]+)"[^>]*checked/', $a->body, $pr);
    $preset = $pr[1] ?? (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'theme_preset'");
    $a->post('/admin/appearance/theme', ['preset' => $preset, 'admin_style' => 'classic', 'home_source' => (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'home_source'"), 'hero_follow' => (string) $q6("SELECT setting_value FROM settings WHERE setting_key = 'hero_style'") === 'theme' ? '1' : ''], '/admin/appearance/theme');
    $a->get('/admin');
    $t->contains('admin-classic', $a->body, 'classic look saved');
    $t->assert(!str_contains($a->body, 'admin-studio'), 'studio off');
    $pdo5->exec("UPDATE settings SET setting_value = 'studio' WHERE setting_key = 'admin_style'");
});

$t->test('v3.9 boutique home: top bar, menu drop-downs, hero, Instagram strip, newsletter card, footer', function (TestRunner $t) use ($o): void {
    $h = $o; // theme preview is for the signed-in owner
    $h->get('/lang/fr');
    $h->get('/?theme_preview=emeraude');
    $t->equals(200, $h->status);
    foreach (['Paiement à la livraison', 'Personnalisation sur mesure', 'tb-lang', 'DH (MAD)', 'cat-sep', 'data-menu-drop="wall"', 'bi bi-gift" aria-hidden="true"></i> ',
        'pb-cta-points', 'Ajoutez vos photos', 'Inspirez-vous sur Instagram', 'pb-photowall cols-7', 'pb-nl-ico', 'Nos garanties', 'footer-paylogos', 'Conçu &amp; imprimé au Maroc'] as $s) {
        $t->contains($s, $h->body, $s);
    }
    $t->assert(!str_contains($h->body, 'data-menu-drop="recipient"'), 'no "Cadeau pour qui ?" in this menu');
    $t->equals(1, substr_count($h->body, 'pb-t-trust_badges'), 'one trust strip');
    $t->assert(!preg_match('#class="header-action d-none d-md-flex" href="[^"]*/track#', $h->body), 'no tracking icon in the header');
    $t->assert(!str_contains($h->body, 'clients satisfaits'), 'no invented customer figure');
    $h->get('/lang/ar');
    $h->get('/?theme_preview=emeraude');
    $t->contains('ضماناتنا', $h->body, 'Arabic footer');
    $h->get('/lang/fr');
});

$t->test('v4.0 "Signature Business" theme: business header, quote button, business hero, home sections', function (TestRunner $t) use ($o): void {
    $o->get('/lang/fr');
    $o->get('/?theme_preview=signature');
    $t->equals(200, $o->status);
    foreach (['theme-signature', 'hdr-business', 'hdr-boutique', 'home-signature', 'header-quote', 'Demander un devis', 'Facture entreprise', 'hs-biz', 'hb-logo', 'Votre logo ici',
        'moment de votre entreprise', 'Votre commande en 4 étapes', 'Questions fréquentes des entreprises', 'href="/business/quote"', 'Entreprises'] as $s) {
        $t->contains($s, $o->body, $s);
    }
    $t->assert(!str_contains($o->body, 'clients satisfaits'), 'no invented figure');
    $o->get('/lang/ar');
    $o->get('/?theme_preview=signature');
    $t->contains('اطلب عرض سعر', $o->body, 'Arabic quote button');
    $o->get('/lang/fr');
    $o->get('/shop?theme_preview=signature');
    $t->equals(200, $o->status);
    $t->contains('header-quote', $o->body, 'quote button on every page');
});

exit($t->finish());
