import { APP_TIMEZONE } from "@/lib/config";

const moneyFormatter = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
const numberFormatter = new Intl.NumberFormat("pt-BR");
const dateFormatter = new Intl.DateTimeFormat("pt-BR", { timeZone: APP_TIMEZONE });
const dateTimeFormatter = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short", timeStyle: "short", timeZone: APP_TIMEZONE,
});

export function formatCents(cents: number) {
  return moneyFormatter.format(cents / 100);
}

export function formatCount(count: number) {
  return numberFormatter.format(count);
}

export function formatDate(date: string) {
  return dateFormatter.format(new Date(date));
}

export function formatDateTime(date: string) {
  return dateTimeFormatter.format(new Date(date));
}
