"use client";

import { ArrowDown, ArrowUp, ArrowUpDown, Inbox } from "lucide-react";
import type { ReactNode } from "react";
import { siguienteOrden, type Orden } from "@/lib/useLista";
import { Selector } from "./Selector";

export type Columna<T> = {
  clave: string;
  titulo: string;
  celda: (fila: T) => ReactNode;
  ordenable?: boolean;
  /** Columna de botones: su título solo lo oyen los lectores de pantalla. */
  acciones?: boolean;
};

type Props<T> = {
  /** Qué contiene, para lectores de pantalla. */
  descripcion: string;
  columnas: Columna<T>[];
  filas?: T[];
  claveDe: (fila: T) => string;
  orden?: Orden;
  /** Con el que abre la lista: el tercer clic en una columna vuelve a él. */
  ordenOriginal?: Orden;
  alOrdenar?: (orden: Orden) => void;
  cargando?: boolean;
  vacio?: ReactNode;
  /** Sin espacio, cada fila pasa a ser una ficha. En false se desplaza de lado con la primera columna fija. */
  apilar?: boolean;
};

export function Tabla<T>({ descripcion, columnas, filas, claveDe, orden, ordenOriginal, alOrdenar, cargando = false, vacio, apilar = true }: Props<T>) {
  if (!filas) {
    return (
      <div role="status" className="grid gap-4 p-4">
        <span className="sr-only">Cargando…</span>
        {[1, 2, 3, 4, 5].map((n) => <span key={n} aria-hidden className="h-6 animate-pulse rounded bg-linea/70 motion-reduce:animate-none" />)}
      </div>
    );
  }
  if (filas.length === 0 && !cargando) {
    return (
      <div className="grid justify-items-center gap-2 px-4 py-10 text-center text-gris">
        <Inbox aria-hidden size={28} />
        <div>{vacio}</div>
      </div>
    );
  }

  // Al apilar cambia el «display» y algunos navegadores olvidan que es una tabla: por eso los «role».
  const a = apilar;
  const esOriginal = (o: Orden) => o.clave === ordenOriginal?.clave && o.direccion === ordenOriginal.direccion;
  const opcion = (c: Columna<T>, direccion: Orden["direccion"]) => (
    <option key={`${c.clave} ${direccion}`} value={`${c.clave} ${direccion}`}>
      Ordenar por {c.titulo.toLowerCase()}, {direccion === "asc" ? "ascendente" : "descendente"}{esOriginal({ clave: c.clave, direccion }) ? " (orden original)" : ""}
    </option>
  );
  return (
    <div className="@container">
      {a && orden && alOrdenar && (
        <Selector
          etiqueta="Ordenar por"
          etiquetaOculta
          className="border-b border-linea px-4 py-3 @4xl:hidden"
          value={`${orden.clave} ${orden.direccion}`}
          onChange={(e) => {
            const [clave, direccion] = e.target.value.split(" ");
            alOrdenar({ clave, direccion: direccion as Orden["direccion"] });
          }}
        >
          {/* La lista puede abrir con un orden que no es de ninguna columna, como lo más reciente. */}
          {ordenOriginal && !columnas.some((c) => c.clave === ordenOriginal.clave) && <option value={`${ordenOriginal.clave} ${ordenOriginal.direccion}`}>Orden original</option>}
          {columnas.filter((c) => c.ordenable).flatMap((c) => [opcion(c, "asc"), opcion(c, "desc")])}
        </Selector>
      )}
      <div className="relative overflow-x-auto" {...(!a && { tabIndex: 0, role: "region", "aria-label": descripcion })}>
        <table role="table" aria-label={descripcion} aria-busy={cargando} className={`w-full text-left text-sm ${a ? "@max-4xl:block" : "min-w-3xl"} ${cargando ? "opacity-60" : ""}`}>
          <thead role="rowgroup" className={a ? "@max-4xl:sr-only" : ""}>
            <tr role="row" className="border-b border-linea bg-papel text-gris">
              {columnas.map((c, i) => {
                const activa = orden?.clave === c.clave;
                const Flecha = !activa ? ArrowUpDown : orden.direccion === "asc" ? ArrowUp : ArrowDown;
                const siguiente = orden && siguienteOrden(c.clave, orden, ordenOriginal ?? { clave: c.clave, direccion: "asc" });
                return (
                  <th
                    key={c.clave}
                    role="columnheader"
                    scope="col"
                    aria-sort={activa ? (orden.direccion === "asc" ? "ascending" : "descending") : undefined}
                    className={`px-4 py-2 font-semibold whitespace-nowrap ${!a && i === 0 ? "sticky left-0 bg-papel" : ""}`}
                  >
                    {c.acciones ? <span className="sr-only">{c.titulo}</span> : c.ordenable && alOrdenar && siguiente ? (
                      <button
                        type="button"
                        title={esOriginal(siguiente) ? "Volver al orden original" : siguiente.direccion === "asc" ? "Ordenar de menor a mayor" : "Ordenar de mayor a menor"}
                        onClick={() => alOrdenar(siguiente)}
                        className={`-mx-1 flex min-h-8 items-center gap-1.5 rounded px-1 hover:text-azul ${activa ? "text-azul" : ""}`}
                      >
                        {c.titulo}
                        <Flecha aria-hidden size={14} className={activa ? "" : "opacity-50"} />
                      </button>
                    ) : c.titulo}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody role="rowgroup" className={a ? "@max-4xl:grid @max-4xl:gap-3 @max-4xl:p-3" : ""}>
            {filas.map((fila) => (
              <tr role="row" key={claveDe(fila)} className={`group transition-colors hover:bg-papel ${a ? "border-linea @max-4xl:grid @max-4xl:gap-x-6 @max-4xl:gap-y-2 @max-4xl:rounded-lg @max-4xl:border @max-4xl:p-4 @xl:grid-cols-2 @4xl:border-b @4xl:last:border-b-0" : "border-b border-linea last:border-b-0"}`}>
                {columnas.map((c, i) => (
                  <td
                    key={c.clave}
                    role="cell"
                    className={a
                      ? `min-w-0 @4xl:px-4 @4xl:py-2.5 ${c.acciones ? "@4xl:text-right" : i === 0 ? "@max-4xl:col-span-full @max-4xl:mb-1 @max-4xl:border-b @max-4xl:border-linea @max-4xl:pb-2.5 @max-4xl:text-base" : "@max-4xl:grid @max-4xl:grid-cols-[7.5rem_minmax(0,1fr)] @max-4xl:gap-2"}`
                      : `px-4 py-2.5 ${i === 0 ? "sticky left-0 max-w-44 bg-superficie group-hover:bg-papel sm:max-w-none" : ""}`}
                  >
                    {a && i > 0 && !c.acciones && <span aria-hidden className="text-gris @4xl:hidden">{c.titulo}</span>}
                    <div className="min-w-0 wrap-break-word">{c.celda(fila)}</div>
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
