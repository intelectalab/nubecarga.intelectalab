"use client";

import { useSesion } from "@/components/marco/sesion";
import { Boton, EnlaceBoton, Etiqueta, Tarjeta } from "@/components/ui";
import { RUTA, type FichaViaje } from "../viajes/tipos";
import type { Seguimiento } from "../viajes/seguimiento/tipos";
import { ESTADOS_DE_GUIA } from "./tipos";

/** En la ficha de la orden: cómo está su guía y qué falta hacer. */
export function TarjetaDeGuia({ v, s, alAnotar }: { v: FichaViaje; s: Seguimiento; /** Abre los documentos de la carga; sin ella, no se cambian. */ alAnotar?: () => void }) {
  const emite = useSesion().puede("EMITIR_GRE");
  const { guia, sustento } = s;
  const { emitida } = guia;
  const programado = v.estado === "PROGRAMADO";
  const enCamino = v.estado === "EN_RUTA" || v.estado === "INCIDENCIA";
  // En camino solo se vuelven a anotar documentos si la guía se dio de baja y falta la nueva.
  const pideOtra = enCamino && !emitida?.vigente && s.puede.anotar_documentos;
  const enlace = emitida?.vigente || !(programado || pideOtra) ? "Ver la guía" : emitida || pideOtra ? "Revisar y emitir otra" : "Ir a emitir la guía";
  return (
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-2 border-b border-linea px-4 py-3">
        <h3 className="font-bold text-azul">{v.carga_propia ? "Guía del remitente" : "Guía de remisión"}</h3>
        {emitida ? <Etiqueta tono={ESTADOS_DE_GUIA[emitida.estado].tono}>{ESTADOS_DE_GUIA[emitida.estado].nombre}</Etiqueta> : (programado || pideOtra) && <Etiqueta tono="alerta">Sin emitir</Etiqueta>}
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
              : <p className="text-gris">{pideOtra ? "La guía anterior se dio de baja. Hace falta otra para seguir el viaje." : "Este traslado no tiene guía."}</p>}
        {!v.es_de_tercero && (alAnotar || sustento.documentos.length > 0) && (
          <div className="border-t border-linea pt-3">
            <h4 className="text-sm text-gris">Documentos de la carga</h4>
            {sustento.documentos.length > 0
              ? <ul className="mt-0.5">{sustento.documentos.map((d) => <li key={d.tipo + d.numero} className="wrap-anywhere"><span className="font-medium tabular-nums">{d.numero}</span> <span className="text-sm text-gris">{d.nombre}</span></li>)}</ul>
              : <p className="mt-0.5">{v.carga_propia ? "Sin anotar. Si hay factura, anótela." : sustento.remitente_sin_guia ? "Falta el comprobante que sustenta la carga." : "Falta la guía del remitente."}</p>}
            {sustento.remitente_sin_guia && <p className="text-sm text-gris">El remitente no está obligado a emitir guía.</p>}
            {alAnotar && <Boton tono="linea" tamano="chico" className="mt-2" onClick={alAnotar}>{sustento.documentos.length ? "Cambiar documentos" : "Anotar documentos"}</Boton>}
          </div>
        )}
        {emite && !v.es_de_tercero && (emitida || programado || pideOtra || s.eventos_de_guia > 0 || (enCamino && guia.numero)) && (
          <EnlaceBoton href={`${RUTA}/${v.id}/guia`} tamano="chico" tono={enlace === "Ver la guía" ? "linea" : "principal"} className="w-fit">{enlace}</EnlaceBoton>
        )}
      </div>
    </Tarjeta>
  );
}
