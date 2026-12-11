export const APP_TIMEZONE = process.env.NEXT_PUBLIC_APP_TIMEZONE || "America/Porto_Velho";
export const MAX_CENTS = 1_000_000_000;
export const SESSION_COOKIE_NAME = "arctron_session";

export function apiInternalUrl() {
  return process.env.API_INTERNAL_URL || "http://127.0.0.1:8180";
}
