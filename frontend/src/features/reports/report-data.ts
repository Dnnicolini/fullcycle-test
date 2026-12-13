import { getPurchaseReport, type ReportRequest } from "@/lib/api/client";
import { formatCents, formatCount, formatDate } from "@/features/purchases/format";

export type ReportType = ReportRequest["report"];
export type ReportDates = { dateFrom: string; dateTo: string };

type ReportColumn = { label: string; width: number | "*"; numeric?: boolean };

export type ReportData = { columns: ReportColumn[]; rows: string[][] };

export const reportTypes = {
  orders: { label: "Pedidos confirmados", slug: "pedidos", title: "Relatório de pedidos confirmados" },
  customer: { label: "Clientes", slug: "clientes", title: "Relatório de clientes" },
  product: { label: "Produtos", slug: "produtos", title: "Relatório de produtos" },
} satisfies Record<ReportType, { label: string; slug: string; title: string }>;

export async function loadReport(type: ReportType, dates: ReportDates, signal: AbortSignal): Promise<ReportData> {
  const result = await getPurchaseReport({ ...dates, report: type }, signal);
  if (result.report === "orders") {
    return {
      columns: [
        { label: "Referência", width: 79 },
        { label: "Cliente", width: "*" },
        { label: "Data", width: 60 },
        { label: "Itens", width: 33, numeric: true },
        { label: "Total", width: 70, numeric: true },
        { label: "Desconto", width: 70, numeric: true },
      ],
      rows: result.items.map((purchase) => [
        purchase.reference, purchase.customerName, formatDate(purchase.purchasedAt),
        formatCount(purchase.itemCount), formatCents(purchase.totalCents), formatCents(purchase.discountCents),
      ]),
    };
  }

  return {
    columns: [
      { label: result.report === "customer" ? "Cliente" : "Produto", width: "*" },
      { label: "Compras", width: 61, numeric: true },
      { label: "Total", width: 93, numeric: true },
      { label: "Média", width: 93, numeric: true },
    ],
    rows: result.items.map((group) => [
      group.name, formatCount(group.purchaseCount), formatCents(group.totalCents),
      group.averageCents === null ? "" : formatCents(group.averageCents),
    ]),
  };
}
