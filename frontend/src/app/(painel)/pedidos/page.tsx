import type { Metadata } from "next";
import { OrdersWorkspace } from "@/features/orders/orders-workspace";
import "@/features/orders/orders.css";

export const metadata: Metadata = { title: "Pedidos" };

export default function OrdersPage() {
  return <OrdersWorkspace />;
}
