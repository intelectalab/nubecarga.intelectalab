import type { Metadata } from "next";
import { PantallaReclamaciones } from "@/modulos/superadmin/reclamaciones/PantallaReclamaciones";

export const metadata: Metadata = { title: "Libro de reclamaciones | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaReclamaciones />;
}
