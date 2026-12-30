import type { Metadata } from "next";
import { PantallaEquipo } from "@/modulos/superadmin/equipo/PantallaEquipo";

export const metadata: Metadata = { title: "Usuarios del equipo | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaEquipo />;
}
