<?php

declare(strict_types=1);

namespace App\Purchases\Application;

enum BreakdownGroup: string
{
    case Customer = 'customer';
    case Product = 'product';
}
