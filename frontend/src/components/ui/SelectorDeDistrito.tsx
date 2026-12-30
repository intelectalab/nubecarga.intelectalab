"use client";

import { lugares, useUbigeos } from "@/lib/useUbigeos";
import { Aviso } from "./Aviso";
import { Boton } from "./Boton";
import { Selector } from "./Selector";

/**
 * Departamento, provincia y distrito del INEI.
 * El valor es el código elegido hasta el momento: 2 cifras, 4 o las 6 del distrito. Vacío si no eligió nada.
 */
export function SelectorDeDistrito({ valor, alCambiar, error }: { valor: string; alCambiar: (codigo: string) => void; error?: string }) {
  const { ubigeos, error: falla, reintentar } = useUbigeos();
  const [departamento, provincia] = [valor.slice(0, 2), valor.length >= 4 ? valor.slice(0, 4) : ""];
  const opciones = (largo: 2 | 4 | 6, dentroDe?: string) => lugares(ubigeos, largo, dentroDe).map((l) => <option key={l.codigo} value={l.codigo}>{l.nombre}</option>);

  if (falla) {
    return (
      <div>
        <Aviso tono="critico" className="mb-3" titulo="No se pudo cargar la lista de distritos">{falla.message}</Aviso>
        <Boton tono="linea" tamano="chico" onClick={reintentar}>Volver a intentar</Boton>
      </div>
    );
  }
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <Selector etiqueta="Departamento" disabled={!ubigeos} value={departamento} onChange={(e) => alCambiar(e.target.value)}>
        <option value="">{ubigeos ? "Sin elegir" : "Cargando…"}</option>
        {opciones(2)}
      </Selector>
      <Selector etiqueta="Provincia" disabled={!departamento || !ubigeos} value={provincia} onChange={(e) => alCambiar(e.target.value || departamento)}>
        <option value="">Sin elegir</option>
        {departamento && opciones(4, departamento)}
      </Selector>
      <Selector etiqueta="Distrito" className="sm:col-span-2" disabled={!provincia || !ubigeos} error={error} value={valor.length === 6 ? valor : ""} onChange={(e) => alCambiar(e.target.value || provincia)}>
        <option value="">Sin elegir</option>
        {provincia && opciones(6, provincia)}
      </Selector>
    </div>
  );
}
