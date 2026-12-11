import { fetchPurchaseTrend, type PurchaseFiltersInput } from "@/lib/api/client";
import { APP_TIMEZONE } from "@/lib/config";

export type PurchasePeriod = "30d" | "90d" | "12m";

type CalendarRange = { start: Date; end: Date };
type PeriodFilters = { dateFrom: string; dateTo: string };

export type PurchaseTrendPoint = PeriodFilters & {
  label: string;
  grossCents: number;
  discountCents: number;
};

const dayMilliseconds = 24 * 60 * 60 * 1000;
const businessDayFormatter = new Intl.DateTimeFormat("en-CA", {
  timeZone: APP_TIMEZONE,
  calendar: "iso8601",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});
const shortDay = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC", day: "2-digit", month: "2-digit" });
const shortMonth = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC", month: "short" });

function isoDay(date: Date) {
  return date.toISOString().slice(0, 10);
}

function calendarDay(date: string) {
  return new Date(`${date}T00:00:00Z`);
}

function businessDay(now: Date) {
  const parts = Object.fromEntries(businessDayFormatter.formatToParts(now).map(({ type, value }) => [type, value]));
  return calendarDay(`${parts.year}-${parts.month}-${parts.day}`);
}

function addDays(day: Date, count: number) {
  return new Date(day.getTime() + count * dayMilliseconds);
}

function monthStart(day: Date, offset: number) {
  const result = new Date(day.getTime());
  result.setUTCDate(1);
  result.setUTCMonth(result.getUTCMonth() + offset);
  return result;
}

function rangeForPeriod(period: PurchasePeriod, end: Date): CalendarRange {
  const start = period === "12m" ? monthStart(end, -11) : addDays(end, period === "30d" ? -29 : -89);
  return { start, end };
}

export function purchasePeriodFilters(period: PurchasePeriod, now = new Date()): PeriodFilters {
  const { start, end } = rangeForPeriod(period, businessDay(now));
  return { dateFrom: isoDay(start), dateTo: isoDay(end) };
}

export function formatTrendLabel(dateTo: string, period: PurchasePeriod | null): string {
  const formatter = period === "12m" ? shortMonth : shortDay;
  return formatter.format(calendarDay(dateTo)).replace(/\.$/, "");
}

export async function getPurchaseTrend(
  { period, ...filters }: PurchaseFiltersInput & { period: PurchasePeriod | null },
  signal: AbortSignal,
): Promise<PurchaseTrendPoint[]> {
  const response = await fetchPurchaseTrend({ ...filters, period: period ?? "custom" }, signal);

  return response.points.map((point) => ({
    ...point,
    label: formatTrendLabel(point.dateTo, period),
  }));
}
