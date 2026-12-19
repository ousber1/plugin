<?php
declare(strict_types=1);

namespace App;

/**
 * SEO analysis: content list, in-process page rendering, the per-page analyzer (focus keyword,
 * Rank Math-style checks and score) and the site-wide audit.
 */
final class SeoTools
{
    /** Built-in public pages: path => label. */
    public const BUILTIN = ['/' => 'Home', '/pricing' => 'Pricing', '/features' => 'Features', '/devices' => 'Devices', '/faq' => 'FAQ', '/blog' => 'Blog', '/about' => 'About', '/contact' => 'Contact', '/terms' => 'Terms', '/privacy' => 'Privacy policy', '/refund-policy' => 'Refund policy'];

    /**
     * Every public page with its SEO data.
     * @return list<array{type:string, ref:string, path:string, label:string, title:string, description:string, focus_kw:string, noindex:bool, image:string, score:?int}>
     */
    public static function content(): array
    {
        $ov  = Seo::routeOverrides();
        $out = [];
        $home = DB::one('SELECT * FROM pages WHERE is_home = 1 LIMIT 1');
        foreach (self::BUILTIN as $path => $label) {
            $o = $ov[$path] ?? [];
            if ($path === '/' && $home) {
                $out[] = ['type' => 'page', 'ref' => (string) $home['id'], 'path' => '/', 'label' => 'Home page', 'title' => (string) ($home['seo_title'] ?: setting('seo_title')), 'description' => (string) ($home['seo_description'] ?: setting('seo_description')), 'focus_kw' => (string) $home['focus_kw'], 'noindex' => (bool) $home['noindex'], 'image' => (string) $home['og_image'], 'score' => $home['seo_score'] === null ? null : (int) $home['seo_score']];
                continue;
            }
            $out[] = ['type' => 'route', 'ref' => $path, 'path' => $path, 'label' => $label, 'title' => (string) ($o['title'] ?? ''), 'description' => (string) ($o['description'] ?? ''), 'focus_kw' => (string) ($o['focus_kw'] ?? ''), 'noindex' => !empty($o['noindex']), 'image' => (string) ($o['image'] ?? ''), 'score' => isset($o['score']) ? (int) $o['score'] : null];
        }
        foreach (DB::all("SELECT * FROM pages WHERE is_home = 0 AND status = 'published' ORDER BY title") as $p) {
            $out[] = ['type' => 'page', 'ref' => (string) $p['id'], 'path' => '/' . $p['slug'], 'label' => (string) $p['title'], 'title' => (string) $p['seo_title'], 'description' => (string) $p['seo_description'], 'focus_kw' => (string) $p['focus_kw'], 'noindex' => (bool) $p['noindex'], 'image' => (string) $p['og_image'], 'score' => $p['seo_score'] === null ? null : (int) $p['seo_score']];
        }
        foreach (DB::all('SELECT * FROM posts WHERE published = 1 ORDER BY published_at DESC') as $p) {
            $out[] = ['type' => 'post', 'ref' => (string) $p['id'], 'path' => '/blog/' . $p['slug'], 'label' => (string) $p['title'], 'title' => (string) $p['meta_title'], 'description' => (string) ($p['meta_description'] ?: $p['excerpt']), 'focus_kw' => (string) $p['focus_kw'], 'noindex' => (bool) $p['noindex'], 'image' => (string) $p['og_image'], 'score' => $p['seo_score'] === null ? null : (int) $p['seo_score']];
        }
        return $out;
    }

    public static function find(string $type, string $ref): ?array
    {
        foreach (self::content() as $c) {
            if ($c['type'] === $type && $c['ref'] === $ref) {
                return $c;
            }
        }
        return null;
    }

    /** Save SEO fields for one item. */
    public static function saveMeta(string $type, string $ref, array $f, ?int $score = null): void
    {
        $title = mb_substr(trim((string) ($f['title'] ?? '')), 0, 190);
        $desc  = mb_substr(trim((string) ($f['description'] ?? '')), 0, 300);
        $kw    = mb_substr(trim((string) ($f['focus_kw'] ?? '')), 0, 120);
        $img   = mb_substr(trim((string) ($f['image'] ?? '')), 0, 255);
        $img   = $img === '' || preg_match('#^(https://|uploads/|assets/)[^\s"<>]*$#', $img) ? $img : '';
        $noidx = !empty($f['noindex']) ? 1 : 0;
        if ($type === 'page') {
            DB::update('pages', ['seo_title' => $title, 'seo_description' => $desc, 'focus_kw' => $kw, 'og_image' => $img, 'noindex' => $noidx, 'seo_score' => $score], 'id = ?', [(int) $ref]);
        } elseif ($type === 'post') {
            DB::update('posts', ['meta_title' => $title, 'meta_description' => $desc, 'focus_kw' => $kw, 'og_image' => $img, 'noindex' => $noidx, 'seo_score' => $score], 'id = ?', [(int) $ref]);
        } elseif (isset(self::BUILTIN[$ref])) {
            $all       = Seo::routeOverrides();
            $all[$ref] = array_filter(['title' => $title, 'description' => $desc, 'focus_kw' => $kw, 'image' => $img, 'noindex' => $noidx, 'score' => $score], static fn($v) => $v !== '' && $v !== null && $v !== 0);
            Settings::set(['route_seo' => json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }

    /**
     * Render a public page inside the current request (no HTTP round trip, works on any host).
     * @return array{code:int, html:string}
     */
    public static function capture(string $path): array
    {
        $saved = [$_SERVER, $_GET, $_POST, $_SESSION['flash'] ?? null, http_response_code()];
        $ctype = '';
        foreach (headers_list() as $hd) {
            if (stripos($hd, 'Content-Type:') === 0) {
                $ctype = $hd;
            }
        }
        $_SERVER['REQUEST_URI']    = base_path() . $path;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET  = [];
        $_POST = [];
        unset($_SESSION['flash']);
        Seo::reset();
        Analytics::$pv = null;
        http_response_code(200);
        $level = ob_get_level();
        ob_start();
        try {
            Router::dispatch(require APP_ROOT . '/app/routes.php', true);
        } catch (\Throwable $e) {
            echo '';
            Log::error('SEO capture ' . $path . ': ' . $e->getMessage());
            http_response_code(500);
        }
        $html = '';
        while (ob_get_level() > $level) {
            $html = ob_get_clean() . $html;
        }
        $code = (int) http_response_code();
        [$_SERVER, $_GET, $_POST, $flash, $prev] = $saved;
        if ($flash !== null) {
            $_SESSION['flash'] = $flash;
        }
        http_response_code((int) $prev ?: 200);
        header_remove('X-Page-Cache');
        header($ctype !== '' ? $ctype : 'Content-Type: text/html; charset=UTF-8');
        Seo::reset();
        return ['code' => $code, 'html' => (string) $html];
    }

    /** Parse the parts of a page the checks need. */
    public static function parse(string $html): array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xp  = new \DOMXPath($doc);
        $txt = static fn(?\DOMNode $n) => $n ? trim((string) preg_replace('/\s+/u', ' ', $n->textContent)) : '';
        $meta = static function (string $q) use ($xp): string {
            $n = $xp->query($q)->item(0);
            return $n instanceof \DOMElement ? trim($n->getAttribute('content') ?: $n->getAttribute('href')) : '';
        };
        $main = $xp->query('//main')->item(0) ?? $xp->query('//body')->item(0);
        // Body text without header/footer/scripts.
        $clone = $main ? $main->cloneNode(true) : null;
        if ($clone) {
            foreach (['script', 'style', 'noscript', 'svg', 'template'] as $t) {
                foreach (iterator_to_array($clone->getElementsByTagName($t)) as $n) {
                    $n->parentNode?->removeChild($n);
                }
            }
        }
        $headings = [];
        foreach ($xp->query('//h1|//h2|//h3|//h4') as $n) {
            $headings[] = [strtolower($n->nodeName), $txt($n)];
        }
        $imgs = [];
        foreach ($xp->query('//main//img|//body//img') as $n) {
            /** @var \DOMElement $n */
            $imgs[$n->getAttribute('src')] = ['src' => $n->getAttribute('src'), 'alt' => trim($n->getAttribute('alt')), 'has_alt' => $n->hasAttribute('alt'), 'w' => $n->getAttribute('width'), 'h' => $n->getAttribute('height')];
        }
        $links = [];
        $own   = strtolower((string) parse_url(abs_url(''), PHP_URL_HOST));
        foreach ($xp->query('//a[@href]') as $n) {
            /** @var \DOMElement $n */
            $href = trim($n->getAttribute('href'));
            if ($href === '' || $href[0] === '#' || preg_match('#^(mailto|tel|javascript|sms|whatsapp):#i', $href)) {
                continue;
            }
            $host = strtolower((string) parse_url($href, PHP_URL_HOST));
            $links[] = ['href' => $href, 'text' => $txt($n) ?: trim($n->getAttribute('aria-label')), 'external' => $host !== '' && $host !== $own, 'nofollow' => str_contains(strtolower($n->getAttribute('rel')), 'nofollow'), 'in_main' => $main && self::inside($n, $main)];
        }
        $paras = [];
        if ($clone) {
            foreach ($clone->getElementsByTagName('p') as $n) {
                $t = $txt($n);
                if ($t !== '') {
                    $paras[] = $t;
                }
            }
        }
        $schemaTypes = [];
        foreach ($xp->query('//script[@type="application/ld+json"]') as $n) {
            $j = json_decode($n->textContent, true);
            foreach ((array) ($j['@graph'] ?? [$j]) as $g) {
                if (isset($g['@type'])) {
                    $schemaTypes[] = is_array($g['@type']) ? implode('/', $g['@type']) : (string) $g['@type'];
                }
            }
        }
        $labels = 0;
        $unlabeled = 0;
        foreach ($xp->query('//main//input[not(@type="hidden") and not(@type="submit")]|//main//select|//main//textarea') as $n) {
            /** @var \DOMElement $n */
            $ok = $n->getAttribute('aria-label') !== '' || ($n->parentNode && strtolower($n->parentNode->nodeName) === 'label') || ($n->getAttribute('id') !== '' && $xp->query('//label[@for="' . $n->getAttribute('id') . '"]')->length);
            $ok ? $labels++ : $unlabeled++;
        }
        $html_el = $xp->query('//html')->item(0);
        return [
            'title'       => $txt($xp->query('//title')->item(0)),
            'description' => $meta('//meta[@name="description"]'),
            'robots'      => $meta('//meta[@name="robots"]'),
            'canonical'   => $meta('//link[@rel="canonical"]'),
            'og_image'    => $meta('//meta[@property="og:image"]'),
            'og_title'    => $meta('//meta[@property="og:title"]'),
            'viewport'    => $meta('//meta[@name="viewport"]'),
            'lang'        => $html_el instanceof \DOMElement ? $html_el->getAttribute('lang') : '',
            'text'        => $txt($clone),
            'headings'    => $headings,
            'images'      => array_values($imgs),
            'links'       => $links,
            'paragraphs'  => $paras,
            'schema'      => array_values(array_unique($schemaTypes)),
            'unlabeled'   => $unlabeled,
            'bytes'       => strlen($html),
        ];
    }

    private static function inside(\DOMNode $n, \DOMNode $parent): bool
    {
        for ($p = $n->parentNode; $p; $p = $p->parentNode) {
            if ($p->isSameNode($parent)) {
                return true;
            }
        }
        return false;
    }

    private static function words(string $t): array
    {
        return preg_split('/[^\p{L}\p{N}\']+/u', mb_strtolower($t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function has(string $hay, string $kw): bool
    {
        return $kw !== '' && mb_stripos($hay, $kw) !== false;
    }

    /**
     * Rank Math-style analysis for one page.
     * @param array $override title/description/slug typed in the editor (not saved yet)
     * @return array{score:int, groups:array<string,list<array{0:string,1:string,2:string}>>, stats:array}
     */
    public static function analyze(string $html, string $path, string $kw, array $override = []): array
    {
        $d     = self::parse($html);
        $kw    = mb_strtolower(trim($kw));
        $title = trim((string) ($override['title'] ?? '')) !== '' ? (string) $override['title'] : $d['title'];
        $desc  = trim((string) ($override['description'] ?? '')) !== '' ? (string) $override['description'] : $d['description'];
        $words = self::words($d['text']);
        $wc    = count($words);
        $kwWords = self::words($kw);
        $kwCount = 0;
        if ($kwWords) {
            $n = count($kwWords);
            for ($i = 0; $i + $n <= $wc; $i++) {
                if (array_slice($words, $i, $n) === $kwWords) {
                    $kwCount++;
                }
            }
        }
        $density = $wc ? $kwCount * max(1, count($kwWords)) / $wc * 100 : 0;
        $tl = mb_strlen($title);
        $dl = mb_strlen($desc);
        $h1 = array_values(array_filter($d['headings'], static fn($h) => $h[0] === 'h1'));
        $sub = array_filter($d['headings'], static fn($h) => $h[0] !== 'h1');
        $intLinks = array_filter($d['links'], static fn($l) => !$l['external'] && $l['in_main']);
        $extLinks = array_filter($d['links'], static fn($l) => $l['external']);
        $noAlt = array_filter($d['images'], static fn($i) => !$i['has_alt']);
        $long  = array_filter($d['paragraphs'], static fn($p) => count(self::words($p)) > 150);
        $slug  = trim($path, '/');

        $G = ['Basic SEO' => [], 'Additional' => [], 'Title readability' => [], 'Content readability' => [], 'Technical' => []];
        $add = static function (string $g, string $st, string $label, string $detail = '') use (&$G) {
            $G[$g][] = [$st, $label, $detail];
        };
        if ($kw === '') {
            $add('Basic SEO', 'warn', 'Set a focus keyword', 'Add the search phrase you want this page to rank for to unlock the keyword checks.');
        } else {
            $add('Basic SEO', self::has($title, $kw) ? 'ok' : 'bad', 'Focus keyword in the SEO title', self::has($title, $kw) ? 'Found in the title.' : 'Add "' . $kw . '" to the title.');
            $add('Basic SEO', self::has($desc, $kw) ? 'ok' : 'bad', 'Focus keyword in the meta description');
            $slugKw = str_replace(' ', '-', $kw);
            $add('Basic SEO', $path === '/' || self::has($slug, $slugKw) || self::has(str_replace('-', ' ', $slug), $kw) ? 'ok' : 'warn', 'Focus keyword in the URL', $path === '/' ? 'Home page — not needed.' : 'URL: ' . $path);
            $first = implode(' ', array_slice($words, 0, max(30, (int) ($wc * 0.1))));
            $add('Basic SEO', self::has($first, $kw) ? 'ok' : 'warn', 'Focus keyword near the start of the content', 'Use it in the first 10% of the text.');
            $add('Basic SEO', $kwCount > 0 ? 'ok' : 'bad', 'Focus keyword used in the content', $kwCount . ' time(s).');
        }
        $minWords = $path === '/' || str_starts_with($path, '/blog/') ? 600 : 300;
        $add('Basic SEO', $wc >= $minWords ? 'ok' : ($wc >= $minWords / 2 ? 'warn' : 'bad'), 'Content length', $wc . ' words (aim for ' . $minWords . '+).');

        if ($kw !== '') {
            $inSub = array_filter($sub, static fn($h) => self::has($h[1], $kw));
            $add('Additional', $inSub ? 'ok' : 'warn', 'Focus keyword in a subheading (H2–H4)');
            $altKw = array_filter($d['images'], static fn($i) => self::has($i['alt'], $kw));
            $add('Additional', $altKw ? 'ok' : ($d['images'] ? 'warn' : 'warn'), 'Focus keyword in an image alt text');
            $add('Additional', $density >= 0.5 && $density <= 2.5 ? 'ok' : ($density > 2.5 ? 'bad' : 'warn'), 'Keyword density', number_format($density, 2) . '% (' . $kwCount . ' uses). Aim for 0.5–2.5%.');
            $used = 0;
            foreach (self::content() as $c) {
                if ($c['path'] !== $path && mb_strtolower(trim($c['focus_kw'])) === $kw) {
                    $used++;
                }
            }
            $add('Additional', $used ? 'warn' : 'ok', 'Focus keyword not used on another page', $used ? 'Also the focus keyword of ' . $used . ' other page(s) — they compete with each other.' : '');
        }
        $add('Additional', mb_strlen(abs_url(ltrim($path, '/'))) <= 75 ? 'ok' : 'warn', 'URL length', mb_strlen(abs_url(ltrim($path, '/'))) . ' characters.');
        $add('Additional', $intLinks ? 'ok' : 'warn', 'Internal links in the content', count($intLinks) . ' link(s) to your own pages.');
        $add('Additional', $extLinks ? 'ok' : 'warn', 'External links', count($extLinks) . ' link(s) to other sites.');

        $add('Title readability', $tl >= 30 && $tl <= 60 ? 'ok' : ($tl > 0 && $tl <= 70 ? 'warn' : 'bad'), 'SEO title length', $tl . ' characters (30–60 shows fully in Google).');
        if ($kw !== '') {
            $pos = mb_stripos($title, $kw);
            $add('Title readability', $pos !== false && $pos <= mb_strlen($title) / 2 ? 'ok' : 'warn', 'Focus keyword at the beginning of the title');
        }
        $add('Title readability', preg_match('/\d/', $title) ? 'ok' : 'warn', 'Number in the title', 'Titles with a number (e.g. "7 tips") often get more clicks.');
        $add('Title readability', $dl >= 120 && $dl <= 160 ? 'ok' : ($dl >= 70 && $dl <= 175 ? 'warn' : 'bad'), 'Meta description length', $dl . ' characters (120–160 recommended).');

        $add('Content readability', $long ? 'warn' : 'ok', 'Short paragraphs', $long ? count($long) . ' paragraph(s) over 150 words.' : 'All paragraphs are easy to read.');
        $add('Content readability', $d['images'] ? 'ok' : 'warn', 'Images or media in the content', count($d['images']) . ' image(s).');
        $add('Content readability', count($sub) >= 2 ? 'ok' : 'warn', 'Content split with subheadings', count($sub) . ' subheading(s).');

        $add('Technical', count($h1) === 1 ? 'ok' : 'bad', 'Exactly one H1 heading', count($h1) . ' found' . ($h1 ? ': "' . mb_substr($h1[0][1], 0, 60) . '"' : '') . '.');
        $add('Technical', $noAlt ? 'bad' : 'ok', 'Every image has alt text', $noAlt ? count($noAlt) . ' image(s) without alt.' : '');
        $add('Technical', $d['canonical'] !== '' || str_contains($d['robots'], 'noindex') ? 'ok' : 'warn', 'Canonical URL');
        $add('Technical', $d['og_image'] !== '' ? 'ok' : 'warn', 'Social sharing image (Open Graph)');
        $add('Technical', $d['schema'] ? 'ok' : 'warn', 'Structured data (schema.org)', implode(', ', $d['schema']));
        $add('Technical', str_contains($d['robots'], 'noindex') ? 'bad' : 'ok', 'Page can be indexed', str_contains($d['robots'], 'noindex') ? 'This page is set to noindex — it will not appear in Google.' : '');
        $add('Technical', $d['bytes'] < 150000 ? 'ok' : 'warn', 'HTML size', number_format($d['bytes'] / 1024, 1) . ' KB.');

        $weights = ['Basic SEO' => 3, 'Additional' => 2, 'Title readability' => 2, 'Content readability' => 1, 'Technical' => 2];
        $tot = 0;
        $got = 0;
        foreach ($G as $g => $checks) {
            foreach ($checks as [$st]) {
                $tot += $weights[$g];
                $got += $st === 'ok' ? $weights[$g] : ($st === 'warn' ? $weights[$g] / 2 : 0);
            }
        }
        $score = $tot ? (int) round($got / $tot * 100) : 0;
        if ($kw === '') {
            $score = min($score, 60);
        }
        return ['score' => $score, 'groups' => $G, 'stats' => ['words' => $wc, 'kw_count' => $kwCount, 'density' => round($density, 2), 'title' => $title, 'description' => $desc, 'links_int' => count($intLinks), 'links_ext' => count($extLinks), 'images' => count($d['images'])]];
    }

    /** Full site audit; result is cached in storage/cache/seo-audit.json. */
    public static function audit(): array
    {
        @set_time_limit(120);
        $items  = self::content();
        $pages  = [];
        $titles = [];
        $descs  = [];
        $internal = [];
        $external = [];
        foreach ($items as $c) {
            $r = self::capture($c['path']);
            $d = self::parse($r['html']);
            $issues = [];
            if ($r['code'] !== 200) {
                $issues[] = ['bad', 'Returns HTTP ' . $r['code']];
            }
            $tl = mb_strlen($d['title']);
            $dl = mb_strlen($d['description']);
            if ($tl === 0) {
                $issues[] = ['bad', 'Missing title'];
            } elseif ($tl > 65) {
                $issues[] = ['warn', 'Title too long (' . $tl . ' chars)'];
            } elseif ($tl < 25) {
                $issues[] = ['warn', 'Title too short (' . $tl . ' chars)'];
            }
            if ($dl === 0) {
                $issues[] = ['bad', 'Missing meta description'];
            } elseif ($dl > 170 || $dl < 70) {
                $issues[] = ['warn', 'Meta description ' . ($dl > 170 ? 'too long' : 'too short') . ' (' . $dl . ' chars)'];
            }
            $h1 = count(array_filter($d['headings'], static fn($h) => $h[0] === 'h1'));
            if ($h1 !== 1) {
                $issues[] = [$h1 ? 'warn' : 'bad', $h1 ? $h1 . ' H1 headings (use one)' : 'No H1 heading'];
            }
            $noAlt = count(array_filter($d['images'], static fn($i) => !$i['has_alt']));
            if ($noAlt) {
                $issues[] = ['bad', $noAlt . ' image(s) without alt text'];
            }
            $noDim = count(array_filter($d['images'], static fn($i) => $i['w'] === '' || $i['h'] === ''));
            if ($noDim) {
                $issues[] = ['warn', $noDim . ' image(s) without width/height (layout shift)'];
            }
            $wc = count(self::words($d['text']));
            if ($wc < 150 && $c['type'] !== 'route') {
                $issues[] = ['warn', 'Thin content (' . $wc . ' words)'];
            }
            if (str_contains($d['robots'], 'noindex') && !$c['noindex']) {
                $issues[] = ['warn', 'Set to noindex'];
            }
            if ($c['focus_kw'] === '') {
                $issues[] = ['info', 'No focus keyword'];
            }
            if ($d['unlabeled']) {
                $issues[] = ['warn', $d['unlabeled'] . ' form field(s) without a label (accessibility)'];
            }
            $empty = count(array_filter($d['links'], static fn($l) => $l['text'] === ''));
            if ($empty) {
                $issues[] = ['warn', $empty . ' link(s) without text (accessibility)'];
            }
            if ($d['lang'] === '') {
                $issues[] = ['warn', 'Missing <html lang>'];
            }
            $titles[$d['title']][] = $c['path'];
            if ($d['description'] !== '') {
                $descs[$d['description']][] = $c['path'];
            }
            foreach ($d['links'] as $l) {
                if ($l['external']) {
                    if (preg_match('#^https?://#i', $l['href'])) {
                        $external[$l['href']] = $c['path'];
                    }
                } else {
                    $p = self::internalPath($l['href']);
                    if ($p !== null) {
                        $internal[$p][] = $c['path'];
                    }
                }
            }
            $pages[] = ['path' => $c['path'], 'label' => $c['label'], 'type' => $c['type'], 'ref' => $c['ref'], 'title' => $d['title'], 'words' => $wc, 'code' => $r['code'], 'kw' => $c['focus_kw'], 'score' => $c['score'], 'issues' => $issues];
        }
        foreach ($pages as &$pg) {
            if (count($titles[$pg['title']] ?? []) > 1) {
                $pg['issues'][] = ['warn', 'Same title as ' . (count($titles[$pg['title']]) - 1) . ' other page(s)'];
            }
        }
        unset($pg);
        foreach ($descs as $dsc => $paths) {
            if (count($paths) > 1) {
                foreach ($pages as &$pg) {
                    if (in_array($pg['path'], $paths, true)) {
                        $pg['issues'][] = ['warn', 'Same meta description as ' . (count($paths) - 1) . ' other page(s)'];
                    }
                }
                unset($pg);
            }
        }

        // Internal links: render each unique target once.
        $known  = array_column($pages, 'code', 'path');
        $broken = [];
        $checked = 0;
        foreach ($internal as $p => $from) {
            if (!isset($known[$p])) {
                if ($checked++ >= 150) {
                    break;
                }
                $known[$p] = Redirects::isProtected($p) ? 200 : self::capture($p)['code'];
            }
            if ($known[$p] >= 400) {
                $broken[] = ['url' => $p, 'code' => $known[$p], 'from' => array_values(array_unique($from))];
            }
        }
        // External links are checked in the background (cron) to keep this fast.
        foreach (array_slice($external, 0, 500, true) as $u => $from) {
            DB::q('INSERT INTO link_checks (url_hash, url, found_on, is_external, seen_at) VALUES (?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE seen_at = VALUES(seen_at), found_on = VALUES(found_on)', [sha1($u), mb_substr($u, 0, 700), $from, now()]);
        }

        $site = self::siteChecks();
        $bad = 0;
        $warn = 0;
        foreach ($pages as $pg) {
            foreach ($pg['issues'] as [$s]) {
                $bad += $s === 'bad' ? 1 : 0;
                $warn += $s === 'warn' ? 1 : 0;
            }
        }
        foreach ($site as [$s]) {
            $bad += $s === 'bad' ? 1 : 0;
            $warn += $s === 'warn' ? 1 : 0;
        }
        $bad += count($broken);
        $n = max(1, count($pages));
        $score = (int) max(0, min(100, round(100 - ($bad * 6 + $warn * 2) / $n * 2.2)));
        $result = ['ts' => time(), 'score' => $score, 'pages' => $pages, 'site' => $site, 'broken' => $broken, 'counts' => ['bad' => $bad, 'warn' => $warn, 'pages' => count($pages), 'external' => count($external)]];
        cache_put('seo-audit', $result);
        return $result;
    }

    /** "/pricing?x#y" or "https://own-host/pricing" → "/pricing"; null for non-pages. */
    public static function internalPath(string $href): ?string
    {
        $host = parse_url($href, PHP_URL_HOST);
        if ($host !== null && $host !== false && strtolower((string) $host) !== strtolower((string) parse_url(abs_url(''), PHP_URL_HOST))) {
            return null;
        }
        $p = (string) parse_url($href, PHP_URL_PATH);
        if ($p === '' || preg_match('#\.(png|jpe?g|gif|webp|svg|css|js|xml|txt|pdf|zip|apk|ico|webmanifest)$#i', $p) || str_starts_with($p, base_path() . '/assets/') || str_starts_with($p, base_path() . '/uploads/')) {
            return null;
        }
        $b = base_path();
        if ($b !== '' && str_starts_with($p, $b)) {
            $p = substr($p, strlen($b));
        }
        return '/' . trim($p, '/');
    }

    /** Site-wide checks: [status, label, detail]. */
    public static function siteChecks(): array
    {
        $out   = [];
        $https = str_starts_with(abs_url(''), 'https://');
        $out[] = [$https ? 'ok' : 'bad', 'HTTPS', $https ? 'Your site address uses HTTPS.' : 'Turn on SSL (cPanel → SSL/TLS Status → Run AutoSSL), then uncomment the HTTPS lines in .htaccess.'];
        $robots = self::capture('/robots.txt')['html'];
        $blocked = (bool) preg_match('#^\s*Disallow:\s*/\s*$#mi', $robots);
        $out[] = [$blocked ? 'bad' : 'ok', 'robots.txt', $blocked ? 'robots.txt blocks the whole site.' : 'Search engines may crawl your public pages.'];
        $sm = self::capture('/sitemap.xml')['html'];
        $n  = substr_count($sm, '<loc>');
        $out[] = [$n ? 'ok' : 'bad', 'XML sitemap', $n . ' URL(s) in ' . abs_url('sitemap.xml')];
        $out[] = [setting('gsc_site') ? 'ok' : 'warn', 'Google Search Console', setting('gsc_site') ? 'Connected: ' . setting('gsc_site') : 'Not connected — connect it under SEO → Search Console.'];
        $out[] = [setting('bing_site') ? 'ok' : 'warn', 'Bing Webmaster Tools', setting('bing_site') ? 'Connected: ' . setting('bing_site') : 'Not connected.'];
        $out[] = [setting('indexnow_on', '1') === '1' ? 'ok' : 'warn', 'IndexNow instant indexing', setting('indexnow_on', '1') === '1' ? 'New and updated pages are sent to Bing, Yandex and other IndexNow engines.' : 'Off.'];
        $og = (string) setting('og_image', 'assets/img/og-image.png');
        $out[] = [$og !== '' && (preg_match('#^https://#', $og) || is_file(APP_ROOT . '/' . ltrim($og, '/'))) ? 'ok' : 'warn', 'Default social sharing image', $og];
        $out[] = [setting('logo_path') ? 'ok' : 'warn', 'Logo for Google (Organization schema)', setting('logo_path') ? 'Uploaded.' : 'Upload a logo in Appearance & menus.'];
        $out[] = [setting('seo_description') ? 'ok' : 'bad', 'Default meta description', ''];
        $out[] = [setting('analytics_enabled', '1') === '1' ? 'ok' : 'warn', 'Visitor analytics', setting('analytics_enabled', '1') === '1' ? 'Recording.' : 'Off.'];
        $out[] = [setting('cache_on', '0') === '1' ? 'ok' : 'warn', 'Page cache', setting('cache_on', '0') === '1' ? 'On.' : 'Off — turn it on under Speed & optimization for faster pages.'];
        return $out;
    }
}
