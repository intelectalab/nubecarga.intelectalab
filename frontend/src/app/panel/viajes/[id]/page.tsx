import type { Metadata } from "next";
import { FichaDeViaje } from "@/modulos/viajes/FichaDeViaje";

export const metadata: Metadata = { title: "Ficha de orden de viaje | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/viajes/[id]">) {
  const { id } = await params;
  return <FichaDeViaje key={id} id={id} />;
}
