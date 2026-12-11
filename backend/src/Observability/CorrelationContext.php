<?php

declare(strict_types=1);

namespace App\Observability;

final class CorrelationContext
{
    private ?string $correlationId = null;

    public function get(): string
    {
        return $this->correlationId ??= self::generate();
    }

    public function set(?string $candidate): string
    {
        if (is_string($candidate) && preg_match('/^[A-Za-z0-9._-]{8,64}$/D', $candidate) === 1) {
            $this->correlationId = $candidate;

            return $this->correlationId;
        }

        return $this->correlationId = self::generate();
    }

    public function reset(): void
    {
        $this->correlationId = null;
    }

    private static function generate(): string
    {
        return bin2hex(random_bytes(16));
    }
}
