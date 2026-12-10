"use client";

import { ArrowClockwiseIcon, ChartBarIcon, SignOutIcon } from "@phosphor-icons/react";
import { useRouter } from "next/navigation";
import { useCallback, useMemo, useState } from "react";
import { Brand } from "@/components/brand";
import {
  errorMessage,
  getPurchaseBreakdown,
  getPurchaseSummary,
  isUnauthorized,
  logout,
  searchPurchases,
  type BreakdownGroup,
  type PurchaseFiltersInput,
} from "@/lib/api/client";
import { PurchaseFilters } from "./purchase-filters";
import { PurchaseOverview } from "./purchase-overview";
import { PurchasesTable } from "./purchases-table";
import { useRemoteQuery } from "./use-remote-query";

export function DashboardWorkspace() {
  const router = useRouter();
  const [filters, setFilters] = useState<PurchaseFiltersInput>({});
  const [page, setPage] = useState(1);
  const [groupBy, setGroupBy] = useState<BreakdownGroup>("customer");
  const [groupPage, setGroupPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [signingOut, setSigningOut] = useState(false);
  const [signOutError, setSignOutError] = useState<string | null>(null);

  const redirectToLogin = useCallback(() => router.replace("/login"), [router]);
  const search = useMemo(() => ({ ...filters, page, pageSize: 10 }), [filters, page]);
  const breakdown = useMemo(
    () => ({ ...filters, groupBy, page: groupPage, pageSize: 4 }),
    [filters, groupBy, groupPage],
  );
  const summaryResult = useRemoteQuery(getPurchaseSummary, filters, revision, redirectToLogin);
  const breakdownResult = useRemoteQuery(getPurchaseBreakdown, breakdown, revision, redirectToLogin);
  const purchasesResult = useRemoteQuery(searchPurchases, search, revision, redirectToLogin);

  function refresh() {
    setRevision((current) => current + 1);
  }

  function applyFilters(next: PurchaseFiltersInput) {
    setFilters(next);
    setPage(1);
    setGroupPage(1);
  }

  function selectGroup(next: BreakdownGroup) {
    if (next === groupBy) return;
    setGroupBy(next);
    setGroupPage(1);
  }

  async function handleLogout() {
    if (signingOut) return;

    setSigningOut(true);
    setSignOutError(null);
    try {
      await logout();
      redirectToLogin();
    } catch (error) {
      if (isUnauthorized(error)) {
        redirectToLogin();
        return;
      }

      setSignOutError(errorMessage(error));
      setSigningOut(false);
    }
  }

  return (
    <div className="dashboard">
      <a className="skip-link" href="#main-content">Pular para o conteúdo</a>
      <aside className="sidebar" aria-label="Menu do painel">
        <Brand />
        <nav className="sidebar-nav" aria-label="Navegação principal">
          <a href="#main-content" aria-current="page" className="sidebar-link">
            <ChartBarIcon aria-hidden="true" weight="fill" />
            Compras
          </a>
        </nav>
        <button type="button" className="sidebar-logout" onClick={handleLogout} disabled={signingOut}>
          <SignOutIcon aria-hidden="true" />
          {signingOut ? "Saindo…" : "Sair"}
        </button>
      </aside>
      <main className="dashboard-main" id="main-content" tabIndex={-1}>
        <header className="workspace-header">
          <div>
            <h1>Compras</h1>
            <p>Acompanhe vendas e consulte transações.</p>
          </div>
          <button type="button" className="button button-outline" onClick={refresh}>
            <ArrowClockwiseIcon aria-hidden="true" />
            Atualizar
          </button>
        </header>
        {signOutError && <p className="form-error" role="alert">{signOutError}</p>}
        <PurchaseOverview
          summary={summaryResult}
          breakdown={breakdownResult}
          groupBy={groupBy}
          onGroupChange={selectGroup}
          onPageChange={setGroupPage}
          onRetry={refresh}
        />
        <section className="transactions" aria-labelledby="transactions-title">
          <h2 id="transactions-title">Transações</h2>
          <PurchaseFilters onApply={applyFilters} />
          <PurchasesTable data={purchasesResult} onPageChange={setPage} onRetry={refresh} />
        </section>
      </main>
    </div>
  );
}
