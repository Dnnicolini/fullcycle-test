<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseOrigin;
use App\Purchases\Application\RegisterPurchase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PurchaseWriteController
{
    public function __construct(private RegisterPurchase $registerPurchase)
    {
    }

    #[Route('/api/purchases', name: 'purchase_write', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $purchase = PurchaseInput::fromPayload(ApiRequest::object($request));
        $result = $this->registerPurchase->execute($purchase, PurchaseOrigin::RestApi);

        return new JsonResponse([
            'id' => $result->id,
            'reference' => $result->reference,
            'created' => $result->created,
        ], $result->created ? 201 : 200);
    }
}
