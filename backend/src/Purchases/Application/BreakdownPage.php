<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class BreakdownPage implements \JsonSerializable
{
    /** @param list<BreakdownRow> $items */
    public function __construct(
        public array $items,
        public Pagination $pagination,
        public ?int $snapshotMaxId = null,
    ) {
    }

    /** @return array{items: list<BreakdownRow>, pagination: Pagination, snapshotMaxId: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'pagination' => $this->pagination,
            'snapshotMaxId' => $this->snapshotMaxId,
        ];
    }
}
