import type { Metadata } from "next";
import { FormularioIngreso } from "@/modulos/acceso/FormularioIngreso";

export const metadata: Metadata = { title: "Ingresar | NubeCarga" };

export default function PaginaIngresar() {
  return <FormularioIngreso />;
}
