import { useRef, useState } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import {
  decideOrderTicket, errorMessage, getDashboardOrderDetail, isUnauthorized, openOrderTicket,
  type DecideOrderTicket, type OpenOrderTicket, type OrderTicket,
} from "@/lib/api/client";
import { useRemoteQuery } from "@/lib/query/use-remote-query";

export type TicketNotice = { text: string; error: boolean };

export function useOrderManagement(purchaseId: number) {
  const { refresh, revisions, onUnauthorized } = useDashboardControls();
  const [notice, setNotice] = useState<TicketNotice | null>(null);
  const [saving, setSaving] = useState(false);
  const savingRef = useRef(false);
  const detail = useRemoteQuery(
    "orders:detail", getDashboardOrderDetail, purchaseId,
    revisions.orders, onUnauthorized, { cache: false },
  );
  const busy = saving || (detail.status === "success" && Boolean(detail.refreshing));

  async function runTicketAction(operation: () => Promise<OrderTicket>, message: (ticket: OrderTicket) => string) {
    if (savingRef.current || busy || detail.status !== "success") return false;
    savingRef.current = true;
    setSaving(true);
    setNotice(null);

    try {
      const ticket = await operation();
      setNotice({ error: false, text: message(ticket) });
      return true;
    } catch (error) {
      if (isUnauthorized(error)) onUnauthorized();
      else setNotice({ error: true, text: errorMessage(error) });
      return false;
    } finally {
      refresh("orders");
      refresh("purchases");
      savingRef.current = false;
      setSaving(false);
    }
  }

  function requestTicket(input: OpenOrderTicket) {
    return runTicketAction(() => openOrderTicket(purchaseId, input), (ticket) => `Ticket #${ticket.id} aberto.`);
  }

  function decideTicket(ticketId: number, input: DecideOrderTicket) {
    const result = input.decision === "approve" ? "aprovado" : "rejeitado";
    return runTicketAction(() => decideOrderTicket(ticketId, input), (ticket) => `Ticket #${ticket.id} ${result}.`);
  }

  return { detail, busy, saving, notice, requestTicket, decideTicket, onRetry: () => refresh("orders") };
}
