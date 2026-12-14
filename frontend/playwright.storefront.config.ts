import { defineConfig, devices } from "@playwright/test";

export default defineConfig({
  testDir: "./tests/storefront",
  timeout: 60_000,
  use: {
    baseURL: "http://127.0.0.1:8181",
    locale: "pt-BR",
    trace: "retain-on-failure",
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
});
