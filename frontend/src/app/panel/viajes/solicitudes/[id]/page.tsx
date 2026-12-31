import type { Metadata } from "next";
import { FichaDeSolicitud } from "@/modulos/viajes/FichaDeSolicitud";

export const metadata: Metadata = { title: "Ficha de solicitud | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/viajes/solicitudes/[id]">) {
  const { id } = await params;
  return <FichaDeSolicitud key={id} id={id} />;
}
