<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Routing\Attribute\Route;

final readonly class DashboardQueueController
{
    public function __construct(private TransportInterface $purchases, private TransportInterface $failures)
    {
    }

    #[Route('/api/dashboard/queue', name: 'dashboard_queue', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        if ($this->purchases instanceof MessageCountAwareInterface && $this->failures instanceof MessageCountAwareInterface) {
            try {
                return new JsonResponse([
                    'status' => 'online',
                    'pending' => $this->purchases->getMessageCount(),
                    'failed' => $this->failures->getMessageCount(),
                ]);
            } catch (TransportException) {
            }
        }

        return new JsonResponse(['status' => 'offline', 'pending' => null, 'failed' => null]);
    }
}
