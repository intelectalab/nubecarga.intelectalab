"use client";

import { useState } from "react";
import { Boton, Etiqueta, Tarjeta } from "@/components/ui";
import { abrirArchivo } from "@/lib/abrirArchivo";
import { comoErrorDeApi, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { soles } from "../../tarifario/conceptos";
import { duracion, ESTADOS_DE_INCIDENCIA, type Incidencia } from "./tipos";

export type AccionDeIncidencia = "retorno" | "cierre" | "anular" | "evidencia";

export function Incidencias({ lista, gestiona, alAbrir }: { lista: Incidencia[]; gestiona: boolean; alAbrir: (accion: AccionDeIncidencia, i: Incidencia) => void }) {
  const [abriendo, setAbriendo] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  async function ver(i: Incidencia, evidencia: string) {
    setAbriendo(evidencia);
    setFalla(undefined);
    try {
      await abrirArchivo(`/incidencias/${i.id}/evidencias/${evidencia}/enlace`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    } finally {
      setAbriendo(undefined);
    }
  }

  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Incidencias</h3>
      {falla && <div className="px-4 pt-4"><AvisoDeError error={falla} /></div>}
      {lista.length === 0 && <p className="p-4 text-gris">No hay incidencias registradas.</p>}
      <ul className="divide-y divide-linea">
        {lista.map((i) => {
          const vigente = i.estado !== "CERRADA" && i.estado !== "ANULADA";
          const faltaFoto = i.exige_foto && !i.evidencias.some((e) => e.tipo === "FOTO");
          return (
            <li key={i.id} className="grid grid-cols-1 gap-2 p-4">
              <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <strong>{i.nombre}</strong><span className="text-sm text-gris tabular-nums">{i.numero}</span>
                <Etiqueta tono={ESTADOS_DE_INCIDENCIA[i.estado].tono}>{ESTADOS_DE_INCIDENCIA[i.estado].nombre}</Etiqueta>
                {i.detenida && <Etiqueta tono="critico">Unidad detenida</Etiqueta>}
              </p>
              <p className="text-sm wrap-anywhere text-gris"><span className="text-tinta tabular-nums">{fechaCompleta(i.fecha)}</span>{i.ubicacion && ` · ${i.ubicacion}`}{i.conductor && ` · Conducía ${i.conductor}`}</p>
              <p className="whitespace-pre-line wrap-anywhere">{i.descripcion}</p>
              {(i.minutos_detenido !== null || i.responsable) && (
                <p className="text-sm text-gris">
                  {i.minutos_detenido !== null && `Estuvo detenida ${duracion(i.minutos_detenido)}. `}
                  {i.responsable && `Por causa de: ${i.responsable.toLowerCase()}. Costo: ${soles(i.costo ?? 0)}.`}
                </p>
              )}
              {i.motivo_anulacion && <p className="text-sm text-gris">Anulada. Motivo: {i.motivo_anulacion}</p>}
              {i.evidencias.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                  {i.evidencias.map((e) => <li key={e.id}><Boton tono="linea" tamano="chico" title={e.archivo} cargando={abriendo === e.id && "Abriendo…"} onClick={() => ver(i, e.id)}>Ver {e.nombre.toLowerCase()}</Boton></li>)}
                </ul>
              )}
              {gestiona && i.estado !== "ANULADA" && (
                <div className="mt-1 flex flex-wrap items-center gap-2">
                  {i.detenida && <Boton tamano="chico" onClick={() => alAbrir("retorno", i)}>Retomó el viaje</Boton>}
                  <Boton tono="linea" tamano="chico" onClick={() => alAbrir("evidencia", i)}>Subir archivo</Boton>
                  {vigente && <>
                    <Boton tono="linea" tamano="chico" disabled={i.detenida || faltaFoto} onClick={() => alAbrir("cierre", i)}>Cerrar</Boton>
                    <Boton tono="linea" tamano="chico" onClick={() => alAbrir("anular", i)}>Anular</Boton>
                  </>}
                  {vigente && (i.detenida || faltaFoto) && <span className="text-sm text-gris">{i.detenida ? "Para cerrarla, la unidad debe haber retomado el viaje." : "Para cerrarla, suba al menos una foto."}</span>}
                </div>
              )}
            </li>
          );
        })}
      </ul>
    </Tarjeta>
  );
}
