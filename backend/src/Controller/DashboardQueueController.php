<?php

declare(strict_types=1);

namespace App\Controller;

use App\Integration\QueueStatusReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class DashboardQueueController
{
    public function __construct(private QueueStatusReader $queueStatus)
    {
    }

    #[Route('/api/dashboard/queue', name: 'dashboard_queue', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        return new JsonResponse($this->queueStatus->read($request->query->getBoolean('fresh')));
    }
}
