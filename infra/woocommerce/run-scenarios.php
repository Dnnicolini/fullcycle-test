<?php

declare(strict_types=1);

use Arctron\WooCommerce\LocalCheckout;

if (!defined('WP_CLI') || !WP_CLI) {
    exit(1);
}

$scenarios = [
    'simple' => ['processing'],
    'coupon' => ['completed'],
    'lifecycle' => ['processing', 'completed', 'cancelled'],
    'pending' => ['pending'],
];
[$selection, $rawCount, $rawOffset] = $args + ['', '', ''];
if (($selection !== 'all' && !isset($scenarios[$selection]))
    || preg_match('/^[12]$/D', $rawCount) !== 1
    || preg_match('/^(?:[0-9]|[1-4][0-9])$/D', $rawOffset) !== 1
    || (int) $rawCount + (int) $rawOffset > 50
) {
    WP_CLI::error('Lote inválido. Use ./bin/scenarios homolog woo para selecionar cenário e quantidade.');
}
if ($selection !== 'all') {
    $scenarios = [$selection => $scenarios[$selection]];
}
$count = (int) $rawCount;
$offset = (int) $rawOffset;

if (!class_exists(LocalCheckout::class) || get_option('home') !== 'http://127.0.0.1:8181'
    || !get_option('arctron_demo_provisioned')
) {
    WP_CLI::error('Use a loja Docker de homologação provisionada por ./bin/setup.');
}

$webhook = wc_get_webhook((int) get_option('arctron_webhook_id', 0));
if (!$webhook instanceof WC_Webhook || $webhook->get_status() !== 'active'
    || $webhook->get_topic() !== 'order.updated' || $webhook->get_delivery_url() !== LocalCheckout::WEBHOOK_URL
) {
    WP_CLI::error('O webhook local order.updated precisa estar ativo. Verifique a loja ou execute ./bin/setup.');
}

$cable = wc_get_product(wc_get_product_id_by_sku('ARG-CABO'));
$stand = wc_get_product(wc_get_product_id_by_sku('ARG-SUPORTE'));
if (!$cable instanceof WC_Product || !$stand instanceof WC_Product
    || (isset($scenarios['coupon']) && !wc_get_coupon_id_by_code('demo10'))
) {
    WP_CLI::error('Catálogo ou cupom de demonstração ausente. Execute ./bin/setup.');
}

// Entrega síncrona neste processo para que cada webhook leia o estado correto do pedido.
remove_action('woocommerce_webhook_process_delivery', 'wc_webhook_process_delivery', 10);
add_filter('woocommerce_webhook_http_args', static function (array $request): array {
    $request['timeout'] = 5;

    return $request;
});

$statusCode = 0;
$deliveryId = '';
$requestId = '';
add_action('woocommerce_webhook_delivery', static function (array $request, mixed $response) use (&$statusCode, &$deliveryId, &$requestId): void {
    $statusCode = (int) wp_remote_retrieve_response_code($response);
    $deliveryId = $request['headers']['X-WC-Webhook-Delivery-ID'] ?? '';
    $requestId = (string) wp_remote_retrieve_header($response, 'x-request-id');
}, 10, 2);

$customers = [
    ['Ana', 'Teste Woo', 'ana.woo@example.test', '00000000434'],
    ['Bruno', 'Teste Woo', 'bruno.woo@example.test', '00000000515'],
    ['Lia', 'Teste Woo', 'lia.woo@example.test', '00000000604'],
];
$orders = 0;
$deliveries = 0;
$scenarioIndex = 0;
foreach ($scenarios as $scenario => $states) {
    for ($index = $offset; $index < $offset + $count; ++$index) {
        [$firstName, $lastName, $email, $cpf] = $customers[($scenarioIndex + $index) % count($customers)];
        $order = new WC_Order();
        $order->set_created_via('arctron-scenarios');
        $order->set_currency('BRL');
        $order->set_payment_method('cod');
        $order->set_billing_first_name($firstName);
        $order->set_billing_last_name($lastName);
        $order->set_billing_email($email);
        $order->set_customer_note('Pedido sintético WooCommerce: '.$scenario);
        $order->update_meta_data('_wc_other/arctron/cpf', $cpf);
        $order->add_product($cable, $scenario === 'simple' ? 1 + $index % 3 : 1);
        if ($scenario !== 'simple') {
            $order->add_product($stand, 1);
        }
        if ($scenario === 'coupon' && is_wp_error($order->apply_coupon('demo10'))) {
            WP_CLI::error('Não foi possível aplicar o cupom DEMO10 ao pedido sintético.');
        }
        $order->calculate_totals();
        ++$orders;

        $orderReference = 'woo:'.$order->get_id();
        foreach ($states as $state) {
            if ($order->get_status() !== $state && !$order->update_status($state)) {
                WP_CLI::error(sprintf('Não foi possível mudar %s para %s.', $orderReference, $state));
            }
            $statusCode = 0;
            $deliveryId = '';
            $requestId = '';
            $webhook->deliver($order->get_id());
            $expected = $state === 'pending' ? 204 : 202;
            if ($statusCode !== $expected) {
                $outcome = $statusCode === 0 ? 'sem resposta HTTP' : 'HTTP '.$statusCode;
                WP_CLI::error(sprintf('%s (%s) %s, esperado HTTP %d. Lote interrompido.',
                    $orderReference, $state, $outcome, $expected));
            }
            ++$deliveries;
            WP_CLI::log(sprintf('%s %s %s HTTP %d entrega=%s request=%s',
                $scenario, $orderReference, $state, $statusCode, $deliveryId, $requestId));
            usleep(500_000);
        }
    }
    ++$scenarioIndex;
}

WP_CLI::success(sprintf('%d pedidos na loja; %d entregas recebidas pela API.', $orders, $deliveries));
