<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\OrderTicket;
use App\Orders\OrderTicketAction;
use App\Orders\OrderTicketDecision;
use App\Orders\OrderTicketNotFound;
use App\Orders\OrderTicketQueries;
use App\Orders\OrderTicketStatus;
use App\Orders\OrderTicketStore;
use App\Purchases\Application\WooCommerceReference;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * @phpstan-type OrderRow array{id: int|string, reference: string, customer_name: string, total_cents: int|string, purchased_at: string, status: 'confirmed'|'cancelled'}
 * @phpstan-type TicketRow array{id: int|string, purchase_id: int|string, type: 'cancel'|'refund', status: 'open'|'approved'|'rejected', reason: string, created_at: string, created_by: string, approval_started_at: ?string, resolved_at: ?string, resolved_by: ?string, decision_note: ?string, ...}
 */
final readonly class DbalOrderTickets implements OrderTicketStore, OrderTicketQueries
{
    private const PAGE_SIZE = 25;

    public function __construct(private Connection $database)
    {
    }

    public function list(?int $beforeId, ?string $reference = null): array
    {
        $where = $reference === null ? 'reference ~ :reference' : 'reference = :reference';
        $parameters = ['reference' => $reference ?? WooCommerceReference::PATTERN];
        if ($beforeId !== null) {
            $where .= ' AND id < :beforeId';
            $parameters['beforeId'] = $beforeId;
        }
        $limit = self::PAGE_SIZE + 1;

        /** @var list<OrderRow> $rows */
        $rows = $this->database->fetchAllAssociative(
            "SELECT id, reference, customer_name, total_cents, purchased_at, status
             FROM purchases WHERE $where ORDER BY id DESC LIMIT $limit",
            $parameters,
        );

        $hasMore = count($rows) > self::PAGE_SIZE;
        if ($hasMore) {
            array_pop($rows);
        }
        if ($rows === []) {
            return ['items' => [], 'nextBeforeId' => null];
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        /** @var list<TicketRow> $tickets */
        $tickets = $this->database->fetchAllAssociative(
            'SELECT * FROM order_tickets WHERE purchase_id IN (?) ORDER BY id DESC',
            [$ids],
            [ArrayParameterType::INTEGER],
        );
        $ticketsByPurchase = [];
        foreach ($tickets as $ticket) {
            $ticketsByPurchase[(int) $ticket['purchase_id']][] = self::ticket($ticket);
        }

        $items = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $items[] = [
                'id' => $id,
                'reference' => $row['reference'],
                'customerName' => $row['customer_name'],
                'totalCents' => (int) $row['total_cents'],
                'purchasedAt' => self::apiDate($row['purchased_at']),
                'status' => $row['status'],
                'tickets' => $ticketsByPurchase[$id] ?? [],
            ];
        }

        return ['items' => $items, 'nextBeforeId' => $hasMore ? $ids[array_key_last($ids)] : null];
    }

    public function management(int $purchaseId): ?array
    {
        /** @var list<(TicketRow&array{purchase_status: 'confirmed'|'cancelled', ...})|array{id: null, purchase_status: 'confirmed'|'cancelled'}> $rows */
        $rows = $this->database->fetchAllAssociative(
            <<<'SQL'
                SELECT p.status AS purchase_status, t.*
                FROM purchases p
                LEFT JOIN order_tickets t ON t.purchase_id = p.id
                WHERE p.id = ? AND p.reference ~ ?
                ORDER BY t.id DESC
                SQL,
            [$purchaseId, WooCommerceReference::PATTERN],
        );
        if ($rows === []) {
            return null;
        }

        $tickets = [];
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $tickets[] = self::ticket($row);
            }
        }

        return ['status' => $rows[0]['purchase_status'], 'tickets' => $tickets];
    }

    public function transactional(\Closure $operation): mixed
    {
        return $this->database->transactional($operation);
    }

    public function findPurchaseId(string $reference): ?int
    {
        $id = $this->database->fetchOne('SELECT id FROM purchases WHERE reference = ?', [$reference]);

        return $id === false ? null : (int) $id;
    }

    public function findTicketPurchaseId(int $ticketId): ?int
    {
        $id = $this->database->fetchOne('SELECT purchase_id FROM order_tickets WHERE id = ?', [$ticketId]);

        return $id === false ? null : (int) $id;
    }

    public function lockPurchase(int $purchaseId): array
    {
        /** @var array{reference: string, status: 'confirmed'|'cancelled'}|false $row */
        $row = $this->database->fetchAssociative(
            'SELECT reference, status FROM purchases WHERE id = ? AND reference ~ ? FOR UPDATE',
            [$purchaseId, WooCommerceReference::PATTERN],
        );
        if ($row === false) {
            throw new OrderTicketNotFound();
        }

        return $row;
    }

    public function findOpenTicket(int $purchaseId): ?OrderTicket
    {
        /** @var TicketRow|false $row */
        $row = $this->database->fetchAssociative(
            "SELECT * FROM order_tickets WHERE purchase_id = ? AND status = 'open'",
            [$purchaseId],
        );

        return $row === false ? null : self::ticket($row);
    }

    public function findLatestCancellation(int $purchaseId): ?array
    {
        /** @var array{id: int|string, status: 'open'|'approved'|'rejected'}|false $row */
        $row = $this->database->fetchAssociative(
            "SELECT id, status FROM order_tickets WHERE purchase_id = ? AND type = 'cancel' ORDER BY id DESC LIMIT 1",
            [$purchaseId],
        );

        return $row === false ? null : ['id' => (int) $row['id'], 'status' => $row['status']];
    }

    public function getTicket(int $ticketId): OrderTicket
    {
        /** @var TicketRow|false $row */
        $row = $this->database->fetchAssociative('SELECT * FROM order_tickets WHERE id = ?', [$ticketId]);
        if ($row === false) {
            throw new OrderTicketNotFound();
        }

        return self::ticket($row);
    }

    public function createTicket(int $purchaseId, OrderTicketAction $action, string $reason, string $actor): OrderTicket
    {
        /** @var TicketRow $row */
        $row = $this->database->fetchAssociative(
            'INSERT INTO order_tickets (purchase_id, type, reason, created_by) VALUES (?, ?, ?, ?) RETURNING *',
            [$purchaseId, $action->value, $reason, $actor],
        );

        return self::ticket($row);
    }

    public function setApprovalPending(int $ticketId, bool $pending): void
    {
        $sql = $pending
            ? 'UPDATE order_tickets SET approval_started_at = CURRENT_TIMESTAMP WHERE id = ?'
            : 'UPDATE order_tickets SET approval_started_at = NULL WHERE id = ?';
        $this->database->executeStatement($sql, [$ticketId]);
    }

    public function resolveTicket(int $ticketId, OrderTicketDecision $decision, ?string $note, string $actor): OrderTicket
    {
        $this->database->executeStatement(
            'UPDATE order_tickets SET status = ?, resolved_at = CURRENT_TIMESTAMP, resolved_by = ?, decision_note = ?, approval_started_at = NULL WHERE id = ?',
            [$decision->status()->value, $actor, $note, $ticketId],
        );

        return $this->getTicket($ticketId);
    }

    /**
     * @param TicketRow $row
     */
    private static function ticket(array $row): OrderTicket
    {
        return new OrderTicket(
            id: (int) $row['id'],
            action: OrderTicketAction::from($row['type']),
            status: OrderTicketStatus::from($row['status']),
            reason: $row['reason'],
            createdAt: self::apiDate($row['created_at']),
            createdBy: $row['created_by'],
            approvalPending: $row['approval_started_at'] !== null,
            resolvedAt: $row['resolved_at'] !== null ? self::apiDate($row['resolved_at']) : null,
            resolvedBy: $row['resolved_by'],
            decisionNote: $row['decision_note'],
        );
    }

    private static function apiDate(string $date): string
    {
        return new \DateTimeImmutable($date)->format(DATE_ATOM);
    }
}
