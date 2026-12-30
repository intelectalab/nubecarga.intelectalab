import type { Metadata } from "next";
import { FichaDeSolicitud } from "@/modulos/superadmin/solicitudes/FichaDeSolicitud";

export const metadata: Metadata = { title: "Solicitud | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/solicitudes/[id]">) {
  const { id } = await params;
  return <FichaDeSolicitud id={id} />;
}
