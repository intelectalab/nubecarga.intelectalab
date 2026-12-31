import type { Metadata } from "next";
import { PantallaGuias } from "@/modulos/guias/PantallaGuias";

export const metadata: Metadata = { title: "Guías de remisión | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaGuias />;
}
