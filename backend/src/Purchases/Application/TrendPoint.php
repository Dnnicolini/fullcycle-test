<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class TrendPoint implements \JsonSerializable
{
    public function __construct(
        public string $dateFrom,
        public string $dateTo,
        public int $grossCents,
        public int $discountCents,
    ) {
    }

    /** @return array{dateFrom: string, dateTo: string, grossCents: int, discountCents: int} */
    public function jsonSerialize(): array
    {
        return [
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'grossCents' => $this->grossCents,
            'discountCents' => $this->discountCents,
        ];
    }
}
