import { defineConfig, devices } from "@playwright/test";

const port = 3199;
const baseURL = `http://127.0.0.1:${port}`;

export default defineConfig({
  testDir: "./tests",
  testIgnore: "**/storefront/**",
  use: { baseURL, locale: "pt-BR", trace: "retain-on-failure" },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
  webServer: {
    command: `npm run dev -- --hostname 127.0.0.1 --port ${port}`,
    url: baseURL,
    env: {
      NEXT_TELEMETRY_DISABLED: "1",
      ARCTRON_CLIENT_ONLY_SESSION: "1",
    },
    timeout: 60_000,
  },
});
