"use client";

import { ArrowUpRightIcon, MagnifyingGlassIcon } from "@phosphor-icons/react";
import { useRef, useState, type FormEvent } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { formatCents, formatDate } from "@/features/purchases/format";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import {
  errorMessage, getDashboardOrders, isUnauthorized,
  type DashboardOrder, type OrderTicket,
} from "@/lib/api/client";
import { useRemoteQuery } from "@/lib/query/use-remote-query";
import { OrderDetailModal, OrderStatus } from "./order-detail-modal";

export function OrdersWorkspace() {
  const { refresh, revisions, onUnauthorized } = useDashboardControls();
  const [input, setInput] = useState("");
  const [reference, setReference] = useState("");
  const [cursorTrail, setCursorTrail] = useState<(number | null)[]>([null]);
  const [selection, setSelection] = useState<DashboardOrder | null>(null);
  const [notice, setNotice] = useState<{ text: string; error: boolean } | null>(null);
  const [saving, setSaving] = useState(false);
  const savingRef = useRef(false);
  const query = useRemoteQuery(
    "orders", getDashboardOrders, { beforeId: cursorTrail.at(-1) ?? null, reference },
    revisions.orders, onUnauthorized, { cache: false },
  );
  const data = query.status === "success" ? query.data : null;
  const activeOrder = selection && data?.items.find((order) => order.id === selection.id);
  const openOrder = activeOrder ?? selection;
  const busy = saving || (query.status === "success" && Boolean(query.refreshing));

  function closeDetails() {
    setSelection(null);
    setNotice(null);
  }

  function searchOrders(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = input.trim().replace(/^#/, "").replace(/^woo:/i, "");
    setReference(value ? `woo:${value}` : "");
    setCursorTrail([null]);
    closeDetails();
  }

  async function mutate(operation: () => Promise<OrderTicket>, message: (ticket: OrderTicket) => string) {
    if (savingRef.current) return false;
    savingRef.current = true;
    setSaving(true);
    setNotice(null);

    try {
      const ticket = await operation();
      setNotice({ error: false, text: message(ticket) });
      if (ticket.status === "approved") refresh("purchases");
      return true;
    } catch (error) {
      if (isUnauthorized(error)) onUnauthorized();
      else setNotice({ error: true, text: errorMessage(error) });
      return false;
    } finally {
      refresh("orders");
      savingRef.current = false;
      setSaving(false);
    }
  }

  function changePage(cursor: number | null) {
    closeDetails();
    setCursorTrail((trail) => cursor === null ? trail.slice(0, -1) : [...trail, cursor]);
  }

  return (
    <div className="orders-workspace">
      <form className="orders-search" aria-label="Buscar pedido" onSubmit={searchOrders}>
        <label className="form-field">
          <span>Referência do pedido</span>
          <input type="search" placeholder="Ex.: woo:42" value={input}
            pattern="(?:[wW][oO][oO]:|#)?[1-9][0-9]{0,18}" title="Digite o número do pedido ou a referência woo:42"
            maxLength={23} onChange={(event) => setInput(event.target.value)} />
        </label>
        <button className="button button-outline" disabled={busy}><MagnifyingGlassIcon aria-hidden="true" />Buscar</button>
        {reference && (
          <button className="button button-plain" type="button" disabled={busy} onClick={() => {
            setInput(""); setReference(""); setCursorTrail([null]); closeDetails();
          }}>Limpar filtro</button>
        )}
      </form>
      <div className="data-panel orders-panel" aria-busy={query.status === "loading" || busy}>
        {query.status === "loading" && <PanelFeedback message="Carregando pedidos…" loading />}
        {query.status === "error" && (
          <PanelFeedback message={query.message} onRetry={() => refresh("orders")} />
        )}
        {data && data.items.length === 0 && <PanelFeedback message={reference ? "Pedido não encontrado." : "Nenhum pedido do WooCommerce sincronizado."} />}
        {data && data.items.length > 0 && (
          <table className="orders-table">
            <caption className="sr-only">Pedidos sincronizados do WooCommerce</caption>
            <thead>
              <tr>
                <th scope="col">Pedido</th><th scope="col">Cliente</th><th scope="col" className="order-date">Data</th>
                <th scope="col" className="numeric order-total">Total</th><th scope="col">Situação</th><th scope="col">Ações</th>
              </tr>
            </thead>
            <tbody>
              {data.items.map((order) => (
                <tr key={order.id}>
                  <th scope="row"><span className="reference-label">{order.reference}</span></th>
                  <td>{order.customerName}</td>
                  <td className="order-date"><time dateTime={order.purchasedAt}>{formatDate(order.purchasedAt)}</time></td>
                  <td className="numeric order-total">{formatCents(order.totalCents)}</td>
                  <td><OrderStatus order={order} /></td>
                  <td>
                    <button type="button" className="button button-outline" aria-haspopup="dialog"
                      aria-label={`Ver detalhes do pedido ${order.reference}`} onClick={(event) => {
                        event.currentTarget.focus();
                        setSelection(order);
                      }}>
                      <span><span className="order-detail-verb">Ver </span>detalhes</span><ArrowUpRightIcon aria-hidden="true" />
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {data && (cursorTrail.length > 1 || data.nextBeforeId !== null) && (
          <nav className="orders-pagination" aria-label="Paginação de pedidos">
            <button className="button button-outline" type="button" disabled={busy || cursorTrail.length <= 1} onClick={() => changePage(null)}>Anteriores</button>
            <span>Página {cursorTrail.length}</span>
            <button className="button button-outline" type="button" disabled={busy || data.nextBeforeId === null} onClick={() => {
              if (data.nextBeforeId !== null) changePage(data.nextBeforeId);
            }}>Próximos</button>
          </nav>
        )}
      </div>
      {openOrder && (
        <OrderDetailModal key={openOrder.id} order={openOrder} canManage={Boolean(activeOrder && data?.canManage)}
          busy={busy} saving={saving} notice={notice} listError={query.status === "error" ? query.message : null}
          mutate={mutate} onClose={closeDetails} />
      )}
    </div>
  );
}
