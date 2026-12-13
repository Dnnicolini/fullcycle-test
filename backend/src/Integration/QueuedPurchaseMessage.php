<?php

declare(strict_types=1);

namespace App\Integration;

final readonly class QueuedPurchaseMessage
{
    public const ACTION_REGISTER = 'register';
    public const ACTION_CANCEL = 'cancel';

    public string $deliveryId;

    public function __construct(
        public ?string $sealedPurchase,
        string $deliveryId,
        public string $provider = IntegrationActivityRecorder::PROVIDER_WOOCOMMERCE,
        public string $action = self::ACTION_REGISTER,
        public ?string $reference = null,
        public ?string $correlationId = null,
    ) {
        $this->deliveryId = self::normalizeDeliveryId($deliveryId);
    }

    public static function register(
        string $sealedPurchase,
        string $deliveryId,
        string $provider = IntegrationActivityRecorder::PROVIDER_WOOCOMMERCE,
        ?string $correlationId = null,
    ): self {
        return new self($sealedPurchase, $deliveryId, $provider, self::ACTION_REGISTER, null, $correlationId);
    }

    public static function cancel(
        string $reference,
        string $deliveryId,
        string $provider = IntegrationActivityRecorder::PROVIDER_WOOCOMMERCE,
        ?string $correlationId = null,
    ): self {
        return new self(null, $deliveryId, $provider, self::ACTION_CANCEL, $reference, $correlationId);
    }

    public static function normalizeDeliveryId(string $deliveryId): string
    {
        return preg_match('/^[a-f0-9]{32}$/iD', $deliveryId) === 1 ? $deliveryId : 'unavailable';
    }
}
