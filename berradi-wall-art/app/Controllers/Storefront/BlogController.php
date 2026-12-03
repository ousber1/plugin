<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\Blog\Posts;
use App\Services\SeoService;

/** Blog ("Idées & conseils") and the inspiration gallery (photos sent by customers with their reviews). */
final class BlogController extends Controller
{
    public function index(): Response
    {
        $cat = $this->request->str('category');
        $cat = in_array($cat, Posts::CATEGORIES, true) ? $cat : null;
        $list = Posts::published($cat, max(1, $this->request->int('page', 1)));
        return $this->view('storefront/blog/index', [
            'list' => $list, 'category' => $cat,
            'seo' => SeoService::page(__('blog.title'), __('blog.intro'), ['canonical' => '/blog', 'noindex' => $cat !== null]),
        ]);
    }

    public function show(string $slug): Response
    {
        $post = Posts::find($slug);
        if ($post === null) {
            throw new HttpException(404);
        }
        Database::instance()->query('UPDATE posts SET views = views + 1 WHERE id = ?', [(int) $post['id']]);
        $crumbs = [[__('nav.home'), '/'], [__('blog.title'), '/blog'], [(string) $post['title'], null]];
        $ld = [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => mb_substr((string) $post['title'], 0, 110),
            'datePublished' => date('c', strtotime((string) $post['published_at'])), 'dateModified' => date('c', strtotime((string) ($post['updated_at'] ?? $post['published_at']))),
            'description' => (string) ($post['excerpt'] ?? ''), 'mainEntityOfPage' => absolute_url('blog/' . $post['slug']),
            'publisher' => ['@type' => 'Organization', 'name' => (string) setting('company_name', 'BERRADI WALL ART')],
        ] + ($post['cover_image'] ? ['image' => absolute_url('uploads/' . $post['cover_image'])] : []);
        return $this->view('storefront/blog/show', [
            'post' => $post, 'html' => Posts::render((string) $post['body']), 'products' => Posts::products((int) $post['id']),
            'related' => Posts::related($post), 'crumbs' => $crumbs,
            'seo' => SeoService::page((string) ($post['seo_title'] ?: $post['title']), (string) ($post['seo_description'] ?: $post['excerpt'] ?: ''), [
                'canonical' => '/blog/' . $post['slug'], 'type' => 'article', 'image' => $post['cover_image'] ?: null,
                'jsonLd' => [$ld, SeoService::breadcrumbs($crumbs)],
            ]),
        ]);
    }

    public function inspiration(): Response
    {
        $photos = Database::instance()->fetchAll(
            "SELECT r.id, r.author_name, r.author_city, r.rating, r.body, p.slug, p.title
             FROM reviews r JOIN products p ON p.id = r.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
             WHERE r.is_approved = 1 AND r.image_path IS NOT NULL ORDER BY r.is_featured DESC, r.created_at DESC LIMIT 60"
        );
        return $this->view('storefront/blog/inspiration', [
            'photos' => $photos,
            'posts' => Posts::published('inspiration')['items'],
            'seo' => SeoService::page(__('blog.insp_title'), __('blog.insp_intro'), ['canonical' => '/inspiration']),
        ]);
    }
}
