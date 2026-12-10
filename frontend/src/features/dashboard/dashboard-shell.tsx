"use client";

import {
  ArrowClockwiseIcon, ChartBarIcon, CubeIcon, MagnifyingGlassIcon, PlugsIcon, ReceiptIcon,
  SignOutIcon, SquaresFourIcon, UsersIcon,
} from "@phosphor-icons/react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useRef, useState, type FormEvent, type ReactNode } from "react";
import { Brand } from "@/components/brand";
import { PanelFeedback } from "@/features/purchases/panel-feedback";
import { useRemoteQuery } from "@/features/purchases/use-remote-query";
import { checkDashboardSession, errorMessage, isUnauthorized, logout } from "@/lib/api/client";

const menu = [
  { href: "/", label: "Visão geral", icon: SquaresFourIcon },
  { href: "/transacoes", label: "Transações", icon: ReceiptIcon },
  { href: "/clientes", label: "Clientes", icon: UsersIcon },
  { href: "/produtos", label: "Produtos", icon: CubeIcon },
  { href: "/relatorios", label: "Relatórios", icon: ChartBarIcon },
  { href: "/integracoes", label: "Integrações", icon: PlugsIcon },
];

type DashboardControls = {
  revision: number;
  refresh: () => void;
  onUnauthorized: () => void;
  clearQuickReference: () => void;
  quickReference: { value: string; key: number } | null;
};

const DashboardContext = createContext<DashboardControls | null>(null);

export function useDashboardControls() {
  const controls = useContext(DashboardContext);
  if (!controls) throw new Error("Esta tela deve ser exibida dentro do painel.");
  return controls;
}

function DashboardSearch({ onSearch }: { onSearch: (reference: string) => void }) {
  const field = useRef<HTMLInputElement>(null);

  useEffect(() => {
    function focusSearch(event: KeyboardEvent) {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        field.current?.focus();
      }
    }
    window.addEventListener("keydown", focusSearch);
    return () => window.removeEventListener("keydown", focusSearch);
  }, []);

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSearch(field.current?.value.trim() ?? "");
  }

  return (
    <form className="dashboard-search" role="search" onSubmit={submit}>
      <button type="submit" aria-label="Buscar transação"><MagnifyingGlassIcon aria-hidden="true" /></button>
      <input ref={field} aria-label="Buscar transação por referência" placeholder="Buscar por referência..." maxLength={120} autoComplete="off" />
      <kbd aria-hidden="true">Ctrl K</kbd>
    </form>
  );
}

export function DashboardShell({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const [revision, setRevision] = useState(0);
  const [sessionRevision, setSessionRevision] = useState(0);
  const [quickReference, setQuickReference] = useState<DashboardControls["quickReference"]>(null);
  const [signingOut, setSigningOut] = useState(false);
  const [signOutError, setSignOutError] = useState<string | null>(null);
  const onUnauthorized = useCallback(() => router.replace("/login"), [router]);
  const refresh = useCallback(() => setRevision((value) => value + 1), []);
  const clearQuickReference = useCallback(() => setQuickReference(null), []);
  const session = useRemoteQuery(checkDashboardSession, null, sessionRevision, onUnauthorized);

  function searchReference(reference: string) {
    setQuickReference((current) => ({ value: reference, key: (current?.key ?? 0) + 1 }));
    router.push("/transacoes");
  }

  async function handleLogout() {
    if (signingOut) return;

    setSigningOut(true);
    setSignOutError(null);
    try {
      await logout();
      onUnauthorized();
    } catch (error) {
      if (isUnauthorized(error)) {
        onUnauthorized();
        return;
      }

      setSignOutError(errorMessage(error));
      setSigningOut(false);
    }
  }

  return (
    <DashboardContext value={{ revision, refresh, onUnauthorized, quickReference, clearQuickReference }}>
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
              <button type="button" className="button button-outline refresh-button" onClick={refresh} aria-label="Atualizar">
                <ArrowClockwiseIcon aria-hidden="true" />
                <span>Atualizar</span>
              </button>
            )}
          </header>
          <main className="dashboard-main" id="main-content" tabIndex={-1}>
            {signOutError && <p className="form-error" role="alert">{signOutError}</p>}
            {session.status === "loading" && <div className="data-panel"><PanelFeedback message="Carregando painel…" loading /></div>}
            {session.status === "error" && (
              <div className="data-panel">
                <PanelFeedback message={session.message} onRetry={() => setSessionRevision((value) => value + 1)} />
              </div>
            )}
            {session.status === "success" && children}
          </main>
        </div>
      </div>
    </DashboardContext>
  );
}
