const moneyFormatter = new Intl.NumberFormat("pt-BR", { style: "currency", currency: "BRL" });
const numberFormatter = new Intl.NumberFormat("pt-BR");
const dateFormatter = new Intl.DateTimeFormat("pt-BR", { timeZone: "America/Porto_Velho" });

export function formatCents(cents: number) {
  return moneyFormatter.format(cents / 100);
}

export function formatCount(count: number) {
  return numberFormatter.format(count);
}

export function formatDate(date: string) {
  return dateFormatter.format(new Date(date));
}
