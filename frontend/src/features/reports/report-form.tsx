"use client";

import { DownloadSimpleIcon } from "@phosphor-icons/react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { formatCount } from "@/features/purchases/format";
import { purchasePeriodFilters } from "@/features/purchases/purchase-period";
import { errorMessage, isUnauthorized } from "@/lib/api/client";
import { loadReport, reportTypes, type ReportType } from "./report-data";
import { downloadReport } from "./report-pdf";
import "./reports.css";

export function ReportForm() {
  const { onUnauthorized } = useDashboardControls();
  const [type, setType] = useState<ReportType>("orders");
  const [dates, setDates] = useState(() => purchasePeriodFilters("30d"));
  const [status, setStatus] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  const active = useRef<AbortController | null>(null);

  useEffect(() => () => active.current?.abort(), []);

  async function emit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (active.current) return;
    setStatus("");
    setError("");

    if (dates.dateFrom > dates.dateTo) {
      setError("A data inicial deve ser igual ou anterior à data final.");
      return;
    }

    const request = new AbortController();
    active.current = request;
    setPending(true);
    try {
      const data = await loadReport(type, dates, request.signal);
      if (request.signal.aborted) return;
      if (data.rows.length === 0) {
        setStatus("Nenhum registro encontrado no período selecionado.");
        return;
      }
      await downloadReport(type, dates, data, request.signal);
      const count = data.rows.length;
      setStatus(`PDF emitido com ${formatCount(count)} ${count === 1 ? "registro" : "registros"}.`);
    } catch (reason) {
      if (request.signal.aborted) return;
      if (isUnauthorized(reason)) {
        onUnauthorized();
      } else {
        setError(errorMessage(reason));
      }
    } finally {
      if (active.current === request) {
        active.current = null;
        if (!request.signal.aborted) setPending(false);
      }
    }
  }

  function changeDates(key: "dateFrom" | "dateTo", value: string) {
    setDates((current) => ({ ...current, [key]: value }));
    setStatus("");
    setError("");
  }

  function cancel() {
    active.current?.abort();
    active.current = null;
    setPending(false);
    setStatus("Emissão cancelada.");
  }

  return (
    <form className="report-form data-panel" aria-label="Emitir relatório" onSubmit={emit} aria-busy={pending}>
      <div className="report-fields">
        <div className="form-field">
          <label htmlFor="report-type">Tipo de relatório</label>
          <select id="report-type" value={type} disabled={pending} onChange={(event) => {
            const value = event.currentTarget.value;
            if (value === "orders" || value === "customer" || value === "product") setType(value);
            setStatus("");
            setError("");
          }}>
            {Object.entries(reportTypes).map(([value, report]) => <option key={value} value={value}>{report.label}</option>)}
          </select>
        </div>
        <div className="form-field">
          <label htmlFor="report-date-from">Data inicial</label>
          <input id="report-date-from" type="date" required value={dates.dateFrom} disabled={pending}
            onChange={(event) => changeDates("dateFrom", event.currentTarget.value)} />
        </div>
        <div className="form-field">
          <label htmlFor="report-date-to">Data final</label>
          <input id="report-date-to" type="date" required value={dates.dateTo} disabled={pending}
            onChange={(event) => changeDates("dateTo", event.currentTarget.value)} />
        </div>
      </div>
      <div className="report-actions">
        {pending && <button className="button button-outline" type="button" onClick={cancel}>Cancelar emissão</button>}
        <button className="button button-primary" type="submit" disabled={pending}>
          {pending ? <span className="loading-mark" aria-hidden="true" /> : <DownloadSimpleIcon aria-hidden="true" />}
          {pending ? "Emitindo…" : "Emitir PDF"}
        </button>
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}
      {status && <p className="report-status" role="status">{status}</p>}
    </form>
  );
}
