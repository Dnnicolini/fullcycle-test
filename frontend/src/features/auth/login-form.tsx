"use client";

import { EyeIcon, EyeSlashIcon, SignInIcon } from "@phosphor-icons/react";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { errorMessage, login } from "@/lib/api/client";

export function LoginForm() {
  const router = useRouter();
  const [submitting, setSubmitting] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (submitting) return;

    const form = new FormData(event.currentTarget);
    setSubmitting(true);
    setError(null);

    try {
      await login({
        username: String(form.get("username") ?? "").trim(),
        password: String(form.get("password") ?? ""),
      });
      router.replace("/");
    } catch (reason) {
      setError(errorMessage(reason));
      setSubmitting(false);
    }
  }

  return (
    <form className="login-form" method="post" action="/api/dashboard/login" onSubmit={handleSubmit} aria-busy={submitting}>
      <noscript>
        <p className="form-error">Ative o JavaScript para entrar no painel.</p>
      </noscript>
      <div className="form-field">
        <label htmlFor="username">Usuário</label>
        <input id="username" name="username" autoComplete="username" required />
      </div>
      <div className="form-field">
        <label htmlFor="password">Senha</label>
        <div className="login-password">
          <input id="password" name="password" type={showPassword ? "text" : "password"} autoComplete="current-password" required />
          <button className="button button-plain icon-button" type="button" aria-label="Mostrar senha" aria-controls="password"
            aria-pressed={showPassword} onClick={() => setShowPassword((open) => !open)}>
            {showPassword ? <EyeSlashIcon aria-hidden="true" /> : <EyeIcon aria-hidden="true" />}
          </button>
        </div>
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}
      <button className="button button-primary" type="submit" disabled={submitting}>
        <SignInIcon aria-hidden="true" />
        {submitting ? "Entrando…" : "Entrar"}
      </button>
    </form>
  );
}
