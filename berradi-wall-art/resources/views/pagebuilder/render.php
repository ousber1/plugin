<?php
/**
 * Renders a page-builder layout on the storefront.
 * Vars: $layout (array|null → default sections), $context (home|product|landing), $preview (bool, staff preview),
 *       $ctx (variables of the native sections, e.g. the product page data).
 * Every section is wrapped in a <section> carrying its style (background, spacing, width, visibility, animation).
 * Empty blocks (no products, no images…) are not shown to visitors; the preview marks them instead.
 */
use App\Services\PageBuilder\Blocks;
use App\Services\PageBuilder\Layout;

$layout ??= Layout::defaults($context);
$preview = !empty($preview);
$ctx = $ctx ?? [];
$loc = locale();
$now = new DateTimeImmutable();
foreach ($layout['sections'] as $s):
    $def = Blocks::get((string) $s['type']);
    if ($def === null || !in_array($context, $def['ctx'], true)) {
        continue;
    }
    $live = Layout::isLive($s, $now);
    if (!$live && !$preview) {
        continue;
    }
    $st = $s['style'] ?? [];
    $native = isset($def['native']);
    $classes = ['pb-block', 'pb-t-' . $s['type']];
    $styles = [];
    if (!empty($st['hide_desktop'])) {
        $classes[] = 'pb-hide-desktop';
    }
    if (!empty($st['hide_mobile'])) {
        $classes[] = 'pb-hide-mobile';
    }
    if (($st['animation'] ?? 'none') !== 'none') {
        $classes[] = 'pb-anim';
        $classes[] = 'pb-anim-' . $st['animation'];
    }
    $container = '';
    if (!$native) {
        $bg = (string) ($st['bg'] ?? 'none');
        $classes[] = 'pb-bg-' . $bg;
        $classes[] = 'pb-pt-' . ($st['pt'] ?? 'm');
        $classes[] = 'pb-pb-' . ($st['pb'] ?? 'm');
        $classes[] = 'pb-align-' . ($st['align'] ?? 'start');
        $text = (string) ($st['text'] ?? 'auto');
        if ($text === 'auto') {
            $text = in_array($bg, ['dark'], true) || !empty($st['bg_image']) ? 'light' : 'dark';
        }
        $classes[] = 'pb-text-' . $text;
        if (!empty($st['radius'])) {
            $classes[] = 'pb-rounded';
        }
        if ($bg === 'custom' && !empty($st['bg_color'])) {
            $styles[] = '--pb-bg:' . $st['bg_color'];
        }
        if (!empty($st['accent'])) {
            $styles[] = '--pb-accent:' . $st['accent'];
        }
        if (!empty($st['bg_image'])) {
            $classes[] = 'pb-has-image';
            $styles[] = "background-image:url('" . upload_url((string) $st['bg_image']) . "')";
            $styles[] = '--pb-overlay:' . ((int) ($st['overlay'] ?? 0) / 100);
        }
        $container = match ($st['width'] ?? 'boxed') {
            'narrow' => 'container pb-narrow',
            'wide' => 'container-fluid pb-wide',
            'full' => '',
            default => 'container',
        };
    }
    $d = $native ? [] : Layout::localize($s['data'] ?? [], (string) $s['type'], $loc);
    if (isset($ctx['p']['title'])) {
        // product templates: {product} is replaced by the name of the product being viewed
        array_walk_recursive($d, function (&$v) use ($ctx): void {
            if (is_string($v)) {
                $v = str_replace('{product}', (string) $ctx['p']['title'], $v);
            }
        });
    }
    $inner = $native
        ? $this->insert((string) $def['native'], $ctx)
        : $this->insert('blocks/' . $s['type'], [
            'd' => $d,
            'id' => (string) $s['id'],
            'st' => $st,
            'preview' => $preview,
            'ctx' => $ctx,
        ]);
    if (trim($inner) === '') {
        if (!$preview) {
            continue;
        }
        $inner = '<div class="container"><div class="pb-empty"><i class="bi bi-inbox"></i> ' . e(__('pb.empty_block', ['block' => __('pb.block_' . $s['type'])])) . '</div></div>';
    }
    if ($preview && !$live) {
        $classes[] = 'pb-offline';
    }
    $anchor = (string) ($st['anchor'] ?? '');
?>
<section class="<?= e(implode(' ', $classes)) ?>"<?= $anchor !== '' ? ' id="' . e($anchor) . '"' : '' ?><?= $styles !== [] ? ' style="' . e(implode(';', $styles)) . '"' : '' ?><?php if ($preview): ?> data-pb-id="<?= e((string) $s['id']) ?>" data-pb-label="<?= e(__('pb.block_' . $s['type'])) ?>"<?php endif; ?>>
<?php if ($native): ?><?= $inner ?><?php else: ?><?php if ($container !== ''): ?><div class="<?= e($container) ?>"><?= $inner ?></div><?php else: ?><?= $inner ?><?php endif; ?><?php endif; ?>
</section>
<?php endforeach; ?>
