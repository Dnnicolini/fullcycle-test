<?php

declare(strict_types=1);

namespace App\Integration\WooCommerce;

use App\Purchases\Application\InputProblem;
use App\Purchases\Application\InputRules;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\WooCommerceReference;

final class WooCommerceOrderMapper
{
    private const CPF_META = '_wc_other/arctron/cpf';

    /** @param array<string, mixed> $order */
    public function map(array $order): PurchaseInput
    {
        if (($order['currency'] ?? null) !== 'BRL') {
            throw InputProblem::field('currency', 'O pedido deve usar BRL.');
        }

        $orderId = InputRules::integer($order['id'] ?? null, 'id', 1, PHP_INT_MAX);
        $createdAt = $order['date_created_gmt'] ?? null;
        if (is_string($createdAt) && preg_match('/[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?$/D', $createdAt) === 1) {
            $createdAt .= 'Z';
        }

        $billing = $order['billing'] ?? null;
        if (!is_array($billing)) {
            throw InputProblem::field('billing', 'Informe o cliente do pedido.');
        }

        $firstName = $billing['first_name'] ?? null;
        $lastName = $billing['last_name'] ?? null;
        $name = is_string($firstName) && is_string($lastName) ? trim("$firstName $lastName") : null;

        $lines = $order['line_items'] ?? null;
        if (!is_array($lines) || !array_is_list($lines) || count($lines) > 100) {
            throw InputProblem::field('line_items', 'Informe os itens do pedido.');
        }

        $items = [];
        $subtotals = [];
        foreach ($lines as $index => $line) {
            if (!is_array($line)) {
                throw InputProblem::field("line_items.$index", 'Informe um item válido.');
            }

            $quantity = InputRules::integer($line['quantity'] ?? null, "line_items.$index.quantity", 1, InputRules::MAX_QUANTITY);
            $subtotal = self::cents($line['subtotal'] ?? null, "line_items.$index.subtotal");
            $items[] = [
                'name' => $line['name'] ?? null,
                'quantity' => $quantity,
                'unitPriceCents' => intdiv($subtotal + intdiv($quantity, 2), $quantity),
            ];
            $subtotals[] = $subtotal;
        }

        return PurchaseInput::fromPayload([
            'reference' => WooCommerceReference::fromOrderId($orderId),
            'purchasedAt' => $createdAt,
            'totalCents' => self::cents($order['total'] ?? null, 'total'),
            'discountCents' => self::cents($order['discount_total'] ?? null, 'discount_total'),
            'customer' => ['name' => $name, 'email' => $billing['email'] ?? null, 'cpf' => self::cpf($order['meta_data'] ?? [])],
            'items' => $items,
            'notes' => $order['customer_note'] ?? null,
        ], $subtotals);
    }

    private static function cents(mixed $value, string $field): int
    {
        if (!is_string($value) || preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2}))?$/D', $value, $parts) !== 1) {
            throw InputProblem::field($field, 'Informe um valor decimal válido em BRL.');
        }

        $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        return InputRules::integer($cents, $field, 0, InputRules::MAX_CENTS);
    }

    private static function cpf(mixed $metadata): mixed
    {
        if (is_array($metadata)) {
            foreach ($metadata as $entry) {
                if (is_array($entry) && ($entry['key'] ?? null) === self::CPF_META) {
                    return $entry['value'] ?? null;
                }
            }
        }

        return null;
    }
}
