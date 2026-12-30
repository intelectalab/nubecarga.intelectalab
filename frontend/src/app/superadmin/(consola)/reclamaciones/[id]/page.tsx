import type { Metadata } from "next";
import { FichaDeReclamacion } from "@/modulos/superadmin/reclamaciones/FichaDeReclamacion";

export const metadata: Metadata = { title: "Hoja de reclamación | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/reclamaciones/[id]">) {
  const { id } = await params;
  return <FichaDeReclamacion key={id} id={id} />;
}
