import type { Metadata } from "next";
import type { ReactNode } from "react";
import "@fontsource-variable/afacad-flux";
import "@fontsource-variable/commissioner";
import "./globals.css";

export const metadata: Metadata = {
  title: { default: "Compras | Arctron", template: "%s | Arctron" },
  description: "Painel de compras e transações da Arctron.",
  robots: { index: false, follow: false },
};

export default function RootLayout({ children }: { children: ReactNode }) {
  return (
    <html lang="pt-BR">
      <body>{children}</body>
    </html>
  );
}
