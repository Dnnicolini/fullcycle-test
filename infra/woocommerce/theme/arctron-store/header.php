<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

$commerce = function_exists('wc_get_page_permalink');
$shopUrl = $commerce ? wc_get_page_permalink('shop') : home_url('/');
$categories = $commerce ? \Arctron\Store\categories() : [];
$discount = \Arctron\Store\demoDiscount();
// Renderizar o bloco antes de wp_head permite ao WooCommerce registrar seus assets.
$miniCart = $commerce && !is_cart() && !is_checkout()
    && WP_Block_Type_Registry::get_instance()->is_registered('woocommerce/mini-cart')
    ? do_blocks('<!-- wp:woocommerce/mini-cart {"productCountVisibility":"always","hasHiddenPrice":true} /-->')
    : '';
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="store-skip" href="#conteudo">Pular para o conteúdo</a>
<header class="store-header">
    <?php if ($discount !== null) : ?>
        <div class="store-offer"><?php echo esc_html($discount); ?>% de desconto com o cupom <strong>DEMO10</strong></div>
    <?php endif; ?>
    <div class="store-wrap store-header-inner">
        <a class="store-brand" href="<?php echo esc_url(home_url('/')); ?>">Arctron<span aria-hidden="true">.</span></a>
        <?php if ($commerce) : ?>
            <form class="store-search" role="search" method="get" action="<?php echo esc_url(home_url('/')); ?>">
                <label for="store-search" class="store-sr-only">Buscar produtos</label>
                <input id="store-search" type="search" name="s" value="<?php echo esc_attr(get_search_query(false)); ?>" placeholder="Buscar produtos" required>
                <input type="hidden" name="post_type" value="product">
                <button type="submit">Buscar</button>
            </form>
            <div class="store-header-actions">
                <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">Meus pedidos</a>
                <?php if ($miniCart !== '') : ?>
                    <div class="store-mini-cart"><?php echo $miniCart; // HTML renderizado pelo WooCommerce. ?></div>
                <?php else : ?>
                    <a class="store-cart-link" href="<?php echo esc_url(wc_get_cart_url()); ?>">Carrinho</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($commerce) : ?>
        <nav class="store-category-bar" aria-label="Categorias de produtos">
            <div class="store-wrap store-category-links">
                <a href="<?php echo esc_url($shopUrl.'#produtos'); ?>" <?php if (is_shop() && !is_search()) echo 'aria-current="page"'; ?>>Todos os produtos</a>
                <?php foreach ($categories as $category) : ?>
                    <?php $link = get_term_link($category); ?>
                    <?php if (!is_wp_error($link)) : ?>
                        <a href="<?php echo esc_url($link); ?>" <?php if (is_product_category($category->slug)) echo 'aria-current="page"'; ?>><?php echo esc_html($category->name); ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </nav>
    <?php endif; ?>
</header>
