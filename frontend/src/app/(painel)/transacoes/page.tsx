import type { Metadata } from "next";
import { TransactionsWorkspace } from "@/features/purchases/transactions-workspace";

export const metadata: Metadata = { title: "Transações" };

export default function TransactionsPage() {
  return <TransactionsWorkspace />;
}
