import "server-only";
import { cacheLife } from "next/cache";
import type { Dinero } from "@/lib/dinero";

export type PlanPublicado = {
  codigo: string; nombre: string; para: string; nota: string | null; incluye: string[]; no_incluye: string | null; etiqueta: string | null;
  /** Null si NubeCarga decidió no mostrarlo. */
  precio: Dinero | null; modalidad: "MES" | "VEHICULO_MES";
};
export type Contenido = {
  negocio: { razon_social: string; ruc: string; direccion: string | null; correo: string | null; whatsapp: string | null };
  planes: PlanPublicado[];
  legales: ("TERMINOS" | "PRIVACIDAD")[];
};
export type Entrada = {
  slug: string; titulo: string; resumen: string; categoria: { codigo: string; nombre: string }; imagen: string | null; imagen_texto: string | null; publicado: string; minutos: number;
};
export type Articulo = Entrada & { cuerpo: string; otras: Entrada[] };
export type Legal = { titulo: string; cuerpo: string; version: number; publicado: string };

/** Lo que se administra en el superadmin. Se consulta como mucho una vez por minuto; si la API no responde, se reintenta pronto. */
async function leer<T>(ruta: string): Promise<T | null> {
  "use cache";
  try {
    const respuesta = await fetch(`${process.env.API_URL ?? "http://127.0.0.1:8030"}/api/v1${ruta}`, { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(8000) });
    if (!respuesta.ok && respuesta.status !== 404) throw new Error(`La API respondió ${respuesta.status}`);
    // `stale` es solo para quien ya navega el sitio. Con menos de 5 minutos, Next no deja la página lista antes del clic.
    cacheLife({ stale: 300, revalidate: 60, expire: 86400 });
    return respuesta.ok ? ((await respuesta.json()) as { data: T }).data : null;
  } catch (error) {
    console.error(`No se pudo leer ${ruta} para la página pública`, error);
    cacheLife({ stale: 30, revalidate: 5, expire: 86400 });
    return null;
  }
}

export const leerContenido = () => leer<Contenido>("/sitio");
export const leerLegal = (pagina: "terminos" | "privacidad") => leer<Legal>(`/sitio/legales/${pagina}`);

export const leerBlog = () => leer<Entrada[]>("/sitio/blog");
export const leerArticulo = async (slug: string) => (/^[a-z0-9-]{1,160}$/.test(slug) ? leer<Articulo>(`/sitio/blog/${slug}`) : null);

export const enlaceDeWhatsApp = (c: Contenido | null) =>
  c?.negocio.whatsapp ? `https://wa.me/${c.negocio.whatsapp}?text=${encodeURIComponent("Hola, quiero información sobre NubeCarga.")}` : undefined;
