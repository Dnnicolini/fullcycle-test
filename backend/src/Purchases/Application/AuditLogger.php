<?php

declare(strict_types=1);

namespace App\Purchases\Application;

interface AuditLogger
{
    /** @param array<string, mixed> $metadata */
    public function record(string $actor, string $action, array $metadata = []): void;
}
