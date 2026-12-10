import { useEffect, useState } from "react";
import { errorMessage, isUnauthorized } from "@/lib/api/client";

export type QueryState<T> =
  | { status: "loading" }
  | { status: "success"; data: T }
  | { status: "error"; message: string };

export function useRemoteQuery<Input, Output>(
  query: (input: Input, signal: AbortSignal) => Promise<Output>,
  input: Input,
  revision: number,
  onUnauthorized: () => void,
): QueryState<Output> {
  const [result, setResult] = useState<{
    input: Input;
    revision: number;
    state: QueryState<Output>;
  } | null>(null);

  useEffect(() => {
    const controller = new AbortController();

    async function load() {
      try {
        const data = await query(input, controller.signal);

        if (!controller.signal.aborted) {
          setResult({ input, revision, state: { status: "success", data } });
        }
      } catch (error) {
        if (controller.signal.aborted) return;
        if (isUnauthorized(error)) {
          onUnauthorized();
          return;
        }

        setResult({ input, revision, state: { status: "error", message: errorMessage(error) } });
      }
    }

    void load();
    return () => controller.abort();
  }, [input, onUnauthorized, query, revision]);

  return result?.input === input && result.revision === revision
    ? result.state
    : { status: "loading" };
}
