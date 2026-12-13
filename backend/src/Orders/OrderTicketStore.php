<?php

declare(strict_types=1);

namespace App\Orders;

interface OrderTicketStore
{
    /**
     * @template Result
     * @param \Closure(): Result $operation
     * @return Result
     */
    public function transactional(\Closure $operation): mixed;

    public function findPurchaseId(string $reference): ?int;

    public function findTicketPurchaseId(int $ticketId): ?int;

    /** @return array{reference: string, status: 'confirmed'|'cancelled'} */
    public function lockPurchase(int $purchaseId): array;

    public function findOpenTicket(int $purchaseId): ?OrderTicket;

    /** @return array{id: int, status: 'open'|'approved'|'rejected'}|null */
    public function findLatestCancellation(int $purchaseId): ?array;

    public function getTicket(int $ticketId): OrderTicket;

    public function createTicket(int $purchaseId, OrderTicketAction $action, string $reason, string $actor): OrderTicket;

    public function setApprovalPending(int $ticketId, bool $pending): void;

    public function resolveTicket(int $ticketId, OrderTicketDecision $decision, ?string $note, string $actor): OrderTicket;
}
