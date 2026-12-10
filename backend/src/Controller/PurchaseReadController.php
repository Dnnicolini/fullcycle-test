<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\PurchaseFilters;
use App\Purchases\Infrastructure\DbalPurchaseQueries;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/purchases')]
final readonly class PurchaseReadController
{
    public function __construct(private DbalPurchaseQueries $queries)
    {
    }

    #[Route('/search', name: 'purchase_search', methods: ['POST'])]
    public function search(Request $request): JsonResponse
    {
        return new JsonResponse($this->queries->search(PurchaseFilters::fromPayload(ApiRequest::object($request))));
    }

    #[Route('/summary', name: 'purchase_summary', methods: ['POST'])]
    public function summary(Request $request): JsonResponse
    {
        return new JsonResponse($this->queries->summary(PurchaseFilters::fromPayload(ApiRequest::object($request))));
    }

    #[Route('/breakdown', name: 'purchase_breakdown', methods: ['POST'])]
    public function breakdown(Request $request): JsonResponse
    {
        $body = ApiRequest::object($request);
        $groupBy = $body['groupBy'] ?? null;
        if (!in_array($groupBy, ['customer', 'product'], true)) {
            throw InputProblem::field('groupBy', 'Escolha agrupar por cliente ou produto.');
        }

        return new JsonResponse($this->queries->breakdown(PurchaseFilters::fromPayload($body), $groupBy));
    }
}
