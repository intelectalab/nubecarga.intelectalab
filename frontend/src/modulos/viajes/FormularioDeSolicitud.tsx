"use client";

import { useState } from "react";
import { Aviso, Boton, Campo, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { hoy } from "@/lib/fechas";
import { useAvisoAlSalir } from "@/lib/useAvisoAlSalir";
import { CAMPOS_DE_CARGA, cargaInicial, conLoGuardado, envioDeCarga, faltaDeCarga, malEscritos, type ErroresDeCarga } from "./carga";
import { CamposDeCarga } from "./CamposDeCarga";
import type { FichaSolicitud, Opciones } from "./tipos";

export function FormularioDeSolicitud({ opciones: todas, guardada, alGuardar, alCancelar }: { opciones: Opciones; guardada?: FichaSolicitud; alGuardar: (s: { id: string; numero: string }) => void; alCancelar?: () => void }) {
  const opciones = conLoGuardado(todas, guardada);
  const [datos, setDatos] = useState(() => ({ ...cargaInicial(opciones, guardada), fecha_requerida: guardada?.fecha_requerida ?? "" }));
  const [errores, setErrores] = useState<ErroresDeCarga & { fecha_requerida?: string }>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [guardando, setGuardando] = useState(false);
  const [sinGuardar, setSinGuardar] = useState(false);
  useAvisoAlSalir(sinGuardar);

  const cambiar = (cambio: Partial<typeof datos>) => {
    setDatos((antes) => ({ ...antes, ...cambio }));
    setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((c) => [c, undefined])) }));
    setSinGuardar(true);
  };

  async function guardar() {
    const nuevos = { ...faltaDeCarga(datos, opciones), fecha_requerida: !datos.fecha_requerida ? "Elija para cuándo lo necesita." : datos.fecha_requerida < hoy() ? "Elija una fecha desde hoy." : undefined };
    setErrores(nuevos);
    setFalla(undefined);
    if (Object.values(nuevos).some(Boolean)) return;
    setGuardando(true);
    try {
      const s = await pedir<{ id: string; numero: string }>(guardada ? `/solicitudes-flete/${guardada.id}` : "/solicitudes-flete", { metodo: guardada ? "PUT" : "POST", datos: { ...envioDeCarga(datos, opciones), fecha_requerida: datos.fecha_requerida } });
      setSinGuardar(false);
      alGuardar(s);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      const clave = nueva.campo && (CAMPOS_DE_CARGA[nueva.campo] ?? nueva.campo);
      if (clave && clave in datos) setErrores({ [clave]: nueva.message });
      else setFalla(nueva);
      setGuardando(false);
    }
  }

  return (
    <Tarjeta className="max-w-4xl">
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Datos del pedido</h3>
      <div className="grid grid-cols-1 gap-5 p-4">
        <CamposDeCarga datos={datos} errores={{ ...malEscritos(datos, opciones), ...Object.fromEntries(Object.entries(errores).filter(([, e]) => e)) }} opciones={opciones} ocupado={guardando} fijadoPor={guardada?.cotizacion ? `la cotización ${guardada.cotizacion}` : undefined} cambiar={cambiar}>
          <Campo etiqueta="Para cuándo lo necesita" type="date" min={hoy()} value={datos.fecha_requerida} error={errores.fecha_requerida} disabled={guardando} onChange={(e) => cambiar({ fecha_requerida: e.target.value })} />
        </CamposDeCarga>
      </div>
      <div className="grid gap-3 border-t border-linea p-4">
        {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
        {Object.values(errores).some(Boolean) && <p role="alert" className="text-sm text-critico">Revise los datos marcados en rojo.</p>}
        <div className="flex flex-wrap justify-end gap-3">
          {alCancelar && <Boton tono="linea" disabled={guardando} onClick={alCancelar}>Cancelar</Boton>}
          <Boton cargando={guardando && "Guardando…"} onClick={guardar}>{guardada ? "Guardar cambios" : "Registrar solicitud"}</Boton>
        </div>
      </div>
    </Tarjeta>
  );
}
