import type { Metadata } from "next";
import { FichaDeViaje } from "@/modulos/viajes/FichaDeViaje";
import { propuestaDe } from "@/modulos/viajes/tipos";

export const metadata: Metadata = { title: "Ficha de orden de viaje | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params, searchParams }: PageProps<"/panel/viajes/[id]">) {
  const { id } = await params;
  const { unidad, dia } = await searchParams;
  return <FichaDeViaje key={`${id}${unidad ?? ""}${dia ?? ""}`} id={id} propuesta={propuestaDe(unidad, dia)} />;
}
