import type { Metadata } from "next";
import { PantallaPlanPorEmpresa } from "@/modulos/superadmin/plan/PantallaPlanPorEmpresa";

export const metadata: Metadata = { title: "Plan de cada empresa | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaPlanPorEmpresa />;
}
