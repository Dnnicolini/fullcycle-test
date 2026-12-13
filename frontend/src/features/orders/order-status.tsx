import type { OrderStatusValue, OrderTicketState } from "./order-ticket-state";

const labels = {
  pending_cancel: "Cancelamento em análise",
  pending_refund: "Reembolso em análise",
  refunded: "Reembolsado",
  cancelled: "Cancelado",
} satisfies Record<NonNullable<OrderTicketState>, string>;

export function OrderStatus({ status, ticketState }: { status: OrderStatusValue; ticketState: OrderTicketState }) {
  const pending = ticketState === "pending_cancel" || ticketState === "pending_refund";
  const label = ticketState ? labels[ticketState] : status === "confirmed" ? "Registrado" : "Encerrado";

  return <span className="order-state" data-state={pending ? "open" : status}>{label}</span>;
}
