<?php
declare(strict_types=1);

namespace App;

/**
 * Section-based page builder (Elementor-style) for the home page and custom pages.
 * A page is an ordered list of sections: {id, type, hidden, data}. Each type has a field schema used by
 * the visual editor, by the server-side sanitizer and by its template in app/views/sections/{type}.php.
 * Text supports tokens: {site}, {year}, {min_price}, {stat_channels}, {stat_vod}.
 */
final class Builder
{
    public const ICONS = ['bolt', 'tv', 'star', 'clock', 'lock', 'support', 'shield', 'globe', 'play', 'users', 'card', 'gift', 'check', 'chart', 'phone', 'android', 'monitor', 'chat', 'mail', 'grid', 'refresh', 'eye', 'doc', 'box', 'home', 'bell', 'user', 'receipt'];

    /** Section types: label, icon, description and fields. */
    public static function types(): array
    {
        $eyebrow = ['k' => 'eyebrow', 't' => 'text', 'l' => 'Small label above the title'];
        $title   = ['k' => 'title', 't' => 'text', 'l' => 'Title'];
        $intro   = ['k' => 'intro', 't' => 'textarea', 'l' => 'Intro text'];
        $btn     = static fn(string $n, string $l) => [['k' => $n . '_text', 't' => 'text', 'l' => $l . ' text'], ['k' => $n . '_url', 't' => 'url', 'l' => $l . ' link']];
        return [
            'hero' => ['label' => 'Hero banner', 'icon' => 'play', 'desc' => 'Big title with background photo, buttons and stats.', 'fields' => array_merge([
                ['k' => 'layout', 't' => 'select', 'l' => 'Layout', 'o' => ['center' => 'Centered', 'left' => 'Left aligned']],
                ['k' => 'height', 't' => 'select', 'l' => 'Height', 'o' => ['auto' => 'Fit content', 'tall' => 'Tall (80% of screen)', 'full' => 'Full screen']],
                $eyebrow, ['k' => 'title', 't' => 'text', 'l' => 'Title (H1)'], ['k' => 'subtitle', 't' => 'textarea', 'l' => 'Subtitle'], ['k' => 'text', 't' => 'textarea', 'l' => 'Small text'],
                ['k' => 'image', 't' => 'image', 'l' => 'Background photo'], ['k' => 'overlay', 't' => 'number', 'l' => 'Photo darkness (0–95)', 'min' => 0, 'max' => 95],
            ], $btn('btn1', 'Main button'), $btn('btn2', 'Second link'), [
                ['k' => 'ticks', 't' => 'list', 'l' => 'Check marks (one per line)'],
                ['k' => 'stats', 't' => 'repeater', 'l' => 'Stats', 'f' => [['k' => 'value', 't' => 'text', 'l' => 'Value'], ['k' => 'label', 't' => 'text', 'l' => 'Label']]],
                ['k' => 'scroll_hint', 't' => 'toggle', 'l' => 'Show scroll arrow'],
            ])],
            'chips' => ['label' => 'Quick links', 'icon' => 'grid', 'desc' => 'A row of rounded link buttons.', 'fields' => [
                ['k' => 'items', 't' => 'repeater', 'l' => 'Links', 'f' => [['k' => 'label', 't' => 'text', 'l' => 'Label'], ['k' => 'url', 't' => 'url', 'l' => 'Link']]],
            ]],
            'logos' => ['label' => 'Logo / category strip', 'icon' => 'tv', 'desc' => 'Scrolling strip of logos or category names.', 'fields' => [
                ['k' => 'title', 't' => 'text', 'l' => 'Small title'],
                ['k' => 'items', 't' => 'repeater', 'l' => 'Items', 'f' => [['k' => 'name', 't' => 'text', 'l' => 'Name'], ['k' => 'image', 't' => 'image', 'l' => 'Logo (optional)']]],
                ['k' => 'marquee', 't' => 'toggle', 'l' => 'Scroll automatically'],
                ['k' => 'note', 't' => 'text', 'l' => 'Note under the strip'],
            ]],
            'features' => ['label' => 'Feature cards', 'icon' => 'star', 'desc' => 'Grid of icon cards.', 'fields' => [
                $eyebrow, $title, $intro,
                ['k' => 'columns', 't' => 'select', 'l' => 'Columns', 'o' => ['2' => '2', '3' => '3', '4' => '4']],
                ['k' => 'style', 't' => 'select', 'l' => 'Card style', 'o' => ['cards' => 'Cards', 'glass' => 'Glass', 'plain' => 'Plain']],
                ['k' => 'items', 't' => 'repeater', 'l' => 'Cards', 'f' => [['k' => 'icon', 't' => 'icon', 'l' => 'Icon'], ['k' => 'title', 't' => 'text', 'l' => 'Title'], ['k' => 'text', 't' => 'textarea', 'l' => 'Text']]],
            ]],
            'showcase' => ['label' => 'App showcase', 'icon' => 'phone', 'desc' => 'Image in the middle with features on both sides.', 'fields' => [
                $eyebrow, $title, $intro, ['k' => 'image', 't' => 'image', 'l' => 'Image'],
                ['k' => 'items', 't' => 'repeater', 'l' => 'Features', 'f' => [['k' => 'icon', 't' => 'icon', 'l' => 'Icon'], ['k' => 'title', 't' => 'text', 'l' => 'Title'], ['k' => 'text', 't' => 'text', 'l' => 'Text']]],
            ]],
            'image_text' => ['label' => 'Image + text', 'icon' => 'doc', 'desc' => 'Photo next to a title, text, list and button.', 'fields' => array_merge([
                $eyebrow, $title, ['k' => 'text', 't' => 'md', 'l' => 'Text'], ['k' => 'bullets', 't' => 'list', 'l' => 'Bullet points (one per line)'],
                ['k' => 'image', 't' => 'image', 'l' => 'Image'], ['k' => 'side', 't' => 'select', 'l' => 'Image side', 'o' => ['right' => 'Right', 'left' => 'Left']],
            ], $btn('btn', 'Button'))],
            'plans' => ['label' => 'Pricing plans', 'icon' => 'card', 'desc' => 'Your active plans, loaded live from Plans & Prices.', 'fields' => [
                $eyebrow, $title, $intro, ['k' => 'note', 't' => 'text', 'l' => 'Note under the plans'],
            ]],
            'comparison' => ['label' => 'Comparison table', 'icon' => 'chart', 'desc' => 'You vs. the alternative, row by row.', 'fields' => [
                $eyebrow, $title, $intro, ['k' => 'col_us', 't' => 'text', 'l' => 'Your column title'], ['k' => 'col_them', 't' => 'text', 'l' => 'Other column title'],
                ['k' => 'rows', 't' => 'repeater', 'l' => 'Rows', 'f' => [['k' => 'label', 't' => 'text', 'l' => 'Row'], ['k' => 'us', 't' => 'text', 'l' => 'You'], ['k' => 'them', 't' => 'text', 'l' => 'Other']]],
            ]],
            'testimonials' => ['label' => 'Reviews', 'icon' => 'chat', 'desc' => 'Customer quotes with star ratings. Use real reviews only.', 'fields' => [
                $eyebrow, $title,
                ['k' => 'items', 't' => 'repeater', 'l' => 'Reviews', 'f' => [['k' => 'quote', 't' => 'textarea', 'l' => 'Quote'], ['k' => 'name', 't' => 'text', 'l' => 'Name'], ['k' => 'meta', 't' => 'text', 'l' => 'Detail (city, device…)'], ['k' => 'rating', 't' => 'number', 'l' => 'Stars (1–5)', 'min' => 1, 'max' => 5]]],
            ]],
            'steps' => ['label' => 'Steps', 'icon' => 'check', 'desc' => 'Numbered "how it works" steps.', 'fields' => [
                $eyebrow, $title,
                ['k' => 'items', 't' => 'repeater', 'l' => 'Steps', 'f' => [['k' => 'title', 't' => 'text', 'l' => 'Title'], ['k' => 'text', 't' => 'textarea', 'l' => 'Text']]],
            ]],
            'stats' => ['label' => 'Numbers band', 'icon' => 'chart', 'desc' => 'Big numbers in a row.', 'fields' => [
                ['k' => 'items', 't' => 'repeater', 'l' => 'Numbers', 'f' => [['k' => 'value', 't' => 'text', 'l' => 'Value'], ['k' => 'label', 't' => 'text', 'l' => 'Label']]],
            ]],
            'devices' => ['label' => 'Devices', 'icon' => 'monitor', 'desc' => 'Supported devices (from Settings → Home page).', 'fields' => [$eyebrow, $title]],
            'support' => ['label' => 'Support', 'icon' => 'support', 'desc' => 'Help block with your contact buttons.', 'fields' => array_merge([
                $eyebrow, $title, ['k' => 'text', 't' => 'textarea', 'l' => 'Text'],
                ['k' => 'show_contacts', 't' => 'toggle', 'l' => 'Show email / WhatsApp / Telegram buttons from Settings'],
            ], $btn('btn', 'Button'))],
            'faq' => ['label' => 'FAQ', 'icon' => 'doc', 'desc' => 'Questions and answers (also added to Google FAQ schema).', 'fields' => [
                $eyebrow, $title, ['k' => 'source', 't' => 'select', 'l' => 'Questions', 'o' => ['settings' => 'From Settings → Home page', 'custom' => 'Custom (below)']],
                ['k' => 'items', 't' => 'repeater', 'l' => 'Custom questions', 'f' => [['k' => 'q', 't' => 'text', 'l' => 'Question'], ['k' => 'a', 't' => 'textarea', 'l' => 'Answer']]],
            ]],
            'blog' => ['label' => 'Latest blog posts', 'icon' => 'doc', 'desc' => 'Your newest posts.', 'fields' => [$eyebrow, $title, ['k' => 'count', 't' => 'number', 'l' => 'How many', 'min' => 1, 'max' => 12]]],
            'cta' => ['label' => 'Call to action', 'icon' => 'bolt', 'desc' => 'Closing banner with buttons.', 'fields' => array_merge([
                $title, ['k' => 'text', 't' => 'textarea', 'l' => 'Text'], ['k' => 'small', 't' => 'text', 'l' => 'Small text'],
            ], $btn('btn1', 'Main button'), $btn('btn2', 'Second button'))],
            'text' => ['label' => 'Text block', 'icon' => 'doc', 'desc' => 'Title and formatted text.', 'fields' => [
                $eyebrow, $title, ['k' => 'body', 't' => 'md', 'l' => 'Text (## heading, - list, **bold**, [link](https://…))'],
                ['k' => 'width', 't' => 'select', 'l' => 'Width', 'o' => ['narrow' => 'Narrow', 'wide' => 'Wide']],
            ]],
            'video' => ['label' => 'Video', 'icon' => 'play', 'desc' => 'YouTube or Vimeo video.', 'fields' => [
                $eyebrow, $title, $intro, ['k' => 'provider', 't' => 'select', 'l' => 'Provider', 'o' => ['youtube' => 'YouTube', 'vimeo' => 'Vimeo']],
                ['k' => 'video', 't' => 'text', 'l' => 'Video link or ID'],
            ]],
            'spacer' => ['label' => 'Spacer / divider', 'icon' => 'grid', 'desc' => 'Empty space, optionally with a line.', 'fields' => [
                ['k' => 'size', 't' => 'number', 'l' => 'Height (px)', 'min' => 0, 'max' => 400], ['k' => 'line', 't' => 'toggle', 'l' => 'Show a line'],
            ]],
            'html' => ['label' => 'Custom HTML', 'icon' => 'box', 'desc' => 'Your own HTML (admins only). Scripts are allowed — paste only code you trust.', 'fields' => [
                ['k' => 'code', 't' => 'code', 'l' => 'HTML'],
            ]],
        ];
    }

    /** Style fields shared by every section. */
    public static function styleFields(): array
    {
        return [
            ['k' => 'bg', 't' => 'select', 'l' => 'Background', 'o' => ['none' => 'Page (default)', 'alt' => 'Slightly lighter', 'dark' => 'Darker', 'accent' => 'Accent glow', 'gradient' => 'Gradient', 'image' => 'Photo', 'custom' => 'Custom color']],
            ['k' => 'bg_color', 't' => 'color', 'l' => 'Custom background color'],
            ['k' => 'bg_image', 't' => 'image', 'l' => 'Background photo'],
            ['k' => 'text_color', 't' => 'color', 'l' => 'Text color (optional)'],
            ['k' => 'align', 't' => 'select', 'l' => 'Title alignment', 'o' => ['center' => 'Center', 'left' => 'Left']],
            ['k' => 'pad', 't' => 'select', 'l' => 'Spacing', 'o' => ['md' => 'Normal', 'sm' => 'Small', 'lg' => 'Large', 'none' => 'None']],
            ['k' => 'anchor', 't' => 'text', 'l' => 'Anchor ID (for links like #plans)'],
            ['k' => 'animate', 't' => 'toggle', 'l' => 'Fade in on scroll'],
            ['k' => 'hide_mobile', 't' => 'toggle', 'l' => 'Hide on phones'],
            ['k' => 'hide_desktop', 't' => 'toggle', 'l' => 'Hide on computers'],
        ];
    }

    /** Defaults for a newly added section of a type. */
    public static function defaults(string $type): array
    {
        $d = [
            'hero' => ['layout' => 'center', 'height' => 'tall', 'title' => '{site}', 'subtitle' => 'Live channels, sports and movies in one subscription', 'overlay' => 55, 'image' => 'assets/img/hero-bg.jpg', 'btn1_text' => 'Get started', 'btn1_url' => '#plans', 'btn2_text' => 'See plans', 'btn2_url' => '#plans', 'ticks' => "Instant activation\nNo contracts\nPay with crypto", 'stats' => [], 'scroll_hint' => true],
            'chips' => ['items' => [['label' => 'Sign in', 'url' => '/login'], ['label' => 'Plans & pricing', 'url' => '#plans']]],
            'logos' => ['title' => "A few of the categories you'll find inside", 'marquee' => true, 'items' => [['name' => 'Sports', 'image' => ''], ['name' => 'News', 'image' => ''], ['name' => 'Movies', 'image' => '']]],
            'features' => ['title' => 'Why choose us', 'columns' => '3', 'style' => 'cards', 'items' => [['icon' => 'bolt', 'title' => 'Fast activation', 'text' => 'Your login is ready minutes after payment.']]],
            'showcase' => ['title' => 'One app for every screen', 'image' => 'assets/img/devices.svg', 'items' => [['icon' => 'tv', 'title' => 'TV guide', 'text' => 'See what is on now and next.']]],
            'image_text' => ['title' => 'Your title', 'text' => 'Write something about this.', 'image' => 'assets/img/sports.jpg', 'side' => 'right'],
            'plans' => ['eyebrow' => 'Pricing', 'title' => 'Plans & pricing', 'intro' => 'One-time payments. Nothing renews automatically.'],
            'comparison' => ['title' => 'How we compare', 'col_us' => '{site}', 'col_them' => 'Cable TV', 'rows' => [['label' => 'Contract', 'us' => 'None', 'them' => '12–24 months']]],
            'testimonials' => ['title' => 'What subscribers say', 'items' => [['quote' => 'Replace with a real customer review.', 'name' => 'Customer name', 'meta' => '', 'rating' => 5]]],
            'steps' => ['title' => 'Start watching in 3 steps', 'items' => [['title' => 'Choose a plan', 'text' => 'Pick 1, 3, 6 or 12 months.'], ['title' => 'Pay with crypto', 'text' => 'BTC, USDT, ETH and more.'], ['title' => 'Press play', 'text' => 'Your login appears in your dashboard.']]],
            'stats' => ['items' => [['value' => 'HD / 4K', 'label' => 'Picture quality'], ['value' => '24/7', 'label' => 'Support']]],
            'devices' => ['eyebrow' => 'Devices', 'title' => 'Works on the screens you already own'],
            'support' => ['title' => 'Need help?', 'text' => 'Our team answers questions about setup, payments and renewals.', 'show_contacts' => true, 'btn_text' => 'Contact support', 'btn_url' => '/contact'],
            'faq' => ['eyebrow' => 'FAQ', 'title' => 'Questions, answered', 'source' => 'settings', 'items' => []],
            'blog' => ['eyebrow' => 'Blog', 'title' => 'Guides & news', 'count' => 3],
            'cta' => ['title' => 'Ready to start watching?', 'text' => 'Create your account in under a minute.', 'btn1_text' => 'Get started', 'btn1_url' => '/register'],
            'text' => ['title' => 'Title', 'body' => 'Your text here.', 'width' => 'narrow'],
            'video' => ['title' => 'Watch how it works', 'provider' => 'youtube', 'video' => ''],
            'spacer' => ['size' => 60, 'line' => false],
            'html' => ['code' => ''],
        ][$type] ?? [];
        return $d + ['bg' => 'none', 'align' => 'center', 'pad' => 'md', 'animate' => true];
    }

    /** Every field of a type with an empty value, so templates never hit undefined keys. */
    public static function blank(string $type): array
    {
        $out = [];
        foreach (array_merge(self::types()[$type]['fields'] ?? [], self::styleFields()) as $f) {
            $out[$f['k']] = match ($f['t']) {
                'repeater' => [],
                'toggle'   => false,
                'number'   => $f['min'] ?? 0,
                'select'   => (string) array_key_first($f['o']),
                default    => '',
            };
        }
        return $out;
    }

    public static function newSection(string $type, array $data = [], bool $hidden = false): array
    {
        return ['id' => bin2hex(random_bytes(5)), 'type' => $type, 'hidden' => $hidden, 'data' => array_replace(self::defaults($type), $data)];
    }

    /** The default home page, structured like a modern streaming landing page. All copy is editable. */
    public static function homeTemplate(): array
    {
        $s = [];
        $s[] = self::newSection('hero', [
            'eyebrow' => '', 'subtitle' => 'Live channels, sports, movies and series in one subscription', 'text' => 'Streaming on your Fire TV, Smart TV, Android, iPhone and computer tonight.',
            'stats' => [['value' => '{stat_channels}', 'label' => 'Live channels'], ['value' => '{stat_vod}', 'label' => 'Movies & series'], ['value' => 'HD / 4K', 'label' => 'Picture quality']],
        ]);
        $s[] = self::newSection('chips', ['pad' => 'sm', 'items' => [
            ['label' => 'Sign in', 'url' => '/login'], ['label' => 'Download the app', 'url' => '/devices'], ['label' => 'Plans & pricing', 'url' => '#plans'],
            ['label' => 'Setup guides', 'url' => '/devices'], ['label' => 'FAQ', 'url' => '#faq'], ['label' => '24/7 support', 'url' => '/contact'],
        ]]);
        $s[] = self::newSection('logos', ['bg' => 'alt', 'pad' => 'sm', 'items' => array_map(static fn($n) => ['name' => $n, 'image' => ''], ['Sports', 'News', 'Movies', 'Series', 'Kids', 'Documentaries', 'Music', 'Latino', 'Arabic', 'European', 'Asian', 'PPV events']), 'note' => 'All trademarks belong to their owners.']);
        $s[] = self::newSection('features', ['eyebrow' => 'What is {site}?', 'title' => 'Everything plays in one app', 'intro' => 'No contracts, no box to rent and nothing renews automatically.', 'columns' => '4', 'style' => 'glass', 'items' => [
            ['icon' => 'bolt', 'title' => 'Watching in minutes', 'text' => 'Pick a plan, pay, and your login is ready in your dashboard with a setup guide.'],
            ['icon' => 'globe', 'title' => 'Channels from many countries', 'text' => 'American, British, Latino, European, Arabic and Asian channels side by side.'],
            ['icon' => 'tv', 'title' => 'Sharp picture, HD to 4K', 'text' => 'The player adapts to your connection so live TV stays crisp on any screen.'],
            ['icon' => 'shield', 'title' => 'Built for smooth playback', 'text' => 'Reliable servers keep streams steady on busy game nights.'],
        ]]);
        $s[] = self::newSection('showcase', ['bg' => 'accent', 'eyebrow' => 'The app', 'title' => 'One app for the TV, the phone and everything in between', 'items' => [
            ['icon' => 'grid', 'title' => 'A fresh look', 'text' => 'A clean layout made for TVs and phones.'],
            ['icon' => 'clock', 'title' => 'TV guide built in', 'text' => 'See what is on now and next.'],
            ['icon' => 'chart', 'title' => 'Scores while you watch', 'text' => 'Follow the game without leaving it.'],
            ['icon' => 'users', 'title' => 'Profiles for everyone', 'text' => 'Separate lists for each person.'],
            ['icon' => 'refresh', 'title' => 'Pick up where you left off', 'text' => 'Start on the phone, finish on the TV.'],
            ['icon' => 'star', 'title' => 'Your own lists', 'text' => 'Save favourites into collections.'],
            ['icon' => 'play', 'title' => 'Catch up', 'text' => 'Replay shows you missed where available.'],
            ['icon' => 'lock', 'title' => 'Parental controls', 'text' => 'PIN-lock adult and late-night content.'],
        ]]);
        $s[] = self::newSection('plans', ['anchor' => 'plans', 'eyebrow' => 'Pricing', 'title' => '{site} plans & pricing', 'intro' => 'Clear prices with no hidden fees. Every plan includes all channels and the full movie and series library.', 'note' => 'One-time payment. Nothing renews automatically.']);
        $s[] = self::newSection('comparison', ['bg' => 'alt', 'eyebrow' => 'Compare', 'title' => '{site} vs cable: what you get for the money', 'intro' => 'A side-by-side look before you switch.', 'rows' => [
            ['label' => 'Price', 'us' => 'From {min_price}/month', 'them' => 'Often $80+ per month'],
            ['label' => 'Contract', 'us' => 'None', 'them' => 'Usually 12–24 months'],
            ['label' => 'Equipment', 'us' => 'Your own devices', 'them' => 'Rented box'],
            ['label' => 'Installation', 'us' => 'Instant, no visit', 'them' => 'Technician appointment'],
            ['label' => 'Phone & tablet', 'us' => 'Included', 'them' => 'Limited or extra'],
            ['label' => 'Renewal', 'us' => 'You choose, nothing auto-renews', 'them' => 'Automatic billing'],
        ]]);
        $s[] = self::newSection('image_text', ['eyebrow' => 'Sports', 'title' => 'Live sports, included in every plan', 'text' => 'Football Sundays, basketball nights, fight cards and soccer from around the world, live in HD. Sports channels come with every subscription, with no add-on packs to buy.', 'bullets' => "Football, basketball, soccer and more\nPay-per-view events where available\nMulti-language commentary", 'btn_text' => 'See plans', 'btn_url' => '#plans']);
        $s[] = self::newSection('testimonials', ['eyebrow' => 'Reviews', 'title' => 'What subscribers say', 'items' => [
            ['quote' => 'Example review — replace with real feedback from your customers before showing this section.', 'name' => 'Customer name', 'meta' => 'City · Device', 'rating' => 5],
            ['quote' => 'Example review — only publish genuine reviews you have permission to use.', 'name' => 'Customer name', 'meta' => 'City · Device', 'rating' => 5],
            ['quote' => 'Example review — keep this section hidden until you have real ones.', 'name' => 'Customer name', 'meta' => 'City · Device', 'rating' => 5],
        ]], true);
        $s[] = self::newSection('steps', ['bg' => 'alt', 'eyebrow' => 'How it works']);
        $s[] = self::newSection('support', ['eyebrow' => 'Support', 'title' => 'Customer service, any hour of the day', 'text' => 'Stuck on a login, an install or an error code? Our team helps with setup, renewals and payments.']);
        $s[] = self::newSection('faq', ['anchor' => 'faq', 'bg' => 'alt']);
        $s[] = self::newSection('cta', ['title' => 'Switch to {site} tonight', 'text' => 'Every channel, film and series on every screen in your home, from {min_price}/month.', 'btn1_text' => 'Get started', 'btn1_url' => '#plans', 'btn2_text' => 'Create account', 'btn2_url' => '/register']);
        return $s;
    }

    // ---------------------------------------------------------------- sanitizing

    public static function safeUrl(string $u): string
    {
        $u = trim($u);
        if ($u === '') {
            return '';
        }
        if (preg_match('/[\x00-\x1f\s"<>]/', $u)) {
            return '';
        }
        if (preg_match('#^(https?://|mailto:|tel:|\#|/)#i', $u) || preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-/.]*(\?[^\#]*)?(\#[\w\-]*)?$#', $u)) {
            return preg_match('#^(javascript|data|vbscript):#i', $u) ? '' : mb_substr($u, 0, 500);
        }
        return '';
    }

    public static function safeImage(string $u): string
    {
        $u = trim($u);
        if (preg_match('#^https://[^\s"<>]+$#i', $u)) {
            return mb_substr($u, 0, 500);
        }
        return (preg_match('#^(assets|uploads)/[A-Za-z0-9_\-/.]+\.(jpe?g|png|webp|gif|svg)$#i', $u) && !str_contains($u, '..')) ? $u : '';
    }

    private static function clean(array $field, mixed $v): mixed
    {
        $str = static fn($x, int $n) => mb_substr(str_replace("\r", '', is_scalar($x) ? (string) $x : ''), 0, $n);
        switch ($field['t']) {
            case 'text':
                return trim($str($v, 300));
            case 'textarea':
            case 'list':
                return trim($str($v, 3000));
            case 'md':
                return trim($str($v, 20000));
            case 'code':
                return $str($v, 50000);
            case 'url':
                return self::safeUrl($str($v, 500));
            case 'image':
                return self::safeImage($str($v, 500));
            case 'color':
                return preg_match('/^#[0-9a-fA-F]{6}$/', (string) $v) ? (string) $v : '';
            case 'toggle':
                return (bool) $v;
            case 'number':
                return max($field['min'] ?? 0, min($field['max'] ?? 100000, (int) $v));
            case 'icon':
                return in_array($v, self::ICONS, true) ? $v : 'star';
            case 'select':
                return array_key_exists((string) $v, $field['o']) ? (string) $v : (string) array_key_first($field['o']);
            case 'repeater':
                $out = [];
                foreach (array_slice(is_array($v) ? $v : [], 0, 60) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $row = [];
                    foreach ($field['f'] as $sf) {
                        $row[$sf['k']] = self::clean($sf, $item[$sf['k']] ?? '');
                    }
                    $out[] = $row;
                }
                return $out;
        }
        return '';
    }

    /** Validate a whole page coming from the editor. Unknown types and fields are dropped. */
    public static function sanitize(mixed $sections): array
    {
        $types = self::types();
        $out   = [];
        foreach (array_slice(is_array($sections) ? $sections : [], 0, 80) as $s) {
            if (!is_array($s) || !isset($types[$s['type'] ?? ''])) {
                continue;
            }
            $type = $s['type'];
            $in   = is_array($s['data'] ?? null) ? $s['data'] : [];
            $data = [];
            foreach (array_merge($types[$type]['fields'], self::styleFields()) as $f) {
                $data[$f['k']] = self::clean($f, $in[$f['k']] ?? (self::defaults($type)[$f['k']] ?? ''));
            }
            $data['anchor'] = preg_replace('/[^a-z0-9\-]/', '', strtolower((string) $data['anchor']));
            $out[] = [
                'id'     => preg_match('/^[a-z0-9]{4,16}$/', (string) ($s['id'] ?? '')) ? $s['id'] : bin2hex(random_bytes(5)),
                'type'   => $type,
                'hidden' => !empty($s['hidden']),
                'data'   => $data,
            ];
        }
        return $out;
    }

    // ---------------------------------------------------------------- rendering

    public static function tokens(): array
    {
        static $t = null;
        if ($t === null) {
            $min = 0.0;
            foreach (DB::all('SELECT price, months FROM plans WHERE active = 1') as $p) {
                $m   = (float) $p['price'] / max(1, (int) $p['months']);
                $min = $min === 0.0 ? $m : min($min, $m);
            }
            $t = ['{site}' => (string) setting('site_name'), '{year}' => gmdate('Y'), '{min_price}' => $min > 0 ? money($min) : '', '{stat_channels}' => (string) setting('stat_channels'), '{stat_vod}' => (string) setting('stat_vod')];
        }
        return $t;
    }

    private static function applyTokens(mixed $v): mixed
    {
        if (is_string($v)) {
            return strtr($v, self::tokens());
        }
        if (is_array($v)) {
            return array_map([self::class, 'applyTokens'], $v);
        }
        return $v;
    }

    public static function href(string $u): string
    {
        if ($u === '' || preg_match('#^(https?://|mailto:|tel:|\#)#i', $u)) {
            return $u;
        }
        return url(ltrim($u, '/'));
    }

    public static function img(string $u): string
    {
        return $u === '' ? '' : (preg_match('#^https?://#', $u) ? $u : url($u));
    }

    /** Render sections to HTML. $editor adds data attributes used by the visual editor. */
    public static function render(array $sections, array $ctx = [], bool $editor = false): string
    {
        $html = '';
        foreach ($sections as $i => $s) {
            if (!empty($s['hidden']) && !$editor) {
                continue;
            }
            $type = (string) ($s['type'] ?? '');
            $file = APP_ROOT . '/app/views/sections/' . preg_replace('/[^a-z_]/', '', $type) . '.php';
            if (!is_file($file)) {
                continue;
            }
            $d   = self::applyTokens(array_replace(self::blank($type), self::defaults($type), (array) ($s['data'] ?? [])));
            $cls = ['sb', 'sb-' . $type, 'bg-' . ($d['bg'] ?? 'none'), 'pad-' . ($d['pad'] ?? 'md'), 'al-' . ($d['align'] ?? 'center')];
            if (!empty($d['animate']) && !$editor && $i > 0) {
                $cls[] = 'reveal';
            }
            if (!empty($d['hide_mobile'])) {
                $cls[] = 'hide-m';
            }
            if (!empty($d['hide_desktop'])) {
                $cls[] = 'hide-d';
            }
            if (!empty($s['hidden'])) {
                $cls[] = 'sb-hidden';
            }
            $style = [];
            if (($d['bg'] ?? '') === 'custom' && !empty($d['bg_color'])) {
                $style[] = '--sb-bg:' . $d['bg_color'];
            }
            if (($d['bg'] ?? '') === 'image' && !empty($d['bg_image'])) {
                $style[] = "--sb-img:url('" . str_replace(["'", '\\'], '', self::img($d['bg_image'])) . "')";
            }
            if (!empty($d['text_color'])) {
                $style[] = '--sb-text:' . $d['text_color'];
                $cls[]   = 'has-text';
            }
            $attrs = ' class="' . e(implode(' ', $cls)) . '"';
            if (!empty($d['anchor'])) {
                $attrs .= ' id="' . e($d['anchor']) . '"';
            }
            if ($style) {
                $attrs .= ' style="' . e(implode(';', $style)) . '"';
            }
            if ($editor) {
                $attrs .= ' data-sb-index="' . (int) $i . '" data-sb-label="' . e(self::types()[$type]['label'] ?? $type) . '"';
            }
            $html .= (static function (string $__file, array $d, array $ctx, string $attrs): string {
                ob_start();
                include $__file;
                return (string) ob_get_clean();
            })($file, $d, $ctx, $attrs);
        }
        return $html;
    }

    /** FAQ entries a page shows (for FAQPage schema). */
    public static function faqItems(array $sections): array
    {
        foreach ($sections as $s) {
            if (($s['type'] ?? '') === 'faq' && empty($s['hidden'])) {
                if (($s['data']['source'] ?? 'settings') === 'custom') {
                    return array_map(static fn($i) => [$i['q'], $i['a']], array_filter($s['data']['items'] ?? [], static fn($i) => ($i['q'] ?? '') !== ''));
                }
                return Settings::lines('faq');
            }
        }
        return [];
    }

    /** Video link or id → safe embed URL. */
    public static function embed(string $provider, string $v): string
    {
        $v = trim($v);
        if ($provider === 'vimeo') {
            return preg_match('#(?:vimeo\.com/(?:video/)?)?(\d{5,12})#', $v, $m) ? 'https://player.vimeo.com/video/' . $m[1] : '';
        }
        if (preg_match('#(?:youtu\.be/|v=|embed/|shorts/)([A-Za-z0-9_-]{11})#', $v, $m) || preg_match('#^([A-Za-z0-9_-]{11})$#', $v, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1];
        }
        return '';
    }
}
