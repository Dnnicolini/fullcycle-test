<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class BreakdownRow implements \JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public int $purchaseCount,
        public int $totalCents,
        public ?int $averageCents,
    ) {
    }

    /** @return array{id: int, name: string, purchaseCount: int, totalCents: int, averageCents: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'purchaseCount' => $this->purchaseCount,
            'totalCents' => $this->totalCents,
            'averageCents' => $this->averageCents,
        ];
    }
}
