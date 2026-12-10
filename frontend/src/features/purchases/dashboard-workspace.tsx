"use client";

import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-shell";
import { PeriodSelector } from "@/features/dashboard/period-selector";
import { getPurchaseQueueStatus, getPurchaseSummary, searchPurchases } from "@/lib/api/client";
import { PurchaseMetrics } from "./purchase-overview";
import { getPurchaseTrend, purchasePeriodFilters, type PurchasePeriod } from "./purchase-period";
import { PurchaseQueue } from "./purchase-queue";
import { PurchaseTrend } from "./purchase-trend";
import { RecentPurchases } from "./recent-purchases";
import { useRemoteQuery } from "./use-remote-query";

export function DashboardWorkspace() {
  const { revision, refresh, onUnauthorized, clearQuickReference } = useDashboardControls();
  const [period, setPeriod] = useState<PurchasePeriod>("30d");
  const [queueRetries, setQueueRetries] = useState(0);
  const { dateFrom, dateTo } = purchasePeriodFilters(period);
  const filters = useMemo(() => ({ dateFrom, dateTo }), [dateFrom, dateTo]);
  const trend = useMemo(() => ({ ...filters, period }), [filters, period]);
  const recent = useMemo(() => ({ ...filters, page: 1, pageSize: 4 }), [filters]);
  const summaryResult = useRemoteQuery(getPurchaseSummary, filters, revision, onUnauthorized);
  const trendResult = useRemoteQuery(getPurchaseTrend, trend, revision, onUnauthorized);
  const recentResult = useRemoteQuery(searchPurchases, recent, revision, onUnauthorized);
  const queueResult = useRemoteQuery(getPurchaseQueueStatus, null, revision + queueRetries, onUnauthorized);

  return (
    <>
      <header className="workspace-header dashboard-overview-header">
        <div>
          <h1>Visão geral</h1>
          <p>Resumo das compras e descontos do período.</p>
        </div>
        <PeriodSelector period={period} onChange={setPeriod} />
      </header>
      <PurchaseMetrics data={summaryResult} onRetry={refresh} />
      <div className="analysis-grid">
        <PurchaseTrend data={trendResult} onRetry={refresh} />
        <div className="analysis-secondary">
          <RecentPurchases data={recentResult} onRetry={refresh} onViewAll={clearQuickReference} />
          <PurchaseQueue data={queueResult} onRetry={() => setQueueRetries((count) => count + 1)} />
        </div>
      </div>
    </>
  );
}
