<?php

declare(strict_types=1);

namespace App\Purchases\Application;

interface PurchaseWriter
{
    public function saveIfNew(PurchaseInput $purchase): PurchaseResult;

    public function cancelByReference(string $reference): bool;
}
