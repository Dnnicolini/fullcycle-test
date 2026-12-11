"use client";

import { MagnifyingGlassIcon } from "@phosphor-icons/react";
import { useEffect, useRef, type FormEvent } from "react";

export function DashboardSearch({ onSearch }: { onSearch: (reference: string) => void }) {
  const field = useRef<HTMLInputElement>(null);

  useEffect(() => {
    function focusSearch(event: KeyboardEvent) {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        field.current?.focus();
      }
    }
    window.addEventListener("keydown", focusSearch);
    return () => window.removeEventListener("keydown", focusSearch);
  }, []);

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSearch(field.current?.value.trim() ?? "");
  }

  return (
    <form className="dashboard-search" role="search" onSubmit={submit}>
      <button type="submit" aria-label="Buscar transação"><MagnifyingGlassIcon aria-hidden="true" /></button>
      <input ref={field} aria-label="Buscar transação por referência" placeholder="Buscar por referência..." maxLength={120} autoComplete="off" />
      <kbd aria-hidden="true">Ctrl K</kbd>
    </form>
  );
}
