import type { ReactNode } from "react";
import { Tarjeta } from "./Tarjeta";

export type GrupoDeDatos = { titulo: string; filas: [string, ReactNode][]; nota?: string };

/** Datos de una ficha, en columnas y con cada dato debajo de su nombre. Los grupos comparten la tarjeta y sus columnas quedan alineadas. */
export function TarjetaDeDatos({ grupos }: { grupos: GrupoDeDatos[] }) {
  return (
    <Tarjeta className="divide-y divide-linea">
      {grupos.map(({ titulo, filas, nota }) => (
        <div key={titulo} className="p-4">
          <h3 className="font-bold text-azul">{titulo}</h3>
          <dl className="mt-3 grid grid-cols-[repeat(auto-fill,minmax(min(13rem,100%),1fr))] gap-x-6 gap-y-4">
            {filas.map(([nombre, valor]) => (
              <div key={nombre} className="min-w-0">
                <dt className="text-sm text-gris">{nombre}</dt>
                <dd className="mt-0.5 font-medium wrap-break-word">{valor}</dd>
              </div>
            ))}
          </dl>
          {nota && <p className="mt-4 text-sm text-gris">{nota}</p>}
        </div>
      ))}
    </Tarjeta>
  );
}
