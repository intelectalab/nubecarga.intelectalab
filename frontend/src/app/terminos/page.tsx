import type { Metadata } from "next";
import { PaginaLegal } from "@/modulos/sitio/PaginaLegal";

export const metadata: Metadata = { title: "Términos y condiciones | NubeCarga" };

export default function Pagina() {
  return <PaginaLegal pagina="terminos" />;
}
