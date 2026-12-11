<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Command\SeedDemoCommand;
use App\Purchases\Application\PurchaseWriter;
use App\Purchases\Application\RegisterPurchase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedDemoCommandTest extends TestCase
{
    public function testDisabledSeedCanListAndPreviewWithoutWrites(): void
    {
        $writer = $this->createMock(PurchaseWriter::class);
        $writer->expects(self::never())->method('saveIfNew');
        $tester = new CommandTester(new SeedDemoCommand(new RegisterPurchase($writer)));

        self::assertSame(Command::SUCCESS, $tester->execute(['--list' => true]));
        self::assertStringContainsString('recent: seed-001', $tester->getDisplay());
        self::assertStringContainsString('history: seed-011', $tester->getDisplay());
        self::assertStringContainsString('edge: seed-019', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--group' => 'all', '--dry-run' => true]));
        self::assertStringContainsString('24 compras selecionadas', $tester->getDisplay());
        self::assertStringContainsString('seed-024', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['--reference' => 'seed-020', '--dry-run' => true]));
        self::assertStringContainsString('seed-020', $tester->getDisplay());
        self::assertStringNotContainsString('seed-019', $tester->getDisplay());

        self::assertSame(Command::FAILURE, $tester->execute(['--group' => 'all']));
        self::assertStringContainsString('Gravação de seeds desativada', $tester->getDisplay());
    }

    public function testInvalidSelectionsNeverWrite(): void
    {
        $writer = $this->createMock(PurchaseWriter::class);
        $writer->expects(self::never())->method('saveIfNew');
        $tester = new CommandTester(new SeedDemoCommand(new RegisterPurchase($writer), enabled: true));

        self::assertSame(Command::INVALID, $tester->execute(['--group' => 'unknown']));
        self::assertSame(Command::INVALID, $tester->execute(['--reference' => 'unknown']));
        self::assertSame(Command::INVALID, $tester->execute(['--group' => 'recent', '--reference' => 'seed-020']));
        self::assertSame(Command::INVALID, $tester->execute(['--list' => true, '--dry-run' => true]));
    }
}
