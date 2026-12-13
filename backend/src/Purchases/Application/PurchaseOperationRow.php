<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseOperationRow implements \JsonSerializable
{
    /**
     * @param 'confirmed'|'cancelled' $status
     * @param 'woocommerce'|'api' $origin
     * @param 'pending_cancel'|'pending_refund'|'cancelled'|'refunded'|null $ticketState
     */
    public function __construct(
        public PurchaseRow $purchase,
        public string $status,
        public string $origin,
        public ?string $ticketState,
    ) {
    }

    /** @return array<string, int|string|null> */
    public function jsonSerialize(): array
    {
        return $this->purchase->jsonSerialize() + [
            'status' => $this->status,
            'origin' => $this->origin,
            'ticketState' => $this->ticketState,
        ];
    }
}
