<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseDetailItem implements \JsonSerializable
{
    public function __construct(
        public string $name,
        public int $quantity,
        public int $unitPriceCents,
        public int $subtotalCents,
    ) {
    }

    /** @return array{name: string, quantity: int, unitPriceCents: int, subtotalCents: int} */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unitPriceCents' => $this->unitPriceCents,
            'subtotalCents' => $this->subtotalCents,
        ];
    }
}
