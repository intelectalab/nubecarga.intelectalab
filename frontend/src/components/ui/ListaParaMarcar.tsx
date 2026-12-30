"use client";

import { useId, useState, type ReactNode } from "react";
import { Boton } from "./Boton";
import { Buscador } from "./Buscador";
import { Casilla } from "./Casilla";

const simple = (texto: string) => texto.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();

/** Marcar a varios de una lista corta, con buscador. Lo marcado se conserva al buscar otra cosa. */
export function ListaParaMarcar<T>({ etiqueta, buscador, opciones, claveDe, textoDe, detalle, marcados, alCambiar, error, disabled }: {
  etiqueta: string;
  buscador: string;
  opciones: T[];
  claveDe: (opcion: T) => string;
  /** Con qué se busca. */
  textoDe: (opcion: T) => string;
  detalle: (opcion: T) => ReactNode;
  marcados: ReadonlySet<string>;
  alCambiar: (marcados: Set<string>) => void;
  error?: string;
  disabled?: boolean;
}) {
  const id = useId();
  const [buscar, setBuscar] = useState("");
  const palabras = simple(buscar).split(/\s+/).filter(Boolean);
  const visibles = opciones.filter((o) => { const texto = simple(textoDe(o)); return palabras.every((p) => texto.includes(p)); });
  const todos = visibles.length > 0 && visibles.every((o) => marcados.has(claveDe(o)));

  function marcar(cuales: T[], si: boolean) {
    const nuevos = new Set(marcados);
    for (const o of cuales) if (si) nuevos.add(claveDe(o)); else nuevos.delete(claveDe(o));
    alCambiar(nuevos);
  }

  return (
    <fieldset disabled={disabled} aria-describedby={error ? `${id}-nota` : undefined} className="min-w-0">
      <legend className="mb-1.5 text-sm font-semibold">{etiqueta}</legend>
      <div className={`rounded border ${error ? "border-critico" : "border-control"}`}>
        <div className="flex flex-wrap items-center gap-2 border-b border-linea p-3">
          <Buscador etiqueta={buscador} valor={buscar} alBuscar={setBuscar} className="min-w-40 flex-1" />
          <Boton tono="linea" tamano="chico" disabled={disabled || visibles.length === 0} onClick={() => marcar(visibles, !todos)}>{todos ? "Desmarcar" : "Marcar"} {palabras.length ? "los que se ven" : "todos"}</Boton>
        </div>
        <ul className="max-h-72 divide-y divide-linea overflow-y-auto">
          {visibles.map((o) => (
            <li key={claveDe(o)}>
              <Casilla className="px-3 py-2 text-sm hover:bg-papel" checked={marcados.has(claveDe(o))} onChange={(e) => marcar([o], e.target.checked)}>{detalle(o)}</Casilla>
            </li>
          ))}
          {visibles.length === 0 && <li className="px-3 py-6 text-center text-sm text-gris">Nadie coincide con lo que busca.</li>}
        </ul>
        <p role="status" className="border-t border-linea px-3 py-2 text-sm text-gris">{marcados.size} de {opciones.length} {opciones.length === 1 ? "marcado" : "marcados"}</p>
      </div>
      {error && <p id={`${id}-nota`} className="mt-1.5 text-sm text-critico">{error}</p>}
    </fieldset>
  );
}
