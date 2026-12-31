"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Boton, Campo, Confirmacion, Dialogo, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { RUTA_SOLICITUDES } from "./tipos";

/** En la ficha de una cotización aceptada: pasa sus datos a una solicitud sin volver a escribirlos. */
export function SolicitudDesdeCotizacion({ c }: { c: { id: string; numero: string | null; cliente: string; solicitud: { id: string; numero: string } | null } }) {
  const router = useRouter();
  const { puede } = useSesion();
  const [abierta, setAbierta] = useState(false);
  const [fecha, setFecha] = useState("");
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function crear() {
    if (!fecha || fecha < hoy()) return setError("Elija una fecha desde hoy.");
    setProcesando(true);
    setFalla(undefined);
    try {
      const s = await pedir<{ id: string; numero: string }>("/solicitudes-flete/desde-cotizacion", { metodo: "POST", datos: { cotizacion_id: c.id, fecha_requerida: fecha } });
      avisar(`Se creó la solicitud ${s.numero}.`);
      router.push(`${RUTA_SOLICITUDES}/${s.id}`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo === "fecha_requerida") setError(nueva.message);
      else setFalla(nueva);
      setProcesando(false);
    }
  }

  return (
    <Tarjeta className="flex flex-wrap items-center justify-between gap-3 p-4">
      <div className="min-w-0 flex-[1_1_16rem]">
        <h3 className="font-bold text-azul">El cliente aceptó</h3>
        <p className="text-sm text-gris">{c.solicitud ? <>Ya tiene la solicitud de flete <Link href={`${RUTA_SOLICITUDES}/${c.solicitud.id}`} className="font-medium text-azul hover:underline">{c.solicitud.numero}</Link>.</> : "Cree la solicitud de flete con estos datos y el precio acordado, sin volver a escribirlos."}</p>
      </div>
      {!c.solicitud && puede("PROGRAMAR_VIAJES") && <Boton tamano="chico" onClick={() => setAbierta(true)}>Crear solicitud de flete</Boton>}
      {abierta && (
        <Dialogo titulo="Crear solicitud de flete" alCerrar={() => setAbierta(false)} bloqueado={procesando}>
          {falla && <AvisoDeError error={falla} />}
          <Confirmacion accion="Crear solicitud" enCurso="Creando…" procesando={procesando} alCancelar={() => setAbierta(false)} alConfirmar={crear}>
            <p>Lleva el cliente, la ruta, la carga y el precio de {c.numero}. Las direcciones exactas se completan después.</p>
            <Campo etiqueta="Para cuándo lo necesita" type="date" min={hoy()} value={fecha} error={error} disabled={procesando} onChange={(e) => { setFecha(e.target.value); setError(undefined); }} />
          </Confirmacion>
        </Dialogo>
      )}
    </Tarjeta>
  );
}
