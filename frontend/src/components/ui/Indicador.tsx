import type { ReactNode } from "react";

const TONOS = { azul: "border-t-azul", ok: "border-t-ok", alerta: "border-t-alerta", critico: "border-t-critico" };

/** Cifra de resumen al inicio de una pantalla. */
export function Indicador({ titulo, valor, detalle, tono = "azul" }: { titulo: string; valor: ReactNode; detalle: string; tono?: keyof typeof TONOS }) {
  return (
    <div className={`rounded-lg border border-t-3 border-linea bg-superficie px-4 py-3 ${TONOS[tono]}`}>
      <dt className="text-sm text-gris">{titulo}</dt>
      <dd>
        <span className="block font-titulo text-xl leading-tight font-extrabold tabular-nums sm:text-2xl">{valor}</span>
        <span className="text-sm text-gris">{detalle}</span>
      </dd>
    </div>
  );
}
