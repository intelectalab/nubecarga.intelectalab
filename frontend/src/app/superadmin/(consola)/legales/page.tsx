import type { Metadata } from "next";
import { PantallaLegales } from "@/modulos/superadmin/pagina/PantallaLegales";

export const metadata: Metadata = { title: "Documentos legales | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaLegales />;
}
