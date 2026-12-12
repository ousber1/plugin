<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\Catalog\GalleryWall;
use App\Services\SeoService;

/** "Composer mon mur": gallery wall composer. */
final class GalleryWallController extends Controller
{
    public function index(): Response
    {
        if (!(bool) setting('gallery_wall_enabled', false)) {
            throw new HttpException(404);
        }
        return $this->view('storefront/gallery_wall', [
            'artworks' => GalleryWall::artworks(),
            'layouts' => GalleryWall::LAYOUTS,
            'seo' => SeoService::page(__('gallery.title'), __('gallery.intro'), ['canonical' => '/gallery-wall']),
        ]);
    }

    public function add(): Response
    {
        if (!(bool) setting('gallery_wall_enabled', false)) {
            throw new HttpException(404);
        }
        $items = [];
        foreach ((array) $this->request->input('items', []) as $it) {
            if (is_array($it)) {
                $items[] = ['product_id' => (int) ($it['product_id'] ?? 0), 'variant_id' => (int) ($it['variant_id'] ?? 0)];
            }
        }
        $r = GalleryWall::addToCart($items);
        if ($r['added'] === 0) {
            $this->flash('danger', $r['errors'][0] ?? __('gallery.err_empty'));
            return $this->redirectRoute('gallery_wall');
        }
        $this->flash($r['errors'] === [] ? 'success' : 'warning', __('gallery.added', ['n' => $r['added']]) . ($r['errors'] !== [] ? ' ' . implode(' ', array_unique($r['errors'])) : ''));
        return $this->redirectRoute('cart.index');
    }
}
