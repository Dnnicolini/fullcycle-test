import { CaretDownIcon, MagnifyingGlassIcon } from "@phosphor-icons/react";
import { useState, type FormEvent } from "react";
import type { PurchaseFiltersInput } from "@/lib/api/client";
import { MAX_CENTS } from "@/lib/config";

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
  { key: "reference", apiField: "reference", label: "Referência", placeholder: "woo:12", icon: true },
  { key: "customerName", apiField: "customerName", label: "Nome do cliente" },
  { key: "customerEmail", apiField: "customerEmail", label: "E-mail do cliente", type: "email" },
  { key: "customerCpf", apiField: "customerCpf", label: "CPF do cliente", inputMode: "numeric", placeholder: "Só números" },
  { key: "dateFrom", apiField: "dateFrom", label: "Data inicial", type: "date" },
  { key: "dateTo", apiField: "dateTo", label: "Data final", type: "date" },
  { key: "minimum", apiField: "minTotalCents", label: "Valor mínimo", inputMode: "decimal", placeholder: "R$ 0,00" },
  { key: "maximum", apiField: "maxTotalCents", label: "Valor máximo", inputMode: "decimal", placeholder: "R$ 0,00" },
] as const satisfies readonly {
  key: keyof typeof emptyDraft;
  apiField: string;
  label: string;
  type?: "email" | "date";
  inputMode?: "numeric" | "decimal";
  icon?: true;
  placeholder?: string;
}[];

const advancedFields = fields.slice(2);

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

function isValidCpf(input: string): boolean {
  const trimmed = input.trim();
  if (!/^(?:\d{11}|\d{3}\.\d{3}\.\d{3}-\d{2})$/.test(trimmed)) return false;
  const digits = trimmed.replaceAll(".", "").replaceAll("-", "");
  if (digits === digits[0].repeat(11)) return false;

  for (let length = 9; length < 11; length++) {
    let sum = 0;
    for (let position = 0; position < length; position++) {
      sum += Number(digits[position]) * (length + 1 - position);
    }
    if (Number(digits[length]) !== ((sum * 10) % 11) % 10) return false;
  }

  return true;
}

export function PurchaseFilters({ initialFilters, customerLabel, serverErrors, onApply }: {
  initialFilters: PurchaseFiltersInput;
  customerLabel?: string;
  serverErrors?: Record<string, string>;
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
  const [advanced, setAdvanced] = useState(() => Boolean(
    initialFilters.customerEmail || initialFilters.customerCpf || initialFilters.dateFrom || initialFilters.dateTo ||
    initialFilters.minTotalCents !== undefined || initialFilters.maxTotalCents !== undefined,
  ));
  const activeCustomer = initialFilters.customerId;
  const hasAdvancedValues = advancedFields.some(({ key }) => draft[key] !== "");
  const expanded = advanced || advancedFields.some(({ apiField }) => Boolean(serverErrors?.[apiField]));

  function apply(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    const minimum = centsFromInput(draft.minimum);
    const maximum = centsFromInput(draft.maximum);

    if (draft.customerCpf.trim() !== "" && !isValidCpf(draft.customerCpf)) {
      setError("Informe um CPF válido.");
      return;
    }
    if (Number.isNaN(minimum) || Number.isNaN(maximum)) {
      setError("Informe valores em reais, com até duas casas decimais.");
      return;
    }
    if ((minimum !== undefined && minimum > MAX_CENTS) || (maximum !== undefined && maximum > MAX_CENTS)) {
      setError("O valor informado excede o limite permitido.");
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
      customerId: activeCustomer,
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
    setAdvanced(false);
    onApply({});
  }

  function renderField(field: typeof fields[number]) {
    const fieldError = serverErrors?.[field.apiField];
    const errorId = fieldError ? `filter-${field.key}-error` : undefined;
    return (
      <div className="form-field" key={field.key}>
        <label htmlFor={`filter-${field.key}`}>{field.label}</label>
        <div className={"icon" in field ? "input-with-icon" : undefined}>
          {"icon" in field && <MagnifyingGlassIcon aria-hidden="true" />}
          <input
            id={`filter-${field.key}`}
            type={"type" in field ? field.type : "text"}
            inputMode={"inputMode" in field ? field.inputMode : undefined}
            placeholder={"placeholder" in field ? field.placeholder : undefined}
            aria-invalid={fieldError ? true : undefined}
            aria-describedby={errorId}
            onInvalid={() => { if (advancedFields.includes(field)) setAdvanced(true); }}
            value={draft[field.key]}
            onChange={(event) => {
              const value = event.currentTarget.value;
              setDraft((current) => ({ ...current, [field.key]: value }));
            }}
          />
        </div>
        {fieldError && <span id={errorId} className="form-error" role="alert">{fieldError}</span>}
      </div>
    );
  }

  return (
    <form className="filter-panel data-panel" onSubmit={apply} aria-label="Filtros de pedidos" autoComplete="off">
      {activeCustomer !== undefined && (
        <div className="filter-customer">
          <p><strong>Cliente</strong> {customerLabel ?? `#${activeCustomer}`}</p>
          <button className="button button-plain" type="button" onClick={clear}>Limpar filtros</button>
        </div>
      )}
      <div className="filter-toolbar">
        {fields.slice(0, activeCustomer === undefined ? 2 : 1).map(renderField)}
        <div className="filter-actions">
          <button className="button button-plain filter-toggle" type="button" aria-expanded={expanded}
            aria-controls="filter-advanced" onClick={() => setAdvanced(!expanded)}>
            <CaretDownIcon aria-hidden="true" /> Mais filtros{hasAdvancedValues ? " ativos" : ""}
          </button>
          <button className="button button-primary" type="submit">
            <MagnifyingGlassIcon aria-hidden="true" /> Aplicar filtros
          </button>
        </div>
      </div>
      <div id="filter-advanced" hidden={!expanded}>
        <div className="filter-grid">{advancedFields.map(renderField)}</div>
      </div>
      {activeCustomer === undefined && (draft.reference || draft.customerName || hasAdvancedValues) && (
        <button className="button button-plain filter-clear" type="button" onClick={clear}>Limpar filtros</button>
      )}
      {error && <p className="form-error" role="alert">{error}</p>}
    </form>
  );
}
