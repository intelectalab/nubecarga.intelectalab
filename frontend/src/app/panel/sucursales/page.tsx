import type { Metadata } from "next";
import { PantallaSucursales } from "@/modulos/acceso/sucursales/PantallaSucursales";

export const metadata: Metadata = { title: "Sucursales | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaSucursales />;
}
