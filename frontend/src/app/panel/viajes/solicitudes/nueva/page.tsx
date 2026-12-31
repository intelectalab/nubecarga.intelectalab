import type { Metadata } from "next";
import { NuevaSolicitud } from "@/modulos/viajes/NuevaSolicitud";

export const metadata: Metadata = { title: "Nueva solicitud de flete | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <NuevaSolicitud />;
}
