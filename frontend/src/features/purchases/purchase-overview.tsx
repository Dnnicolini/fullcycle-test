import {
  CubeIcon,
  ReceiptIcon,
  ShoppingBagIcon,
  TagIcon,
  WalletIcon,
} from "@phosphor-icons/react";
import type { BreakdownResult, PurchaseSummary } from "@/lib/api/client";
import { formatCents, formatCount } from "./format";
import { Pagination } from "./pagination";
import { PanelFeedback } from "./panel-feedback";
import type { QueryState } from "./use-remote-query";

function Metrics({ data }: { data: PurchaseSummary }) {
  const values = [
    { label: "Compras realizadas", value: formatCount(data.purchaseCount), icon: ShoppingBagIcon },
    { label: "Total em compras", value: formatCents(data.totalCents), icon: WalletIcon, tone: "primary" },
    {
      label: "Valor médio por compra",
      value: data.averageCents === null ? "Sem média" : formatCents(data.averageCents),
      icon: ReceiptIcon,
    },
    {
      label: "Total de descontos",
      value: formatCents(data.discountTotalCents),
      note: data.discountAverageCents === null ? undefined : `Média de ${formatCents(data.discountAverageCents)} por compra`,
      icon: TagIcon,
      tone: "amber",
    },
    {
      label: "Valor bruto dos produtos",
      value: formatCents(data.productTotalCents),
      note: data.productAverageCents === null ? undefined : `Média de ${formatCents(data.productAverageCents)} por compra`,
      icon: CubeIcon,
    },
  ];

  return (
    <dl className="metrics">
      {values.map(({ label, value, note, icon: Icon, tone }) => (
        <div className="metric data-panel" data-tone={tone} key={label}>
          <dt>
            <span>{label}</span>
            <span className="metric-icon" aria-hidden="true"><Icon /></span>
          </dt>
          <dd>{value}</dd>
          {note && <dd className="metric-note">{note}</dd>}
        </div>
      ))}
    </dl>
  );
}
export function PurchaseMetrics({ data, onRetry }: {
  data: QueryState<PurchaseSummary>;
  onRetry: () => void;
}) {
  return (
    <section className="metrics-panel" aria-label="Indicadores de compras">
      {data.status === "loading" && <div className="data-panel"><PanelFeedback message="Carregando indicadores…" loading /></div>}
      {data.status === "error" && <div className="data-panel"><PanelFeedback message={data.message} onRetry={onRetry} /></div>}
      {data.status === "success" && <Metrics data={data.data} />}
    </section>
  );
}

export function BreakdownPanel({ id, title, entity, data, onPageChange, onRetry }: {
  id: string;
  title: string;
  entity: "Cliente" | "Produto";
  data: QueryState<BreakdownResult>;
  onPageChange: (page: number) => void;
  onRetry: () => void;
}) {
  const entityKey = entity.toLocaleLowerCase("pt-BR");

  return (
    <section className="group-panel data-panel" aria-labelledby={id}>
      <header className="analytics-heading">
        <h2 id={id}>{title}</h2>
      </header>
      {data.status === "loading" && <PanelFeedback message="Carregando relatório…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (
        <>
          {data.data.items.length > 0 ? (
            <div className="table-scroll" role="region" aria-label={`Tabela de totais por ${entityKey}`} tabIndex={0}>
              <table className="report-table">
                <caption className="sr-only">Totais por {entityKey}</caption>
                <thead>
                  <tr>
                    <th scope="col">{entity}</th>
                    <th scope="col" className="numeric">Compras</th>
                    <th scope="col" className="numeric">Total</th>
                    <th scope="col" className="numeric">Média</th>
                  </tr>
                </thead>
                <tbody>
                  {data.data.items.map((item) => (
                    <tr key={item.id}>
                      <th scope="row">{item.name}</th>
                      <td className="numeric">{formatCount(item.purchaseCount)}</td>
                      <td className="numeric">{formatCents(item.totalCents)}</td>
                      <td className="numeric">{item.averageCents === null ? "Sem média" : formatCents(item.averageCents)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : <PanelFeedback message={entity === "Cliente" ? "Nenhum cliente encontrado." : "Nenhum produto encontrado."} />}
          <Pagination data={data.data.pagination} label={`Páginas do relatório por ${entityKey}`} onPageChange={onPageChange} />
        </>
      )}
    </section>
  );
}
