import type { Metadata } from "next";
import { NuevoViaje } from "@/modulos/viajes/NuevoViaje";
import { propuestaDe } from "@/modulos/viajes/tipos";

export const metadata: Metadata = { title: "Nueva orden de viaje | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ searchParams }: PageProps<"/panel/viajes/nueva">) {
  const { solicitud, unidad, dia } = await searchParams;
  const origen = typeof solicitud === "string" ? solicitud : undefined;
  return <NuevoViaje key={`${origen ?? "vacia"}${unidad ?? ""}${dia ?? ""}`} solicitud={origen} propuesta={propuestaDe(unidad, dia)} />;
}
