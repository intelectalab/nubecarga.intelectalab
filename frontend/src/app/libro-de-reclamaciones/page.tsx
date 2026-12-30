import type { Metadata } from "next";
import { FormularioDeReclamacion } from "@/modulos/sitio/FormularioDeReclamacion";
import { leerContenido } from "@/modulos/sitio/leerContenido";
import { MarcoPublico } from "@/modulos/sitio/MarcoPublico";

export const metadata: Metadata = { title: "Libro de reclamaciones | NubeCarga", description: "Registre un reclamo o una queja sobre el servicio de NubeCarga." };

export default async function PaginaDelLibro() {
  const contenido = await leerContenido();
  return (
    <MarcoPublico contenido={contenido}>
      <h1 className="text-3xl leading-tight font-extrabold tracking-tight text-azul sm:text-4xl">Libro de reclamaciones</h1>
      <FormularioDeReclamacion negocio={contenido?.negocio} privacidad={contenido?.legales.includes("PRIVACIDAD")} />
    </MarcoPublico>
  );
}
