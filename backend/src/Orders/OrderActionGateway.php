<?php

declare(strict_types=1);

namespace App\Orders;

interface OrderActionGateway
{
    /**
     * @throws OrderActionConflict The store refused the action without applying it.
     * @throws OrderActionUnavailable The store is unreachable or the outcome is uncertain.
     */
    public function apply(int $orderId, int $ticketId, OrderTicketAction $action): void;
}
