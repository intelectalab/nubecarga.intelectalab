"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ConPermiso } from "./ConPermiso";
import { FormularioDeViaje } from "./FormularioDeViaje";
import { RUTA, RUTA_SOLICITUDES, type FichaSolicitud, type Opciones, type Propuesta } from "./tipos";

/** Vacía, o con los datos de una solicitud. */
export function NuevoViaje({ solicitud, propuesta }: { solicitud?: string; /** Donde se soltó en la programación. */ propuesta?: Propuesta }) {
  return <ConPermiso para="PROGRAMAR_VIAJES"><Contenido solicitud={solicitud} propuesta={propuesta} /></ConPermiso>;
}

function Contenido({ solicitud, propuesta }: { solicitud?: string; propuesta?: Propuesta }) {
  const router = useRouter();
  const [inicio, setInicio] = useState<{ opciones: Opciones; solicitud?: FichaSolicitud }>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    Promise.all([pedir<Opciones>("/viajes/opciones"), solicitud ? pedir<FichaSolicitud>(`/solicitudes-flete/${encodeURIComponent(solicitud)}`) : undefined])
      .then(([opciones, s]) => { if (vigente) setInicio({ opciones, solicitud: s }); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [solicitud]);

  // Next guarda la página oculta al salir: sin esto, la próxima empezaría con los datos de la anterior.
  useEffect(() => () => setInicio(undefined), []);

  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={solicitud ? `${RUTA_SOLICITUDES}/${solicitud}` : RUTA} className="w-fit text-sm font-medium text-azul hover:underline">{solicitud ? "← Volver a la solicitud" : "← Volver a órdenes de viaje"}</Link>
      <h2 className="text-2xl font-extrabold tracking-tight text-azul">Nueva orden de viaje</h2>
      {falla && <AvisoDeError error={falla} />}
      {!inicio && !falla && <p role="status" className="text-gris">Cargando el formulario…</p>}
      {inicio && (
        <FormularioDeViaje opciones={inicio.opciones} solicitud={inicio.solicitud} propuesta={propuesta} alGuardar={(v, programo) => {
          avisar(programo ? `Se programó la orden ${v.numero}.` : "Se guardó el borrador.");
          router.replace(`${RUTA}/${v.id}`);
        }} />
      )}
    </div>
  );
}
