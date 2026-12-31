"use client";

import { useSesion } from "@/components/marco/sesion";
import { EnlaceBoton, Etiqueta, Tarjeta } from "@/components/ui";
import { RUTA, type FichaViaje } from "../viajes/tipos";
import type { Seguimiento } from "../viajes/seguimiento/tipos";
import { ESTADOS_DE_GUIA } from "./tipos";

/** En la ficha de la orden: cómo está su guía y qué falta hacer. */
export function TarjetaDeGuia({ v, guia }: { v: FichaViaje; guia: Seguimiento["guia"] }) {
  const emite = useSesion().puede("EMITIR_GRE");
  const { emitida } = guia;
  const programado = v.estado === "PROGRAMADO";
  return (
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
        <h3 className="font-bold text-azul">Guía de remisión</h3>
        {emitida ? <Etiqueta tono={ESTADOS_DE_GUIA[emitida.estado].tono}>{ESTADOS_DE_GUIA[emitida.estado].nombre}</Etiqueta> : programado && <Etiqueta tono="alerta">Sin emitir</Etiqueta>}
      </div>
      <div className="grid gap-3 p-4">
        {emitida ? (
          <>
            <p>{emitida.numero ? <strong className="tabular-nums">{emitida.numero}</strong> : "Todavía sin número."}{emitida.prueba && <span className="block text-sm text-alerta-texto">Es de prueba: no tiene validez.</span>}</p>
            {programado && emitida.vigente && <p className="text-sm text-gris">Para editar, mover o anular la orden, primero hay que anular la guía.</p>}
          </>
        ) : v.es_de_tercero ? <p className="text-gris">{guia.numero ? <>El transportista lleva la guía <strong className="text-tinta">{guia.numero}</strong>.</> : "La emite el transportista contratado. Su número se escribe al registrar la salida."}</p>
          : guia.numero ? <p>Lleva la guía <strong className="tabular-nums">{guia.numero}</strong>, emitida fuera de NubeCarga.</p>
            : programado ? <p className="text-gris">Esta orden no tiene guía emitida. No puede salir sin ella o sin registrar por qué va sin guía.</p>
              : <p className="text-gris">Este traslado no tiene guía.</p>}
        {emite && !v.es_de_tercero && (emitida || programado) && (
          <EnlaceBoton href={`${RUTA}/${v.id}/guia`} tamano="chico" tono={emitida?.vigente ? "linea" : "principal"} className="w-fit">{emitida ? emitida.vigente ? "Ver la guía" : programado ? "Revisar y emitir otra" : "Ver la guía" : "Ir a emitir la guía"}</EnlaceBoton>
        )}
      </div>
    </Tarjeta>
  );
}
