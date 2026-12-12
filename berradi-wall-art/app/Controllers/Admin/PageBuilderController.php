<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Storefront\PageController;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Translator;
use App\Core\View;
use App\Services\ActivityLogger;
use App\Services\CatalogService;
use App\Services\ImageUploadService;
use App\Services\PageBuilder\Blocks;
use App\Services\PageBuilder\Layout;
use App\Services\PageBuilder\Pages;
use App\Services\Seo\SitemapService;
use App\Services\UploadException;

/**
 * Page builder (Apparence → Éditeur de pages): home page, product page templates and landing pages.
 * The editor works on a draft (saved automatically), shows a live preview and publishes with a revision.
 */
final class PageBuilderController extends Controller
{
    public function index(): Response
    {
        return $this->view('admin/pages/index', [
            'title' => __('pb.title'),
            'pages' => Pages::list(),
            'hasHome' => Database::instance()->value("SELECT id FROM pages WHERE kind = 'home'") !== null,
            'targets' => $this->targetLabels(),
        ]);
    }

    public function create(): Response
    {
        $kind = in_array($this->request->query('kind'), ['home', 'product', 'landing'], true) ? (string) $this->request->query('kind') : 'landing';
        return $this->view('admin/pages/form', $this->formData(['kind' => $kind, 'target' => 'all', 'noindex' => 0, 'show_in_footer' => 0]));
    }

    public function store(): Response
    {
        $data = $this->validated(null);
        try {
            $id = Pages::create($data, $this->request->str('starter', 'blank'), $this->userId());
        } catch (\DomainException $e) {
            $this->flash('danger', $e->getMessage());
            return $this->redirectRoute('admin.pages.index');
        }
        ActivityLogger::log('page.create', 'page', $id, null, ['title' => $data['title']]);
        return $this->redirectRoute('admin.pages.edit', ['id' => $id]);
    }

    public function settings(string $id): Response
    {
        return $this->view('admin/pages/form', $this->formData($this->page($id)));
    }

    public function update(string $id): Response
    {
        $page = $this->page($id);
        $data = $this->validated($page);
        Pages::updateSettings((int) $page['id'], $data, $this->userId());
        SitemapService::forget();
        ActivityLogger::log('page.settings', 'page', (int) $page['id']);
        $this->flash('success', __('pb.saved'));
        return $this->redirectRoute('admin.pages.settings', ['id' => (int) $page['id']]);
    }

    public function edit(string $id): Response
    {
        $page = $this->page($id);
        $context = Pages::context($page);
        \App\Services\Csp::allowSelf('frame-src'); // the live preview is a page of this site
        $categories = Database::instance()->fetchAll('SELECT id, name, parent_id FROM categories ORDER BY sort_order, name');
        $picked = [];
        foreach (Pages::draftLayout($page)['sections'] as $s) {
            foreach ((array) ($s['data']['product_ids'] ?? []) as $pid) {
                $picked[] = (int) $pid;
            }
        }
        return $this->view('admin/pages/editor', [
            'title' => __('pb.edit_title', ['title' => $page['title']]),
            'page' => $page,
            'config' => [
                'page' => ['id' => (int) $page['id'], 'kind' => $page['kind'], 'title' => $page['title'], 'published' => (int) $page['is_published'] === 1,
                    'publishedAt' => $page['published_at'] ? format_date((string) $page['published_at'], true) : null],
                'context' => $context,
                'layout' => Pages::draftLayout($page),
                'blocks' => Blocks::clientConfig($context),
                'categories' => array_map(fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'child' => $c['parent_id'] !== null], $categories),
                'pickedProducts' => $this->productLookup($picked),
                'urls' => [
                    'draft' => route('admin.pages.draft', ['id' => $page['id']]),
                    'publish' => route('admin.pages.publish', ['id' => $page['id']]),
                    'preview' => route('admin.pages.preview', ['id' => $page['id']]),
                    'revisions' => route('admin.pages.revisions', ['id' => $page['id']]),
                    'restore' => route('admin.pages.restore', ['id' => $page['id'], 'revision' => 0]),
                    'upload' => route('admin.pages.upload'),
                    'uploads' => rtrim(url('uploads'), '/') . '/',
                    'lookup' => route('admin.pages.lookup'),
                    'settings' => route('admin.pages.settings', ['id' => $page['id']]),
                    'back' => route('admin.pages.index'),
                    'live' => $this->liveUrl($page),
                ],
                'i18n' => Translator::all('pb'),
                'csrf' => csrf_token(),
                'rtl' => is_rtl(),
            ],
        ]);
    }

    /** Autosave of the draft (JSON). */
    public function draft(string $id): Response
    {
        $page = $this->page($id);
        $raw = $this->request->input('layout');
        if (!is_array($raw)) {
            return $this->json(['ok' => false, 'message' => __('pb.err_invalid')], 422);
        }
        try {
            $layout = Pages::saveDraft($page, $raw, $this->userId());
        } catch (\DomainException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        return $this->json(['ok' => true, 'layout' => $layout, 'savedAt' => date('H:i:s')]);
    }

    public function publish(string $id): Response
    {
        $page = $this->page($id);
        $raw = $this->request->input('layout');
        try {
            if (is_array($raw)) {
                Pages::saveDraft($page, $raw, $this->userId());
                $page = $this->page($id);
            }
            Pages::publish($page, $this->userId(), mb_substr($this->request->str('label'), 0, 120) ?: null);
        } catch (\DomainException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        SitemapService::forget();
        ActivityLogger::log('page.publish', 'page', (int) $page['id'], null, ['title' => $page['title']]);
        if (!$this->wantsJson()) {
            $this->flash('success', __('pb.published'));
            return $this->redirectRoute('admin.pages.index');
        }
        return $this->json(['ok' => true, 'message' => __('pb.published'), 'publishedAt' => format_date(date('Y-m-d H:i:s'), true)]);
    }

    public function unpublish(string $id): Response
    {
        $page = $this->page($id);
        Pages::unpublish($page, $this->userId());
        SitemapService::forget();
        ActivityLogger::log('page.unpublish', 'page', (int) $page['id']);
        $this->flash('success', __('pb.unpublished'));
        return $this->redirectRoute('admin.pages.index');
    }

    public function duplicate(string $id): Response
    {
        $page = $this->page($id);
        $newId = Pages::duplicate($page, $this->userId());
        ActivityLogger::log('page.duplicate', 'page', $newId, null, ['from' => (int) $page['id']]);
        $this->flash('success', __('pb.duplicated'));
        return $this->redirectRoute('admin.pages.settings', ['id' => $newId]);
    }

    public function destroy(string $id): Response
    {
        $page = $this->page($id);
        Pages::delete($page);
        SitemapService::forget();
        ActivityLogger::log('page.delete', 'page', (int) $page['id'], null, ['title' => $page['title']]);
        $this->flash('success', __('pb.deleted'));
        return $this->redirectRoute('admin.pages.index');
    }

    public function revisions(string $id): Response
    {
        $page = $this->page($id);
        return $this->json(['ok' => true, 'revisions' => array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'label' => (string) ($r['label'] ?? ''),
            'date' => format_date((string) $r['created_at'], true),
            'user' => (string) ($r['user_name'] ?? ''),
        ], Pages::revisions((int) $page['id']))]);
    }

    public function restore(string $id, string $revision): Response
    {
        $page = $this->page($id);
        $layout = Pages::restore($page, (int) $revision, $this->userId());
        if ($layout === null) {
            return $this->json(['ok' => false, 'message' => __('pb.err_invalid')], 404);
        }
        ActivityLogger::log('page.restore', 'page', (int) $page['id'], null, ['revision' => (int) $revision]);
        return $this->json(['ok' => true, 'layout' => $layout, 'message' => __('pb.restored')]);
    }

    /** Draft preview in the storefront design (staff only, never indexed, no tracking). */
    public function preview(string $id): Response
    {
        $page = $this->page($id);
        $lang = (string) $this->request->query('pl', '');
        if (in_array($lang, Translator::SUPPORTED, true)) {
            Translator::setLocale($lang);
            View::share('locale', Translator::locale());
            View::share('dir', Translator::dir());
        }
        $layout = Layout::sanitize(Pages::draftLayout($page), Pages::context($page));
        $seo = ['title' => __('pb.preview') . ' · ' . $page['title'], 'noindex' => true];
        if ($page['kind'] === 'home') {
            $html = View::make('storefront/home', ['layout' => $layout, 'pagePreview' => true, 'seo' => \App\Services\SeoService::page(__('pb.preview'), null, ['noindex' => true])]);
        } elseif ($page['kind'] === 'landing') {
            $data = PageController::landingData($page, $layout);
            $data['seo']['noindex'] = true;
            $html = View::make('storefront/pages/landing', $data + ['pagePreview' => true]);
        } else {
            $product = $this->sampleProduct($page);
            if ($product === null) {
                return Response::html(View::make('admin/pages/no_product', ['title' => $seo['title']]));
            }
            $html = View::make('storefront/product/show', [
                'product' => $product,
                'related' => CatalogService::related($product, 4),
                'crumbs' => [[__('nav.home'), '/'], [$product['title'], null]],
                'pageLayout' => $layout,
                'pagePreview' => true,
                'seo' => \App\Services\SeoService::page((string) $product['title'], null, ['noindex' => true]),
            ]);
        }
        return Response::html($html)->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }

    /** Image upload from the editor (public images: banners, page visuals; never customer photos). */
    public function upload(): Response
    {
        $file = $this->request->file('image');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $this->json(['ok' => false, 'message' => __('pb.err_no_file')], 422);
        }
        try {
            $path = ImageUploadService::storePublic($file, 'pages', 2400);
        } catch (UploadException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        return $this->json(['ok' => true, 'path' => $path, 'url' => upload_url($path)]);
    }

    /** Product search for the "chosen products" field. */
    public function lookup(): Response
    {
        $q = trim((string) $this->request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->json(['ok' => true, 'items' => []]);
        }
        $like = '%' . addcslashes(mb_substr($q, 0, 80), '%_\\') . '%';
        $rows = Database::instance()->fetchAll(
            'SELECT id FROM products WHERE deleted_at IS NULL AND (title LIKE ? OR sku LIKE ?) ORDER BY is_active DESC, title LIMIT 15',
            [$like, $like]
        );
        return $this->json(['ok' => true, 'items' => $this->productLookup(array_map(fn ($r) => (int) $r['id'], $rows))]);
    }

    // ------------------------------------------------------------------ helpers

    /** @param list<int> $ids @return list<array{id:int,title:string,image:string,active:bool}> */
    private function productLookup(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $rows = Database::instance()->fetchAll(
            'SELECT id, title, sku, main_image, is_active FROM products WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'
            . ' ORDER BY FIELD(id, ' . implode(',', array_map('intval', $ids)) . ')'
        );
        return array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'title' => (string) $r['title'] . ($r['sku'] ? ' · ' . $r['sku'] : ''),
            'image' => $r['main_image'] ? upload_url((string) $r['main_image']) : '',
            'active' => (int) $r['is_active'] === 1,
        ], $rows);
    }

    /** A product the template applies to, for the preview (?product=ID to choose another one). */
    private function sampleProduct(array $page): ?array
    {
        $db = Database::instance();
        $want = (int) $this->request->query('product', 0);
        [$kind, $value] = array_pad(explode(':', (string) $page['target'], 2), 2, '');
        $id = $want > 0 ? $want : match ($kind) {
            'product' => (int) $value,
            'category' => (int) $db->value('SELECT id FROM products WHERE category_id = ? AND is_active = 1 AND deleted_at IS NULL ORDER BY id LIMIT 1', [(int) $value]),
            'family' => (int) ($db->value(
                "SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL AND product_type IN ('"
                . implode("','", \App\Services\Catalog\ProductFamily::FAMILIES[$value] ?? ['none']) . "') ORDER BY id LIMIT 1"
            ) ?? 0),
            default => 0,
        };
        if ($id <= 0) {
            $id = (int) ($db->value('SELECT id FROM products WHERE is_active = 1 AND deleted_at IS NULL ORDER BY is_best_seller DESC, id LIMIT 1') ?? 0);
        }
        $slug = $id > 0 ? $db->value('SELECT slug FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL', [$id]) : null;
        return is_string($slug) ? CatalogService::product($slug) : null;
    }

    private function liveUrl(array $page): string
    {
        return match ($page['kind']) {
            'home' => route('home'),
            'landing' => url('p/' . $page['slug']),
            default => route('shop.index'),
        };
    }

    /** @return array<string,mixed> */
    private function page(string $id): array
    {
        $page = Pages::find((int) $id);
        if ($page === null) {
            throw new HttpException(404);
        }
        return $page;
    }

    private function userId(): ?int
    {
        $u = auth_user();
        return $u ? (int) $u['id'] : null;
    }

    private function wantsJson(): bool
    {
        return str_contains((string) $this->request->header('Accept', ''), 'application/json');
    }

    /** @return array<string,mixed> */
    private function validated(?array $page): array
    {
        $kind = $page['kind'] ?? (in_array($this->request->input('kind'), ['home', 'product', 'landing'], true) ? (string) $this->request->input('kind') : 'landing');
        $rules = [
            'title' => 'required|max:190',
            'title_ar' => 'nullable|max:190',
            'seo_title' => 'nullable|max:190',
            'seo_title_ar' => 'nullable|max:190',
            'seo_description' => 'nullable|max:320',
            'seo_description_ar' => 'nullable|max:320',
        ];
        if ($kind === 'landing') {
            $rules['slug'] = ['nullable', 'max:160', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'];
        }
        $d = $this->validate($rules, ['title' => __('pb.page_title'), 'slug' => __('pb.slug')]);
        $d['kind'] = $kind;
        $d['noindex'] = $this->request->bool('noindex');
        $d['show_in_footer'] = $this->request->bool('show_in_footer');
        if ($kind === 'landing') {
            $slug = (string) ($d['slug'] ?? '');
            $taken = $slug !== '' && Database::instance()->value('SELECT id FROM pages WHERE slug = ? AND id <> ?', [$slug, (int) ($page['id'] ?? 0)]) !== null;
            if ($taken) {
                throw new \App\Core\ValidationException(['slug' => __('pb.err_slug_taken')], $this->request->all());
            }
            $d['slug'] = $slug !== '' ? $slug : Pages::slugify((string) $d['title'], isset($page['id']) ? (int) $page['id'] : null);
        }
        if ($kind === 'product') {
            $t = $this->request->str('target', 'all');
            $d['target'] = $this->validTarget($t === 'product' ? 'product:' . $this->request->int('target_product') : $t);
        }
        return $d;
    }

    private function validTarget(string $t): string
    {
        if ($t === 'all' || preg_match('/^family:(wall|gift|laser)$/', $t)) {
            return $t;
        }
        $db = Database::instance();
        if (preg_match('/^category:(\d+)$/', $t, $m) && $db->value('SELECT id FROM categories WHERE id = ?', [(int) $m[1]]) !== null) {
            return $t;
        }
        if (preg_match('/^product:(\d+)$/', $t, $m) && $db->value('SELECT id FROM products WHERE id = ? AND deleted_at IS NULL', [(int) $m[1]]) !== null) {
            return $t;
        }
        throw new \App\Core\ValidationException(['target' => __('pb.err_target')], $this->request->all());
    }

    /** @return array<string,string> target => label */
    private function targetLabels(): array
    {
        $db = Database::instance();
        $out = ['all' => __('pb.target_all')];
        foreach (['wall', 'gift', 'laser'] as $f) {
            $out['family:' . $f] = __('pb.target_family', ['name' => __('universe.nav_' . $f)]);
        }
        foreach ($db->fetchAll('SELECT id, name FROM categories ORDER BY sort_order, name') as $c) {
            $out['category:' . $c['id']] = __('pb.target_category', ['name' => $c['name']]);
        }
        foreach ($db->fetchAll("SELECT DISTINCT p.id, p.title FROM pages g JOIN products p ON g.target = CONCAT('product:', p.id) WHERE g.kind = 'product'") as $p) {
            $out['product:' . $p['id']] = __('pb.target_product', ['name' => $p['title']]);
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function formData(array $page): array
    {
        $productId = preg_match('/^product:(\d+)$/', (string) ($page['target'] ?? ''), $m) ? (int) $m[1] : 0;
        return [
            'title' => isset($page['id']) ? __('pb.settings_title', ['title' => $page['title']]) : __('pb.new_' . $page['kind']),
            'page' => $page,
            'targets' => $this->targetLabels(),
            'targetProduct' => $productId > 0 ? ($this->productLookup([$productId])[0] ?? null) : null,
            'starters' => Pages::STARTERS,
            'hasHome' => Database::instance()->value("SELECT id FROM pages WHERE kind = 'home'") !== null,
        ];
    }
}
