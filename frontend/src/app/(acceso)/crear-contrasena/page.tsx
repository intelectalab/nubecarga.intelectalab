import type { Metadata } from "next";
import { FormularioCrearClave } from "@/modulos/acceso/FormularioCrearClave";

export const metadata: Metadata = { title: "Crear contraseña | NubeCarga", robots: { index: false } };

export default function PaginaCrear() {
  return <FormularioCrearClave />;
}
