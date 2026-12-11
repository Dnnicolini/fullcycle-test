<?php

declare(strict_types=1);

namespace App\Orders;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * @phpstan-type OrderRow array{id: int|string, reference: string, customer_name: string, total_cents: int|string, purchased_at: string, status: 'confirmed'|'cancelled'}
 * @phpstan-type TicketRow array{id: int|string, purchase_id: int|string, type: 'cancel'|'refund', status: 'open'|'approved'|'rejected', reason: string, created_at: string, created_by: string, approval_started_at: ?string, resolved_at: ?string, resolved_by: ?string, decision_note: ?string}
 * @phpstan-type Ticket array{id: int, type: 'cancel'|'refund', status: 'open'|'approved'|'rejected', reason: string, createdAt: string, createdBy: string, approvalPending: bool, resolvedAt: ?string, resolvedBy: ?string, decisionNote: ?string}
 * @phpstan-type Order array{id: int, reference: string, customerName: string, totalCents: int, purchasedAt: string, status: 'confirmed'|'cancelled', tickets: list<Ticket>}
 */
final readonly class OrderTickets
{
    private const PAGE_SIZE = 25;
    private const WOO_REFERENCE = '^woo:[1-9][0-9]{0,18}$';

    public function __construct(private Connection $database, private OrderActionGateway $gateway)
    {
    }

    /** @return array{items: list<Order>, nextBeforeId: ?int} */
    public function list(?int $beforeId, ?string $reference = null): array
    {
        $where = $reference === null ? 'reference ~ :reference' : 'reference = :reference';
        $parameters = ['reference' => $reference ?? self::WOO_REFERENCE];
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

    /**
     * @param 'cancel'|'refund' $type
     * @return Ticket
     */
    public function open(int $purchaseId, string $type, string $reason, string $actor): array
    {
        return $this->database->transactional(function () use ($purchaseId, $type, $reason, $actor): array {
            $purchase = $this->lockPurchase($purchaseId);
            /** @var TicketRow|false $existing */
            $existing = $this->database->fetchAssociative(
                "SELECT * FROM order_tickets WHERE purchase_id = ? AND status = 'open'",
                [$purchaseId],
            );
            if ($existing !== false) {
                if ($existing['type'] !== $type) {
                    throw new OrderActionConflict('Este pedido já tem um ticket aberto para outra ação.');
                }

                return self::ticket($existing);
            }
            if ($purchase['status'] !== 'confirmed') {
                throw new OrderActionConflict('Este pedido já está encerrado no Arctron.');
            }

            /** @var TicketRow $row */
            $row = $this->database->fetchAssociative(
                'INSERT INTO order_tickets (purchase_id, type, reason, created_by) VALUES (?, ?, ?, ?) RETURNING *',
                [$purchaseId, $type, $reason, $actor],
            );

            return self::ticket($row);
        });
    }

    /**
     * @param 'approve'|'reject' $decision
     * @return Ticket
     */
    public function decide(int $ticketId, string $decision, ?string $note, string $actor): array
    {
        $purchaseId = $this->database->fetchOne('SELECT purchase_id FROM order_tickets WHERE id = ?', [$ticketId]);
        if ($purchaseId === false) {
            throw new OrderTicketNotFound();
        }
        $purchaseId = (int) $purchaseId;

        $ticket = $this->database->transactional(function () use ($purchaseId, $ticketId, $decision, $note, $actor): array {
            $this->lockPurchase($purchaseId);
            $row = $this->getTicket($ticketId);
            if ($row['status'] !== 'open') {
                $expected = $decision === 'approve' ? 'approved' : 'rejected';
                if ($row['status'] !== $expected) {
                    throw new OrderActionConflict('Este ticket já foi resolvido com outra decisão.');
                }

                return self::ticket($row);
            }

            if ($decision === 'reject') {
                if ($row['approval_started_at'] !== null) {
                    throw new OrderActionConflict('A aprovação já foi iniciada. Retome a aplicação antes de encerrar o ticket.');
                }

                return self::ticket($this->finish($ticketId, 'rejected', $note, $actor));
            }

            // Guarda a intenção antes de chamar a loja. Uma falha ambígua exige retomar este ticket.
            if ($row['approval_started_at'] === null) {
                $this->database->executeStatement('UPDATE order_tickets SET approval_started_at = CURRENT_TIMESTAMP WHERE id = ?', [$ticketId]);
            }

            return self::ticket($this->getTicket($ticketId));
        });

        if ($decision !== 'approve' || $ticket['status'] === 'approved') {
            return $ticket;
        }

        $result = $this->database->transactional(function () use ($purchaseId, $ticketId, $note, $actor): array|OrderActionConflict {
            // O pedido é sempre bloqueado antes dos tickets, inclusive ao abrir outro ticket.
            $purchase = $this->lockPurchase($purchaseId);
            $row = $this->getTicket($ticketId);
            if ($row['status'] === 'approved') {
                return self::ticket($row);
            }
            if ($row['status'] !== 'open' || $row['approval_started_at'] === null) {
                throw new OrderActionConflict('O estado do ticket mudou. Atualize a lista e revise a decisão.');
            }

            $wooId = filter_var(substr($purchase['reference'], 4), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($wooId === false) {
                throw new \LogicException('Referência WooCommerce fora do intervalo suportado.');
            }

            try {
                $this->gateway->apply($wooId, $ticketId, $row['type']);
            } catch (OrderActionConflict $error) {
                // Uma recusa definitiva permite revisar ou rejeitar a solicitação novamente.
                $this->database->executeStatement('UPDATE order_tickets SET approval_started_at = NULL WHERE id = ?', [$ticketId]);

                return $error;
            }

            $this->database->executeStatement("UPDATE purchases SET status = 'cancelled' WHERE id = ?", [$purchaseId]);

            return self::ticket($this->finish($ticketId, 'approved', $note, $actor));
        });
        if ($result instanceof OrderActionConflict) {
            throw $result;
        }

        return $result;
    }

    /** @return OrderRow */
    private function lockPurchase(int $purchaseId): array
    {
        /** @var OrderRow|false $row */
        $row = $this->database->fetchAssociative(
            'SELECT id, reference, customer_name, total_cents, purchased_at, status FROM purchases WHERE id = ? AND reference ~ ? FOR UPDATE',
            [$purchaseId, self::WOO_REFERENCE],
        );
        if ($row === false) {
            throw new OrderTicketNotFound();
        }

        return $row;
    }

    /** @return TicketRow */
    private function getTicket(int $ticketId): array
    {
        /** @var TicketRow|false $row */
        $row = $this->database->fetchAssociative('SELECT * FROM order_tickets WHERE id = ?', [$ticketId]);
        if ($row === false) {
            throw new OrderTicketNotFound();
        }

        return $row;
    }

    /**
     * @param 'approved'|'rejected' $status
     * @return TicketRow
     */
    private function finish(int $ticketId, string $status, ?string $note, string $actor): array
    {
        $this->database->executeStatement(
            'UPDATE order_tickets SET status = ?, resolved_at = CURRENT_TIMESTAMP, resolved_by = ?, decision_note = ?, approval_started_at = NULL WHERE id = ?',
            [$status, $actor, $note, $ticketId],
        );

        return $this->getTicket($ticketId);
    }

    /**
     * @param TicketRow $row
     * @return Ticket
     */
    private static function ticket(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'status' => $row['status'],
            'reason' => $row['reason'],
            'createdAt' => self::apiDate($row['created_at']),
            'createdBy' => $row['created_by'],
            'approvalPending' => $row['approval_started_at'] !== null,
            'resolvedAt' => $row['resolved_at'] !== null ? self::apiDate($row['resolved_at']) : null,
            'resolvedBy' => $row['resolved_by'],
            'decisionNote' => $row['decision_note'],
        ];
    }

    private static function apiDate(string $date): string
    {
        return new \DateTimeImmutable($date)->format(DATE_ATOM);
    }
}
