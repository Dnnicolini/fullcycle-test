<?php

declare(strict_types=1);

namespace App\Orders;

/**
 * @phpstan-type Order array{id: int, reference: string, customerName: string, totalCents: int, purchasedAt: string, status: 'confirmed'|'cancelled', tickets: list<OrderTicket>}
 */
interface OrderTicketQueries
{
    /** @return array{items: list<Order>, nextBeforeId: ?int} */
    public function list(?int $beforeId, ?string $reference = null): array;

    /** @return array{status: 'confirmed'|'cancelled', tickets: list<OrderTicket>}|null */
    public function management(int $purchaseId): ?array;
}
