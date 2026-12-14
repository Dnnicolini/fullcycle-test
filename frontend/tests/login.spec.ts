import { expect, test } from "@playwright/test";

test.use({ javaScriptEnabled: false });

test("mantém as credenciais fora da URL no envio nativo do login", async ({ page }) => {
  await page.goto("/login");
  expect(await page.locator(".login-form noscript").textContent()).toContain("Ative o JavaScript para entrar no painel.");

  const loginRequest = (url: URL) => url.pathname === "/api/dashboard/login" || url.pathname === "/login";
  await page.route(loginRequest, (route) => route.fulfill({ status: 415 }));

  await page.getByLabel("Usuário").fill("usuario-de-teste");
  await page.getByLabel("Senha", { exact: true }).fill("senha-ficticia");
  const [request] = await Promise.all([
    page.waitForRequest((request) => request.isNavigationRequest() && loginRequest(new URL(request.url()))),
    page.getByRole("button", { name: "Entrar", exact: true }).click(),
  ]);

  const url = new URL(request.url());
  expect(request.method()).toBe("POST");
  expect(url.pathname).toBe("/api/dashboard/login");
  expect(url.search).toBe("");
  expect(request.postDataJSON()).toEqual({ username: "usuario-de-teste", password: "senha-ficticia" });
});
