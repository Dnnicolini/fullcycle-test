<?php

declare(strict_types=1);

use Arctron\WooCommerce\LocalCheckout;

$webhookOwner = get_user_by('login', (string) getenv('SHOP_ADMIN_USER'));
$webhookSecret = getenv('WOOCOMMERCE_WEBHOOK_SECRET');
if (!$webhookOwner || $webhookSecret === false || $webhookSecret === '') {
    WP_CLI::error('Configure o gerente e o segredo de webhook antes de provisionar a loja.');
}

if (($args[0] ?? '') === 'reset-admin-password') {
    $password = getenv('SHOP_ADMIN_PASSWORD');
    if (get_option('home') !== 'http://127.0.0.1:8181' || $password === false || $password === '') {
        WP_CLI::error('A atualização exige uma senha configurada e a loja Docker local.');
    }

    if (!wp_check_password($password, $webhookOwner->user_pass, (int) $webhookOwner->ID)) {
        wp_set_password($password, (int) $webhookOwner->ID);
        WP_CLI::success('Senha do administrador local atualizada.');
    }
}

if (!get_option('arctron_demo_provisioned')) {
    WC_Install::create_pages();
    update_option('show_on_front', 'page');
    update_option('page_on_front', wc_get_page_id('shop'));
    update_option('woocommerce_coming_soon', 'no');
    update_option('woocommerce_currency', 'BRL');
    update_option('woocommerce_default_country', 'BR:RO');
    update_option('woocommerce_enable_guest_checkout', 'yes');
    update_option('woocommerce_enable_signup_and_login_from_checkout', 'no');
    update_option('woocommerce_enable_coupons', 'yes');
    update_option('woocommerce_calc_taxes', 'no');
    update_option('woocommerce_allow_tracking', 'no');
    update_option('woocommerce_cod_settings', [
        'enabled' => 'yes',
        'title' => 'Pagamento na entrega',
        'description' => 'Pedido de teste. Nenhum pagamento será cobrado.',
        'enable_for_methods' => [],
        'enable_for_virtual' => 'yes',
    ]);
}

foreach ([
    ['ARG-CABO', 'Cabo USB-C', 'cabo-usb-c', '10.00'],
    ['ARG-SUPORTE', 'Suporte de mesa', 'suporte-de-mesa', '5.00'],
] as [$sku, $name, $slug, $price]) {
    if (wc_get_product_id_by_sku($sku)) {
        continue;
    }

    $product = new WC_Product_Simple();
    $product->set_name($name);
    $product->set_slug($slug);
    $product->set_sku($sku);
    $product->set_regular_price($price);
    $product->set_price($price);
    $product->set_virtual(true);
    $product->set_status('publish');
    $product->save();
}

if (!wc_get_coupon_id_by_code('demo10')) {
    $coupon = new WC_Coupon();
    $coupon->set_code('demo10');
    $coupon->set_discount_type('percent');
    $coupon->set_amount('10');
    $coupon->save();
}

$webhook = new WC_Webhook((int) get_option('arctron_webhook_id', 0));
if (
    !$webhook->get_id()
    || $webhook->get_name() !== 'Arctron: pedidos atualizados'
    || $webhook->get_topic() !== 'order.updated'
    || $webhook->get_delivery_url() !== LocalCheckout::WEBHOOK_URL
    || $webhook->get_api_version() !== 'wp_api_v3'
    || $webhook->get_user_id() !== (int) $webhookOwner->ID
    || !hash_equals($webhook->get_secret(), $webhookSecret)
) {
    $webhook->set_name('Arctron: pedidos atualizados');
    $webhook->set_topic('order.updated');
    $webhook->set_delivery_url(LocalCheckout::WEBHOOK_URL);
    $webhook->set_api_version('wp_api_v3');
    $webhook->set_user_id((int) $webhookOwner->ID);
    $webhook->set_secret($webhookSecret);
}
if ($webhook->get_status() !== 'active') {
    $webhook->set_status('active');
    $webhook->set_failure_count(0);
}
$webhook->save();
update_option('arctron_webhook_id', $webhook->get_id(), false);
update_option('arctron_demo_provisioned', true, false);

WP_CLI::success('Loja local preparada. Cupom de teste: DEMO10.');
