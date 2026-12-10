import { expect, test, type Page, type Route } from "@playwright/test";
import type {
  BreakdownRequest,
  BreakdownResult,
  PurchaseSummary,
  SearchRequest,
  SearchResult,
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

function results(items: SearchResult["items"], page = 1, totalPages = 1): SearchResult {
  return {
    items,
    pagination: { page, pageSize: 10, totalItems: totalPages > 1 ? 11 : items.length, totalPages },
  };
}

async function mockDashboard(page: Page, authenticated = () => true) {
  async function respond(route: Route, json: PurchaseSummary | BreakdownResult | SearchResult) {
    await (authenticated()
      ? route.fulfill({ json })
      : route.fulfill({ status: 401, json: { message: "Sessão inválida." } }));
  }

  await page.route("**/api/purchases/search", (route) => respond(route, results([purchase])));
  await page.route("**/api/purchases/summary", (route) => respond(route, summary));
  await page.route("**/api/purchases/breakdown", (route) => {
    const { groupBy }: BreakdownRequest = route.request().postDataJSON();
    const name = groupBy === "customer" ? purchase.customerName : "Produto de teste";

    return respond(route, {
      items: [{ id: 1, name, purchaseCount: 2, totalCents: 4200, averageCents: 2100 }],
      pagination: { page: 1, pageSize: 4, totalItems: 1, totalPages: 1 },
    });
  });
}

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

  await page.goto("/");
  await expect(page.getByRole("heading", { name: "Entrar no painel" })).toBeVisible();
  await page.getByLabel("Usuário").fill("operador");
  await page.getByLabel("Senha").fill("senha-ficticia");
  await page.getByRole("button", { name: "Entrar" }).click();
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();
  await page.getByRole("button", { name: "Sair" }).click();
  await expect(page.getByRole("heading", { name: "Entrar no painel" })).toBeVisible();
});

test("aplica CPF e valor no corpo e mantém os filtros ao paginar", async ({ page }) => {
  const cpf = "12345678909";
  await mockDashboard(page);
  await page.route("**/api/purchases/search", (route) => {
    const request: SearchRequest = route.request().postDataJSON();
    return route.fulfill({
      json: request.page === 2 ? results([secondPurchase], 2, 2) : results([purchase], 1, 2),
    });
  });

  await page.goto("/");
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();

  await page.getByRole("button", { name: "Próxima página" }).click();
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();

  await page.getByLabel("CPF do cliente").fill(cpf);
  await page.getByLabel("Valor mínimo").fill("1.234,56");
  const firstPage = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/search")
      && request.postDataJSON().customerCpf === cpf,
  );
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  expect((await firstPage).postDataJSON()).toMatchObject({ customerCpf: cpf, minTotalCents: 123456, page: 1 });
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();

  const secondPage = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/search")
      && request.postDataJSON().page === 2,
  );
  await page.getByRole("button", { name: "Próxima página" }).click();
  expect((await secondPage).postDataJSON()).toMatchObject({ customerCpf: cpf, minTotalCents: 123456, page: 2 });
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  expect(page.url()).not.toContain(cpf);
  await expect(page.getByRole("table", { name: "Transações de compra" })).not.toContainText(cpf);
});

test("exibe carregamento, permite tentar novamente e representa resultado vazio", async ({ page }) => {
  await mockDashboard(page);
  let releaseFirstRequest!: () => void;
  const firstRequest = new Promise<void>((resolve) => { releaseFirstRequest = resolve; });
  let recovered = false;
  await page.route("**/api/purchases/search", async (route) => {
    if (!recovered) {
      await firstRequest;
      await route.fulfill({ status: 503, json: { message: "Consulta indisponível." } });
      return;
    }
    await route.fulfill({ json: results([]) });
  });

  await page.goto("/");
  await expect(page.getByText("Carregando transações…")).toBeVisible();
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
  await page.route("**/api/purchases/search", async (route) => {
    const input: SearchRequest = route.request().postDataJSON();
    if (input.reference === "demorada") {
      await slowRequest;
      await route.fulfill({ json: results([purchase]) });
      return;
    }

    await route.fulfill({ json: results([secondPurchase]) });
  });

  await page.goto("/");
  await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  const slowStarted = page.waitForRequest(
    (request) => request.url().endsWith("/api/purchases/search")
      && request.postDataJSON().reference === "demorada",
  );
  await page.getByLabel("Referência").fill("demorada");
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  const request = await slowStarted;
  const slowCancelled = page.waitForEvent("requestfailed", { predicate: (failed) => failed === request });
  await page.getByLabel("Referência").fill("nova");
  await page.getByRole("button", { name: "Aplicar filtros" }).click();
  try {
    expect((await slowCancelled).failure()?.errorText).toContain("ERR_ABORTED");
    await expect(page.getByRole("rowheader", { name: "woo:11" })).toBeVisible();
  } finally {
    releaseSlowRequest();
  }
});

test("mantém os controles acessíveis no mobile e mostra o relatório por produto", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await mockDashboard(page);
  await page.goto("/");
  await expect(page.getByRole("rowheader", { name: reference })).toBeVisible();
  await page.keyboard.press("Tab");
  await expect(page.getByRole("link", { name: "Pular para o conteúdo" })).toBeFocused();
  await page.keyboard.press("Enter");
  await expect(page.getByRole("main")).toBeFocused();
  await page.getByRole("button", { name: "Produtos", exact: true }).click();
  await expect(page.getByRole("button", { name: "Produtos", exact: true })).toHaveAttribute("aria-pressed", "true");
  await expect(page.getByRole("rowheader", { name: "Produto de teste" })).toBeVisible();
  const widths = await page.evaluate(() => [document.documentElement.scrollWidth, window.innerWidth]);
  expect(widths[0]).toBeLessThanOrEqual(widths[1]);
});
