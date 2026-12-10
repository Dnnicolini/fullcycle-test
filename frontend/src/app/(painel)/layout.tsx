import type { ReactNode } from "react";
import { DashboardShell } from "@/features/dashboard/dashboard-shell";

export default function PanelLayout({ children }: { children: ReactNode }) {
  return <DashboardShell>{children}</DashboardShell>;
}
