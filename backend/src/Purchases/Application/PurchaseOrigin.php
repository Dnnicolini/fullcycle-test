<?php

declare(strict_types=1);

namespace App\Purchases\Application;

enum PurchaseOrigin: string
{
    case RestApi = 'rest_api';
    case WooCommerce = 'woocommerce';
}
