<?php

declare(strict_types=1);

namespace App\Services\PageBuilder;

use App\Core\Database;
use App\Helpers\Str;

/**
 * Pages built with the page builder: the home page (one), product page templates (by product, category,
 * family or for all products) and free landing pages (/p/{slug}).
 *
 * The editor saves a draft; "Publish" copies the draft to the live layout and stores a revision
 * (the last 30 are kept). A page that has never been published shows the default site sections.
 */
final class Pages
{
    public const KEEP_REVISIONS = 30;
    public const STARTERS = ['blank', 'promo', 'b2b', 'occasion', 'photo_gifts'];

    /** @var array<string,mixed> */
    private static array $cache = [];

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Database::instance()->fetch('SELECT * FROM pages WHERE id = ?', [$id]);
    }

    /** @return list<array<string,mixed>> */
    public static function list(): array
    {
        return Database::instance()->fetchAll(
            "SELECT p.*, u.name AS updated_by_name, (SELECT COUNT(*) FROM page_revisions r WHERE r.page_id = p.id) AS revisions
             FROM pages p LEFT JOIN users u ON u.id = p.updated_by
             ORDER BY FIELD(p.kind, 'home', 'product', 'landing'), p.title"
        );
    }

    /** Live layout of the home page, or null to use the default sections. */
    public static function homeLayout(): ?array
    {
        if (!array_key_exists('home', self::$cache)) {
            self::$cache['home'] = self::safe(function (): ?array {
                $row = Database::instance()->fetch("SELECT layout_published FROM pages WHERE kind = 'home' AND is_published = 1 ORDER BY id LIMIT 1");
                $published = $row ? Layout::decode($row['layout_published']) : null;
                // v3.0: the active theme's own home page, until the owner publishes theirs (or when chosen)
                return \App\Services\ThemeHomes::useTheme($published !== null)
                    ? \App\Services\ThemeHomes::layout(\App\Services\ThemeHomes::currentDesign())
                    : $published;
            }, null);
        }
        return self::$cache['home'];
    }

    /**
     * Product template for this product: the most specific published one wins
     * (this product → its category → its family → all products).
     *
     * @param array<string,mixed> $product
     */
    public static function productTemplate(array $product): ?array
    {
        $targets = ['product:' . (int) $product['id']];
        if (!empty($product['category_id'])) {
            $targets[] = 'category:' . (int) $product['category_id'];
        }
        $targets[] = 'family:' . ($product['family'] ?? 'wall');
        $targets[] = 'all';
        $rows = self::safe(fn () => Database::instance()->fetchAll(
            "SELECT target, layout_published FROM pages WHERE kind = 'product' AND is_published = 1 AND target IN ("
            . implode(',', array_fill(0, count($targets), '?')) . ')',
            $targets
        ), []);
        $byTarget = array_column($rows, 'layout_published', 'target');
        foreach ($targets as $t) {
            if (isset($byTarget[$t]) && ($layout = Layout::decode($byTarget[$t])) !== null) {
                return $layout;
            }
        }
        return null;
    }

    /** @return array<string,mixed>|null published landing page */
    public static function landing(string $slug): ?array
    {
        if (!preg_match('/^[a-z0-9-]{1,160}$/', $slug)) {
            return null;
        }
        return self::safe(fn () => Database::instance()->fetch("SELECT * FROM pages WHERE kind = 'landing' AND slug = ? AND is_published = 1", [$slug]), null);
    }

    /** Landing pages the owner chose to list in the footer. @return list<array{title:string,url:string}> */
    public static function footerLinks(): array
    {
        if (!isset(self::$cache['footer'])) {
            $ar = locale() === 'ar';
            self::$cache['footer'] = array_map(fn ($r) => [
                'title' => $ar && (string) $r['title_ar'] !== '' ? (string) $r['title_ar'] : (string) $r['title'],
                'url' => url('p/' . $r['slug']),
            ], self::safe(fn () => Database::instance()->fetchAll(
                "SELECT title, title_ar, slug FROM pages WHERE kind = 'landing' AND is_published = 1 AND show_in_footer = 1 ORDER BY title LIMIT 8"
            ), []));
        }
        return self::$cache['footer'];
    }

    /** @return list<array{slug:string,updated_at:?string}> published, indexable landing pages (sitemap) */
    public static function sitemapEntries(): array
    {
        return self::safe(fn () => Database::instance()->fetchAll(
            "SELECT slug, COALESCE(updated_at, published_at, created_at) AS updated_at FROM pages
             WHERE kind = 'landing' AND is_published = 1 AND noindex = 0 ORDER BY id"
        ), []);
    }

    /** Layout being edited: draft, else live, else the defaults. */
    public static function draftLayout(array $page): array
    {
        return Layout::decode($page['layout_draft'] ?? null)
            ?? Layout::decode($page['layout_published'] ?? null)
            ?? self::starter($page['kind'] === 'landing' ? 'blank' : $page['kind']);
    }

    /**
     * Create a page. Settings are validated by the controller; the layout starts from a starter model.
     *
     * @param array<string,mixed> $data
     */
    public static function create(array $data, string $starter, ?int $userId): int
    {
        $db = Database::instance();
        $kind = (string) $data['kind'];
        if ($kind === 'home' && $db->value("SELECT id FROM pages WHERE kind = 'home'") !== null) {
            throw new \DomainException(__('pb.err_home_exists'));
        }
        $layout = $kind === 'landing' ? self::starter(in_array($starter, self::STARTERS, true) ? $starter : 'blank') : self::starter($kind);
        $id = $db->insert('pages', self::columns($data) + [
            'kind' => $kind,
            'layout_draft' => Layout::encode($layout),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
        self::$cache = [];
        return $id;
    }

    /** @param array<string,mixed> $data */
    public static function updateSettings(int $id, array $data, ?int $userId): void
    {
        Database::instance()->update('pages', self::columns($data) + ['updated_by' => $userId], ['id' => $id]);
        self::$cache = [];
    }

    /** @param array<string,mixed> $data */
    private static function columns(array $data): array
    {
        $kind = (string) $data['kind'];
        return [
            'title' => (string) $data['title'],
            'title_ar' => ($data['title_ar'] ?? '') !== '' ? (string) $data['title_ar'] : null,
            'slug' => $kind === 'landing' ? (string) $data['slug'] : null,
            'target' => $kind === 'product' ? (string) ($data['target'] ?? 'all') : 'all',
            'seo_title' => ($data['seo_title'] ?? '') !== '' ? (string) $data['seo_title'] : null,
            'seo_title_ar' => ($data['seo_title_ar'] ?? '') !== '' ? (string) $data['seo_title_ar'] : null,
            'seo_description' => ($data['seo_description'] ?? '') !== '' ? (string) $data['seo_description'] : null,
            'seo_description_ar' => ($data['seo_description_ar'] ?? '') !== '' ? (string) $data['seo_description_ar'] : null,
            'noindex' => !empty($data['noindex']) ? 1 : 0,
            'show_in_footer' => $kind === 'landing' && !empty($data['show_in_footer']) ? 1 : 0,
        ];
    }

    /** Free slug for a landing page (accents and Arabic transliterated). */
    public static function slugify(string $value, ?int $exceptId = null): string
    {
        $base = Str::slug($value) ?: 'page';
        $base = substr($base, 0, 150);
        $slug = $base;
        $i = 2;
        while (Database::instance()->value('SELECT id FROM pages WHERE slug = ? AND id <> ?', [$slug, (int) $exceptId]) !== null) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    /** @return array<string,mixed> sanitized layout that was saved */
    public static function saveDraft(array $page, array $raw, ?int $userId): array
    {
        $layout = Layout::sanitize($raw, self::context($page));
        $json = Layout::encode($layout);
        if (strlen($json) > Layout::MAX_BYTES) {
            throw new \DomainException(__('pb.err_too_big'));
        }
        Database::instance()->update('pages', ['layout_draft' => $json, 'updated_by' => $userId], ['id' => (int) $page['id']]);
        return $layout;
    }

    public static function publish(array $page, ?int $userId, ?string $label = null): void
    {
        $db = Database::instance();
        $layout = Layout::sanitize(self::draftLayout($page), self::context($page)); // re-checked: products may have been deleted since
        $json = Layout::encode($layout);
        $db->transaction(function () use ($db, $page, $json, $userId, $label): void {
            $db->update('pages', [
                'layout_draft' => $json,
                'layout_published' => $json,
                'is_published' => 1,
                'published_at' => date('Y-m-d H:i:s'),
                'updated_by' => $userId,
            ], ['id' => (int) $page['id']]);
            $db->insert('page_revisions', ['page_id' => (int) $page['id'], 'layout' => $json, 'label' => $label, 'created_by' => $userId]);
            $keep = $db->fetchAll('SELECT id FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT ' . self::KEEP_REVISIONS, [(int) $page['id']]);
            if (count($keep) === self::KEEP_REVISIONS) {
                $db->query('DELETE FROM page_revisions WHERE page_id = ? AND id < ?', [(int) $page['id'], (int) end($keep)['id']]);
            }
        });
        self::$cache = [];
    }

    /** Take the page offline (it keeps its content; the home page and product pages fall back to the default sections). */
    public static function unpublish(array $page, ?int $userId): void
    {
        Database::instance()->update('pages', ['is_published' => 0, 'updated_by' => $userId], ['id' => (int) $page['id']]);
        self::$cache = [];
    }

    /** @return list<array<string,mixed>> */
    public static function revisions(int $pageId): array
    {
        return Database::instance()->fetchAll(
            'SELECT r.id, r.label, r.created_at, u.name AS user_name, CHAR_LENGTH(r.layout) AS size
             FROM page_revisions r LEFT JOIN users u ON u.id = r.created_by WHERE r.page_id = ? ORDER BY r.id DESC',
            [$pageId]
        );
    }

    /** Load a revision into the draft (it goes live only when published again). */
    public static function restore(array $page, int $revisionId, ?int $userId): ?array
    {
        $json = Database::instance()->value('SELECT layout FROM page_revisions WHERE id = ? AND page_id = ?', [$revisionId, (int) $page['id']]);
        $layout = Layout::decode(is_string($json) ? $json : null);
        if ($layout === null) {
            return null;
        }
        return self::saveDraft($page, $layout, $userId);
    }

    public static function duplicate(array $page, ?int $userId): int
    {
        $data = $page;
        if ($page['kind'] === 'home') {
            $data['kind'] = 'landing'; // a copy of the home page becomes a landing page to experiment with
        }
        $data['title'] = $page['title'] . ' (' . __('pb.copy') . ')';
        $data['slug'] = self::slugify($data['title']);
        $data['show_in_footer'] = 0;
        $id = Database::instance()->insert('pages', self::columns($data) + [
            'kind' => $data['kind'],
            'target' => $data['kind'] === 'product' ? 'product:0' : 'all', // inactive until a target is chosen
            'layout_draft' => Layout::encode(Layout::sanitize(self::draftLayout($page), $data['kind'] === 'product' ? 'product' : 'landing')),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
        return $id;
    }

    public static function delete(array $page): void
    {
        Database::instance()->delete('pages', ['id' => (int) $page['id']]);
        self::$cache = [];
    }

    public static function context(array $page): string
    {
        return match ($page['kind']) {
            'home' => 'home',
            'product' => 'product',
            default => 'landing',
        };
    }

    /**
     * Public pages keep working when the files are updated but the database update (Maintenance → Update)
     * has not run yet: the default sections are shown until then.
     */
    private static function safe(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (\PDOException) {
            return $default;
        }
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    /**
     * Ready-made starting points. Texts are generic and editable; product blocks always show real products.
     *
     * @return array{v:int,sections:list<array<string,mixed>>}
     */
    public static function starter(string $name): array
    {
        if ($name === 'home') {
            // v3.0: a new home page starts from the active theme's home page (fresh section ids)
            $l = \App\Services\ThemeHomes::layout(\App\Services\ThemeHomes::currentDesign());
            unset($l['theme']);
            foreach ($l['sections'] as &$s) {
                $s['id'] = Layout::newId();
            }
            unset($s);
            return $l;
        }
        if ($name === 'product') {
            return Layout::defaults($name);
        }
        $sec = function (string $type, array $data = [], array $style = []): array {
            $s = Layout::newSection($type);
            $s['data'] = array_replace($s['data'], $data);
            $s['style'] = array_replace($s['style'], $style);
            return $s;
        };
        $T = fn (string $fr, string $ar) => ['fr' => $fr, 'ar' => $ar];
        $sections = match ($name) {
            'promo' => [
                $sec('hero', ['eyebrow' => $T('Offre spéciale', 'عرض خاص'), 'title' => $T('Nos meilleures offres du moment', 'أفضل عروضنا حالياً'),
                    'subtitle' => $T('Tableaux, cadeaux personnalisés et gravure laser à prix doux.', 'لوحات وهدايا مخصصة ونقش بالليزر بأسعار مناسبة.'),
                    'button' => $T('Voir les offres', 'شاهد العروض'), 'url' => '#offres'], ),
                $sec('products', ['title' => $T('En promotion', 'تخفيضات'), 'source' => 'promo', 'count' => 8], ['anchor' => 'offres']),
                $sec('features'),
                $sec('reviews'),
            ],
            'b2b' => [
                $sec('hero', ['layout' => 'split', 'eyebrow' => $T('Entreprises', 'الشركات'),
                    'title' => $T('Cadeaux d’entreprise personnalisés à votre logo', 'هدايا شركات مخصصة بشعارك'),
                    'subtitle' => $T('Mugs, gourdes, carnets, plaques gravées : devis rapide et prix dégressifs.', 'أكواب، قنينات، دفاتر، لوحات منقوشة: عرض سعر سريع وأسعار متدرجة.'),
                    'button' => $T('Demander un devis', 'اطلب عرض سعر'), 'url' => '/contact'], ['bg' => 'cream', 'text' => 'dark']),
                $sec('features', ['title' => $T('Pourquoi nous choisir', 'لماذا نحن'), 'columns' => '3', 'look' => 'cards', 'items' => [
                    ['icon' => 'percent', 'title' => $T('Prix dégressifs', 'أسعار متدرجة'), 'text' => $T('Plus vous commandez, plus le prix baisse.', 'كلما زادت الكمية انخفض السعر.'), 'url' => ''],
                    ['icon' => 'patch-check', 'title' => $T('Maquette avant production', 'نموذج قبل الإنتاج'), 'text' => $T('Vous validez le visuel avant fabrication.', 'توافق على التصميم قبل التصنيع.'), 'url' => ''],
                    ['icon' => 'truck', 'title' => $T('Livraison partout au Maroc', 'توصيل لكل المغرب'), 'text' => $T('', ''), 'url' => ''],
                ]]),
                $sec('products', ['title' => $T('Idées de cadeaux d’entreprise', 'أفكار هدايا للشركات'), 'source' => 'occasion', 'tag_slug' => 'entreprise']),
                $sec('cta', ['title' => $T('Un projet pour votre équipe ou vos clients ?', 'مشروع لفريقك أو عملائك؟'), 'button' => $T('Nous contacter', 'تواصل معنا'), 'url' => '/contact']),
            ],
            'occasion' => [
                $sec('hero', ['eyebrow' => $T('Idées cadeaux', 'أفكار هدايا'), 'title' => $T('Le cadeau qui lui ressemble', 'الهدية التي تشبهه'),
                    'subtitle' => $T('Ajoutez une photo, un prénom ou un message : nous fabriquons votre cadeau dans notre atelier.', 'أضف صورة أو اسماً أو رسالة: نصنع هديتك في ورشتنا.'),
                    'button' => $T('Personnaliser', 'خصّص'), 'url' => '/personalized-gifts']),
                $sec('recipients'),
                $sec('products', ['title' => $T('Cadeaux personnalisés', 'هدايا مخصصة'), 'source' => 'family', 'family' => 'gift']),
                $sec('countdown', [], ['hide_desktop' => false]),
                $sec('accordion', ['source' => 'site_faq', 'title' => $T('Questions fréquentes', 'أسئلة شائعة')]),
            ],
            // v1.8: home page for the "cadeaux photo" catalogue (owner's plan) — only real products and reviews are shown
            'photo_gifts' => [
                $sec('slider', ['height' => 'l', 'items' => [
                    ['image' => '', 'mobile_image' => '', 'eyebrow' => $T('Cadeaux personnalisés', 'هدايا مخصصة'), 'title' => $T('Vos photos deviennent des cadeaux uniques', 'صوركم تصبح هدايا فريدة'), 'text' => $T('Mugs, puzzles, porte-clés, lampes, coques… fabriqués dans notre atelier.', 'أكواب، ألغاز، ميداليات، مصابيح، أغلفة… تُصنع في ورشتنا.'), 'button' => $T('Je personnalise', 'أخصّص الآن'), 'url' => '/personalized-gifts'],
                    ['image' => '', 'mobile_image' => '', 'eyebrow' => $T('Art mural', 'فن جداري'), 'title' => $T('Portraits & affiches à votre histoire', 'بورتريهات وملصقات بقصتكم'), 'text' => $T('Portrait de famille, carte des étoiles, affiche de naissance…', 'بورتريه عائلي، خريطة النجوم، ملصق الولادة…'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/shop/category/custom-portraits'],
                    ['image' => '', 'mobile_image' => '', 'eyebrow' => $T('Prêts à offrir', 'جاهزة للإهداء'), 'title' => $T('Des coffrets pour chaque occasion', 'علب لكل مناسبة'), 'text' => $T('Anniversaire, mariage, naissance, fête des mères, diplôme.', 'عيد ميلاد، زفاف، ولادة، عيد الأم، تخرج.'), 'button' => $T('Voir les coffrets', 'شاهد العلب'), 'url' => '/shop/category/gift-boxes'],
                ]]),
                $sec('marquee', ['items' => [
                    ['icon' => 'camera', 'text' => $T('Envoyez votre photo en ligne', 'أرسل صورتك عبر الإنترنت')],
                    ['icon' => 'patch-check', 'text' => $T('Maquette avant fabrication', 'نموذج قبل التصنيع')],
                    ['icon' => 'truck', 'text' => $T('Livraison partout au Maroc', 'توصيل لكل المغرب')],
                    ['icon' => 'cash-coin', 'text' => $T('Paiement à la livraison', 'الدفع عند الاستلام')],
                ]]),
                $sec('categories', ['title' => $T('Que voulez-vous personnaliser ?', 'ماذا تريد أن تخصّص؟'), 'family' => 'all', 'look' => 'circles', 'count' => 12]),
                $sec('tabbed_products', ['title' => $T('Nos créations personnalisées', 'إبداعاتنا المخصصة'), 'items' => [
                    ['label' => $T('Cadeaux photo', 'هدايا بالصور'), 'source' => 'family', 'family' => 'gift', 'category_id' => 0],
                    ['label' => $T('Portraits & affiches', 'بورتريهات وملصقات'), 'source' => 'family', 'family' => 'wall', 'category_id' => 0],
                    ['label' => $T('Lumière, bois & acrylique', 'إضاءة وخشب وأكريليك'), 'source' => 'family', 'family' => 'laser', 'category_id' => 0],
                    ['label' => $T('Nouveautés', 'الجديد'), 'source' => 'new', 'family' => 'gift', 'category_id' => 0],
                ]]),
                $sec('recipients', ['title' => $T('Un cadeau pour qui ?', 'هدية لمن؟')]),
                $sec('promo_tiles', ['columns' => '3', 'items' => [
                    ['image' => '', 'eyebrow' => $T('Art illustré', 'فن مرسوم'), 'title' => $T('Portraits personnalisés', 'بورتريهات مخصصة'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/shop/category/custom-portraits'],
                    ['image' => '', 'eyebrow' => $T('Pour les murs', 'للجدران'), 'title' => $T('Affiches & toiles', 'ملصقات ولوحات'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/shop/category/personalized-posters'],
                    ['image' => '', 'eyebrow' => $T('Prêts à offrir', 'جاهزة للإهداء'), 'title' => $T('Coffrets cadeaux', 'علب الهدايا'), 'button' => $T('Découvrir', 'اكتشف'), 'url' => '/shop/category/gift-boxes'],
                ]]),
                $sec('gift_finder'),
                $sec('timeline', ['title' => $T('Comment ça marche ?', 'كيف يعمل؟'), 'items' => [
                    ['label' => $T('1', '1'), 'title' => $T('Choisissez votre produit', 'اختر منتجك'), 'text' => $T('Mug, portrait, lampe, coffret…', 'كوب، بورتريه، مصباح، علبة…')],
                    ['label' => $T('2', '2'), 'title' => $T('Ajoutez votre photo et votre texte', 'أضف صورتك ونصك'), 'text' => $T('Directement sur la page du produit.', 'مباشرة في صفحة المنتج.')],
                    ['label' => $T('3', '3'), 'title' => $T('Validez la maquette', 'وافق على النموذج'), 'text' => $T('Nous vous envoyons un aperçu avant fabrication.', 'نرسل لك معاينة قبل التصنيع.')],
                    ['label' => $T('4', '4'), 'title' => $T('Recevez votre cadeau', 'استلم هديتك'), 'text' => $T('Livraison partout au Maroc, paiement à la livraison.', 'توصيل لكل المغرب، الدفع عند الاستلام.')],
                ]], ['width' => 'narrow']),
                $sec('reviews_carousel', ['min_rating' => 4]),
                $sec('features', ['columns' => '4', 'look' => 'icons']),
                $sec('accordion', ['source' => 'site_faq', 'title' => $T('Questions fréquentes', 'أسئلة شائعة')]),
                $sec('newsletter'),
            ],
            default => [$sec('heading'), $sec('text')],
        };
        return ['v' => 1, 'sections' => $sections];
    }
}
