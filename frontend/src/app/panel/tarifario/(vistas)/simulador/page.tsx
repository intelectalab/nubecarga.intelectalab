import type { Metadata } from "next";
import { PantallaSimulador } from "@/modulos/tarifario/PantallaSimulador";

export const metadata: Metadata = { title: "Simulador de flete | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaSimulador />;
}
