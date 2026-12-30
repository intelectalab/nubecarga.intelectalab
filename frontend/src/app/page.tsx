import type { Metadata } from "next";
import { Cabecera } from "@/modulos/sitio/Cabecera";
import { Flotantes } from "@/modulos/sitio/Flotantes";
import { enlaceDeWhatsApp, leerBlog, leerContenido } from "@/modulos/sitio/leerContenido";
import { Pie } from "@/modulos/sitio/Pie";
import { AvisoDelPlazo, Beneficios, Demostracion, Planes, Portada, Preguntas, Producto, PruebaSocial, UltimasEntradas, Valoraciones, Video } from "@/modulos/sitio/Secciones";

const titulo = "NubeCarga | Sistema para empresas de transporte de carga en el Perú";
const descripcion = "Flota, conductores, documentos y rutas en un solo sistema. Pida una demostración con una ruta suya.";

export const metadata: Metadata = { title: titulo, description: descripcion, openGraph: { title: titulo, description: descripcion, locale: "es_PE", type: "website" } };

export default async function PaginaPublica() {
  const [contenido, entradas] = await Promise.all([leerContenido(), leerBlog()]);
  const whatsapp = enlaceDeWhatsApp(contenido);
  return (
    <>
      <AvisoDelPlazo />
      <Cabecera />
      <main>
        <Portada />
        <PruebaSocial />
        <Video />
        <Beneficios />
        <Producto />
        <Valoraciones />
        <Planes planes={contenido?.planes} />
        <Preguntas />
        <UltimasEntradas entradas={entradas} />
        <Demostracion contenido={contenido} />
      </main>
      <Pie contenido={contenido} whatsapp={whatsapp} />
      <Flotantes whatsapp={whatsapp} />
    </>
  );
}
