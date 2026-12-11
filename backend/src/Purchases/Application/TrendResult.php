<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class TrendResult implements \JsonSerializable
{
    /** @param list<TrendPoint> $points */
    public function __construct(public array $points)
    {
    }

    /** @return array{points: list<TrendPoint>} */
    public function jsonSerialize(): array
    {
        return ['points' => $this->points];
    }
}
