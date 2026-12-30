import type { Metadata } from "next";
import { PantallaPlanes } from "@/modulos/superadmin/pagina/PantallaPlanes";

export const metadata: Metadata = { title: "Planes | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaPlanes />;
}
