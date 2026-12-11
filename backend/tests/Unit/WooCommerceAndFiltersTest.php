<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Integration\WooCommerce\WooCommerceOrderMapper;
use App\Purchases\Application\InputProblem;
use App\Purchases\Application\PurchaseFilters;
use PHPUnit\Framework\TestCase;

final class WooCommerceAndFiltersTest extends TestCase
{
    public function testMapperPreservesExactSubtotalWhenUnitPriceRounds(): void
    {
        $mapper = new WooCommerceOrderMapper();
        $purchase = $mapper->map([
            'id' => 42,
            'currency' => 'BRL',
            'date_created_gmt' => '2026-12-10T05:30:00',
            'total' => '6.00',
            'discount_total' => '1.00',
            'billing' => ['first_name' => 'Ana', 'last_name' => 'Lima', 'email' => 'ANA@example.test'],
            'line_items' => [['name' => 'Caneca', 'quantity' => 3, 'subtotal' => '7.00']],
            'meta_data' => [['key' => '_wc_other/arctron/cpf', 'value' => '529.982.247-25']],
            'customer_note' => 'Entregar à tarde',
        ]);

        self::assertSame('woo:42', $purchase->reference);
        self::assertSame('ana@example.test', $purchase->customerEmail);
        self::assertSame('52998224725', $purchase->customerCpf);
        self::assertSame(233, $purchase->items[0]->unitPriceCents);
        self::assertSame(700, $purchase->items[0]->subtotalCents);
    }

    public function testMapperRejectsNonBrlCurrency(): void
    {
        $mapper = new WooCommerceOrderMapper();
        $this->expectException(InputProblem::class);
        $mapper->map(['id' => 1, 'currency' => 'USD']);
    }

    public function testFiltersTrackSensitiveFieldsAndMaxId(): void
    {
        $filters = PurchaseFilters::fromPayload([
            'customerCpf' => '529.982.247-25',
            'customerEmail' => 'teste@example.test',
            'maxId' => 500,
        ], 'America/Sao_Paulo');

        self::assertSame(500, $filters->maxId);
        self::assertSame(['customerCpf', 'customerEmail'], $filters->sensitiveFilterFields());
    }
}
