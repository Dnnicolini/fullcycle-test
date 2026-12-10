"use client";

import { SignInIcon } from "@phosphor-icons/react";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";
import { errorMessage, login } from "@/lib/api/client";

export function LoginForm() {
  const router = useRouter();
  const [submitting, setSubmitting] = useState(false);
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
    <form className="login-form" onSubmit={handleSubmit} aria-busy={submitting}>
      <div className="form-field">
        <label htmlFor="username">Usuário</label>
        <input id="username" name="username" autoComplete="username" required />
      </div>
      <div className="form-field">
        <label htmlFor="password">Senha</label>
        <input id="password" name="password" type="password" autoComplete="current-password" required />
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}
      <button className="button button-primary" type="submit" disabled={submitting}>
        <SignInIcon aria-hidden="true" />
        {submitting ? "Entrando…" : "Entrar"}
      </button>
    </form>
  );
}
