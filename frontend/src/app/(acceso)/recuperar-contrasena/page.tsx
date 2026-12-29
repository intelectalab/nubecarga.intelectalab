import type { Metadata } from "next";
import { FormularioRecuperar } from "@/modulos/acceso/FormularioRecuperar";

export const metadata: Metadata = { title: "Recuperar contraseña | NubeCarga" };

export default function PaginaRecuperar() {
  return <FormularioRecuperar />;
}
