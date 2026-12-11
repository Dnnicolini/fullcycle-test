import type { Metadata } from "next";
import { Brand } from "@/components/brand";
import { LoginForm } from "@/features/auth/login-form";
import "@/features/auth/login.css";

export const metadata: Metadata = { title: "Entrar" };

export default function LoginPage() {
  return (
    <main className="login-page">
      <section className="login-panel" aria-labelledby="login-title">
        <Brand />
        <div className="login-content">
          <h1 id="login-title">Entrar no painel</h1>
          <LoginForm />
        </div>
      </section>
    </main>
  );
}
