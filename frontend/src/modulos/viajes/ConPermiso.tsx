"use client";

import type { ReactNode } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso } from "@/components/ui";

/** Solo evita mostrar una pantalla que no cargará: quien decide es la API. */
export function ConPermiso({ para = "VER_VIAJES", children }: { para?: "VER_VIAJES" | "PROGRAMAR_VIAJES"; children: ReactNode }) {
  if (useSesion().puede(para)) return children;
  return <Aviso tono="alerta" titulo={para === "VER_VIAJES" ? "No tiene permiso para ver los viajes" : "No tiene permiso para programar viajes"}>Pídalo al administrador de su empresa.</Aviso>;
}
