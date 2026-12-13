<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Construction des demandes envoyées aux modèles (modifiables par l'utilisateur avant envoi).
 * Les images sont décrites en anglais (meilleure compréhension des modèles d'image) ; le texte final
 * n'est pas demandé dans l'image : il est posé en calques modifiables dans l'éditeur.
 */
final class AiPrompts
{
    public const STYLE_HINTS = [
        'minimalist' => 'minimalist, clean composition, generous negative space, restrained palette',
        'luxury' => 'luxury, refined, premium materials, subtle gold accents, elegant lighting',
        'modern' => 'modern, contemporary, bold geometric shapes, crisp',
        'corporate' => 'corporate, professional, trustworthy, structured grid',
        'moroccan' => 'Moroccan visual culture, zellige tile patterns, arches, warm terracotta and majorelle blue, artisanal textures',
        'traditional' => 'traditional, classic ornamentation, heritage craftsmanship',
        'elegant' => 'elegant, graceful, soft light, delicate details',
        'vintage' => 'vintage, retro print texture, muted tones, aged paper feel',
        'creative' => 'creative, playful, unexpected composition, vivid',
        'premium' => 'premium, high-end commercial photography look, polished',
        'islamic' => 'Islamic geometric art, arabesque patterns, symmetry, calligraphic flourishes without readable words',
        'industrial' => 'industrial, raw materials, steel and concrete textures, utilitarian',
    ];

    public const CATEGORY_HINTS = [
        'business_card' => 'business card background design', 'flyer' => 'promotional flyer artwork', 'brochure' => 'brochure cover artwork',
        'invitation' => 'invitation card design', 'menu' => 'restaurant menu background', 'certificate' => 'certificate border and background',
        'sticker' => 'die-cut sticker illustration', 'cosmetic_label' => 'cosmetic product label artwork', 'packaging' => 'packaging artwork',
        'poster' => 'poster artwork', 'wall_art' => 'decorative wall art', 'social' => 'social media advertising visual', 'banner' => 'large format banner artwork',
        'signage' => 'shop signage artwork', 'logo' => 'logo concept', 'other' => 'graphic design artwork',
    ];

    /** Demande d'image à partir du brief du générateur. */
    public static function design(array $b): string
    {
        $parts = [];
        $parts[] = 'Create a ' . (self::CATEGORY_HINTS[$b['category'] ?? 'other'] ?? 'graphic design artwork') . '.';
        if (!empty($b['description'])) {
            $parts[] = 'Subject and content: ' . trim((string) $b['description']) . '.';
        }
        if (!empty($b['style']) && isset(self::STYLE_HINTS[$b['style']])) {
            $parts[] = 'Style: ' . self::STYLE_HINTS[$b['style']] . '.';
        }
        if (!empty($b['palette'])) {
            $parts[] = 'Colour palette: ' . trim((string) $b['palette']) . '.';
        }
        if (!empty($b['audience'])) {
            $parts[] = 'Target audience: ' . trim((string) $b['audience']) . '.';
        }
        if (!empty($b['brand'])) {
            $parts[] = 'Brand context: ' . trim((string) $b['brand']) . '.';
        }
        if (!empty($b['ratio'])) {
            $parts[] = 'Composition designed for a ' . $b['ratio'] . ' format.';
        }
        if (empty($b['allow_text'])) {
            $parts[] = 'Do not render any text, letters, numbers or logos in the image; leave clean, uncluttered areas where headline and contact details will be added later as editable typography.';
        } elseif (!empty($b['language'])) {
            $parts[] = 'Any short text shown must be in ' . self::langName((string) $b['language']) . ' and spelled exactly.';
        }
        $parts[] = 'High quality, print-ready level of detail, no watermark, no borders.';
        if (!empty($b['instructions'])) {
            $parts[] = trim((string) $b['instructions']);
        }
        return implode(' ', $parts);
    }

    public static function langName(string $l): string
    {
        return ['fr' => 'French', 'ar' => 'Modern Standard Arabic', 'darija' => 'Moroccan Darija', 'en' => 'English'][$l] ?? 'French';
    }

    /** Demandes de retouche prédéfinies (modifiables). */
    public static function edit(string $preset, string $extra = ''): string
    {
        $p = [
            'replace_bg' => 'Replace only the background with: ' . ($extra ?: 'a clean, softly lit studio background') . '. Keep the main subject exactly as it is: same shape, colours, proportions, text, labels and logos.',
            'remove_object' => 'Remove the object in the masked area and reconstruct the background naturally. Do not change anything outside the masked area.' . ($extra ? ' ' . $extra : ''),
            'expand' => 'Extend the image into the transparent areas so it continues the scene seamlessly, matching perspective, light and texture. Keep the original area unchanged.' . ($extra ? ' ' . $extra : ''),
            'enhance' => 'Enhance this photo: improve sharpness, lighting and colour balance naturally, reduce noise, without altering the content, faces, text or logos.' . ($extra ? ' ' . $extra : ''),
            'restore' => 'Restore this old or damaged photo: remove scratches, dust and stains, recover detail, keep the same people, composition and expressions.' . ($extra ? ' ' . $extra : ''),
            'isolate' => 'Isolate the main subject on a fully transparent background. Keep the subject identical, with clean edges.' . ($extra ? ' ' . $extra : ''),
            'variation' => 'Create a variation of this design with the same subject, layout intent and palette, but a fresh composition.' . ($extra ? ' ' . $extra : ''),
            'color' => 'Correct the colours: neutral white balance, natural skin tones, balanced contrast. Do not change the content.' . ($extra ? ' ' . $extra : ''),
        ];
        return $p[$preset] ?? $extra;
    }

    /** Scène de photographie produit (fond seul : le produit détouré est posé par-dessus, inchangé). */
    public static function productScene(string $scene, string $style, string $lighting): string
    {
        return 'Professional commercial product photography background scene, empty, without any product: ' . trim($scene) . '. '
            . ($style ? 'Mood: ' . (self::STYLE_HINTS[$style] ?? $style) . '. ' : '')
            . 'Lighting: ' . ($lighting ?: 'soft studio lighting with gentle shadows') . '. A clear, well-lit podium or surface in the centre foreground where a product will be placed. '
            . 'Photorealistic, shallow depth of field, no text, no logos, no people.';
    }

    public static function logo(array $b): string
    {
        return 'Logo concept for "' . trim((string) ($b['name'] ?? '')) . '"' . (!empty($b['activity']) ? ', a ' . trim((string) $b['activity']) : '') . '. '
            . (!empty($b['style']) ? 'Style: ' . (self::STYLE_HINTS[$b['style']] ?? $b['style']) . '. ' : '')
            . (!empty($b['palette']) ? 'Colours: ' . $b['palette'] . '. ' : '')
            . 'Flat vector-style mark, simple shapes, strong silhouette, works in one colour, centred on a plain white background, no mockup, no gradients unless essential.'
            . (!empty($b['instructions']) ? ' ' . $b['instructions'] : '');
    }

    /* ------------------------------------------------------------------ Textes */

    public const COPY_TYPES = ['headline', 'product_description', 'social_caption', 'slogan', 'cta', 'brochure', 'flyer', 'packaging', 'video_script', 'voiceover_darija', 'marketing'];
    public const TONES = ['professional', 'friendly', 'luxury', 'fun', 'urgent', 'inspiring', 'formal'];
    public const PLATFORMS = ['instagram', 'facebook', 'tiktok', 'whatsapp', 'print', 'website', 'packaging', 'radio', 'video'];
    public const LANGUAGES = ['fr', 'ar', 'darija', 'en'];

    public static function copySystem(): string
    {
        return 'You are a senior advertising copywriter for HO CREATIVE, a printing and advertising agency in Morocco. '
            . 'Write persuasive, accurate marketing copy for Moroccan audiences. Never invent prices, phone numbers, addresses, guarantees or claims that are not in the brief; '
            . 'when such details are needed, use a placeholder in square brackets such as [téléphone]. '
            . 'Moroccan Darija must be natural spoken Darija written in Arabic script, not Modern Standard Arabic. Arabic text must be correctly spelled. '
            . 'Return only the JSON requested.';
    }

    public static function copy(array $in): string
    {
        $type = in_array($in['type'] ?? '', self::COPY_TYPES, true) ? $in['type'] : 'marketing';
        $lang = in_array($in['language'] ?? '', self::LANGUAGES, true) ? $in['language'] : 'fr';
        $len = ['short' => 'very short (punchy)', 'medium' => 'medium length', 'long' => 'long and detailed'][$in['length'] ?? 'medium'] ?? 'medium length';
        $n = max(1, min(6, (int) ($in['variants'] ?? 3)));
        $what = [
            'headline' => 'advertising headlines', 'product_description' => 'product descriptions', 'social_caption' => 'social media captions with relevant hashtags',
            'slogan' => 'promotional slogans', 'cta' => 'call-to-action texts', 'brochure' => 'brochure content with sections', 'flyer' => 'flyer text (headline, offer, details, call to action)',
            'packaging' => 'packaging descriptions', 'video_script' => 'short video scripts with scenes and voice-over lines', 'voiceover_darija' => 'voice-over scripts in Moroccan Darija for radio or video',
            'marketing' => 'marketing texts',
        ][$type];
        if ($type === 'voiceover_darija') {
            $lang = 'darija';
        }
        return "Write {$n} distinct {$what}.\n"
            . 'Language: ' . self::langName($lang) . ".\n"
            . 'Tone: ' . (in_array($in['tone'] ?? '', self::TONES, true) ? $in['tone'] : 'professional') . ".\n"
            . 'Platform: ' . (in_array($in['platform'] ?? '', self::PLATFORMS, true) ? $in['platform'] : 'print') . ".\n"
            . 'Length: ' . $len . ".\n"
            . (!empty($in['audience']) ? 'Audience: ' . trim((string) $in['audience']) . ".\n" : '')
            . 'Brief: ' . trim((string) ($in['brief'] ?? '')) . "\n"
            . 'For each variant fill: headline (short title or hook), body (main text; scripts as numbered lines), cta (call to action, may be empty), hashtags (list, may be empty).';
    }

    public static function copySchema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['variants'], 'properties' => [
            'variants' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['headline', 'body', 'cta', 'hashtags'], 'properties' => [
                'headline' => ['type' => 'string'], 'body' => ['type' => 'string'], 'cta' => ['type' => 'string'], 'hashtags' => ['type' => 'array', 'items' => ['type' => 'string']],
            ]]],
        ]];
    }

    public static function brand(array $b): string
    {
        return "Create a brand identity proposal for a business in Morocco.\n"
            . 'Business name (may be empty if names are requested): ' . trim((string) ($b['name'] ?? '')) . "\n"
            . 'Activity: ' . trim((string) ($b['activity'] ?? '')) . "\n"
            . 'Values / personality: ' . trim((string) ($b['values'] ?? '')) . "\n"
            . 'Audience: ' . trim((string) ($b['audience'] ?? '')) . "\n"
            . 'Preferred style: ' . (self::STYLE_HINTS[$b['style'] ?? ''] ?? 'open') . "\n"
            . 'Language for names and taglines: ' . self::langName((string) ($b['language'] ?? 'fr')) . "\n"
            . 'Give: 6 brand name suggestions with rationale (keep the given name first if one is provided), a palette of 5 colours (hex, role), '
            . 'typography pairs available on Google Fonts (include one Arabic-capable font such as Cairo, Tajawal, Amiri or Noto Kufi Arabic), 3 taglines, '
            . 'a short identity concept, and 3 English prompts for logo concept images (flat vector style, plain white background, no text).';
    }

    public static function brandSchema(): array
    {
        $str = ['type' => 'string'];
        return ['type' => 'object', 'additionalProperties' => false, 'required' => ['names', 'palette', 'typography', 'taglines', 'concept', 'logo_prompts'], 'properties' => [
            'names' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'rationale'], 'properties' => ['name' => $str, 'rationale' => $str]]],
            'palette' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['name', 'hex', 'role'], 'properties' => ['name' => $str, 'hex' => $str, 'role' => $str]]],
            'typography' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['role', 'font', 'reason'], 'properties' => ['role' => $str, 'font' => $str, 'reason' => $str]]],
            'taglines' => ['type' => 'array', 'items' => $str],
            'concept' => $str,
            'logo_prompts' => ['type' => 'array', 'items' => $str],
        ]];
    }
}
