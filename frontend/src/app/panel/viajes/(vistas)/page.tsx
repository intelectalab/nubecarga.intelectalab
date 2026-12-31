import type { Metadata } from "next";
import { PantallaViajes } from "@/modulos/viajes/PantallaViajes";

export const metadata: Metadata = { title: "Órdenes de viaje | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaViajes />;
}
