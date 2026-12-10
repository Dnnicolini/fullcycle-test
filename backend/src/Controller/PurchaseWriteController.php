<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\RegisterPurchase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final readonly class PurchaseWriteController
{
    public function __construct(
        private RegisterPurchase $registerPurchase,
        #[\SensitiveParameter] private string $writeToken,
    ) {
        if (strlen($writeToken) < 32) {
            throw new \LogicException('Configure um token de escrita com pelo menos 32 bytes.');
        }
    }

    #[Route('/api/purchases', name: 'purchase_write', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $authorization = $request->headers->get('Authorization', '');
        if (!hash_equals('Bearer '.$this->writeToken, $authorization)) {
            throw new UnauthorizedHttpException('Bearer');
        }

        $purchase = PurchaseInput::fromPayload(ApiRequest::object($request));
        if (str_starts_with(strtolower($purchase->reference), 'woo:')) {
            throw InputProblem::field('reference', 'Escolha uma referência sem o prefixo reservado woo:.');
        }

        $result = $this->registerPurchase->execute($purchase);

        return new JsonResponse([
            'id' => $result->id,
            'reference' => $result->reference,
            'created' => $result->created,
        ], $result->created ? 201 : 200);
    }
}
