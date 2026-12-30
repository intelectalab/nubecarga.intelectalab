import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { EnlaceBoton } from "@/components/ui";
import { leerArticulo, leerContenido } from "@/modulos/sitio/leerContenido";
import { MarcoPublico } from "@/modulos/sitio/MarcoPublico";
import { datosDe, ImagenDePortada, TarjetaDeArticulo } from "@/modulos/sitio/TarjetaDeArticulo";
import { TextoPublicado } from "@/modulos/sitio/TextoPublicado";

// Las direcciones las crea el superadmin: no se conocen al compilar.
export const instant = false;

export async function generateMetadata({ params }: PageProps<"/blog/[slug]">): Promise<Metadata> {
  const a = await leerArticulo((await params).slug);
  if (!a) return { title: "Página no encontrada | NubeCarga" };
  return { title: `${a.titulo} | NubeCarga`, description: a.resumen, openGraph: { title: a.titulo, description: a.resumen, locale: "es_PE", type: "article", publishedTime: a.publicado } };
}

export default async function PaginaDeArticulo({ params }: PageProps<"/blog/[slug]">) {
  const [articulo, contenido] = await Promise.all([params.then((p) => leerArticulo(p.slug)), leerContenido()]);
  if (!articulo) notFound();
  return (
    <MarcoPublico contenido={contenido} ancho="max-w-[1180px]">
      <article className="mx-auto max-w-3xl">
        <p className="mb-6 print:hidden"><Link href="/blog" className="font-medium text-azul underline underline-offset-4">Todos los artículos</Link></p>
        <p className="mb-2 font-titulo text-sm font-bold text-rojo">{articulo.categoria.nombre}</p>
        <h1 className="text-3xl leading-tight font-extrabold tracking-tight wrap-anywhere text-azul sm:text-4xl">{articulo.titulo}</h1>
        <p className="mt-3 text-lg wrap-anywhere text-gris">{articulo.resumen}</p>
        <p className="mt-3 mb-7 text-sm text-gris">{datosDe(articulo)}</p>
        <ImagenDePortada entrada={articulo} className="mb-7 rounded-lg" />
        <div className="text-[17px]"><TextoPublicado texto={articulo.cuerpo} /></div>
      </article>
      <aside className="mx-auto mt-12 max-w-3xl rounded-lg border border-azul-borde bg-azul-tinte p-6 print:hidden">
        <h2 className="text-xl font-extrabold text-azul">¿Quiere revisarlo con una ruta suya?</h2>
        <p className="mt-2 mb-4">En la demostración vemos su caso y le decimos qué está disponible hoy en NubeCarga.</p>
        <EnlaceBoton href="/#demo" tono="marca">Pedir demostración</EnlaceBoton>
      </aside>
      {articulo.otras.length > 0 && (
        <section aria-labelledby="otras" className="mt-14 print:hidden">
          <h2 id="otras" className="mb-5 text-2xl font-extrabold tracking-tight">Siga leyendo</h2>
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{articulo.otras.map((e) => <TarjetaDeArticulo key={e.slug} entrada={e} />)}</div>
        </section>
      )}
    </MarcoPublico>
  );
}
