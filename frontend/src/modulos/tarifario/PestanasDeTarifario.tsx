"use client";

import { useSesion } from "@/components/marco/sesion";
import { Pestanas } from "@/components/ui";

/** Quien no puede ver tarifas solo entra a Rutas, y para una sola parte no hacen falta pestañas. */
export function PestanasDeTarifario() {
  const { puede } = useSesion();
  if (!puede("VER_TARIFAS")) return null;
  return (
    <Pestanas descripcion="Partes de Tarifario y cotizaciones" pestanas={[
      { ruta: "/panel/tarifario", nombre: "Tarifas" },
      { ruta: "/panel/tarifario/cotizaciones", nombre: "Cotizaciones", pronto: true },
      { ruta: "/panel/tarifario/simulador", nombre: "Simulador de flete", pronto: true },
      ...(puede("VER_RUTAS") ? [{ ruta: "/panel/tarifario/rutas", nombre: "Rutas" }] : []),
    ]} />
  );
}
