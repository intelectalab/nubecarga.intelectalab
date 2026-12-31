import type { Metadata } from "next";
import { PantallaSolicitudes } from "@/modulos/viajes/PantallaSolicitudes";

export const metadata: Metadata = { title: "Solicitudes de flete | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaSolicitudes />;
}
