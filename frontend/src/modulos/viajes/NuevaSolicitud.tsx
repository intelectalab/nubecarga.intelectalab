"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ConPermiso } from "./ConPermiso";
import { FormularioDeSolicitud } from "./FormularioDeSolicitud";
import { RUTA_SOLICITUDES, type Opciones } from "./tipos";

export function NuevaSolicitud() {
  return <ConPermiso para="PROGRAMAR_VIAJES"><Contenido /></ConPermiso>;
}

function Contenido() {
  const router = useRouter();
  const [opciones, setOpciones] = useState<Opciones>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    pedir<Opciones>("/viajes/opciones")
      .then((o) => { if (vigente) setOpciones(o); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  // Next guarda la página oculta al salir: sin esto, la próxima empezaría con los datos de la anterior.
  useEffect(() => () => setOpciones(undefined), []);

  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA_SOLICITUDES} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a solicitudes</Link>
      <h2 className="text-2xl font-extrabold tracking-tight text-azul">Nueva solicitud de flete</h2>
      {falla && <AvisoDeError error={falla} />}
      {!opciones && !falla && <p role="status" className="text-gris">Cargando el formulario…</p>}
      {opciones && <FormularioDeSolicitud opciones={opciones} alGuardar={(s) => { avisar(`Se registró la solicitud ${s.numero}.`); router.replace(`${RUTA_SOLICITUDES}/${s.id}`); }} />}
    </div>
  );
}
