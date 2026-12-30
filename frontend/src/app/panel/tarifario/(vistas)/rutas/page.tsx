import type { Metadata } from "next";
import { PantallaRutas } from "@/modulos/maestros/rutas/PantallaRutas";

export const metadata: Metadata = { title: "Rutas | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaRutas />;
}
