<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Response;
use App\Services\System\Optimizer;

/**
 * Système → Optimisation: speed & catalogue health score, one-click fixes.
 */
final class OptimizeController extends Controller
{
    public function index(): Response
    {
        $server = Optimizer::serverChecks();
        $catalogue = Optimizer::catalogueChecks();
        return $this->view('admin/optimize', [
            'title' => __('admin2.optimize_title'),
            'server' => $server,
            'catalogue' => $catalogue,
            'score' => Optimizer::score($server, $catalogue),
        ]);
    }

    public function run(): Response
    {
        $action = $this->request->str('action');
        $message = match ($action) {
            'optimize_images' => (function (): string {
                $r = Optimizer::optimizeImages();
                return __('admin2.done_images', ['n' => $r['files'], 'kb' => number_format($r['saved'] / 1024, 0, ',', ' '), 'left' => $r['left']]);
            })(),
            'make_webp' => (function (): string {
                try {
                    $r = Optimizer::makeWebp();
                } catch (\RuntimeException $e) {
                    return $e->getMessage();
                }
                return __('admin2.done_webp', ['n' => $r['files'], 'left' => $r['left']]);
            })(),
            'webp_off' => (function (): string {
                \App\Services\SettingsService::set('images_webp', '0', 'performance', 'bool');
                return __('admin2.done_webp_off');
            })(),
            'clear_cache' => __('admin2.done_cache', ['n' => Optimizer::clearCaches()]),
            'optimize_db' => __('admin2.done_db', ['n' => Optimizer::optimizeDatabase()]),
            'fill_alt' => __('admin2.done_alt', ['n' => Optimizer::fillAlt()]),
            'fill_seo' => __('admin2.done_seo', ['n' => Optimizer::fillSeo()]),
            'cleanup' => __('admin2.done_cleanup', ['n' => array_sum(Optimizer::cleanup())]),
            default => null,
        };
        if ($message === null) {
            $this->flash('danger', __('admin2.unknown_action'));
        } else {
            $this->flash('success', $message);
        }
        return $this->redirectRoute('admin.optimize');
    }
}
