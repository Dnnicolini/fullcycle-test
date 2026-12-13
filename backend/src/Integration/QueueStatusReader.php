<?php

declare(strict_types=1);

namespace App\Integration;

/** @phpstan-type QueueStatus array{status: 'online', pending: int, failed: int}|array{status: 'offline', pending: null, failed: null} */
interface QueueStatusReader
{
    /** @return QueueStatus */
    public function read(bool $fresh = false): array;
}
