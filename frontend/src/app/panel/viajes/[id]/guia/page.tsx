import type { Metadata } from "next";
import { PantallaDeGuia } from "@/modulos/guias/PantallaDeGuia";

export const metadata: Metadata = { title: "Guía de remisión | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/viajes/[id]/guia">) {
  const { id } = await params;
  return <PantallaDeGuia key={id} id={id} />;
}
