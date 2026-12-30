import type { Metadata } from "next";
import { FichaDeUnidad } from "@/modulos/maestros/unidades/FichaDeUnidad";

export const metadata: Metadata = { title: "Ficha de unidad | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/unidades/[id]">) {
  const { id } = await params;
  return <FichaDeUnidad id={id} />;
}
