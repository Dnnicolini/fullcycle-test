<?php

declare(strict_types=1);

namespace App\Orders;

enum OrderTicketDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';

    public function status(): OrderTicketStatus
    {
        return match ($this) {
            self::Approve => OrderTicketStatus::Approved,
            self::Reject => OrderTicketStatus::Rejected,
        };
    }
}
