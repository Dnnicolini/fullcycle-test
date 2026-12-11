import type { SearchResult } from "@/lib/api/client";
import { formatCents, formatCount, formatDate } from "./format";
import { Pagination } from "./pagination";
import { PanelFeedback } from "./panel-feedback";
import { ResponsivePurchaseTable } from "./responsive-purchase-table";
import type { QueryState } from "./use-remote-query";

export function PurchasesTable({
  data,
  onPageChange,
  onRetry,
  onSelect,
}: {
  data: QueryState<SearchResult>;
  onPageChange: (page: number) => void;
  onRetry: () => void;
  onSelect?: (purchaseId: number) => void;
}) {
  return (
    <div className="data-panel purchases-panel">
      {data.status === "loading" && <PanelFeedback message="Carregando transações…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (
        <>
          {data.data.items.length > 0 ? (
            <ResponsivePurchaseTable
              caption="Transações de compra"
              header={{
                label: "Referência",
                value: (item) => onSelect ? (
                  <button
                    type="button"
                    className="reference-label reference-button"
                    onClick={() => onSelect(item.id)}
                  >
                    {item.reference}
                  </button>
                ) : (
                  <span className="reference-label">{item.reference}</span>
                ),
              }}
              columns={[
                { label: "Cliente", subtitle: true, value: (item) => item.customerName },
                { label: "Data", value: (item) => <time dateTime={item.purchasedAt}>{formatDate(item.purchasedAt)}</time> },
                { label: "Itens", numeric: true, value: (item) => formatCount(item.itemCount) },
                { label: "Total", numeric: true, value: (item) => formatCents(item.totalCents) },
                { label: "Desconto", numeric: true, value: (item) => formatCents(item.discountCents) },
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
