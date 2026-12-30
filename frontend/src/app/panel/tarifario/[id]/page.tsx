import type { Metadata } from "next";
import { FichaDeTarifa } from "@/modulos/tarifario/FichaDeTarifa";

export const metadata: Metadata = { title: "Ficha de tarifa | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/tarifario/[id]">) {
  const { id } = await params;
  return <FichaDeTarifa key={id} id={id} />;
}
