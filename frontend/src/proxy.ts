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
  "/api/dashboard/orders",
  "/api/purchases/search",
  "/api/purchases/operations",
  "/api/purchases/summary",
  "/api/purchases/breakdown",
  "/api/purchases/trend",
  "/api/purchases/report",
]);

const purchaseDetailPattern = /^\/api\/purchases\/[1-9][0-9]*$/;
const orderRoutePattern = /^\/api\/dashboard\/(?:orders\/[1-9][0-9]*(?:\/tickets)?|order-tickets\/[1-9][0-9]*\/decide)$/;

export function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;
  if (!proxiedRoutes.has(pathname) && !purchaseDetailPattern.test(pathname) && !orderRoutePattern.test(pathname)) {
    return NextResponse.json({ message: "Endpoint não encontrado." }, { status: 404 });
  }

  const target = new URL(`${pathname}${search}`, apiInternalUrl());
  return NextResponse.rewrite(target);
}

export const config = {
  matcher: ["/api/:path*"],
};
