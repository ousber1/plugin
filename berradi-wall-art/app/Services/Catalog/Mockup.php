<?php

declare(strict_types=1);

namespace App\Services\Catalog;

/**
 * Live photo preview on the product page: the customer's photo and text drawn on a mock-up of the object
 * (mug, phone case, keychain…) in the browser, before ordering. The photo never leaves the private upload; the
 * drawing is done by public/assets/js/mockup.js. Chosen per product (Produits → modifier), or found automatically.
 */
final class Mockup
{
    /** Mock-ups drawn by mockup.js. */
    public const SHAPES = [
        'mug', 'bottle', 'tshirt', 'cushion', 'puzzle', 'notebook', 'keychain', 'phone', 'mousepad', 'magnets', 'globe',
        'lamp', 'block', 'music', 'wood', 'cutname', 'neon', 'box', 'poster', 'canvas',
        'robe', 'robe2', 'towel', 'lamp_heart',
    ];

    /** Template SKUs → mock-up (the SKU of a copy, "MUG-PHOTO-2", counts too). */
    private const SKU = [
        'MUG-PHOTO' => 'mug', 'MUG-MAGIC' => 'mug', 'GOURDE' => 'bottle', 'TSHIRT' => 'tshirt', 'COUSSIN' => 'cushion',
        'PUZZLE' => 'puzzle', 'CARNET-A5' => 'notebook', 'PORTE-CLES-BOIS' => 'wood', 'PLANCHE-GRAVEE' => 'wood',
        'BOITE-BOIS' => 'wood', 'LAMPE-LED' => 'lamp', 'CADRE-BOIS-GRAVE' => 'wood', 'PRENOM-BOIS' => 'cutname',
        'SOUS-VERRES' => 'wood', 'PORTE-CLES-CUIR' => 'wood', 'MARQUE-PAGE' => 'wood', 'PLAQUE-ACRYLIQUE' => 'block',
        'KEY-ACRYL-PHOTO' => 'keychain', 'KEY-PHOTO-METAL' => 'keychain', 'CASE-PHOTO' => 'phone',
        'MOUSEPAD-PHOTO' => 'mousepad', 'GLOBE-PHOTO' => 'globe', 'MAGNETS-PHOTO' => 'magnets', 'LED-PHOTO-ROUND' => 'lamp',
        'PLAQUE-SPOTIFY' => 'music', 'PLAQUE-WOOD-NAME' => 'wood', 'ACRYL-PHOTO-BLOCK' => 'block', 'NEON-CUSTOM' => 'neon',
        'NAME-3D-DECOR' => 'cutname', 'CANVAS-FAMILY-NAME' => 'canvas', 'CANVAS-WEDDING' => 'canvas',
        // v3.4 embroidered linen & LED lamps
        'ROBE-COUPLE' => 'robe2', 'ROBE-HOODED' => 'robe', 'ROBE-KIDS' => 'robe', 'ROBE-SATIN' => 'robe', 'TOWEL-SET' => 'towel',
        'BOX-SPA' => 'box', 'LED-NIGHT-PHOTO' => 'lamp', 'LED-MOON' => 'lamp', 'LED-HEART-HER' => 'lamp_heart', 'LED-NAME' => 'neon',
        'LED-LIGHTBOX' => 'block', 'LED-CRYSTAL' => 'block',
    ];

    /** Words in the product title → mock-up, for the owner's own products. */
    private const WORDS = [
        'mug' => 'mug', 'tasse' => 'mug', 'gourde' => 'bottle', 'bouteille' => 'bottle', 't-shirt' => 'tshirt', 'tshirt' => 'tshirt',
        'sweat' => 'tshirt', 'coussin' => 'cushion', 'puzzle' => 'puzzle', 'carnet' => 'notebook', 'cahier' => 'notebook',
        'coque' => 'phone', 'porte-clé' => 'keychain', 'porte-clés' => 'keychain', 'porte-cle' => 'keychain', 'tapis de souris' => 'mousepad',
        'magnet' => 'magnets', 'aimant' => 'magnets', 'boule' => 'globe', 'globe' => 'globe', 'lampe' => 'lamp', 'néon' => 'neon',
        'neon' => 'neon', 'peignoir' => 'robe', 'serviette' => 'towel', 'coffret' => 'box', 'box' => 'box', 'bloc' => 'block', 'acrylique' => 'block',
    ];

    /** Text fields never written on the object (technical details for the workshop). */
    private const NOT_PRINTED = ['model', 'link', 'colors', 'back', 'plate', 'time', 'weight', 'height', 'note', 'brand', 'logo', 'photo_2', 'subtext', 'subtitle'];

    /** The mock-up of a product page, or null (no preview). */
    public static function of(array $p): ?string
    {
        $fields = $p['personalization'] ?? [];
        if ($fields === []) {
            return null;
        }
        $own = (string) ($p['mockup'] ?? '');
        if ($own === 'none') {
            return null;
        }
        if (in_array($own, self::SHAPES, true)) {
            return $own;
        }
        return self::guess((string) ($p['sku'] ?? ''), (string) ($p['product_type'] ?? ''), (string) ($p['title'] ?? ''));
    }

    public static function guess(string $sku, string $type, string $title): ?string
    {
        $base = preg_replace('/-\d+$/', '', strtoupper($sku)) ?? '';
        if (isset(self::SKU[$base])) {
            return self::SKU[$base];
        }
        $t = mb_strtolower($title);
        foreach (self::WORDS as $word => $shape) {
            if (str_contains($t, $word)) {
                return $shape;
            }
        }
        return match ($type) {
            'poster', 'photo_print', 'framed', 'limited' => 'poster',
            'canvas', 'multi_panel' => 'canvas',
            'laser_engraving' => 'wood',
            'laser_cut' => 'cutname',
            'textile' => 'tshirt',
            'stationery' => 'notebook',
            default => null,
        };
    }

    /** Keys of the (at most 2) text fields written on the mock-up, in page order. */
    public static function lines(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (in_array($f['field_type'], ['text', 'textarea', 'date'], true) && !in_array($f['field_key'], self::NOT_PRINTED, true)) {
                $out[] = (string) $f['field_key'];
            }
        }
        return array_slice($out, 0, 2);
    }
}
