import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import type { ReactNode } from "react";
import { DashboardShell } from "@/features/dashboard/dashboard-shell";
import { apiInternalUrl, SESSION_COOKIE_NAME } from "@/lib/config";
import "@/features/purchases/purchases.css";

async function verifyServerSession(): Promise<boolean> {
  if (process.env.ARCTRON_CLIENT_ONLY_SESSION === "1") {
    return false;
  }

  const cookieStore = await cookies();
  const sessionCookie = cookieStore.get(SESSION_COOKIE_NAME);
  if (!sessionCookie?.value) {
    redirect("/login");
  }

  let response: Response;
  try {
    response = await fetch(new URL("/api/dashboard/session", apiInternalUrl()), {
      method: "GET",
      headers: {
        Accept: "application/json",
        Cookie: `${SESSION_COOKIE_NAME}=${sessionCookie.value}`,
      },
      cache: "no-store",
    });
  } catch {
    return false;
  }

  if (response.status === 401 || response.status === 403) {
    redirect("/login");
  }

  return response.ok;
}

export default async function PanelLayout({ children }: { children: ReactNode }) {
  const initialSessionVerified = await verifyServerSession();
  return <DashboardShell initialSessionVerified={initialSessionVerified}>{children}</DashboardShell>;
}
