import {
  ApiError, getPurchaseBreakdown, searchPurchases,
  type SearchResult,
} from "@/lib/api/client";
import { formatCents, formatCount, formatDate } from "@/features/purchases/format";

export type ReportType = "transactions" | "customer" | "product";
export type ReportDates = { dateFrom: string; dateTo: string };

type ReportColumn = { label: string; width: number | "*"; numeric?: boolean };
type Page<T> = { items: T[]; pagination: SearchResult["pagination"]; snapshotMaxId: number | null };

export type ReportData = { columns: ReportColumn[]; rows: string[][] };

export const reportTypes = {
  transactions: { label: "Transações", slug: "transacoes", title: "Relatório de transações" },
  customer: { label: "Clientes", slug: "clientes", title: "Relatório de clientes" },
  product: { label: "Produtos", slug: "produtos", title: "Relatório de produtos" },
} satisfies Record<ReportType, { label: string; slug: string; title: string }>;

const pageSize = 100;

async function collectPages<T extends { id: number }>(load: (page: number, maxId?: number) => Promise<Page<T>>) {
  const first = await load(1);
  const { totalPages, totalItems } = first.pagination;
  const maxId = first.snapshotMaxId ?? undefined;
  const items = [...first.items];
  const changed = () => new ApiError(409, "Os dados mudaram durante a emissão. Tente novamente.");

  for (let page = 2; page <= totalPages; page++) {
    const next = await load(page, maxId);
    if (next.pagination.page !== page || next.pagination.totalItems !== totalItems) throw changed();
    items.push(...next.items);
  }

  if (items.length !== totalItems || new Set(items.map(({ id }) => id)).size !== totalItems) throw changed();
  return items;
}

export async function loadReport(type: ReportType, dates: ReportDates, signal: AbortSignal): Promise<ReportData> {
  if (type === "transactions") {
    const purchases = await collectPages((page, maxId) => searchPurchases({
      ...dates,
      page,
      pageSize,
      ...(maxId !== undefined ? { maxId } : {}),
    }, signal));
    return {
      columns: [
        { label: "Referência", width: 79 },
        { label: "Cliente", width: "*" },
        { label: "Data", width: 60 },
        { label: "Itens", width: 33, numeric: true },
        { label: "Total", width: 70, numeric: true },
        { label: "Desconto", width: 70, numeric: true },
      ],
      rows: purchases.map((purchase) => [
        purchase.reference, purchase.customerName, formatDate(purchase.purchasedAt),
        formatCount(purchase.itemCount), formatCents(purchase.totalCents), formatCents(purchase.discountCents),
      ]),
    };
  }

  const groups = await collectPages((page, maxId) => getPurchaseBreakdown({
    ...dates,
    groupBy: type,
    page,
    pageSize,
    ...(maxId !== undefined ? { maxId } : {}),
  }, signal));
  return {
    columns: [
      { label: type === "customer" ? "Cliente" : "Produto", width: "*" },
      { label: "Compras", width: 61, numeric: true },
      { label: "Total", width: 93, numeric: true },
      { label: "Média", width: 93, numeric: true },
    ],
    rows: groups.map((group) => [
      group.name, formatCount(group.purchaseCount), formatCents(group.totalCents),
      group.averageCents === null ? "" : formatCents(group.averageCents),
    ]),
  };
}
