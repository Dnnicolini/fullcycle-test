<?php

declare(strict_types=1);

namespace App\Purchases\Application;

interface PurchaseClosure
{
    /** Closes an existing purchase in the caller's transaction, after acquiring its row lock. */
    public function closeExisting(int $purchaseId): void;
}
