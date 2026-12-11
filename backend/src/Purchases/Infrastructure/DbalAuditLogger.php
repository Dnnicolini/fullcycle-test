<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

use App\Observability\CorrelationContext;
use App\Purchases\Application\AuditLogger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;

final readonly class DbalAuditLogger implements AuditLogger
{
    public function __construct(
        private Connection $connection,
        private CorrelationContext $correlation,
        private LoggerInterface $logger,
    ) {
    }

    public function record(string $actor, string $action, array $metadata = []): void
    {
        try {
            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO audit_logs (occurred_at, actor, action, correlation_id, metadata)
                VALUES (:occurred_at, :actor, :action, :correlation_id, CAST(:metadata AS jsonb))
                SQL, [
                'occurred_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.uP'),
                'actor' => substr($actor, 0, 120),
                'action' => substr($action, 0, 64),
                'correlation_id' => $this->correlation->get(),
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            ]);
        } catch (Exception|\JsonException) {
            $this->logger->error('audit_log_write_failed', ['action' => $action]);
        }
    }
}
