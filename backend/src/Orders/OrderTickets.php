<?php

declare(strict_types=1);

namespace App\Orders;

use App\Purchases\Application\PurchaseClosure;
use App\Purchases\Application\WooCommerceReference;

final readonly class OrderTickets
{
    public function __construct(
        private OrderTicketStore $store,
        private OrderActionGateway $gateway,
        private PurchaseClosure $purchases,
    ) {
    }

    /** @return array{id: int, status: 'open'|'approved'|'rejected'}|null */
    public function customerCancellation(int $orderId, ?string $reason = null): ?array
    {
        $purchaseId = $this->store->findPurchaseId(WooCommerceReference::fromOrderId($orderId));
        if ($purchaseId === null) {
            throw new OrderTicketNotFound();
        }

        if ($reason !== null) {
            $ticket = $this->open($purchaseId, OrderTicketAction::Cancel, $reason, 'Cliente da loja');

            return ['id' => $ticket->id, 'status' => $ticket->status->value];
        }

        return $this->store->findLatestCancellation($purchaseId);
    }

    public function open(int $purchaseId, OrderTicketAction $action, string $reason, string $actor): OrderTicket
    {
        return $this->store->transactional(function () use ($purchaseId, $action, $reason, $actor): OrderTicket {
            $purchase = $this->store->lockPurchase($purchaseId);
            $existing = $this->store->findOpenTicket($purchaseId);
            if ($existing !== null) {
                $existing->assertSameAction($action);

                return $existing;
            }
            if ($purchase['status'] !== 'confirmed') {
                throw new OrderActionConflict('Este pedido já está encerrado no Arctron.');
            }

            return $this->store->createTicket($purchaseId, $action, $reason, $actor);
        });
    }

    public function decide(int $ticketId, OrderTicketDecision $decision, ?string $note, string $actor): OrderTicket
    {
        $purchaseId = $this->store->findTicketPurchaseId($ticketId);
        if ($purchaseId === null) {
            throw new OrderTicketNotFound();
        }

        $ticket = $this->store->transactional(function () use ($purchaseId, $ticketId, $decision, $note, $actor): OrderTicket {
            $purchase = $this->store->lockPurchase($purchaseId);
            $current = $this->store->getTicket($ticketId);
            if ($current->alreadyResolvedFor($decision)) {
                return $current;
            }

            if ($decision === OrderTicketDecision::Reject) {
                $current->assertCanReject();

                return $this->store->resolveTicket($ticketId, $decision, $note, $actor);
            }

            // Guarda a intenção antes de chamar a loja. Uma falha ambígua exige retomar este ticket.
            if ($current->approvalPending) {
                return $current;
            }
            if ($purchase['status'] !== 'confirmed') {
                throw new OrderActionConflict('O pedido já está encerrado. Registre a decisão no histórico.');
            }
            $this->store->setApprovalPending($ticketId, true);

            return $this->store->getTicket($ticketId);
        });

        if ($decision !== OrderTicketDecision::Approve || $ticket->status === OrderTicketStatus::Approved) {
            return $ticket;
        }

        $result = $this->store->transactional(function () use ($purchaseId, $ticketId, $note, $actor): OrderTicket|OrderActionConflict {
            // O pedido é sempre bloqueado antes dos tickets, inclusive ao abrir outro ticket.
            $purchase = $this->store->lockPurchase($purchaseId);
            $current = $this->store->getTicket($ticketId);
            if ($current->status === OrderTicketStatus::Approved) {
                return $current;
            }
            $current->assertApprovalInProgress();

            $wooId = WooCommerceReference::orderId($purchase['reference']);
            if ($wooId === null) {
                throw new \LogicException('Referência WooCommerce fora do intervalo suportado.');
            }

            try {
                $this->gateway->apply($wooId, $ticketId, $current->action);
            } catch (OrderActionConflict $error) {
                // Uma recusa definitiva permite revisar ou rejeitar a solicitação novamente.
                $this->store->setApprovalPending($ticketId, false);

                return $error;
            }

            $this->purchases->closeExisting($purchaseId);

            return $this->store->resolveTicket($ticketId, OrderTicketDecision::Approve, $note, $actor);
        });
        if ($result instanceof OrderActionConflict) {
            throw $result;
        }

        return $result;
    }
}
