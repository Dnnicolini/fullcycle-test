"use client";

import { useRef, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { PurchaseDetailModal } from "@/features/purchases/purchase-detail-modal";
import { PurchaseFilters } from "@/features/purchases/purchase-filters";
import { PurchasesTable } from "@/features/purchases/purchases-table";
import {
  searchPurchaseOperations, type OperationPurchase, type OperationsSearchRequest, type PurchaseFiltersInput,
} from "@/lib/api/client";
import { useRemoteQuery } from "@/lib/query/use-remote-query";
import { OrderDetailModal } from "./order-detail-modal";
import { useOrderManagement } from "./use-order-management";

type StatusFilter = NonNullable<OperationsSearchRequest["status"]>;

const statusOptions: readonly { value: StatusFilter; label: string }[] = [
  { value: "all", label: "Todos" },
  { value: "confirmed", label: "Registrados" },
  { value: "review", label: "Em análise" },
  { value: "closed", label: "Encerrados" },
];

function ManagedOrder({ purchase, onClose }: { purchase: OperationPurchase; onClose: () => void }) {
  const management = useOrderManagement(purchase.id);

  return <OrderDetailModal purchase={purchase} onClose={onClose} {...management} />;
}

function OrderList({ initialFilters, customerLabel }: { initialFilters: PurchaseFiltersInput; customerLabel?: string }) {
  const { revisions, refresh, onUnauthorized } = useDashboardControls();
  const [filters, setFilters] = useState(initialFilters);
  const [status, setStatus] = useState<StatusFilter>("all");
  const [page, setPage] = useState(1);
  const [selection, setSelection] = useState<OperationPurchase | null>(null);
  const titleRef = useRef<HTMLHeadingElement>(null);
  const query = useRemoteQuery("orders:ops", searchPurchaseOperations, { ...filters, status, page, pageSize: 10 },
    revisions.purchases, onUnauthorized, { cache: false });
  const purchase = selection?.origin === "api" ? selection : null;

  function closeDetail() {
    setSelection(null);
    if (document.activeElement === document.body) titleRef.current?.focus();
  }

  return (
    <section className="transactions" aria-labelledby="transactions-title">
      <header className="workspace-header dashboard-overview-header">
        <div>
          <h1 ref={titleRef} id="transactions-title" tabIndex={-1}>Pedidos</h1>
          <p>Consulte compras e acompanhe cancelamentos e reembolsos.</p>
        </div>
      </header>
      <PurchaseFilters initialFilters={filters} customerLabel={customerLabel}
        serverErrors={query.status === "error" ? query.fieldErrors : undefined}
        onApply={(next) => { setFilters(next); setPage(1); }} />
      <div className="orders-status-filter" role="group" aria-label="Situação do pedido">
        {statusOptions.map(({ value, label }) => (
          <button type="button" key={value} aria-pressed={status === value} onClick={() => { setStatus(value); setPage(1); }}>
            {label}
          </button>
        ))}
      </div>
      <PurchasesTable data={query} onPageChange={setPage} onRetry={() => refresh("purchases")} onSelect={setSelection} />
      {selection?.origin === "woocommerce" && <ManagedOrder key={selection.id} purchase={selection} onClose={closeDetail} />}
      {purchase && <PurchaseDetailModal key={purchase.id} purchaseId={purchase.id} onClose={closeDetail} />}
    </section>
  );
}

export function OrdersWorkspace() {
  const { quickFilters } = useDashboardControls();

  return <OrderList key={quickFilters?.key ?? 0} initialFilters={quickFilters?.filters ?? {}} customerLabel={quickFilters?.customerLabel} />;
}
