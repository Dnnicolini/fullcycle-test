<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseResult
{
    public function __construct(
        public int $id,
        public string $reference,
        public bool $created,
    ) {
    }
}
