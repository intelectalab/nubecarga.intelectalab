import type { Metadata } from "next";
import { SesionActual } from "@/modulos/acceso/SesionActual";

export const metadata: Metadata = { title: "Inicio | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function PaginaPanel() {
  return <SesionActual />;
}
