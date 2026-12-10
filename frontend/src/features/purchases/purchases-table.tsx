import type { SearchResult } from "@/lib/api/client";
import { formatCents, formatCount, formatDate } from "./format";
import { Pagination } from "./pagination";
import { PanelFeedback } from "./panel-feedback";
import type { QueryState } from "./use-remote-query";

export function PurchasesTable({
  data,
  onPageChange,
  onRetry,
}: {
  data: QueryState<SearchResult>;
  onPageChange: (page: number) => void;
  onRetry: () => void;
}) {
  return (
    <div className="data-panel purchases-panel">
      {data.status === "loading" && <PanelFeedback message="Carregando transações…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (
        <>
          {data.data.items.length > 0 ? (
            <div>
              <p className="mobile-scroll-note">Deslize a tabela para ver todas as colunas.</p>
              <div className="table-scroll" role="region" aria-label="Lista de compras" tabIndex={0}>
                <table className="purchases-table">
                  <caption className="sr-only">Transações de compra</caption>
                  <thead>
                    <tr>
                      <th scope="col">Referência</th>
                      <th scope="col">Cliente</th>
                      <th scope="col">Data</th>
                      <th scope="col" className="numeric">Itens</th>
                      <th scope="col" className="numeric">Total</th>
                      <th scope="col" className="numeric">Desconto</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.data.items.map((item) => (
                      <tr key={item.id}>
                        <th scope="row"><span className="reference-label">{item.reference}</span></th>
                        <td>{item.customerName}</td>
                        <td><time dateTime={item.purchasedAt}>{formatDate(item.purchasedAt)}</time></td>
                        <td className="numeric">{formatCount(item.itemCount)}</td>
                        <td className="numeric">{formatCents(item.totalCents)}</td>
                        <td className="numeric">{formatCents(item.discountCents)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </div>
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
