<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Orders\OrderActionConflict;
use App\Orders\OrderTicketNotFound;
use App\Orders\OrderTickets;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WooCommerceCancellationController
{
    public function __construct(private OrderTickets $tickets)
    {
    }

    #[Route('/api/webhooks/woocommerce/cancellation', name: 'woocommerce_customer_cancellation', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $body = ApiRequest::object($request);
        $orderId = InputRules::integer($body['orderId'] ?? null, 'orderId', 1, PHP_INT_MAX);
        $operation = $body['operation'] ?? null;
        if ($operation !== 'view' && $operation !== 'request') {
            throw InputProblem::field('operation', 'Informe a operação de cancelamento.');
        }
        $reason = $operation === 'request' ? InputRules::text($body['reason'] ?? null, 'reason', 500) : null;

        try {
            return new JsonResponse(['ticket' => $this->tickets->customerCancellation($orderId, $reason)]);
        } catch (OrderTicketNotFound) {
            throw new NotFoundHttpException();
        } catch (OrderActionConflict $error) {
            return new JsonResponse(['message' => $error->getMessage()], 409);
        }
    }
}
