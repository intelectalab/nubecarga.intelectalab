"use client";

import { useId, type TextareaHTMLAttributes } from "react";

/** Campo para escribir varias líneas. */
export function AreaDeTexto({ etiqueta, error, ayuda, className = "", ...resto }: Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, "id"> & { etiqueta: string; error?: string; ayuda?: string }) {
  const id = useId();
  const nota = error ?? ayuda;
  return (
    <div className={className}>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold">{etiqueta}</label>
      <textarea
        id={id}
        rows={3}
        aria-invalid={Boolean(error)}
        aria-describedby={nota ? `${id}-nota` : undefined}
        className={`block w-full rounded border bg-superficie px-3 py-2.5 text-base text-tinta placeholder:text-gris ${error ? "border-critico" : "border-control focus:border-azul"}`}
        {...resto}
      />
      {nota && <p id={`${id}-nota`} className={`mt-1.5 text-sm ${error ? "text-critico" : "text-gris"}`}>{nota}</p>}
    </div>
  );
}
