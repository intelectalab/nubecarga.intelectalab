import type { Metadata } from "next";
import { FichaDeConductor } from "@/modulos/maestros/conductores/FichaDeConductor";

export const metadata: Metadata = { title: "Ficha de conductor | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/conductores/[id]">) {
  const { id } = await params;
  return <FichaDeConductor id={id} />;
}
