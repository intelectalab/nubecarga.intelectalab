import type { Metadata } from "next";
import { NuevaCotizacion } from "@/modulos/tarifario/cotizaciones/NuevaCotizacion";

export const metadata: Metadata = { title: "Nueva cotización | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ searchParams }: PageProps<"/panel/tarifario/cotizaciones/nueva">) {
  const { desde } = await searchParams;
  const origen = typeof desde === "string" ? desde : undefined;
  return <NuevaCotizacion key={origen ?? "vacia"} desde={origen} />;
}
