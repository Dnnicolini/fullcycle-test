<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class CancelPurchase
{
    public function __construct(private PurchaseWriter $writer)
    {
    }

    public function execute(string $reference): bool
    {
        $normalized = InputRules::text($reference, 'reference', 120);

        return $this->writer->cancelByReference($normalized);
    }
}
