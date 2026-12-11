<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Purchases\Infrastructure\CpfLookup;
use PHPUnit\Framework\TestCase;

final class CpfLookupTest extends TestCase
{
    public function testHashesWithPrimaryAndPreviousKeysForRotation(): void
    {
        $primary = 'chave-cpf-primaria-com-mais-de-32-bytes';
        $previous = 'chave-cpf-anterior-com-mais-de-32-bytes';

        $lookup = new CpfLookup($primary, $previous);
        $hashes = $lookup->hashes('52998224725');

        self::assertCount(2, $hashes);
        self::assertSame(hash_hmac('sha256', '52998224725', $primary), $lookup->hash('52998224725'));
        self::assertSame(hash_hmac('sha256', '52998224725', $primary), $hashes[0]);
        self::assertSame(hash_hmac('sha256', '52998224725', $previous), $hashes[1]);
    }

    public function testRejectsShortKeys(): void
    {
        $this->expectException(\LogicException::class);
        new CpfLookup('curta');
    }
}
