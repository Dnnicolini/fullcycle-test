import { QueueIcon } from "@phosphor-icons/react";
import type { PurchaseQueueStatus } from "@/lib/api/client";
import { formatCount } from "./format";
import { PanelFeedback } from "./panel-feedback";
import type { QueryState } from "@/lib/query/use-remote-query";

export function PurchaseQueue({ data, onRetry }: {
  data: QueryState<PurchaseQueueStatus>;
  onRetry: () => void;
}) {
  const online = data.status === "success" && data.data.status === "online" ? data.data : null;

  return (
    <section className="queue-panel data-panel" aria-labelledby="queue-title">
      <header className="analytics-heading">
        <div>
          <p className="queue-integration"><QueueIcon size={18} aria-hidden="true" /> WooCommerce</p>
          <h2 id="queue-title">Fila de pedidos</h2>
        </div>
        {online && <span className="queue-online" role="status">RabbitMQ acessível</span>}
      </header>
      {data.status === "loading" && <PanelFeedback message="Consultando a fila…" loading />}
      {data.status === "error" && <PanelFeedback message="Não foi possível consultar a fila." onRetry={onRetry} />}
      {data.status === "success" && data.data.status === "offline" && (
        <PanelFeedback message="RabbitMQ indisponível." onRetry={onRetry} />
      )}
      {online && (
        <dl className="queue-counts">
          <div>
            <dt>Aguardando</dt>
            <dd>{formatCount(online.pending)}</dd>
          </div>
          <div data-has-failures={online.failed > 0}>
            <dt>Com falha</dt>
            <dd>{formatCount(online.failed)}</dd>
          </div>
        </dl>
      )}
    </section>
  );
}
