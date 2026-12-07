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
use App\Services\Admin\CatalogAdmin;
use App\Services\CatalogService;
use App\Services\UploadException;

final class ProductController extends Controller
{
    private const SORTS = ['created_at' => 'p.created_at', 'title' => 'p.title', 'selling_price' => 'p.selling_price', 'stock_quantity' => 'p.stock_quantity', 'views' => 'p.views', 'sort_order' => 'p.sort_order'];

    public function index(): Response
    {
        $db = Database::instance();
        $f = [
            'q' => $this->request->str('q'), 'category' => $this->request->int('category'), 'collection' => $this->request->int('collection'),
            'type' => $this->request->str('type'), 'status' => $this->request->str('status'), 'flag' => $this->request->str('flag'),
            'sort' => $this->request->str('sort', 'created_at'), 'dir' => $this->request->str('dir', 'desc'),
        ];
        $where = ['p.deleted_at IS NULL'];
        $params = [];
        if ($f['q'] !== '') {
            $where[] = '(p.title LIKE :q1 OR p.sku LIKE :q2 OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.sku LIKE :q3))';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        if ($f['category'] > 0) {
            $where[] = 'p.category_id = :cat';
            $params['cat'] = $f['category'];
        }
        if ($f['collection'] > 0) {
            $where[] = 'p.collection_id = :col';
            $params['col'] = $f['collection'];
        }
        if (in_array($f['type'], CatalogService::TYPES, true)) {
            $where[] = 'p.product_type = :type';
            $params['type'] = $f['type'];
        }
        if ($f['status'] === 'active' || $f['status'] === 'inactive') {
            $where[] = 'p.is_active = ' . ($f['status'] === 'active' ? 1 : 0);
        }
        $where[] = match ($f['flag']) {
            'featured' => 'p.is_featured = 1',
            'best_seller' => 'p.is_best_seller = 1',
            'new' => 'p.is_new = 1',
            'promo' => 'p.promo_price IS NOT NULL',
            'low_stock' => 'p.track_stock = 1 AND p.stock_quantity <= 5',
            'customizable' => 'p.is_customizable = 1',
            default => '1 = 1',
        };
        $sortCol = self::SORTS[$f['sort']] ?? 'p.created_at';
        $dir = strtolower($f['dir']) === 'asc' ? 'ASC' : 'DESC';
        $sqlWhere = ' WHERE ' . implode(' AND ', $where);
        $total = (int) $db->value('SELECT COUNT(*) FROM products p' . $sqlWhere, $params);
        $per = 25;
        $page = max(1, $this->request->int('page', 1));
        $rows = $db->fetchAll(
            "SELECT p.id, p.title, p.slug, p.sku, p.product_type, p.main_image, p.selling_price, p.promo_price, p.cost_price, p.track_stock, p.stock_quantity,
                    p.is_active, p.is_featured, p.is_best_seller, p.is_new, p.is_customizable, p.views, c.name AS category_name,
                    (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count,
                    (SELECT MIN(price) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS min_variant
             FROM products p LEFT JOIN categories c ON c.id = p.category_id" . $sqlWhere . " ORDER BY {$sortCol} {$dir}, p.id DESC LIMIT {$per} OFFSET " . (($page - 1) * $per),
            $params
        );
        return $this->view('admin/products/index', [
            'products' => new \App\Core\Paginator($rows, $total, $per, $page),
            'filters' => $f,
            'categories' => $db->fetchAll('SELECT id, name FROM categories ORDER BY sort_order, name'),
            'collections' => $db->fetchAll('SELECT id, name FROM collections ORDER BY sort_order, name'),
        ]);
    }

    /** @return array<string,mixed> */
    private function formData(?array $product): array
    {
        $db = Database::instance();
        $id = $product !== null ? (int) $product['id'] : null;
        return [
            'product' => $product,
            'ar' => CatalogAdmin::arValues('product', $id),
            'categories' => $db->fetchAll('SELECT id, name, parent_id FROM categories ORDER BY sort_order, name'),
            'collections' => $db->fetchAll('SELECT id, name FROM collections ORDER BY sort_order, name'),
            'materials' => $db->fetchAll('SELECT id, code, name, supports_frame, min_width_cm, max_width_cm FROM product_materials ORDER BY sort_order'),
            'frames' => $db->fetchAll('SELECT id, name, color_hex FROM frames ORDER BY sort_order'),
            'sizes' => $db->fetchAll("SELECT code, name, width_cm, height_cm FROM customization_options WHERE option_group = 'size' AND is_active = 1 ORDER BY sort_order"),
            'selMaterials' => $id ? array_map('intval', array_column($db->fetchAll('SELECT product_material_id FROM product_material_map WHERE product_id = ?', [$id]), 'product_material_id')) : [],
            'selFrames' => $id ? array_map('intval', array_column($db->fetchAll('SELECT frame_id FROM product_frame_map WHERE product_id = ?', [$id]), 'frame_id')) : [],
            'related' => $id ? array_map('intval', array_column($db->fetchAll('SELECT related_product_id FROM related_products WHERE product_id = ? ORDER BY sort_order', [$id]), 'related_product_id')) : [],
            'allProducts' => $db->fetchAll('SELECT id, title, sku FROM products WHERE deleted_at IS NULL' . ($id ? ' AND id <> ' . $id : '') . ' ORDER BY title LIMIT 1000'),
            'images' => $id ? $db->fetchAll('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$id]) : [],
            'videos' => $id ? \App\Services\Catalog\ProductMedia::videos($id) : [],
            'variants' => $id ? $db->fetchAll('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort_order, id', [$id]) : [],
            'orderCount' => $id ? (int) $db->value('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id]) : 0,
            // gifts & laser
            'family' => \App\Services\Catalog\ProductFamily::of((string) ($product['product_type'] ?? 'canvas')),
            'persoFields' => $id ? \App\Services\Admin\ProductExtras::fieldsForForm($id) : [],
            'tiers' => $id ? $db->fetchAll('SELECT * FROM product_price_tiers WHERE product_id = ? ORDER BY min_qty', [$id]) : [],
            'components' => $id ? $db->fetchAll('SELECT c.*, m.name, m.unit, m.sku FROM product_components c JOIN materials m ON m.id = c.material_id WHERE c.product_id = ? ORDER BY c.id', [$id]) : [],
            'stockItems' => $db->fetchAll('SELECT id, sku, name, unit FROM materials WHERE is_active = 1 ORDER BY category, name'),
            'variantAr' => $id ? \App\Services\Admin\ProductExtras::variantTranslations($id) : [],
            'laserBed' => \App\Services\Admin\ProductExtras::laserBed(),
            'recipientTags' => \App\Services\Catalog\Tags::all('recipient', false),
            'occasionTags' => \App\Services\Catalog\Tags::all('occasion', false),
            'selTags' => $id ? \App\Services\Catalog\Tags::forProduct($id) : [],
            'clientInputs' => $id ? \App\Services\Admin\ProductExtras::clientInputs($id) : ['photo' => null, 'text' => null],
        ];
    }

    public function create(): Response
    {
        return $this->view('admin/products/form', $this->formData(null));
    }

    /** @return array<string,mixed> */
    private function find(string $id): array
    {
        $p = Database::instance()->fetch('SELECT * FROM products WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if ($p === null) {
            throw new HttpException(404);
        }
        return $p;
    }

    public function edit(string $id): Response
    {
        return $this->view('admin/products/form', $this->formData($this->find($id)));
    }

    /** @return array{0:array<string,mixed>,1:array<string,string>,2:list<int>,3:list<int>,4:list<int>} */
    /**
     * The customer photo / text settings accept what people naturally type ("20 cm", "20,5", "5 DH", "30 caractères"):
     * the number is kept, anything else is dropped, so these optional settings never block the product from saving.
     */
    private function cleanClientNumbers(): void
    {
        $post = $this->request->post();
        $clean = [];
        foreach (['cp_width' => 1, 'cp_height' => 1, 'cp_price' => 2, 'ct_price' => 2, 'ct_max' => 0] as $k => $dec) {
            if (!array_key_exists($k, $post)) {
                continue;
            }
            $raw = str_replace(',', '.', (string) $post[$k]);
            $clean[$k] = preg_match('/\d+(?:\.\d+)?/', $raw, $m) ? number_format(min((float) $m[0], $k === 'ct_max' ? 500 : ($dec === 1 ? 500 : 999999)), $dec, '.', '') : '';
        }
        $this->request->merge($clean);
    }

    /** Confirmation of what the customer will see on the product page. */
    private function clientNotice(string $type, int $customizable): string
    {
        if (!empty($this->clientInputs['photo']['on'])) {
            return __('admin2.notice_upload');
        }
        if ($customizable === 1 && \App\Services\Catalog\ProductFamily::of($type) === 'wall') {
            return __('admin2.notice_builder');
        }
        return '';
    }

    /** @var array<string,array<string,mixed>> customer photo / text switches of the last validated form */
    private array $clientInputs = [];

    private function validated(?int $id): array
    {
        $this->request->normalizeDecimals(['base_price', 'selling_price', 'promo_price', 'cost_price']);
        $this->cleanClientNumbers();
        $d = $this->validate([
            'title' => 'required|max:191',
            'slug' => 'nullable|slug|max:180',
            'sku' => 'nullable|max:50|regex:/^[A-Za-z0-9-]+$/',
            'category_id' => 'nullable|integer|exists:categories,id',
            'collection_id' => 'nullable|integer|exists:collections,id',
            'product_type' => 'required|in:' . implode(',', CatalogService::TYPES),
            'short_description' => 'nullable|max:500',
            'highlights' => 'nullable|max:900',
            'ar_highlights' => 'nullable|max:900',
            'description' => 'nullable|max:20000',
            'base_price' => 'nullable|decimal:2|min:0',
            'selling_price' => 'required|decimal:2|min:0',
            'promo_price' => 'nullable|decimal:2|min:0',
            'promo_starts_at' => 'nullable|date',
            'promo_ends_at' => 'nullable|date',
            'cost_price' => 'nullable|decimal:2|min:0',
            'stock_quantity' => 'nullable|integer|between:0,1000000',
            'min_panels' => 'required|integer|between:1,5',
            'max_panels' => 'required|integer|between:1,5',
            'sort_order' => 'nullable|integer|between:-10000,10000',
            'seo_title' => 'nullable|max:191',
            'seo_description' => 'nullable|max:320',
            'ar_title' => 'nullable|max:191',
            'ar_short_description' => 'nullable|max:500',
            'ar_description' => 'nullable|max:20000',
            'ar_seo_title' => 'nullable|max:191',
            'ar_seo_description' => 'nullable|max:320',
            // gifts & laser: option names, quantities, proof, lead time
            'option1_name' => 'nullable|max:60',
            'option2_name' => 'nullable|max:60',
            'ar_option1_name' => 'nullable|max:60',
            'ar_option2_name' => 'nullable|max:60',
            'min_qty' => 'nullable|integer|between:1,10000',
            'max_qty' => 'nullable|integer|between:1,10000',
            'production_days' => 'nullable|integer|between:0,60',
            // v1.7: product page style, customer photo / text switches
            'page_layout' => 'nullable|in:' . implode(',', \App\Services\Theme::LAYOUT['product']),
            'mockup' => 'nullable|in:none,' . implode(',', \App\Services\Catalog\Mockup::SHAPES),
            'cp_mode' => 'nullable|in:upload,builder',
            'cp_price' => 'nullable|decimal:2|min:0',
            'cp_width' => 'nullable|decimal:1|between:0,500',
            'cp_height' => 'nullable|decimal:1|between:0,500',
            'ct_label' => 'nullable|max:120',
            'ct_max' => 'nullable|integer|between:1,500',
            'ct_price' => 'nullable|decimal:2|min:0',
        ], [
            'title' => __('admin.p_title'), 'selling_price' => __('admin.p_selling_price'), 'promo_price' => __('admin.p_promo_price'),
            'product_type' => __('shop.product_type'), 'sku' => __('product.sku'),
        ]);
        if ($d['promo_price'] !== null && $d['promo_price'] !== '' && Money::compare((string) $d['promo_price'], (string) $d['selling_price']) >= 0) {
            throw new ValidationException(['promo_price' => __('admin.promo_lower')], $this->request->all());
        }
        if (!empty($d['promo_starts_at']) && !empty($d['promo_ends_at']) && strtotime((string) $d['promo_ends_at']) <= strtotime((string) $d['promo_starts_at'])) {
            throw new ValidationException(['promo_ends_at' => __('admin.dates_order')], $this->request->all());
        }
        if ((int) ($d['max_qty'] ?: 50) < (int) ($d['min_qty'] ?: 1)) {
            throw new ValidationException(['max_qty' => __('personalize.err_qty_order')], $this->request->all());
        }
        if ((int) $d['max_panels'] < (int) $d['min_panels']) {
            throw new ValidationException(['max_panels' => __('admin.panels_order')], $this->request->all());
        }
        $dt = fn ($v) => $v !== null && $v !== '' ? date('Y-m-d H:i:s', (int) strtotime((string) $v)) : null;
        $row = [
            'title' => $d['title'], 'slug' => $d['slug'], 'sku' => $d['sku'] !== null && $d['sku'] !== '' ? strtoupper((string) $d['sku']) : null,
            'category_id' => $d['category_id'] !== null && $d['category_id'] !== '' ? (int) $d['category_id'] : null,
            'collection_id' => $d['collection_id'] !== null && $d['collection_id'] !== '' ? (int) $d['collection_id'] : null,
            'product_type' => $d['product_type'], 'short_description' => $d['short_description'], 'description' => $d['description'],
            'base_price' => Money::normalize((string) ($d['base_price'] ?: $d['selling_price'])),
            'selling_price' => Money::normalize((string) $d['selling_price']),
            'promo_price' => $d['promo_price'] !== null && $d['promo_price'] !== '' ? Money::normalize((string) $d['promo_price']) : null,
            'promo_starts_at' => $dt($d['promo_starts_at']), 'promo_ends_at' => $dt($d['promo_ends_at']),
            'cost_price' => Money::normalize((string) ($d['cost_price'] ?: '0')),
            'track_stock' => $this->request->bool('track_stock') ? 1 : 0, 'stock_quantity' => (int) ($d['stock_quantity'] ?? 0),
            // wall art: "the customer sends a photo" = the photo builder; gifts & laser use a photo field instead
            'is_customizable' => \App\Services\Catalog\ProductFamily::of((string) $d['product_type']) === 'wall' && $this->request->bool('client_photo') && $this->request->str('cp_mode', 'upload') === 'builder' ? 1 : 0, 'allow_custom_size' => $this->request->bool('allow_custom_size') ? 1 : 0,
            'min_panels' => (int) $d['min_panels'], 'max_panels' => (int) $d['max_panels'],
            'is_featured' => $this->request->bool('is_featured') ? 1 : 0, 'is_best_seller' => $this->request->bool('is_best_seller') ? 1 : 0,
            'is_new' => $this->request->bool('is_new') ? 1 : 0, 'is_active' => $this->request->bool('is_active') ? 1 : 0,
            'sort_order' => (int) ($d['sort_order'] ?? 0), 'seo_title' => $d['seo_title'], 'seo_description' => $d['seo_description'],
            'option1_name' => trim((string) ($d['option1_name'] ?? '')) ?: null, 'option2_name' => trim((string) ($d['option2_name'] ?? '')) ?: null,
            'requires_proof' => $this->request->bool('requires_proof') ? 1 : 0,
            'min_qty' => max(1, (int) ($d['min_qty'] ?: 1)), 'max_qty' => max(1, (int) ($d['max_qty'] ?: 50)),
            'production_days' => ($d['production_days'] ?? '') !== '' && $d['production_days'] !== null ? (int) $d['production_days'] : null,
            'page_layout' => ($d['page_layout'] ?? '') !== '' ? (string) $d['page_layout'] : null,
            'mockup' => ($d['mockup'] ?? '') !== '' ? (string) $d['mockup'] : null,
            'highlights' => \App\Services\Catalog\ProductMedia::cleanHighlights((string) ($d['highlights'] ?? '')),
        ];
        $dim = fn ($v) => $v !== null && $v !== '' && (float) $v > 0 ? number_format((float) $v, 1, '.', '') : null;
        $wall = \App\Services\Catalog\ProductFamily::of((string) $d['product_type']) === 'wall';
        $this->clientInputs = [
            // the upload field on the product page: gifts & laser always, wall art unless the photo builder is chosen
            'photo' => ['on' => $this->request->bool('client_photo') && (!$wall || $this->request->str('cp_mode', 'upload') !== 'builder'), 'required' => $this->request->bool('cp_required'), 'price' => (string) ($d['cp_price'] ?? ''), 'width' => $dim($d['cp_width'] ?? null), 'height' => $dim($d['cp_height'] ?? null)],
            'text' => ['on' => $this->request->bool('client_text'), 'required' => $this->request->bool('ct_required'), 'label' => trim((string) ($d['ct_label'] ?? '')), 'max' => (int) ($d['ct_max'] ?? 30), 'price' => (string) ($d['ct_price'] ?? '')],
        ];
        $ar = [];
        foreach (CatalogAdmin::PRODUCT_AR_FIELDS as $f) {
            $ar[$f] = $d['ar_' . $f] ?? null;
        }
        $ar['highlights'] = \App\Services\Catalog\ProductMedia::cleanHighlights((string) ($d['ar_highlights'] ?? ''));
        $ints = function (string $key): array {
            $v = $this->request->input($key, []);
            return is_array($v) ? array_values(array_filter(array_map('intval', $v), fn ($i) => $i > 0)) : [];
        };
        return [$row, $ar, $ints('materials'), $ints('frames'), $ints('related')];
    }

    public function store(): Response
    {
        [$row, $ar, $m, $f, $r] = $this->validated(null);
        $id = CatalogAdmin::saveProduct(null, $row, $ar, $m, $f, $r);
        \App\Services\Catalog\Tags::saveForProduct($id, $this->tagIds());
        \App\Services\Admin\ProductExtras::syncClientInputs($id, $this->clientInputs);
        $this->storeUploadedImages($id);
        // everything in one go: option variants (Colour × Size…) and quantity price breaks
        $split = fn ($v) => array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 80), explode(',', (string) $v)))));
        $v1 = $split($this->request->str('ov_values1'));
        $v2 = $split($this->request->str('ov_values2'));
        $notes = [];
        if ($v1 !== [] || $v2 !== []) {
            $product = Database::instance()->fetch('SELECT id, sku, product_type FROM products WHERE id = ?', [$id]);
            $n = \App\Services\Admin\ProductExtras::addOptionVariants($product, $v1, $v2, (string) $row['selling_price'], (string) $row['cost_price'], 0.0, 0.0);
            $notes[] = __('admin.variants_generated', ['n' => $n]);
        }
        $tiers = $this->request->input('tiers', []);
        if (is_array($tiers) && array_filter(array_column($tiers, 'min_qty')) !== []) {
            try {
                \App\Services\Admin\ProductExtras::saveTiers($id, $tiers);
            } catch (ValidationException $e) {
                $this->flash('warning', __('admin.product_created') . ' ' . (string) (array_values($e->errors)[0] ?? ''));
                return $this->redirect(route('admin.products.edit', ['id' => $id]) . '#gift');
            }
        }
        $this->flash('success', trim(__('admin.product_created') . ' ' . implode(' ', $notes) . ' ' . $this->clientNotice((string) $row['product_type'], (int) $row['is_customizable'])));
        return $this->redirectRoute('admin.products.edit', ['id' => $id]);
    }

    public function update(string $id): Response
    {
        $p = $this->find($id);
        [$row, $ar, $m, $f, $r] = $this->validated((int) $p['id']);
        CatalogAdmin::saveProduct((int) $p['id'], $row, $ar, $m, $f, $r);
        \App\Services\Catalog\Tags::saveForProduct((int) $p['id'], $this->tagIds());
        if ($this->request->bool('client_managed')) {
            \App\Services\Admin\ProductExtras::syncClientInputs((int) $p['id'], $this->clientInputs);
        }
        $this->storeUploadedImages((int) $p['id']);
        $alerted = \App\Services\Sales\StockAlerts::notifyAvailable((int) $p['id']); // v3.3 back-in-stock e-mails
        $this->flash('success', trim(__('common.saved') . ' ' . $this->clientNotice((string) $row['product_type'], (int) $row['is_customizable']) . ($alerted > 0 ? ' ' . __('stock.admin_sent', ['n' => $alerted]) : '')));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#' . $this->request->str('tab', 'general'));
    }

    /** Images sent with the main form or the gallery form. */
    private function storeUploadedImages(int $productId): int
    {
        $files = $this->request->file('images');
        if ($files === null || !is_array($files['name'] ?? null)) {
            return 0;
        }
        $db = Database::instance();
        $n = 0;
        $errors = [];
        $order = (int) $db->value('SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = ?', [$productId]);
        foreach (array_keys($files['name']) as $i) {
            if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $one = ['name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
            try {
                $img = CatalogAdmin::storeImage($one, 'products');
            } catch (UploadException $e) {
                $errors[] = $files['name'][$i] . ' : ' . $e->getMessage();
                continue;
            }
            $db->insert('product_images', ['product_id' => $productId, 'path' => $img['path'], 'thumb_path' => $img['thumb'], 'alt' => null, 'sort_order' => ++$order]);
            $n++;
        }
        if ($n > 0 && (string) $db->value('SELECT main_image FROM products WHERE id = ?', [$productId]) === '') {
            $first = $db->value('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [$productId]);
            $db->update('products', ['main_image' => $first], ['id' => $productId]);
        }
        if ($errors) {
            $this->flash('warning', implode(' · ', $errors));
        }
        return $n;
    }

    public function uploadImages(string $id): Response
    {
        $p = $this->find($id);
        $n = $this->storeUploadedImages((int) $p['id']);
        if ($n > 0) {
            ActivityLogger::log('product.images_added', 'product', (int) $p['id'], (string) $n);
            $this->flash('success', __('admin.images_added', ['n' => $n]));
        }
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#images');
    }

    public function imageAction(string $id, string $imageId): Response
    {
        $p = $this->find($id);
        $db = Database::instance();
        $img = $db->fetch('SELECT * FROM product_images WHERE id = ? AND product_id = ?', [(int) $imageId, (int) $p['id']]);
        if ($img === null) {
            throw new HttpException(404);
        }
        switch ($this->request->str('action')) {
            case 'main':
                $db->update('products', ['main_image' => $img['path']], ['id' => (int) $p['id']]);
                break;
            case 'up':
            case 'down':
                $list = $db->fetchAll('SELECT id FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [(int) $p['id']]);
                $ids = array_map(fn ($r) => (int) $r['id'], $list);
                $pos = array_search((int) $img['id'], $ids, true);
                $swap = $this->request->str('action') === 'up' ? $pos - 1 : $pos + 1;
                if ($pos !== false && isset($ids[$swap])) {
                    [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
                }
                foreach ($ids as $i => $iid) {
                    $db->update('product_images', ['sort_order' => $i], ['id' => $iid]);
                }
                break;
            case 'alt':
                $db->update('product_images', ['alt' => mb_substr($this->request->str('alt'), 0, 191)], ['id' => (int) $img['id']]);
                break;
            case 'delete':
                $db->delete('product_images', ['id' => (int) $img['id']]);
                if ($p['main_image'] === $img['path']) {
                    $next = $db->value('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id LIMIT 1', [(int) $p['id']]);
                    $db->update('products', ['main_image' => $next], ['id' => (int) $p['id']]);
                }
                CatalogAdmin::releaseImage($img['path']);
                CatalogAdmin::releaseImage($img['thumb_path']);
                break;
            default:
                throw new HttpException(400);
        }
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#images');
    }

    /** Save the whole variant table at once. */
    public function saveVariants(string $id): Response
    {
        $p = $this->find($id);
        $db = Database::instance();
        $rows = $this->request->input('variants', []);
        $default = $this->request->int('default_variant');
        $errors = [];
        $laser = [];
        $db->transaction(function (Database $db) use ($p, $rows, $default, &$errors, &$laser): void {
            foreach (is_array($rows) ? $rows : [] as $vid => $v) {
                $variant = $db->fetch('SELECT id FROM product_variants WHERE id = ? AND product_id = ?', [(int) $vid, (int) $p['id']]);
                if ($variant === null || !is_array($v)) {
                    continue;
                }
                if (!empty($v['delete'])) {
                    $db->delete('product_variants', ['id' => (int) $vid]);
                    continue;
                }
                $price = (string) ($v['price'] ?? '');
                $promo = trim((string) ($v['promo_price'] ?? ''));
                if (!preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $price) || ($promo !== '' && !preg_match('/^\d{1,8}([.,]\d{1,2})?$/', $promo))) {
                    $errors[] = (string) ($v['sku'] ?? $vid);
                    continue;
                }
                if ($promo !== '' && Money::compare($promo, $price) >= 0) {
                    $promo = '';
                }
                $db->update('product_variants', [
                    'name' => mb_substr(trim((string) ($v['name'] ?? '')), 0, 150) ?: 'Variante',
                    'price' => Money::normalize($price),
                    'promo_price' => $promo !== '' ? Money::normalize($promo) : null,
                    'cost_price' => Money::normalize((string) (($v['cost_price'] ?? '') ?: '0')),
                    'stock_quantity' => max(0, (int) ($v['stock_quantity'] ?? 0)),
                    'is_active' => !empty($v['is_active']) ? 1 : 0,
                    'is_default' => (int) $vid === $default ? 1 : 0,
                    'sort_order' => (int) ($v['sort_order'] ?? 0),
                ] + $this->optionColumns($v), ['id' => (int) $vid]);
                if (array_key_exists('ar_option1', $v) || array_key_exists('ar_option2', $v)) {
                    \App\Services\TranslationService::save('product_variant', (int) $vid, 'ar', [
                        'option1' => trim((string) ($v['ar_option1'] ?? '')) ?: null, 'option2' => trim((string) ($v['ar_option2'] ?? '')) ?: null,
                    ]);
                }
                $warn = \App\Services\Admin\ProductExtras::laserWarning((string) $p['product_type'], (float) str_replace(',', '.', (string) ($v['width_cm'] ?? 0)), (float) str_replace(',', '.', (string) ($v['height_cm'] ?? 0)));
                if ($warn !== null) {
                    $laser[] = $warn;
                }
            }
            CatalogAdmin::syncFromVariants((int) $p['id']);
        });
        ActivityLogger::log('product.variants_saved', 'product', (int) $p['id']);
        $msg = $errors ? __('admin.variant_errors', ['list' => implode(', ', $errors)]) : __('common.saved');
        $this->flash($errors || $laser ? 'warning' : 'success', trim(implode(' ', array_unique($laser)) . ' ' . $msg));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#variants');
    }

    public function addVariant(string $id): Response
    {
        $p = $this->find($id);
        $this->request->normalizeDecimals(['v_width', 'v_height', 'v_price']);
        $d = $this->validate([
            'v_width' => 'required|decimal:1|between:5,500', 'v_height' => 'required|decimal:1|between:5,500',
            'v_material' => 'required|integer|exists:product_materials,id', 'v_frame' => 'nullable|integer|exists:frames,id',
            'v_price' => 'required|decimal:2|min:0', 'v_panels' => 'nullable|integer|between:1,5',
        ], ['v_width' => __('builder.width'), 'v_height' => __('builder.height'), 'v_price' => __('admin.p_selling_price')]);
        $db = Database::instance();
        $mat = (string) $db->value('SELECT name FROM product_materials WHERE id = ?', [(int) $d['v_material']]);
        $frame = !empty($d['v_frame']) ? (string) $db->value('SELECT name FROM frames WHERE id = ?', [(int) $d['v_frame']]) : null;
        $db->insert('product_variants', [
            'product_id' => (int) $p['id'],
            'sku' => CatalogAdmin::uniqueSku('product_variants', $p['sku'] . '-' . (int) $d['v_width'] . 'X' . (int) $d['v_height']),
            'name' => cm($d['v_width']) . '×' . cm($d['v_height']) . ' cm · ' . $mat . ($frame ? ' · ' . $frame : ''),
            'width_cm' => number_format((float) $d['v_width'], 1, '.', ''), 'height_cm' => number_format((float) $d['v_height'], 1, '.', ''),
            'product_material_id' => (int) $d['v_material'], 'frame_id' => !empty($d['v_frame']) ? (int) $d['v_frame'] : null,
            'panels' => (int) ($d['v_panels'] ?? 1), 'price' => Money::normalize((string) $d['v_price']),
            'is_default' => (int) $db->value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [(int) $p['id']]) === 0 ? 1 : 0,
            'sort_order' => (int) $db->value('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_variants WHERE product_id = ?', [(int) $p['id']]),
        ]);
        CatalogAdmin::syncFromVariants((int) $p['id']);
        $this->flash('success', __('common.created'));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#variants');
    }

    public function generateVariants(string $id): Response
    {
        $p = $this->find($id);
        $db = Database::instance();
        $codes = (array) $this->request->input('g_sizes', []);
        $sizes = [];
        foreach ($db->fetchAll("SELECT code, width_cm, height_cm FROM customization_options WHERE option_group = 'size'") as $s) {
            if (in_array($s['code'], $codes, true)) {
                $w = (float) $s['width_cm'];
                $h = (float) $s['height_cm'];
                $sizes[] = $this->request->bool('g_landscape') ? ['w' => max($w, $h), 'h' => min($w, $h)] : ['w' => $w, 'h' => $h];
            }
        }
        $materials = array_values(array_filter(array_map('intval', (array) $this->request->input('g_materials', []))));
        $frames = array_map(fn ($v) => $v === 'none' ? null : (int) $v, array_values((array) $this->request->input('g_frames', [])));
        if ($sizes === [] || $materials === [] || $frames === []) {
            $this->flash('danger', __('admin.generate_need'));
            return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#variants');
        }
        $n = CatalogAdmin::generateVariants((int) $p['id'], $sizes, $materials, $frames, max(1, min(5, $this->request->int('g_panels', 1))));
        $this->flash('success', __('admin.variants_generated', ['n' => $n]));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#variants');
    }

    public function duplicate(string $id): Response
    {
        $p = $this->find($id);
        $newId = CatalogAdmin::duplicate((int) $p['id']);
        $this->flash('success', __('admin.product_duplicated'));
        return $this->redirectRoute('admin.products.edit', ['id' => $newId]);
    }

    public function destroy(string $id): Response
    {
        $p = $this->find($id);
        CatalogAdmin::softDelete((int) $p['id']);
        $this->flash('success', __('admin.product_deleted'));
        return $this->redirectRoute('admin.products.index');
    }

    public function bulk(): Response
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->request->input('ids', []))));
        $action = $this->request->str('bulk_action');
        if ($ids === []) {
            $this->flash('warning', __('admin.bulk_none'));
            return $this->back();
        }
        $db = Database::instance();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $n = 0;
        switch ($action) {
            case 'activate':
            case 'deactivate':
                $n = $db->query("UPDATE products SET is_active = ? WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$action === 'activate' ? 1 : 0], $ids))->rowCount();
                break;
            case 'feature':
            case 'unfeature':
                $n = $db->query("UPDATE products SET is_featured = ? WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$action === 'feature' ? 1 : 0], $ids))->rowCount();
                break;
            case 'category':
                $cat = $this->request->int('bulk_category');
                $catId = $cat > 0 && $db->value('SELECT id FROM categories WHERE id = ?', [$cat]) !== null ? $cat : null;
                $n = $db->query("UPDATE products SET category_id = ? WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$catId], $ids))->rowCount();
                break;
            case 'price':
                // v2.0: +/- X % (rounded to the dirham) or a new price, on the product and all its variants
                $mode = $this->request->str('bulk_price_mode');
                $val = (float) str_replace([',', ' '], ['.', ''], $this->request->str('bulk_value'));
                if (!in_array($mode, ['up', 'down', 'set'], true) || $val <= 0 || ($mode !== 'set' && $val >= 100 && $mode === 'down') || $val > 100000) {
                    $this->flash('danger', __('admin.bulk_value_invalid'));
                    return $this->back();
                }
                $expr = $mode === 'set' ? '?' : ($mode === 'up' ? 'ROUND(%s * (1 + ? / 100))' : 'ROUND(%s * (1 - ? / 100))');
                $n = $db->query('UPDATE products SET selling_price = ' . sprintf($expr, 'selling_price') . " WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$val], $ids))->rowCount();
                $db->query('UPDATE product_variants SET price = ' . ($mode === 'set' ? '?' : sprintf($expr, 'price')) . " WHERE product_id IN ({$ph})", array_merge([$val], $ids));
                $db->query("UPDATE products SET promo_price = NULL WHERE id IN ({$ph}) AND promo_price >= selling_price", $ids);
                $db->query("UPDATE product_variants SET promo_price = NULL WHERE product_id IN ({$ph}) AND promo_price >= price", $ids);
                break;
            case 'promo':
                $pct = (float) str_replace(',', '.', $this->request->str('bulk_value'));
                if ($pct <= 0 || $pct >= 90) {
                    $this->flash('danger', __('admin.bulk_value_invalid'));
                    return $this->back();
                }
                $n = $db->query("UPDATE products SET promo_price = ROUND(selling_price * (1 - ? / 100), 2) WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$pct], $ids))->rowCount();
                $db->query("UPDATE product_variants SET promo_price = ROUND(price * (1 - ? / 100), 2) WHERE product_id IN ({$ph})", array_merge([$pct], $ids));
                break;
            case 'promo_clear':
                $n = $db->query("UPDATE products SET promo_price = NULL, promo_starts_at = NULL, promo_ends_at = NULL WHERE deleted_at IS NULL AND id IN ({$ph})", $ids)->rowCount();
                $db->query("UPDATE product_variants SET promo_price = NULL WHERE product_id IN ({$ph})", $ids);
                break;
            case 'stock':
                $qty = (int) $this->request->str('bulk_value');
                if ($qty < 0 || $qty > 1000000 || !preg_match('/^\d+$/', trim($this->request->str('bulk_value')))) {
                    $this->flash('danger', __('admin.bulk_value_invalid'));
                    return $this->back();
                }
                $n = $db->query("UPDATE products SET stock_quantity = ?, track_stock = 1 WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$qty], $ids))->rowCount();
                $db->query("UPDATE product_variants SET stock_quantity = ? WHERE product_id IN ({$ph})", array_merge([$qty], $ids));
                break;
            case 'collection':
                $col = $this->request->int('bulk_collection');
                $colId = $col > 0 && $db->value('SELECT id FROM collections WHERE id = ?', [$col]) !== null ? $col : null;
                $n = $db->query("UPDATE products SET collection_id = ? WHERE deleted_at IS NULL AND id IN ({$ph})", array_merge([$colId], $ids))->rowCount();
                break;
            case 'delete':
                foreach ($ids as $id) {
                    $n += CatalogAdmin::softDelete($id) ? 1 : 0;
                }
                break;
            default:
                $this->flash('danger', __('admin.bulk_invalid'));
                return $this->back();
        }
        \App\Services\Seo\SitemapService::forget();
        ActivityLogger::log('product.bulk_' . $action, 'product', null, implode(',', $ids));
        $this->flash('success', __('admin.bulk_done', ['n' => $n]));
        return $this->back();
    }

    /**
     * Option values, colour swatch and dimensions of a variant row (gifts / laser); only the keys sent are changed.
     *
     * @param array<string,mixed> $v
     * @return array<string,mixed>
     */
    private function optionColumns(array $v): array
    {
        $out = [];
        foreach (['option1', 'option2'] as $k) {
            if (array_key_exists($k, $v)) {
                $out[$k] = mb_substr(trim((string) $v[$k]), 0, 80) ?: null;
            }
        }
        if (array_key_exists('color_hex', $v)) {
            $out['color_hex'] = empty($v['no_color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $v['color_hex']) ? strtoupper((string) $v['color_hex']) : null;
        }
        foreach (['width_cm', 'height_cm'] as $k) {
            if (array_key_exists($k, $v)) {
                $n = str_replace(',', '.', trim((string) $v[$k]));
                $out[$k] = is_numeric($n) && (float) $n >= 0 && (float) $n <= 500 ? number_format((float) $n, 1, '.', '') : '0.0';
            }
        }
        return $out;
    }

    /** @return list<int> recipient / occasion tags ticked on the form */
    private function tagIds(): array
    {
        $v = $this->request->input('tags', []);
        return is_array($v) ? array_values(array_filter(array_map('intval', $v), fn ($i) => $i > 0)) : [];
    }
}
