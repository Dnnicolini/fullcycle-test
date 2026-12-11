<?php

declare(strict_types=1);

namespace App\Command;

use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseOrigin;
use App\Purchases\Application\RegisterPurchase;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:seed-demo',
    description: 'Popula compras sintéticas de demonstração de forma idempotente para explorar o dashboard.',
)]
final class SeedDemoCommand extends Command
{
    public function __construct(
        private readonly RegisterPurchase $registerPurchase,
        private readonly string $timezone = 'America/Porto_Velho',
        private readonly bool $enabled = false,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('group', null, InputOption::VALUE_REQUIRED, 'Seleciona um grupo: all, recent, history ou edge.')
            ->addOption('reference', null, InputOption::VALUE_REQUIRED, 'Executa apenas a compra com a referência informada.')
            ->addOption('list', null, InputOption::VALUE_NONE, 'Lista grupos e referências sem gravar compras.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Mostra as referências selecionadas sem gravar compras.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $group = $input->getOption('group');
        $reference = $input->getOption('reference');
        $list = $input->getOption('list');
        $dryRun = $input->getOption('dry-run');

        if (($group !== null && $reference !== null) || ($list && ($group !== null || $reference !== null || $dryRun))) {
            $output->writeln('Use --list sozinho e escolha apenas uma entre --group e --reference.');

            return Command::INVALID;
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone($this->timezone));
        $groups = self::fixtures($now);

        if ($list) {
            $output->writeln('all: todos os grupos');
            foreach ($groups as $name => $fixtures) {
                $output->writeln(sprintf('%s: %s', $name, implode(', ', array_keys($fixtures))));
            }

            return Command::SUCCESS;
        }

        if ($group !== null && $group !== 'all' && (!is_string($group) || !isset($groups[$group]))) {
            $output->writeln('Grupo de seed desconhecido. Use --list para consultar as opções.');

            return Command::INVALID;
        }

        $all = array_merge(...array_values($groups));
        $fixtures = match ($group) {
            null => array_merge($groups['recent'], $groups['history']),
            'all' => $all,
            default => $groups[$group],
        };

        if ($reference !== null) {
            if (!is_string($reference) || !isset($all[$reference])) {
                $output->writeln('Referência de seed desconhecida. Use --list para consultar as opções.');

                return Command::INVALID;
            }
            $fixtures = [$reference => $all[$reference]];
        }

        if ($dryRun) {
            $count = count($fixtures);
            $output->writeln(sprintf('Prévia: %d %s.', $count, $count === 1 ? 'compra selecionada' : 'compras selecionadas'));
            $output->writeln(implode(', ', array_keys($fixtures)));

            return Command::SUCCESS;
        }

        if (!$this->enabled) {
            $output->writeln('Gravação de seeds desativada neste ambiente. Use --dry-run para ver a seleção.');

            return Command::FAILURE;
        }

        $created = 0;
        $skipped = 0;

        foreach ($fixtures as $payload) {
            $result = $this->registerPurchase->execute(PurchaseInput::fromPayload($payload), PurchaseOrigin::RestApi);
            if ($result->created) {
                ++$created;
            } else {
                ++$skipped;
            }
        }

        $output->writeln(sprintf(
            'Seed concluído: %d %s, %d %s.',
            $created,
            $created === 1 ? 'compra criada' : 'compras criadas',
            $skipped,
            $skipped === 1 ? 'já existente' : 'já existentes',
        ));

        return Command::SUCCESS;
    }

    /** @return array{recent: array<string, array<string, mixed>>, history: array<string, array<string, mixed>>, edge: array<string, array<string, mixed>>} */
    private static function fixtures(\DateTimeImmutable $now): array
    {
        $customers = [
            ['name' => 'Camila Nogueira', 'email' => 'camila.nogueira@example.test', 'cpf' => '529.982.247-25'],
            ['name' => 'Rafael Menezes', 'email' => 'rafael.menezes@example.test', 'cpf' => '111.444.777-35'],
            ['name' => 'Beatriz Duarte', 'email' => 'beatriz.duarte@example.test', 'cpf' => '123.456.789-09'],
            ['name' => 'Lucas Ferreira', 'email' => 'lucas.ferreira@example.test', 'cpf' => '987.654.321-00'],
            ['name' => 'Mariana Costa', 'email' => 'mariana.costa@example.test', 'cpf' => '456.789.123-64'],
            ['name' => 'Camila Nogueira', 'email' => 'camila.homonima@example.test', 'cpf' => '000.000.001-91'],
            ['name' => 'João Vítor de Sá', 'email' => 'joao.sa@example.test', 'cpf' => '00000000272'],
            ['name' => 'Ana Lúcia Ribeiro', 'email' => 'ana.ribeiro@example.test', 'cpf' => '000.000.003-53'],
        ];

        $catalog = [
            'cabo' => ['name' => 'Cabo USB-C', 'unitPriceCents' => 4500],
            'suporte' => ['name' => 'Suporte de mesa', 'unitPriceCents' => 8900],
            'teclado' => ['name' => 'Teclado mecânico', 'unitPriceCents' => 34900],
            'mouse' => ['name' => 'Mouse ergonômico', 'unitPriceCents' => 17900],
            'hub' => ['name' => 'Hub USB-C 7 portas', 'unitPriceCents' => 21900],
            'headset' => ['name' => 'Headset Bluetooth', 'unitPriceCents' => 28900],
            'case' => ['name' => 'Case para notebook', 'unitPriceCents' => 7590],
            'guia' => ['name' => 'Guia digital de instalação', 'unitPriceCents' => 0],
            'adaptador' => ['name' => 'Adaptador USB-C', 'unitPriceCents' => 2499],
            'licenca' => ['name' => 'Licença de demonstração', 'unitPriceCents' => 1],
        ];

        $specs = [
            'recent' => [
                ['seed-001', 1, 0, [['cabo', 2], ['suporte', 1]], 1500, 'Produto enviado para o cliente por SEDEX'],
                ['seed-002', 2, 1, [['teclado', 1], ['mouse', 1]], 5000, 'Entrega agendada em horário comercial'],
                ['seed-003', 4, 2, [['hub', 1], ['cabo', 3]], 2000, 'Cupom DEMO10 aplicado no checkout'],
                ['seed-004', 6, 3, [['headset', 1]], 0, null],
                ['seed-005', 8, 4, [['suporte', 2], ['mouse', 1]], 3000, 'Embalagem reforçada para presente'],
                ['seed-006', 11, 0, [['teclado', 1]], 3500, 'Retirada confirmada pelo comprador'],
                ['seed-007', 14, 1, [['cabo', 4], ['hub', 1]], 2500, 'Produto enviado para o cliente por transportadora'],
                ['seed-008', 18, 2, [['headset', 1], ['suporte', 1]], 4000, null],
                ['seed-009', 22, 3, [['mouse', 2]], 1800, 'Nota fiscal emitida automaticamente'],
                ['seed-010', 26, 4, [['teclado', 1], ['hub', 1], ['cabo', 1]], 6000, 'Pedido prioritário via SEDEX 10'],
            ],
            'history' => [
                ['seed-011', 34, 0, [['headset', 2]], 5000, 'Compra corporativa para equipe remota'],
                ['seed-012', 41, 1, [['suporte', 3]], 2000, null],
                ['seed-013', 49, 2, [['teclado', 1], ['cabo', 2]], 3000, 'Produto enviado para o cliente por PAC'],
                ['seed-014', 57, 3, [['hub', 2], ['mouse', 1]], 4500, 'Conferência dupla solicitada pelo cliente'],
                ['seed-015', 65, 4, [['cabo', 5]], 1000, null],
                ['seed-016', 73, 0, [['headset', 1], ['mouse', 1]], 3500, 'Entrega expressa confirmada'],
                ['seed-017', 81, 2, [['teclado', 2]], 7000, 'Desconto progressivo de volume'],
                ['seed-018', 87, 1, [['suporte', 1], ['hub', 1]], 1500, 'Primeiro pedido recorrente do trimestre'],
            ],
            'edge' => [
                ['seed-019', 1, 5, [['case', 1], ['adaptador', 2]], 0, 'Retirada no balcão, sem cupom de desconto'],
                ['seed-020', 3, 6, [['case', 1]], 7590, 'Cortesia de campanha com desconto integral'],
                ['seed-021', 7, 7, [['hub', 1], ['guia', 1]], 0, 'Guia digital incluso como brinde'],
                ['seed-022', 13, 6, [['case', 150], ['adaptador', 150]], 150000, 'Lote corporativo com desconto por volume'],
                ['seed-023', 28, 5, [['licenca', 1]], 0, null],
                ['seed-024', 120, 7, [['adaptador', 2], ['case', 1], ['guia', 1]], 991, 'Pedido anterior ao trimestre atual'],
            ],
        ];

        $fixtures = ['recent' => [], 'history' => [], 'edge' => []];
        foreach ($specs as $group => $purchases) {
            foreach ($purchases as [$reference, $daysAgo, $customerIndex, $lines, $discountCents, $notes]) {
                $items = [];
                $gross = 0;
                foreach ($lines as [$sku, $quantity]) {
                    $product = $catalog[$sku];
                    $items[] = [
                        'name' => $product['name'],
                        'quantity' => $quantity,
                        'unitPriceCents' => $product['unitPriceCents'],
                    ];
                    $gross += $quantity * $product['unitPriceCents'];
                }

                $purchasedAt = $now
                    ->modify(sprintf('-%d days', $daysAgo))
                    ->setTime(10 + ($customerIndex % 5) * 2, 15, 0)
                    ->format(DATE_ATOM);

                $fixtures[$group][$reference] = [
                    'reference' => $reference,
                    'purchasedAt' => $purchasedAt,
                    'totalCents' => $gross - $discountCents,
                    'discountCents' => $discountCents,
                    'customer' => $customers[$customerIndex],
                    'items' => $items,
                    'notes' => $notes,
                ];
            }
        }

        return $fixtures;
    }
}
