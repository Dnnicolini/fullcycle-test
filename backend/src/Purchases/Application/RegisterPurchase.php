<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class RegisterPurchase
{
    public function __construct(private PurchaseWriter $writer)
    {
    }

    public function execute(PurchaseInput $purchase): PurchaseResult
    {
        return $this->writer->saveIfNew($purchase);
    }
}
