import type { PurchasePeriod } from "@/features/purchases/purchase-period";

const periods = [
  { value: "30d", label: "30 dias" },
  { value: "90d", label: "90 dias" },
  { value: "12m", label: "12 meses" },
] as const;

export function PeriodSelector({ period, onChange }: {
  period: PurchasePeriod;
  onChange: (value: PurchasePeriod) => void;
}) {
  return (
    <div className="period-options" role="group" aria-label="Período da análise">
      {periods.map(({ value, label }) => (
        <button key={value} type="button" aria-pressed={value === period} onClick={() => onChange(value)}>
          {label}
        </button>
      ))}
    </div>
  );
}
