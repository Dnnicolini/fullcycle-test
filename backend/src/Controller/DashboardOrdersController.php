<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\ApiRequest;
use App\Orders\OrderActionConflict;
use App\Orders\OrderActionUnavailable;
use App\Orders\OrderTicketAction;
use App\Orders\OrderTicketDecision;
use App\Orders\OrderTicketNotFound;
use App\Orders\OrderTicketQueries;
use App\Orders\OrderTickets;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use App\Purchases\Application\WooCommerceReference;
use App\Purchases\Application\WooOrderDetails;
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
        private OrderTicketQueries $orderQueries,
        private WooOrderDetails $orderDetails,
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
            if (!is_string($reference) || WooCommerceReference::orderId($reference) === null) {
                throw InputProblem::field('reference', 'Informe uma referência WooCommerce válida, por exemplo woo:51.');
            }
        }

        return new JsonResponse($this->orderQueries->list($before, $reference) + [
            'canManage' => $this->authorization->isGranted('ROLE_DASHBOARD_ORDER_MANAGER'),
        ]);
    }

    #[Route('/orders/{id}', name: 'dashboard_order_detail', requirements: ['id' => '[1-9][0-9]*'], methods: ['GET'])]
    public function detail(string $id, Request $request): JsonResponse
    {
        $includeTickets = match ($request->query->all()['includeTickets'] ?? 'false') {
            'true' => true,
            'false' => false,
            default => throw InputProblem::field('includeTickets', 'Informe true ou false para incluir os tickets.'),
        };
        $order = $this->orderDetails->findWooOrderById(self::id($id));
        if ($order === null) {
            throw new NotFoundHttpException();
        }

        if (!$includeTickets) {
            return new JsonResponse($order);
        }

        $management = $this->orderQueries->management($order->id);
        if ($management === null) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse($order->jsonSerialize() + [
            'management' => $management + [
                'canManage' => $this->authorization->isGranted('ROLE_DASHBOARD_ORDER_MANAGER'),
            ],
        ]);
    }

    #[Route('/orders/{id}/tickets', name: 'dashboard_order_ticket_open', requirements: ['id' => '[1-9][0-9]*'], methods: ['POST'])]
    public function open(string $id, Request $request): JsonResponse
    {
        $payload = ApiRequest::object($request);
        $type = $payload['type'] ?? null;
        $action = is_string($type) ? OrderTicketAction::tryFrom($type) : null;
        if ($action === null) {
            throw InputProblem::field('type', 'Escolha cancelamento ou reembolso.');
        }
        $reason = InputRules::text($payload['reason'] ?? null, 'reason', self::MAX_NOTE_LENGTH);

        try {
            return new JsonResponse($this->orders->open(self::id($id), $action, $reason, $this->actor()), 201);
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
        $value = $payload['decision'] ?? null;
        $decision = is_string($value) ? OrderTicketDecision::tryFrom($value) : null;
        if ($decision === null) {
            throw InputProblem::field('decision', 'Escolha aprovar ou rejeitar.');
        }
        $note = null;
        if ($decision === OrderTicketDecision::Reject || array_key_exists('note', $payload)) {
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
