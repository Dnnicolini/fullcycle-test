"use client";

import { useState } from "react";
import { DetailDialog } from "@/components/detail-dialog";
import { useDashboardControls } from "@/features/dashboard/dashboard-context";
import { getPurchaseDetail } from "@/lib/api/client";
import { useRemoteQuery } from "@/lib/query/use-remote-query";
import { PanelFeedback } from "./panel-feedback";
import { PurchaseItems, PurchaseSummaryList } from "./purchase-detail-content";

export function PurchaseDetailModal({ purchaseId, onClose }: { purchaseId: number; onClose: () => void }) {
  const { onUnauthorized } = useDashboardControls();
  const [retry, setRetry] = useState(0);
  const detail = useRemoteQuery("purchases:detail", getPurchaseDetail, purchaseId, retry, onUnauthorized, { cache: false });

  return (
    <DetailDialog title={detail.status === "success" ? detail.data.reference : `Compra #${purchaseId}`} onClose={onClose}>
      {detail.status === "loading" && <PanelFeedback message="Carregando detalhes da compra…" loading />}
      {detail.status === "error" && <PanelFeedback message={detail.message} onRetry={() => setRetry((count) => count + 1)} />}
      {detail.status === "success" && (
        <div className="purchase-detail">
          <PurchaseSummaryList purchase={detail.data} />
          <section aria-labelledby="detail-items-heading">
            <h3 id="detail-items-heading">Itens do pedido</h3>
            <PurchaseItems detail={detail.data} />
          </section>
        </div>
      )}
    </DetailDialog>
  );
}
