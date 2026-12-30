import { notFound } from "next/navigation";
import { leerContenido, leerLegal } from "./leerContenido";
import { MarcoPublico } from "./MarcoPublico";
import { TextoPublicado } from "./TextoPublicado";

const DIA = new Intl.DateTimeFormat("es-PE", { dateStyle: "long", timeZone: "America/Lima" });

export async function PaginaLegal({ pagina }: { pagina: "terminos" | "privacidad" }) {
  const [documento, contenido] = await Promise.all([leerLegal(pagina), leerContenido()]);
  if (!documento) notFound();
  return (
    <MarcoPublico contenido={contenido}>
      <h1 className="text-3xl leading-tight font-extrabold tracking-tight text-azul sm:text-4xl">{documento.titulo}</h1>
      <p className="mt-2 mb-8 text-gris">Versión {documento.version}, vigente desde el {DIA.format(new Date(documento.publicado))}</p>
      <TextoPublicado texto={documento.cuerpo} />
    </MarcoPublico>
  );
}
