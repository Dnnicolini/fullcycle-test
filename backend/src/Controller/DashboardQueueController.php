<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class DashboardQueueController
{
    private const CACHE_KEY = 'dashboard.queue.status';

    public function __construct(
        private TransportInterface $purchases,
        private TransportInterface $failures,
        private CacheInterface $cache,
        private int $cacheTtlSeconds = 5,
    ) {
    }

    #[Route('/api/dashboard/queue', name: 'dashboard_queue', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        if ($this->cacheTtlSeconds <= 0 || $request->query->getBoolean('fresh')) {
            return new JsonResponse($this->probe());
        }

        $payload = $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter($this->cacheTtlSeconds);

            return $this->probe();
        });

        return new JsonResponse($payload);
    }

    /** @return array{status: string, pending: ?int, failed: ?int} */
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
