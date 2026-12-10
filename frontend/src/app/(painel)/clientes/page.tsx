import type { Metadata } from "next";
import { BreakdownWorkspace } from "@/features/purchases/breakdown-workspace";

export const metadata: Metadata = { title: "Clientes" };

export default function CustomersPage() {
  return <BreakdownWorkspace groupBy="customer" />;
}
