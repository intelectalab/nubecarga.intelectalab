import type { Metadata } from "next";
import { PantallaMiCuenta } from "@/modulos/acceso/cuenta/PantallaMiCuenta";

export const metadata: Metadata = { title: "Mi cuenta | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaMiCuenta />;
}
