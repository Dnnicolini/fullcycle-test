import type { Metadata } from "next";
import { BreakdownWorkspace } from "@/features/purchases/breakdown-workspace";

export const metadata: Metadata = { title: "Produtos" };

export default function ProductsPage() {
  return <BreakdownWorkspace groupBy="product" />;
}
