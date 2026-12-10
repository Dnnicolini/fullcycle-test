<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

final readonly class WooCommercePurchaseMessage
{
    public string $deliveryId;

    public function __construct(public string $sealedPurchase, string $deliveryId)
    {
        $this->deliveryId = self::normalizeDeliveryId($deliveryId);
    }

    public static function normalizeDeliveryId(string $deliveryId): string
    {
        return preg_match('/^[a-f0-9]{32}$/iD', $deliveryId) === 1 ? $deliveryId : 'unavailable';
    }
}
