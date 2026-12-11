"use client";

import {
  ArrowClockwiseIcon, ChartBarIcon, CubeIcon, PlugsIcon, ReceiptIcon,
  ShoppingCartIcon, SignOutIcon, SquaresFourIcon, UsersIcon,
} from "@phosphor-icons/react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useCallback, useState, type ReactNode } from "react";
import { Brand } from "@/components/brand";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import { checkDashboardSession, errorMessage, isUnauthorized, logout } from "@/lib/api/client";
import { clearQueryCache, useRemoteQuery } from "@/lib/query/use-remote-query";
import { DashboardProvider, useDashboardControls } from "./dashboard-context";
import { DashboardSearch } from "./dashboard-search";

export { useDashboardControls } from "./dashboard-context";

const menu = [
  { href: "/", label: "Visão geral", icon: SquaresFourIcon },
  { href: "/transacoes", label: "Transações", icon: ReceiptIcon },
  { href: "/pedidos", label: "Pedidos", icon: ShoppingCartIcon },
  { href: "/clientes", label: "Clientes", icon: UsersIcon },
  { href: "/produtos", label: "Produtos", icon: CubeIcon },
  { href: "/relatorios", label: "Relatórios", icon: ChartBarIcon },
  { href: "/integracoes", label: "Integrações", icon: PlugsIcon },
];

function DashboardFrame({
  initialSessionVerified,
  children,
}: {
  initialSessionVerified: boolean;
  children: ReactNode;
}) {
  const pathname = usePathname();
  const router = useRouter();
  const { refresh, onUnauthorized, clearQuickReference, setQuickReferenceValue } = useDashboardControls();
  const [sessionRevision, setSessionRevision] = useState(0);
  const [signingOut, setSigningOut] = useState(false);
  const [signOutError, setSignOutError] = useState<string | null>(null);

  const clientSession = useRemoteQuery(
    "dashboard-session",
    checkDashboardSession,
    null,
    sessionRevision,
    onUnauthorized,
    { enabled: !initialSessionVerified, keepPreviousData: false },
  );

  const sessionReady = initialSessionVerified || clientSession.status === "success";

  function searchReference(reference: string) {
    setQuickReferenceValue(reference);
    router.push("/transacoes");
  }

  async function handleLogout() {
    if (signingOut) return;

    setSigningOut(true);
    setSignOutError(null);
    try {
      await logout();
      clearQueryCache();
      onUnauthorized();
    } catch (error) {
      if (isUnauthorized(error)) {
        clearQueryCache();
        onUnauthorized();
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
          {menu.map(({ href, label, icon: Icon }) => {
            const current = href === pathname;
            return (
              <Link key={href} href={href} aria-current={current ? "page" : undefined}
                className={current ? "sidebar-link sidebar-link-current" : "sidebar-link"}
                onClick={href === "/transacoes" && !current ? clearQuickReference : undefined}>
                <Icon aria-hidden="true" weight={current ? "fill" : "regular"} />
                <span>{label}</span>
              </Link>
            );
          })}
        </nav>
        <div className="sidebar-footer">
          <button type="button" className="sidebar-logout" onClick={handleLogout} disabled={signingOut}>
            <SignOutIcon aria-hidden="true" />
            {signingOut ? "Saindo…" : "Sair"}
          </button>
        </div>
      </aside>
      <div className="dashboard-shell">
        <header className="dashboard-topbar">
          <DashboardSearch onSearch={searchReference} />
          {pathname !== "/relatorios" && (
            <button type="button" className="button button-outline refresh-button" onClick={() => refresh()} aria-label="Atualizar">
              <ArrowClockwiseIcon aria-hidden="true" />
              <span>Atualizar</span>
            </button>
          )}
        </header>
        <main className="dashboard-main" id="main-content" tabIndex={-1}>
          {signOutError && <p className="form-error" role="alert">{signOutError}</p>}
          {!initialSessionVerified && clientSession.status === "loading" && (
            <div className="data-panel"><PanelFeedback message="Carregando painel…" loading /></div>
          )}
          {!initialSessionVerified && clientSession.status === "error" && (
            <div className="data-panel">
              <PanelFeedback message={clientSession.message} onRetry={() => setSessionRevision((value) => value + 1)} />
            </div>
          )}
          {sessionReady && children}
        </main>
      </div>
    </div>
  );
}

export function DashboardShell({
  initialSessionVerified = false,
  children,
}: {
  initialSessionVerified?: boolean;
  children: ReactNode;
}) {
  const router = useRouter();
  const onUnauthorized = useCallback(() => router.replace("/login"), [router]);

  return (
    <DashboardProvider onUnauthorized={onUnauthorized}>
      <DashboardFrame initialSessionVerified={initialSessionVerified}>{children}</DashboardFrame>
    </DashboardProvider>
  );
}
