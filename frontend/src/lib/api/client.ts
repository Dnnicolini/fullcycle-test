import type { components, paths } from "./schema";

type JsonRequest<Route extends keyof paths> = paths[Route]["post"] extends {
  requestBody?: { content: { "application/json": infer Body } };
} ? Body : never;

type JsonResponse<Route extends keyof paths> = paths[Route]["post"] extends {
  responses: { 200: { content: { "application/json": infer Body } } };
} ? Body : never;

type SearchRoute = "/api/purchases/search";
type SummaryRoute = "/api/purchases/summary";
type BreakdownRoute = "/api/purchases/breakdown";
type TrendRoute = "/api/purchases/trend";

export type SearchRequest = JsonRequest<SearchRoute>;
export type SearchResult = JsonResponse<SearchRoute>;
export type PurchaseFiltersInput = Omit<SearchRequest, "page" | "pageSize">;
export type PurchaseSummary = JsonResponse<SummaryRoute>;
export type BreakdownRequest = JsonRequest<BreakdownRoute>;
export type BreakdownResult = JsonResponse<BreakdownRoute>;
export type BreakdownGroup = BreakdownRequest["groupBy"];
export type TrendRequest = JsonRequest<TrendRoute>;
export type TrendResult = JsonResponse<TrendRoute>;
export type LoginInput = JsonRequest<"/api/dashboard/login">;
export type PurchaseQueueStatus = paths["/api/dashboard/queue"]["get"]["responses"][200]["content"]["application/json"];
export type IntegrationStatus = paths["/api/dashboard/integrations"]["get"]["responses"][200]["content"]["application/json"];
export type PurchaseDetail = paths["/api/purchases/{id}"]["get"]["responses"][200]["content"]["application/json"];
export type DashboardOrderPage = components["schemas"]["DashboardOrderPage"];
export type DashboardOrder = components["schemas"]["DashboardOrder"];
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

async function post(route: string, body: unknown, signal?: AbortSignal) {
  const response = await fetch(route, {
    method: "POST",
    credentials: "same-origin",
    cache: "no-store",
    headers: { Accept: "application/json", "Content-Type": "application/json" },
    body: JSON.stringify(body),
    signal,
  });

  if (!response.ok) {
    const { message, errors } = await readError(response);
    throw new ApiError(response.status, message, errors);
  }

  return response;
}

async function postJson<Route extends SearchRoute | SummaryRoute | BreakdownRoute | TrendRoute>(
  route: Route,
  body: JsonRequest<Route>,
  signal: AbortSignal,
): Promise<JsonResponse<Route>> {
  const response = await post(route, body, signal);
  return response.json();
}

export function searchPurchases(filters: SearchRequest, signal: AbortSignal) {
  return postJson("/api/purchases/search", filters, signal);
}

export function getPurchaseSummary(filters: PurchaseFiltersInput, signal: AbortSignal) {
  return postJson("/api/purchases/summary", filters, signal);
}

export function getPurchaseBreakdown(filters: BreakdownRequest, signal: AbortSignal) {
  return postJson("/api/purchases/breakdown", filters, signal);
}

export function fetchPurchaseTrend(filters: TrendRequest, signal: AbortSignal) {
  return postJson("/api/purchases/trend", filters, signal);
}

export async function login(input: LoginInput) {
  await post("/api/dashboard/login", input);
}

async function get(route: string, signal: AbortSignal) {
  const response = await fetch(route, {
    credentials: "same-origin",
    cache: "no-store",
    headers: { Accept: "application/json" },
    signal,
  });
  if (!response.ok) {
    const { message, errors } = await readError(response);
    throw new ApiError(response.status, message, errors);
  }
  return response;
}

export async function checkDashboardSession(_input: null, signal: AbortSignal) {
  await get("/api/dashboard/session", signal);
}

export async function getPurchaseQueueStatus(
  input: { fresh?: boolean } | null,
  signal: AbortSignal,
): Promise<PurchaseQueueStatus> {
  const route = input?.fresh ? "/api/dashboard/queue?fresh=1" : "/api/dashboard/queue";
  const response = await get(route, signal);
  return response.json();
}

export async function getIntegrationStatus(_input: null, signal: AbortSignal): Promise<IntegrationStatus> {
  const response = await get("/api/dashboard/integrations", signal);
  return response.json();
}

export async function getPurchaseDetail(id: number, signal: AbortSignal): Promise<PurchaseDetail> {
  const response = await get(`/api/purchases/${id}`, signal);
  return response.json();
}

export async function getDashboardOrders(
  { beforeId, reference }: { beforeId: number | null; reference: string },
  signal: AbortSignal,
): Promise<DashboardOrderPage> {
  const query = new URLSearchParams();
  if (beforeId !== null) query.set("beforeId", String(beforeId));
  if (reference) query.set("reference", reference);
  const response = await get(`/api/dashboard/orders${query.size ? `?${query}` : ""}`, signal);
  return response.json();
}

export async function getDashboardOrderDetail(id: number, signal: AbortSignal): Promise<DashboardOrderDetail> {
  const response = await get(`/api/dashboard/orders/${id}`, signal);
  return response.json();
}

export async function openOrderTicket(id: number, input: OpenOrderTicket): Promise<OrderTicket> {
  const response = await post(`/api/dashboard/orders/${id}/tickets`, input);
  return response.json();
}

export async function decideOrderTicket(id: number, input: DecideOrderTicket): Promise<OrderTicket> {
  const response = await post(`/api/dashboard/order-tickets/${id}/decide`, input);
  return response.json();
}

export async function logout() {
  await post("/api/dashboard/logout", {});
}
