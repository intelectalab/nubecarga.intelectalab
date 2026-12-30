import type { Metadata } from "next";
import { PantallaBlog } from "@/modulos/superadmin/blog/PantallaBlog";

export const metadata: Metadata = { title: "Blog | NubeCarga" };

// El marco muestra la página recién cuando la API confirma la sesión.
export const instant = false;

export default function Pagina() {
  return <PantallaBlog />;
}
