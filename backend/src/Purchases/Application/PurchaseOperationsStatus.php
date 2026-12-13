<?php

declare(strict_types=1);

namespace App\Purchases\Application;

enum PurchaseOperationsStatus: string
{
    case All = 'all';
    case Confirmed = 'confirmed';
    case Review = 'review';
    case Closed = 'closed';
}
