<?php

declare(strict_types=1);

namespace App\Integration\Infrastructure;

use App\Integration\QueueStatusReader;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** @phpstan-import-type QueueStatus from QueueStatusReader */
final readonly class MessengerQueueStatus implements QueueStatusReader
{
    private const CACHE_KEY = 'dashboard.queue.status';

    public function __construct(
        private TransportInterface $purchases,
        private TransportInterface $failures,
        private CacheInterface $cache,
        private int $cacheTtlSeconds = 5,
    ) {
    }

    public function read(bool $fresh = false): array
    {
        if ($fresh || $this->cacheTtlSeconds <= 0) {
            return $this->probe();
        }

        return $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter($this->cacheTtlSeconds);

            return $this->probe();
        });
    }

    /** @return QueueStatus */
    private function probe(): array
    {
        if ($this->purchases instanceof MessageCountAwareInterface && $this->failures instanceof MessageCountAwareInterface) {
            try {
                return [
                    'status' => 'online',
                    'pending' => $this->purchases->getMessageCount(),
                    'failed' => $this->failures->getMessageCount(),
                ];
            } catch (TransportException) {
            }
        }

        return ['status' => 'offline', 'pending' => null, 'failed' => null];
    }
}
