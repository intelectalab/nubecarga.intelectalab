import type { Metadata } from "next";
import { PantallaInicio } from "@/modulos/superadmin/PantallaInicio";

export const metadata: Metadata = { title: "Inicio | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaInicio />;
}
