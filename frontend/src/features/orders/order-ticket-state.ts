import type { OperationPurchase, OrderTicket } from "@/lib/api/client";

export type OrderStatusValue = OperationPurchase["status"];
export type OrderTicketState = OperationPurchase["ticketState"];

export function ticketStateFor(status: OrderStatusValue, tickets: readonly OrderTicket[]): OrderTicketState {
  const relevantStatus = status === "confirmed" ? "open" : "approved";
  const ticket = tickets.find((current) => current.status === relevantStatus);
  if (!ticket) return null;
  if (status === "confirmed") return ticket.type === "refund" ? "pending_refund" : "pending_cancel";
  return ticket.type === "refund" ? "refunded" : "cancelled";
}

export function ticketDecisionAvailability(status: OrderStatusValue, ticket: OrderTicket) {
  return {
    canApprove: status === "confirmed" || ticket.approvalPending,
    canReject: !ticket.approvalPending,
  };
}
