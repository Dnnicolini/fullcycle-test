<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Orders\OrderActionConflict;
use App\Orders\OrderActionUnavailable;
use App\Orders\OrderTicketNotFound;
use App\Orders\OrderTickets;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use App\Purchases\Application\PurchaseQueries;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[Route('/api/dashboard')]
final readonly class DashboardOrdersController
{
    private const MAX_NOTE_LENGTH = 500;

    public function __construct(
        private OrderTickets $orders,
        private PurchaseQueries $purchases,
        private TokenStorageInterface $tokens,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    #[Route('/orders', name: 'dashboard_orders', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $query = $request->query->all();
        $before = null;
        if (array_key_exists('beforeId', $query)) {
            $before = filter_var($query['beforeId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($before === false) {
                throw InputProblem::field('beforeId', 'Informe um cursor de pedido válido.');
            }
        }

        $reference = null;
        if (array_key_exists('reference', $query)) {
            $reference = $query['reference'];
            if (!is_string($reference) || preg_match('/^woo:[1-9][0-9]{0,18}$/D', $reference) !== 1
                || filter_var(substr($reference, 4), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw InputProblem::field('reference', 'Informe uma referência WooCommerce válida, por exemplo woo:51.');
            }
        }

        return new JsonResponse($this->orders->list($before, $reference) + [
            'canManage' => $this->authorization->isGranted('ROLE_DASHBOARD_ORDER_MANAGER'),
        ]);
    }

    #[Route('/orders/{id}', name: 'dashboard_order_detail', requirements: ['id' => '[1-9][0-9]*'], methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $order = $this->purchases->findWooOrderById(self::id($id));
        if ($order === null) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse($order);
    }

    #[Route('/orders/{id}/tickets', name: 'dashboard_order_ticket_open', requirements: ['id' => '[1-9][0-9]*'], methods: ['POST'])]
    public function open(string $id, Request $request): JsonResponse
    {
        $payload = ApiRequest::object($request);
        $type = $payload['type'] ?? null;
        if ($type !== 'cancel' && $type !== 'refund') {
            throw InputProblem::field('type', 'Escolha cancelamento ou reembolso.');
        }
        $reason = InputRules::text($payload['reason'] ?? null, 'reason', self::MAX_NOTE_LENGTH);

        try {
            return new JsonResponse($this->orders->open(self::id($id), $type, $reason, $this->actor()), 201);
        } catch (OrderTicketNotFound) {
            throw new NotFoundHttpException();
        } catch (OrderActionConflict $error) {
            return new JsonResponse(['message' => $error->getMessage()], 409);
        }
    }

    #[Route('/order-tickets/{id}/decide', name: 'dashboard_order_ticket_decide', requirements: ['id' => '[1-9][0-9]*'], methods: ['POST'])]
    public function decide(string $id, Request $request): JsonResponse
    {
        $payload = ApiRequest::object($request);
        $decision = $payload['decision'] ?? null;
        if ($decision !== 'approve' && $decision !== 'reject') {
            throw InputProblem::field('decision', 'Escolha aprovar ou rejeitar.');
        }
        $note = null;
        if ($decision === 'reject' || array_key_exists('note', $payload)) {
            $note = InputRules::text($payload['note'] ?? null, 'note', self::MAX_NOTE_LENGTH);
        }

        try {
            return new JsonResponse($this->orders->decide(self::id($id), $decision, $note, $this->actor()));
        } catch (OrderTicketNotFound) {
            throw new NotFoundHttpException();
        } catch (OrderActionConflict $error) {
            return new JsonResponse(['message' => $error->getMessage()], 409);
        } catch (OrderActionUnavailable) {
            return new JsonResponse(['message' => 'O WooCommerce está indisponível. Retome a aprovação neste mesmo ticket.'], 503);
        }
    }

    private function actor(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? throw new AccessDeniedException();
    }

    private static function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new NotFoundHttpException();
        }

        return $id;
    }
}
