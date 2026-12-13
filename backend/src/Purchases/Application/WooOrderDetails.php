<?php

declare(strict_types=1);

namespace App\Purchases\Application;

interface WooOrderDetails
{
    public function findWooOrderById(int $id): ?PurchaseDetail;
}
