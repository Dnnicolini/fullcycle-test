<?php

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<footer class="store-footer">
    <div class="store-wrap store-footer-inner">
        <a class="store-brand" href="<?php echo esc_url(home_url('/')); ?>">Arctron<span aria-hidden="true">.</span></a>
        <?php if (function_exists('wc_get_page_permalink')) : ?>
            <nav class="store-footer-links" aria-label="Links da loja">
                <a href="<?php echo esc_url(wc_get_page_permalink('shop').'#produtos'); ?>">Catálogo</a>
                <a href="<?php echo esc_url(wc_get_page_permalink('shop').'#guia-de-compra'); ?>">Guia de compra</a>
                <a href="<?php echo esc_url(wc_get_page_permalink('myaccount')); ?>">Minha conta</a>
                <a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">Meus pedidos</a>
            </nav>
        <?php endif; ?>
        <span>Loja de demonstração</span>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
