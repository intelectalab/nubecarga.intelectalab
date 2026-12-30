import type { Metadata } from "next";
import { PantallaPermisos } from "@/modulos/acceso/usuarios/PantallaPermisos";

export const metadata: Metadata = { title: "Matriz de permisos | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaPermisos />;
}
