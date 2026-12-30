import type { Metadata } from "next";
import { EditorDeArticulo } from "@/modulos/superadmin/blog/EditorDeArticulo";

export const metadata: Metadata = { title: "Artículo | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default async function Pagina({ params }: PageProps<"/superadmin/blog/[id]">) {
  const { id } = await params;
  return <EditorDeArticulo key={id} id={id} />;
}
