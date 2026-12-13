import { OrderStatus } from "@/features/orders/order-status";
import type { OperationPurchase, OperationsSearchResult } from "@/lib/api/client";
import type { QueryState } from "@/lib/query/use-remote-query";
import { formatCents, formatCount, formatDate } from "./format";
import { Pagination } from "./pagination";
import { PanelFeedback } from "./panel-feedback";
import { ResponsivePurchaseTable } from "./responsive-purchase-table";

export function PurchasesTable({
  data,
  onPageChange,
  onRetry,
  onSelect,
}: {
  data: QueryState<OperationsSearchResult>;
  onPageChange: (page: number) => void;
  onRetry: () => void;
  onSelect: (purchase: OperationPurchase) => void;
}) {
  return (
    <div className="data-panel purchases-panel">
      {data.status === "loading" && <PanelFeedback message="Carregando pedidos…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (
        <>
          {data.data.items.length > 0 ? (
            <ResponsivePurchaseTable
              caption="Pedidos e compras"
              header={{
                label: "Referência",
                value: (item) => (
                  <button
                    type="button"
                    className="reference-label reference-button"
                    aria-haspopup="dialog"
                    aria-label={`Ver detalhes de ${item.reference}`}
                    onClick={(event) => { event.currentTarget.focus(); onSelect(item); }}
                  >
                    {item.reference}
                  </button>
                ),
              }}
              columns={[
                { label: "Cliente", subtitle: true, value: (item) => item.customerName },
                { label: "Data", value: (item) => <time dateTime={item.purchasedAt}>{formatDate(item.purchasedAt)}</time> },
                { label: "Itens", numeric: true, value: (item) => formatCount(item.itemCount) },
                { label: "Total", numeric: true, value: (item) => formatCents(item.totalCents) },
                { label: "Desconto", numeric: true, value: (item) => formatCents(item.discountCents) },
                { label: "Situação", value: (item) => (
                  <OrderStatus status={item.status} ticketState={item.ticketState} />
                ) },
              ]}
              items={data.data.items}
            />
          ) : <PanelFeedback message="Nenhuma compra encontrada. Revise os filtros ou tente outro período." />}
          <Pagination
            data={data.data.pagination}
            label="Páginas da lista de compras"
            onPageChange={onPageChange}
          />
        </>
      )}
    </div>
  );
}
