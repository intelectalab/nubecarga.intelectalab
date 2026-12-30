import type { Metadata } from "next";
import { PantallaNegocio } from "@/modulos/superadmin/pagina/PantallaNegocio";

export const metadata: Metadata = { title: "Datos del negocio | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaNegocio />;
}
