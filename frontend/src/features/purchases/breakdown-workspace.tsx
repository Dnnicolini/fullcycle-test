"use client";

import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-shell";
import { PeriodSelector } from "@/features/dashboard/period-selector";
import { getPurchaseBreakdown, type BreakdownGroup } from "@/lib/api/client";
import { BreakdownPanel } from "./purchase-overview";
import { purchasePeriodFilters, type PurchasePeriod } from "./purchase-period";
import { useRemoteQuery } from "./use-remote-query";

const groups = {
  customer: { heading: "Clientes", title: "Compras por cliente", entity: "Cliente", id: "clients-title" },
  product: { heading: "Produtos", title: "Vendas por produto", entity: "Produto", id: "products-title" },
} as const;

export function BreakdownWorkspace({ groupBy }: { groupBy: BreakdownGroup }) {
  const { revision, refresh, onUnauthorized } = useDashboardControls();
  const [period, setPeriod] = useState<PurchasePeriod>("30d");
  const [page, setPage] = useState(1);
  const filters = useMemo(() => purchasePeriodFilters(period), [period]);
  const query = useMemo(() => ({ ...filters, groupBy, page, pageSize: 10 }), [filters, groupBy, page]);
  const data = useRemoteQuery(getPurchaseBreakdown, query, revision, onUnauthorized);
  const { heading, title, entity, id } = groups[groupBy];

  function selectPeriod(next: PurchasePeriod) {
    if (next === period) return;
    setPeriod(next);
    setPage(1);
  }

  return (
    <>
      <header className="workspace-header">
        <h1>{heading}</h1>
        <PeriodSelector period={period} onChange={selectPeriod} />
      </header>
      <BreakdownPanel
        id={id}
        title={title}
        entity={entity}
        data={data}
        onPageChange={setPage}
        onRetry={refresh}
      />
    </>
  );
}
