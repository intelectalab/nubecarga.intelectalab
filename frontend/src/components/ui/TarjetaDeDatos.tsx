import type { ReactNode } from "react";
import { Tarjeta } from "./Tarjeta";

/** Tarjeta de una ficha: cada dato con su nombre. */
export function TarjetaDeDatos({ titulo, filas, nota }: { titulo: string; filas: [string, ReactNode][]; nota?: string }) {
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold">{titulo}</h3>
      <dl className="divide-y divide-linea">
        {filas.map(([nombre, valor]) => (
          <div key={nombre} className="grid gap-x-4 px-4 py-3 sm:grid-cols-[11rem_1fr]">
            <dt className="text-sm text-gris">{nombre}</dt>
            <dd className="min-w-0 font-medium wrap-break-word">{valor}</dd>
          </div>
        ))}
      </dl>
      {nota && <p className="border-t border-linea px-4 py-3 text-sm text-gris">{nota}</p>}
    </Tarjeta>
  );
}
