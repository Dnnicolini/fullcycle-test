<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchasePage implements \JsonSerializable
{
    /** @param list<PurchaseRow> $items */
    public function __construct(
        public array $items,
        public Pagination $pagination,
        public ?int $snapshotMaxId = null,
    ) {
    }

    /** @return array{items: list<PurchaseRow>, pagination: Pagination, snapshotMaxId: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'pagination' => $this->pagination,
            'snapshotMaxId' => $this->snapshotMaxId,
        ];
    }
}
