import type { ReactNode } from "react";

const TONOS = {
  info: "border-azul-borde bg-azul-tinte text-azul",
  ok: "border-ok bg-ok-tinte text-ok",
  alerta: "border-alerta bg-alerta-tinte text-alerta-texto",
  critico: "border-critico bg-critico-tinte text-critico",
};

export function Aviso({ tono = "info", titulo, className = "", children }: {
  tono?: keyof typeof TONOS;
  titulo?: string;
  className?: string;
  children: ReactNode;
}) {
  return (
    <div role={tono === "critico" ? "alert" : "status"} className={`rounded border-l-4 px-4 py-3 text-sm leading-relaxed ${TONOS[tono]} ${className}`}>
      {titulo && <strong className="block font-semibold">{titulo}</strong>}
      {children}
    </div>
  );
}
