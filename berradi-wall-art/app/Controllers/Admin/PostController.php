<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Services\Auth;
use App\Services\Blog\Posts;

/** Blog articles (Contenu → Blog). */
final class PostController extends Controller
{
    public function index(): Response
    {
        return $this->view('admin/posts/index', [
            'rows' => Database::instance()->fetchAll('SELECT p.*, u.name AS author FROM posts p LEFT JOIN users u ON u.id = p.author_id ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC'),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(string $id): Response
    {
        $p = Database::instance()->fetch('SELECT * FROM posts WHERE id = ?', [(int) $id]);
        if ($p === null) {
            throw new HttpException(404);
        }
        return $this->form($p);
    }

    private function form(?array $p): Response
    {
        $db = Database::instance();
        $ar = [];
        if ($p !== null) {
            foreach ($db->fetchAll("SELECT field, value FROM translations WHERE entity_type = 'post' AND entity_id = ? AND locale = 'ar'", [(int) $p['id']]) as $t) {
                $ar[$t['field']] = $t['value'];
            }
        }
        return $this->view('admin/posts/form', [
            'p' => $p, 'ar' => $ar,
            'linked' => $p !== null ? Posts::productIds((int) $p['id']) : [],
            'products' => $db->fetchAll('SELECT id, title FROM products WHERE deleted_at IS NULL ORDER BY title'),
        ]);
    }

    public function save(?string $id = null): Response
    {
        $db = Database::instance();
        $existing = null;
        if ($id !== null) {
            $existing = $db->fetch('SELECT * FROM posts WHERE id = ?', [(int) $id]);
            if ($existing === null) {
                throw new HttpException(404);
            }
        }
        $d = $this->validate([
            'title' => 'required|max:191', 'slug' => ['nullable', 'max:150', 'regex:/^[a-z0-9-]*$/'], 'excerpt' => 'nullable|max:500', 'body' => 'required|max:60000',
            'category' => 'required|in:' . implode(',', Posts::CATEGORIES), 'status' => 'required|in:draft,published', 'published_at' => 'nullable|date',
            'seo_title' => 'nullable|max:191', 'seo_description' => 'nullable|max:320',
            'ar_title' => 'nullable|max:191', 'ar_excerpt' => 'nullable|max:500', 'ar_body' => 'nullable|max:60000',
        ], ['title' => __('blog.a_title'), 'body' => __('blog.a_body')]);
        $cover = $existing['cover_image'] ?? null;
        $file = $this->request->file('cover');
        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $cover = \App\Services\ImageUploadService::storePublic($file, 'blog', 1800);
            } catch (\App\Services\UploadException $e) {
                throw new ValidationException(['cover' => $e->getMessage()], $this->request->all());
            }
        }
        if ($this->request->bool('remove_cover')) {
            $cover = null;
        }
        $row = [
            'title' => trim((string) $d['title']), 'slug' => (string) ($d['slug'] ?? ''), 'excerpt' => $d['excerpt'] ?: null, 'body' => (string) $d['body'],
            'category' => $d['category'], 'status' => $d['status'],
            'published_at' => !empty($d['published_at']) ? date('Y-m-d H:i:s', (int) strtotime((string) $d['published_at'])) : ($existing['published_at'] ?? null),
            'cover_image' => $cover, 'seo_title' => $d['seo_title'] ?: null, 'seo_description' => $d['seo_description'] ?: null,
        ];
        $newId = Posts::save($id !== null ? (int) $id : null, $row,
            ['title' => $d['ar_title'] ?? null, 'excerpt' => $d['ar_excerpt'] ?? null, 'body' => $d['ar_body'] ?? null],
            array_map('intval', (array) $this->request->input('products', [])), isset(Auth::user()['id']) ? (int) Auth::user()['id'] : null);
        $this->flash('success', __($row['status'] === 'published' ? 'blog.published_ok' : 'blog.draft_ok'));
        return $this->redirectRoute('admin.posts.edit', ['id' => $newId]);
    }

    public function destroy(string $id): Response
    {
        Database::instance()->delete('posts', ['id' => (int) $id]);
        \App\Services\ActivityLogger::log('post.deleted', 'post', (int) $id);
        \App\Services\Seo\SitemapService::forget();
        $this->flash('success', __('blog.deleted'));
        return $this->redirectRoute('admin.posts.index');
    }

    /** Staff preview of a draft. */
    public function preview(string $id): Response
    {
        $slug = (string) Database::instance()->value('SELECT slug FROM posts WHERE id = ?', [(int) $id]);
        $post = $slug !== '' ? Posts::find($slug, true) : null;
        if ($post === null) {
            throw new HttpException(404);
        }
        return $this->view('storefront/blog/show', [
            'post' => $post + ['published_at' => $post['published_at'] ?? date('Y-m-d H:i:s')], 'html' => Posts::render((string) $post['body']),
            'products' => Posts::products((int) $post['id']), 'related' => [], 'crumbs' => [[__('blog.title'), '/blog'], [(string) $post['title'], null]],
            'seo' => \App\Services\SeoService::page((string) $post['title'], null, ['noindex' => true]),
        ]);
    }
}
