import type { Metadata } from "next";
import { FichaDeCotizacion } from "@/modulos/tarifario/cotizaciones/FichaDeCotizacion";

export const metadata: Metadata = { title: "Ficha de cotización | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/tarifario/cotizaciones/[id]">) {
  const { id } = await params;
  return <FichaDeCotizacion key={id} id={id} />;
}
