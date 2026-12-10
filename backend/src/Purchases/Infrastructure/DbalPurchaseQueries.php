<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

use App\Purchases\Application\PurchaseFilters;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class DbalPurchaseQueries
{
    public function __construct(private Connection $connection, private CpfLookup $cpfLookup)
    {
    }

    public function search(PurchaseFilters $filters): array
    {
        [$from, $parameters] = $this->filteredPurchases($filters);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) '.$from, $parameters);
        $sql = <<<'SQL'
            SELECT p.id, p.reference, p.purchased_at, p.customer_name, p.total_cents, p.discount_cents,
                (SELECT SUM(i.quantity) FROM purchase_items i WHERE i.purchase_id = p.id) AS item_count
            SQL;
        $rows = $this->page($sql.' '.$from.' ORDER BY p.purchased_at DESC, p.id DESC', $parameters, $filters);

        return [
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'reference' => $row['reference'],
                'purchasedAt' => new \DateTimeImmutable($row['purchased_at'])
                    ->setTimezone(new \DateTimeZone('UTC'))
                    ->format('Y-m-d\TH:i:s.u\Z'),
                'totalCents' => (int) $row['total_cents'],
                'discountCents' => (int) $row['discount_cents'],
                'customerName' => $row['customer_name'],
                'itemCount' => (int) $row['item_count'],
            ], $rows),
            'pagination' => self::pagination($total, $filters),
        ];
    }

    public function summary(PurchaseFilters $filters): array
    {
        [$from, $parameters] = $this->filteredPurchases($filters);
        $sql = <<<SQL
            WITH filtered AS (
                SELECT p.id, p.total_cents, p.discount_cents $from
            ), item_total AS (
                SELECT COALESCE(SUM(i.subtotal_cents), 0) AS amount
                FROM purchase_items i
                INNER JOIN filtered f ON f.id = i.purchase_id
            )
            SELECT COUNT(*) AS purchase_count,
                COALESCE(SUM(total_cents), 0) AS total_cents,
                ROUND(AVG(total_cents)) AS average_cents,
                COALESCE(SUM(discount_cents), 0) AS discount_total_cents,
                ROUND(AVG(discount_cents)) AS discount_average_cents,
                (SELECT amount FROM item_total) AS product_total_cents,
                ROUND((SELECT amount FROM item_total) / NULLIF(COUNT(*), 0)) AS product_average_cents
            FROM filtered
            SQL;

        $row = $this->connection->fetchAssociative($sql, $parameters);

        return [
            'purchaseCount' => (int) $row['purchase_count'],
            'totalCents' => (int) $row['total_cents'],
            'averageCents' => self::nullableInteger($row['average_cents']),
            'discountTotalCents' => (int) $row['discount_total_cents'],
            'discountAverageCents' => self::nullableInteger($row['discount_average_cents']),
            'productTotalCents' => (int) $row['product_total_cents'],
            'productAverageCents' => self::nullableInteger($row['product_average_cents']),
        ];
    }

    public function breakdown(PurchaseFilters $filters, string $groupBy): array
    {
        [$from, $parameters] = $this->filteredPurchases($filters);
        $from = 'WITH filtered AS (SELECT p.* '.$from.') ';
        $groups = $groupBy === 'customer' ? self::customerGroups() : self::productGroups();
        $total = (int) $this->connection->fetchOne($from.'SELECT COUNT(*) FROM ('.$groups.') grouped', $parameters);
        $rows = $this->page($from.$groups.' ORDER BY total_cents DESC, id ASC', $parameters, $filters);

        return [
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'purchaseCount' => (int) $row['purchase_count'],
                'totalCents' => (int) $row['total_cents'],
                'averageCents' => (int) $row['average_cents'],
            ], $rows),
            'pagination' => self::pagination($total, $filters),
        ];
    }

    /** @return array{string, array<string, int|string>} */
    private function filteredPurchases(PurchaseFilters $filters): array
    {
        $conditions = [];
        $parameters = [];

        $terms = [
            'reference' => [$filters->reference, 'p.reference = :reference'],
            'email' => [$filters->customerEmail, 'p.customer_email = :email'],
            'cpf' => [$filters->customerCpf === null ? null : $this->cpfLookup->hash($filters->customerCpf), 'c.cpf_lookup = :cpf'],
            'from' => [$filters->dateFrom?->format(DATE_ATOM), 'p.purchased_at >= :from'],
            'to' => [$filters->dateToExclusive?->format(DATE_ATOM), 'p.purchased_at < :to'],
            'min' => [$filters->minTotalCents, 'p.total_cents >= :min'],
            'max' => [$filters->maxTotalCents, 'p.total_cents <= :max'],
        ];

        foreach ($terms as $name => [$value, $condition]) {
            if ($value !== null) {
                $conditions[] = $condition;
                $parameters[$name] = $value;
            }
        }

        if ($filters->customerName !== null) {
            $conditions[] = "p.customer_name ILIKE :customerName ESCAPE '!'";
            $parameters['customerName'] = '%'.strtr($filters->customerName, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        }

        $from = 'FROM purchases p';
        if ($filters->customerCpf !== null) {
            $from .= ' INNER JOIN customers c ON c.id = p.customer_id';
        }
        if ($conditions !== []) {
            $from .= ' WHERE '.implode(' AND ', $conditions);
        }

        return [$from, $parameters];
    }

    private function page(string $sql, array $parameters, PurchaseFilters $filters): array
    {
        return $this->connection->fetchAllAssociative(
            $sql.' LIMIT :limit OFFSET :offset',
            $parameters + ['limit' => $filters->pageSize, 'offset' => ($filters->page - 1) * $filters->pageSize],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );
    }

    private static function customerGroups(): string
    {
        return <<<'SQL'
            SELECT f.customer_id AS id, latest.customer_name AS name, COUNT(*) AS purchase_count,
                SUM(f.total_cents) AS total_cents, ROUND(AVG(f.total_cents)) AS average_cents
            FROM filtered f
            INNER JOIN (
                SELECT DISTINCT ON (customer_id) customer_id, customer_name
                FROM filtered
                ORDER BY customer_id, purchased_at DESC, id DESC
            ) latest ON latest.customer_id = f.customer_id
            GROUP BY f.customer_id, latest.customer_name
            SQL;
    }

    private static function productGroups(): string
    {
        return <<<'SQL'
            SELECT product.id, product.name, COUNT(DISTINCT i.purchase_id) AS purchase_count,
                SUM(i.subtotal_cents) AS total_cents,
                ROUND(SUM(i.subtotal_cents) / COUNT(DISTINCT i.purchase_id)) AS average_cents
            FROM filtered f
            INNER JOIN purchase_items i ON i.purchase_id = f.id
            INNER JOIN products product ON product.id = i.product_id
            GROUP BY product.id, product.name
            SQL;
    }

    private static function pagination(int $total, PurchaseFilters $filters): array
    {
        return [
            'page' => $filters->page,
            'pageSize' => $filters->pageSize,
            'totalItems' => $total,
            'totalPages' => (int) ceil($total / $filters->pageSize),
        ];
    }

    private static function nullableInteger(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
