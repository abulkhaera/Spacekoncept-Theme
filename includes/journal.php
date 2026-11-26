<?php
/** Native Posts presentation; no content, taxonomy or commerce writes. */
declare(strict_types=1);
namespace Spacekoncept\Theme;
defined('ABSPATH') || exit;

function journal_label(string $english): string
{
    return class_exists('\\Spacekoncept\\Core\\Translations')
        ? \Spacekoncept\Core\Translations::translate($english, $english) : $english;
}

function journal_url(string $url): string
{
    // The site is English-only now and ?lang= URLs redirect, so link to the clean URL.
    return remove_query_arg('lang', $url);
}

function journal_home_url(): string
{
    $page_id = (int) get_option('page_for_posts');
    return journal_url($page_id ? (string) get_permalink($page_id) : (string) home_url('/'));
}

/** Keep the real main query authoritative for category counts and pagination. */
function journal_query(\WP_Query $query): void
{
    if (is_admin() || !$query->is_main_query() || !($query->is_home() || $query->is_category())) { return; }
    $query->set('posts_per_page', 9);
    $query->set('ignore_sticky_posts', true);
    $query->set('post_status', 'publish');
    $sort = isset($_GET['journal_order']) && is_string($_GET['journal_order'])
        ? sanitize_key(wp_unslash($_GET['journal_order'])) : '';
    $query->set('order', 'oldest' === $sort ? 'ASC' : 'DESC');
    $query->set('orderby', ['date' => $query->get('order'), 'ID' => $query->get('order')]);
    // Every published article belongs to the native paginated grid. Do not
    // reserve/exclude a featured article or alter exclusions set by other hooks.
}
add_action('pre_get_posts', __NAMESPACE__ . '\\journal_query');

function journal_categories(int $post_id): string
{
    $items = [];
    foreach (get_the_category($post_id) as $category) {
        $url = get_category_link($category->term_id);
        if (!is_wp_error($url)) { $items[] = '<a href="' . esc_url(journal_url($url)) . '">' . esc_html($category->name) . '</a>'; }
    }
    return implode('<span aria-hidden="true"> / </span>', $items);
}

function journal_excerpt(\WP_Post $article, int $words = 32): string
{
    // Core's content reader uses get_the_ID(). Give each card its own native
    // context during automatic excerpt generation; restore the prior block
    // context afterwards, so a feature cannot leak its body into other cards.
    global $post;
    $previous = $post;
    $post = $article;
    setup_postdata($post);
    try {
        return wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($article)), $words, '…');
    } finally {
        $post = $previous;
        if ($previous instanceof \WP_Post) { setup_postdata($previous); }
        else { wp_reset_postdata(); }
    }
}

function journal_card(\WP_Post $post): string
{
    $url = journal_url((string) get_permalink($post));
    $title = (string) get_the_title($post);
    $image = get_the_post_thumbnail($post, 'medium_large', ['loading' => 'lazy', 'decoding' => 'async']);
    $html = '<article class="' . esc_attr('sk-journal-card' . ($image ? '' : ' sk-journal-card--text')) . '">';
    if ($image) {
        $html .= '<a class="sk-journal-card__image" href="' . esc_url($url) . '" aria-label="' . esc_attr($title) . '">' . $image . '</a>';
    }
    $html .= '<div class="sk-journal-card__copy"><div class="sk-journal-card__category">' . journal_categories($post->ID) . '</div><h2><a href="' . esc_url($url) . '">' . esc_html($title) . '</a></h2>';
    $excerpt = journal_excerpt($post, 28);
    if ($excerpt !== '') { $html .= '<p class="sk-journal-card__excerpt">' . esc_html($excerpt) . '</p>'; }
    $html .= '<div class="sk-journal-card__end"><time datetime="' . esc_attr(get_the_date('c', $post)) . '">' . esc_html(get_the_date('', $post)) . '</time><a class="sk-journal-card__read" href="' . esc_url($url) . '" aria-label="' . esc_attr(journal_label('Read article') . ': ' . $title) . '">' . esc_html(journal_label('Read article')) . '</a></div></div></article>';
    return $html;
}

function journal_featured_post(?\WP_Query $query = null): ?\WP_Post
{
    $args = ['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 1, 'ignore_sticky_posts' => true, 'orderby' => ['date' => 'DESC', 'ID' => 'DESC'], 'order' => 'DESC'];
    if ($query ? $query->is_category() : is_category()) {
        // Use the actual query's category, including native descendant handling.
        $term = $query ? $query->get_queried_object() : get_queried_object();
        if (!($term instanceof \WP_Term)) { return null; }
        $args['cat'] = (int) $term->term_id;
    }
    $excluded = $query ? array_filter(array_map('absint', (array) $query->get('post__not_in'))) : [];
    if ($excluded) { $args['post__not_in'] = array_values($excluded); }
    $sticky = array_diff(array_filter(array_map('absint', (array) get_option('sticky_posts'))), $excluded);
    if ($sticky) {
        $args['post__in'] = array_values($sticky);
        $selected = get_posts($args);
        if ($selected) { return $selected[0]; }
        unset($args['post__in']);
    }
    $fallback = get_posts($args);
    return $fallback ? $fallback[0] : null;
}

function journal_index_shortcode(): string
{
    global $wp_query;
    if (!(is_home() || is_category()) || !($wp_query instanceof \WP_Query)) { return ''; }
    $page_id = (int) get_option('page_for_posts');
    $page = $page_id ? get_post($page_id) : null;
    // Preserve the existing real banner-image fallback, not a featured card.
    $feature = journal_featured_post($wp_query);
    $title = is_category() ? single_cat_title('', false) : ($page ? get_the_title($page) : journal_label('Spacekoncept Journal'));
    $intro = $page ? (string) $page->post_content : '';
    if ($page && class_exists('\\Spacekoncept\\Core\\Translations') && \Spacekoncept\Core\Translations::is_chinese()) {
        $translated = (string) get_post_meta($page->ID, '_sk_zh_content', true);
        if (trim($translated) !== '') { $intro = $translated; }
    }
    // Preview only text: do not run arbitrary Posts-page shortcodes here.
    $intro = wp_trim_words(wp_strip_all_tags(strip_shortcodes($intro)), 48, '…');
    if (is_category()) { $intro = wp_strip_all_tags(category_description()); }
    if (trim($intro) === '') { $intro = journal_label('Practical ideas, inspiring homes and expert tips for smarter, more beautiful living.'); }
    $image_id = $page ? (int) get_post_thumbnail_id($page) : 0;
    if (!$image_id && $feature) { $image_id = (int) get_post_thumbnail_id($feature); }
    $image = $image_id ? wp_get_attachment_image($image_id, 'full', false, ['decoding' => 'async', 'loading' => 'eager']) : '';
    $html = '<section class="sk-journal-hero' . ($image ? '' : ' sk-journal-hero--text') . '">';
    if ($image) { $html .= '<div class="sk-journal-hero__image">' . $image . '</div>'; }
    $html .= '<div class="sk-journal-wrap sk-journal-hero__inner"><div class="sk-journal-hero__copy"><p class="sk-journal-eyebrow">' . esc_html(journal_label('Inspiration & Ideas')) . '</p><h1>' . esc_html($title) . '</h1><p>' . esc_html($intro) . '</p></div><nav class="sk-journal-categories" aria-label="' . esc_attr(journal_label('Article categories')) . '"><a' . (!is_category() ? ' aria-current="page"' : '') . ' href="' . esc_url(journal_home_url()) . '">' . esc_html(journal_label('All articles')) . '</a>';
    $categories = get_categories(['hide_empty' => true]);
    if (!is_wp_error($categories)) {
        foreach ($categories as $category) {
            $url = get_category_link($category->term_id);
            if (is_wp_error($url)) { continue; }
            $html .= '<a' . (is_category($category->term_id) ? ' aria-current="page"' : '') . ' href="' . esc_url(journal_url($url)) . '">' . esc_html($category->name) . '</a>';
        }
    }
    $html .= '</nav></div></section><div class="sk-journal-wrap sk-journal-listing">';
    $sort = isset($_GET['journal_order']) && is_string($_GET['journal_order']) && $_GET['journal_order'] === 'oldest' ? 'oldest' : 'latest';
    $html .= '<div class="sk-journal-toolbar"><h2>' . esc_html(journal_label('Latest articles')) . '</h2><form class="sk-journal-sort" method="get" action="' . esc_url(is_category() ? (string) get_category_link(get_queried_object_id()) : journal_home_url()) . '"><label for="sk-journal-order">' . esc_html(journal_label('Sort by')) . '</label><select id="sk-journal-order" name="journal_order"><option value="latest"' . selected($sort, 'latest', false) . '>' . esc_html(journal_label('Latest')) . '</option><option value="oldest"' . selected($sort, 'oldest', false) . '>' . esc_html(journal_label('Oldest')) . '</option></select><button type="submit">' . esc_html(journal_label('Apply')) . '</button></form></div><div class="sk-journal-grid">';
    foreach ($wp_query->posts as $post) { if ($post instanceof \WP_Post) { $html .= journal_card($post); } }
    $html .= '</div>';
    if (!$wp_query->posts) { $html .= '<p>' . esc_html(journal_label('No articles found.')) . '</p>'; }
    $pagination = paginate_links(['total' => (int) $wp_query->max_num_pages, 'current' => max(1, (int) get_query_var('paged')), 'type' => 'list', 'prev_text' => journal_label('Previous'), 'next_text' => journal_label('Next'), 'add_args' => ['journal_order' => $sort]]);
    if ($pagination) { $html .= '<nav class="sk-journal-pagination" aria-label="' . esc_attr(journal_label('Article pagination')) . '">' . wp_kses_post($pagination) . '</nav>'; }
    return $html . '</div>';
}

function article_header_shortcode(): string
{
    $post = get_post(get_queried_object_id());
    if (!$post || $post->post_type !== 'post' || !is_singular('post')) { return ''; }
    $title = (string) get_the_title($post);
    $image = get_the_post_thumbnail($post, 'full', ['decoding' => 'async', 'loading' => 'eager']);
    $html = '<header class="sk-article-hero' . ($image ? '' : ' sk-article-hero--text') . '"><nav class="sk-journal-wrap sk-article-breadcrumb" aria-label="' . esc_attr(journal_label('Breadcrumb')) . '"><a href="' . esc_url(journal_url((string) home_url('/'))) . '">' . esc_html(journal_label('Home')) . '</a><a href="' . esc_url(journal_home_url()) . '">' . esc_html(journal_label('Journal')) . '</a><span aria-current="page">' . esc_html($title) . '</span></nav><div class="sk-journal-wrap sk-article-hero__inner"><div class="sk-article-hero__copy"><div class="sk-article-meta"><span>' . journal_categories($post->ID) . '</span><time datetime="' . esc_attr(get_the_date('c', $post)) . '">' . esc_html(get_the_date('', $post)) . '</time></div><h1>' . esc_html($title) . '</h1>';
    $excerpt = journal_excerpt($post, 52);
    if ($excerpt !== '') { $html .= '<p class="sk-article-lead">' . esc_html($excerpt) . '</p>'; }
    $html .= '</div>';
    if ($image) { $html .= '<figure class="sk-article-hero__image">' . $image . '</figure>'; }
    return $html . '</div></header>';
}

function article_footer_shortcode(): string
{
    $post = get_post(get_queried_object_id());
    if (!$post || $post->post_type !== 'post' || !is_singular('post')) { return ''; }
    $html = '<footer class="sk-journal-wrap sk-article-end">';
    $html .= '<a class="sk-article-return" href="' . esc_url(journal_home_url()) . '">' . esc_html(journal_label('Return to Journal')) . '</a></footer>';
    $categories = wp_get_post_categories($post->ID);
    $related = $categories ? get_posts(['post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 3, 'category__in' => $categories, 'post__not_in' => [$post->ID], 'ignore_sticky_posts' => true, 'orderby' => 'date', 'order' => 'DESC']) : [];
    if ($related) {
        $html .= '<section class="sk-journal-wrap sk-article-related" aria-labelledby="sk-related-heading"><h2 id="sk-related-heading">' . esc_html(journal_label('Related articles')) . '</h2><div class="sk-journal-grid">';
        foreach ($related as $article) { $html .= journal_card($article); }
        $html .= '</div></section>';
    }
    return $html;
}

add_shortcode('spacekoncept_journal_index', __NAMESPACE__ . '\\journal_index_shortcode');
add_shortcode('spacekoncept_article_header', __NAMESPACE__ . '\\article_header_shortcode');
add_shortcode('spacekoncept_article_footer', __NAMESPACE__ . '\\article_footer_shortcode');
