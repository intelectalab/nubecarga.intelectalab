import type { ReactNode } from "react";

const TONOS = {
  info: "bg-azul-tinte text-azul",
  ok: "bg-ok-tinte text-ok",
  alerta: "bg-alerta-tinte text-alerta",
  critico: "bg-critico-tinte text-critico",
  neutro: "border border-linea bg-papel text-gris",
};

export function Etiqueta({ tono = "neutro", ajustar = false, children }: {
  tono?: keyof typeof TONOS;
  /** Para textos largos: puede ocupar varias líneas. */
  ajustar?: boolean;
  children: ReactNode;
}) {
  return (
    <span className={`inline-block px-2.5 py-0.5 text-xs font-semibold ${ajustar ? "rounded" : "rounded-full whitespace-nowrap"} ${TONOS[tono]}`}>
      {children}
    </span>
  );
}
