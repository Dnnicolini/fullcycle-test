"use client";

import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-shell";
import { searchPurchases, type PurchaseFiltersInput } from "@/lib/api/client";
import { PurchaseFilters } from "./purchase-filters";
import { PurchasesTable } from "./purchases-table";
import { useRemoteQuery } from "./use-remote-query";

function TransactionList({ reference }: { reference?: string }) {
  const { revision, refresh, onUnauthorized } = useDashboardControls();
  const [filters, setFilters] = useState<PurchaseFiltersInput>(() => reference ? { reference } : {});
  const [page, setPage] = useState(1);
  const query = useMemo(() => ({ ...filters, page, pageSize: 10 }), [filters, page]);
  const purchases = useRemoteQuery(searchPurchases, query, revision, onUnauthorized);

  function applyFilters(next: PurchaseFiltersInput) {
    setFilters(next);
    setPage(1);
  }

  return (
    <section className="transactions" aria-labelledby="transactions-title">
      <header className="workspace-header">
        <h1 id="transactions-title">Transações</h1>
      </header>
      <PurchaseFilters initialFilters={filters} onApply={applyFilters} />
      <PurchasesTable data={purchases} onPageChange={setPage} onRetry={refresh} />
    </section>
  );
}

export function TransactionsWorkspace() {
  const { quickReference } = useDashboardControls();

  return <TransactionList key={quickReference?.key ?? 0} reference={quickReference?.value} />;
}
