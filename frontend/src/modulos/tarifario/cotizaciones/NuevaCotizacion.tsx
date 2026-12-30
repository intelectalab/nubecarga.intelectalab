"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import type { RecargoPosible } from "../Resultado";
import { SinPermiso } from "../SinPermiso";
import { aDatos, FormularioDeCotizacion, type Inicio } from "./FormularioDeCotizacion";
import { leerSimulacion, nombreDe, RUTA, type FichaCotizacion, type OpcionesDeCotizacion } from "./tipos";

export async function pedirListas(): Promise<Inicio["listas"]> {
  const [opciones, recargos] = await Promise.all([pedir<OpcionesDeCotizacion>("/cotizaciones/opciones"), pedir<RecargoPosible[]>("/simulaciones/recargos")]);
  return { opciones, recargos };
}

/** Vacía, con lo que se simuló o con los datos de otra que se duplica. */
export function NuevaCotizacion({ desde }: { desde?: string }) {
  return useSesion().puede("VER_TARIFAS") ? <Contenido desde={desde} /> : <SinPermiso />;
}

function Contenido({ desde }: { desde?: string }) {
  const [inicio, setInicio] = useState<Inicio & { duplica?: FichaCotizacion }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const deOtra = desde && desde !== "simulador" ? desde : undefined;

  useEffect(() => {
    let vigente = true;
    Promise.all([pedirListas(), deOtra ? pedir<FichaCotizacion>(`/cotizaciones/${encodeURIComponent(deOtra)}`) : undefined])
      .then(([listas, otra]) => {
        if (!vigente) return;
        // Al duplicar, la validez y el motivo de vender bajo costo se deciden de nuevo.
        const datos = otra ? { ...aDatos(otra), valida_hasta: "", motivo: "" } : desde === "simulador" ? leerSimulacion() : {};
        setInicio({ listas, datos, duplica: otra });
      })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [desde, deOtra]);

  // Next guarda la página oculta al salir: sin esto, la próxima cotización empezaría con los datos de la anterior.
  useEffect(() => () => setInicio(undefined), []);

  return (
    <div className="grid grid-cols-1 gap-5">
      <Link href={RUTA} className="w-fit text-sm font-medium text-azul hover:underline">← Volver a cotizaciones</Link>
      <div>
        <h2 className="text-2xl font-extrabold tracking-tight text-azul">Nueva cotización</h2>
        {inicio?.duplica && <p className="mt-0.5 text-gris">Copia de {nombreDe(inicio.duplica)}, con los precios de hoy.</p>}
      </div>
      {falla && <AvisoDeError error={falla} />}
      {!inicio && !falla && <p role="status" className="text-gris">Cargando el formulario…</p>}
      {inicio && <FormularioDeCotizacion inicio={inicio} />}
    </div>
  );
}
