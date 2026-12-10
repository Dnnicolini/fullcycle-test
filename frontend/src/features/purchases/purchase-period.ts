import { getPurchaseSummary, type PurchaseFiltersInput } from "@/lib/api/client";

export type PurchasePeriod = "30d" | "90d" | "12m";

type CalendarRange = { start: Date; end: Date };
type PeriodFilters = { dateFrom: string; dateTo: string };

export type PurchaseTrendPoint = PeriodFilters & {
  label: string;
  grossCents: number;
  discountCents: number;
};

const dayMilliseconds = 24 * 60 * 60 * 1000;
const groupCount = 6;
const businessDayFormatter = new Intl.DateTimeFormat("en-CA", {
  timeZone: "America/Porto_Velho",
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

function rangeForCustomDates(filters: PurchaseFiltersInput, today: Date): CalendarRange {
  const suppliedStart = filters.dateFrom ? calendarDay(filters.dateFrom) : undefined;
  const end = filters.dateTo
    ? calendarDay(filters.dateTo)
    : new Date(Math.max(today.getTime(), suppliedStart?.getTime() ?? 0));

  return { start: suppliedStart ?? addDays(end, -29), end };
}

function groupByDays({ start, end }: CalendarRange): CalendarRange[] {
  const days = (end.getTime() - start.getTime()) / dayMilliseconds + 1;
  const count = Math.max(0, Math.min(groupCount, days));

  return Array.from({ length: count }, (_, index) => ({
    start: addDays(start, Math.floor(index * days / count)),
    end: addDays(start, Math.floor((index + 1) * days / count) - 1),
  }));
}

function groupByTwoMonths({ start, end }: CalendarRange): CalendarRange[] {
  return Array.from({ length: groupCount }, (_, index) => ({
    start: monthStart(start, index * 2),
    end: index === groupCount - 1 ? end : addDays(monthStart(start, (index + 1) * 2), -1),
  }));
}

export async function getPurchaseTrend(
  { period, ...filters }: PurchaseFiltersInput & { period: PurchasePeriod | null },
  signal: AbortSignal,
): Promise<PurchaseTrendPoint[]> {
  const today = businessDay(new Date());
  const end = filters.dateTo ? calendarDay(filters.dateTo) : today;
  const range = period ? rangeForPeriod(period, end) : rangeForCustomDates(filters, today);
  const groups = period === "12m" ? groupByTwoMonths(range) : groupByDays(range);
  const formatter = period === "12m" ? shortMonth : shortDay;

  return Promise.all(groups.map(async ({ start, end }) => {
    const dateFrom = isoDay(start);
    const dateTo = isoDay(end);
    const label = formatter.format(end).replace(/\.$/, "");
    const effectiveFrom = filters.dateFrom && filters.dateFrom > dateFrom ? filters.dateFrom : dateFrom;
    const effectiveTo = filters.dateTo && filters.dateTo < dateTo ? filters.dateTo : dateTo;

    if (effectiveFrom > effectiveTo) return { dateFrom, dateTo, label, grossCents: 0, discountCents: 0 };

    const summary = await getPurchaseSummary({ ...filters, dateFrom: effectiveFrom, dateTo: effectiveTo }, signal);
    return { dateFrom, dateTo, label, grossCents: summary.productTotalCents, discountCents: summary.discountTotalCents };
  }));
}
