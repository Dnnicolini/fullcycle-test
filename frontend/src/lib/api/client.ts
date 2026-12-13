import createClient from "openapi-fetch";
import type { components, paths } from "./schema";

type JsonRequest<Route extends keyof paths> = paths[Route]["post"] extends {
  requestBody?: { content: { "application/json": infer Body } };
} ? Body : never;

type JsonResponse<Route extends keyof paths> = paths[Route]["post"] extends {
  responses: { 200: { content: { "application/json": infer Body } } };
} ? Body : never;

type SearchRoute = "/api/purchases/search";
type OperationsRoute = "/api/purchases/operations";
type SummaryRoute = "/api/purchases/summary";
type BreakdownRoute = "/api/purchases/breakdown";
type TrendRoute = "/api/purchases/trend";
type ReportRoute = "/api/purchases/report";

export type SearchRequest = JsonRequest<SearchRoute>;
export type SearchResult = JsonResponse<SearchRoute>;
export type OperationsSearchRequest = JsonRequest<OperationsRoute>;
export type OperationsSearchResult = JsonResponse<OperationsRoute>;
export type OperationPurchase = OperationsSearchResult["items"][number];
export type PurchaseFiltersInput = Omit<SearchRequest, "page" | "pageSize">;
export type PurchaseSummary = JsonResponse<SummaryRoute>;
export type BreakdownRequest = JsonRequest<BreakdownRoute>;
export type BreakdownResult = JsonResponse<BreakdownRoute>;
export type BreakdownGroup = BreakdownRequest["groupBy"];
export type TrendRequest = JsonRequest<TrendRoute>;
export type TrendResult = JsonResponse<TrendRoute>;
export type ReportRequest = JsonRequest<ReportRoute>;
export type LoginInput = JsonRequest<"/api/dashboard/login">;
export type PurchaseQueueStatus = paths["/api/dashboard/queue"]["get"]["responses"][200]["content"]["application/json"];
export type IntegrationStatus = paths["/api/dashboard/integrations"]["get"]["responses"][200]["content"]["application/json"];
export type PurchaseDetail = paths["/api/purchases/{id}"]["get"]["responses"][200]["content"]["application/json"];
export type DashboardOrderDetail = paths["/api/dashboard/orders/{id}"]["get"]["responses"][200]["content"]["application/json"];
export type OrderTicket = components["schemas"]["OrderTicket"];
export type OpenOrderTicket = components["schemas"]["OpenOrderTicket"];
export type DecideOrderTicket = components["schemas"]["DecideOrderTicket"];

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: Record<string, string> = {},
  ) {
    super(message);
  }
}

export function isUnauthorized(error: unknown) {
  return error instanceof ApiError && error.status === 401;
}

export function errorMessage(error: unknown) {
  if (error instanceof ApiError) {
    const details = Object.values(error.errors);
    if (details.length > 0) {
      return `${error.message} ${details.join(" ")}`;
    }
    return error.message;
  }

  return "Não foi possível conectar ao painel. Tente novamente.";
}

export function fieldErrors(error: unknown): Record<string, string> {
  return error instanceof ApiError ? error.errors : {};
}

async function readError(response: Response): Promise<{ message: string; errors: Record<string, string> }> {
  const body: unknown = await response.json().catch(() => null);

  if (typeof body === "object" && body !== null && "message" in body && typeof body.message === "string") {
    const parsedErrors: Record<string, string> = {};
    if ("errors" in body && typeof body.errors === "object" && body.errors !== null) {
      for (const [key, value] of Object.entries(body.errors)) {
        if (typeof value === "string") {
          parsedErrors[key] = value;
        }
      }
    }
    return { message: body.message, errors: parsedErrors };
  }

  const fallback = response.status === 429
    ? "Muitas tentativas. Aguarde um momento e tente novamente."
    : "Não foi possível concluir a solicitação. Tente novamente.";

  return { message: fallback, errors: {} };
}

const api = createClient<paths>({
  baseUrl: globalThis.location?.origin,
  credentials: "same-origin",
  cache: "no-store",
  headers: { Accept: "application/json" },
});

api.use({
  async onResponse({ response }) {
    if (response.ok) return;
    const { message, errors } = await readError(response);
    throw new ApiError(response.status, message, errors);
  },
});

function dashboardOrigin() {
  return { header: { Origin: window.location.origin } };
}

async function jsonData<Data>(request: Promise<{ data?: Data; response: Response }>): Promise<Data> {
  const { data, response } = await request;
  if (data === undefined) throw new ApiError(response.status, "A API retornou uma resposta vazia.");
  return data;
}

export function searchPurchases(filters: SearchRequest, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/search", { params: dashboardOrigin(), body: filters, signal }));
}

export function searchPurchaseOperations(filters: OperationsSearchRequest, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/operations", { params: dashboardOrigin(), body: filters, signal }));
}

export function getPurchaseSummary(filters: PurchaseFiltersInput, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/summary", { params: dashboardOrigin(), body: filters, signal }));
}

export function getPurchaseBreakdown(filters: BreakdownRequest, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/breakdown", { params: dashboardOrigin(), body: filters, signal }));
}

export function fetchPurchaseTrend(filters: TrendRequest, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/trend", { params: dashboardOrigin(), body: filters, signal }));
}

export function getPurchaseReport(input: ReportRequest, signal: AbortSignal) {
  return jsonData(api.POST("/api/purchases/report", { params: dashboardOrigin(), body: input, signal }));
}

export async function login(input: LoginInput) {
  await api.POST("/api/dashboard/login", { params: dashboardOrigin(), body: input });
}

export async function checkDashboardSession(_input: null, signal: AbortSignal) {
  await api.GET("/api/dashboard/session", { signal });
}

export async function getPurchaseQueueStatus(
  input: { fresh?: boolean } | null,
  signal: AbortSignal,
): Promise<PurchaseQueueStatus> {
  const result = await jsonData(api.GET("/api/dashboard/queue", { params: { query: { fresh: input?.fresh } }, signal }));
  return result.status === "online" ? result : { status: result.status, pending: null, failed: null };
}

export async function getIntegrationStatus(_input: null, signal: AbortSignal): Promise<IntegrationStatus> {
  return jsonData(api.GET("/api/dashboard/integrations", { signal }));
}

export async function getPurchaseDetail(id: number, signal: AbortSignal): Promise<PurchaseDetail> {
  return jsonData(api.GET("/api/purchases/{id}", { params: { path: { id } }, signal }));
}

export async function getDashboardOrderDetail(id: number, signal: AbortSignal): Promise<DashboardOrderDetail> {
  return jsonData(api.GET("/api/dashboard/orders/{id}", {
    params: { path: { id }, query: { includeTickets: true } },
    signal,
  }));
}

export async function openOrderTicket(id: number, input: OpenOrderTicket): Promise<OrderTicket> {
  return jsonData(api.POST("/api/dashboard/orders/{id}/tickets", {
    params: { ...dashboardOrigin(), path: { id } },
    body: input,
  }));
}

export async function decideOrderTicket(id: number, input: DecideOrderTicket): Promise<OrderTicket> {
  return jsonData(api.POST("/api/dashboard/order-tickets/{id}/decide", {
    params: { ...dashboardOrigin(), path: { id } },
    body: input,
  }));
}

export async function logout() {
  await api.POST("/api/dashboard/logout", { params: dashboardOrigin(), body: {} });
}
