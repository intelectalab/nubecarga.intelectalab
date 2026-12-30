import type { Metadata } from "next";
import { PantallaConductores } from "@/modulos/maestros/conductores/PantallaConductores";

export const metadata: Metadata = { title: "Conductores | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaConductores />;
}
