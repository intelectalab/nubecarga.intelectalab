import type { Metadata } from "next";
import { PantallaRecargosYCostos } from "@/modulos/tarifario/PantallaRecargosYCostos";

export const metadata: Metadata = { title: "Recargos y costos | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaRecargosYCostos />;
}
