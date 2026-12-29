"use client";

import { useId, type ReactNode, type SelectHTMLAttributes } from "react";

type Props = Omit<SelectHTMLAttributes<HTMLSelectElement>, "id"> & {
  etiqueta: string;
  /** Para barras de filtros: la etiqueta solo la oyen los lectores de pantalla. */
  etiquetaOculta?: boolean;
  error?: string;
  ayuda?: string;
  children: ReactNode;
};

export function Selector({ etiqueta, etiquetaOculta, error, ayuda, className = "", children, ...resto }: Props) {
  const id = useId();
  const nota = error ?? ayuda;
  return (
    <div className={className}>
      <label htmlFor={id} className={etiquetaOculta ? "sr-only" : "mb-1.5 block text-sm font-semibold"}>{etiqueta}</label>
      <select
        id={id}
        aria-invalid={Boolean(error)}
        aria-describedby={nota ? `${id}-nota` : undefined}
        className={`w-full rounded border bg-superficie px-2.5 text-tinta disabled:bg-papel disabled:text-gris ${etiquetaOculta ? "h-10 text-sm" : "h-11 text-base"} ${error ? "border-critico" : "border-control focus:border-azul"}`}
        {...resto}
      >
        {children}
      </select>
      {nota && <p id={`${id}-nota`} className={`mt-1.5 text-sm ${error ? "text-critico" : "text-gris"}`}>{nota}</p>}
    </div>
  );
}
