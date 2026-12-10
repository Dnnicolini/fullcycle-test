<?php

declare(strict_types=1);

namespace App\Controller;

use App\Integration\WooCommerce\WooCommerceActivity;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class DashboardIntegrationsController
{
    public function __construct(private WooCommerceActivity $activity)
    {
    }

    #[Route('/api/dashboard/integrations', name: 'dashboard_integrations', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        try {
            $activity = $this->activity->latest();
            $status = 'observed';
        } catch (Exception) {
            $activity = [];
            $status = 'unavailable';
        }

        return new JsonResponse([
            'webhook' => ['status' => $status, 'lastDelivery' => $activity['webhook'] ?? null],
            'worker' => ['status' => $status, 'lastProcessing' => $activity['worker'] ?? null],
        ]);
    }
}
