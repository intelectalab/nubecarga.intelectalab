import type { Metadata } from "next";
import { PantallaTerceros } from "@/modulos/viajes/terceros/PantallaTerceros";

export const metadata: Metadata = { title: "Transportistas contratados | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaTerceros />;
}
