<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Integration\Infrastructure\MessengerQueueStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class MessengerQueueStatusTest extends TestCase
{
    public function testFreshReadBypassesCacheWithoutReplacingItsSnapshot(): void
    {
        $purchases = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $purchases->expects(self::exactly(2))->method('getMessageCount')->willReturnOnConsecutiveCalls(2, 7);
        $failures = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $failures->expects(self::exactly(2))->method('getMessageCount')->willReturnOnConsecutiveCalls(1, 0);
        $status = new MessengerQueueStatus($purchases, $failures, new ArrayAdapter());

        $cached = ['status' => 'online', 'pending' => 2, 'failed' => 1];
        self::assertSame($cached, $status->read());
        self::assertSame($cached, $status->read());
        self::assertSame(['status' => 'online', 'pending' => 7, 'failed' => 0], $status->read(fresh: true));
        self::assertSame($cached, $status->read());
    }

    public function testUnavailableTransportCachesAnOfflineResultWithTheConfiguredLifetime(): void
    {
        $purchases = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $purchases->expects(self::once())->method('getMessageCount')->willThrowException(new TransportException());
        $failures = $this->createMockForIntersectionOfInterfaces([TransportInterface::class, MessageCountAwareInterface::class]);
        $failures->expects(self::never())->method('getMessageCount');
        $item = $this->createMock(ItemInterface::class);
        $item->expects(self::once())->method('expiresAfter')->with(12)->willReturnSelf();
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::once())->method('get')->with('dashboard.queue.status')
            ->willReturnCallback(static fn (string $key, callable $compute): array => $compute($item));

        $status = new MessengerQueueStatus($purchases, $failures, $cache, cacheTtlSeconds: 12);

        self::assertSame(['status' => 'offline', 'pending' => null, 'failed' => null], $status->read());
    }
}
