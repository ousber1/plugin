<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\ValidationException;
use App\Helpers\Money;
use App\Services\ActivityLogger;
use App\Services\Admin\ProductExtras;
use App\Services\Catalog\ProductTemplates;

/**
 * Gifts & laser products in the back office: template library, personalisation fields, quantity price breaks,
 * bill of materials and option variants (Colour × Size…).
 */
final class ProductExtrasController extends Controller
{
    /** @return array<string,mixed> */
    private function product(string $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if ($p === null) {
            throw new HttpException(404);
        }
        return $p;
    }

    private function toTab(array $p, string $tab): Response
    {
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#' . $tab);
    }

    public function templates(): Response
    {
        $db = Database::instance();
        $existing = array_column($db->fetchAll('SELECT sku FROM products WHERE deleted_at IS NULL'), 'sku');
        return $this->view('admin/products/templates', ['templates' => ProductTemplates::all(), 'existing' => $existing]);
    }

    /** One click: the "cadeaux photo" catalogue (categories, products, home page draft). */
    public function installCatalog(): Response
    {
        $scope = $this->request->str('scope', 'priority');
        if (!in_array($scope, \App\Services\Catalog\PhotoGiftShop::SCOPES, true)) {
            throw new HttpException(422);
        }
        $user = auth_user();
        $r = \App\Services\Catalog\PhotoGiftShop::install($scope, $this->request->bool('home'), $user ? (int) $user['id'] : null);
        $msg = __('templates.installed', ['n' => $r['created'], 'skipped' => $r['skipped']]);
        if ($r['home'] !== null) {
            $msg .= ' ' . __('templates.home_ready');
        } elseif ($r['landing'] !== null) {
            $msg .= ' ' . __('templates.landing_ready');
        }
        $this->flash('success', $msg);
        return $this->redirect(route('admin.products.index') . '?status=inactive');
    }

    public function createFromTemplate(): Response
    {
        $key = $this->request->str('template');
        if (!isset(ProductTemplates::all()[$key])) {
            throw new HttpException(404);
        }
        $id = ProductTemplates::create($key);
        $this->flash('success', __('templates.created'));
        return $this->redirectRoute('admin.products.edit', ['id' => $id]);
    }

    public function personalization(string $id): Response
    {
        $p = $this->product($id);
        $rows = $this->request->input('fields', []);
        try {
            $n = ProductExtras::saveFields((int) $p['id'], is_array($rows) ? $rows : []);
        } catch (ValidationException $e) {
            throw new ValidationException($e->errors, $this->request->all());
        }
        ActivityLogger::log('product.personalization_saved', 'product', (int) $p['id'], (string) $n);
        $this->flash('success', __('common.saved'));
        return $this->toTab($p, 'gift');
    }

    public function tiers(string $id): Response
    {
        $p = $this->product($id);
        $rows = $this->request->input('tiers', []);
        try {
            ProductExtras::saveTiers((int) $p['id'], is_array($rows) ? $rows : []);
        } catch (ValidationException $e) {
            throw new ValidationException($e->errors, $this->request->all());
        }
        ActivityLogger::log('product.tiers_saved', 'product', (int) $p['id']);
        $this->flash('success', __('common.saved'));
        return $this->toTab($p, 'gift');
    }

    public function components(string $id): Response
    {
        $p = $this->product($id);
        $rows = $this->request->input('components', []);
        try {
            ProductExtras::saveComponents((int) $p['id'], is_array($rows) ? $rows : []);
        } catch (ValidationException $e) {
            throw new ValidationException($e->errors, $this->request->all());
        }
        ActivityLogger::log('product.components_saved', 'product', (int) $p['id']);
        $this->flash('success', __('common.saved'));
        return $this->toTab($p, 'gift');
    }

    public function optionVariants(string $id): Response
    {
        $p = $this->product($id);
        $this->request->normalizeDecimals(['ov_price', 'ov_cost', 'ov_width', 'ov_height']);
        $d = $this->validate([
            'ov_values1' => 'nullable|max:500', 'ov_values2' => 'nullable|max:500',
            'ov_price' => 'required|decimal:2|min:0', 'ov_cost' => 'nullable|decimal:2|min:0',
            'ov_width' => 'nullable|decimal:1|between:0,500', 'ov_height' => 'nullable|decimal:1|between:0,500',
        ], ['ov_price' => __('admin.p_selling_price')]);
        $split = fn ($s) => array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 80), explode(',', (string) $s)))));
        $v1 = $split($d['ov_values1'] ?? '');
        $v2 = $split($d['ov_values2'] ?? '');
        if ($v1 === [] && $v2 === []) {
            throw new ValidationException(['ov_values1' => __('personalize.err_values')], $this->request->all());
        }
        $w = (float) ($d['ov_width'] ?? 0);
        $h = (float) ($d['ov_height'] ?? 0);
        $n = ProductExtras::addOptionVariants($p, $v1, $v2, (string) $d['ov_price'], (string) ($d['ov_cost'] ?? '0'), $w, $h);
        ActivityLogger::log('product.option_variants', 'product', (int) $p['id'], (string) $n);
        $warn = ProductExtras::laserWarning((string) $p['product_type'], $w, $h);
        $this->flash($warn !== null ? 'warning' : 'success', ($warn !== null ? $warn . ' ' : '') . __('admin.variants_generated', ['n' => $n]));
        return $this->toTab($p, 'variants');
    }

    // ------------------------------------------------------------------ v2.0 CSV export / import

    public function exportCsv(): Response
    {
        $kind = $this->request->str('kind') === 'variants' ? 'variants' : 'products';
        $csv = \App\Services\Admin\ProductCsv::export($kind);
        \App\Services\ActivityLogger::log('product.csv_export', null, null, $kind);
        return new Response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . ($kind === 'variants' ? 'variantes' : 'produits') . '-' . date('Y-m-d') . '.csv"', 'Cache-Control' => 'private, no-store']);
    }

    public function importForm(): Response
    {
        return $this->view('admin/products/import', ['analysis' => null, 'token' => null]);
    }

    public function importAnalyse(): Response
    {
        $file = $this->request->file('csv');
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) ($file['size'] ?? 0) > 3 * 1024 * 1024
            || !is_uploaded_file((string) $file['tmp_name']) && PHP_SAPI !== 'cli-server' && PHP_SAPI !== 'cli') {
            throw new \App\Core\ValidationException(['csv' => __('csv.err_file')], []);
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            throw new \App\Core\ValidationException(['csv' => __('csv.err_file')], []);
        }
        try {
            $a = \App\Services\Admin\ProductCsv::analyse((string) file_get_contents((string) $file['tmp_name']));
        } catch (\InvalidArgumentException $e) {
            throw new \App\Core\ValidationException(['csv' => $e->getMessage()], []);
        }
        // the analysed rows wait (1 hour, this session only) for the owner's confirmation
        $token = bin2hex(random_bytes(16));
        $dir = storage_path('cache');
        foreach (glob($dir . '/import_*.json') ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }
        file_put_contents($dir . '/import_' . $token . '.json', (string) json_encode($a, JSON_UNESCAPED_UNICODE));
        \App\Core\Session::put('csv_import', $token);
        return $this->view('admin/products/import', ['analysis' => $a, 'token' => $token]);
    }

    public function importApply(): Response
    {
        $token = $this->request->str('token');
        $path = storage_path('cache/import_' . $token . '.json');
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || \App\Core\Session::get('csv_import') !== $token || !is_file($path) || filemtime($path) < time() - 3600) {
            $this->flash('danger', __('csv.err_expired'));
            return $this->redirectRoute('admin.products.import');
        }
        $a = json_decode((string) file_get_contents($path), true);
        @unlink($path);
        \App\Core\Session::forget('csv_import');
        $r = \App\Services\Admin\ProductCsv::apply((array) $a, isset(\App\Services\Auth::user()['id']) ? (int) \App\Services\Auth::user()['id'] : null);
        $this->flash('success', __('csv.done', ['created' => $r['created'], 'updated' => $r['updated']]));
        return $this->redirect(route('admin.products.index') . ($r['created'] > 0 ? '?status=inactive' : ''));
    }
}
