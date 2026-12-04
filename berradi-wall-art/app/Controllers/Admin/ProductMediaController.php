<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Response;
use App\Services\ActivityLogger;
use App\Services\Catalog\ProductMedia;
use App\Services\ImageUploadService;
use App\Services\UploadException;

/**
 * v2.5 product videos (Produits → modifier → Vidéos): upload an MP4 / WebM file or paste a YouTube / Vimeo link,
 * optional cover image, order, place in the gallery.
 */
final class ProductMediaController extends Controller
{
    public function store(string $id): Response
    {
        $p = $this->product($id);
        $db = Database::instance();
        $back = route('admin.products.edit', ['id' => $p['id']]) . '#videos';
        if ((int) $db->value('SELECT COUNT(*) FROM product_videos WHERE product_id = ?', [(int) $p['id']]) >= ProductMedia::MAX_VIDEOS) {
            $this->flash('danger', __('media.err_max', ['max' => ProductMedia::MAX_VIDEOS]));
            return $this->redirect($back);
        }
        $kind = $this->request->str('kind') === 'link' ? 'link' : 'file';
        $title = mb_substr(trim($this->request->str('title')), 0, 150);
        $row = ['product_id' => (int) $p['id'], 'title' => $title !== '' ? $title : null, 'autoplay' => 0];
        $stored = [];
        try {
            if ($kind === 'link') {
                $url = trim($this->request->str('url'));
                $embed = ProductMedia::parseLink($url);
                if ($embed === null) {
                    throw new UploadException(__('media.err_link'));
                }
                $row += ['kind' => $embed['provider'], 'url' => $url];
            } else {
                $file = $this->request->file('video');
                if ($file === null) {
                    throw new UploadException(__('media.err_too_large', ['max' => ProductMedia::maxMb()]));
                }
                $row += ['kind' => 'file', 'path' => ProductMedia::storeVideo($file)];
                $stored[] = $row['path'];
                $row['autoplay'] = $this->request->bool('autoplay') ? 1 : 0;
            }
            $poster = $this->request->file('poster');
            if ($poster !== null && (int) ($poster['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $row['poster'] = ImageUploadService::storePublic($poster, 'products', 1600);
            }
        } catch (UploadException $e) {
            foreach ($stored as $rel) {
                ImageUploadService::deletePublic($rel);
            }
            $this->flash('danger', $e->getMessage());
            return $this->redirect($back);
        }
        $row['sort_order'] = (int) $db->value('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_videos WHERE product_id = ?', [(int) $p['id']]);
        $vid = $db->insert('product_videos', $row);
        ActivityLogger::log('product.video_added', 'product', (int) $p['id'], (string) $p['title'], ['video' => $vid, 'kind' => $row['kind']]);
        $this->flash('success', __('media.added'));
        return $this->redirect($back);
    }

    public function action(string $id, string $videoId): Response
    {
        $p = $this->product($id);
        $db = Database::instance();
        $v = $db->fetch('SELECT * FROM product_videos WHERE id = ? AND product_id = ?', [(int) $videoId, (int) $p['id']]);
        if ($v === null) {
            throw new HttpException(404);
        }
        switch ($this->request->str('do')) {
            case 'up':
            case 'down':
                $ids = array_map('intval', array_column($db->fetchAll('SELECT id FROM product_videos WHERE product_id = ? ORDER BY sort_order, id', [(int) $p['id']]), 'id'));
                $i = array_search((int) $v['id'], $ids, true);
                $j = $this->request->str('do') === 'up' ? $i - 1 : $i + 1;
                if ($i !== false && isset($ids[$j])) {
                    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                }
                foreach ($ids as $n => $vid) {
                    $db->update('product_videos', ['sort_order' => $n], ['id' => $vid]);
                }
                break;
            case 'save':
                $title = mb_substr(trim($this->request->str('title')), 0, 150);
                $db->update('product_videos', ['title' => $title !== '' ? $title : null, 'autoplay' => $v['kind'] === 'file' && $this->request->bool('autoplay') ? 1 : 0], ['id' => (int) $v['id']]);
                break;
            case 'delete':
                $db->delete('product_videos', ['id' => (int) $v['id']]);
                ImageUploadService::deletePublic($v['path'] ?? null);
                ImageUploadService::deletePublic($v['poster'] ?? null);
                ActivityLogger::log('product.video_deleted', 'product', (int) $p['id'], (string) $p['title'], ['video' => (int) $v['id']]);
                break;
        }
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#videos');
    }

    /** Place of the videos in the gallery: before the photos, after the first photo, after all photos. */
    public function position(string $id): Response
    {
        $p = $this->product($id);
        $pos = $this->request->str('video_position');
        if (in_array($pos, ProductMedia::POSITIONS, true)) {
            Database::instance()->update('products', ['video_position' => $pos], ['id' => (int) $p['id']]);
        }
        $this->flash('success', __('common.saved'));
        return $this->redirect(route('admin.products.edit', ['id' => $p['id']]) . '#videos');
    }

    /** @return array<string,mixed> */
    private function product(string $id): array
    {
        $p = Database::instance()->fetch('SELECT id, title, video_position FROM products WHERE id = ? AND deleted_at IS NULL', [(int) $id]);
        if ($p === null) {
            throw new HttpException(404);
        }
        return $p;
    }
}
