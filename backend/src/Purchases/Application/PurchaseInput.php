<?php

declare(strict_types=1);

namespace App\Purchases\Application;

final readonly class PurchaseInput
{
    /** @param list<PurchaseItem> $items */
    private function __construct(
        public string $reference,
        public \DateTimeImmutable $purchasedAt,
        public int $totalCents,
        public int $discountCents,
        public string $customerName,
        public string $customerEmail,
        public string $customerCpf,
        public array $items,
        public ?string $notes,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<int, int> $sourceSubtotals Exact subtotals from a trusted adapter.
     */
    public static function fromPayload(array $payload, array $sourceSubtotals = []): self
    {
        $reference = InputRules::text($payload['reference'] ?? null, 'reference', 120);
        $purchasedAt = self::date($payload['purchasedAt'] ?? null);
        $total = InputRules::integer($payload['totalCents'] ?? null, 'totalCents', 0, InputRules::MAX_CENTS);
        $discount = InputRules::integer($payload['discountCents'] ?? null, 'discountCents', 0, InputRules::MAX_CENTS);

        $customer = $payload['customer'] ?? null;
        if (!is_array($customer)) {
            throw InputProblem::field('customer', 'Informe o cliente da compra.');
        }

        $items = $payload['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 100) {
            throw InputProblem::field('items', 'Informe de 1 a 100 itens.');
        }

        $purchaseItems = [];
        foreach ($items as $index => $item) {
            $field = "items.$index";
            if (!is_array($item)) {
                throw InputProblem::field($field, 'Informe os dados do item.');
            }

            $name = InputRules::text($item['name'] ?? null, "$field.name", 200);
            $quantity = InputRules::integer($item['quantity'] ?? null, "$field.quantity", 1, InputRules::MAX_QUANTITY);
            $unitPrice = InputRules::integer($item['unitPriceCents'] ?? null, "$field.unitPriceCents", 0, InputRules::MAX_CENTS);
            $subtotal = InputRules::integer($sourceSubtotals[$index] ?? ($quantity * $unitPrice), $field, 0, InputRules::MAX_CENTS);
            $purchaseItems[] = new PurchaseItem($name, $quantity, $unitPrice, $subtotal);
        }

        $notes = $payload['notes'] ?? null;
        if ($notes !== null) {
            if (!is_string($notes) || mb_strlen($notes) > 2000 || str_contains($notes, "\0")) {
                throw InputProblem::field('notes', 'Informe uma observação de até 2.000 caracteres.');
            }
            $notes = trim($notes);
        }

        return new self(
            $reference,
            $purchasedAt,
            $total,
            $discount,
            InputRules::text($customer['name'] ?? null, 'customer.name', 200),
            InputRules::email($customer['email'] ?? null, 'customer.email'),
            InputRules::cpf($customer['cpf'] ?? null, 'customer.cpf'),
            $purchaseItems,
            $notes === '' ? null : $notes,
        );
    }

    private static function date(mixed $value): \DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])$/D', $value) !== 1 || str_starts_with($value, '0000-')) {
            throw InputProblem::field('purchasedAt', 'Informe a data com fuso no formato ISO 8601.');
        }

        try {
            $date = new \DateTimeImmutable($value);
            if (\DateTimeImmutable::getLastErrors() === false) {
                return $date->setTimezone(new \DateTimeZone('UTC'));
            }
        } catch (\DateMalformedStringException) {
        }

        throw InputProblem::field('purchasedAt', 'Informe uma data e hora válidas.');
    }
}
