"use client";

import { XIcon } from "@phosphor-icons/react";
import { useEffect, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-shell";
import { getPurchaseDetail } from "@/lib/api/client";
import { APP_TIMEZONE } from "@/lib/config";
import { formatCents, formatCount } from "./format";
import { PanelFeedback } from "./panel-feedback";
import { useRemoteQuery } from "./use-remote-query";

const dateTimeFormatter = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short",
  timeStyle: "short",
  timeZone: APP_TIMEZONE,
});

export function PurchaseDetailModal({
  purchaseId,
  onClose,
}: {
  purchaseId: number | null;
  onClose: () => void;
}) {
  const { onUnauthorized } = useDashboardControls();
  const [retryCount, setRetryCount] = useState(0);
  const detail = useRemoteQuery(
    "purchases:detail",
    getPurchaseDetail,
    purchaseId ?? 0,
    retryCount,
    onUnauthorized,
    { enabled: purchaseId !== null, keepPreviousData: false },
  );

  useEffect(() => {
    if (purchaseId === null) return;
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") onClose();
    }
    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, [onClose, purchaseId]);

  if (purchaseId === null) return null;

  return (
    <div
      className="detail-backdrop"
      role="presentation"
      onClick={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div
        className="detail-modal data-panel"
        role="dialog"
        aria-modal="true"
        aria-labelledby="purchase-detail-title"
      >
        <header className="detail-modal-header">
          <div>
            <p className="detail-kicker">Detalhes da transação</p>
            <h2 id="purchase-detail-title">
              {detail.status === "success" ? detail.data.reference : `Compra #${purchaseId}`}
            </h2>
          </div>
          <button
            type="button"
            className="button button-outline icon-button"
            onClick={onClose}
            aria-label="Fechar detalhes"
          >
            <XIcon aria-hidden="true" />
          </button>
        </header>

        <div className="detail-modal-body">
          {detail.status === "loading" && <PanelFeedback message="Carregando detalhes da compra…" loading />}
          {detail.status === "error" && (
            <PanelFeedback message={detail.message} onRetry={() => setRetryCount((count) => count + 1)} />
          )}
          {detail.status === "success" && (
            <>
              <dl className="detail-meta">
                <div>
                  <dt>Cliente</dt>
                  <dd>{detail.data.customerName}</dd>
                </div>
                <div>
                  <dt>Data e hora</dt>
                  <dd>
                    <time dateTime={detail.data.purchasedAt}>
                      {dateTimeFormatter.format(new Date(detail.data.purchasedAt))}
                    </time>
                  </dd>
                </div>
                <div>
                  <dt>Total final</dt>
                  <dd>{formatCents(detail.data.totalCents)}</dd>
                </div>
                <div>
                  <dt>Desconto</dt>
                  <dd>{formatCents(detail.data.discountCents)}</dd>
                </div>
              </dl>

              <section className="detail-section" aria-labelledby="detail-items-heading">
                <h3 id="detail-items-heading">
                  Produtos ({formatCount(detail.data.itemCount)} {detail.data.itemCount === 1 ? "item" : "itens"})
                </h3>
                <div className="detail-items-scroll">
                  <table>
                    <thead>
                      <tr>
                        <th scope="col">Produto</th>
                        <th scope="col" className="numeric">Qtd.</th>
                        <th scope="col" className="numeric">Unitário</th>
                        <th scope="col" className="numeric">Subtotal</th>
                      </tr>
                    </thead>
                    <tbody>
                      {detail.data.items.map((item, index) => (
                        <tr key={`${item.name}-${index}`}>
                          <th scope="row">{item.name}</th>
                          <td className="numeric">{formatCount(item.quantity)}</td>
                          <td className="numeric">{formatCents(item.unitPriceCents)}</td>
                          <td className="numeric">{formatCents(item.subtotalCents)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </section>

              <section className="detail-section" aria-labelledby="detail-notes-heading">
                <h3 id="detail-notes-heading">Observações</h3>
                <p className="detail-notes">
                  {detail.data.notes ?? "Nenhuma observação registrada para esta compra."}
                </p>
              </section>
            </>
          )}
        </div>
      </div>
    </div>
  );
}
