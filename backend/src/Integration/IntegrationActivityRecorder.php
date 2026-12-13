<?php

declare(strict_types=1);

namespace App\Integration;

interface IntegrationActivityRecorder
{
    public const PROVIDER_WOOCOMMERCE = 'woocommerce';

    public function recordDelivery(string $outcome, \DateTimeImmutable $occurredAt, string $provider = self::PROVIDER_WOOCOMMERCE): void;

    public function recordProcessing(string $outcome, string $provider = self::PROVIDER_WOOCOMMERCE): void;
}
