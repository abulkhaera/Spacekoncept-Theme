<?php
/**
 * Spacekoncept theme foundation.
 *
 * @package Spacekoncept
 */

declare(strict_types=1);

namespace Spacekoncept\Theme;

defined('ABSPATH') || exit;

const VERSION = '0.5.85';

require_once __DIR__ . '/includes/journal.php';

/** Pages-12 presentation is confined to the reviewed existing page records. */
function pages12_policy(): bool
{
    // Legal pages: the original list, the Privacy Policy page, and any page set to the
    // "Spacekoncept policy document" template (sidebar "On this page" layout).
    return is_page([2403, 2543, 2544, 4002, 2542, 4003, 'privacy-policy'])
        || (is_page() && 'page-policy' === get_page_template_slug(get_queried_object_id()));
}

add_filter('body_class', static function (array $classes): array {
    if (is_page([2393, 2395, 2396, 2397, 2394])) { $classes[] = 'sk-pages12-marketing'; }
    if (pages12_policy()) { $classes[] = 'sk-pages12-policy'; }
    return $classes;
});

// Presentation only: the canonical legal bodies and bilingual metadata are
// never rewritten. Legacy documents without an H1 use the existing page title.
add_filter('render_block_core/post-content', static function (string $html): string {
    if (is_admin() || !pages12_policy() || '' === trim($html)) { return $html; }
    $tags = new \WP_HTML_Tag_Processor($html);
    if (!$tags->next_tag('H1')) {
        if (preg_match('/<h2\b[^>]*>(.*?)<\/h2>/is', $html)) {
            $html = preg_replace('/<h2\b[^>]*>(.*?)<\/h2>/is', '<header class="sk-policy12-heading"><h1>$1</h1></header>', $html, 1) ?? $html;
        } else {
            $heading = '<header class="sk-policy12-heading"><h1>' . esc_html(get_the_title(get_queried_object_id())) . '</h1></header>';
            $html = preg_replace_callback('/(<div\b[^>]*>)/i', static fn ($match) => $match[1] . $heading, $html, 1) ?? $html;
        }
    }
    return $html;
}, 30);

/**
 * Root priorities for catalog navigation. Labels and links are WooCommerce data;
 * the legacy featured scope is limited to five, while Shop discovery includes
 * the other non-empty roots and can promote an editable parent's children.
 */
const CATALOG_CATEGORY_PRIORITY = [
    'space-saving-beds',
    'mattress',
    'space-saving-table',
    'storages',
    'accessories',
];

/**
 * Register the presentation capabilities required by the foundation.
 */
function setup(): void
{
    add_theme_support('title-tag');
    // The theme emits the language-aware canonical below; keep WordPress from
    // adding a second canonical without the active language query parameter.
    remove_action('wp_head', 'rel_canonical');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('editor-styles');
    add_theme_support('wp-block-styles');
    add_theme_support(
        'html5',
        [
            'comment-list',
            'comment-form',
            'gallery',
            'caption',
            'style',
            'script',
        ]
    );
    add_theme_support('woocommerce');
    add_theme_support('wc-product-gallery-zoom');
    add_theme_support('wc-product-gallery-lightbox');
    add_theme_support('wc-product-gallery-slider');

    add_editor_style('assets/css/site.css');
    add_editor_style('assets/css/pages.css');
}

add_action('after_setup_theme', __NAMESPACE__ . '\\setup');

/**
 * Load the small, dependency-free presentation layer on the public site.
 */
function enqueue_assets(): void
{
    wp_enqueue_style(
        'spacekoncept-site',
        get_theme_file_uri('assets/css/site.css'),
        [],
        (string) filemtime(get_theme_file_path('assets/css/site.css'))
    );
    // Only Pages-04 blocks and the new footer are styled by this layer.
    wp_enqueue_style(
        'spacekoncept-pages',
        get_theme_file_uri('assets/css/pages.css'),
        ['spacekoncept-site'],
        (string) filemtime(get_theme_file_path('assets/css/pages.css'))
    );
    if (is_front_page()) {
        $homepage_style = get_theme_file_path('assets/css/homepage-charcoal-gold.css');
        if (is_readable($homepage_style)) {
            wp_enqueue_style(
                'spacekoncept-homepage-charcoal-gold',
                get_theme_file_uri('assets/css/homepage-charcoal-gold.css'),
                ['spacekoncept-pages'],
                (string) filemtime($homepage_style)
            );
        }
    }
    // SKCOM-ABOUT-01: isolate approved design candidate to About Us page 2393.
    if (is_page(2393)) {
        $about_style = get_theme_file_path('assets/css/about-charcoal-gold.css');
        if (is_readable($about_style)) {
            wp_enqueue_style(
                'spacekoncept-about-charcoal-gold',
                get_theme_file_uri('assets/css/about-charcoal-gold.css'),
                ['spacekoncept-pages'],
                (string) filemtime($about_style)
            );
        }
    }
    if (is_page() && ('page-spacekoncept' === get_page_template_slug() || pages12_policy())) {
        wp_enqueue_script('spacekoncept-pages', get_theme_file_uri('assets/js/pages.js'), [], VERSION, ['strategy' => 'defer', 'in_footer' => true]);
        wp_localize_script('spacekoncept-pages', 'SpacekonceptPages', [
            'search' => product_ui_label('Search questions', 'Search questions', '搜索问题'),
            'topics' => product_ui_label('FAQ topics', 'FAQ topics', '常见问题分类'),
            'all' => product_ui_label('All', 'All', '全部'),
            'matches' => product_ui_label('matching questions', 'matching questions', '个匹配的问题'),
            'contents' => product_ui_label('On this page', 'On this page', '本页内容'),
            'chooseDate' => product_ui_label('Choose a date', 'Choose a date', '选择日期'),
            'previousMonth' => product_ui_label('Previous month', 'Previous month', '上个月'),
            'nextMonth' => product_ui_label('Next month', 'Next month', '下个月'),
            'sending' => product_ui_label('Sending enquiry…', 'Sending enquiry…', '正在提交咨询…'),
            'scheduleError' => __('Choose a future weekday date and time, Monday–Friday, 10:00–18:00 (Singapore time). Weekends are unavailable. Your request is subject to confirmation.', 'spacekoncept'),
        ]);
    }

    if (is_home() || is_category() || is_singular('post')) {
        wp_enqueue_script('spacekoncept-journal', get_theme_file_uri('assets/js/journal.js'), [], VERSION, ['strategy' => 'defer', 'in_footer' => true]);
        wp_localize_script('spacekoncept-journal', 'SpacekonceptJournal', [
            'contents' => journal_label('In this article'),
        ]);
    }

    // Floating WhatsApp + Back to Top, footer fade, chatbot placement, quote form helper.
    // Replaces the former utility-dock.js and back-to-top.js.
    wp_enqueue_script(
        'spacekoncept-site-utilities',
        get_theme_file_uri('assets/js/site-utilities.js'),
        [],
        (string) filemtime(get_theme_file_path('assets/js/site-utilities.js')),
        ['strategy' => 'defer', 'in_footer' => true]
    );

    wp_enqueue_script(
        'spacekoncept-navigation',
        get_theme_file_uri('assets/js/navigation.js'),
        [],
        VERSION,
        ['strategy' => 'defer', 'in_footer' => true]
    );

    if (is_front_page()) {
        wp_enqueue_script(
            'spacekoncept-hero-slider',
            get_theme_file_uri('assets/js/hero-slider.js'),
            [],
            VERSION,
            ['strategy' => 'defer', 'in_footer' => true]
        );
    }

    if (function_exists('is_product') && is_product()) {
        wp_enqueue_script(
            'spacekoncept-product-detail',
            get_theme_file_uri('assets/js/product-detail.js'),
            ['jquery', 'wc-single-product', 'wc-add-to-cart-variation'],
            VERSION,
            ['strategy' => 'defer', 'in_footer' => true]
        );
        wp_localize_script(
            'spacekoncept-product-detail',
            'SpacekonceptProductDetail',
            [
                'imageLabel' => product_ui_label(
                    'View product image %1$d of %2$d',
                    'View product image %1$d of %2$d',
                    '查看第 %1$d 张产品图片，共 %2$d 张'
                ),
            ]
        );
    }

    // Rails initialise only where present. The reserved homepage/catalogue dock
    // replaces overlay positioning there; legacy protection remains elsewhere.
    wp_enqueue_script(
        'spacekoncept-new-arrivals-carousel',
        get_theme_file_uri('assets/js/new-arrivals-carousel.js'),
        ['spacekoncept-site-utilities'],
        (string) filemtime(get_theme_file_path('assets/js/new-arrivals-carousel.js')),
        ['strategy' => 'defer', 'in_footer' => true]
    );
    wp_localize_script('spacekoncept-new-arrivals-carousel', 'SpacekonceptCarouselLabels', [
        'products' => __('Latest products', 'spacekoncept'),
        'articles' => __('Latest articles', 'spacekoncept'),
    ]);

}

add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_assets');

/**
 * Home page render-blocking cuts (Lighthouse "Render-blocking requests").
 * - Classic WooCommerce CSS is for classic shop/cart markup; the home page uses blocks only
 *   (checked: removing it changed nothing on the home page except the hidden "View cart" link).
 * - jQuery is deferred: every script that needs it on the home page is already deferred.
 *   WordPress keeps it blocking by itself if any dependent script is not deferred.
 * - The home page stylesheet is printed inline to save one request.
 */
function home_performance(): void
{
    if (!is_front_page()) {
        return;
    }
    foreach (['woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-general', 'woocommerce-blocktheme'] as $handle) {
        wp_dequeue_style($handle);
    }
    wp_add_inline_style('spacekoncept-pages', '.added_to_cart{display:block}');
    foreach (['jquery', 'jquery-core', 'jquery-migrate'] as $handle) {
        wp_script_add_data($handle, 'strategy', 'defer');
    }
    $home = get_theme_file_path('assets/css/homepage-charcoal-gold.css');
    if (wp_style_is('spacekoncept-homepage-charcoal-gold', 'enqueued') && is_readable($home)) {
        $css = (string) file_get_contents($home);
        $css = str_replace('url(../', 'url(' . get_theme_file_uri('assets/'), $css);
        wp_dequeue_style('spacekoncept-homepage-charcoal-gold');
        wp_add_inline_style('spacekoncept-pages', $css);
    }
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\home_performance', 100);

/** Inline small core block stylesheets instead of loading each as its own request. */
add_filter('styles_inline_size_limit', static fn (): int => 60000);

/** The mini-cart drawer stylesheet is only needed once the drawer opens: load it without blocking. */
add_filter('style_loader_tag', static function (string $tag, string $handle): string {
    if ('wc-blocks-style-mini-cart-contents' !== $handle || is_admin()) {
        return $tag;
    }
    return (string) preg_replace('/\smedia=([\'"])all\1/', ' media="print" onload="this.media=\'all\'"', $tag, 1);
}, 10, 2);

/**
 * Render presentation for the Core-owned hero slide records. The Home page
 * contains only this shortcode; editors manage slide data in Hero slides.
 */
function hero_slideshow_shortcode(): string
{
    if (!class_exists('\\Spacekoncept\\Core\\Hero_Slides')) {
        return '';
    }

    $slides = \Spacekoncept\Core\Hero_Slides::active_slides();
    if (!$slides) {
        return '';
    }

    $language = 'en';
    $localized = static fn (array $slide, string $field): string => trim((string) ($slide[$field . '_en'] ?? ''));

    $html = '<section class="sk-hero-slider" data-sk-language="' . esc_attr($language) . '" aria-label="' . esc_attr__('Featured furniture', 'spacekoncept') . '">';
    $has_primary_heading = false;
    $index = 0;
    foreach ($slides as $slide) {
        $eyebrow = $localized($slide, 'eyebrow');
        $heading = $localized($slide, 'heading');
        $body = $localized($slide, 'body');
        $buttons = [];
        foreach (['primary', 'secondary'] as $button) {
            $label = $localized($slide, $button . '_label');
            $url = esc_url((string) ($slide[$button . '_url'] ?? ''));
            if ('' !== $label && '' !== $url) {
                $buttons[] = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . $url . '">' . esc_html($label) . '</a></div>';
            }
        }
        $has_copy = '' !== $eyebrow || '' !== $heading || '' !== $body || (bool) $buttons;
        $is_first = 0 === $index++;
        $html .= '<div class="sk-hero-slide' . ($has_copy ? '' : ' sk-hero-slide--media-only') . '" data-sk-slide-title="' . esc_attr((string) $slide['title']) . '">';
        if ($has_copy) {
            $html .= '<div class="sk-hero-copy">';
            if ('' !== $eyebrow) {
                $html .= '<p class="sk-eyebrow">' . esc_html($eyebrow) . '</p>';
            }
            if ('' !== $heading) {
                $level = $has_primary_heading ? 'h2' : 'h1';
                $html .= '<' . $level . ' class="sk-hero-title">' . esc_html($heading) . '</' . $level . '>';
                $has_primary_heading = true;
            }
            if ('' !== $body) {
                $html .= '<p class="sk-hero-lead">' . nl2br(esc_html($body), false) . '</p>';
            }
            if ($buttons) {
                $html .= '<div class="wp-block-buttons sk-hero-actions">' . implode('', $buttons) . '</div>';
            }
            $html .= '</div>';
        }

        if ('video' === $slide['media_type']) {
            $video_url = (string) wp_get_attachment_url((int) $slide['media_id']);
            $poster_id = (int) $slide['poster_id'];
            $poster_url = $poster_id && wp_attachment_is_image($poster_id)
                ? (string) wp_get_attachment_image_url($poster_id, 'full')
                : '';
            $html .= '<figure class="sk-hero-image sk-hero-video"><video autoplay muted playsinline loop preload="none" aria-hidden="true" tabindex="-1" data-sk-video-src="' . esc_url($video_url) . '"' . ('' !== $poster_url ? ' poster="' . esc_url($poster_url) . '"' : '') . '></video><button class="sk-hero-video-play" type="button" hidden aria-label="' . esc_attr__('Play hero video', 'spacekoncept') . '">▶</button></figure>';
            if (!$has_copy) {
                $html .= '<span class="screen-reader-text">' . esc_html((string) $slide['title']) . '</span>';
            }
        } else {
            $media_id = (int) $slide['media_id'];
            $alt = trim((string) get_post_meta($media_id, '_wp_attachment_image_alt', true));
            if ('' === $alt && !$has_copy) {
                $alt = (string) $slide['title'];
            }
            $image = wp_get_attachment_image($media_id, 'full', false, [
                'alt' => $alt,
                'loading' => $is_first ? 'eager' : 'lazy',
                'decoding' => 'async',
            ] + ($is_first ? ['fetchpriority' => 'high'] : []));
            $html .= '<figure class="sk-hero-image">' . $image . '</figure>';
        }
        $html .= '</div>';
    }

    // Prevent a stacked-slide flash before JS starts, while retaining every
    // slide as readable content when scripting is unavailable.
    return $html . '</section><noscript><style>.sk-hero-slider:not(.is-enhanced) > .sk-hero-slide + .sk-hero-slide{display:grid!important}.sk-hero-slider:not(.is-enhanced) > .sk-hero-slide--media-only{display:block!important}</style></noscript>';
}

add_shortcode('spacekoncept_hero_slideshow', __NAMESPACE__ . '\\hero_slideshow_shortcode');

/**
 * The first hero slide is the LCP element. A video poster cannot carry fetchpriority,
 * so preload it from the head with high priority. Image slides get fetchpriority on the img.
 */
function hero_lcp_preload(): void
{
    if (!is_front_page() || !class_exists('\\Spacekoncept\\Core\\Hero_Slides')) {
        return;
    }
    $slides = \Spacekoncept\Core\Hero_Slides::active_slides();
    $first = $slides ? reset($slides) : null;
    if (!$first || 'video' !== ($first['media_type'] ?? '')) {
        return;
    }
    $poster_id = (int) ($first['poster_id'] ?? 0);
    if ($poster_id && wp_attachment_is_image($poster_id)) {
        $url = (string) wp_get_attachment_image_url($poster_id, 'full');
        if ('' !== $url) {
            echo '<link rel="preload" as="image" href="' . esc_url($url) . '" fetchpriority="high">' . "\n";
        }
    }
}
add_action('wp_head', __NAMESPACE__ . '\\hero_lcp_preload', 1);

/**
 * Render the admin-managed phone and WhatsApp handoff wherever a shared CTA
 * is needed, without duplicating business data in block content.
 */
function contact_links_shortcode(): string
{
    return class_exists('\\Spacekoncept\\Core\\Business_Settings')
        ? \Spacekoncept\Core\Business_Settings::contact_links_markup()
        : '';
}

add_shortcode('spacekoncept_contact_links', __NAMESPACE__ . '\\contact_links_shortcode');

/**
 * Render a single WhatsApp action from the central business contact setting.
 * This is intentionally scoped for the homepage showroom panel; other public
 * phone and contact links remain unchanged.
 */
function whatsapp_link_shortcode(): string
{
    if (!class_exists('\\Spacekoncept\\Core\\Business_Settings')) {
        return '';
    }

    $contact = \Spacekoncept\Core\Business_Settings::public_contact();
    $url = trim((string) ($contact['whatsapp_link'] ?? ''));
    if ('' === $url) {
        return '';
    }

    $label = __('WhatsApp', 'spacekoncept');
    $accessible_label = __('Chat on WhatsApp', 'spacekoncept');
    if (class_exists('\\Spacekoncept\\Core\\Translations')) {
        $label = \Spacekoncept\Core\Translations::translate('WhatsApp', $label);
        $accessible_label = \Spacekoncept\Core\Translations::translate('Chat on WhatsApp', $accessible_label);
    }

    $phone = trim((string) ($contact['phone_display'] ?? ''));
    $visible_label = '' !== $phone ? $label . ' ' . $phone : $label;
    $aria_label = '' !== $phone ? $accessible_label . ': ' . $phone : $accessible_label;

    return sprintf(
        '<div class="sk-contact-links sk-contact-links--single"><a class="sk-contact-link sk-contact-link--whatsapp" href="%1$s" target="_blank" rel="noopener noreferrer" aria-label="%2$s"><span>%3$s</span></a></div>',
        esc_url($url),
        esc_attr($aria_label),
        esc_html($visible_label)
    );
}

add_shortcode('spacekoncept_whatsapp_link', __NAMESPACE__ . '\\whatsapp_link_shortcode');

/**
 * Add accessible, non-looping controls to the native WooCommerce product rail.
 */
function new_arrivals_controls_shortcode(): string
{
    $translate = static function (string $key): string {
        if (class_exists('\\Spacekoncept\\Core\\Translations')) {
            return \Spacekoncept\Core\Translations::translate($key, $key);
        }

        return __($key, 'spacekoncept');
    };

    return sprintf(
        '<div class="sk-arrivals-controls" data-sk-arrivals-controls role="group" aria-label="%1$s" hidden><button class="sk-arrivals-control" type="button" data-sk-arrivals-previous aria-label="%2$s"><span aria-hidden="true">‹</span></button><button class="sk-arrivals-control sk-arrivals-control--next" type="button" data-sk-arrivals-next aria-label="%3$s"><span aria-hidden="true">›</span></button></div>',
        esc_attr($translate('New arrivals')),
        esc_attr($translate('Previous')),
        esc_attr($translate('Next'))
    );
}

add_shortcode('spacekoncept_arrivals_controls', __NAMESPACE__ . '\\new_arrivals_controls_shortcode');

/**
 * Render accessible controls for the homepage product and article rails.
 *
 * @param array<string, string> $attributes Shortcode attributes.
 */
function home_carousel_controls_shortcode(array $attributes = []): string
{
    $type = sanitize_key((string) ($attributes['type'] ?? ''));
    if (!in_array($type, ['products', 'articles'], true)) {
        return '';
    }

    $is_products = 'products' === $type;
    $group_label = $is_products ? __('New arrivals navigation', 'spacekoncept') : __('Article navigation', 'spacekoncept');
    $previous_label = $is_products ? __('Previous products', 'spacekoncept') : __('Previous articles', 'spacekoncept');
    $next_label = $is_products ? __('Next products', 'spacekoncept') : __('Next articles', 'spacekoncept');

    return sprintf(
        '<div class="sk-carousel-controls" data-sk-carousel-controls="%1$s" role="group" aria-label="%2$s" hidden><button class="sk-carousel-control" type="button" data-sk-carousel-previous aria-label="%3$s"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m14.5 5.5-6.5 6.5 6.5 6.5"></path></svg></button><button class="sk-carousel-control sk-carousel-control--next" type="button" data-sk-carousel-next aria-label="%4$s"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9.5 5.5 6.5 6.5-6.5 6.5"></path></svg></button></div>',
        esc_attr($type),
        esc_attr($group_label),
        esc_attr($previous_label),
        esc_attr($next_label)
    );
}

add_shortcode('spacekoncept_home_carousel_controls', __NAMESPACE__ . '\\home_carousel_controls_shortcode');

/**
 * Render the compact floating WhatsApp handoff from the central contact setting.
 */
function whatsapp_float_shortcode(): string
{
    if (!class_exists('\\Spacekoncept\\Core\\Business_Settings')) {
        return '';
    }

    $contact = \Spacekoncept\Core\Business_Settings::public_contact();
    $url = (string) ($contact['whatsapp_link'] ?? '');
    if ('' === $url) {
        return '';
    }

    $label = __('Chat on WhatsApp', 'spacekoncept');

    return sprintf(
        '<a class="sk-whatsapp-float" href="%1$s" target="_blank" rel="noopener noreferrer" aria-label="%2$s"><span class="sk-whatsapp-float__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path fill="currentColor" d="M12.04 2a9.94 9.94 0 0 0-8.55 15.02L2 22l5.14-1.35A9.94 9.94 0 1 0 12.04 2Zm0 18.17h-.01a8.25 8.25 0 0 1-4.2-1.15l-.3-.18-3.05.8.82-2.98-.2-.31a8.24 8.24 0 1 1 6.94 3.82Zm4.52-6.18c-.25-.13-1.48-.73-1.71-.81-.23-.09-.4-.13-.57.13-.17.25-.65.81-.8.98-.15.17-.29.19-.54.06-.25-.13-1.05-.39-2-1.24-.74-.66-1.24-1.48-1.39-1.73-.15-.25-.02-.39.11-.52.12-.12.25-.29.37-.44.12-.15.16-.25.25-.42.08-.17.04-.31-.02-.44-.06-.13-.57-1.37-.78-1.88-.21-.5-.42-.43-.57-.44h-.49c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1s.9 2.44 1.03 2.61c.13.17 1.77 2.7 4.3 3.79.6.26 1.07.41 1.44.52.61.19 1.16.16 1.6.1.49-.07 1.48-.61 1.69-1.2.21-.59.21-1.1.15-1.2-.06-.1-.23-.16-.48-.29Z"></path></svg></span><span>%3$s</span></a>',
        esc_url($url),
        esc_attr($label),
        esc_html($label)
    );
}

add_shortcode('spacekoncept_whatsapp_float', __NAMESPACE__ . '\\whatsapp_float_shortcode');

/**
 * Render the compact, scroll-triggered back-to-top control.
 */
function back_to_top_shortcode(): string
{
    $label = __('Back to Top', 'spacekoncept');

    return sprintf(
        '<button class="sk-back-to-top" type="button" aria-label="%1$s" aria-hidden="true" hidden><span class="sk-back-to-top__icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M12 19V5M6.5 10.5 12 5l5.5 5.5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"></path></svg></span><span>%2$s</span></button>',
        esc_attr($label),
        esc_html($label)
    );
}

add_shortcode('spacekoncept_back_to_top', __NAMESPACE__ . '\\back_to_top_shortcode');

/**
 * Mask only the staging placeholder in public. A later admin-edited Site Title
 * remains visible without requiring a source-code change.
 */
function public_brand_name(string $name): string
{
    return is_admin() || 'Spacekoncept Revamp' !== $name ? $name : 'SPACEKONCEPT';
}

add_filter('option_blogname', __NAMESPACE__ . '\\public_brand_name');

/**
 * Reuse a section of the unsynced Home starter pattern without duplicating copy.
 * Inserted sections become ordinary editable blocks owned by the page.
 */
function render_home_section_pattern(string $class_name): void
{
    static $sections = null;

    if (null === $sections) {
        $sections = [];
        $path = get_theme_file_path('patterns/home.php');
        $source = is_readable($path) ? file_get_contents($path) : false;

        if (false === $source) {
            return;
        }

        $end_of_header = strpos($source, '?>');
        if (false === $end_of_header) {
            return;
        }

        foreach (parse_blocks(substr($source, $end_of_header + 2)) as $block) {
            if ('core/group' !== ($block['blockName'] ?? null)
                || !str_contains($block['attrs']['className'] ?? '', 'sk-home')) {
                continue;
            }

            foreach ($block['innerBlocks'] as $section) {
                $classes = preg_split('/\s+/', trim($section['attrs']['className'] ?? ''));
                foreach ($classes ?: [] as $class) {
                    if ('' !== $class) {
                        $sections[$class] = serialize_block($section);
                    }
                }
            }
            break;
        }
    }

    if (isset($sections[$class_name])) {
        echo $sections[$class_name]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Serialized, trusted theme blocks.
    }
}

/**
 * Make new section starters discoverable even when WordPress has cached the
 * active theme's pattern file list. This registers in memory, without flushing
 * the cache or changing a WordPress option.
 */
function register_section_patterns(): void
{
    $registry = \WP_Block_Patterns_Registry::get_instance();
    $files = [
        'hero.php',
        'hero-slideshow.php',
        'brand-statement.php',
        'category-showcase.php',
        'editorial-split.php',
        'customisation-feature.php',
        'trust-services.php',
        'showroom.php',
        'final-cta.php',
    ];

    foreach ($files as $file) {
        $path = get_theme_file_path('patterns/' . $file);
        if (!is_readable($path)) {
            continue;
        }

        $meta = get_file_data($path, [
            'title' => 'Title',
            'slug' => 'Slug',
            'description' => 'Description',
            'categories' => 'Categories',
        ]);
        if (empty($meta['title']) || empty($meta['slug']) || $registry->is_registered($meta['slug'])) {
            continue;
        }

        register_block_pattern($meta['slug'], [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'categories' => array_values(array_filter(array_map('trim', explode(',', $meta['categories'])))),
            'filePath' => $path,
        ]);
    }
}

add_action('init', __NAMESPACE__ . '\\register_section_patterns', 12);

/**
 * Render WooCommerce category links or the current category's non-empty children.
 * Discovery can promote a root's children without copying term names or URLs.
 */
function render_catalog_categories(string $scope, string $expand = ''): string
{
    if (!taxonomy_exists('product_cat')) {
        return '';
    }

    $current_term = null;

    if ('children' === $scope) {
        $current_term = get_queried_object();
        if (!is_object($current_term)
            || !isset($current_term->taxonomy, $current_term->term_id)
            || 'product_cat' !== $current_term->taxonomy) {
            return '';
        }

        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'parent' => $current_term->term_id,
            'hide_empty' => true,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        $label = __('Browse product categories', 'spacekoncept');
    } else {
        $terms = get_terms([
            'taxonomy' => 'product_cat',
            'parent' => 0,
            'hide_empty' => true,
            'orderby' => 'name',
            'order' => 'ASC',
            'exclude' => 'discovery' === $scope ? [(int) get_option('default_product_cat', 0)] : [],
        ]);
        $label = __('Browse product categories', 'spacekoncept');

        if (!is_wp_error($terms)) {
            $terms_by_slug = [];
            foreach ($terms as $term) {
                $terms_by_slug[$term->slug] = $term;
            }

            $ordered_terms = [];
            foreach (CATALOG_CATEGORY_PRIORITY as $slug) {
                if (isset($terms_by_slug[$slug])) {
                    $ordered_terms[] = $terms_by_slug[$slug];
                }
            }

            $ordered_ids = [];
            foreach ($ordered_terms as $ordered_term) {
                $ordered_ids[$ordered_term->term_id] = true;
            }

            foreach ($terms as $term) {
                if (!isset($ordered_ids[$term->term_id])) {
                    $ordered_terms[] = $term;
                    $ordered_ids[$term->term_id] = true;
                }
                if ('featured' === $scope && 5 <= count($ordered_terms)) {
                    break;
                }
            }

            $terms = 'featured' === $scope ? array_slice($ordered_terms, 0, 5) : $ordered_terms;

            if ('discovery' === $scope && '' !== $expand) {
                $discovery_terms = [];
                foreach ($terms as $term) {
                    $children = $term->slug === $expand ? get_terms([
                        'taxonomy' => 'product_cat',
                        'parent' => $term->term_id,
                        'hide_empty' => true,
                        'orderby' => 'count',
                        'order' => 'DESC',
                    ]) : [];

                    // A removed/empty parent or failed lookup never creates a dead chip.
                    if (is_wp_error($children) || empty($children)) {
                        $discovery_terms[] = $term;
                    } else {
                        $discovery_terms = array_merge($discovery_terms, $children);
                    }
                }
                $terms = $discovery_terms;
            }
        }
    }

    if (is_wp_error($terms) || empty($terms)) {
        return '';
    }

    $items = [];
    $seen_ids = [];

    if ('discovery' === $scope) {
        $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
        $items[] = sprintf(
            '<li><a class="sk-catalog-categories__all" href="%s"%s>%s</a></li>',
            esc_url($shop_url),
            function_exists('is_shop') && is_shop() && !isset($_GET['min_price']) && !isset($_GET['max_price'])
                ? ' aria-current="page"' : '',
            esc_html__('View all products', 'spacekoncept')
        );
    }

    foreach ($terms as $term) {
        if (isset($seen_ids[$term->term_id])) {
            continue;
        }
        $url = get_term_link($term);
        if (is_wp_error($url)) {
            continue;
        }
        $seen_ids[$term->term_id] = true;

        $items[] = sprintf(
            '<li><a href="%s">%s</a></li>',
            esc_url($url),
            esc_html($term->name)
        );
    }

    if (empty($items)) {
        return '';
    }

    $visible_label = __('Browse categories', 'spacekoncept');

    return sprintf(
        '<nav class="sk-catalog-categories" aria-label="%1$s"><p class="sk-catalog-categories__label">%2$s</p><ul>%3$s</ul></nav>',
        esc_attr($label),
        esc_html($visible_label),
        implode('', $items)
    );
}

/**
 * Shortcode used by the catalog templates to keep category links data-driven.
 *
 * @param array<string, mixed> $attributes Shortcode attributes.
 */
function catalog_categories_shortcode(array $attributes = []): string
{
    $attributes = shortcode_atts(
        ['scope' => 'featured', 'expand' => ''],
        $attributes,
        'spacekoncept_catalog_categories'
    );

    $scope = in_array($attributes['scope'], ['children', 'discovery'], true) ? $attributes['scope'] : 'featured';
    $expand = is_string($attributes['expand']) ? sanitize_title($attributes['expand']) : '';

    return render_catalog_categories($scope, $expand);
}

add_shortcode('spacekoncept_catalog_categories', __NAMESPACE__ . chr(92) . 'catalog_categories_shortcode');

/** Compatibility for accepted catalogue markup; language is no longer query context. */
function catalog_explicit_language_parameter(): string
{
    return '';
}

/**
 * Render the theme-owned, native disclosure for catalogue filtering.
 * Price filtering is delegated to WooCommerce's min_price/max_price query vars.
 */
function catalog_filter_panel_shortcode(): string
{
    if (!function_exists('wc_get_page_permalink') || !function_exists('wc_format_decimal')) {
        return '';
    }

    $action = wc_get_page_permalink('shop');
    if (function_exists('is_product_category') && is_product_category()) {
        $term = get_queried_object();
        $term_url = $term instanceof \WP_Term ? get_term_link($term) : false;
        if (!is_wp_error($term_url) && is_string($term_url)) {
            $action = $term_url;
        }
    } elseif (is_search()) {
        $action = home_url('/');
    }

    if (!is_string($action) || '' === $action) {
        $action = home_url('/shop/');
    }

    $context = [];
    if (is_search()) {
        $context['s'] = get_search_query(false);
        $context['post_type'] = 'product';
    }

    $orderby = isset($_GET['orderby']) && is_scalar($_GET['orderby'])
        ? sanitize_key(wp_unslash((string) $_GET['orderby']))
        : '';
    if ('' !== $orderby) {
        $context['orderby'] = $orderby;
    }
    $language = catalog_explicit_language_parameter();
    if ('' !== $language) {
        $context['lang'] = $language;
    }

    // Query state is emitted once as hidden fields; keep the GET action clean.
    $action = remove_query_arg(['lang', 'min_price', 'max_price', 'orderby', 's', 'post_type'], $action);
    $clear_url = empty($context) ? $action : add_query_arg($context, $action);
    $read_price = static function (string $key): string {
        if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) {
            return '';
        }

        $value = wc_format_decimal(wp_unslash((string) $_GET[$key]));

        return is_numeric($value) ? (string) $value : '';
    };
    $minimum = $read_price('min_price');
    $maximum = $read_price('max_price');
    $minimum_id = wp_unique_id('sk-filter-min-price-');
    $maximum_id = wp_unique_id('sk-filter-max-price-');
    $panel_id = wp_unique_id('sk-filter-panel-');
    $is_catalog = (function_exists('is_shop') && is_shop())
        || (function_exists('is_product_category') && is_product_category());
    $summary_label = $is_catalog
        ? __('Filter products', 'spacekoncept') : __('Refine', 'spacekoncept');

    $context_fields = '';
    foreach ($context as $key => $value) {
        if (!is_scalar($value)) {
            continue;
        }

        $context_fields .= sprintf(
            '<input type="hidden" name="%s" value="%s">',
            esc_attr((string) $key),
            esc_attr((string) $value)
        );
    }

    // Respect existing full-format admin translations. If a Chinese request has
    // no such entry, compose the label from the existing translated vocabulary.
    // English keeps the accepted range wording; no second translation store.
    $price_template = static function (string $english, string $fallback): string {
        $translated = __($english, 'spacekoncept');
        if ($translated !== $english) {
            return $translated;
        }

        return class_exists('\\Spacekoncept\\Core\\Translations')
            && \Spacekoncept\Core\Translations::is_chinese() ? $fallback : $english;
    };

    $active_price = '';
    if ('' !== $minimum || '' !== $maximum) {
        if ('' !== $minimum && '' !== $maximum) {
            $range = sprintf(
                /* translators: 1: minimum price, 2: maximum price. */
                $price_template('Price: %1$s – %2$s', __('Price', 'spacekoncept') . ': %1$s – %2$s'),
                wp_strip_all_tags(wc_price((float) $minimum)),
                wp_strip_all_tags(wc_price((float) $maximum))
            );
        } elseif ('' !== $minimum) {
            $range = sprintf(
                /* translators: %s is the minimum price. */
                $price_template('Price: %s and up', __('Min price', 'spacekoncept') . ': %s'),
                wp_strip_all_tags(wc_price((float) $minimum))
            );
        } else {
            $range = sprintf(
                /* translators: %s is the maximum price. */
                $price_template('Price: up to %s', __('Max price', 'spacekoncept') . ': %s'),
                wp_strip_all_tags(wc_price((float) $maximum))
            );
        }

        $active_price = sprintf(
            '<div class="sk-filter-active-price"><span>%s</span><a href="%s">%s</a></div>',
            esc_html($range),
            esc_url($clear_url),
            esc_html__('Clear', 'spacekoncept')
        );
    }

    return sprintf(
        '<div class="sk-filter-control"><details class="sk-filter-disclosure"><summary class="sk-filter-disclosure__summary" aria-controls="%1$s"><span>%2$s</span><span class="sk-filter-disclosure__indicator" aria-hidden="true"></span></summary><div class="sk-filter-panel" id="%1$s"><form class="sk-price-filter" method="get" action="%3$s" aria-label="%4$s">%5$s<fieldset><legend>%6$s</legend><div class="sk-price-filter__fields"><label for="%7$s">%8$s<input id="%7$s" type="number" min="0" step="any" inputmode="decimal" name="min_price" value="%9$s"></label><label for="%10$s">%11$s<input id="%10$s" type="number" min="0" step="any" inputmode="decimal" name="max_price" value="%12$s"></label></div><div class="sk-price-filter__actions"><button type="submit">%13$s</button><a href="%14$s" aria-label="%15$s">%16$s</a></div></fieldset></form></div></details>%17$s</div>',
        esc_attr($panel_id),
        esc_html($summary_label),
        esc_url($action),
        esc_attr__('Refine products by price', 'spacekoncept'),
        $context_fields,
        esc_html__('Price', 'spacekoncept'),
        esc_attr($minimum_id),
        esc_html__('Min price', 'spacekoncept'),
        esc_attr($minimum),
        esc_attr($maximum_id),
        esc_html__('Max price', 'spacekoncept'),
        esc_attr($maximum),
        esc_html__('Apply', 'spacekoncept'),
        esc_url($clear_url),
        esc_attr__('Clear price filter', 'spacekoncept'),
        esc_html__('Clear', 'spacekoncept'),
        $active_price
    );
}

add_shortcode('spacekoncept_catalog_filter_panel', __NAMESPACE__ . chr(92) . 'catalog_filter_panel_shortcode');

/** Return to the English catalogue without obsolete language or price bounds. */
function catalog_all_products_link_shortcode(): string
{
    $shop_url = function_exists('wc_get_page_permalink')
        ? wc_get_page_permalink('shop')
        : home_url('/shop/');
    if (!is_string($shop_url) || '' === $shop_url) {
        $shop_url = home_url('/shop/');
    }

    $shop_url = remove_query_arg(['lang', 'min_price', 'max_price'], $shop_url);
    return sprintf(
        '<div class="wp-block-buttons is-content-justification-center is-layout-flex wp-block-buttons-is-layout-flex"><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="%1$s">%2$s</a></div></div>',
        esc_url($shop_url),
        esc_html__('View all products', 'spacekoncept')
    );
}

add_shortcode('spacekoncept_catalog_all_products_link', __NAMESPACE__ . chr(92) . 'catalog_all_products_link_shortcode');

/**
 * Return the current product category when an archive is being rendered.
 */
function queried_product_category(): ?\WP_Term
{
    $term = get_queried_object();

    return $term instanceof \WP_Term && 'product_cat' === $term->taxonomy ? $term : null;
}

/**
 * Keep WooCommerce's real ancestor trail, starting at the catalogue on category
 * archives only. Shop, product, search and editorial breadcrumbs are untouched.
 *
 * @param array<int,array<int,string>> $crumbs
 * @return array<int,array<int,string>>
 */
function category_catalog_breadcrumbs(array $crumbs): array
{
    if (!function_exists('is_product_category') || !is_product_category()
        || !function_exists('wc_get_page_permalink') || empty($crumbs)) {
        return $crumbs;
    }

    $shop_url = wc_get_page_permalink('shop');
    if (!is_string($shop_url) || '' === $shop_url) {
        return $crumbs;
    }

    // Some permalink structures already prepend Shop after Home.
    if (isset($crumbs[1][1])
        && untrailingslashit($crumbs[1][1]) === untrailingslashit($shop_url)) {
        array_shift($crumbs);
    }
    $crumbs[0] = [__('Shop', 'spacekoncept'), $shop_url];

    return array_values($crumbs);
}

add_filter('woocommerce_get_breadcrumb', __NAMESPACE__ . chr(92) . 'category_catalog_breadcrumbs', 20);

/**
 * Use only an assigned native WooCommerce category image. Missing, deleted or
 * non-image attachments produce no figure and never a placeholder photograph.
 */
function category_image_shortcode(): string
{
    $term = queried_product_category();
    if (null === $term) {
        return '';
    }

    $thumbnail_id = (int) get_term_meta($term->term_id, 'thumbnail_id', true);
    if ($thumbnail_id < 1 || !wp_attachment_is_image($thumbnail_id)) {
        return '';
    }

    $image = wp_get_attachment_image($thumbnail_id, 'medium_large', false, [
        'class' => 'sk-category-image__img',
        'alt' => '', // Decorative beside the real category H1, not a second title.
        'loading' => 'eager',
        'decoding' => 'async',
        'sizes' => '(max-width: 767px) min(288px, calc(100vw - 32px)), 288px',
    ]);

    return '' === $image ? '' : '<figure class="sk-category-image">' . $image . '</figure>';
}

add_shortcode('spacekoncept_category_image', __NAMESPACE__ . chr(92) . 'category_image_shortcode');

/** Show a concise category description preview in the editorial hero. */
function category_description_preview_shortcode(): string
{
    $term = queried_product_category();
    if (null === $term) {
        return '';
    }

    $description = trim(wp_strip_all_tags($term->description));
    if ('' === $description) {
        return '';
    }

    return sprintf(
        '<div class="sk-catalog-description-preview"><p>%s</p></div>',
        esc_html(wp_trim_words($description, 34, '…'))
    );
}

add_shortcode(
    'spacekoncept_category_description_preview',
    __NAMESPACE__ . chr(92) . 'category_description_preview_shortcode'
);

/**
 * Render the unchanged taxonomy description after the product collection.
 */
function category_full_description_shortcode(): string
{
    $term = queried_product_category();
    if (null === $term) {
        return '';
    }

    $description = term_description($term->term_id, 'product_cat');
    if ('' === trim(wp_strip_all_tags($description))) {
        return '';
    }

    $heading_id = 'sk-catalog-full-description-heading';
    $heading = sprintf(
        /* translators: %s is the current product category. */
        __('More about %s', 'spacekoncept'),
        $term->name
    );

    return sprintf(
        '<section id="sk-catalog-full-description" class="sk-catalog-full-description" aria-labelledby="%s"><p class="sk-eyebrow">%s</p><h2 id="%s">%s</h2><div class="sk-catalog-description-full">%s</div></section>',
        esc_attr($heading_id),
        esc_html__('CATEGORY DETAILS', 'spacekoncept'),
        esc_attr($heading_id),
        esc_html($heading),
        wp_kses_post($description)
    );
}

add_shortcode(
    'spacekoncept_category_description_full',
    __NAMESPACE__ . chr(92) . 'category_full_description_shortcode'
);

/**
 * Reject missing, non-image and configured WooCommerce placeholder attachments.
 */
function category_is_placeholder_or_invalid_image(int $attachment_id): bool
{
    if ($attachment_id < 1 || !wp_attachment_is_image($attachment_id)) {
        return true;
    }

    $configured_placeholder = (int) get_option('woocommerce_placeholder_image', 0);
    if ($configured_placeholder > 0 && $configured_placeholder === $attachment_id) {
        return true;
    }

    $url = wp_get_attachment_url($attachment_id);
    $path = is_string($url) ? (string) wp_parse_url($url, PHP_URL_PATH) : '';
    $slug = (string) get_post_field('post_name', $attachment_id);
    $identity = strtolower($path . ' ' . $slug);

    return str_contains($identity, 'woocommerce-placeholder');
}

/** Require a native image large enough for the editorial hero's widest slot. */
function category_visual_attachment_is_sufficiently_large(int $attachment_id): bool
{
    if (category_is_placeholder_or_invalid_image($attachment_id)) {
        return false;
    }

    $metadata = wp_get_attachment_metadata($attachment_id);

    return is_array($metadata) && (int) ($metadata['width'] ?? 0) >= 900;
}

/**
 * Find published products with real featured images in the requested terms.
 * Child terms are opt-in so category-image fallback order stays predictable.
 *
 * @param array<int,int> $term_ids
 * @return array<int,int>
 */
function category_product_image_ids_for_terms(array $term_ids, int $limit = 8): array
{
    $term_ids = array_values(array_unique(array_filter(array_map('intval', $term_ids))));
    if (empty($term_ids)) {
        return [];
    }

    sort($term_ids);
    static $cache = [];
    $cache_key = implode(',', $term_ids) . ':' . max(1, $limit);
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $products = get_posts([
        'post_type' => 'product',
        'post_status' => 'publish',
        'posts_per_page' => max(1, $limit),
        'fields' => 'ids',
        'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
        'no_found_rows' => true,
        'suppress_filters' => false,
        'tax_query' => [[
            'taxonomy' => 'product_cat',
            'field' => 'term_id',
            'terms' => $term_ids,
            'include_children' => false,
        ]],
        'meta_query' => [[
            'key' => '_thumbnail_id',
            'compare' => 'EXISTS',
        ]],
    ]);

    $images = [];
    foreach ($products as $product_id) {
        $image_id = (int) get_post_thumbnail_id((int) $product_id);
        if (!category_is_placeholder_or_invalid_image($image_id)) {
            $images[] = $image_id;
        }
    }

    $cache[$cache_key] = array_values(array_unique($images));

    return $cache[$cache_key];
}

/**
 * Return native image candidates in order, without enlarging low-resolution
 * attachments into the editorial hero. Cards can use small term thumbnails.
 *
 * @return array<int,int>
 */
function category_visual_attachment_candidates(\WP_Term $term, bool $for_hero = false): array
{
    static $cache = [];
    $cache_key = (int) $term->term_id . ':' . ($for_hero ? 'hero' : 'card');
    if (isset($cache[$cache_key])) {
        return $cache[$cache_key];
    }

    $candidates = [];
    $term_image_id = (int) get_term_meta($term->term_id, 'thumbnail_id', true);
    if (!category_is_placeholder_or_invalid_image($term_image_id)) {
        if (!$for_hero || category_visual_attachment_is_sufficiently_large($term_image_id)) {
            $cache[$cache_key] = [$term_image_id];

            return $cache[$cache_key];
        }
    }

    $current_term_images = category_product_image_ids_for_terms(
        [(int) $term->term_id],
        $for_hero ? 24 : 8
    );
    if ($for_hero) {
        $current_term_images = array_values(array_filter(
            $current_term_images,
            static fn(int $attachment_id): bool => category_visual_attachment_is_sufficiently_large($attachment_id)
        ));
    }
    $candidates = array_merge($candidates, $current_term_images);

    $descendant_ids = get_term_children((int) $term->term_id, 'product_cat');
    if (!is_wp_error($descendant_ids) && !empty($descendant_ids)) {
        $descendant_images = category_product_image_ids_for_terms(
            array_map('intval', $descendant_ids),
            $for_hero ? 36 : 12
        );
        if ($for_hero) {
            $descendant_images = array_values(array_filter(
                $descendant_images,
                static fn(int $attachment_id): bool => category_visual_attachment_is_sufficiently_large($attachment_id)
            ));
        }
        $candidates = array_merge($candidates, $descendant_images);
    }

    $cache[$cache_key] = array_values(array_unique($candidates));

    return $cache[$cache_key];
}

/**
 * Render a decorative image from a category's validated native content.
 */
function category_visual_image_markup(\WP_Term $term, string $role = 'hero', int $candidate_offset = 0): string
{
    $is_hero = 'hero' === $role;
    $is_card = 'card' === $role;
    $candidates = category_visual_attachment_candidates($term, $is_hero);
    if (empty($candidates)) {
        return '';
    }

    $candidate_offset = max(0, min($candidate_offset, count($candidates) - 1));
    $attachment_id = (int) $candidates[$candidate_offset];
    $metadata = wp_get_attachment_metadata($attachment_id);
    $width = is_array($metadata) ? (int) ($metadata['width'] ?? 0) : 0;
    $height = is_array($metadata) ? (int) ($metadata['height'] ?? 0) : 0;
    $ratio_class = $width > 0 && $height > 0 && ($width / $height) >= 1.3
        ? ' is-wide'
        : ' is-contained';
    $size = $is_card ? 'thumbnail' : 'large';
    $image = wp_get_attachment_image($attachment_id, $size, false, [
        'class' => 'sk-category-redesign-02__image',
        'alt' => '',
        'loading' => $is_hero ? 'eager' : 'lazy',
        'decoding' => 'async',
        'fetchpriority' => $is_hero ? 'high' : 'auto',
        'sizes' => $is_card
            ? '58px'
            : '(max-width: 767px) 100vw, (max-width: 1380px) 58vw, 800px',
    ]);

    if ('' === $image) {
        return '';
    }

    $role_class = sanitize_html_class($role);
    $media_tag = $is_card ? 'span' : 'figure';

    return sprintf(
        '<%1$s class="sk-category-redesign-02__media sk-category-redesign-02__media--%2$s%3$s">%4$s</%1$s>',
        esc_attr($media_tag),
        esc_attr($role_class),
        esc_attr($ratio_class),
        $image
    );
}

/** Add the localized editorial eyebrow without hard-coded translated copy. */
function category_redesign_eyebrow_shortcode(): string
{
    return '<p class="sk-eyebrow sk-category-redesign-02__eyebrow">' . esc_html__('SMART LIVING SOLUTIONS', 'spacekoncept') . '</p>';
}

add_shortcode('spacekoncept_category_redesign_eyebrow', __NAMESPACE__ . chr(92) . 'category_redesign_eyebrow_shortcode');

/** Return live child, sibling or root-category discovery links for this term. */
function category_discovery_terms(\WP_Term $term): array
{
    $default_category_id = (int) get_option('default_product_cat', 0);
    $exclude_default = $default_category_id > 0 ? [$default_category_id] : [];
    $children = get_terms([
        'taxonomy' => 'product_cat',
        'parent' => (int) $term->term_id,
        'hide_empty' => true,
        'exclude' => $exclude_default,
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    if (!is_wp_error($children) && !empty($children)) {
        return $children;
    }

    $siblings = get_terms([
        'taxonomy' => 'product_cat',
        'parent' => (int) $term->parent,
        'hide_empty' => true,
        'exclude' => array_values(array_unique(array_merge($exclude_default, [(int) $term->term_id]))),
        'orderby' => 'name',
        'order' => 'ASC',
    ]);
    if (!is_wp_error($siblings) && !empty($siblings)) {
        return $siblings;
    }

    $roots = get_terms([
        'taxonomy' => 'product_cat',
        'parent' => 0,
        'hide_empty' => true,
        'exclude' => array_values(array_unique(array_merge($exclude_default, [(int) $term->term_id]))),
        'orderby' => 'name',
        'order' => 'ASC',
    ]);

    return !is_wp_error($roots) && !empty($roots) ? $roots : [];
}

/** Render the dynamic category-card row without changing the Shop discovery UI. */
function category_discovery_cards_shortcode(): string
{
    $term = queried_product_category();
    if (null === $term) {
        return '';
    }

    $terms = category_discovery_terms($term);
    if (empty($terms)) {
        return '';
    }

    $cards = [];
    foreach ($terms as $category) {
        if (!$category instanceof \WP_Term
            || 'product_cat' !== $category->taxonomy
            || (int) $category->term_id === (int) get_option('default_product_cat', 0)
            || (int) $category->term_id === (int) $term->term_id) {
            continue;
        }

        $category_url = get_term_link($category);
        if (is_wp_error($category_url)) {
            continue;
        }

        $image = category_visual_image_markup($category, 'card');
        $cards[] = sprintf(
            '<li><a class="sk-category-redesign-02__category-card" href="%1$s">%2$s<span class="sk-category-redesign-02__category-name">%3$s</span><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7"/></svg></a></li>',
            esc_url($category_url),
            $image,
            esc_html($category->name)
        );
    }

    if (empty($cards)) {
        return '';
    }

    return sprintf(
        '<nav class="sk-category-redesign-02__discovery" aria-label="%1$s"><p class="sk-eyebrow sk-category-redesign-02__section-label">%2$s</p><ul>%3$s</ul></nav>',
        esc_attr__('Browse categories', 'spacekoncept'),
        esc_html__('BROWSE CATEGORIES', 'spacekoncept'),
        implode('', $cards)
    );
}

add_shortcode('spacekoncept_category_discovery_cards', __NAMESPACE__ . chr(92) . 'category_discovery_cards_shortcode');

/** Simple inline line-art hero benefits; labels use the existing gettext pipeline. */
function category_redesign_benefits_markup(): string
{
    $benefits = [
        [
            'label' => __('Space Optimised', 'spacekoncept'),
            'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 8.5 12 4l8 4.5v7L12 20l-8-4.5zM4 8.5l8 4.5 8-4.5M12 13v7M8 6.2l8 4.6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.4"/></svg>',
        ],
        [
            'label' => __('Suitable for Singapore Homes', 'spacekoncept'),
            'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.5 10.5 12 4l8.5 6.5M5.5 9.5V20h13V9.5M9 20v-6h6v6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
        ],
        [
            'label' => __('Stylish & Functional', 'spacekoncept'),
            'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.5 19.5 6v5.5c0 4.1-3.1 7.2-7.5 9-4.4-1.8-7.5-4.9-7.5-9V6zM8.5 12l2.2 2.2 4.8-5" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>',
        ],
        [
            'label' => __('Quality Craftsmanship', 'spacekoncept'),
            'icon' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20s-7-4.1-7-10.2A3.8 3.8 0 0 1 12 7a3.8 3.8 0 0 1 7 2.8C19 15.9 12 20 12 20Z" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/><path d="M8 13.5c1.3-1.2 2.3-1.8 4-1.8s2.7.6 4 1.8" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.3"/></svg>',
        ],
    ];

    $items = [];
    foreach ($benefits as $benefit) {
        $items[] = sprintf(
            '<li>%1$s<span>%2$s</span></li>',
            $benefit['icon'],
            esc_html($benefit['label'])
        );
    }

    return sprintf(
        '<ul class="sk-category-redesign-02__benefits sk-category-redesign-02__benefits--hero">%s</ul>',
        implode('', $items)
    );
}

/** Render the hero benefit row through the shared helper. */
function category_redesign_benefits_shortcode(): string
{
    return category_redesign_benefits_markup();
}

add_shortcode('spacekoncept_category_redesign_benefits', __NAMESPACE__ . chr(92) . 'category_redesign_benefits_shortcode');

/** Select and render the requested native category/product image role. */
function category_visual_shortcode(array $attributes = []): string
{
    $term = queried_product_category();
    if (null === $term) {
        return '';
    }

    $attributes = shortcode_atts(['role' => 'hero'], $attributes, 'spacekoncept_category_visual');
    $role = in_array($attributes['role'], ['hero', 'card'], true) ? $attributes['role'] : 'hero';

    return category_visual_image_markup($term, $role);
}

add_shortcode('spacekoncept_category_visual', __NAMESPACE__ . chr(92) . 'category_visual_shortcode');

/**
 * Keep the global product search collapsed until a visitor opens its disclosure.
 */
function header_product_search_shortcode(): string
{
    $panel_id = wp_unique_id('sk-header-search-panel-');
    $input_id = wp_unique_id('sk-header-search-input-');
    $search_term = get_search_query(false);

    return sprintf(
        '<details class="sk-header-search"><summary class="sk-header-search__trigger" aria-controls="%1$s"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.8" cy="10.8" r="6.3" fill="none" stroke="currentColor" stroke-width="1.7"></circle><path d="m15.5 15.5 4 4" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.7"></path></svg><span class="screen-reader-text">%2$s</span></summary><div class="sk-header-search__panel" id="%1$s"><form class="sk-header-search__form" role="search" method="get" action="%3$s" aria-label="%4$s"><label for="%5$s">%6$s</label><div class="sk-header-search__form-row"><input id="%5$s" type="search" name="s" value="%7$s" placeholder="%8$s"><input type="hidden" name="post_type" value="product"><button type="submit">%9$s</button></div></form></div></details>',
        esc_attr($panel_id),
        esc_html__('Search products', 'spacekoncept'),
        esc_url(home_url('/')),
        esc_attr__('Search products', 'spacekoncept'),
        esc_attr($input_id),
        esc_html__('What are you looking for?', 'spacekoncept'),
        esc_attr($search_term),
        esc_attr__('Search products…', 'spacekoncept'),
        esc_html__('Search', 'spacekoncept')
    );
}

add_shortcode('spacekoncept_header_product_search', __NAMESPACE__ . chr(92) . 'header_product_search_shortcode');

/**
 * Output an explicitly labeled, escaped product search heading.
 */
function product_search_heading_shortcode(): string
{
    $term = trim(get_search_query(false));
    $title = '' === $term
        ? __('Search products', 'spacekoncept')
        : sprintf(
            /* translators: %s is the visitor's product search term. */
            __('Search results for “%s”', 'spacekoncept'),
            $term
        );

    return sprintf('<h1 class="wp-block-heading sk-catalog-title">%s</h1>', esc_html($title));
}

add_shortcode('spacekoncept_product_search_heading', __NAMESPACE__ . chr(92) . 'product_search_heading_shortcode');

/**
 * Keep the posts page heading tied to the editable page title.
 *
 * The core Query Title block is empty when a static page is assigned as the
 * posts page, so the small shortcode preserves the normal admin title field
 * while guaranteeing one accessible page heading.
 */
function journal_heading_shortcode(): string
{
    $page_id = (int) get_option('page_for_posts');
    $title = $page_id ? get_the_title($page_id) : __('Journal', 'spacekoncept');
    $title = trim((string) $title) ?: __('Journal', 'spacekoncept');

    return sprintf('<h1 class="wp-block-heading sk-journal-title">%s</h1>', esc_html($title));
}

add_shortcode('spacekoncept_journal_heading', __NAMESPACE__ . chr(92) . 'journal_heading_shortcode');

/**
 * Recognise useful product text or media without showing empty HTML sections.
 */
function product_information_has_content(string $content): bool
{
    $text = html_entity_decode(wp_strip_all_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', '', $text) ?? trim($text);

    return '' !== $text || 1 === preg_match('/<(?:img|audio|video|iframe|object|embed)\b/i', $content);
}

/**
 * Render migrated, customer-facing product information without exposing review-only metadata.
 */
function product_details_shortcode(): string
{
    $product_id = get_the_ID();
    if (!$product_id || 'product' !== get_post_type($product_id)) {
        return '';
    }

    $sections = [];
    $translate_label = static function (string $key, string $fallback): string {
        if (class_exists('\\Spacekoncept\\Core\\Translations')) {
            return \Spacekoncept\Core\Translations::translate($key, $fallback);
        }

        return __($fallback, 'spacekoncept');
    };
    $read_meta = static function (string $meta_key) use ($product_id): mixed {
        if (class_exists('\\Spacekoncept\\Core\\Translations')) {
            return \Spacekoncept\Core\Translations::localized_meta($product_id, $meta_key);
        }

        return get_post_meta($product_id, $meta_key, true);
    };
    $read_text = static function (string $meta_key) use ($read_meta): string {
        $value = $read_meta($meta_key);
        $value = is_scalar($value) ? trim((string) $value) : '';

        return product_information_has_content($value) ? $value : '';
    };
    $append_accordion = static function (string $title, string $content, bool $expanded = false) use (&$sections): void {
        $content = wp_kses_post($content);
        if (!product_information_has_content($content)) {
            return;
        }

        $sections[] = sprintf(
            '<details class="sk-product-information__accordion"%3$s><summary>%1$s</summary><div class="sk-product-information__accordion-content">%2$s</div></details>',
            esc_html($title),
            $content,
            $expanded ? ' open' : ''
        );
    };

    // Use the actual translated product content; no description is invented.
    $overview_content = '';
    $description = trim((string) get_post_field('post_content', $product_id));
    if ('' !== $description) {
        $overview_content .= wp_kses_post(apply_filters('the_content', $description));
    }

    foreach (
        [
            '_sk_good_to_know' => ['Good to know', 'Good to know'],
            '_sk_recommended_mattress_size' => ['Recommended mattress size', 'Recommended mattress size'],
        ] as $meta_key => [$translation_key, $fallback]
    ) {
        $value = $read_text($meta_key);
        if ('' === $value) {
            continue;
        }

        $overview_content .= sprintf(
            '<section class="sk-product-information__subsection"><h3>%1$s</h3>%2$s</section>',
            esc_html($translate_label($translation_key, $fallback)),
            wpautop(wp_kses_post($value))
        );
    }
    $append_accordion(
        $translate_label('Description', 'Product overview'),
        $overview_content,
        true
    );

    $dimension_rows = [];
    $dimension_unit = $read_text('_sk_dimension_unit');

    foreach (
        [
            '_sk_dimension_width' => ['Width', 'Width'],
            '_sk_dimension_height' => ['Height', 'Height'],
            '_sk_dimension_depth' => ['Depth', 'Depth'],
        ] as $meta_key => $label
    ) {
        $value = $read_text($meta_key);
        if ('' === $value) {
            continue;
        }

        $dimension_rows[] = sprintf(
            '<div><dt>%1$s</dt><dd>%2$s</dd></div>',
            esc_html($translate_label($label[0], $label[1])),
            esc_html(trim($value . ('' !== $dimension_unit ? ' ' . $dimension_unit : '')))
        );
    }

    $dimension_notes = $read_text('_sk_dimension_notes');
    $dimension_image_id = absint($read_meta('_sk_dimension_image_id'));
    $dimension_image = $dimension_image_id && wp_attachment_is_image($dimension_image_id)
        ? wp_get_attachment_image(
            $dimension_image_id,
            'large',
            false,
            ['class' => 'sk-product-information__image', 'loading' => 'lazy']
        )
        : '';

    $dimension_content = '';
    if ($dimension_rows) {
        $dimension_content .= '<dl class="sk-product-dimensions">' . implode('', $dimension_rows) . '</dl>';
    }
    if ('' !== $dimension_notes) {
        $dimension_content .= '<div class="sk-product-dimension-notes">' . wpautop(wp_kses_post($dimension_notes)) . '</div>';
    }
    if ('' !== $dimension_image) {
        $dimension_content .= '<figure class="sk-product-dimension-figure">' . $dimension_image . '</figure>';
    }
    $append_accordion(
        $translate_label('Dimensions & specifications', 'Dimensions & specifications'),
        $dimension_content
    );

    $delivery_content = '';
    foreach (
        [
            '_sk_assembly_installation' => ['Assembly / installation', 'Assembly / installation'],
            '_sk_delivery_note' => ['Delivery information', 'Delivery information'],
        ] as $meta_key => $title
    ) {
        $value = $read_text($meta_key);
        if ('' !== $value) {
            $delivery_content .= sprintf(
                '<section class="sk-product-information__subsection"><h3>%1$s</h3>%2$s</section>',
                esc_html($translate_label($title[0], $title[1])),
                wpautop(wp_kses_post($value))
            );
        }
    }
    $append_accordion(
        $translate_label('Delivery & installation', 'Delivery & installation'),
        $delivery_content
    );

    $warranty_content = '';
    foreach (
        [
            '_sk_warranty_duration' => ['Duration', 'Duration'],
            '_sk_warranty_coverage' => ['Coverage', 'Coverage'],
            '_sk_warranty_exclusions' => ['Exclusions', 'Exclusions'],
        ] as $meta_key => $label
    ) {
        $value = $read_text($meta_key);
        if ('' === $value) {
            continue;
        }

        $warranty_content .= sprintf(
            '<section class="sk-product-information__subsection"><h3>%1$s</h3>%2$s</section>',
            esc_html($translate_label($label[0], $label[1])),
            wpautop(wp_kses_post($value))
        );
    }

    $policy_url = $read_text('_sk_warranty_policy_url');
    if ('' !== $policy_url) {
        $parts = wp_parse_url($policy_url);
        if (is_array($parts)) {
            $host = strtolower((string) ($parts['host'] ?? ''));
            $staging_host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
            $source_hosts = ['spacekoncept.com', 'www.spacekoncept.com', 'revamp.spacekoncept.com', $staging_host];

            if ('' === $host || in_array($host, $source_hosts, true)) {
                // Imported values can carry extra words after the page (e.g. "/warranty/Limited"),
                // which WordPress then redirects to an unrelated product. Only link to a page that
                // exists; otherwise fall back to the main Warranty page.
                $slug = trim((string) ($parts['path'] ?? ''), '/');
                if ('' === $slug || !get_page_by_path($slug)) {
                    $policy_url = home_url('/warranty/');
                } else {
                    $policy_url = home_url('/' . $slug . '/');
                    if (!empty($parts['query'])) {
                        $policy_url .= '?' . $parts['query'];
                    }
                    if (!empty($parts['fragment'])) {
                        $policy_url .= '#' . $parts['fragment'];
                    }
                }
            }
        }

        $policy_url = esc_url($policy_url);
        if ('' !== $policy_url) {
            $warranty_content .= sprintf(
                '<p class="sk-product-policy-link"><a href="%1$s">%2$s</a></p>',
                $policy_url,
                esc_html($translate_label('Read the warranty policy', 'Read the warranty policy'))
            );
        }
    }

    $append_accordion(
        $translate_label('Warranty', 'Warranty'),
        $warranty_content
    );

    $product_terms = $read_text('_sk_product_terms_note');
    $append_accordion(
        $translate_label('Product-specific terms', 'Product-specific terms'),
        '' !== $product_terms ? wpautop(wp_kses_post($product_terms)) : ''
    );

    if (!$sections) {
        return '';
    }

    $heading_id = wp_unique_id('sk-product-information-heading-');

    return sprintf(
        '<section class="sk-product-information" aria-labelledby="%1$s"><div class="sk-product-information__intro"><p class="sk-eyebrow">%2$s</p><h2 id="%1$s">%3$s</h2></div><div class="sk-product-information__accordion-list">%4$s</div></section>',
        esc_attr($heading_id),
        esc_html($translate_label('PRODUCT GUIDE', 'PRODUCT GUIDE')),
        esc_html($translate_label('Product information', 'Product information')),
        implode('', $sections)
    );
}

add_shortcode('spacekoncept_product_details', __NAMESPACE__ . chr(92) . 'product_details_shortcode');

/**
 * Avoid duplicating the product description after moving it to the overview accordion.
 *
 * @param array<string, array<string, mixed>> $tabs
 * @return array<string, array<string, mixed>>
 */
function product_details_tabs_without_moved_description(array $tabs): array
{
    if (!function_exists('is_product') || !is_product()) {
        return $tabs;
    }

    $product_id = absint(get_queried_object_id());
    $description = $product_id ? (string) get_post_field('post_content', $product_id) : '';
    $description_text = trim(wp_strip_all_tags(strip_shortcodes($description)));
    if ('' !== $description_text) {
        unset($tabs['description']);
    }

    return $tabs;
}

add_filter('woocommerce_product_tabs', __NAMESPACE__ . '\\product_details_tabs_without_moved_description', 99);

/**
 * Stable product-interface copy uses the existing admin translation entries.
 * Chinese defaults are interface labels only, never translated product data.
 */
function product_ui_label(string $key, string $english, string $chinese): string
{
    if (class_exists('\\Spacekoncept\\Core\\Translations')) {
        $fallback = \Spacekoncept\Core\Translations::is_chinese() ? $chinese : $english;

        return \Spacekoncept\Core\Translations::translate($key, $fallback);
    }

    return __($english, 'spacekoncept');
}

/**
 * Keep WooCommerce's .product_meta .sku contract for variation updates.
 * A variable parent without a SKU keeps an empty, hidden update target; only
 * WooCommerce may populate it with a selected variation's actual SKU.
 */
function product_sku_shortcode(): string
{
    if (!function_exists('is_product') || !is_product() || !function_exists('wc_get_product')) {
        return '';
    }
    if (function_exists('wc_product_sku_enabled') && !wc_product_sku_enabled()) {
        return '';
    }

    $product = wc_get_product(get_the_ID());
    if (!($product instanceof \WC_Product)) {
        return '';
    }

    $sku = (string) $product->get_sku();
    $has_sku = '' !== trim($sku);
    if (!$has_sku && !$product->is_type('variable')) {
        return '';
    }

    return sprintf(
        '<div class="product_meta sk-product-meta" data-sk-product-sku%3$s><span class="sku_wrapper">%1$s: <span class="sku">%2$s</span></span></div>',
        esc_html(product_ui_label('SKU', 'SKU', '产品编号')),
        esc_html($sku),
        $has_sku ? '' : ' hidden'
    );
}

add_shortcode('spacekoncept_product_sku', __NAMESPACE__ . '\\product_sku_shortcode');

/**
 * Delegate related-product eligibility, visibility, prices, media and links
 * to WooCommerce's native renderer. No separate catalogue query is created.
 */
function product_related_shortcode(): string
{
    if (!function_exists('is_product') || !is_product() || !function_exists('wc_get_product') || !function_exists('woocommerce_related_products')) {
        return '';
    }

    $related_product = wc_get_product(get_the_ID());
    if (!($related_product instanceof \WC_Product)) {
        return '';
    }

    $had_product = array_key_exists('product', $GLOBALS);
    $previous_product = $GLOBALS['product'] ?? null;
    $buffer_level = ob_get_level();
    $GLOBALS['product'] = $related_product;
    ob_start();
    try {
        woocommerce_related_products(['posts_per_page' => 3, 'columns' => 3]);
        $content = (string) ob_get_contents();
    } finally {
        while (ob_get_level() > $buffer_level) {
            ob_end_clean();
        }
        if ($had_product) {
            $GLOBALS['product'] = $previous_product;
        } else {
            unset($GLOBALS['product']);
        }
    }

    // WooCommerce itself emits nothing when no eligible related products exist.
    return '' !== trim($content) ? '<div class="sk-product-related">' . $content . '</div>' : '';
}

add_shortcode('spacekoncept_product_related', __NAMESPACE__ . '\\product_related_shortcode');

/** Translate only the native related heading, preserving custom headings. */
function product_related_heading(string $heading): string
{
    if (function_exists('is_product') && is_product() && 'Related products' === $heading) {
        return product_ui_label('Related products', 'Related products', '相关产品');
    }

    return $heading;
}

add_filter('woocommerce_product_related_products_heading', __NAMESPACE__ . '\\product_related_heading');

/**
 * Translate the native placeholder before WooCommerce merges its defaults.
 * Custom labels, explicit placeholder flags and every option value stay intact.
 *
 * @param array<string, mixed> $args
 * @return array<string, mixed>
 */
function product_variation_dropdown_labels(array $args): array
{
    if (
        function_exists('is_product') && is_product()
        && (!array_key_exists('show_option_none', $args) || 'Choose an option' === $args['show_option_none'])
    ) {
        $args['show_option_none'] = product_ui_label('Choose an option', 'Choose an option', '选择一个选项');
    }

    return $args;
}

add_filter('woocommerce_dropdown_variation_attribute_options_args', __NAMESPACE__ . '\\product_variation_dropdown_labels');


/**
 * Render the admin-managed language control in the native header/footer.
 */
function language_switcher_shortcode(): string
{
    // Retained only to consume any shortcode in an older saved template part.
    return '';
}

add_shortcode('spacekoncept_language_switcher', __NAMESPACE__ . chr(92) . 'language_switcher_shortcode');


/**
 * Resolve the current public URL while keeping the explicit language variant
 * and dropping search, pagination, and tracking parameters from canonicals.
 */
function seo_current_url(): string
{
    $request_uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $parts = wp_parse_url($request_uri);
    $path = is_array($parts) && !empty($parts['path']) ? (string) $parts['path'] : '/';
    return home_url($path);
}

/**
 * Build a short description from native, admin-editable WordPress content.
 */
function seo_description(): string
{
    $raw = '';
    $post_id = (int) get_queried_object_id();

    if (is_singular() && $post_id) {
        $raw = (string) get_the_excerpt($post_id);
        if ('' === trim($raw)) {
            $raw = (string) get_post_field('post_content', $post_id);
        }
    } elseif (is_tax() || is_category()) {
        $term = get_queried_object();
        $raw = is_object($term) ? (string) ($term->description ?? '') : '';
        if ('' === trim($raw) && is_object($term)) {
            $raw = (string) ($term->name ?? '');
        }
    } elseif (is_front_page()) {
        $front_id = (int) get_option('page_on_front');
        $raw = $front_id ? (string) get_post_field('post_content', $front_id) : '';
    } elseif (is_home()) {
        $posts_page_id = (int) get_option('page_for_posts');
        $raw = $posts_page_id ? (string) get_post_field('post_content', $posts_page_id) : '';
    }

    $raw = wp_strip_all_tags(strip_shortcodes($raw));
    $raw = trim(preg_replace('/\\s+/u', ' ', $raw) ?: '');

    if ('' === $raw) {
        $raw = (string) get_bloginfo('description');
    }

    if ('' === trim($raw)) {
        $raw = 'Space-saving furniture and practical solutions for flexible living.';
    }

    if (class_exists('\\Spacekoncept\\Core\\Translations')) {
        $raw = \Spacekoncept\Core\Translations::translate($raw, $raw);
    }

    return trim(wp_trim_words($raw, 30, '…'));
}

/**
 * Return the public title used by metadata and social previews.
 */
function seo_title(): string
{
    if (is_front_page()) {
        return (string) get_bloginfo('name');
    }

    if (is_home()) {
        $posts_page_id = (int) get_option('page_for_posts');
        return $posts_page_id ? (string) get_the_title($posts_page_id) : __('Journal', 'spacekoncept');
    }

    if (is_search()) {
        return sprintf(
            /* translators: %s is the search phrase. */
            __('Search results for “%s”', 'spacekoncept'),
            get_search_query(false)
        );
    }

    if (is_404()) {
        return __('Page not found', 'spacekoncept');
    }

    if (is_singular()) {
        return (string) get_the_title(get_queried_object_id());
    }

    if (is_tax() || is_category()) {
        $term = get_queried_object();
        return is_object($term) ? (string) ($term->name ?? '') : (string) get_bloginfo('name');
    }

    if (function_exists('is_shop') && is_shop()) {
        return __('Shop', 'spacekoncept');
    }

    return (string) get_bloginfo('name');
}

/**
 * Resolve one safe representative image for social previews and schema.
 */
function seo_image_url(): string
{
    $post_id = (int) get_queried_object_id();
    if (function_exists('is_product') && is_product() && function_exists('wc_get_product')) {
        $product = wc_get_product($post_id);
        $image_id = $product ? (int) $product->get_image_id() : 0;
        return $image_id ? (string) wp_get_attachment_image_url($image_id, 'large') : '';
    }

    if ($post_id && has_post_thumbnail($post_id)) {
        return (string) get_the_post_thumbnail_url($post_id, 'large');
    }

    return '';
}

/**
 * Build conservative structured data from current WordPress/WooCommerce data.
 * No legal, delivery, return, or warranty claims are invented here.
 */
function seo_schema(string $title, string $description, string $canonical, string $image): array
{
    $site_url = home_url('/');
    $site_name = (string) get_bloginfo('name');
    $language = class_exists('\\Spacekoncept\\Core\\Translations')
        ? \Spacekoncept\Core\Translations::language()
        : 'en';
    $graph = [
        [
            '@type' => 'Organization',
            '@id' => trailingslashit($site_url) . '#organization',
            'name' => $site_name,
            'url' => $site_url,
        ],
        [
            '@type' => 'WebSite',
            '@id' => trailingslashit($site_url) . '#website',
            'url' => $site_url,
            'name' => $site_name,
            'inLanguage' => 'en-SG',
            'publisher' => ['@id' => trailingslashit($site_url) . '#organization'],
        ],
    ];

    if (is_singular('post')) {
        $post = get_post((int) get_queried_object_id());
        if ($post) {
            $article = [
                '@type' => 'Article',
                '@id' => $canonical . '#article',
                'headline' => $title,
                'description' => $description,
                'mainEntityOfPage' => ['@id' => $canonical],
                'datePublished' => get_post_time('c', true, $post),
                'dateModified' => get_post_modified_time('c', true, $post),
                'author' => ['@id' => trailingslashit($site_url) . '#organization'],
                'publisher' => ['@id' => trailingslashit($site_url) . '#organization'],
            ];
            if ('' !== $image) {
                $article['image'] = [$image];
            }
            $graph[] = $article;
        }
    }

    // No fallback Product node for products without a public price (hardware is quote-only):
    // Google requires offers, review or aggregateRating on Product markup, so a bare Product
    // node is reported as invalid in Search Console. WooCommerce outputs Product markup
    // for priced products.

    if (
        !is_front_page()
        && !is_404()
        && !is_search()
        && !(function_exists('is_product') && is_product())
    ) {
        $graph[] = [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => __('Home', 'spacekoncept'),
                    'item' => $site_url,
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $title,
                    'item' => $canonical,
                ],
            ],
        ];
    }

    return ['@context' => 'https://schema.org', '@graph' => $graph];
}

/**
 * Keep WooCommerce's native product schema aligned with the active language.
 * WooCommerce remains the single source for price, stock, and offer fields.
 */
function localize_woocommerce_product_schema(array $markup, $product): array
{
    if (!is_object($product)) {
        return $markup;
    }

    $markup['url'] = seo_current_url();
    if (!empty($markup['offers']) && is_array($markup['offers'])) {
        foreach ($markup['offers'] as &$offer) {
            if (is_array($offer)) {
                $offer['url'] = seo_current_url();
            }
        }
        unset($offer);
    }

    return $markup;
}

add_filter('woocommerce_structured_data_product', __NAMESPACE__ . '\\localize_woocommerce_product_schema', 20, 2);

/**
 * Output baseline metadata even on staging, where WordPress intentionally
 * emits noindex/nofollow. Native content remains the source of descriptions.
 */
function output_seo_metadata(): void
{
    // Rank Math owns titles, meta, canonical and schema when it is active.
    if (is_admin() || is_feed() || defined('RANK_MATH_VERSION')) {
        return;
    }

    $title = trim(seo_title()) ?: (string) get_bloginfo('name');
    $description = trim(seo_description());
    $canonical = seo_current_url();
    $image = seo_image_url();
    $language = class_exists('\\Spacekoncept\\Core\\Translations')
        ? \Spacekoncept\Core\Translations::language()
        : 'en';
    $type = 'website';
    if (is_singular('post')) {
        $type = 'article';
    } elseif (function_exists('is_product') && is_product()) {
        $type = 'product';
    }

    printf("<link rel=\"canonical\" href=\"%s\" />\n", esc_url($canonical));
    printf("<meta name=\"description\" content=\"%s\" />\n", esc_attr($description));
    printf("<meta property=\"og:type\" content=\"%s\" />\n", esc_attr($type));
    printf("<meta property=\"og:title\" content=\"%s\" />\n", esc_attr($title));
    printf("<meta property=\"og:description\" content=\"%s\" />\n", esc_attr($description));
    printf("<meta property=\"og:url\" content=\"%s\" />\n", esc_url($canonical));
    printf("<meta property=\"og:site_name\" content=\"%s\" />\n", esc_attr((string) get_bloginfo('name')));
    printf("<meta property=\"og:locale\" content=\"%s\" />\n", esc_attr('en_SG'));
    printf("<meta name=\"twitter:card\" content=\"summary_large_image\" />\n");
    if ('' !== $image) {
        printf("<meta property=\"og:image\" content=\"%s\" />\n", esc_url($image));
    }
    if (is_singular('post')) {
        printf("<meta property=\"article:published_time\" content=\"%s\" />\n", esc_attr((string) get_post_time('c', true)));
        printf("<meta property=\"article:modified_time\" content=\"%s\" />\n", esc_attr((string) get_post_modified_time('c', true)));
    }

    $schema = seo_schema($title, $description, $canonical, $image);
    printf("<script type=\"application/ld+json\">%s</script>\n", wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

add_action('wp_head', __NAMESPACE__ . '\\output_seo_metadata', 1);

/** Rank Math prints the <title>; stop WordPress printing a second one. */
add_action('wp_head', static function (): void {
    if (defined('RANK_MATH_VERSION')) {
        remove_action('wp_head', '_wp_render_title_tag', 1);
    }
}, 0);

/**
 * Product cards everywhere (shop, categories, related, blocks): WooCommerce's "Read more"
 * button (unpriced or out-of-stock products) reads "View details" instead.
 */
function view_details_text(string $text, $product = null): string
{
    $read_more = [__('Read more', 'woocommerce'), 'Read more'];
    return in_array(trim($text), $read_more, true) ? __('View details', 'spacekoncept') : $text;
}
add_filter('woocommerce_product_add_to_cart_text', __NAMESPACE__ . '\\view_details_text', 20, 2);

function view_details_label(string $label, $product = null): string
{
    if (!is_object($product) || !method_exists($product, 'get_name')) {
        return $label;
    }
    $read_more = sprintf(__('Read more about &ldquo;%s&rdquo;', 'woocommerce'), $product->get_name());
    return ($label === $read_more || 0 === stripos(wp_strip_all_tags(html_entity_decode($label)), 'Read more about'))
        ? sprintf(__('View details for %s', 'spacekoncept'), $product->get_name())
        : $label;
}
add_filter('woocommerce_product_add_to_cart_description', __NAMESPACE__ . '\\view_details_label', 20, 2);
