<?php

declare(strict_types=1);

namespace Arctron\Store\Seo;

defined('ABSPATH') || exit;

function hasPublicDomain(): bool
{
    $host = strtolower(rtrim((string) wp_parse_url(home_url('/'), PHP_URL_HOST), '.'));

    return str_contains($host, '.')
        && !filter_var($host, FILTER_VALIDATE_IP)
        && preg_match('/\.(?:localhost|local|localdomain|test|example|invalid|internal|lan)$/D', $host) !== 1;
}

function isCatalogHome(): bool
{
    return !is_search() && (is_front_page() || (function_exists('is_shop') && is_shop()));
}

/** @return list<int> */
function privatePageIds(): array
{
    if (!function_exists('wc_get_page_id')) {
        return [];
    }

    return array_values(array_filter(
        array_map('wc_get_page_id', ['cart', 'checkout', 'myaccount']),
        static fn (int $id): bool => $id > 0,
    ));
}

function isPrivatePage(): bool
{
    $post = get_queried_object();
    if ($post instanceof \WP_Post && $post->post_password !== '') {
        return true;
    }

    return function_exists('is_checkout') && (is_cart() || is_checkout() || is_account_page());
}

function hasCatalogModifiers(): bool
{
    if (!isCatalogHome() && !is_tax('product_cat')) {
        return false;
    }

    foreach (array_keys($_GET) as $key) {
        if (in_array($key, ['orderby', 'min_price', 'max_price', 'rating_filter', 'stock_status', 'add-to-cart'], true)
            || str_starts_with((string) $key, 'filter_')
            || str_starts_with((string) $key, 'query_type_')
        ) {
            return true;
        }
    }

    return false;
}

function isIndexablePage(): bool
{
    if (is_404() || is_search() || is_preview() || is_embed() || is_feed()
        || isPrivatePage() || hasCatalogModifiers()
    ) {
        return false;
    }

    if (is_singular('product') && function_exists('wc_get_product')) {
        $product = wc_get_product(get_queried_object_id());

        return $product && in_array($product->get_catalog_visibility(), ['visible', 'catalog'], true);
    }

    if (is_tax('product_cat')) {
        $term = get_queried_object();

        return $term instanceof \WP_Term && $term->count > 0 && $term->term_id !== (int) get_option('default_product_cat');
    }

    return isCatalogHome() || is_page();
}

add_filter('wp_robots', static function (array $robots): array {
    if (!hasPublicDomain() || !get_option('blog_public') || !isIndexablePage()) {
        unset($robots['index'], $robots['all'], $robots['max-image-preview']);
        $robots['noindex'] = true;
        if (!hasPublicDomain() || !get_option('blog_public') || isPrivatePage()) {
            unset($robots['follow']);
            $robots['nofollow'] = true;
        }
    }

    return $robots;
});

add_filter('robots_txt', static function (string $output): string {
    return hasPublicDomain() ? $output : "User-agent: *\nDisallow: /\n";
});

add_filter('wp_sitemaps_enabled', static fn (bool $enabled): bool => $enabled && hasPublicDomain());
add_filter('wp_sitemaps_add_provider', static fn ($provider, string $name) => $name === 'users' ? false : $provider, 10, 2);
add_filter('wp_sitemaps_post_types', static fn (array $types): array => array_intersect_key($types, array_flip(['page', 'product'])));
add_filter('wp_sitemaps_taxonomies', static fn (array $taxonomies): array => array_intersect_key($taxonomies, ['product_cat' => true]));
add_filter('wp_sitemaps_taxonomies_query_args', static function (array $args, string $taxonomy): array {
    if ($taxonomy === 'product_cat') {
        $args['exclude'] = array_merge((array) ($args['exclude'] ?? []), [(int) get_option('default_product_cat')]);
    }

    return $args;
}, 10, 2);

add_filter('wp_sitemaps_posts_query_args', static function (array $args, string $postType): array {
    $args['has_password'] = false;
    if ($postType === 'page') {
        $sample = get_page_by_path('sample-page');
        $excluded = privatePageIds();
        if ($sample && $sample->post_title === 'Sample Page') {
            $excluded[] = $sample->ID;
        }
        $args['post__not_in'] = array_merge((array) ($args['post__not_in'] ?? []), $excluded);
    }

    if ($postType === 'product' && function_exists('wc_get_product_visibility_term_ids')) {
        $terms = wc_get_product_visibility_term_ids();
        $visibility = (int) ($terms['exclude-from-catalog'] ?? 0);
        if ($visibility) {
            // Combine with existing conditions, even when another filter groups them with OR.
            $visibilityQuery = [
                'taxonomy' => 'product_visibility',
                'field' => 'term_taxonomy_id',
                'terms' => [$visibility],
                'operator' => 'NOT IN',
            ];
            $args['tax_query'] = empty($args['tax_query'])
                ? [$visibilityQuery]
                : ['relation' => 'AND', $args['tax_query'], $visibilityQuery];
        }
    }

    return $args;
}, 10, 2);

function archiveUrl(): ?string
{
    if (isCatalogHome()) {
        $url = is_front_page() ? home_url('/') : wc_get_page_permalink('shop');
    } elseif (is_tax('product_cat')) {
        $url = get_term_link(get_queried_object());
        if (is_wp_error($url)) {
            return null;
        }
    } else {
        return null;
    }

    $page = (int) get_query_var('paged', 1);
    if ($page < 2) {
        return $url;
    }

    global $wp_rewrite;

    return $wp_rewrite->using_permalinks() && !str_contains($url, '?')
        ? user_trailingslashit(trailingslashit($url).$wp_rewrite->pagination_base.'/'.$page, 'paged')
        : add_query_arg('paged', $page, $url);
}

function description(): string
{
    $text = '';
    if (is_singular('product')) {
        $product = wc_get_product(get_queried_object_id());
        if ($product) {
            $text = $product->get_short_description() ?: $product->get_description();
        }
    } elseif (is_tax('product_cat')) {
        $text = term_description() ?: sprintf('Conheça os produtos de %s e veja detalhes, preços e disponibilidade.', single_term_title('', false));
    } elseif (isCatalogHome()) {
        $text = 'Encontre cabos USB-C, hubs, suportes e organizadores de cabos na Arctron. Compare os acessórios e escolha o que funciona na sua mesa.';
    } elseif (is_page()) {
        $post = get_queried_object();
        if ($post instanceof \WP_Post) {
            $text = $post->post_excerpt ?: $post->post_content;
        }
    }

    $text = wp_strip_all_tags(strip_shortcodes($text), true);
    $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    return wp_html_excerpt($text, 155, '…');
}

/** @return array{url: string, width: int, height: int, alt: string} */
function socialImage(): array
{
    $attachmentId = is_singular() ? get_post_thumbnail_id(get_queried_object_id()) : 0;
    if (is_tax('product_cat')) {
        $attachmentId = (int) get_term_meta(get_queried_object_id(), 'thumbnail_id', true);
    }
    $image = $attachmentId ? wp_get_attachment_image_src($attachmentId, 'full') : false;
    if ($image) {
        return [
            'url' => $image[0],
            'width' => $image[1],
            'height' => $image[2],
            'alt' => (string) get_post_meta($attachmentId, '_wp_attachment_image_alt', true),
        ];
    }

    return [
        'url' => get_theme_file_uri('assets/setup.webp'),
        'width' => 1536,
        'height' => 1024,
        'alt' => 'Cabo USB-C trançado e suporte grafite sobre uma mesa de madeira',
    ];
}

add_filter('document_title_separator', static fn (): string => '|');
add_filter('document_title_parts', static function (array $parts): array {
    if (isCatalogHome()) {
        $parts['title'] = 'Acessórios para sua mesa';
        $parts['site'] = get_bloginfo('name');
        unset($parts['tagline']);
    }

    return $parts;
});

add_action('wp_head', static function (): void {
    // Singular URLs are emitted by WordPress itself, including their pagination.
    $archive = archiveUrl();
    if ($archive !== null && !is_singular()) {
        printf("<link rel=\"canonical\" href=\"%s\" />\n", esc_url($archive));
    }
    if (!isIndexablePage()) {
        return;
    }

    $url = $archive ?? wp_get_canonical_url();
    if (!$url) {
        return;
    }

    $title = html_entity_decode(wp_get_document_title(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $description = description();
    $image = socialImage();
    if ($description !== '') {
        printf("<meta name=\"description\" content=\"%s\" />\n", esc_attr($description));
    }

    foreach ([
        'og:type' => is_singular('product') ? 'product' : 'website',
        'og:title' => $title,
        'og:description' => $description,
        'og:url' => esc_url_raw($url),
        'og:site_name' => get_bloginfo('name'),
        'og:locale' => get_locale(),
        'og:image' => esc_url_raw($image['url']),
        'og:image:width' => (string) $image['width'],
        'og:image:height' => (string) $image['height'],
        'og:image:alt' => $image['alt'],
    ] as $property => $value) {
        if ($value !== '') {
            printf("<meta property=\"%s\" content=\"%s\" />\n", esc_attr($property), esc_attr($value));
        }
    }

    foreach ([
        'twitter:card' => 'summary_large_image',
        'twitter:title' => $title,
        'twitter:description' => $description,
        'twitter:image' => esc_url_raw($image['url']),
        'twitter:image:alt' => $image['alt'],
    ] as $name => $value) {
        if ($value !== '') {
            printf("<meta name=\"%s\" content=\"%s\" />\n", esc_attr($name), esc_attr($value));
        }
    }
}, 9);
