<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Integration\IntegrationActivityRecorder;
use App\Integration\PurchaseCipher;
use App\Integration\QueuedPurchaseMessage;
use App\Observability\CorrelationContext;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use App\Purchases\Application\WooCommerceReference;

final readonly class WooCommerceEventMapper
{
    public function __construct(
        private WooCommerceOrderMapper $orders,
        private PurchaseCipher $cipher,
        private CorrelationContext $correlation,
    ) {
    }

    /** @param array<string, mixed> $order */
    public function map(array $order, string $deliveryId): ?QueuedPurchaseMessage
    {
        $status = $order['status'] ?? null;
        if (!is_string($status) || $status === '') {
            throw InputProblem::field('status', 'Informe a situação do pedido.');
        }

        return match ($status) {
            'processing', 'completed' => QueuedPurchaseMessage::register(
                $this->cipher->seal($this->orders->map($order)),
                $deliveryId,
                IntegrationActivityRecorder::PROVIDER_WOOCOMMERCE,
                $this->correlation->get(),
            ),
            'cancelled', 'refunded' => QueuedPurchaseMessage::cancel(
                WooCommerceReference::fromOrderId(InputRules::integer($order['id'] ?? null, 'id', 1, PHP_INT_MAX)),
                $deliveryId,
                IntegrationActivityRecorder::PROVIDER_WOOCOMMERCE,
                $this->correlation->get(),
            ),
            default => null,
        };
    }
}
