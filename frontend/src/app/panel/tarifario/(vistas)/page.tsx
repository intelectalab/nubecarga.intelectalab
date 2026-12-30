import type { Metadata } from "next";
import { PantallaTarifas } from "@/modulos/tarifario/PantallaTarifas";

export const metadata: Metadata = { title: "Tarifas | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaTarifas />;
}
