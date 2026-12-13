import { useState, type CSSProperties } from "react";
import { formatCents } from "./format";
import { PanelFeedback } from "./panel-feedback";
import type { PurchaseTrendPoint } from "./purchase-period";
import type { QueryState } from "@/lib/query/use-remote-query";

const axisDivisions = 4;
const axisCurrency = new Intl.NumberFormat("pt-BR", {
  style: "currency",
  currency: "BRL",
  notation: "compact",
  maximumFractionDigits: 1,
});
const dateLabel = new Intl.DateTimeFormat("pt-BR", { timeZone: "UTC", dateStyle: "short" });

function barHeight(amount: number, maximum: number): CSSProperties & { "--bar-height": string } {
  return { "--bar-height": `${(amount / maximum) * 100}%` };
}

function formatIntervalDate(date: string) {
  return dateLabel.format(new Date(`${date}T00:00:00Z`));
}

function formatInterval({ dateFrom, dateTo }: PurchaseTrendPoint) {
  const end = formatIntervalDate(dateTo);
  return dateFrom === dateTo ? end : `${formatIntervalDate(dateFrom)} a ${end}`;
}

function TrendChart({ points }: { points: PurchaseTrendPoint[] }) {
  const [selectedStart, setSelectedStart] = useState<string>();
  const selected = points.find(({ dateFrom }) => dateFrom === selectedStart)
    ?? points.findLast(({ grossCents, discountCents }) => grossCents > 0 || discountCents > 0)
    ?? points[points.length - 1];
  const highest = Math.max(0, ...points.map(({ grossCents, discountCents }) => Math.max(grossCents, discountCents)));
  const step = Math.max(100, Math.ceil(highest / axisDivisions / 100) * 100);
  const maximum = step * axisDivisions;
  const ticks = Array.from({ length: axisDivisions + 1 }, (_, index) => maximum - index * step);

  return (
    <>
      <div className="trend-chart">
        <div className="trend-scale" aria-hidden="true">
          {ticks.map((tick) => <span key={tick}>{axisCurrency.format(tick / 100)}</span>)}
        </div>
        <div className="trend-plot">
          <div className="trend-gridlines" aria-hidden="true">
            {ticks.map((tick) => <span key={tick} />)}
          </div>
          <div className="trend-bars" role="group" aria-label="Intervalos do gráfico">
            {points.map((point) => (
              <button
                className="trend-group"
                type="button"
                key={point.dateFrom}
                aria-label={formatInterval(point)}
                aria-pressed={selected === point}
                onClick={() => setSelectedStart(point.dateFrom)}
              >
                <span className="trend-columns" aria-hidden="true">
                  <span className="trend-bar trend-bar-gross" style={barHeight(point.grossCents, maximum)} />
                  <span className="trend-bar trend-bar-discount" style={barHeight(point.discountCents, maximum)} />
                </span>
                <span className="trend-label" aria-hidden="true">{point.label}</span>
              </button>
            ))}
          </div>
        </div>
      </div>
      <dl className="trend-selection" aria-label="Intervalo selecionado" aria-live="polite" aria-atomic="true">
        <div>
          <dt>Intervalo selecionado</dt>
          <dd>{formatInterval(selected)}</dd>
        </div>
        <div>
          <dt>Valor bruto</dt>
          <dd>{formatCents(selected.grossCents)}</dd>
        </div>
        <div>
          <dt>Descontos</dt>
          <dd>{formatCents(selected.discountCents)}</dd>
        </div>
      </dl>
      <div className="sr-only">
        <table>
          <caption>Valor bruto dos produtos e descontos por intervalo</caption>
          <thead>
            <tr>
              <th scope="col">Intervalo</th>
              <th scope="col">Valor bruto dos produtos</th>
              <th scope="col">Descontos</th>
            </tr>
          </thead>
          <tbody>
            {points.map((point) => (
              <tr key={point.dateFrom}>
                <th scope="row">{formatInterval(point)}</th>
                <td>{formatCents(point.grossCents)}</td>
                <td>{formatCents(point.discountCents)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}

export function PurchaseTrend({ data, onRetry }: { data: QueryState<PurchaseTrendPoint[]>; onRetry: () => void }) {
  return (
    <section className="trend-panel data-panel" aria-labelledby="trend-title">
      <header className="analytics-heading">
        <div>
          <h2 id="trend-title">Evolução das compras</h2>
          <p>Valor bruto dos produtos e descontos por intervalo.</p>
        </div>
        <div className="chart-legend" aria-hidden="true">
          <span><i className="legend-gross" /> Valor bruto</span>
          <span><i className="legend-discount" /> Descontos</span>
        </div>
      </header>
      {data.status === "loading" && <PanelFeedback message="Carregando evolução do período…" loading />}
      {data.status === "error" && <PanelFeedback message={data.message} onRetry={onRetry} />}
      {data.status === "success" && (data.data.length
        ? <TrendChart points={data.data} />
        : <PanelFeedback message="Nenhum intervalo corresponde às datas informadas." />)}
    </section>
  );
}
