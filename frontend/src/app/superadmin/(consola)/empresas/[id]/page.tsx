import type { Metadata } from "next";
import { FichaDeEmpresa } from "@/modulos/superadmin/empresas/FichaDeEmpresa";

export const metadata: Metadata = { title: "Ficha de empresa | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/empresas/[id]">) {
  const { id } = await params;
  return <FichaDeEmpresa id={id} />;
}
