"use client";

import { useState, type ReactNode } from "react";
import { comoErrorDeApi, descargar, type ErrorDeApi } from "@/lib/api";
import type { useLista } from "@/lib/useLista";
import { Aviso } from "./Aviso";
import { Boton } from "./Boton";
import { Buscador } from "./Buscador";
import { Paginacion } from "./Paginacion";
import { Tabla, type Columna } from "./Tabla";
import { Tarjeta } from "./Tarjeta";

type Props<T, F extends Record<string, string>> = {
  titulo: string;
  lista: ReturnType<typeof useLista<T, F>>;
  columnas: Columna<T>[];
  claveDe: (fila: T) => string;
  /** Singular y plural de lo que se lista. */
  cosa: [string, string];
  buscador: string;
  /** Ruta de la API que genera el Excel con los mismos filtros. */
  exportacion: string;
  vacio: ReactNode;
  filtros?: ReactNode;
  acciones?: ReactNode;
  nota?: ReactNode;
  /** Resultado de la última acción, por ejemplo «Se guardaron los cambios». */
  hecho?: string;
  /** Ventanas de la pantalla. */
  children?: ReactNode;
};

/** Lista completa: título, acciones, buscador, filtros, tabla, páginas, Excel y sus estados de carga, vacío y error. */
export function Listado<T, F extends Record<string, string>>({ titulo, lista, columnas, claveDe, cosa, buscador, exportacion, vacio, filtros, acciones, nota, hecho, children }: Props<T, F>) {
  const [exportando, setExportando] = useState(false);
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function exportar() {
    setExportando(true);
    setFalla(undefined);
    try {
      await descargar(`${exportacion}?${lista.consulta}`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setExportando(false);
    }
  }

  return (
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-linea px-4 py-3">
        <h2 className="font-bold">{titulo}</h2>
        <div className="flex flex-wrap gap-2">
          <Boton tono="linea" tamano="chico" onClick={exportar} cargando={exportando && "Preparando…"} disabled={!lista.meta?.total}>Exportar a Excel</Boton>
          {acciones}
        </div>
      </div>
      <div className="flex flex-wrap gap-2 border-b border-linea px-4 py-3">
        <Buscador etiqueta={buscador} valor={lista.buscar} alBuscar={lista.escribir} className="w-full sm:w-80" />
        {filtros}
        {lista.hayFiltros && <Boton tono="linea" tamano="chico" onClick={lista.limpiar}>Limpiar filtros</Boton>}
      </div>

      {hecho && <Aviso tono="ok" className="m-4">{hecho}</Aviso>}
      {falla && <Aviso tono="critico" className="m-4" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}

      {lista.error && !lista.cargando ? (
        <div className="p-4">
          <Aviso tono="critico" className="mb-4" titulo={lista.error.partes.titulo}>{lista.error.partes.detalle}</Aviso>
          <Boton tono="linea" tamano="chico" onClick={lista.recargar}>Volver a intentar</Boton>
        </div>
      ) : (
        <>
          <Tabla descripcion={titulo} columnas={columnas} filas={lista.filas} claveDe={claveDe} orden={lista.orden} ordenOriginal={lista.ordenOriginal} alOrdenar={lista.ordenar} cargando={lista.cargando} vacio={vacio} />
          {lista.meta && <Paginacion meta={lista.meta} cosa={cosa} alIr={lista.irA} alCambiarTamano={lista.cambiarPorPagina} />}
        </>
      )}
      {nota && <p className="border-t border-linea px-4 py-3 text-sm text-gris">{nota}</p>}
      {children}
    </Tarjeta>
  );
}
