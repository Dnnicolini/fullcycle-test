<?php

declare(strict_types=1);

namespace App\Orders;

final readonly class OrderTicket implements \JsonSerializable
{
    public function __construct(
        public int $id,
        public OrderTicketAction $action,
        public OrderTicketStatus $status,
        public string $reason,
        public string $createdAt,
        public string $createdBy,
        public bool $approvalPending,
        public ?string $resolvedAt,
        public ?string $resolvedBy,
        public ?string $decisionNote,
    ) {
    }

    public function assertSameAction(OrderTicketAction $action): void
    {
        if ($this->action !== $action) {
            throw new OrderActionConflict('Este pedido já tem um ticket aberto para outra ação.');
        }
    }

    public function alreadyResolvedFor(OrderTicketDecision $decision): bool
    {
        if ($this->status === OrderTicketStatus::Open) {
            return false;
        }
        if ($this->status !== $decision->status()) {
            throw new OrderActionConflict('Este ticket já foi resolvido com outra decisão.');
        }

        return true;
    }

    public function assertCanReject(): void
    {
        if ($this->approvalPending) {
            throw new OrderActionConflict('A aprovação já foi iniciada. Retome a aplicação antes de encerrar o ticket.');
        }
    }

    public function assertApprovalInProgress(): void
    {
        if ($this->status !== OrderTicketStatus::Open || !$this->approvalPending) {
            throw new OrderActionConflict('O estado do ticket mudou. Atualize a lista e revise a decisão.');
        }
    }

    /** @return array{id: int, type: 'cancel'|'refund', status: 'open'|'approved'|'rejected', reason: string, createdAt: string, createdBy: string, approvalPending: bool, resolvedAt: ?string, resolvedBy: ?string, decisionNote: ?string} */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->action->value,
            'status' => $this->status->value,
            'reason' => $this->reason,
            'createdAt' => $this->createdAt,
            'createdBy' => $this->createdBy,
            'approvalPending' => $this->approvalPending,
            'resolvedAt' => $this->resolvedAt,
            'resolvedBy' => $this->resolvedBy,
            'decisionNote' => $this->decisionNote,
        ];
    }
}
