import { CaretLeftIcon, CaretRightIcon } from "@phosphor-icons/react";
import type { SearchResult } from "@/lib/api/client";
import { formatCount } from "./format";

export function Pagination({
  data,
  label,
  onPageChange,
}: {
  data: SearchResult["pagination"];
  label: string;
  onPageChange: (page: number) => void;
}) {
  if (data.totalPages <= 1 && data.page <= 1) return null;

  return (
    <nav className="pagination" aria-label={label}>
      <span aria-live="polite">
        Página {formatCount(data.page)} de {formatCount(Math.max(1, data.totalPages))}
      </span>
      <div className="pagination-controls">
        <button
          className="button button-outline icon-button"
          type="button"
          aria-label="Página anterior"
          disabled={data.page <= 1}
          onClick={() => onPageChange(data.page - 1)}
        >
          <CaretLeftIcon aria-hidden="true" />
        </button>
        <button
          className="button button-outline icon-button"
          type="button"
          aria-label="Próxima página"
          disabled={data.page >= data.totalPages}
          onClick={() => onPageChange(data.page + 1)}
        >
          <CaretRightIcon aria-hidden="true" />
        </button>
      </div>
    </nav>
  );
}
