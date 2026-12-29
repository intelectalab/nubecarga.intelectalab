"use client";

import { useId, useLayoutEffect, useRef, type ReactNode } from "react";

/** Ventana única: para confirmar algo dentro de ella se cambia su contenido, no se abre otra encima. */
export function Dialogo({ titulo, alCerrar, lateral = false, bloqueado = false, children }: {
  titulo: string;
  alCerrar: () => void;
  /** Panel a la derecha, para formularios largos. */
  lateral?: boolean;
  /** Mientras se guarda, no se puede cerrar. */
  bloqueado?: boolean;
  children: ReactNode;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  const id = useId();

  useLayoutEffect(() => {
    const dialogo = ref.current;
    dialogo?.showModal();
    return () => dialogo?.close();
  }, []);

  return (
    <dialog
      ref={ref}
      aria-labelledby={id}
      onKeyDown={(e) => {
        if (e.key !== "Escape") return;
        e.preventDefault();
        if (!bloqueado) alCerrar();
      }}
      onCancel={(e) => { e.preventDefault(); if (!bloqueado) alCerrar(); }}
      className={`bg-superficie text-tinta backdrop:bg-tinta/45 ${lateral
        ? "my-0 mr-0 ml-auto h-dvh max-h-none w-full max-w-lg border-l border-linea"
        : "m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-md rounded-lg border border-linea"}`}
    >
      <header className="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-linea bg-superficie py-2 pr-2 pl-5">
        <h2 id={id} className="text-lg font-extrabold text-azul">{titulo}</h2>
        <button type="button" onClick={alCerrar} disabled={bloqueado} aria-label="Cerrar" className="grid size-11 shrink-0 place-items-center rounded text-2xl leading-none text-gris hover:text-azul">
          <span aria-hidden>×</span>
        </button>
      </header>
      <div className="p-5">{children}</div>
    </dialog>
  );
}
