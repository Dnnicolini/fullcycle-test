<?php

declare(strict_types=1);

namespace App\Orders;

enum OrderTicketAction: string
{
    case Cancel = 'cancel';
    case Refund = 'refund';
}
