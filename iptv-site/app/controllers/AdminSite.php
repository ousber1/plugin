<?php
declare(strict_types=1);

namespace App\Controllers;

use App\{Auth, Audit, Builder, Csrf, DB, Media, Seo, View};

/** Admin: page builder, media library and promo codes. */
final class AdminSite
{
    private const RESERVED = ['admin', 'account', 'login', 'register', 'logout', 'forgot', 'reset', 'checkout', 'order', 'pricing', 'features', 'devices', 'faq', 'about', 'contact', 'terms', 'privacy', 'refund-policy', 'blog', 'sitemap', 'robots', 'webhook', 'install', 'assets', 'uploads', 'app', 'storage', 'a', 'btcpay-connect', 'home', 'cron'];

    private static function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        exit(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private static function page(string $id): array
    {
        $p = DB::one('SELECT * FROM pages WHERE id = ?', [(int) $id]);
        if (!$p) {
            flash('error', 'Page not found.');
            redirect('admin/pages');
        }
        return $p;
    }

    private static function slug(string $s): string
    {
        $s = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
        return substr($s, 0, 100);
    }

    // ------------------------------------------------------------------ pages

    public static function pages(): void
    {
        Admin::render('pages', 'pages', ['rows' => DB::all('SELECT id, slug, title, status, is_home, noindex, updated_at, draft IS NOT NULL has_draft FROM pages ORDER BY is_home DESC, title')]);
    }

    public static function pagesAction(): void
    {
        $u  = Auth::requireAdmin();
        $do = post('do');
        if ($do === 'create') {
            $title = mb_substr(trim(post('title')), 0, 190);
            $slug  = self::slug(post('slug') ?: $title);
            if ($title === '' || $slug === '' || in_array($slug, self::RESERVED, true) || DB::val('SELECT id FROM pages WHERE slug = ?', [$slug])) {
                flash('error', 'Choose a title and a web address that is not already used (reserved: ' . implode(', ', array_slice(self::RESERVED, 0, 12)) . '…).');
                redirect('admin/pages');
            }
            $tpl = post('template');
            if ($tpl === 'home') {
                $sections = Builder::homeTemplate();
            } elseif ($tpl === 'landing') {
                $sections = [Builder::newSection('hero', ['title' => $title, 'height' => 'auto', 'subtitle' => 'Describe this page in one sentence.', 'stats' => [], 'scroll_hint' => false]), Builder::newSection('features'), Builder::newSection('plans', ['anchor' => 'plans']), Builder::newSection('faq'), Builder::newSection('cta')];
            } else {
                $sections = [Builder::newSection('text', ['title' => $title, 'body' => 'Start writing here.'])];
            }
            $id = DB::insert('pages', ['slug' => $slug, 'title' => $title, 'sections' => json_encode($sections), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('page_created', $slug);
            redirect('admin/pages/' . $id . '/edit');
        }
        $p = self::page(post('id'));
        if ($do === 'duplicate') {
            $slug = self::slug($p['slug'] . '-copy');
            while (DB::val('SELECT id FROM pages WHERE slug = ?', [$slug])) {
                $slug .= '-' . random_int(2, 99);
            }
            DB::insert('pages', ['slug' => $slug, 'title' => $p['title'] . ' (copy)', 'seo_title' => $p['seo_title'], 'seo_description' => $p['seo_description'], 'sections' => $p['draft'] ?? $p['sections'], 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            flash('success', 'Page duplicated as a draft.');
        } elseif ($do === 'home') {
            DB::q('UPDATE pages SET is_home = 0');
            DB::update('pages', ['is_home' => 1, 'status' => 'published', 'updated_at' => now()], 'id = ?', [$p['id']]);
            Audit::log('page_set_home', $p['slug']);
            flash('success', '“' . $p['title'] . '” is now your home page.');
        } elseif ($do === 'unpublish' && !$p['is_home']) {
            DB::update('pages', ['status' => 'draft', 'updated_at' => now()], 'id = ?', [$p['id']]);
            flash('success', 'Page unpublished.');
        } elseif ($do === 'delete') {
            if ($p['is_home']) {
                flash('error', 'Choose another home page before deleting this one.');
            } else {
                DB::q('DELETE FROM pages WHERE id = ?', [$p['id']]);
                DB::q('DELETE FROM page_revisions WHERE page_id = ?', [$p['id']]);
                Audit::log('page_deleted', $p['slug'], [], (int) $u['id']);
                flash('success', 'Page deleted.');
            }
        }
        redirect('admin/pages');
    }

    public static function edit(string $id): void
    {
        $u = Auth::requireAdmin();
        $p = self::page($id);
        Seo::noindex('Edit ' . $p['title']);
        $types = [];
        foreach (Builder::types() as $k => $t) {
            $types[$k] = $t + ['defaults' => array_replace(Builder::blank($k), Builder::defaults($k))];
        }
        $media = array_map([Media::class, 'json'], DB::all('SELECT * FROM media ORDER BY id DESC LIMIT 200'));
        View::render('admin/builder', [
            'user'      => $u,
            'page'      => $p,
            'boot'      => [
                'page'     => ['id' => (int) $p['id'], 'title' => $p['title'], 'slug' => $p['slug'], 'is_home' => (bool) $p['is_home'], 'status' => $p['status'], 'seo_title' => $p['seo_title'], 'seo_description' => $p['seo_description'], 'og_image' => $p['og_image'], 'noindex' => (bool) $p['noindex']],
                'sections' => json_decode((string) ($p['draft'] ?? $p['sections']), true) ?: [],
                'hasDraft' => $p['draft'] !== null,
                'types'    => $types,
                'style'    => Builder::styleFields(),
                'icons'    => Builder::ICONS,
                'media'    => $media,
                'revisions'=> DB::all('SELECT id, note, created_at FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 20', [$p['id']]),
                'urls'     => ['save' => url('admin/pages/' . $p['id'] . '/save'), 'preview' => url('admin/pages/' . $p['id'] . '/preview'), 'restore' => url('admin/pages/' . $p['id'] . '/restore'), 'upload' => url('admin/media/upload'), 'view' => $p['is_home'] ? url('') : url($p['slug']), 'back' => url('admin/pages'), 'base' => url('')],
                'csrf'     => Csrf::token(),
            ],
        ], '');
    }

    /** Live preview of unsaved sections, rendered with the real site layout. */
    public static function preview(string $id): void
    {
        Auth::requireAdmin();
        $p        = self::page($id);
        $sections = Builder::sanitize(json_decode((string) ($_POST['sections'] ?? '[]'), true));
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        Seo::set(($p['seo_title'] ?: $p['title']) . ' (preview)', '', ['robots' => 'noindex,nofollow']);
        Pages::renderPage($p, $sections, true);
    }

    public static function save(string $id): void
    {
        $u    = Auth::requireAdmin();
        $p    = DB::one('SELECT * FROM pages WHERE id = ?', [(int) $id]);
        $body = json_decode((string) file_get_contents('php://input'), true);
        if (!$p || !is_array($body)) {
            self::json(['error' => 'Invalid request.'], 400);
        }
        $sections = Builder::sanitize($body['sections'] ?? []);
        $json     = json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $meta     = (array) ($body['page'] ?? []);
        $upd      = ['updated_at' => now()];
        $title    = mb_substr(trim((string) ($meta['title'] ?? $p['title'])), 0, 190);
        if ($title !== '') {
            $upd['title'] = $title;
        }
        if (!$p['is_home'] && isset($meta['slug'])) {
            $slug = self::slug((string) $meta['slug']);
            if ($slug === '' || in_array($slug, self::RESERVED, true) || DB::val('SELECT id FROM pages WHERE slug = ? AND id <> ?', [$slug, $p['id']])) {
                self::json(['error' => 'That web address is already used or reserved. Choose another.'], 422);
            }
            $upd['slug'] = $slug;
        }
        $upd['seo_title']       = mb_substr(trim((string) ($meta['seo_title'] ?? '')), 0, 190);
        $upd['seo_description'] = mb_substr(trim((string) ($meta['seo_description'] ?? '')), 0, 320);
        $upd['og_image']        = Builder::safeImage((string) ($meta['og_image'] ?? ''));
        $upd['noindex']         = !empty($meta['noindex']) ? 1 : 0;
        if (!empty($body['publish'])) {
            if ($p['sections'] && $p['sections'] !== $json) {
                DB::insert('page_revisions', ['page_id' => $p['id'], 'sections' => $p['sections'], 'user_id' => $u['id'], 'note' => 'Before publish', 'created_at' => now()]);
                $old = DB::all('SELECT id FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 100 OFFSET 30', [$p['id']]);
                foreach ($old as $o) {
                    DB::q('DELETE FROM page_revisions WHERE id = ?', [$o['id']]);
                }
            }
            $upd += ['sections' => $json, 'draft' => null, 'status' => 'published'];
            Audit::log('page_published', $upd['slug'] ?? $p['slug'], [], (int) $u['id']);
            \App\SearchEngines::queue($p['is_home'] ? '/' : '/' . ($upd['slug'] ?? $p['slug']));
        } else {
            $upd['draft'] = $json;
        }
        DB::update('pages', $upd, 'id = ?', [$p['id']]);
        $np = DB::one('SELECT * FROM pages WHERE id = ?', [$p['id']]);
        self::json(['ok' => true, 'published' => !empty($body['publish']), 'status' => $np['status'], 'slug' => $np['slug'], 'view' => $np['is_home'] ? url('') : url($np['slug']),
            'revisions' => DB::all('SELECT id, note, created_at FROM page_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 20', [$p['id']])]);
    }

    public static function restore(string $id): void
    {
        Auth::requireAdmin();
        $r = DB::one('SELECT sections FROM page_revisions WHERE id = ? AND page_id = ?', [(int) ($_POST['rev'] ?? 0), (int) $id]);
        if (!$r) {
            self::json(['error' => 'Revision not found.'], 404);
        }
        self::json(['sections' => json_decode($r['sections'], true) ?: []]);
    }

    // ------------------------------------------------------------------ media

    public static function media(): void
    {
        Admin::render('media', 'media', ['rows' => DB::all('SELECT * FROM media ORDER BY id DESC LIMIT 300')]);
    }

    public static function mediaUpload(): void
    {
        Auth::requireAdmin();
        $files = $_FILES['file'] ?? null;
        $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $done = [];
        $err  = '';
        if ($files && is_array($files['name'])) {
            foreach (array_keys($files['name']) as $i) {
                $r = Media::store(['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]]);
                is_array($r) ? $done[] = Media::json($r) : $err = $r;
            }
        } elseif ($files) {
            $r = Media::store($files, post('alt'));
            is_array($r) ? $done[] = Media::json($r) : $err = $r;
        } else {
            $err = 'Choose an image to upload.';
        }
        if ($wantsJson) {
            self::json($done ? ['items' => $done, 'error' => $err ?: null] : ['error' => $err], $done ? 200 : 422);
        }
        $done ? flash('success', count($done) . ' image(s) uploaded.' . ($err ? ' Some files were skipped: ' . $err : '')) : flash('error', $err);
        redirect('admin/media');
    }

    public static function mediaDelete(): void
    {
        Auth::requireAdmin();
        Media::delete((int) post('id')) ? flash('success', 'Image deleted.') : flash('error', 'Image not found.');
        redirect('admin/media');
    }

    // ------------------------------------------------------------------ coupons

    public static function coupons(): void
    {
        Admin::render('coupons', 'coupons', [
            'rows'  => DB::all('SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.coupon_code = c.code AND o.status = \'paid\') paid, (SELECT COALESCE(SUM(o.discount),0) FROM orders o WHERE o.coupon_code = c.code AND o.status = \'paid\') given FROM coupons c ORDER BY c.id DESC'),
            'plans' => DB::all('SELECT id, name FROM plans ORDER BY sort, months'),
            'edit'  => query('edit') !== '' ? DB::one('SELECT * FROM coupons WHERE id = ?', [(int) query('edit')]) : null,
        ]);
    }

    public static function couponSave(): void
    {
        Auth::requireAdmin();
        $id = (int) post('id');
        if (post('do') === 'delete') {
            DB::q('DELETE FROM coupons WHERE id = ?', [$id]);
            Audit::log('coupon_deleted', (string) $id);
            flash('success', 'Promo code deleted.');
            redirect('admin/coupons');
        }
        if (post('do') === 'toggle') {
            DB::q('UPDATE coupons SET active = 1 - active WHERE id = ?', [$id]);
            redirect('admin/coupons');
        }
        $code = strtoupper(trim(post('code')));
        $type = post('type') === 'fixed' ? 'fixed' : 'percent';
        $val  = round((float) post('value'), 2);
        if (!preg_match('/^[A-Z0-9_-]{2,40}$/', $code) || $val <= 0 || ($type === 'percent' && $val > 90)) {
            flash('error', 'Use 2–40 letters, numbers, - or _ for the code, and a value above 0 (percent up to 90).');
            redirect('admin/coupons' . ($id ? '?edit=' . $id : ''));
        }
        if (DB::val('SELECT id FROM coupons WHERE code = ? AND id <> ?', [$code, $id])) {
            flash('error', 'That code already exists.');
            redirect('admin/coupons');
        }
        $date = static fn(string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $plans = array_map('intval', (array) ($_POST['plan_ids'] ?? []));
        $data = [
            'code' => $code, 'type' => $type, 'value' => $val,
            'max_uses' => post('max_uses') !== '' ? max(1, (int) post('max_uses')) : null,
            'once_per_user' => post('once_per_user') ? 1 : 0, 'new_only' => post('new_only') ? 1 : 0,
            'plan_ids' => implode(',', array_filter($plans)),
            'starts_at' => ($d = $date(post('starts_at'))) ? $d . ' 00:00:00' : null,
            'ends_at' => ($d = $date(post('ends_at'))) ? $d . ' 23:59:59' : null,
            'active' => post('active') ? 1 : 0, 'note' => mb_substr(post('note'), 0, 190),
        ];
        if ($id) {
            DB::update('coupons', $data, 'id = ?', [$id]);
        } else {
            DB::insert('coupons', $data + ['created_at' => now()]);
        }
        Audit::log('coupon_saved', $code);
        flash('success', 'Promo code ' . $code . ' saved.');
        redirect('admin/coupons');
    }
}
