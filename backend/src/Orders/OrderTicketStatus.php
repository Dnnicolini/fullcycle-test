<?php

declare(strict_types=1);

namespace App\Orders;

enum OrderTicketStatus: string
{
    case Open = 'open';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
