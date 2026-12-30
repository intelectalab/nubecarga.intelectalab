import type { Metadata } from "next";
import { leerBlog, leerContenido } from "@/modulos/sitio/leerContenido";
import { MarcoPublico } from "@/modulos/sitio/MarcoPublico";
import { TarjetaDeArticulo } from "@/modulos/sitio/TarjetaDeArticulo";

export const metadata: Metadata = { title: "Blog | NubeCarga", description: "Normativa, costos y operación del transporte de carga en el Perú." };

export default async function PaginaDelBlog() {
  const [entradas, contenido] = await Promise.all([leerBlog(), leerContenido()]);
  return (
    <MarcoPublico contenido={contenido} ancho="max-w-[1180px]">
      <p className="mb-2.5 font-titulo text-sm font-bold text-rojo">Blog</p>
      <h1 className="max-w-[24ch] text-3xl leading-tight font-extrabold tracking-tight text-azul sm:text-4xl">Normativa, costos y operación del transporte de carga</h1>
      <p className="mt-3.5 mb-9 max-w-[62ch] text-lg text-gris">Lo que un transportista peruano necesita entender para no pagar multas ni perder plata en rutas que parecen rentables.</p>
      {entradas === null && <p>No pudimos cargar los artículos. Vuelva a intentar en unos minutos.</p>}
      {entradas?.length === 0 && <p>Estamos preparando los primeros artículos.</p>}
      <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{entradas?.map((e) => <TarjetaDeArticulo key={e.slug} entrada={e} />)}</div>
    </MarcoPublico>
  );
}
