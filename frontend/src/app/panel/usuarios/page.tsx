import type { Metadata } from "next";
import { PantallaUsuarios } from "@/modulos/acceso/usuarios/PantallaUsuarios";

export const metadata: Metadata = { title: "Usuarios y roles | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function PaginaUsuarios() {
  return <PantallaUsuarios />;
}
