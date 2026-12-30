import type { Metadata } from "next";
import { PantallaUnidades } from "@/modulos/maestros/unidades/PantallaUnidades";

export const metadata: Metadata = { title: "Unidades y remolques | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaUnidades />;
}
