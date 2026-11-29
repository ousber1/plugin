<?php

declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\Controller;
use App\Core\Response;
use App\Services\SeoService;

/**
 * Home page. Its sections are arranged in the page builder (Apparence → Éditeur de pages); until the owner
 * publishes a layout, the default sections are shown. Every section is fed by real database content and is
 * hidden when empty (no invented products, reviews or statistics).
 */
final class HomeController extends Controller
{
    public function index(): Response
    {
        $data = ['layout' => \App\Services\PageBuilder\Pages::homeLayout()];
        $data['seo'] = SeoService::page('', null, [
            'canonical' => '/',
            'jsonLd' => [SeoService::organization(), [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => (string) setting('company_name', 'BERRADI WALL ART'),
                'url' => absolute_url('/'),
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => absolute_url('shop') . '?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ]],
        ]);
        return $this->view('storefront/home', $data);
    }
}
