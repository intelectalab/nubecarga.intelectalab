"use client";

import { useId, useState, type InputHTMLAttributes, type ReactNode } from "react";

type Props = Omit<InputHTMLAttributes<HTMLInputElement>, "id"> & {
  etiqueta: string;
  error?: string;
  ayuda?: string;
  /** Para barras de filtros: más bajo y con la etiqueta al lado. */
  compacto?: boolean;
  /** Va a la derecha de la etiqueta, por ejemplo un enlace. */
  extra?: ReactNode;
};

/** Campo de formulario. Con type="password" agrega el botón para ver lo escrito. */
export function Campo({ etiqueta, error, ayuda, compacto = false, extra, type = "text", className = "", ...resto }: Props) {
  const id = useId();
  const [visible, setVisible] = useState(false);
  const esClave = type === "password";
  const nota = error ?? ayuda;

  return (
    <div className={`${compacto ? "flex flex-wrap items-center gap-x-2" : ""} ${className}`}>
      <div className={compacto ? "text-sm text-gris" : "mb-1.5 flex items-baseline justify-between gap-4 text-sm"}>
        <label htmlFor={id} className={compacto ? "" : "font-semibold"}>{etiqueta}</label>
        {extra}
      </div>
      <div className={`relative ${compacto ? "flex-1" : ""}`}>
        <input
          id={id}
          type={esClave && visible ? "text" : type}
          aria-invalid={Boolean(error)}
          aria-describedby={nota ? `${id}-nota` : undefined}
          className={`${compacto ? "h-10 text-sm" : "h-11 text-base"} w-full rounded border bg-superficie px-3 text-tinta placeholder:text-gris disabled:bg-papel ${esClave ? "pr-20" : ""} ${error ? "border-critico" : "border-control focus:border-azul"}`}
          {...resto}
        />
        {esClave && (
          <button
            type="button"
            onClick={() => setVisible(!visible)}
            aria-label={`${visible ? "Ocultar" : "Ver"} ${etiqueta.toLowerCase()}`}
            className="absolute inset-y-0 right-0 min-w-11 rounded px-3 text-sm font-medium text-azul hover:underline"
          >
            {visible ? "Ocultar" : "Ver"}
          </button>
        )}
      </div>
      {nota && (
        <p id={`${id}-nota`} className={`mt-1.5 text-sm ${error ? "text-critico" : "text-gris"}`}>{nota}</p>
      )}
    </div>
  );
}
