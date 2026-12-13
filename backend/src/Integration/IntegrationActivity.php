<?php

declare(strict_types=1);

namespace App\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;

final readonly class IntegrationActivity implements IntegrationActivityReader, IntegrationActivityRecorder
{
    public function __construct(
        private Connection $connection,
        private LoggerInterface $logger,
    ) {
    }

    public function recordDelivery(string $outcome, \DateTimeImmutable $occurredAt, string $provider = self::PROVIDER_WOOCOMMERCE): void
    {
        $this->record($provider, 'webhook', $outcome, $occurredAt);
    }

    public function recordProcessing(string $outcome, string $provider = self::PROVIDER_WOOCOMMERCE): void
    {
        $this->record($provider, 'worker', $outcome, new \DateTimeImmutable());
    }

    public function latestWooCommerce(): ?array
    {
        try {
            $rows = $this->connection->fetchAllAssociativeIndexed(<<<'SQL'
                SELECT signal, outcome, to_char(occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"') AS "occurredAt"
                FROM integration_activity
                WHERE provider = :provider
                SQL, ['provider' => self::PROVIDER_WOOCOMMERCE]);
        } catch (Exception) {
            return null;
        }

        $result = [];
        foreach ($rows as $signal => $row) {
            $result[(string) $signal] = [
                'outcome' => (string) $row['outcome'],
                'occurredAt' => (string) $row['occurredAt'],
            ];
        }

        return $result;
    }

    private function record(string $provider, string $signal, string $outcome, \DateTimeImmutable $occurredAt): void
    {
        try {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO integration_activity (provider, signal, outcome, occurred_at)
                VALUES (:provider, :signal, :outcome, :occurred_at)
                ON CONFLICT (provider, signal) DO UPDATE
                SET outcome = EXCLUDED.outcome, occurred_at = EXCLUDED.occurred_at
                WHERE integration_activity.occurred_at < EXCLUDED.occurred_at
                SQL, [
                'provider' => $provider,
                'signal' => $signal,
                'outcome' => $outcome,
                'occurred_at' => $occurredAt->format('Y-m-d\TH:i:s.uP'),
            ]);
        } catch (Exception) {
            // Reporting activity must not change the outcome of publishing or processing.
            $this->logger->error('integration_activity_write_failed', [
                'provider' => $provider,
                'signal' => $signal,
            ]);
        }
    }
}
