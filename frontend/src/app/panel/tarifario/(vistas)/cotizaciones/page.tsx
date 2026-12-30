import type { Metadata } from "next";
import { PantallaCotizaciones } from "@/modulos/tarifario/cotizaciones/PantallaCotizaciones";

export const metadata: Metadata = { title: "Cotizaciones | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaCotizaciones />;
}
