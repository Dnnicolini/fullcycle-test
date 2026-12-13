"use client";

import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { PeriodSelector } from "@/features/dashboard/period-selector";
import { getPurchaseQueueStatus, getPurchaseSummary, searchPurchases } from "@/lib/api/client";
import { PurchaseDetailModal } from "./purchase-detail-modal";
import { PurchaseMetrics } from "./purchase-overview";
import { getPurchaseTrend, purchasePeriodFilters, type PurchasePeriod } from "./purchase-period";
import { PurchaseQueue } from "./purchase-queue";
import { PurchaseTrend } from "./purchase-trend";
import { RecentPurchases } from "./recent-purchases";
import { useRemoteQuery } from "@/lib/query/use-remote-query";

export function DashboardWorkspace() {
  const { revisions, refresh, onUnauthorized, clearQuickReference } = useDashboardControls();
  const [period, setPeriod] = useState<PurchasePeriod>("30d");
  const [queueRetries, setQueueRetries] = useState(0);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const { dateFrom, dateTo } = purchasePeriodFilters(period);
  const filters = useMemo(() => ({ dateFrom, dateTo }), [dateFrom, dateTo]);
  const trend = useMemo(() => ({ ...filters, period }), [filters, period]);
  const recent = useMemo(() => ({ ...filters, page: 1, pageSize: 4 }), [filters]);
  const queueInput = queueRetries + revisions.queue > 0 ? { fresh: true } : null;

  const summaryResult = useRemoteQuery("purchases:summary", getPurchaseSummary, filters, revisions.purchases, onUnauthorized);
  const trendResult = useRemoteQuery("purchases:trend", getPurchaseTrend, trend, revisions.purchases, onUnauthorized);
  const recentResult = useRemoteQuery("purchases:recent", searchPurchases, recent, revisions.purchases, onUnauthorized, { cache: false });
  const queueResult = useRemoteQuery("queue:status", getPurchaseQueueStatus, queueInput, revisions.queue + queueRetries, onUnauthorized);

  return (
    <>
      <header className="workspace-header dashboard-overview-header">
        <div>
          <h1>Visão geral</h1>
          <p>Compras confirmadas e descontos do período.</p>
        </div>
        <PeriodSelector period={period} onChange={setPeriod} />
      </header>
      <PurchaseMetrics data={summaryResult} onRetry={() => refresh("purchases")} />
      <div className="analysis-grid">
        <PurchaseTrend data={trendResult} onRetry={() => refresh("purchases")} />
        <div className="analysis-secondary">
          <RecentPurchases
            data={recentResult}
            onRetry={() => refresh("purchases")}
            onViewAll={clearQuickReference}
            onSelect={setSelectedId}
          />
          <PurchaseQueue data={queueResult} onRetry={() => setQueueRetries((count) => count + 1)} />
        </div>
      </div>
      {selectedId !== null && <PurchaseDetailModal key={selectedId} purchaseId={selectedId} onClose={() => setSelectedId(null)} />}
    </>
  );
}
