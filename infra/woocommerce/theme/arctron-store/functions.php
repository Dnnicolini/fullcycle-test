<?php

declare(strict_types=1);

namespace Arctron\Store;

defined('ABSPATH') || exit;

require_once __DIR__.'/seo.php';
require_once __DIR__.'/customer-orders.php';

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('woocommerce', [
        'thumbnail_image_width' => 720,
        'single_image_width' => 920,
        'product_grid' => ['default_columns' => 3],
    ]);
    add_theme_support('wc-product-gallery-lightbox');
});

add_action('wp_enqueue_scripts', static function (): void {
    $modified = filemtime(get_stylesheet_directory().'/style.css');
    wp_enqueue_style('arctron-store', get_stylesheet_uri(), [], $modified === false ? wp_get_theme()->get('Version') : (string) $modified);
}, 30);

add_filter('wp_preload_resources', static function (array $resources): array {
    $resources[] = [
        'href' => get_theme_file_uri('assets/commissioner.woff2'),
        'as' => 'font',
        'type' => 'font/woff2',
        'crossorigin' => 'anonymous',
    ];

    return $resources;
});

add_action('init', static function (): void {
    remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper');
    remove_action('woocommerce_before_main_content', 'woocommerce_breadcrumb', 20);
    remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end');
    remove_action('woocommerce_sidebar', 'woocommerce_get_sidebar');
    remove_action('woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header');
    remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
    remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
    remove_action('woocommerce_after_shop_loop_item_title', 'woocommerce_template_loop_price', 10);
});

function showHero(): bool
{
    return is_shop() && !is_search() && !is_paged() && !isset($_GET['orderby']);
}

/** @return list<\WP_Term> */
function categories(): array
{
    $terms = get_terms([
        'taxonomy' => 'product_cat',
        'hide_empty' => true,
        'exclude' => [(int) get_option('default_product_cat')],
    ]);

    return is_array($terms) ? $terms : [];
}

function demoDiscount(): ?string
{
    if (!function_exists('wc_coupons_enabled') || !wc_coupons_enabled()) {
        return null;
    }

    $couponId = wc_get_coupon_id_by_code('demo10');
    if (!$couponId) {
        return null;
    }

    $coupon = new \WC_Coupon($couponId);
    $expires = $coupon->get_date_expires();
    if (!$coupon->is_type('percent') || (float) $coupon->get_amount() <= 0
        || ($expires && $expires->getTimestamp() < time())
        || ($coupon->get_usage_limit() && $coupon->get_usage_count() >= $coupon->get_usage_limit())
    ) {
        return null;
    }

    return wc_trim_zeros(wc_format_localized_decimal($coupon->get_amount()));
}

add_action('woocommerce_before_main_content', static function (): void {
    echo '<main id="conteudo" class="store-wrap store-main">';
    if (showHero()) {
        get_template_part('hero');
    } elseif (!is_shop()) {
        woocommerce_breadcrumb();
    }
});

add_action('woocommerce_after_main_content', static function (): void {
    if (showHero()) {
        get_template_part('buying-guide');
    }
    echo '</main>';
});

add_action('woocommerce_shop_loop_header', static function (): void {
    $heading = match (true) {
        showHero() => 'Encontre seu próximo acessório',
        is_shop() && !is_search() => 'Todos os produtos',
        default => woocommerce_page_title(false),
    };
    $total = (int) wc_get_loop_prop('total');
    $productCount = sprintf(_n('%s produto', '%s produtos', $total, 'arctron-store'), number_format_i18n($total));
    ?>
    <header id="produtos" class="store-catalog-head">
        <div>
            <?php if (showHero()) : ?>
                <h2><?php echo esc_html($heading); ?></h2>
            <?php else : ?>
                <h1><?php echo esc_html($heading); ?></h1>
            <?php endif; ?>
            <p><?php echo esc_html($productCount); ?></p>
        </div>
        <?php if (woocommerce_product_loop()) : ?>
            <?php woocommerce_catalog_ordering(); ?>
        <?php endif; ?>
    </header>
    <?php do_action('woocommerce_archive_description'); ?>
    <?php
});

add_action('woocommerce_shop_loop_item_title', static function (): void {
    $terms = get_the_terms(get_the_ID(), 'product_cat');
    if (is_array($terms)) {
        $defaultCategory = (int) get_option('default_product_cat');
        foreach ($terms as $term) {
            if ($term->term_id !== $defaultCategory) {
                printf('<span class="store-product-category">%s</span>', esc_html($term->name));
                return;
            }
        }
    }
}, 5);

add_action('woocommerce_after_shop_loop_item', static function (): void {
    echo '<div class="store-product-actions">';
    woocommerce_template_loop_price();
}, 6);
add_action('woocommerce_after_shop_loop_item', static function (): void {
    echo '</div>';
}, 15);

add_action('woocommerce_no_products_found', static function (): void {
    if (is_search()) {
        printf('<a class="store-primary" href="%s">Ver todo o catálogo</a>', esc_url(wc_get_page_permalink('shop').'#produtos'));
    }
}, 20);

add_filter('loop_shop_columns', static fn (): int => 3);
add_filter('single_product_archive_thumbnail_size', static fn (): string => 'large');
add_filter('wp_calculate_image_sizes', static function (string $sizes): string {
    if (!doing_action('woocommerce_before_shop_loop_item_title')) {
        return $sizes;
    }

    return '(max-width: 520px) calc((100vw - 42px) / 2), (max-width: 750px) calc((100vw - 48px) / 2), (max-width: 1332px) calc((100vw - 80px) / 3), 418px';
});
add_filter('render_block_woocommerce/empty-cart-block', static function (string $content): string {
    // WooCommerce pode ter gravado esse título em inglês ao criar a página do carrinho.
    return str_replace('>Your cart is empty<', '>Seu carrinho está vazio<', $content);
});
add_filter('woocommerce_catalog_orderby', static function (array $options): array {
    $labels = [
        'menu_order' => 'Ordenar por',
        'popularity' => 'Mais vendidos',
        'rating' => 'Melhor avaliados',
        'date' => 'Mais recentes',
        'price' => 'Menor preço',
        'price-desc' => 'Maior preço',
    ];

    return array_replace($options, array_intersect_key($labels, $options));
});
