import { useEffect, useRef, useState, type FormEvent } from "react";
import { DetailDialog } from "@/components/detail-dialog";
import { formatDate } from "@/features/purchases/format";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import { PurchaseItems, PurchaseSummaryList } from "@/features/purchases/purchase-detail-content";
import type {
  OperationPurchase, DashboardOrderDetail, DecideOrderTicket, OpenOrderTicket, OrderTicket,
} from "@/lib/api/client";
import type { QueryState } from "@/lib/query/use-remote-query";
import { OrderStatus } from "./order-status";
import { ticketDecisionAvailability, ticketStateFor, type OrderStatusValue } from "./order-ticket-state";
import type { TicketNotice } from "./use-order-management";

const ticketTypes = { cancel: "Cancelamento", refund: "Reembolso" };
const ticketStatuses = { open: "Aberto", approved: "Aprovado", rejected: "Rejeitado" };
type DecideTicket = (id: number, input: DecideOrderTicket) => Promise<boolean>;

function TicketDecision({ ticket, status, busy, decideTicket }: {
  ticket: OrderTicket; status: OrderStatusValue; busy: boolean; decideTicket: DecideTicket;
}) {
  const [decision, setDecision] = useState<DecideOrderTicket["decision"] | null>(null);
  const [note, setNote] = useState("");
  const { canApprove, canReject } = ticketDecisionAvailability(status, ticket);
  const canSubmit = decision === "approve" ? canApprove : canReject;

  function selectDecision(next: DecideOrderTicket["decision"]) {
    setDecision(next);
    setNote("");
  }

  if (decision === null || !canSubmit) {
    return (
      <div className="order-actions">
        {canApprove && (
          <button className="button button-outline" type="button" disabled={busy} onClick={() => selectDecision("approve")}>
            {ticket.approvalPending ? "Retomar aprovação" : "Aprovar"}
          </button>
        )}
        {canReject && (
          <button className="button button-plain" type="button" disabled={busy} onClick={() => selectDecision("reject")}>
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
    if (decision === null || (!approving && !note.trim())) return;

    const saved = await decideTicket(ticket.id, { decision, note: note.trim() || undefined });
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
        <button className="button button-primary" disabled={busy || (!approving && !note.trim())}>
          {approving ? "Confirmar aprovação" : "Confirmar rejeição"}
        </button>
        <button className="button button-plain" type="button" disabled={busy} onClick={() => { setDecision(null); setNote(""); }}>
          Voltar
        </button>
      </div>
    </form>
  );
}

function OrderHistory({ tickets, status, canManage, busy, decideTicket }: {
  tickets: OrderTicket[]; status: OrderStatusValue; canManage: boolean; busy: boolean; decideTicket: DecideTicket;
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
          {canManage && ticket.status === "open" && (
            <TicketDecision ticket={ticket} status={status} busy={busy} decideTicket={decideTicket} />
          )}
        </li>
      ))}
    </ul>
  );
}

export function OrderDetailModal({
  purchase, detail, onRetry, busy, saving, notice, requestTicket, decideTicket, onClose,
}: {
  purchase: OperationPurchase;
  detail: QueryState<DashboardOrderDetail>;
  onRetry: () => void;
  busy: boolean;
  saving: boolean;
  notice: TicketNotice | null;
  requestTicket: (input: OpenOrderTicket) => Promise<boolean>;
  decideTicket: DecideTicket;
  onClose: () => void;
}) {
  const [action, setAction] = useState<OpenOrderTicket["type"] | null>(null);
  const [reason, setReason] = useState("");
  const titleRef = useRef<HTMLHeadingElement>(null);
  const reasonRef = useRef<HTMLTextAreaElement>(null);
  const actionTriggerRef = useRef<HTMLButtonElement | null>(null);
  const loaded = detail.status === "success" ? detail.data : null;
  const management = loaded?.management;
  const status = management?.status ?? purchase.status;
  const state = management ? ticketStateFor(status, management.tickets) : purchase.ticketState;
  const canRequest = management?.canManage && status === "confirmed" && state === null;
  const currentAction = canRequest ? action : null;

  useEffect(() => {
    if (currentAction) reasonRef.current?.focus();
  }, [currentAction]);

  useEffect(() => {
    if (saving) titleRef.current?.focus({ preventScroll: true });
  }, [saving]);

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

    const saved = await requestTicket({ type: currentAction, reason: reason.trim() });
    if (saved) {
      setAction(null);
      setReason("");
      titleRef.current?.focus();
    }
  }

  const actions = canRequest && (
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
  );

  return (
    <DetailDialog title={`Pedido ${purchase.reference}`} badge={<OrderStatus status={status} ticketState={state} />}
      headingRef={titleRef} onClose={onClose} saving={saving} actions={actions} wide>
      <PurchaseSummaryList purchase={loaded ?? purchase} />
      <div role="status" aria-atomic="true">
        {saving && <p className="sr-only">Processando ticket…</p>}
        {notice && !notice.error && <p className="order-notice">{notice.text}</p>}
      </div>
      <div role="alert" aria-atomic="true">
        {notice?.error && <p className="order-notice form-error">{notice.text}</p>}
      </div>
      {detail.status === "loading" && <PanelFeedback message="Carregando itens e histórico do pedido…" loading />}
      {detail.status === "error" && <PanelFeedback message={detail.message} onRetry={onRetry} />}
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
      {loaded && (
        <div className="order-dialog-columns">
          <section aria-labelledby="order-items-title">
            <h3 id="order-items-title">Itens do pedido</h3>
            <PurchaseItems detail={loaded} />
          </section>
          <section className="order-history" aria-labelledby="order-history-title">
            <h3 id="order-history-title">Histórico de tickets</h3>
            {management ? (
              <>
                {!management.canManage && <p className="order-muted">Sua conta tem acesso ao histórico de tickets.</p>}
                <OrderHistory tickets={management.tickets} status={status}
                  canManage={management.canManage} busy={busy} decideTicket={decideTicket} />
              </>
            ) : <PanelFeedback message="O histórico deste pedido não está disponível." onRetry={onRetry} />}
          </section>
        </div>
      )}
    </DetailDialog>
  );
}
