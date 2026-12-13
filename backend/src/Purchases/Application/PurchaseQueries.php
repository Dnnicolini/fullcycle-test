<?php

declare(strict_types=1);

namespace App\Purchases\Application;

interface PurchaseQueries
{
    public function findById(int $id): ?PurchaseDetail;

    public function search(PurchaseFilters $filters): PurchasePage;

    public function operations(PurchaseFilters $filters, PurchaseOperationsStatus $status): PurchaseOperationsPage;

    public function summary(PurchaseFilters $filters): PurchaseSummary;

    public function breakdown(PurchaseFilters $filters, BreakdownGroup $groupBy): BreakdownPage;

    public function trend(PurchaseFilters $filters, TrendPeriod $period, ?\DateTimeImmutable $now = null): TrendResult;
}
