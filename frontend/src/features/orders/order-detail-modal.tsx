import { XIcon } from "@phosphor-icons/react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { formatCents, formatCount, formatDate } from "@/features/purchases/format";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import {
  decideOrderTicket, getDashboardOrderDetail, openOrderTicket,
  type DashboardOrder, type DashboardOrderDetail, type DecideOrderTicket,
  type OpenOrderTicket, type OrderTicket,
} from "@/lib/api/client";
import { useRemoteQuery } from "@/lib/query/use-remote-query";

const ticketTypes = { cancel: "Cancelamento", refund: "Reembolso" };
const ticketStatuses = { open: "Aberto", approved: "Aprovado", rejected: "Rejeitado" };
type TicketMutation = (operation: () => Promise<OrderTicket>, message: (ticket: OrderTicket) => string) => Promise<boolean>;

function TicketDecision({ ticket, busy, mutate }: { ticket: OrderTicket; busy: boolean; mutate: TicketMutation }) {
  const [decision, setDecision] = useState<DecideOrderTicket["decision"] | null>(null);
  const [note, setNote] = useState("");

  if (decision === null) {
    return (
      <div className="order-actions">
        <button className="button button-outline" type="button" disabled={busy} onClick={() => setDecision("approve")}>
          {ticket.approvalPending ? "Retomar aprovação" : "Aprovar"}
        </button>
        {!ticket.approvalPending && (
          <button className="button button-plain" type="button" disabled={busy} onClick={() => setDecision("reject")}>
            Rejeitar
          </button>
        )}
      </div>
    );
  }

  const approving = decision === "approve";
  const description = approving
    ? ticket.type === "refund"
      ? "Registre o reembolso integral na loja de demonstração, sem movimentar dinheiro."
      : "Confirme o cancelamento deste pedido no WooCommerce."
    : "Registre o motivo da rejeição no histórico.";

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (decision === null || (!approving && !note.trim()) || (ticket.approvalPending && !approving)) return;

    const saved = await mutate(
      () => decideOrderTicket(ticket.id, { decision, note: note.trim() || undefined }),
      (result) => `Ticket #${result.id} ${approving ? "aprovado" : "rejeitado"}.`,
    );
    if (saved) {
      setDecision(null);
      setNote("");
    }
  }

  return (
    <form className="order-decision" onSubmit={submit}>
      <p id={`ticket-help-${ticket.id}`}>{description}</p>
      <label className="form-field order-field">
        <span>{approving ? "Observação da aprovação (opcional)" : "Motivo da rejeição"}</span>
        <textarea value={note} maxLength={500} required={!approving} rows={2}
          aria-describedby={`ticket-help-${ticket.id}`} onChange={(event) => setNote(event.target.value)} />
      </label>
      <div className="order-actions">
        <button className="button button-primary" disabled={busy || (!approving && (!note.trim() || ticket.approvalPending))}>
          {approving ? "Confirmar aprovação" : "Confirmar rejeição"}
        </button>
        <button className="button button-plain" type="button" disabled={busy} onClick={() => { setDecision(null); setNote(""); }}>
          Voltar
        </button>
      </div>
    </form>
  );
}

export function OrderStatus({ order }: { order: DashboardOrder }) {
  const applied = order.tickets.find((ticket) => ticket.status === "approved");
  const label = order.status === "confirmed" ? "Registrado"
    : applied?.type === "refund" ? "Reembolsado"
      : applied?.type === "cancel" ? "Cancelado" : "Encerrado";

  return <span className="order-state" data-state={order.status}>{label}</span>;
}

function OrderItems({ detail }: { detail: DashboardOrderDetail }) {
  return (
    <>
      {detail.items.length === 0 ? (
        <p className="order-muted">Nenhum item registrado.</p>
      ) : (
        <table className="order-items">
          <caption className="sr-only">Itens do pedido</caption>
          <thead>
            <tr>
              <th scope="col">Produto</th>
              <th scope="col" className="numeric">Qtd.</th>
              <th scope="col" className="numeric">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            {detail.items.map((item, index) => (
              <tr key={`${item.name}-${index}`}>
                <th scope="row">{item.name}</th>
                <td className="numeric">{formatCount(item.quantity)}</td>
                <td className="numeric">{formatCents(item.subtotalCents)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <div className="order-observations">
        <h4>Observações</h4>
        <p className="order-note">{detail.notes ?? "Nenhuma observação registrada."}</p>
      </div>
    </>
  );
}

function OrderHistory({ tickets, canManage, busy, mutate }: {
  tickets: OrderTicket[]; canManage: boolean; busy: boolean; mutate: TicketMutation;
}) {
  if (tickets.length === 0) return <p className="order-muted">Nenhum ticket registrado.</p>;

  return (
    <ul className="order-ticket-list" aria-label="Histórico de tickets">
      {tickets.map((ticket) => (
        <li key={ticket.id} className="order-ticket">
          <div className="order-ticket-title">
            <strong>#{ticket.id} · {ticketTypes[ticket.type]}</strong>
            <span className="order-state" data-state={ticket.approvalPending ? "open" : ticket.status}>
              {ticket.approvalPending ? "Aguardando confirmação da loja" : ticketStatuses[ticket.status]}
            </span>
          </div>
          <p className="order-note">{ticket.reason}</p>
          <p className="order-muted">Aberto por {ticket.createdBy} em {formatDate(ticket.createdAt)}</p>
          {ticket.resolvedAt && (
            <p className="order-muted">Decisão de {ticket.resolvedBy} em {formatDate(ticket.resolvedAt)}</p>
          )}
          {ticket.decisionNote && <p className="order-note">Observação da decisão · {ticket.decisionNote}</p>}
          {canManage && ticket.status === "open" && <TicketDecision ticket={ticket} busy={busy} mutate={mutate} />}
        </li>
      ))}
    </ul>
  );
}

export function OrderDetailModal({
  order, canManage, busy, saving, notice, listError, mutate, onClose,
}: {
  order: DashboardOrder;
  canManage: boolean;
  busy: boolean;
  saving: boolean;
  notice: { text: string; error: boolean } | null;
  listError: string | null;
  mutate: TicketMutation;
  onClose: () => void;
}) {
  const { refresh, onUnauthorized } = useDashboardControls();
  const [retry, setRetry] = useState(0);
  const [action, setAction] = useState<OpenOrderTicket["type"] | null>(null);
  const [reason, setReason] = useState("");
  const dialogRef = useRef<HTMLDialogElement>(null);
  const titleRef = useRef<HTMLHeadingElement>(null);
  const reasonRef = useRef<HTMLTextAreaElement>(null);
  const actionTriggerRef = useRef<HTMLButtonElement | null>(null);
  const detail = useRemoteQuery(
    "orders:detail", getDashboardOrderDetail, order.id, retry, onUnauthorized,
    { cache: false, keepPreviousData: false },
  );

  const canRequest = canManage && order.status === "confirmed" && !order.tickets.some((ticket) => ticket.status === "open");
  const currentAction = canRequest ? action : null;

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;

    if (!dialog.open) dialog.showModal();
    titleRef.current?.focus();
    return () => { if (dialog.open) dialog.close(); };
  }, []);

  useEffect(() => {
    if (currentAction) reasonRef.current?.focus();
  }, [currentAction]);

  useEffect(() => {
    if (saving) titleRef.current?.focus({ preventScroll: true });
  }, [saving]);

  function closeDialog() {
    dialogRef.current?.close();
    onClose();
  }

  function closeRequest() {
    setAction(null);
    setReason("");
    requestAnimationFrame(() => {
      const trigger = actionTriggerRef.current;
      if (trigger?.isConnected && !trigger.disabled) trigger.focus();
      else titleRef.current?.focus();
    });
  }

  async function submitRequest(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!currentAction || !reason.trim()) return;

    const saved = await mutate(
      () => openOrderTicket(order.id, { type: currentAction, reason: reason.trim() }),
      (ticket) => `Ticket #${ticket.id} aberto.`,
    );
    if (saved) {
      setAction(null);
      setReason("");
      titleRef.current?.focus();
    }
  }

  return (
    <dialog ref={dialogRef} className="order-dialog" aria-labelledby="order-dialog-title"
      onCancel={(event) => { event.preventDefault(); if (!saving) closeDialog(); }}>
      <div className="order-dialog-layout">
        <header className="order-dialog-header">
          <div className="order-dialog-heading">
            <h2 ref={titleRef} id="order-dialog-title" tabIndex={-1}>Pedido {order.reference}</h2>
            <OrderStatus order={order} />
          </div>
          <button className="button button-plain icon-button" type="button"
            aria-label="Fechar detalhes do pedido" onClick={closeDialog} disabled={saving}>
            <XIcon aria-hidden="true" />
          </button>
        </header>
        <div className="order-dialog-content">
          <dl className="order-summary">
            <div><dt>Cliente</dt><dd>{order.customerName}</dd></div>
            <div><dt>Data do pedido</dt><dd><time dateTime={order.purchasedAt}>{formatDate(order.purchasedAt)}</time></dd></div>
            <div><dt>Desconto</dt><dd>{detail.status === "success" ? formatCents(detail.data.discountCents) : "—"}</dd></div>
            <div><dt>Total</dt><dd className="order-summary-total">{formatCents(order.totalCents)}</dd></div>
          </dl>
          <div role="status" aria-atomic="true">
            {saving && <p className="sr-only">Processando ticket…</p>}
            {notice && !notice.error && <p className="order-notice">{notice.text}</p>}
          </div>
          <div role="alert" aria-atomic="true">
            {notice?.error && <p className="order-notice form-error">{notice.text}</p>}
          </div>
          {listError && <PanelFeedback message={listError} onRetry={() => refresh("orders")} />}
          {currentAction && (
            <form id="order-request" className="order-request" aria-labelledby="order-request-title" onSubmit={submitRequest}>
              <h3 id="order-request-title">{currentAction === "cancel" ? "Solicitar cancelamento" : "Solicitar reembolso"}</h3>
              {currentAction === "refund" && <p className="order-muted">Reembolso integral de demonstração, sem movimentação financeira.</p>}
              <label className="form-field order-field">
                <span>Motivo</span>
                <textarea ref={reasonRef} value={reason} maxLength={500} required rows={2}
                  onChange={(event) => setReason(event.target.value)} />
              </label>
              <div className="order-actions">
                <button className="button button-primary" disabled={busy || !reason.trim()}>Abrir ticket</button>
                <button className="button button-plain" type="button" disabled={saving} onClick={closeRequest}>Voltar</button>
              </div>
            </form>
          )}
          <div className="order-dialog-columns">
            <section aria-labelledby="order-items-title">
              <h3 id="order-items-title">Itens do pedido</h3>
              {detail.status === "loading" && <PanelFeedback message="Carregando itens do pedido…" loading />}
              {detail.status === "error" && <PanelFeedback message={detail.message} onRetry={() => setRetry((value) => value + 1)} />}
              {detail.status === "success" && <OrderItems detail={detail.data} />}
            </section>
            <section className="order-history" aria-labelledby="order-history-title">
              <h3 id="order-history-title">Histórico de tickets</h3>
              {!canManage && !listError && <p className="order-muted">Sua conta tem acesso ao histórico de tickets.</p>}
              <OrderHistory tickets={order.tickets} canManage={canManage} busy={busy} mutate={mutate} />
            </section>
          </div>
        </div>
        <footer className="order-dialog-footer">
          <button className="button button-outline" type="button" onClick={closeDialog} disabled={saving}>Fechar</button>
          {canRequest && (
            <div className="order-actions">
              <button className="button button-outline order-cancel-button" type="button" disabled={busy}
                aria-expanded={currentAction === "cancel"} aria-controls={currentAction === "cancel" ? "order-request" : undefined}
                onClick={(event) => {
                  actionTriggerRef.current = event.currentTarget;
                  setAction("cancel");
                  if (currentAction === "cancel") reasonRef.current?.focus();
                }}>Solicitar cancelamento</button>
              <button className="button button-primary" type="button" disabled={busy}
                aria-expanded={currentAction === "refund"} aria-controls={currentAction === "refund" ? "order-request" : undefined}
                onClick={(event) => {
                  actionTriggerRef.current = event.currentTarget;
                  setAction("refund");
                  if (currentAction === "refund") reasonRef.current?.focus();
                }}>Solicitar reembolso</button>
            </div>
          )}
        </footer>
      </div>
    </dialog>
  );
}
