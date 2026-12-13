<?php

declare(strict_types=1);

namespace App\Purchases\Infrastructure;

use App\Purchases\Application\BreakdownGroup;
use App\Purchases\Application\BreakdownPage;
use App\Purchases\Application\BreakdownRow;
use App\Purchases\Application\Pagination;
use App\Purchases\Application\PurchaseDetail;
use App\Purchases\Application\PurchaseDetailItem;
use App\Purchases\Application\PurchaseFilters;
use App\Purchases\Application\PurchaseOperationRow;
use App\Purchases\Application\PurchaseOperationsPage;
use App\Purchases\Application\PurchaseOperationsStatus;
use App\Purchases\Application\PurchasePage;
use App\Purchases\Application\PurchaseQueries;
use App\Purchases\Application\PurchaseRow;
use App\Purchases\Application\PurchaseSummary;
use App\Purchases\Application\TrendPeriod;
use App\Purchases\Application\TrendPoint;
use App\Purchases\Application\TrendResult;
use App\Purchases\Application\WooCommerceReference;
use App\Purchases\Application\WooOrderDetails;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final readonly class DbalPurchaseQueries implements PurchaseQueries, WooOrderDetails
{
    private const TREND_BUCKETS = 6;
    private const OPEN_TICKET = "EXISTS (SELECT 1 FROM order_tickets WHERE purchase_id = p.id AND status = 'open')";

    public function __construct(
        private Connection $connection,
        private CpfLookup $cpfLookup,
        private string $timezone = PurchaseFilters::DEFAULT_TIMEZONE,
    ) {
    }

    public function findById(int $id): ?PurchaseDetail
    {
        return $this->findDetail($id, "status = 'confirmed'");
    }

    public function findWooOrderById(int $id): ?PurchaseDetail
    {
        return $this->findDetail($id, "reference ~ '".WooCommerceReference::PATTERN."'");
    }

    private function findDetail(int $id, string $condition): ?PurchaseDetail
    {
        $row = $this->connection->createQueryBuilder()
            ->select('id', 'reference', 'purchased_at', 'customer_name', 'total_cents', 'discount_cents', 'item_count', 'notes')
            ->from('purchases')
            ->where('id = :id')
            ->andWhere($condition)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->fetchAssociative();

        if ($row === false) {
            return null;
        }

        $itemRows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT name, quantity, unit_price_cents, subtotal_cents
            FROM purchase_items
            WHERE purchase_id = :purchase_id
            ORDER BY id ASC
            SQL, ['purchase_id' => $id], ['purchase_id' => ParameterType::INTEGER]);

        $items = array_map(static fn (array $item): PurchaseDetailItem => new PurchaseDetailItem(
            name: (string) $item['name'],
            quantity: (int) $item['quantity'],
            unitPriceCents: (int) $item['unit_price_cents'],
            subtotalCents: (int) $item['subtotal_cents'],
        ), $itemRows);

        return new PurchaseDetail(
            id: (int) $row['id'],
            reference: (string) $row['reference'],
            purchasedAt: (new \DateTimeImmutable((string) $row['purchased_at']))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.u\Z'),
            totalCents: (int) $row['total_cents'],
            discountCents: (int) $row['discount_cents'],
            customerName: (string) $row['customer_name'],
            itemCount: (int) $row['item_count'],
            notes: $row['notes'] !== null ? (string) $row['notes'] : null,
            items: $items,
        );
    }

    public function search(PurchaseFilters $filters): PurchasePage
    {
        $rows = $this->purchasePageRows($filters);
        [$total, $snapshotMaxId] = self::purchasePageMetadata($rows);
        $items = [];
        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $items[] = self::purchaseRow($row);
            }
        }

        return new PurchasePage($items, self::pagination($total, $filters), $snapshotMaxId);
    }

    public function operations(PurchaseFilters $filters, PurchaseOperationsStatus $status): PurchaseOperationsPage
    {
        $rows = $this->purchasePageRows($filters, $status);
        [$total, $snapshotMaxId] = self::purchasePageMetadata($rows);
        $items = [];
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                continue;
            }

            $ticketState = match ($row['ticket_status']) {
                'open' => $row['status'] === 'confirmed'
                    ? ($row['ticket_type'] === 'refund' ? 'pending_refund' : 'pending_cancel')
                    : null,
                'approved' => $row['ticket_type'] === 'refund' ? 'refunded' : 'cancelled',
                default => null,
            };
            $items[] = new PurchaseOperationRow(
                self::purchaseRow($row),
                $row['status'] === 'cancelled' ? 'cancelled' : 'confirmed',
                $row['origin'] === 'woocommerce' ? 'woocommerce' : 'api',
                $ticketState,
            );
        }

        return new PurchaseOperationsPage($items, self::pagination($total, $filters), $snapshotMaxId);
    }

    /** @return list<array<string, mixed>> */
    private function purchasePageRows(PurchaseFilters $filters, ?PurchaseOperationsStatus $status = null): array
    {
        $conditions = match ($status) {
            null => ["p.status = 'confirmed'"],
            PurchaseOperationsStatus::Confirmed => ["p.status = 'confirmed'", 'NOT '.self::OPEN_TICKET],
            PurchaseOperationsStatus::Review => ["p.status = 'confirmed'", self::OPEN_TICKET],
            PurchaseOperationsStatus::Closed => ["p.status = 'cancelled'"],
            PurchaseOperationsStatus::All => [],
        };
        [$from, $parameters] = $this->filteredPurchases($filters, $conditions);
        $operationFields = '';
        $operationJoin = '';
        if ($status !== null) {
            $operationFields = <<<'SQL'
                , CASE WHEN p.reference ~ :wooReference THEN 'woocommerce' ELSE 'api' END AS origin,
                    t.status AS ticket_status, t.type AS ticket_type
                SQL;
            $parameters['wooReference'] = WooCommerceReference::PATTERN;
            $operationJoin = <<<'SQL'
                LEFT JOIN LATERAL (
                    SELECT status, type
                    FROM order_tickets
                    WHERE purchase_id = p.id AND status IN ('open', 'approved')
                    ORDER BY id DESC
                    LIMIT 1
                ) t ON true
                SQL;
        }

        $sql = <<<SQL
            WITH filtered AS (
                SELECT p.id, p.reference, p.purchased_at, p.customer_name, p.total_cents, p.discount_cents, p.item_count, p.status
                $from
            ),
            meta AS (
                SELECT COUNT(*) AS total_count, MAX(id) AS snapshot_max_id FROM filtered
            ),
            paged AS (
                SELECT *
                FROM filtered
                ORDER BY purchased_at DESC, id DESC
                LIMIT :limit OFFSET :offset
            )
            SELECT m.total_count, m.snapshot_max_id, p.*$operationFields
            FROM meta m
            LEFT JOIN paged p ON true
            $operationJoin
            ORDER BY p.purchased_at DESC NULLS LAST, p.id DESC NULLS LAST
            SQL;

        return $this->connection->fetchAllAssociative(
            $sql,
            $parameters + ['limit' => $filters->pageSize, 'offset' => ($filters->page - 1) * $filters->pageSize],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{int, ?int}
     */
    private static function purchasePageMetadata(array $rows): array
    {
        return [
            isset($rows[0]) ? (int) $rows[0]['total_count'] : 0,
            isset($rows[0]) ? self::nullableInteger($rows[0]['snapshot_max_id']) : null,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function purchaseRow(array $row): PurchaseRow
    {
        return new PurchaseRow(
            id: (int) $row['id'],
            reference: (string) $row['reference'],
            purchasedAt: (new \DateTimeImmutable((string) $row['purchased_at']))
                ->setTimezone(new \DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s.u\Z'),
            totalCents: (int) $row['total_cents'],
            discountCents: (int) $row['discount_cents'],
            customerName: (string) $row['customer_name'],
            itemCount: (int) $row['item_count'],
        );
    }

    public function summary(PurchaseFilters $filters): PurchaseSummary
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
        if ($row === false) {
            return new PurchaseSummary(0, 0, null, 0, null, 0, null);
        }

        return new PurchaseSummary(
            purchaseCount: (int) $row['purchase_count'],
            totalCents: (int) $row['total_cents'],
            averageCents: self::nullableInteger($row['average_cents']),
            discountTotalCents: (int) $row['discount_total_cents'],
            discountAverageCents: self::nullableInteger($row['discount_average_cents']),
            productTotalCents: (int) $row['product_total_cents'],
            productAverageCents: self::nullableInteger($row['product_average_cents']),
        );
    }

    public function breakdown(PurchaseFilters $filters, BreakdownGroup $groupBy): BreakdownPage
    {
        [$from, $parameters] = $this->filteredPurchases($filters);
        $groups = $groupBy === BreakdownGroup::Customer ? self::customerGroups() : self::productGroups();
        $sql = <<<SQL
            WITH filtered AS (
                SELECT p.id, p.customer_id, p.customer_name, p.purchased_at, p.total_cents $from
            ),
            grouped AS (
                $groups
            ),
            meta AS (
                SELECT COUNT(*) AS total_count, (SELECT MAX(id) FROM filtered) AS snapshot_max_id FROM grouped
            ),
            paged AS (
                SELECT id, name, purchase_count, total_cents, average_cents
                FROM grouped
                ORDER BY total_cents DESC, id ASC
                LIMIT :limit OFFSET :offset
            )
            SELECT m.total_count, m.snapshot_max_id,
                g.id, g.name, g.purchase_count, g.total_cents, g.average_cents
            FROM meta m
            LEFT JOIN paged g ON true
            ORDER BY g.total_cents DESC NULLS LAST, g.id ASC NULLS LAST
            SQL;

        $rows = $this->connection->fetchAllAssociative(
            $sql,
            $parameters + ['limit' => $filters->pageSize, 'offset' => ($filters->page - 1) * $filters->pageSize],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        $total = isset($rows[0]) ? (int) $rows[0]['total_count'] : 0;
        $snapshotMaxId = isset($rows[0]) ? self::nullableInteger($rows[0]['snapshot_max_id']) : null;
        $items = [];
        foreach ($rows as $row) {
            if ($row['id'] === null) {
                continue;
            }
            $items[] = new BreakdownRow(
                id: (int) $row['id'],
                name: (string) $row['name'],
                purchaseCount: (int) $row['purchase_count'],
                totalCents: (int) $row['total_cents'],
                averageCents: self::nullableInteger($row['average_cents']),
            );
        }

        return new BreakdownPage($items, self::pagination($total, $filters), $snapshotMaxId);
    }

    public function trend(PurchaseFilters $filters, TrendPeriod $period, ?\DateTimeImmutable $now = null): TrendResult
    {
        $tz = new \DateTimeZone($this->timezone);
        $today = ($now ?? new \DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(0, 0);
        $buckets = $this->computeTrendBuckets($filters, $period, $today);
        if ($buckets === []) {
            return new TrendResult([]);
        }

        [$from, $parameters] = $this->filteredPurchases($filters);

        $valueTuples = [];
        foreach ($buckets as $index => [$bucketStart, $bucketEndExclusive]) {
            $valueTuples[] = sprintf('(%d, CAST(:b%ds AS timestamptz), CAST(:b%de AS timestamptz))', $index, $index, $index);
            $parameters["b{$index}s"] = $bucketStart->format(DATE_ATOM);
            $parameters["b{$index}e"] = $bucketEndExclusive->format(DATE_ATOM);
        }
        $valuesSql = implode(', ', $valueTuples);

        $sql = <<<SQL
            WITH buckets(ord, bucket_start, bucket_end) AS (
                VALUES $valuesSql
            ),
            filtered AS (
                SELECT p.id, p.purchased_at, p.discount_cents $from
            ),
            purchase_gross AS (
                SELECT i.purchase_id, COALESCE(SUM(i.subtotal_cents), 0) AS gross_cents
                FROM purchase_items i
                INNER JOIN filtered f ON f.id = i.purchase_id
                GROUP BY i.purchase_id
            )
            SELECT b.ord,
                COALESCE(SUM(pg.gross_cents), 0) AS gross_cents,
                COALESCE(SUM(f.discount_cents), 0) AS discount_cents
            FROM buckets b
            LEFT JOIN filtered f ON f.purchased_at >= b.bucket_start AND f.purchased_at < b.bucket_end
            LEFT JOIN purchase_gross pg ON pg.purchase_id = f.id
            GROUP BY b.ord
            ORDER BY b.ord ASC
            SQL;

        $rows = $this->connection->fetchAllAssociative($sql, $parameters);
        $byOrdinal = [];
        foreach ($rows as $row) {
            $byOrdinal[(int) $row['ord']] = [
                'gross' => (int) $row['gross_cents'],
                'discount' => (int) $row['discount_cents'],
            ];
        }

        $points = [];
        foreach ($buckets as $index => [$bucketStart, $bucketEndExclusive]) {
            $totals = $byOrdinal[$index] ?? ['gross' => 0, 'discount' => 0];
            $points[] = new TrendPoint(
                dateFrom: $bucketStart->format('Y-m-d'),
                dateTo: $bucketEndExclusive->modify('-1 day')->format('Y-m-d'),
                grossCents: $totals['gross'],
                discountCents: $totals['discount'],
            );
        }

        return new TrendResult($points);
    }

    /** @return list<array{\DateTimeImmutable, \DateTimeImmutable}> */
    private function computeTrendBuckets(PurchaseFilters $filters, TrendPeriod $period, \DateTimeImmutable $today): array
    {
        $endInclusive = $filters->dateToExclusive?->modify('-1 day') ?? $today;

        if ($period === TrendPeriod::Custom) {
            $suppliedStart = $filters->dateFrom;
            if ($filters->dateToExclusive === null && $suppliedStart !== null && $suppliedStart > $today) {
                $endInclusive = $suppliedStart;
            }
            $start = $suppliedStart ?? $endInclusive->modify('-29 days');
        } elseif ($period === TrendPeriod::Months12) {
            $start = $endInclusive->modify('first day of this month')->modify('-11 months');
        } elseif ($period === TrendPeriod::Days90) {
            $start = $endInclusive->modify('-89 days');
        } else {
            $start = $endInclusive->modify('-29 days');
        }

        if ($start > $endInclusive) {
            return [];
        }

        if ($period === TrendPeriod::Months12) {
            $buckets = [];
            for ($index = 0; $index < self::TREND_BUCKETS; ++$index) {
                $bucketStart = $start->modify(sprintf('+%d months', $index * 2));
                $bucketEndExclusive = $index === self::TREND_BUCKETS - 1
                    ? $endInclusive->modify('+1 day')
                    : $start->modify(sprintf('+%d months', ($index + 1) * 2));
                $buckets[] = [$bucketStart, $bucketEndExclusive];
            }

            return $buckets;
        }

        $days = (int) $start->diff($endInclusive)->days + 1;
        $count = min(self::TREND_BUCKETS, $days);
        $buckets = [];
        for ($index = 0; $index < $count; ++$index) {
            $bucketStart = $start->modify(sprintf('+%d days', intdiv($index * $days, $count)));
            $bucketEndExclusive = $start->modify(sprintf('+%d days', intdiv(($index + 1) * $days, $count)));
            $buckets[] = [$bucketStart, $bucketEndExclusive];
        }

        return $buckets;
    }

    /**
     * @param list<string> $conditions
     * @return array{string, array<string, int|string>}
     */
    private function filteredPurchases(PurchaseFilters $filters, array $conditions = ["p.status = 'confirmed'"]): array
    {
        $parameters = [];

        $terms = [
            'reference' => [$filters->reference, 'p.reference = :reference'],
            'customerId' => [$filters->customerId, 'p.customer_id = :customerId'],
            'email' => [$filters->customerEmail, 'p.customer_email = :email'],
            'from' => [$filters->dateFrom?->format(DATE_ATOM), 'p.purchased_at >= :from'],
            'to' => [$filters->dateToExclusive?->format(DATE_ATOM), 'p.purchased_at < :to'],
            'min' => [$filters->minTotalCents, 'p.total_cents >= :min'],
            'max' => [$filters->maxTotalCents, 'p.total_cents <= :max'],
            'maxId' => [$filters->maxId, 'p.id <= :maxId'],
        ];

        foreach ($terms as $name => [$value, $condition]) {
            if ($value !== null) {
                $conditions[] = $condition;
                $parameters[$name] = $value;
            }
        }

        if ($filters->customerCpf !== null) {
            $hashes = $this->cpfLookup->hashes($filters->customerCpf);
            if (count($hashes) === 1) {
                $conditions[] = 'c.cpf_lookup = :cpf0';
                $parameters['cpf0'] = $hashes[0];
            } else {
                $placeholders = [];
                foreach ($hashes as $index => $hash) {
                    $placeholders[] = ":cpf{$index}";
                    $parameters["cpf{$index}"] = $hash;
                }
                $conditions[] = 'c.cpf_lookup IN ('.implode(', ', $placeholders).')';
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

    private static function pagination(int $total, PurchaseFilters $filters): Pagination
    {
        return new Pagination(
            page: $filters->page,
            pageSize: $filters->pageSize,
            totalItems: $total,
            totalPages: (int) ceil($total / $filters->pageSize),
        );
    }

    private static function nullableInteger(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
