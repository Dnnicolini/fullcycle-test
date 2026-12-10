<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseItem
{
    public function __construct(
        public string $name,
        public int $quantity,
        public int $unitPriceCents,
        public int $subtotalCents,
    ) {
    }
}
