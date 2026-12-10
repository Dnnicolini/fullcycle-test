import type { paths } from "./schema";

type JsonRequest<Route extends keyof paths> = paths[Route]["post"] extends {
  requestBody?: { content: { "application/json": infer Body } };
} ? Body : never;

type JsonResponse<Route extends keyof paths> = paths[Route]["post"] extends {
  responses: { 200: { content: { "application/json": infer Body } } };
} ? Body : never;

type SearchRoute = "/api/purchases/search";
type SummaryRoute = "/api/purchases/summary";
type BreakdownRoute = "/api/purchases/breakdown";

export type SearchRequest = JsonRequest<SearchRoute>;
export type SearchResult = JsonResponse<SearchRoute>;
export type PurchaseFiltersInput = Omit<SearchRequest, "page" | "pageSize">;
export type PurchaseSummary = JsonResponse<SummaryRoute>;
export type BreakdownRequest = JsonRequest<BreakdownRoute>;
export type BreakdownResult = JsonResponse<BreakdownRoute>;
export type BreakdownGroup = BreakdownRequest["groupBy"];
export type LoginInput = JsonRequest<"/api/dashboard/login">;
export type PurchaseQueueStatus = paths["/api/dashboard/queue"]["get"]["responses"][200]["content"]["application/json"];
export type IntegrationStatus = paths["/api/dashboard/integrations"]["get"]["responses"][200]["content"]["application/json"];

export class ApiError extends Error {
  constructor(public readonly status: number, message: string) {
    super(message);
  }
}

export function isUnauthorized(error: unknown) {
  return error instanceof ApiError && error.status === 401;
}

export function errorMessage(error: unknown) {
  return error instanceof ApiError
    ? error.message
    : "Não foi possível conectar ao painel. Tente novamente.";
}

async function readError(response: Response) {
  const body: unknown = await response.json().catch(() => null);

  if (typeof body === "object" && body !== null && "message" in body && typeof body.message === "string") {
    return body.message;
  }

  return response.status === 429
    ? "Muitas tentativas. Aguarde um momento e tente novamente."
    : "Não foi possível concluir a solicitação. Tente novamente.";
}

async function post(route: keyof paths, body: unknown, signal?: AbortSignal) {
  const response = await fetch(route, {
    method: "POST",
    credentials: "same-origin",
    cache: "no-store",
    headers: { Accept: "application/json", "Content-Type": "application/json" },
    body: JSON.stringify(body),
    signal,
  });

  if (!response.ok) {
    throw new ApiError(response.status, await readError(response));
  }

  return response;
}

async function postJson<Route extends SearchRoute | SummaryRoute | BreakdownRoute>(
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

export async function login(input: LoginInput) {
  await post("/api/dashboard/login", input);
}

async function get(route: "/api/dashboard/session" | "/api/dashboard/queue" | "/api/dashboard/integrations", signal: AbortSignal) {
  const response = await fetch(route, {
    credentials: "same-origin",
    cache: "no-store",
    headers: { Accept: "application/json" },
    signal,
  });
  if (!response.ok) throw new ApiError(response.status, await readError(response));
  return response;
}

export async function checkDashboardSession(_input: null, signal: AbortSignal) {
  await get("/api/dashboard/session", signal);
}

export async function getPurchaseQueueStatus(_input: null, signal: AbortSignal): Promise<PurchaseQueueStatus> {
  const response = await get("/api/dashboard/queue", signal);
  return response.json();
}

export async function getIntegrationStatus(_input: null, signal: AbortSignal): Promise<IntegrationStatus> {
  const response = await get("/api/dashboard/integrations", signal);
  return response.json();
}

export async function logout() {
  await post("/api/dashboard/logout", {});
}
