import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { PantallaProxima } from "@/modulos/superadmin/PantallaProxima";
import { PROXIMAS } from "@/modulos/superadmin/proximamente";

export const metadata: Metadata = { title: "Próximamente | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/[seccion]">) {
  const { seccion } = await params;
  if (!Object.hasOwn(PROXIMAS, seccion)) notFound();
  return <PantallaProxima seccion={PROXIMAS[seccion]} />;
}
