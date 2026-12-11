<?php

declare(strict_types=1);

namespace App\Purchases\Application;

enum TrendPeriod: string
{
    case Days30 = '30d';
    case Days90 = '90d';
    case Months12 = '12m';
    case Custom = 'custom';
}
