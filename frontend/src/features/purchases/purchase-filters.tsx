import { FunnelSimpleIcon, MagnifyingGlassIcon } from "@phosphor-icons/react";
import { useState, type FormEvent } from "react";
import type { PurchaseFiltersInput } from "@/lib/api/client";

const emptyDraft = {
  reference: "",
  customerName: "",
  customerEmail: "",
  customerCpf: "",
  dateFrom: "",
  dateTo: "",
  minimum: "",
  maximum: "",
};

const fields = [
  { key: "reference", label: "Referência", placeholder: "woo:12", icon: true },
  { key: "customerName", label: "Nome do cliente" },
  { key: "customerEmail", label: "E-mail do cliente", type: "email" },
  { key: "customerCpf", label: "CPF do cliente", inputMode: "numeric", placeholder: "Somente números" },
  { key: "dateFrom", label: "Data inicial", type: "date" },
  { key: "dateTo", label: "Data final", type: "date" },
  { key: "minimum", label: "Valor mínimo", inputMode: "decimal", placeholder: "R$ 0,00" },
  { key: "maximum", label: "Valor máximo", inputMode: "decimal", placeholder: "R$ 0,00" },
] as const satisfies readonly {
  key: keyof typeof emptyDraft;
  label: string;
  type?: "email" | "date";
  inputMode?: "numeric" | "decimal";
  icon?: true;
  placeholder?: string;
}[];

function centsFromInput(input: string) {
  const value = input.trim();
  if (value === "") return undefined;

  const grouped = /^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(value);
  const decimal = grouped ? value.replaceAll(".", "").replace(",", ".") : value.replace(",", ".");

  if (!/^\d+(?:\.\d{1,2})?$/.test(decimal)) return Number.NaN;

  const [units, fraction = ""] = decimal.split(".");
  const cents = Number(units) * 100 + Number(fraction.padEnd(2, "0"));
  return Number.isSafeInteger(cents) ? cents : Number.NaN;
}

function amountInReais(cents?: number) {
  return cents === undefined ? "" : (cents / 100).toFixed(2).replace(".", ",");
}

export function PurchaseFilters({ initialFilters, onApply }: {
  initialFilters: PurchaseFiltersInput;
  onApply: (filters: PurchaseFiltersInput) => void;
}) {
  const [draft, setDraft] = useState(() => ({
    reference: initialFilters.reference ?? "",
    customerName: initialFilters.customerName ?? "",
    customerEmail: initialFilters.customerEmail ?? "",
    customerCpf: initialFilters.customerCpf ?? "",
    dateFrom: initialFilters.dateFrom ?? "",
    dateTo: initialFilters.dateTo ?? "",
    minimum: amountInReais(initialFilters.minTotalCents),
    maximum: amountInReais(initialFilters.maxTotalCents),
  }));
  const [error, setError] = useState<string | null>(null);

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    const minimum = centsFromInput(draft.minimum);
    const maximum = centsFromInput(draft.maximum);

    if (Number.isNaN(minimum) || Number.isNaN(maximum)) {
      setError("Informe valores em reais, com até duas casas decimais.");
      return;
    }
    if (minimum !== undefined && maximum !== undefined && minimum > maximum) {
      setError("O valor mínimo precisa ser menor ou igual ao valor máximo.");
      return;
    }
    if (draft.dateFrom && draft.dateTo && draft.dateFrom > draft.dateTo) {
      setError("A data inicial precisa ser anterior ou igual à data final.");
      return;
    }

    setError(null);
    onApply({
      reference: draft.reference.trim() || undefined,
      customerName: draft.customerName.trim() || undefined,
      customerEmail: draft.customerEmail.trim() || undefined,
      customerCpf: draft.customerCpf.trim() || undefined,
      dateFrom: draft.dateFrom || undefined,
      dateTo: draft.dateTo || undefined,
      minTotalCents: minimum,
      maxTotalCents: maximum,
    });
  }

  function clear() {
    setDraft(emptyDraft);
    setError(null);
    onApply({});
  }

  return (
    <form className="filter-panel data-panel" onSubmit={apply} aria-label="Filtros de compras" autoComplete="off">
      <div className="filter-grid">
        {fields.map((field) => (
          <div className="form-field" key={field.key}>
            <label htmlFor={`filter-${field.key}`}>{field.label}</label>
            <div className={"icon" in field ? "input-with-icon" : undefined}>
              {"icon" in field && <MagnifyingGlassIcon aria-hidden="true" />}
              <input
                id={`filter-${field.key}`}
                type={"type" in field ? field.type : "text"}
                inputMode={"inputMode" in field ? field.inputMode : undefined}
                placeholder={"placeholder" in field ? field.placeholder : undefined}
                value={draft[field.key]}
                onChange={(event) => {
                  const value = event.currentTarget.value;
                  setDraft((current) => ({ ...current, [field.key]: value }));
                }}
              />
            </div>
          </div>
        ))}
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}
      <div className="filter-actions">
        <button className="button button-plain" type="button" onClick={clear}>Limpar filtros</button>
        <button className="button button-primary" type="submit">
          <FunnelSimpleIcon aria-hidden="true" />
          Aplicar filtros
        </button>
      </div>
    </form>
  );
}
