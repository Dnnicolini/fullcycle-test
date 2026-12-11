import { NextResponse, type NextRequest } from "next/server";
import { apiInternalUrl } from "@/lib/config";

const proxiedRoutes = new Set([
  "/api/docs",
  "/api/openapi.json",
  "/api/openapi.yaml",
  "/api/health",
  "/api/dashboard/login",
  "/api/dashboard/logout",
  "/api/dashboard/session",
  "/api/dashboard/queue",
  "/api/dashboard/integrations",
  "/api/purchases/search",
  "/api/purchases/summary",
  "/api/purchases/breakdown",
  "/api/purchases/trend",
]);

const purchaseDetailPattern = /^\/api\/purchases\/[1-9][0-9]*$/;

export function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  if (!proxiedRoutes.has(pathname) && !purchaseDetailPattern.test(pathname)) {
    return NextResponse.json({ message: "Endpoint não encontrado." }, { status: 404 });
  }

  const target = new URL(`${pathname}${search}`, apiInternalUrl());
  return NextResponse.rewrite(target);
}

export const config = {
  matcher: ["/api/:path*"],
};
