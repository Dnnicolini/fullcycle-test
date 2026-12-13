"use client";

import { useMemo, useState } from "react";
import { CheckCircleIcon, GearSixIcon, GraphIcon, StackIcon, type Icon } from "@phosphor-icons/react";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { formatCount } from "@/features/purchases/format";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import { useRemoteQuery, type QueryState } from "@/lib/query/use-remote-query";
import { getIntegrationStatus, getPurchaseQueueStatus, type IntegrationStatus, type PurchaseQueueStatus } from "@/lib/api/client";
import { APP_TIMEZONE } from "@/lib/config";
import "./integrations.css";

const activityTime = new Intl.DateTimeFormat("pt-BR", {
  dateStyle: "short",
  timeStyle: "short",
  timeZone: APP_TIMEZONE,
});

const webhookOutcomes = {
  queued: { label: "Aceito na fila", tone: "positive" },
  ignored: { label: "Pedido ignorado", tone: "neutral" },
  invalid_order: { label: "Pedido inválido", tone: "warning" },
  publish_failed: { label: "Falha ao publicar", tone: "error" },
} satisfies Record<NonNullable<IntegrationStatus["webhook"]["lastDelivery"]>["outcome"], { label: string; tone: string }>;

const workerOutcomes = {
  created: "Compra registrada",
  duplicate: "Compra já registrada",
  cancelled: "Compra cancelada",
} satisfies Record<NonNullable<IntegrationStatus["worker"]["lastProcessing"]>["outcome"], string>;

function IntegrationTitle({ id, title, subtitle, icon: Icon }: {
  id: string;
  title: string;
  subtitle?: string;
  icon: Icon;
}) {
  return (
    <div className="integration-title">
      <span className="integration-icon"><Icon aria-hidden="true" /></span>
      <div>
        <h2 id={id}>{title}</h2>
        {subtitle && <p>{subtitle}</p>}
      </div>
    </div>
  );
}

function ActivityTime({ occurredAt }: { occurredAt: string }) {
  return <time dateTime={occurredAt}>{activityTime.format(new Date(occurredAt))}</time>;
}

function WebhookPanel({ activity, onRetry }: { activity: QueryState<IntegrationStatus>; onRetry: () => void }) {
  const webhook = activity.status === "success" ? activity.data.webhook : null;
  const delivery = webhook?.status === "observed" ? webhook.lastDelivery : null;
  const outcome = delivery && webhookOutcomes[delivery.outcome];

  return (
    <section className="integration-panel data-panel" aria-labelledby="webhook-title">
      <header className="integration-panel-header">
        <IntegrationTitle id="webhook-title" title="Webhook do WooCommerce" subtitle="Último contato autenticado" icon={GraphIcon} />
        {outcome && <span className="integration-signal" data-tone={outcome.tone} role="status">{outcome.label}</span>}
      </header>
      <div className="integration-panel-body">
        {activity.status === "loading" && <PanelFeedback message="Consultando o webhook…" loading />}
        {(activity.status === "error" || webhook?.status === "unavailable") && (
          <PanelFeedback message="Não foi possível consultar o webhook." onRetry={onRetry} />
        )}
        {webhook?.status === "observed" && (delivery ? (
          <dl className="webhook-contact">
            <dt>Recebido em</dt>
            <dd><ActivityTime occurredAt={delivery.occurredAt} /></dd>
          </dl>
        ) : <p className="integration-note" role="status">Nenhum contato registrado.</p>)}
        <code className="webhook-path">POST /api/webhooks/woocommerce</code>
      </div>
    </section>
  );
}

function QueuePanel({ queue, onRetry }: { queue: QueryState<PurchaseQueueStatus>; onRetry: () => void }) {
  const status = queue.status === "success" ? queue.data : null;

  return (
    <section className="integration-panel data-panel" aria-labelledby="integration-queue-title">
      <header className="integration-panel-header">
        <IntegrationTitle id="integration-queue-title" title="Fila de pedidos" icon={StackIcon} />
        {status?.status === "online" && <span className="integration-signal" data-tone="positive" role="status">RabbitMQ acessível</span>}
      </header>
      <div className="integration-panel-body">
        {queue.status === "loading" && <PanelFeedback message="Consultando a fila…" loading />}
        {queue.status === "error" && <PanelFeedback message="Não foi possível consultar a fila." onRetry={onRetry} />}
        {status?.status === "offline" && <PanelFeedback message="RabbitMQ indisponível." onRetry={onRetry} />}
        {status?.status === "online" && (
          <dl className="queue-counts integration-counts">
            <div>
              <dt>Aguardando</dt>
              <dd>{formatCount(status.pending)}</dd>
            </div>
            <div data-has-failures={status.failed > 0}>
              <dt>Com falha</dt>
              <dd>{formatCount(status.failed)}</dd>
            </div>
          </dl>
        )}
      </div>
    </section>
  );
}

function ProcessingPanel({ activity, onRetry }: { activity: QueryState<IntegrationStatus>; onRetry: () => void }) {
  const worker = activity.status === "success" ? activity.data.worker : null;
  const processing = worker?.status === "observed" ? worker.lastProcessing : null;

  return (
    <section className="integration-processing data-panel" aria-labelledby="processing-title">
      <IntegrationTitle id="processing-title" title="Último processamento" icon={GearSixIcon} />
      {activity.status === "loading" && <p className="integration-note" role="status">Consultando o processamento…</p>}
      {(activity.status === "error" || worker?.status === "unavailable") && (
        <PanelFeedback message="Não foi possível consultar o processamento." onRetry={onRetry} />
      )}
      {worker?.status === "observed" && (processing ? (
        <div className="processing-result">
          <span><CheckCircleIcon aria-hidden="true" />{workerOutcomes[processing.outcome]}</span>
          <ActivityTime occurredAt={processing.occurredAt} />
        </div>
      ) : <p className="integration-note" role="status">Nenhum processamento registrado.</p>)}
    </section>
  );
}

export function IntegrationsWorkspace() {
  const { revisions, onUnauthorized } = useDashboardControls();
  const [activityRetries, setActivityRetries] = useState(0);
  const [queueRetries, setQueueRetries] = useState(0);
  const queueInput = useMemo(
    () => (revisions.queue > 0 || queueRetries > 0 ? { fresh: true } : null),
    [revisions.queue, queueRetries],
  );
  const activity = useRemoteQuery("integrations:activity", getIntegrationStatus, null, revisions.integrations + activityRetries, onUnauthorized);
  const queue = useRemoteQuery("queue:status", getPurchaseQueueStatus, queueInput, revisions.queue + queueRetries, onUnauthorized);
  const retryActivity = () => setActivityRetries((count) => count + 1);

  return (
    <div className="integration-grid">
      <WebhookPanel activity={activity} onRetry={retryActivity} />
      <QueuePanel queue={queue} onRetry={() => setQueueRetries((count) => count + 1)} />
      <ProcessingPanel activity={activity} onRetry={retryActivity} />
    </div>
  );
}
