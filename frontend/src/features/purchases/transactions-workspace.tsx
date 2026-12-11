"use client";

import { useMemo, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-shell";
import { searchPurchases, type PurchaseFiltersInput } from "@/lib/api/client";
import { PurchaseDetailModal } from "./purchase-detail-modal";
import { PurchaseFilters } from "./purchase-filters";
import { PurchasesTable } from "./purchases-table";
import { useRemoteQuery } from "./use-remote-query";

function TransactionList({ initialFilters }: { initialFilters: PurchaseFiltersInput }) {
  const { revisions, refresh, onUnauthorized } = useDashboardControls();
  const [filters, setFilters] = useState<PurchaseFiltersInput>(() => initialFilters);
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const query = useMemo(() => ({ ...filters, page, pageSize: 10 }), [filters, page]);
  const purchases = useRemoteQuery("purchases:search", searchPurchases, query, revisions.purchases, onUnauthorized);
  const serverFieldErrors = purchases.status === "error" ? purchases.fieldErrors : undefined;

  function applyFilters(next: PurchaseFiltersInput) {
    setFilters(next);
    setPage(1);
  }

  return (
    <section className="transactions" aria-labelledby="transactions-title">
      <header className="workspace-header">
        <h1 id="transactions-title">Transações</h1>
      </header>
      <PurchaseFilters initialFilters={filters} serverErrors={serverFieldErrors} onApply={applyFilters} />
      <PurchasesTable
        data={purchases}
        onPageChange={setPage}
        onRetry={() => refresh("purchases")}
        onSelect={setSelectedId}
      />
      <PurchaseDetailModal purchaseId={selectedId} onClose={() => setSelectedId(null)} />
    </section>
  );
}

export function TransactionsWorkspace() {
  const { quickFilters } = useDashboardControls();

  return (
    <TransactionList
      key={quickFilters?.key ?? 0}
      initialFilters={quickFilters?.filters ?? {}}
    />
  );
}
