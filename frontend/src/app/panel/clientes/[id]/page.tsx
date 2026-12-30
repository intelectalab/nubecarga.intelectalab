import type { Metadata } from "next";
import { FichaDeCliente } from "@/modulos/maestros/clientes/FichaDeCliente";

export const metadata: Metadata = { title: "Ficha de cliente | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/panel/clientes/[id]">) {
  const { id } = await params;
  return <FichaDeCliente id={id} />;
}
