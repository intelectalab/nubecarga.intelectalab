import type { Metadata } from "next";
import { PantallaEmpresas } from "@/modulos/superadmin/empresas/PantallaEmpresas";

export const metadata: Metadata = { title: "Empresas | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaEmpresas />;
}
