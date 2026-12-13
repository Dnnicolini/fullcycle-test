<?php

declare(strict_types=1);

namespace App\Controller;

use App\Integration\IntegrationActivityReader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class DashboardIntegrationsController
{
    public function __construct(private IntegrationActivityReader $activity)
    {
    }

    #[Route('/api/dashboard/integrations', name: 'dashboard_integrations', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $activity = $this->activity->latestWooCommerce();
        $status = $activity === null ? 'unavailable' : 'observed';

        return new JsonResponse([
            'webhook' => ['status' => $status, 'lastDelivery' => $activity['webhook'] ?? null],
            'worker' => ['status' => $status, 'lastProcessing' => $activity['worker'] ?? null],
        ]);
    }
}
