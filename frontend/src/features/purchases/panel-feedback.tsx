import { ArrowClockwiseIcon } from "@phosphor-icons/react";

export function PanelFeedback({
  message,
  onRetry,
  loading = false,
}: {
  message: string;
  onRetry?: () => void;
  loading?: boolean;
}) {
  return (
    <div className="panel-feedback" role={onRetry ? "alert" : "status"}>
      {loading && <span className="loading-mark" aria-hidden="true" />}
      <span>{message}</span>
      {onRetry && (
        <button className="button button-outline" type="button" onClick={onRetry}>
          <ArrowClockwiseIcon aria-hidden="true" />
          Tentar novamente
        </button>
      )}
    </div>
  );
}
