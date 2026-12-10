import type { Metadata } from "next";
import { ReportForm } from "@/features/reports/report-form";

export const metadata: Metadata = { title: "Relatórios" };

export default function ReportsPage() {
  return (
    <>
      <header className="workspace-header">
        <h1>Relatórios</h1>
      </header>
      <ReportForm />
    </>
  );
}
