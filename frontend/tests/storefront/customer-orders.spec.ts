import { randomUUID } from "node:crypto";
import { expect, test, type APIRequestContext, type Page } from "@playwright/test";
import type { OperationsSearchResult } from "../../src/lib/api/client";

const dashboard = "http://127.0.0.1:3100";
const password = "Loja-Local-E2E_23!";
const followOrderHeading = "Acompanhar pedido";

function syntheticEmail() {
  return `loja-e2e-${randomUUID()}@example.test`;
}

async function createAccount(page: Page, email: string) {
  await page.goto("/my-account/");
  const form = page.locator(".woocommerce-form-register");
  await form.locator("#reg_email").fill(email);
  await form.locator("#reg_password").fill(password);
  await form.locator("#reg_password").press("Tab");
  await expect(form.locator(".woocommerce-password-strength.strong")).toBeVisible();
  await form.locator("button[name=register]").click();
  await expect(page.locator(".woocommerce-MyAccount-navigation")).toBeVisible();
}

async function checkout(page: Page, guestEmail?: string) {
  await page.goto("/product/cabo-usb-c/");
  await page.locator(".single_add_to_cart_button").click();
  await page.goto("/checkout/");
  if (guestEmail) {
    await page.locator("#email").fill(guestEmail);
  }
  const billing = {
    "billing-first_name": "Compra",
    "billing-last_name": "Automatizada",
    "billing-address_1": "Rua de Teste, 123",
    "billing-city": "Porto Velho",
    "billing-postcode": "76801-000",
    "order-arctron-cpf": "00000000434",
  };
  for (const [id, value] of Object.entries(billing)) {
    await page.locator(`#${id}`).fill(value);
  }
  await expect(page.getByText("Pagamento na entrega", { exact: true })).toBeVisible();
  await page.locator(".wc-block-components-checkout-place-order-button").click();
  await page.waitForURL(/\/order-received\/\d+\//);

  const confirmation = new URL(page.url());
  const orderId = Number(confirmation.pathname.split("/").filter(Boolean).at(-1));
  expect(orderId).toBeGreaterThan(0);
  expect(confirmation.searchParams.get("key")).toBeTruthy();
  await expect(page.getByRole("heading", { name: followOrderHeading })).toBeVisible();
  await expect(page.getByText(/Situação atual/i)).toBeVisible();

  return { confirmation, orderId };
}

async function expectDashboardPurchase(request: APIRequestContext, orderId: number) {
  const headers = { Origin: dashboard };
  const login = await request.post(`${dashboard}/api/dashboard/login`, {
    headers,
    data: { username: "operador", password: "operador123" },
  });
  expect(login.status()).toBe(204);

  const reference = `woo:${orderId}`;
  await expect.poll(async () => {
    const result = await request.post(`${dashboard}/api/purchases/operations`, {
      headers,
      data: { reference },
    });
    expect(result.ok()).toBe(true);
    const purchases: OperationsSearchResult = await result.json();

    return purchases.items.find((purchase) => purchase.reference === reference);
  }, { timeout: 30_000, intervals: [500, 1000, 2000] }).toMatchObject({
    reference,
    origin: "woocommerce",
    status: "confirmed",
    customerName: "Compra Automatizada",
    itemCount: 1,
    totalCents: 1000,
  });
}

test("cliente consulta seu pedido após entrar novamente e outra conta tem acesso negado", async ({ baseURL, page, browser }) => {
  const email = syntheticEmail();
  await createAccount(page, email);
  const { confirmation, orderId } = await checkout(page);

  await page.context().clearCookies();
  await page.goto("/");
  await page.locator("header").getByRole("link", { name: "Meus pedidos", exact: true }).click();
  const signIn = page.locator(".woocommerce-form-login");
  await signIn.locator("#username").fill(email);
  await signIn.locator("#password").fill(password);
  await signIn.locator("button[name=login]").click();
  await page.locator("header").getByRole("link", { name: "Meus pedidos", exact: true }).click();

  const order = page.locator(".woocommerce-orders-table__row").filter({
    has: page.locator(`.woocommerce-orders-table__cell-order-number a[href$='/view-order/${orderId}/']`),
  });
  await expect(order).toHaveClass(/--status-processing/);
  await expect(order.locator("time")).toBeVisible();
  await order.locator(".woocommerce-orders-table__cell-order-number a").click();
  const detailUrl = page.url();
  await expect(page.locator(".woocommerce-table--order-details").getByText("Cabo USB-C")).toBeVisible();
  await expect(page.locator("mark.order-status")).toHaveText(/Processando|Processing/);

  const otherCustomer = await browser.newContext({ baseURL });
  try {
    const otherPage = await otherCustomer.newPage();
    await createAccount(otherPage, syntheticEmail());

    for (const url of [detailUrl, confirmation.href]) {
      await otherPage.goto(url);
      await expect(otherPage.locator("main")).toBeVisible();
      await expect(otherPage.getByRole("heading", { name: followOrderHeading })).toHaveCount(0);
      await expect(otherPage.locator(".woocommerce-table--order-details")).toHaveCount(0);
      await expect(otherPage.locator("main")).not.toContainText("Cabo USB-C");
      await expect(otherPage.locator("main")).not.toContainText(email);
    }
  } finally {
    await otherCustomer.close();
  }
});

test("visitante confirma o e-mail com o link privado e o checkout chega ao painel pela fila", async ({ page, browser, request }) => {
  const email = syntheticEmail();
  const { confirmation, orderId } = await checkout(page, email);
  const visitor = await browser.newContext();

  try {
    const visitorPage = await visitor.newPage();
    await visitorPage.goto(new URL(confirmation.pathname, confirmation).href);
    await expect(visitorPage.getByRole("heading", { name: followOrderHeading })).toHaveCount(0);
    await expect(visitorPage.locator(".woocommerce-verify-email")).toHaveCount(0);
    await expect(visitorPage.locator("main")).not.toContainText("Cabo USB-C");

    await visitorPage.goto(confirmation.href);
    const verification = visitorPage.locator(".woocommerce-verify-email");
    await expect(verification).toBeVisible();
    await expect(visitorPage.getByRole("heading", { name: followOrderHeading })).toHaveCount(0);
    await expect(visitorPage.locator("main")).not.toContainText("Cabo USB-C");

    await verification.locator("input[name=email]").fill(syntheticEmail());
    await verification.locator("[type=submit]").click();
    await expect(verification.locator(".woocommerce-error")).toBeVisible();
    await expect(visitorPage.getByRole("heading", { name: followOrderHeading })).toHaveCount(0);

    await verification.locator("input[name=email]").fill(email);
    await verification.locator("[type=submit]").click();
    await expect(visitorPage.getByRole("heading", { name: followOrderHeading })).toBeVisible();
    await expect(visitorPage.getByText(/Situação atual/i)).toBeVisible();
    await expect(visitorPage.locator("main").getByText("Cabo USB-C", { exact: true })).toBeVisible();

    await expectDashboardPurchase(request, orderId);
  } finally {
    await visitor.close();
  }
});
