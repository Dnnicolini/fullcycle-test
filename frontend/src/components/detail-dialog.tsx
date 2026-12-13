"use client";

import { XIcon } from "@phosphor-icons/react";
import { useEffect, useId, useRef, type ReactNode, type RefObject } from "react";
import "./detail-dialog.css";

type DetailDialogProps = {
  title: string;
  children: ReactNode;
  onClose: () => void;
  badge?: ReactNode;
  actions?: ReactNode;
  headingRef?: RefObject<HTMLHeadingElement | null>;
  saving?: boolean;
  wide?: boolean;
};

export function DetailDialog({
  title, children, onClose, badge, actions, headingRef, saving = false, wide = false,
}: DetailDialogProps) {
  const dialogRef = useRef<HTMLDialogElement>(null);
  const ownHeading = useRef<HTMLHeadingElement>(null);
  const heading = headingRef ?? ownHeading;
  const titleId = useId();

  useEffect(() => {
    const dialog = dialogRef.current;
    if (!dialog) return;
    dialog.showModal();
    heading.current?.focus();

    return () => dialog.close();
  }, [heading]);

  function dismiss() {
    if (saving) return;
    dialogRef.current?.close();
    onClose();
  }

  return (
    <dialog ref={dialogRef} className="detail-dialog" data-wide={wide} aria-labelledby={titleId}
      onCancel={(event) => { event.preventDefault(); dismiss(); }}
      onClick={(event) => { if (!wide && event.target === event.currentTarget) dismiss(); }}>
      <header className="detail-dialog-header">
        <div className="detail-dialog-heading">
          <h2 ref={heading} id={titleId} tabIndex={-1}>{title}</h2>
          {badge}
        </div>
        <button className="button button-plain icon-button" type="button" disabled={saving} onClick={dismiss}
          aria-label={wide ? "Fechar detalhes do pedido" : "Fechar detalhes"}>
          <XIcon aria-hidden="true" />
        </button>
      </header>
      <div className="detail-dialog-body">{children}</div>
      {wide && (
        <footer className="detail-dialog-footer">
          <button className="button button-outline" type="button" disabled={saving} onClick={dismiss}>Fechar</button>
          {actions}
        </footer>
      )}
    </dialog>
  );
}
