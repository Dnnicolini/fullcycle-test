<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;

final readonly class WooCommerceActivity
{
    public function __construct(private Connection $connection)
    {
    }

    public function recordDelivery(string $outcome, \DateTimeImmutable $occurredAt): void
    {
        $this->record('webhook', $outcome, $occurredAt);
    }

    public function recordProcessing(bool $created): void
    {
        $this->record('worker', $created ? 'created' : 'duplicate', new \DateTimeImmutable());
    }

    /** @return array<string, array{outcome: string, occurredAt: string}> */
    public function latest(): array
    {
        return $this->connection->fetchAllAssociativeIndexed(<<<'SQL'
            SELECT signal, outcome, to_char(occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS "occurredAt"
            FROM woocommerce_activity
            SQL);
    }

    private function record(string $signal, string $outcome, \DateTimeImmutable $occurredAt): void
    {
        try {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO woocommerce_activity (signal, outcome, occurred_at)
                VALUES (:signal, :outcome, :occurred_at)
                ON CONFLICT (signal) DO UPDATE
                SET outcome = EXCLUDED.outcome, occurred_at = EXCLUDED.occurred_at
                WHERE woocommerce_activity.occurred_at < EXCLUDED.occurred_at
                SQL, [
                'signal' => $signal,
                'outcome' => $outcome,
                'occurred_at' => $occurredAt->format('Y-m-d\TH:i:s.uP'),
            ]);
        } catch (Exception) {
            // Reporting activity must not change the outcome of publishing or processing.
            error_log(sprintf('woocommerce activity=%s result=write_failed', $signal));
        }
    }
}
