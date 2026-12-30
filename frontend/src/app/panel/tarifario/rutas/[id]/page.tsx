import type { Metadata } from "next";
import { FichaDeRuta } from "@/modulos/maestros/rutas/FichaDeRuta";

export const metadata: Metadata = { title: "Ficha de ruta | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/tarifario/rutas/[id]">) {
  const { id } = await params;
  return <FichaDeRuta id={id} />;
}
