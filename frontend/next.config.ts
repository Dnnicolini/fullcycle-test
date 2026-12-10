import type { NextConfig } from "next";

const backend = process.env.API_INTERNAL_URL || "http://127.0.0.1:8180";
const proxiedRoutes = [
  "/api/dashboard/login",
  "/api/dashboard/logout",
  "/api/dashboard/session",
  "/api/dashboard/queue",
  "/api/dashboard/integrations",
  "/api/purchases/search",
  "/api/purchases/summary",
  "/api/purchases/breakdown",
];

const config: NextConfig = {
  devIndicators: false,
  poweredByHeader: false,
  async rewrites() {
    return proxiedRoutes.map((source) => ({
      source,
      destination: new URL(source, backend).href,
    }));
  },
};

export default config;
