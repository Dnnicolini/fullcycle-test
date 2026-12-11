<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseRow implements \JsonSerializable
{
    public function __construct(
        public int $id,
        public string $reference,
        public string $purchasedAt,
        public int $totalCents,
        public int $discountCents,
        public string $customerName,
        public int $itemCount,
    ) {
    }

    /** @return array{id: int, reference: string, purchasedAt: string, totalCents: int, discountCents: int, customerName: string, itemCount: int} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'purchasedAt' => $this->purchasedAt,
            'totalCents' => $this->totalCents,
            'discountCents' => $this->discountCents,
            'customerName' => $this->customerName,
            'itemCount' => $this->itemCount,
        ];
    }
}
