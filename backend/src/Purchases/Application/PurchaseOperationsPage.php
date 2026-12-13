<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseOperationsPage implements \JsonSerializable
{
    /** @param list<PurchaseOperationRow> $items */
    public function __construct(
        public array $items,
        public Pagination $pagination,
        public ?int $snapshotMaxId,
    ) {
    }

    /** @return array{items: list<PurchaseOperationRow>, pagination: Pagination, snapshotMaxId: ?int} */
    public function jsonSerialize(): array
    {
        return [
            'items' => $this->items,
            'pagination' => $this->pagination,
            'snapshotMaxId' => $this->snapshotMaxId,
        ];
    }
}
