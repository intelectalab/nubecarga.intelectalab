"use client";

import { PLANES_DE_INTERES } from "@/modulos/sitio/contenido";
import type { Plan } from "./pagina/tipos";
import { useDatos } from "./useDatos";

/** Las opciones de «plan de interés» con el nombre que hoy tiene cada plan. */
export function usePlanesDeInteres(): (readonly [string, string])[] {
  const { datos } = useDatos<Plan[]>("/superadmin/planes");
  return PLANES_DE_INTERES.map(([codigo, nombre]) => [codigo, datos?.find((p) => p.codigo === codigo)?.nombre ?? nombre] as const);
}
