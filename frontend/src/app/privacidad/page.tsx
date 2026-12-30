import type { Metadata } from "next";
import { PaginaLegal } from "@/modulos/sitio/PaginaLegal";

export const metadata: Metadata = { title: "Política de privacidad | NubeCarga" };

export default function Pagina() {
  return <PaginaLegal pagina="privacidad" />;
}
