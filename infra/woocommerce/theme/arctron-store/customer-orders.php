<?php

declare(strict_types=1);

namespace Arctron\Store;

defined('ABSPATH') || exit;

// Fora da sessão de checkout, o WooCommerce pede o e-mail mesmo logo após a compra.
add_filter('woocommerce_order_email_verification_grace_period', static function (int $seconds, \WC_Order $order, string $context): int {
    return $context === 'order-received' && !$order->get_customer_id() ? -1 : $seconds;
}, 10, 3);

add_action('woocommerce_before_customer_login_form', static function (): void {
    ?>
    <p><strong>Comprou como visitante?</strong> Abra o link privado da confirmação e informe o e-mail usado na compra.</p>
    <?php
});

add_action('woocommerce_thankyou', static function (int $orderId): void {
    // O WooCommerce só chama este hook depois de autorizar o acesso à confirmação.
    $order = wc_get_order($orderId);
    if (!$order instanceof \WC_Order) {
        return;
    }
    ?>
    <section class="woocommerce-order-details arctron-order-tracking" aria-labelledby="arctron-order-tracking-heading">
        <h2 id="arctron-order-tracking-heading">Acompanhar pedido</h2>
        <p>Situação atual <strong><?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></strong></p>
        <?php if ($order->get_customer_id()) : ?>
            <p><a href="<?php echo esc_url(wc_get_account_endpoint_url('orders')); ?>">Ver histórico de pedidos</a></p>
        <?php else : ?>
            <p>Guarde o link privado desta página para voltar e acompanhar o pedido.</p>
        <?php endif; ?>

        <?php $notes = $order->get_customer_order_notes(); ?>
        <?php if ($notes) : ?>
            <h3>Atualizações da loja</h3>
            <ol>
                <?php foreach ($notes as $note) : ?>
                    <li>
                        <time datetime="<?php echo esc_attr(get_comment_date(DATE_W3C, $note)); ?>">
                            <?php echo esc_html(get_comment_date('', $note).' · '.get_comment_time('', false, true, $note)); ?>
                        </time>
                        <?php echo wp_kses_post(wpautop($note->comment_content)); ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    <?php
}, 20);
