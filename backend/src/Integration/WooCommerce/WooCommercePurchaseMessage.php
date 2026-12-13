<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Integration\QueuedPurchaseMessage;

final readonly class WooCommercePurchaseMessage
{
    public string $deliveryId;

    public function __construct(public string $sealedPurchase, string $deliveryId)
    {
        $this->deliveryId = QueuedPurchaseMessage::normalizeDeliveryId($deliveryId);
    }
}
