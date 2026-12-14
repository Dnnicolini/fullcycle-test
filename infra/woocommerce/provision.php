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

if (!get_option('arctron_customer_accounts_configured')) {
    update_option('woocommerce_enable_myaccount_registration', 'yes');
    update_option('woocommerce_enable_signup_and_login_from_checkout', 'yes');
    update_option('woocommerce_enable_checkout_login_reminder', 'yes');
    // O ambiente local não envia e-mails. O comprador escolhe a senha no cadastro.
    update_option('woocommerce_registration_generate_password', 'no');
    update_option('arctron_customer_accounts_configured', true, false);
}

if (!get_option('arctron_storefront_configured')) {
    foreach ([
        'shop' => ['Shop', 'Loja'],
        'cart' => ['Cart', 'Carrinho'],
        'checkout' => ['Checkout', 'Finalizar compra'],
        'myaccount' => ['My account', 'Minha conta'],
    ] as $pageType => [$originalTitle, $localizedTitle]) {
        $page = get_post(wc_get_page_id($pageType));
        if ($page && $page->post_title === $originalTitle) {
            wp_update_post(['ID' => $page->ID, 'post_title' => $localizedTitle]);
        }
    }
    update_option('woocommerce_price_decimal_sep', ',');
    update_option('woocommerce_price_thousand_sep', '.');
    update_option('woocommerce_currency_pos', 'left_space');
    update_option('arctron_storefront_configured', true, false);
}

$importProductImage = static function (string $asset, WC_Product $product): int {
    require_once ABSPATH.'wp-admin/includes/file.php';
    require_once ABSPATH.'wp-admin/includes/media.php';
    require_once ABSPATH.'wp-admin/includes/image.php';

    $source = get_theme_file_path('assets/'.$asset);
    if (!is_readable($source)) {
        WP_CLI::error('Imagem do catálogo ausente no tema: '.$asset);
    }

    $temporaryFile = wp_tempnam($asset);
    if (!$temporaryFile) {
        WP_CLI::error('Não foi possível preparar a imagem: '.$asset);
    }

    try {
        $attachmentId = copy($source, $temporaryFile)
            ? media_handle_sideload([
                'name' => $asset,
                'tmp_name' => $temporaryFile,
                'type' => 'image/webp',
                'size' => filesize($temporaryFile),
                'error' => UPLOAD_ERR_OK,
            ], $product->get_id(), $product->get_name())
            : new WP_Error('arctron_copy_failed', 'Não foi possível copiar a imagem.');
    } finally {
        if (is_file($temporaryFile)) {
            wp_delete_file($temporaryFile);
        }
    }

    if (is_wp_error($attachmentId)) {
        WP_CLI::error(sprintf('Falha ao importar %s. %s', $asset, $attachmentId->get_error_message()));
    }

    update_post_meta($attachmentId, '_wp_attachment_image_alt', $product->get_name());

    return $attachmentId;
};

$categories = [];
foreach ([
    'conexoes' => ['Conexões', 'Cabos e hubs USB-C para conectar seus dispositivos. Consulte as portas e a compatibilidade na descrição de cada acessório.'],
    'suportes' => ['Suportes', 'Apoios para celular e notebook que elevam a tela e liberam espaço na mesa. Compare os formatos antes de escolher.'],
    'organizacao' => ['Organização', 'Acessórios para organizar a mesa, separar os cabos e acomodar teclado e mouse em uma mesma superfície.'],
] as $slug => [$name, $description]) {
    $category = get_term_by('slug', $slug, 'product_cat');
    if (!$category) {
        $created = wp_insert_term($name, 'product_cat', ['slug' => $slug, 'description' => $description]);
        if (!is_wp_error($created)) {
            $categories[$slug] = (int) $created['term_id'];
            continue;
        }
        $category = get_term_by('slug', $slug, 'product_cat');
        if (!$category) {
            WP_CLI::error('Não foi possível criar a categoria '.$name.'.');
        }
    }
    if (trim($category->description) === '') {
        $updated = wp_update_term($category->term_id, 'product_cat', ['description' => $description]);
        if (is_wp_error($updated)) {
            WP_CLI::error('Não foi possível atualizar a descrição da categoria '.$name.'.');
        }
    }
    $categories[$slug] = (int) $category->term_id;
}

$defaultCategory = (int) get_option('default_product_cat');
$catalog = [
    'ARG-CABO' => [
        'name' => 'Cabo USB-C',
        'slug' => 'cabo-usb-c',
        'price' => '10.00',
        'category' => 'conexoes',
        'summary' => 'Cabo USB-C com revestimento trançado para carregar e conectar seus dispositivos.',
        'description' => 'Com conectores USB-C nas duas pontas, este cabo serve para carregar dispositivos compatíveis ou conectá-los a um computador. O revestimento têxtil trançado acompanha o uso diário e facilita guardar o cabo enrolado ao fim do dia.',
    ],
    'ARG-SUPORTE' => [
        'name' => 'Suporte de mesa',
        'slug' => 'suporte-de-mesa',
        'price' => '5.00',
        'category' => 'suportes',
        'summary' => 'Suporte de metal para deixar o celular à vista e liberar espaço na mesa.',
        'description' => 'A base de metal apoia o celular em um ângulo confortável para consultar notificações ou fazer uma chamada. Use o suporte na mesa de trabalho ou ao lado do computador, com o aparelho na vertical ou na horizontal.',
    ],
    'ARG-HUB' => [
        'name' => 'Hub USB-C 5 em 1',
        'slug' => 'hub-usb-c',
        'price' => '79.90',
        'category' => 'conexoes',
        'summary' => 'Conecte acessórios, monitor e cartões de memória por uma porta USB-C.',
        'description' => 'O hub reúne duas portas USB-A, uma saída HDMI e leitores SD e microSD em um corpo compacto. Use as portas USB-A para acessórios como teclado e mouse e verifique se a porta USB-C do computador oferece saída de vídeo antes de conectar um monitor.',
    ],
    'ARG-SUPORTE-NOTEBOOK' => [
        'name' => 'Suporte para notebook',
        'slug' => 'suporte-notebook',
        'price' => '69.90',
        'category' => 'suportes',
        'summary' => 'Eleve o notebook e ganhe espaço para um teclado externo.',
        'description' => 'A estrutura de metal eleva a tela e deixa espaço livre sob o notebook. O desenho aberto facilita a circulação de ar ao redor da base. Para montar uma estação fixa, combine o suporte com teclado e mouse externos.',
    ],
    'ARG-DESK-MAT' => [
        'name' => 'Desk mat grafite',
        'slug' => 'desk-mat',
        'price' => '49.90',
        'category' => 'organizacao',
        'summary' => 'Uma superfície grafite para apoiar teclado e mouse.',
        'description' => 'A superfície têxtil contínua acomoda o teclado e a área de movimento do mouse. A base aderente ajuda a manter o tapete no lugar enquanto você trabalha. Para a limpeza do dia a dia, passe um pano macio levemente úmido.',
    ],
    'ARG-ORGANIZADOR' => [
        'name' => 'Organizador de cabos',
        'slug' => 'organizador-cabos',
        'price' => '19.90',
        'category' => 'organizacao',
        'summary' => 'Mantenha os cabos mais usados no lugar e ao alcance da mão.',
        'description' => 'Os encaixes flexíveis mantêm cabos finos separados sobre a mesa e evitam que as pontas escorreguem quando um dispositivo é desconectado. Use o organizador em uma superfície plana e passe um cabo por encaixe.',
    ],
];

foreach ($catalog as $sku => $entry) {
    $productId = wc_get_product_id_by_sku($sku);
    if ($productId) {
        $product = wc_get_product($productId);
        if (!$product) {
            WP_CLI::error('Não foi possível carregar o produto '.$sku.'.');
        }
    } else {
        $product = new WC_Product_Simple();
        $product->set_name($entry['name']);
        $product->set_slug($entry['slug']);
        $product->set_sku($sku);
        $product->set_regular_price($entry['price']);
        $product->set_price($entry['price']);
        $product->set_virtual(true);
        $product->set_status('publish');
        $product->set_category_ids([$categories[$entry['category']]]);
        $product->save();
    }

    if (array_diff($product->get_category_ids('edit'), [$defaultCategory]) === []) {
        $product->set_category_ids([$categories[$entry['category']]]);
    }
    if (trim($product->get_short_description('edit')) === '') {
        $product->set_short_description($entry['summary']);
    }
    if (trim($product->get_description('edit')) === '') {
        $product->set_description($entry['description']);
    }
    if (!$product->get_image_id('edit')) {
        $product->set_image_id($importProductImage($entry['slug'].'.webp', $product));
    }
    if ($product->get_changes()) {
        $product->save();
    }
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
