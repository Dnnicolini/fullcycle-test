import { useEffect, useState } from "react";
import { errorMessage, fieldErrors, isUnauthorized } from "@/lib/api/client";

export type QueryState<T> =
  | { status: "loading" }
  | { status: "success"; data: T; refreshing?: boolean }
  | { status: "error"; message: string; fieldErrors?: Record<string, string> };

type CacheEntry = {
  data: unknown;
  updatedAt: number;
};

const queryCache = new Map<string, CacheEntry>();
const cacheTtl = 30_000;
const cacheSize = 32;

export function clearQueryCache() {
  queryCache.clear();
}

function serializeKey(scope: string, input: unknown): string {
  return `${scope}:${JSON.stringify(input)}`;
}

export function useRemoteQuery<Input, Output>(
  scope: string,
  query: (input: Input, signal: AbortSignal) => Promise<Output>,
  input: Input,
  revision: number,
  onUnauthorized: () => void,
  options?: { enabled?: boolean; cache?: boolean },
): QueryState<Output> {
  const enabled = options?.enabled ?? true;
  const cache = options?.cache ?? true;
  const cacheKey = serializeKey(scope, input);

  const [result, setResult] = useState<{
    key: string;
    revision: number;
    state: QueryState<Output>;
  } | null>(() => {
    const cached = cache ? queryCache.get(cacheKey) : undefined;
    return cached && Date.now() - cached.updatedAt < cacheTtl
      ? { key: cacheKey, revision, state: { status: "success", data: cached.data as Output, refreshing: true } }
      : null;
  });

  useEffect(() => {
    if (!enabled) return;

    const controller = new AbortController();

    async function load() {
      try {
        const data = await query(input, controller.signal);

        if (!controller.signal.aborted) {
          if (cache) {
            queryCache.delete(cacheKey);
            queryCache.set(cacheKey, { data, updatedAt: Date.now() });
            if (queryCache.size > cacheSize) {
              const oldest = queryCache.keys().next().value;
              if (oldest !== undefined) queryCache.delete(oldest);
            }
          }
          setResult({ key: cacheKey, revision, state: { status: "success", data, refreshing: false } });
        }
      } catch (error) {
        if (controller.signal.aborted) return;
        if (isUnauthorized(error)) {
          clearQueryCache();
          onUnauthorized();
          return;
        }

        setResult({
          key: cacheKey,
          revision,
          state: {
            status: "error",
            message: errorMessage(error),
            fieldErrors: fieldErrors(error),
          },
        });
      }
    }

    queueMicrotask(() => {
      if (!controller.signal.aborted) void load();
    });
    return () => controller.abort();
    // cacheKey serializes input deterministically, avoiding unnecessary refetches on reference identity changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cache, cacheKey, enabled, onUnauthorized, query, revision]);

  if (!enabled) {
    return { status: "loading" };
  }

  if (result && result.key === cacheKey && result.revision === revision) {
    return result.state;
  }

  if (result?.key === cacheKey && result.state.status === "success") {
    return { status: "success", data: result.state.data, refreshing: true };
  }

  return { status: "loading" };
}
