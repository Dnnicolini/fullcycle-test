<?php

declare(strict_types=1);

namespace App\Integration;

interface IntegrationActivityReader
{
    /** @return array<string, array{outcome: string, occurredAt: string}>|null Null if activity cannot be read. */
    public function latestWooCommerce(): ?array;
}
