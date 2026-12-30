import type { Metadata } from "next";
import { EditorLegal } from "@/modulos/superadmin/pagina/EditorLegal";

export const metadata: Metadata = { title: "Documento legal | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/legales/[id]">) {
  const { id } = await params;
  return <EditorLegal key={id} id={id} />;
}
