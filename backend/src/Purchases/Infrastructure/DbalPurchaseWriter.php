<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseItem;
use App\Purchases\Application\PurchaseResult;
use App\Purchases\Application\PurchaseWriter;
use Doctrine\DBAL\Connection;

final readonly class DbalPurchaseWriter implements PurchaseWriter
{
    public function __construct(private Connection $connection, private CpfLookup $cpfLookup)
    {
    }

    public function saveIfNew(PurchaseInput $purchase): PurchaseResult
    {
        try {
            return $this->connection->transactional(fn (): PurchaseResult => $this->insert($purchase));
        } catch (DuplicatePurchase) {
            $id = $this->connection->fetchOne(
                'SELECT id FROM purchases WHERE reference = ?',
                [$purchase->reference],
            );
            if ($id === false) {
                throw new \LogicException('A compra existente não pôde ser recuperada.');
            }

            return new PurchaseResult((int) $id, $purchase->reference, false);
        }
    }

    public function cancelByReference(string $reference): bool
    {
        $affected = $this->connection->executeStatement(
            "UPDATE purchases SET status = 'cancelled' WHERE reference = ? AND status = 'confirmed'",
            [$reference],
        );

        return $affected > 0;
    }

    private function insert(PurchaseInput $purchase): PurchaseResult
    {
        $cpf = $this->cpfLookup->hash($purchase->customerCpf);
        $this->connection->executeStatement(
            'INSERT INTO customers (cpf_lookup) VALUES (?) ON CONFLICT (cpf_lookup) DO NOTHING',
            [$cpf],
        );
        $customerId = $this->connection->fetchOne('SELECT id FROM customers WHERE cpf_lookup = ?', [$cpf]);

        $itemCount = array_sum(array_map(static fn (PurchaseItem $item): int => $item->quantity, $purchase->items));

        $purchaseId = $this->connection->fetchOne(
            <<<'SQL'
                INSERT INTO purchases (
                    reference, purchased_at, customer_id, customer_name, customer_email,
                    total_cents, discount_cents, notes, status, item_count
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', ?)
                ON CONFLICT (reference) DO NOTHING
                RETURNING id
                SQL,
            [
                $purchase->reference,
                $purchase->purchasedAt->format('Y-m-d\TH:i:s.uP'),
                $customerId,
                $purchase->customerName,
                $purchase->customerEmail,
                $purchase->totalCents,
                $purchase->discountCents,
                $purchase->notes,
                $itemCount,
            ],
        );

        if ($purchaseId === false) {
            // Roll back a customer inserted by this attempt before returning the existing purchase.
            throw new DuplicatePurchase();
        }

        $products = [];
        foreach ($purchase->items as $item) {
            $key = self::productKey($item->name);
            $products[$key] ??= $item->name;
        }

        // A stable product insertion order prevents competing purchases from locking products in reverse order.
        ksort($products, SORT_STRING);
        $productIds = [];
        foreach ($products as $key => $name) {
            $this->connection->executeStatement(
                'INSERT INTO products (name, normalized_name) VALUES (?, ?) ON CONFLICT (normalized_name) DO NOTHING',
                [$name, (string) $key],
            );
            $productIds[$key] = $this->connection->fetchOne('SELECT id FROM products WHERE normalized_name = ?', [(string) $key]);
        }

        foreach ($purchase->items as $item) {
            $this->connection->insert('purchase_items', [
                'purchase_id' => $purchaseId,
                'product_id' => $productIds[self::productKey($item->name)],
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price_cents' => $item->unitPriceCents,
                'subtotal_cents' => $item->subtotalCents,
            ]);
        }

        return new PurchaseResult((int) $purchaseId, $purchase->reference, true);
    }

    private static function productKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
