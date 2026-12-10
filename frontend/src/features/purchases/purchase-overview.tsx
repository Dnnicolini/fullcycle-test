import type { BreakdownGroup, BreakdownResult, PurchaseSummary } from "@/lib/api/client";
import { formatCents, formatCount } from "./format";
import { Pagination } from "./pagination";
import { PanelFeedback } from "./panel-feedback";
import type { QueryState } from "./use-remote-query";

function Metrics({ data }: { data: PurchaseSummary }) {
  const values = [
    { label: "Total em compras", value: formatCents(data.totalCents), average: data.averageCents },
    { label: "Compras", value: formatCount(data.purchaseCount) },
    { label: "Descontos", value: formatCents(data.discountTotalCents), average: data.discountAverageCents },
    { label: "Valor dos produtos", value: formatCents(data.productTotalCents), average: data.productAverageCents },
  ];

  return (
    <dl className="metrics">
      {values.map(({ label, value, average }) => (
        <div className="metric" key={label}>
          <dt>{label}</dt>
          <dd>{value}</dd>
          {average !== undefined && (
            <dd className="metric-note">
              {average === null ? "Sem média no período" : `Média de ${formatCents(average)} por compra`}
            </dd>
          )}
        </div>
      ))}
    </dl>
  );
}

function BreakdownTable({
  data,
  groupBy,
  onPageChange,
}: {
  data: BreakdownResult;
  groupBy: BreakdownGroup;
  onPageChange: (page: number) => void;
}) {
  const highestTotal = Math.max(0, ...data.items.map(({ totalCents }) => totalCents));

  return (
    <>
      {data.items.length > 0 ? (
        <div className="table-scroll" role="region" aria-label="Totais por grupo" tabIndex={0}>
          <table className="report-table">
            <caption className="sr-only">Totais por {groupBy === "customer" ? "cliente" : "produto"}</caption>
            <thead>
              <tr>
                <th scope="col">Nome</th>
                <th scope="col" className="numeric">Compras</th>
                <th scope="col" className="amount-col">Total</th>
                <th scope="col" className="numeric">Média</th>
              </tr>
            </thead>
            <tbody>
              {data.items.map((item) => (
                <tr key={item.id}>
                  <th scope="row">{item.name}</th>
                  <td className="numeric">{formatCount(item.purchaseCount)}</td>
                  <td className="amount-col">
                    <div className="report-amount">
                      <span>{formatCents(item.totalCents)}</span>
                      {highestTotal > 0 && (
                        <progress className="report-bar" aria-hidden="true" value={item.totalCents} max={highestTotal} />
                      )}
                    </div>
                  </td>
                  <td className="numeric">{item.averageCents === null ? "Sem média" : formatCents(item.averageCents)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : <PanelFeedback message="Nenhum grupo encontrado para os filtros atuais." />}
      <Pagination data={data.pagination} label="Páginas do relatório por grupo" onPageChange={onPageChange} />
    </>
  );
}

export function PurchaseOverview({
  summary,
  breakdown,
  groupBy,
  onGroupChange,
  onPageChange,
  onRetry,
}: {
  summary: QueryState<PurchaseSummary>;
  breakdown: QueryState<BreakdownResult>;
  groupBy: BreakdownGroup;
  onGroupChange: (group: BreakdownGroup) => void;
  onPageChange: (page: number) => void;
  onRetry: () => void;
}) {
  return (
    <>
      <section className="data-panel metrics-panel" aria-label="Indicadores de compras">
        {summary.status === "loading" && <PanelFeedback message="Carregando indicadores…" loading />}
        {summary.status === "error" && <PanelFeedback message={summary.message} onRetry={onRetry} />}
        {summary.status === "success" && <Metrics data={summary.data} />}
      </section>
      <section className="data-panel group-panel" aria-labelledby="groups-title">
        <div className="group-header">
          <h2 id="groups-title">Totais por grupo</h2>
          <div className="group-options" role="group" aria-label="Agrupar totais por">
            <button type="button" aria-pressed={groupBy === "customer"} onClick={() => onGroupChange("customer")}>
              Clientes
            </button>
            <button type="button" aria-pressed={groupBy === "product"} onClick={() => onGroupChange("product")}>
              Produtos
            </button>
          </div>
        </div>
        {breakdown.status === "loading" && <PanelFeedback message="Carregando relatório…" loading />}
        {breakdown.status === "error" && <PanelFeedback message={breakdown.message} onRetry={onRetry} />}
        {breakdown.status === "success" && (
          <BreakdownTable data={breakdown.data} groupBy={groupBy} onPageChange={onPageChange} />
        )}
      </section>
    </>
  );
}
