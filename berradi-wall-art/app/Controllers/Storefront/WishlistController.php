<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\Sales\Wishlist;
use App\Services\SeoService;

/** Favourites and product comparison (storefront). */
final class WishlistController extends Controller
{
    public const COMPARE_MAX = 4;

    public function index(): Response
    {
        return $this->view('storefront/wishlist/index', [
            'items' => Wishlist::products(),
            'seo' => SeoService::page(__('wish.title'), __('wish.intro'), ['canonical' => '/wishlist', 'noindex' => true]),
        ]);
    }

    public function toggle(): Response
    {
        $id = $this->request->int('product_id');
        $in = Wishlist::toggle($id);
        if ($this->request->isAjax()) {
            return $this->json(['ok' => true, 'in' => $in, 'count' => Wishlist::count(), 'message' => __($in ? 'wish.added' : 'wish.removed')]);
        }
        $this->flash('success', __($in ? 'wish.added' : 'wish.removed'));
        return $this->back();
    }

    public function compare(): Response
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $this->request->str('ids'))), fn ($i) => $i > 0))), 0, self::COMPARE_MAX);
        $products = [];
        foreach (CatalogService::byIds($ids) as $row) {
            $p = CatalogService::product((string) $row['slug']);
            if ($p !== null) {
                $p['card'] = $row;
                $products[] = $p;
            }
        }
        return $this->view('storefront/wishlist/compare', [
            'products' => $products,
            'seo' => SeoService::page(__('wish.compare_title'), __('wish.compare_intro'), ['canonical' => '/compare', 'noindex' => true]),
        ]);
    }
}
