<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class RegisterPurchase
{
    public function __construct(private PurchaseWriter $writer)
    {
    }

    public function execute(PurchaseInput $purchase, PurchaseOrigin $origin = PurchaseOrigin::RestApi): PurchaseResult
    {
        if ($origin === PurchaseOrigin::RestApi && WooCommerceReference::hasReservedPrefix($purchase->reference)) {
            throw InputProblem::field('reference', 'Escolha uma referência sem o prefixo reservado woo:.');
        }

        return $this->writer->saveIfNew($purchase);
    }
}
