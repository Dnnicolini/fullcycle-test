"use client";

import { createContext, useCallback, useContext, useState, type ReactNode } from "react";
import type { PurchaseFiltersInput } from "@/lib/api/client";
import { clearQueryCache } from "@/lib/query/use-remote-query";

export type RefreshScope = "purchases" | "queue" | "integrations" | "orders";

type ScopedRevisions = Record<RefreshScope, number>;

type QuickFilters = {
  filters: PurchaseFiltersInput;
  customerLabel?: string;
  key: number;
};

type DashboardControls = {
  revisions: ScopedRevisions;
  refresh: (scope?: RefreshScope) => void;
  onUnauthorized: () => void;
  clearQuickReference: () => void;
  setQuickReferenceValue: (reference: string) => void;
  setQuickFilters: (filters: PurchaseFiltersInput, customerLabel?: string) => void;
  quickFilters: QuickFilters | null;
};

const DashboardContext = createContext<DashboardControls | null>(null);

export function useDashboardControls() {
  const controls = useContext(DashboardContext);
  if (!controls) throw new Error("Esta tela deve ser exibida dentro do painel.");
  return controls;
}

export function DashboardProvider({
  onUnauthorized,
  children,
}: {
  onUnauthorized: () => void;
  children: ReactNode;
}) {
  const [revisions, setRevisions] = useState<ScopedRevisions>({
    purchases: 0,
    queue: 0,
    integrations: 0,
    orders: 0,
  });
  const [quickFilters, setQuickFiltersState] = useState<QuickFilters | null>(null);

  const refresh = useCallback((scope?: RefreshScope) => {
    setRevisions((current) => {
      if (scope) {
        return { ...current, [scope]: current[scope] + 1 };
      }
      return {
        purchases: current.purchases + 1,
        queue: current.queue + 1,
        integrations: current.integrations + 1,
        orders: current.orders + 1,
      };
    });
  }, []);

  const clearQuickReference = useCallback(() => setQuickFiltersState(null), []);
  const setQuickFilters = useCallback((filters: PurchaseFiltersInput, customerLabel?: string) => {
    setQuickFiltersState((current) => ({ filters, customerLabel, key: (current?.key ?? 0) + 1 }));
  }, []);
  const setQuickReferenceValue = useCallback((reference: string) => {
    setQuickFilters(reference ? { reference } : {});
  }, [setQuickFilters]);

  const handleUnauthorized = useCallback(() => {
    clearQueryCache();
    onUnauthorized();
  }, [onUnauthorized]);

  return (
    <DashboardContext
      value={{
        revisions,
        refresh,
        onUnauthorized: handleUnauthorized,
        quickFilters,
        clearQuickReference,
        setQuickReferenceValue,
        setQuickFilters,
      }}
    >
      {children}
    </DashboardContext>
  );
}
