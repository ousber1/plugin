<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\SeoService;

/**
 * Product listings: shop, category, best sellers, new arrivals, special offers.
 */
final class ShopController extends Controller
{
    /** @return array<string,string> */
    private function filters(): array
    {
        $f = [];
        foreach (['q', 'type', 'min', 'max', 'sort', 'flag', 'category', 'for', 'occasion'] as $k) {
            $v = $this->request->query($k);
            if (is_string($v) && trim($v) !== '') {
                $f[$k] = mb_substr(trim($v), 0, 100);
            }
        }
        return $f;
    }

    /** v3.2: products per page (Paramètres → Boutique & commande). */
    public static function perPage(): int
    {
        return max(12, min(60, (int) setting('catalog_per_page', 24)));
    }

    /** @param array<string,mixed> $context */
    private function render(array $context, array $fixed = []): Response
    {
        $filters = array_merge($this->filters(), $fixed);
        $products = CatalogService::listing($filters, self::perPage());
        if (($filters['q'] ?? '') !== '' && (int) $this->request->query('page', 1) <= 1) {
            \App\Services\Seo\SiteSearch::record((string) $filters['q'], $products->total); // v3.2
        }
        $categories = CatalogService::categories();
        $noindex = count(array_diff_key($filters, array_flip(['category', 'flag', 'family', 'for', 'occasion']))) > 0;
        $seo = SeoService::page(
            (string) ($context['seo_title'] ?? $context['heading']),
            $context['seo_description'] ?? $context['intro'] ?? null,
            [
                'canonical' => $context['canonical'],
                'noindex' => $noindex,
                'jsonLd' => [SeoService::breadcrumbs($context['breadcrumbs'])],
            ]
        );
        return $this->view('storefront/shop/index', array_merge($context, [
            'products' => $products,
            'filters' => $filters,
            'fixed' => $fixed,
            'categories' => $categories,
            'bounds' => CatalogService::priceBounds(),
            'seo' => $seo,
        ]));
    }

    /**
     * v3.2 live search suggestions under the header search box (products with image and price, matching categories).
     * Read-only JSON, nothing recorded: the search is counted only when the visitor submits it.
     */
    public function suggest(): Response
    {
        $q = mb_substr(trim($this->request->str('q')), 0, 80);
        if (mb_strlen($q) < 2) {
            return $this->json(['q' => $q, 'products' => [], 'categories' => [], 'total' => 0]);
        }
        $list = CatalogService::listing(['q' => $q], 6, 1);
        $products = array_map(fn (array $p) => [
            'title' => (string) $p['title'],
            'url' => route('product.show', ['slug' => $p['slug']]),
            'image' => !empty($p['main_image']) ? upload_url((string) $p['main_image']) : null,
            'price' => money($p['display_price']),
            'from' => (bool) $p['from_price'],
            'was' => $p['on_sale'] ? money($p['compare_price']) : null,
            'category' => (string) ($p['category_name'] ?? ''),
        ], $list->items);
        $needle = mb_strtolower($q);
        $cats = array_values(array_filter(CatalogService::categories(), fn ($c) => (int) $c['product_count'] > 0 && str_contains(mb_strtolower((string) $c['name']), $needle)));
        $categories = array_map(fn ($c) => ['name' => (string) $c['name'], 'url' => route('shop.category', ['slug' => $c['slug']]), 'count' => (int) $c['product_count']], array_slice($cats, 0, 3));
        return $this->json(['q' => $q, 'products' => $products, 'categories' => $categories, 'total' => $list->total,
            'all_url' => url('/shop', ['q' => $q])], 200)->header('Cache-Control', 'private, max-age=60');
    }

    public function index(): Response
    {
        $q = trim((string) $this->request->query('q', ''));
        if ($q !== '' && (int) $this->request->query('page', 1) <= 1) {
            \App\Services\Tracking\TrackingService::event('search', ['search_term' => mb_substr($q, 0, 100), 'items' => []]);
        }
        return $this->render([
            'heading' => $q !== '' ? __('shop.search_results', ['q' => $q]) : __('shop.title'),
            'intro' => $q !== '' ? null : __('shop.intro'),
            'eyebrow' => __('shop.eyebrow'),
            'action' => route('shop.index'),
            'canonical' => '/shop',
            'breadcrumbs' => [[__('nav.home'), '/'], [__('nav.shop'), null]],
        ]);
    }

    public function category(string $slug): Response
    {
        $category = CatalogService::categoryBySlug($slug);
        if ($category === null) {
            throw new HttpException(404);
        }
        return $this->render([
            'heading' => $category['name'],
            'intro' => $category['description'] ?: null,
            'eyebrow' => __('shop.category'),
            'seo_title' => $category['seo_title'] ?: $category['name'],
            'seo_description' => $category['seo_description'] ?: ($category['description'] ?: null),
            'action' => route('shop.category', ['slug' => $slug]),
            'canonical' => '/shop/category/' . $slug,
            'currentCategory' => $slug,
            'heroImage' => $category['image'],
            'breadcrumbs' => [[__('nav.home'), '/'], [__('nav.shop'), '/shop'], [$category['name'], null]],
        ], ['category' => $slug]);
    }

    public function bestSellers(): Response
    {
        return $this->render([
            'heading' => __('nav.best_sellers'),
            'intro' => __('shop.best_sellers_intro'),
            'eyebrow' => __('shop.eyebrow'),
            'action' => route('shop.best_sellers'),
            'canonical' => '/best-sellers',
            'breadcrumbs' => [[__('nav.home'), '/'], [__('nav.best_sellers'), null]],
        ], ['flag' => 'best_seller']);
    }

    public function newArrivals(): Response
    {
        return $this->render([
            'heading' => __('shop.new_arrivals'),
            'intro' => __('shop.new_arrivals_intro'),
            'eyebrow' => __('shop.eyebrow'),
            'action' => route('shop.new'),
            'canonical' => '/new-arrivals',
            'breadcrumbs' => [[__('nav.home'), '/'], [__('shop.new_arrivals'), null]],
        ], ['flag' => 'new']);
    }

    public function offers(): Response
    {
        return $this->render([
            'heading' => __('shop.offers'),
            'intro' => __('shop.offers_intro'),
            'eyebrow' => __('shop.eyebrow'),
            'action' => route('shop.offers'),
            'canonical' => '/offers',
            'breadcrumbs' => [[__('nav.home'), '/'], [__('shop.offers'), null]],
        ], ['flag' => 'promo']);
    }

    public function wallArt(): Response
    {
        return $this->universe('wall');
    }

    public function gifts(): Response
    {
        return $this->universe('gift');
    }

    public function laser(): Response
    {
        return $this->universe('laser');
    }

    /** Universes of the print shop: decorative wall art, personalised gifts, laser engraving & cutting. */
    private function universe(string $family): Response
    {
        $paths = ['wall' => '/wall-art', 'gift' => '/personalized-gifts', 'laser' => '/laser-engraving'];
        if (!isset($paths[$family])) {
            throw new \App\Core\HttpException(404);
        }
        return $this->render([
            'heading' => __('universe.' . $family . '_title'),
            'intro' => __('universe.' . $family . '_intro'),
            'eyebrow' => __('universe.eyebrow'),
            'action' => url(ltrim($paths[$family], '/')),
            'canonical' => $paths[$family],
            'breadcrumbs' => [[__('nav.home'), '/'], [__('universe.' . $family . '_title'), null]],
            'landing' => $family,
        ], ['family' => $family]);
    }

    /** "Cadeaux pour Maman…" */
    public function recipient(string $slug): Response
    {
        return $this->tagPage('recipient', 'for', $slug, '/gifts-for/');
    }

    /** "Cadeaux d'anniversaire…" */
    public function occasion(string $slug): Response
    {
        return $this->tagPage('occasion', 'occasion', $slug, '/occasion/');
    }

    /** v3.5 "Voir toute la sélection" of the Occasions menu: every occasion with products, with a picture. */
    public function occasions(): Response
    {
        return $this->tagIndex('occasion', 'shop.occasion', '/occasions');
    }

    /** v3.5 "Voir toute la sélection" of the "Cadeau pour qui ?" menu. */
    public function recipients(): Response
    {
        return $this->tagIndex('recipient', 'shop.recipient', '/gifts-for');
    }

    private function tagIndex(string $type, string $route, string $canonical): Response
    {
        $T = \App\Services\Catalog\Tags::class;
        $tags = array_values(array_filter($T::all($type), fn ($t) => $t['product_count'] > 0));
        $images = [];
        if ($tags !== []) {
            // one picture per tag: its most recent visible product that has one
            $rows = \App\Core\Database::instance()->fetchAll(
                'SELECT m.tag_id, p.main_image FROM product_tag_map m JOIN products p ON p.id = m.product_id
                 WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.main_image IS NOT NULL AND p.main_image <> \'\'
                   AND m.tag_id IN (' . implode(',', array_map(fn ($t) => (int) $t['id'], $tags)) . ')
                 ORDER BY p.id DESC'
            );
            foreach ($rows as $r) {
                $images[(int) $r['tag_id']] ??= (string) $r['main_image'];
            }
        }
        $title = __('gifts.all_' . $type . 's_title');
        $crumbs = [[__('nav.home'), '/'], [$title, null]];
        return $this->view('storefront/shop/tags', [
            'type' => $type,
            'route' => $route,
            'tags' => $tags,
            'images' => $images,
            'title' => $title,
            'intro' => __('gifts.all_' . $type . 's_intro'),
            'crumbs' => $crumbs,
            'seo' => SeoService::page($title, __('gifts.all_' . $type . 's_intro'), ['canonical' => $canonical, 'jsonLd' => [SeoService::breadcrumbs($crumbs)]]),
        ]);
    }

    private function tagPage(string $type, string $filterKey, string $slug, string $prefix): Response
    {
        $tag = \App\Services\Catalog\Tags::find($type, $slug);
        if ($tag === null) {
            throw new \App\Core\HttpException(404);
        }
        $label = \App\Services\Catalog\Tags::label($type, $tag);
        $title = $label !== $tag['name'] ? $label : __('gifts.' . $type . '_title', ['name' => $tag['name']]);
        return $this->render([
            'heading' => $title,
            'intro' => __('gifts.' . $type . '_intro', ['name' => mb_strtolower($tag['name'])]),
            'eyebrow' => __('universe.eyebrow'),
            'action' => url(ltrim($prefix . $slug, '/')),
            'canonical' => $prefix . $slug,
            'breadcrumbs' => [[__('nav.home'), '/'], [__('gifts.all_' . $type . 's_title'), $type === 'occasion' ? '/occasions' : '/gifts-for'], [$title, null]],
            'landing' => 'gift',
            'activeTag' => $tag,
            'occasionState' => $type === 'occasion' ? \App\Services\Catalog\Occasions::forSlug($slug) : null,
        ], [$filterKey => $slug]);
    }
}
