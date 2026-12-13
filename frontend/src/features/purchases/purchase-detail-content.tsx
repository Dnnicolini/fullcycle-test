import type { PurchaseDetail } from "@/lib/api/client";
import { formatCents, formatCount, formatDateTime } from "./format";

export function PurchaseSummaryList({ purchase }: {
  purchase: Pick<PurchaseDetail, "customerName" | "purchasedAt" | "totalCents" | "discountCents">;
}) {
  return (
    <dl className="purchase-detail-summary">
      <div><dt>Cliente</dt><dd>{purchase.customerName}</dd></div>
      <div><dt>Data e hora</dt><dd><time dateTime={purchase.purchasedAt}>{formatDateTime(purchase.purchasedAt)}</time></dd></div>
      <div><dt>Desconto</dt><dd>{formatCents(purchase.discountCents)}</dd></div>
      <div><dt>Total</dt><dd>{formatCents(purchase.totalCents)}</dd></div>
    </dl>
  );
}

export function PurchaseItems({ detail }: { detail: PurchaseDetail }) {
  return (
    <>
      {detail.items.length === 0 ? <p>Nenhum item registrado.</p> : (
        <div className="purchase-items-scroll">
          <table className="purchase-items">
            <caption className="sr-only">Itens do pedido</caption>
            <thead>
              <tr>
                <th scope="col">Produto</th>
                <th scope="col" className="numeric">Qtd.</th>
                <th scope="col" className="numeric">Unitário</th>
                <th scope="col" className="numeric">Subtotal</th>
              </tr>
            </thead>
            <tbody>
              {detail.items.map((item, index) => (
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
      )}
      <div className="purchase-observations">
        <h4>Observações</h4>
        <p>{detail.notes ?? "Nenhuma observação registrada."}</p>
      </div>
    </>
  );
}
