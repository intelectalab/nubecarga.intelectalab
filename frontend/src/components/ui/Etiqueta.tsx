import type { ReactNode } from "react";

const TONOS = {
  info: "bg-azul-tinte text-azul",
  ok: "bg-ok-tinte text-ok",
  alerta: "bg-alerta-tinte text-alerta",
  critico: "bg-critico-tinte text-critico",
  neutro: "border border-linea bg-papel text-gris",
};

export function Etiqueta({ tono = "neutro", children }: { tono?: keyof typeof TONOS; children: ReactNode }) {
  return (
    <span className={`inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ${TONOS[tono]}`}>
      {children}
    </span>
  );
}
