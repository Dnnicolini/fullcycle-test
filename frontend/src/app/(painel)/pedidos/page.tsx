import type { Metadata } from "next";
import { OrdersWorkspace } from "@/features/orders/orders-workspace";
import "@/features/orders/orders.css";

export const metadata: Metadata = { title: "Pedidos" };

export default function OrdersPage() {
  return (
    <>
      <header className="workspace-header dashboard-overview-header">
        <div>
          <h1>Pedidos</h1>
          <p>Acompanhe os pedidos da loja e gerencie tickets de cancelamento e reembolso.</p>
        </div>
      </header>
      <OrdersWorkspace />
    </>
  );
}
