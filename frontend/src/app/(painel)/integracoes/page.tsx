import type { Metadata } from "next";
import { IntegrationsWorkspace } from "@/features/integrations/integrations-workspace";

export const metadata: Metadata = { title: "Integrações" };

export default function IntegrationsPage() {
  return (
    <>
      <header className="workspace-header dashboard-overview-header">
        <div>
          <h1>Integrações</h1>
          <p>Acompanhe a entrega do WooCommerce e o processamento da fila.</p>
        </div>
      </header>
      <IntegrationsWorkspace />
    </>
  );
}
