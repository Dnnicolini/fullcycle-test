<?php

declare(strict_types=1);

namespace App\Observability;

use Psr\Log\AbstractLogger;

final class JsonStderrLogger extends AbstractLogger
{
    private const BLOCKED_KEYS = [
        'password',
        'cpf',
        'email',
        'authorization',
        'token',
        'secret',
        'notes',
        'cookie',
        'session',
    ];

    /** @var resource|null */
    private mixed $stream = null;

    public function __construct(
        private readonly CorrelationContext $correlation,
        private readonly string $channel = 'arctron',
        private readonly ?string $destination = 'php://stderr',
    ) {
    }

    /** @param array<array-key, mixed> $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if ($this->destination === null) {
            return;
        }

        $safeContext = [];
        foreach ($context as $key => $value) {
            $keyName = (string) $key;
            if ($this->isBlockedKey($keyName)) {
                $safeContext[$keyName] = '[redacted]';
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $safeContext[$keyName] = $value;
            } elseif (is_array($value)) {
                $safeContext[$keyName] = array_values(array_filter($value, static fn (mixed $item): bool => is_scalar($item)));
            }
        }

        $entry = [
            'timestamp' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'),
            'level' => is_string($level) ? $level : 'info',
            'channel' => $this->channel,
            'correlationId' => $this->correlation->get(),
            'message' => (string) $message,
            'context' => $safeContext,
        ];

        $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($line)) {
            return;
        }

        if ($this->stream === null) {
            $opened = @fopen($this->destination, 'ab');
            if ($opened === false) {
                return;
            }
            $this->stream = $opened;
        }

        @fwrite($this->stream, $line."\n");
    }

    private function isBlockedKey(string $key): bool
    {
        $normalized = strtolower($key);
        foreach (self::BLOCKED_KEYS as $blocked) {
            if (str_contains($normalized, $blocked)) {
                return true;
            }
        }

        return false;
    }
}
