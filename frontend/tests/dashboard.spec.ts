import { expect, test, type Page, type Route } from "@playwright/test";
import { readFile } from "node:fs/promises";
import type {
  BreakdownRequest,
  BreakdownResult,
  DashboardOrderDetail,
  IntegrationStatus,
  OperationsSearchResult,
  OrderTicket,
  PurchaseDetail,
  PurchaseQueueStatus,
  PurchaseSummary,
  ReportRequest,
  SearchRequest,
  SearchResult,
  TrendResult,
} from "../src/lib/api/client";

const reference = "woo:12";
const purchase = {
  id: 12,
  reference,
  purchasedAt: "2026-12-10T14:00:00Z",
  totalCents: 2200,
  discountCents: 300,
  customerName: "Cliente de teste",
  itemCount: 3,
} satisfies SearchResult["items"][number];
const secondPurchase = { ...purchase, id: 11, reference: "woo:11" };
const summary: PurchaseSummary = {
  purchaseCount: 2,
  totalCents: 4200,
  averageCents: 2100,
  discountTotalCents: 300,
  discountAverageCents: 150,
  productTotalCents: 4500,
  productAverageCents: 2250,
};
const defaultTrend: TrendResult = {
  points: [
    { dateFrom: "2026-11-11", dateTo: "2026-11-15", grossCents: 0, discountCents: 0 },
    { dateFrom: "2026-11-16", dateTo: "2026-11-20", grossCents: 0, discountCents: 0 },
    { dateFrom: "2026-11-21", dateTo: "2026-11-25", grossCents: 0, discountCents: 0 },
    { dateFrom: "2026-11-26", dateTo: "2026-11-30", grossCents: 0, discountCents: 0 },
    { dateFrom: "2026-12-01", dateTo: "2026-12-05", grossCents: 0, discountCents: 0 },
    { dateFrom: "2026-12-06", dateTo: "2026-12-10", grossCents: 4500, discountCents: 300 },
  ],
};
const purchaseDetail: PurchaseDetail = {
  ...purchase,
  notes: "Produto enviado para o cliente por SEDEX",
  items: [
    { name: "Cabo USB-C", quantity: 2, unitPriceCents: 1000, subtotalCents: 2000 },
    { name: "Suporte de mesa", quantity: 1, unitPriceCents: 500, subtotalCents: 500 },
  ],
};
const emptyIntegrations: IntegrationStatus = {
  webhook: { status: "observed", lastDelivery: null },
  worker: { status: "observed", lastProcessing: null },
};

function results(items: SearchResult["items"], page = 1, totalPages = 1, snapshotMaxId: number | null = items[0]?.id ?? null): SearchResult {
  return {
    items,
    pagination: { page, pageSize: 10, totalItems: totalPages > 1 ? 11 : items.length, totalPages },
    snapshotMaxId,
  };
}

function operationResults(items: SearchResult["items"], page = 1, totalPages = 1): OperationsSearchResult {
  return {
    ...results(items, page, totalPages),
    items: items.map((item) => ({
      ...item, status: "confirmed", origin: item.reference.startsWith("woo:") ? "woocommerce" : "api", ticketState: null,
    })),
  };
}

async function mockDashboard(page: Page, authenticated = () => true) {
  async function respond(
    route: Route,
    json: PurchaseSummary | BreakdownResult | SearchResult | OperationsSearchResult | TrendResult | PurchaseDetail | PurchaseQueueStatus | IntegrationStatus,
  ) {
    await (authenticated()
      ? route.fulfill({ json })
      : route.fulfill({ status: 401, json: { message: "Sessão inválida." } }));
  }

  await page.route("**/api/dashboard/session", (route) => {
    expect(route.request().method()).toBe("GET");
    return authenticated()
      ? route.fulfill({ status: 204 })
      : route.fulfill({ status: 401, json: { message: "Sessão inválida." } });
  });
  await page.route("**/api/dashboard/queue**", (route) => {
    expect(route.request().method()).toBe("GET");
    return respond(route, { status: "online", pending: 0, failed: 0 });
  });
  await page.route("**/api/dashboard/integrations", (route) => {
    expect(route.request().method()).toBe("GET");
    return respond(route, emptyIntegrations);
  });
  await page.route("**/api/purchases/search", (route) => respond(route, results([purchase])));
  await page.route("**/api/purchases/operations", (route) => respond(route, operationResults([purchase])));
  await page.route("**/api/purchases/summary", (route) => respond(route, summary));
  await page.route("**/api/purchases/trend", (route) => respond(route, defaultTrend));
  await page.route(/\/api\/purchases\/[1-9][0-9]*$/, (route) => respond(route, purchaseDetail));
  await page.route("**/api/purchases/breakdown", (route) => {
    const { groupBy, page = 1, pageSize = 4 }: BreakdownRequest = route.request().postDataJSON();
    const name = groupBy === "customer" ? purchase.customerName : "Produto de teste";

    return respond(route, {
      items: [{ id: 1, name, purchaseCount: 2, totalCents: 4200, averageCents: 2100 }],
      pagination: { page, pageSize, totalItems: 1, totalPages: 1 },
      snapshotMaxId: 12,
    });
  });
}

test("localiza o pedido e retoma o reembolso no mesmo ticket após indisponibilidade", async ({ page }) => {
  await mockDashboard(page);
  let ticket: OrderTicket | null = null;
  let attempts = 0;
  let canManage = true;
  let detailRequests = 0;

  await page.route((url) => url.pathname === "/api/dashboard/orders", () => {
    throw new Error("O modal deve consultar os detalhes e tickets na mesma requisição.");
  });
  await page.route((url) => url.pathname === `/api/dashboard/orders/${purchase.id}`, (route) => {
    ++detailRequests;
    expect(new URL(route.request().url()).searchParams.get("includeTickets")).toBe("true");
    return route.fulfill({ json: {
      ...purchaseDetail,
      management: {
        status: ticket?.status === "approved" ? "cancelled" : "confirmed",
        tickets: ticket ? [ticket] : [],
        canManage,
      },
    } satisfies DashboardOrderDetail });
  });
  await page.route(`**/api/dashboard/orders/${purchase.id}/tickets`, (route) => {
    expect(route.request().postDataJSON()).toEqual({ type: "refund", reason: "Solicitação do cliente" });
    ticket = {
      id: 8, type: "refund", status: "open", reason: "Solicitação do cliente",
      createdAt: purchase.purchasedAt, createdBy: "operador", approvalPending: false,
      resolvedAt: null, resolvedBy: null, decisionNote: null,
    };
    return route.fulfill({ status: 201, json: ticket });
  });
  await page.route("**/api/dashboard/order-tickets/8/decide", (route) => {
    expect(route.request().postDataJSON()).toMatchObject({ decision: "approve" });
    if (!ticket) throw new Error("O ticket de teste ainda não foi aberto.");
    if (++attempts === 1) {
      ticket = { ...ticket, approvalPending: true };
      return route.fulfill({ status: 503, json: { message: "WooCommerce indisponível." } });
    }
    ticket = { ...ticket, approvalPending: false, status: "approved", resolvedAt: purchase.purchasedAt, resolvedBy: "operador" };
    return route.fulfill({ json: ticket });
  });

  await page.goto("/pedidos");
  await expect(page.getByRole("heading", { name: "Pedidos", exact: true })).toBeVisible();
  await page.getByLabel("Referência", { exact: true }).fill(reference);
  const search = page.waitForRequest((request) => request.url().endsWith("/api/purchases/operations")
    && request.postDataJSON().reference === reference);
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  await search;
  const view = page.getByRole("button", { name: `Ver detalhes de ${reference}` });
  await view.focus();
  await page.keyboard.press("Enter");
  const modal = page.getByRole("dialog", { name: `Pedido ${reference}` });
  await expect(modal.getByRole("heading", { name: `Pedido ${reference}` })).toBeFocused();
  await expect(modal.getByRole("rowheader", { name: "Cabo USB-C" })).toBeVisible();
  expect(detailRequests).toBe(1);
  await expect(modal.getByText("Produto enviado para o cliente por SEDEX")).toBeVisible();
  await modal.getByRole("button", { name: "Solicitar reembolso" }).click();
  const reason = modal.getByRole("textbox", { name: "Motivo", exact: true });
  await expect(reason).toBeFocused();
  await reason.fill("Solicitação do cliente");
  await modal.getByRole("button", { name: "Abrir ticket" }).click();
  await modal.getByRole("button", { name: "Aprovar", exact: true }).click();
  await modal.getByRole("button", { name: "Confirmar aprovação" }).click();
  await expect(modal.getByRole("alert").filter({ hasText: "WooCommerce indisponível." })).toBeVisible();
  await expect(modal.getByText("Aguardando confirmação da loja")).toBeVisible();
  await modal.getByRole("button", { name: "Confirmar aprovação" }).click();
  await expect(modal.getByText("Reembolsado", { exact: true })).toBeVisible();
  expect(attempts).toBe(2);
  await page.keyboard.press("Escape");
  await expect(modal).toBeHidden();
  await expect(view).toBeFocused();

  canManage = false;
  const refreshed = page.waitForResponse((response) => new URL(response.url()).pathname === "/api/purchases/operations");
  await page.getByRole("button", { name: "Atualizar" }).click();
  await refreshed;
  await page.setViewportSize({ width: 320, height: 840 });
  await view.click();
  await expect(modal.getByText("Sua conta tem acesso ao histórico de tickets.")).toBeVisible();
  await expect(modal.getByText("Solicitação do cliente", { exact: true })).toBeVisible();
  await expect(modal.getByRole("rowheader", { name: "Cabo USB-C" })).toBeVisible();
  await expect(modal.getByRole("button", { name: "Solicitar reembolso" })).toHaveCount(0);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
  expect(await modal.evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(304);
  await modal.getByRole("button", { name: "Fechar detalhes do pedido" }).click();
  await expect(modal).toBeHidden();
});

test("recupera o detalhe de um pedido e abre um ticket de cancelamento no modal", async ({ page }) => {
  await mockDashboard(page);
  let detailAvailable = false;
  let ticket: OrderTicket | null = null;
  await page.route((url) => url.pathname === `/api/dashboard/orders/${purchase.id}`, (route) => detailAvailable
    ? route.fulfill({ json: {
      ...purchaseDetail,
      management: { status: "confirmed", tickets: ticket ? [ticket] : [], canManage: true },
    } satisfies DashboardOrderDetail })
    : route.fulfill({ json: { message: "Itens temporariamente indisponíveis." }, status: 503 }));
  await page.route(`**/api/dashboard/orders/${purchase.id}/tickets`, (route) => {
    expect(route.request().postDataJSON()).toEqual({ type: "cancel", reason: "Pedido em duplicidade" });
    ticket = {
      id: 9, type: "cancel", status: "open", reason: "Pedido em duplicidade", approvalPending: false,
      createdAt: purchase.purchasedAt, createdBy: "operador", resolvedAt: null, resolvedBy: null, decisionNote: null,
    };
    return route.fulfill({ json: ticket, status: 201 });
  });
  await page.goto("/pedidos");
  await page.getByRole("button", { name: `Ver detalhes de ${reference}` }).click();
  const modal = page.getByRole("dialog", { name: `Pedido ${reference}` });
  await expect(modal.getByText("Itens temporariamente indisponíveis.")).toBeVisible();
  await expect(modal.getByRole("button", { name: "Solicitar cancelamento" })).toHaveCount(0);
  detailAvailable = true;
  await modal.getByRole("button", { name: "Tentar novamente" }).click();
  await expect(modal.getByRole("rowheader", { name: "Cabo USB-C" })).toBeVisible();
  await modal.getByRole("button", { name: "Solicitar cancelamento" }).click();
  await expect(modal.getByRole("button", { name: "Abrir ticket" })).toBeDisabled();
  await modal.getByRole("textbox", { name: "Motivo", exact: true }).fill("Pedido em duplicidade");
  await modal.getByRole("button", { name: "Abrir ticket" }).click();
  await expect(modal.getByText("#9 · Cancelamento")).toBeVisible();
  await expect(modal.getByText("Cancelamento em análise", { exact: true })).toBeVisible();
});

test("oferece retomar aprovação quando o pedido muda durante a rejeição", async ({ page }) => {
  await mockDashboard(page);
  const ticket: OrderTicket = {
    id: 8, type: "refund", status: "open", reason: "Solicitação do cliente", approvalPending: false,
    createdAt: purchase.purchasedAt, createdBy: "operador", resolvedAt: null, resolvedBy: null, decisionNote: null,
  };
  await page.route((url) => url.pathname === `/api/dashboard/orders/${purchase.id}`, (route) => route.fulfill({ json: {
    ...purchaseDetail,
    management: { status: "confirmed", tickets: [ticket], canManage: true },
  } satisfies DashboardOrderDetail }));
  await page.route("**/api/dashboard/order-tickets/8/decide", (route) => {
    expect(route.request().postDataJSON()).toEqual({ decision: "reject", note: "Devolução fora do prazo" });
    ticket.approvalPending = true;
    return route.fulfill({ status: 409, json: { message: "A aprovação já foi iniciada." } });
  });

  await page.goto("/pedidos");
  await page.getByRole("button", { name: `Ver detalhes de ${reference}` }).click();
  const modal = page.getByRole("dialog", { name: `Pedido ${reference}` });
  await modal.getByRole("button", { name: "Rejeitar", exact: true }).click();
  await modal.getByRole("textbox", { name: "Motivo da rejeição" }).fill("Devolução fora do prazo");
  await modal.getByRole("button", { name: "Confirmar rejeição" }).click();

  await expect(modal.getByRole("alert")).toContainText("A aprovação já foi iniciada.");
  await expect(modal.getByRole("button", { name: "Retomar aprovação" })).toBeEnabled();
  await expect(modal.getByRole("button", { name: "Confirmar rejeição" })).toHaveCount(0);
  await modal.getByRole("button", { name: "Retomar aprovação" }).click();
  await expect(modal.getByRole("textbox", { name: "Observação da aprovação (opcional)" })).toHaveValue("");
});

test("pede login quando a sessão expira e permite sair do painel", async ({ page }) => {
  let authenticated = false;
  await mockDashboard(page, () => authenticated);
  await page.route("**/api/dashboard/login", (route) => {
    expect(route.request().postDataJSON()).toEqual({ username: "operador", password: "senha-ficticia" });
    authenticated = true;
    return route.fulfill({ status: 204 });
  });
  await page.route("**/api/dashboard/logout", (route) => {
    expect(route.request().method()).toBe("POST");
    authenticated = false;
    return route.fulfill({ status: 204 });
  });

  await page.goto("/relatorios");
  await expect(page.getByRole("heading", { name: "Entrar no painel" })).toBeVisible();
  await page.getByLabel("Usuário").fill("operador");
  await page.getByLabel("Senha", { exact: true }).fill("senha-ficticia");
  const password = page.locator("#password");
  await page.getByRole("button", { name: "Mostrar senha" }).click();
  await expect(password).toHaveAttribute("type", "text");
  await page.getByRole("button", { name: "Mostrar senha" }).click();
  await expect(password).toHaveAttribute("type", "password");
  await page.getByRole("button", { name: "Entrar" }).click();
  await expect(page.getByRole("navigation", { name: "Navegação principal" })).toBeVisible();
  await page.getByRole("button", { name: "Sair" }).click();
  await expect(page.getByRole("heading", { name: "Entrar no painel" })).toBeVisible();
});

test("aplica CPF e valor no corpo e mantém os filtros ao paginar", async ({ page }) => {
  const cpf = "12345678909";
  await mockDashboard(page);
  await page.route("**/api/purchases/operations", (route) => {
    const request: SearchRequest = route.request().postDataJSON();
    if (request.pageSize !== 10) return route.fallback();
    return route.fulfill({
      json: request.page === 2 ? operationResults([secondPurchase], 2, 2) : operationResults([purchase], 1, 2),
    });
  });

  await page.goto("/pedidos");
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();

  await page.getByRole("button", { name: "Próxima página" }).click();
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();

  await page.getByRole("button", { name: "Mais filtros" }).click();
  await page.getByLabel("CPF do cliente").fill(cpf);
  await page.getByLabel("Valor mínimo").fill("1.234,56");
  const firstPage = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/operations")
      && request.postDataJSON().pageSize === 10
      && request.postDataJSON().customerCpf === cpf,
  );
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  expect((await firstPage).postDataJSON()).toMatchObject({ customerCpf: cpf, minTotalCents: 123456, page: 1 });
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();

  const secondPage = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/operations")
      && request.postDataJSON().page === 2,
  );
  await page.getByRole("button", { name: "Próxima página" }).click();
  expect((await secondPage).postDataJSON()).toMatchObject({ customerCpf: cpf, minTotalCents: 123456, page: 2 });
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  expect(page.url()).not.toContain(cpf);
  await expect(page.getByRole("table", { name: "Pedidos e compras" })).not.toContainText(cpf);
});

test("abre modal de detalhes com itens e observações ao clicar na referência", async ({ page }) => {
  await mockDashboard(page);
  const manual = { ...purchase, reference: "compra-012" };
  await page.route("**/api/purchases/operations", (route) => route.fulfill({ json: operationResults([manual]) }));
  await page.route(`**/api/purchases/${manual.id}`, (route) => route.fulfill({ json: { ...purchaseDetail, reference: manual.reference } }));
  await page.goto("/pedidos");
  const trigger = page.getByRole("button", { name: `Ver detalhes de ${manual.reference}` });
  await trigger.click();

  const dialog = page.getByRole("dialog", { name: manual.reference });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByText("Cabo USB-C")).toBeVisible();
  await expect(dialog.getByText("Suporte de mesa")).toBeVisible();
  await expect(dialog.getByText("Produto enviado para o cliente por SEDEX")).toBeVisible();
  await expect(dialog.getByRole("heading", { name: manual.reference })).toBeFocused();
  await page.keyboard.press("Tab");
  await expect(dialog.getByRole("button", { name: "Fechar detalhes" })).toBeFocused();

  await page.keyboard.press("Escape");
  await expect(dialog).toHaveCount(0);
  await expect(trigger).toBeFocused();
});

test("redireciona Transações e alterna a situação na mesma lista de Pedidos", async ({ page }) => {
  await mockDashboard(page);
  const manual = { ...secondPurchase, reference: "compra-011" };
  await page.route("**/api/purchases/operations", (route) => {
    const { status } = route.request().postDataJSON();
    const pending = operationResults([purchase]);
    pending.items[0].ticketState = "pending_cancel";
    return route.fulfill({ json: status === "review" ? pending : {
      ...pending, items: [...pending.items, ...operationResults([manual]).items],
    } });
  });

  await page.goto("/transacoes");
  await expect(page).toHaveURL(/\/pedidos$/);
  await expect(page.getByRole("link", { name: "Transações", exact: true })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Ver detalhes de compra-011" })).toBeVisible();
  const review = page.getByRole("button", { name: "Em análise", exact: true });
  await review.click();
  await expect(review).toHaveAttribute("aria-pressed", "true");
  await expect(page.getByRole("table", { name: "Pedidos e compras" }).getByText("Cancelamento em análise", { exact: true })).toBeVisible();
  await expect(page.getByRole("button", { name: "Ver detalhes de compra-011" })).toHaveCount(0);
});

test("navega da aba Clientes para Pedidos já filtrada pelo cliente", async ({ page }) => {
  await mockDashboard(page);
  await page.goto("/clientes");
  const filteredSearch = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/operations")
      && request.postDataJSON().customerId === 1
      && request.postDataJSON().pageSize === 10,
  );
  await page.getByRole("button", { name: purchase.customerName }).click();
  const payload = (await filteredSearch).postDataJSON();
  expect(payload).toMatchObject({ customerId: 1, page: 1 });
  expect(payload).not.toHaveProperty("customerName");
  await expect(page).toHaveURL(/\/pedidos$/);
  await expect(page.getByRole("form", { name: "Filtros de pedidos" })).toContainText(purchase.customerName);
});

test("exibe erros por campo retornados pela API em 422", async ({ page }) => {
  await mockDashboard(page);
  await page.route("**/api/purchases/operations", (route) => {
    const request: SearchRequest = route.request().postDataJSON();
    if (request.reference === "invalida") {
      return route.fulfill({
        status: 422,
        json: {
          message: "Revise os campos informados.",
          errors: { reference: "Referência em formato inválido." },
        },
      });
    }
    return route.fulfill({ json: operationResults([purchase]) });
  });

  await page.goto("/pedidos");
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();
  await page.getByLabel("Referência", { exact: true }).fill("invalida");
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  await expect(page.getByLabel("Referência", { exact: true })).toHaveAttribute("aria-invalid", "true");
  await expect(page.getByText("Referência em formato inválido.").first()).toBeVisible();
});

test("exibe carregamento, permite tentar novamente e representa resultado vazio", async ({ page }) => {
  await mockDashboard(page);
  let releaseFirstRequest!: () => void;
  const firstRequest = new Promise<void>((resolve) => { releaseFirstRequest = resolve; });
  let recovered = false;
  await page.route("**/api/purchases/operations", async (route) => {
    if (route.request().postDataJSON().pageSize !== 10) return route.fallback();
    if (!recovered) {
      await firstRequest;
      await route.fulfill({ status: 503, json: { message: "Consulta indisponível." } });
      return;
    }
    await route.fulfill({ json: operationResults([]) });
  });

  await page.goto("/pedidos");
  await expect(page.getByText("Carregando pedidos…")).toBeVisible();
  releaseFirstRequest();
  await expect(page.getByRole("alert").filter({ hasText: "Consulta indisponível." })).toBeVisible();
  recovered = true;
  await page.getByRole("button", { name: "Tentar novamente" }).click();
  await expect(page.getByText("Nenhuma compra encontrada.", { exact: false })).toBeVisible();
});

test("cancela uma consulta anterior quando novos filtros são aplicados", async ({ page }) => {
  await mockDashboard(page);
  let releaseSlowRequest!: () => void;
  const slowRequest = new Promise<void>((resolve) => { releaseSlowRequest = resolve; });
  await page.route("**/api/purchases/operations", async (route) => {
    const input: SearchRequest = route.request().postDataJSON();
    if (input.pageSize !== 10) return route.fallback();
    if (input.reference === "demorada") {
      await slowRequest;
      await route.fulfill({ json: operationResults([purchase]) });
      return;
    }

    await route.fulfill({ json: operationResults([secondPurchase]) });
  });

  await page.goto("/pedidos");
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  const slowStarted = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/operations")
      && request.postDataJSON().pageSize === 10
      && request.postDataJSON().reference === "demorada",
  );
  await page.getByLabel("Referência", { exact: true }).fill("demorada");
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  const request = await slowStarted;
  await expect(page.getByText("Carregando pedidos…")).toBeVisible();
  await expect(page.getByRole("button", { name: "Ver detalhes de woo:11" })).toHaveCount(0);
  const slowCancelled = page.waitForEvent("requestfailed", { predicate: (failed) => failed === request });
  await page.getByLabel("Referência", { exact: true }).fill("nova");
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  try {
    expect((await slowCancelled).failure()?.errorText).toContain("ERR_ABORTED");
    await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  } finally {
    releaseSlowRequest();
  }
});

test("carrega evolução em uma única requisição de tendência e aplica os períodos", async ({ page }) => {
  await page.clock.setFixedTime(new Date("2026-12-10T16:00:00Z"));
  await mockDashboard(page);
  let summaryCalls = 0;
  let trendCalls = 0;
  await page.route("**/api/purchases/summary", (route) => {
    summaryCalls++;
    return route.fulfill({ json: summary });
  });
  await page.route("**/api/purchases/trend", (route) => {
    trendCalls++;
    return route.fulfill({ json: defaultTrend });
  });

  await page.goto("/");
  const chart = page.getByRole("region", { name: "Evolução das compras" });
  const totals = chart.getByRole("table");
  await expect(totals.getByRole("row")).toHaveCount(7);
  await expect(totals.getByRole("row").last()).toContainText("R$ 45,00");
  await expect(totals.getByRole("row").last()).toContainText("R$ 3,00");
  expect(trendCalls).toBeGreaterThanOrEqual(1);
  expect(summaryCalls).toBe(trendCalls);
  await expect(chart.locator(".trend-bar-gross").last()).toHaveCSS("height", /^[1-9]/);
  await expect(chart.locator(".trend-bar-gross").first()).toHaveCSS("height", "0px");
  const firstInterval = chart.getByRole("button", { name: "11/11/2026 a 15/11/2026" });
  await firstInterval.press("Enter");
  await expect(firstInterval).toHaveAttribute("aria-pressed", "true");
  await expect(chart.getByRole("definition").filter({ hasText: "R$ 0,00" })).toHaveCount(2);

  const changePeriod = page.waitForRequest((request) => request.url().endsWith("/api/purchases/trend")
    && request.postDataJSON().period === "90d"
    && request.postDataJSON().dateFrom === "2026-09-12"
    && request.postDataJSON().dateTo === "2026-12-10");
  await page.getByRole("button", { name: "90 dias" }).click();
  expect((await changePeriod).postDataJSON()).toMatchObject({ period: "90d", dateTo: "2026-12-10" });
  await expect(page.getByRole("button", { name: "90 dias" })).toHaveAttribute("aria-pressed", "true");

  await expect(page).toHaveURL(/\/$/);
});

test("mostra a fila WooCommerce e recupera a conexão sem recarregar o gráfico", async ({ page }) => {
  await mockDashboard(page);
  let connected = false;
  let summaryRequests = 0;
  await page.route("**/api/purchases/summary", (route) => {
    summaryRequests++;
    return route.fallback();
  });
  await page.route("**/api/dashboard/queue**", (route) => route.fulfill({
    json: (connected
      ? { status: "online", pending: 3, failed: 1 }
      : { status: "offline", pending: null, failed: null }) satisfies PurchaseQueueStatus,
  }));

  await page.goto("/");
  const queue = page.getByRole("region", { name: "Fila de pedidos" });
  await expect(queue.getByText("RabbitMQ indisponível")).toBeVisible();
  await expect(page.getByRole("region", { name: "Evolução das compras" }).getByRole("table")).toBeAttached();
  const previousSummaryRequests = summaryRequests;

  connected = true;
  await queue.getByRole("button", { name: "Tentar novamente" }).click();
  await expect(queue.getByText("RabbitMQ acessível")).toBeVisible();
  await expect(queue.getByText("Aguardando", { exact: true })).toBeVisible();
  await expect(queue.getByText("3", { exact: true })).toBeVisible();
  await expect(queue.getByText("Com falha", { exact: true })).toBeVisible();
  await expect(queue.getByText("1", { exact: true })).toBeVisible();
  expect(summaryRequests).toBe(previousSummaryRequests);
});

test("atualiza os diagnósticos na aba Integrações quando o RabbitMQ fica indisponível", async ({ page }) => {
  await mockDashboard(page);
  const occurredAt = "2026-12-10T17:45:00Z";
  let integrations: IntegrationStatus = {
    webhook: { status: "observed", lastDelivery: { occurredAt, outcome: "queued" } },
    worker: { status: "observed", lastProcessing: { occurredAt, outcome: "created" } },
  };
  let queueStatus: PurchaseQueueStatus = { status: "online", pending: 3, failed: 1 };
  await page.route("**/api/dashboard/integrations", (route) => {
    expect(route.request().method()).toBe("GET");
    return route.fulfill({ json: integrations });
  });
  await page.route("**/api/dashboard/queue**", (route) => route.fulfill({ json: queueStatus }));

  await page.goto("/");
  const menuLink = page.getByRole("link", { name: "Integrações", exact: true });
  await menuLink.click();
  await expect(page).toHaveURL(/\/integracoes$/);
  await expect(menuLink).toHaveAttribute("aria-current", "page");
  await expect(page.getByRole("heading", { name: "Integrações", exact: true })).toBeVisible();

  const webhook = page.getByRole("region", { name: "Webhook do WooCommerce" });
  const queue = page.getByRole("region", { name: "Fila de pedidos" });
  const worker = page.getByRole("region", { name: "Último processamento" });
  await expect(webhook.getByText("Aceito na fila", { exact: true })).toBeVisible();
  await expect(webhook.locator("time")).toHaveAttribute("datetime", occurredAt);
  await expect(worker.getByText("Compra registrada", { exact: true })).toBeVisible();
  await expect(worker.locator("time")).toHaveAttribute("datetime", occurredAt);
  await expect(queue.getByText("RabbitMQ acessível")).toBeVisible();
  await expect(queue.getByText("Aguardando", { exact: true })).toBeVisible();
  await expect(queue.getByText("3", { exact: true })).toBeVisible();
  await expect(queue.getByText("Com falha", { exact: true })).toBeVisible();
  await expect(queue.getByText("1", { exact: true })).toBeVisible();

  const laterDelivery = "2026-12-10T17:50:00Z";
  integrations = {
    webhook: { status: "observed", lastDelivery: { occurredAt: laterDelivery, outcome: "publish_failed" } },
    worker: { status: "observed", lastProcessing: { occurredAt: laterDelivery, outcome: "cancelled" } },
  };
  queueStatus = { status: "offline", pending: null, failed: null };
  await page.getByRole("button", { name: "Atualizar", exact: true }).click();

  await expect(queue.getByText("RabbitMQ indisponível")).toBeVisible();
  await expect(queue.getByText("Aguardando", { exact: true })).toHaveCount(0);
  await expect(webhook.getByText("Falha ao publicar", { exact: true })).toBeVisible();
  await expect(webhook.locator("time")).toHaveAttribute("datetime", laterDelivery);
  await expect(worker.getByText("Compra cancelada", { exact: true })).toBeVisible();
});

test("abre Integrações no mobile com fila zerada e sem entregas registradas", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 844 });
  await mockDashboard(page);
  await page.goto("/");
  const menuLink = page.getByRole("link", { name: "Integrações", exact: true });
  await expect(menuLink).toBeInViewport();
  await menuLink.press("Enter");
  await expect(page).toHaveURL(/\/integracoes$/);

  const webhook = page.getByRole("region", { name: "Webhook do WooCommerce" });
  const queue = page.getByRole("region", { name: "Fila de pedidos" });
  const worker = page.getByRole("region", { name: "Último processamento" });
  await expect(webhook.getByText("Nenhum contato registrado.")).toBeVisible();
  await expect(worker.getByText("Nenhum processamento registrado.")).toBeVisible();
  await expect(webhook.locator("time")).toHaveCount(0);
  await expect(worker.locator("time")).toHaveCount(0);
  await expect(queue.getByText("0", { exact: true })).toHaveCount(2);
  const widths = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
  expect(widths[0]).toBeLessThanOrEqual(widths[1]);
});

test("busca referência pelo atalho e abre a página de pedidos filtrada", async ({ page }) => {
  await mockDashboard(page);
  await page.goto("/");
  await expect(page.getByRole("heading", { name: "Visão geral", exact: true })).toBeVisible();
  await page.keyboard.press("Control+k");
  const search = page.getByRole("textbox", { name: "Buscar pedido por referência" });
  await expect(search).toBeFocused();
  await search.fill(reference);
  const filteredSearch = page.waitForRequest((request) => request.url().endsWith("/api/purchases/operations")
    && request.postDataJSON().reference === reference && request.postDataJSON().pageSize === 10);
  await search.press("Enter");
  expect((await filteredSearch).postDataJSON()).toMatchObject({ reference, page: 1 });
  await expect(page).toHaveURL(/\/pedidos$/);
  await expect(page.getByLabel("Referência", { exact: true })).toHaveValue(reference);
});

test("separa as páginas e mantém a navegação acessível no mobile", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await mockDashboard(page);
  await page.goto("/");
  await expect(page.getByRole("heading", { name: "Visão geral", exact: true })).toBeVisible();
  await expect(page.getByRole("region", { name: "Evolução das compras" })).toBeVisible();
  await expect(page.getByRole("region", { name: "Fila de pedidos" })).toBeVisible();
  await expect(page.getByRole("heading", { name: "Pedidos recentes" })).toBeVisible();
  await expect(page.getByRole("table", { name: "Pedidos e compras" })).toHaveCount(0);
  await expect(page.getByRole("table", { name: "Totais por cliente" })).toHaveCount(0);
  await expect(page.getByRole("table", { name: "Totais por produto" })).toHaveCount(0);

  await page.keyboard.press("Tab");
  await expect(page.getByRole("link", { name: "Pular para o conteúdo" })).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(page.getByRole("main")).toBeFocused();
  await page.getByRole("link", { name: "Produtos", exact: true }).click();
  await expect(page).toHaveURL(/\/produtos$/);
  await expect(page.getByRole("link", { name: "Produtos", exact: true })).toHaveAttribute("aria-current", "page");
  await expect(page.getByRole("heading", { name: "Produtos", exact: true })).toBeVisible();
  await expect(page.getByRole("list", { name: "Totais por produto" })).toContainText("Produto de teste");
  await expect(page.getByRole("table", { name: "Totais por cliente" })).toHaveCount(0);
  await page.getByRole("link", { name: "Clientes", exact: true }).click();
  await expect(page).toHaveURL(/\/clientes$/);
  await expect(page.getByRole("heading", { name: "Clientes", exact: true })).toBeVisible();
  await expect(page.getByRole("list", { name: "Totais por cliente" })).toContainText("Cliente de teste");
  await expect(page.getByRole("table", { name: "Totais por produto" })).toHaveCount(0);
  await page.getByRole("link", { name: "Pedidos", exact: true }).click();
  await expect(page).toHaveURL(/\/pedidos$/);
  await expect(page.getByRole("heading", { name: "Pedidos", exact: true })).toBeInViewport();
  await expect(page.getByRole("list", { name: "Pedidos e compras" })).toContainText(reference);
  const widths = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
  expect(widths[0]).toBeLessThanOrEqual(widths[1]);
});

for (const width of [320, 768]) {
  test(`exibe todos os campos das compras sem rolagem lateral a ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await mockDashboard(page);
    await page.goto("/pedidos");

    const transactions = page.getByRole("list", { name: "Pedidos e compras" });
    const record = transactions.getByRole("listitem");
    await expect(record).toContainText(reference);
    await expect(record).toContainText("Cliente de teste");
    await expect(record).toContainText("10/12/2026");
    await expect(record).toContainText("Itens");
    await expect(record).toContainText("R$ 22,00");
    await expect(record).toContainText("R$ 3,00");
    await expect(page.getByRole("table", { name: "Pedidos e compras" })).toHaveCount(0);
    expect(await transactions.evaluate((list) => list.scrollWidth <= list.clientWidth)).toBe(true);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

    const date = page.getByLabel("Data inicial");
    await expect(date).toBeHidden();
    await page.getByRole("button", { name: "Mais filtros" }).click();
    await expect(date).toBeVisible();
    expect((await date.boundingBox())?.width).toBeGreaterThanOrEqual(125);
    await date.fill("2026-12-10");
    await expect(date).toHaveValue("2026-12-10");
  });
}

test("emite em PDF os pedidos confirmados em uma única leitura", async ({ page }) => {
  await mockDashboard(page);
  const requests: ReportRequest[] = [];
  await page.route("**/api/purchases/report", (route) => {
    const request: ReportRequest = route.request().postDataJSON();
    requests.push(request);
    const items = Array.from({ length: 101 }, (_, index) => ({
      ...purchase, id: index + 1, reference: `woo:${index + 1}`,
    }));
    return route.fulfill({ json: { report: "orders", items } });
  });

  await page.goto("/");
  await page.getByRole("link", { name: "Relatórios", exact: true }).click();
  await expect(page).toHaveURL(/\/relatorios$/);
  await expect(page.getByRole("heading", { name: "Relatórios", exact: true })).toBeVisible();
  await page.getByLabel("Tipo de relatório").selectOption({ label: "Pedidos confirmados" });
  await page.getByLabel("Data inicial").fill("2026-12-01");
  await page.getByLabel("Data final").fill("2026-12-10");

  const downloadStarted = page.waitForEvent("download");
  await page.getByRole("button", { name: "Emitir PDF" }).click();
  const download = await downloadStarted;
  expect(download.suggestedFilename()).toMatch(/\.pdf$/i);
  const data = await readFile(await download.path());
  expect(data.subarray(0, 5).toString("ascii")).toBe("%PDF-");
  expect(requests).toEqual([
    { dateFrom: "2026-12-01", dateTo: "2026-12-10", report: "orders" },
  ]);
});

for (const { label, report } of [
  { label: "Clientes", report: "customer" },
  { label: "Produtos", report: "product" },
] as const) {
  test(`emite em PDF o relatório de ${label.toLocaleLowerCase("pt-BR")}`, async ({ page }) => {
    await mockDashboard(page);
    await page.route("**/api/purchases/report", (route) => route.fulfill({
      json: { report, items: [{ id: 1, name: label, purchaseCount: 2, totalCents: 4200, averageCents: 2100 }] },
    }));
    await page.goto("/relatorios");
    await page.getByLabel("Tipo de relatório").selectOption({ label });
    await page.getByLabel("Data inicial").fill("2026-12-01");
    await page.getByLabel("Data final").fill("2026-12-10");

    const reportStarted = page.waitForRequest("**/api/purchases/report");
    const downloadStarted = page.waitForEvent("download");
    await page.getByRole("button", { name: "Emitir PDF" }).click();
    const [request, download] = await Promise.all([reportStarted, downloadStarted]);
    expect(request.postDataJSON()).toEqual({
      dateFrom: "2026-12-01",
      dateTo: "2026-12-10",
      report,
    });
    expect((await readFile(await download.path())).subarray(0, 5).toString("ascii")).toBe("%PDF-");
  });
}
