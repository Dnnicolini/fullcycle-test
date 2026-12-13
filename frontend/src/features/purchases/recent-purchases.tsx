import { ArrowRightIcon } from "@phosphor-icons/react";
import Link from "next/link";
import type { SearchResult } from "@/lib/api/client";
import { formatCents, formatCount, formatDate } from "./format";
import { PanelFeedback } from "./panel-feedback";
import type { QueryState } from "@/lib/query/use-remote-query";

export function RecentPurchases({ data, onRetry, onViewAll, onSelect }: {
  data: QueryState<SearchResult>;
  onRetry: () => void;
  onViewAll: () => void;
  onSelect?: (purchaseId: number) => void;
}) {
  return (
    <section className="recent-panel data-panel" aria-labelledby="recent-title">
      <header className="analytics-heading">
        <h2 id="recent-title">Pedidos recentes</h2>
        <Link href="/pedidos" onClick={onViewAll}>Ver todas <ArrowRightIcon size={14} aria-hidden="true" /></Link>
      </header>
      {data.status === "loading" && <PanelFeedback message="Carregando compras recentes…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (
        data.data.items.length > 0 ? (
          <ul className="recent-list">
            {data.data.items.map((item) => (
              <li className="recent-row" key={item.id}>
                <div>
                  <div className="recent-reference">
                    {onSelect ? (
                      <button
                        type="button"
                        className="recent-reference-button"
                        aria-haspopup="dialog"
                        onClick={(event) => { event.currentTarget.focus(); onSelect(item.id); }}
                      >
                        {item.reference}
                      </button>
                    ) : item.reference}
                  </div>
                  <div className="recent-meta">
                    {item.customerName} · {formatCount(item.itemCount)} {item.itemCount === 1 ? "item" : "itens"}
                  </div>
                </div>
                <div>
                  <div className="recent-amount">{formatCents(item.totalCents)}</div>
                  <time className="recent-date" dateTime={item.purchasedAt}>{formatDate(item.purchasedAt)}</time>
                </div>
              </li>
            ))}
          </ul>
        ) : <PanelFeedback message="Nenhuma compra recente nos filtros atuais." />
      )}
    </section>
  );
}
