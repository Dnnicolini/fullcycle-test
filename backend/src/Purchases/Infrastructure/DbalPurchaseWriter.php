<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

use App\Purchases\Application\PurchaseClosure;
use App\Purchases\Application\PurchaseInput;
use App\Purchases\Application\PurchaseItem;
use App\Purchases\Application\PurchaseResult;
use App\Purchases\Application\PurchaseWriter;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

final readonly class DbalPurchaseWriter implements PurchaseWriter, PurchaseClosure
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
        return $this->connection->transactional(function () use ($reference): bool {
            $this->lockReference($reference);
            $affected = $this->connection->executeStatement(
                "UPDATE purchases SET status = 'cancelled' WHERE reference = ? AND status = 'confirmed'",
                [$reference],
            );
            if ($affected > 0) {
                return true;
            }

            return $this->connection->executeStatement(
                <<<'SQL'
                    INSERT INTO pending_purchase_cancellations (reference)
                    SELECT :reference
                    WHERE NOT EXISTS (SELECT 1 FROM purchases WHERE reference = :reference)
                    ON CONFLICT DO NOTHING
                    SQL,
                ['reference' => $reference],
            ) > 0;
        });
    }

    public function closeExisting(int $purchaseId): void
    {
        // The ticket workflow holds the purchase row lock and commits this change with the ticket.
        $this->connection->executeStatement(
            "UPDATE purchases SET status = 'cancelled' WHERE id = ? AND status = 'confirmed'",
            [$purchaseId],
        );
    }

    private function insert(PurchaseInput $purchase): PurchaseResult
    {
        $this->lockReference($purchase->reference);
        $cancelled = $this->connection->delete('pending_purchase_cancellations', ['reference' => $purchase->reference]) > 0;
        $customerId = $this->customerId($purchase->customerCpf);

        $itemCount = array_sum(array_map(static fn (PurchaseItem $item): int => $item->quantity, $purchase->items));

        $purchaseId = $this->connection->fetchOne(
            <<<'SQL'
                INSERT INTO purchases (
                    reference, purchased_at, customer_id, customer_name, customer_email,
                    total_cents, discount_cents, notes, status, item_count
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
                $cancelled ? 'cancelled' : 'confirmed',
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

    private function lockReference(string $reference): void
    {
        $this->connection->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$reference]);
    }

    private function customerId(#[\SensitiveParameter] string $normalizedCpf): int
    {
        $hashes = $this->cpfLookup->hashes($normalizedCpf);
        $current = $hashes[0];

        if (count($hashes) > 1) {
            $previous = $this->connection->fetchAssociative(
                'SELECT id, cpf_lookup FROM customers WHERE cpf_lookup IN (?) ORDER BY (cpf_lookup = ?) DESC, id LIMIT 1 FOR UPDATE',
                [$hashes, $current],
                [ArrayParameterType::STRING],
            );
            if ($previous !== false) {
                $id = (int) $previous['id'];
                if ($previous['cpf_lookup'] !== $current) {
                    $this->connection->update('customers', ['cpf_lookup' => $current], ['id' => $id]);
                }

                return $id;
            }
        }

        $this->connection->executeStatement(
            'INSERT INTO customers (cpf_lookup) VALUES (?) ON CONFLICT (cpf_lookup) DO NOTHING',
            [$current],
        );

        return (int) $this->connection->fetchOne('SELECT id FROM customers WHERE cpf_lookup = ?', [$current]);
    }

    private static function productKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
