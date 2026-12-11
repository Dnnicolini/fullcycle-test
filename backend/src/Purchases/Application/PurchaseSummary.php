<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseSummary implements \JsonSerializable
{
    public function __construct(
        public int $purchaseCount,
        public int $totalCents,
        public ?int $averageCents,
        public int $discountTotalCents,
        public ?int $discountAverageCents,
        public int $productTotalCents,
        public ?int $productAverageCents,
    ) {
    }

    /** @return array{purchaseCount: int, totalCents: int, averageCents: ?int, discountTotalCents: int, discountAverageCents: ?int, productTotalCents: int, productAverageCents: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'purchaseCount' => $this->purchaseCount,
            'totalCents' => $this->totalCents,
            'averageCents' => $this->averageCents,
            'discountTotalCents' => $this->discountTotalCents,
            'discountAverageCents' => $this->discountAverageCents,
            'productTotalCents' => $this->productTotalCents,
            'productAverageCents' => $this->productAverageCents,
        ];
    }
}
