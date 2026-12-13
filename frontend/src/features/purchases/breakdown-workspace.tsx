"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { PeriodSelector } from "@/features/dashboard/period-selector";
import { getPurchaseBreakdown, type BreakdownGroup } from "@/lib/api/client";
import { BreakdownPanel } from "./purchase-overview";
import { purchasePeriodFilters, type PurchasePeriod } from "./purchase-period";
import { useRemoteQuery } from "@/lib/query/use-remote-query";

const groups = {
  customer: { heading: "Clientes", title: "Compras por cliente", entity: "Cliente", id: "clients-title" },
  product: { heading: "Produtos", title: "Vendas por produto", entity: "Produto", id: "products-title" },
} as const;

export function BreakdownWorkspace({ groupBy }: { groupBy: BreakdownGroup }) {
  const router = useRouter();
  const { revisions, refresh, onUnauthorized, setQuickFilters } = useDashboardControls();
  const [period, setPeriod] = useState<PurchasePeriod>("30d");
  const [page, setPage] = useState(1);
  const filters = useMemo(() => purchasePeriodFilters(period), [period]);
  const query = useMemo(() => ({ ...filters, groupBy, page, pageSize: 10 }), [filters, groupBy, page]);
  const data = useRemoteQuery(`purchases:breakdown:${groupBy}`, getPurchaseBreakdown, query, revisions.purchases, onUnauthorized,
    { cache: groupBy === "product" });
  const { heading, title, entity, id } = groups[groupBy];

  function selectPeriod(next: PurchasePeriod) {
    if (next === period) return;
    setPeriod(next);
    setPage(1);
  }

  function inspectCustomer(customerId: number, customerName: string) {
    setQuickFilters({ customerId, ...filters }, customerName);
    router.push("/pedidos");
  }

  return (
    <>
      <header className="workspace-header">
        <div>
          <h1>{heading}</h1>
          <p>{groupBy === "customer" ? "Totais e médias das compras confirmadas." : "Valores dos itens antes dos descontos."}</p>
        </div>
        <PeriodSelector period={period} onChange={selectPeriod} />
      </header>
      <BreakdownPanel
        id={id}
        title={title}
        entity={entity}
        data={data}
        onPageChange={setPage}
        onRetry={() => refresh("purchases")}
        onSelectEntity={groupBy === "customer" ? inspectCustomer : undefined}
      />
    </>
  );
}
