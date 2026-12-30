import type { Metadata } from "next";
import { FichaDeConcepto } from "@/modulos/tarifario/FichaDeConcepto";

export const metadata: Metadata = { title: "Ficha de costo | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/tarifario/costos/[codigo]">) {
  const { codigo } = await params;
  return <FichaDeConcepto key={codigo} clase="costos" codigo={codigo} />;
}
