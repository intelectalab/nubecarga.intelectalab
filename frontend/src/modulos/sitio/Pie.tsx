import { BookOpen } from "lucide-react";
import { cacheLife } from "next/cache";
import Image from "next/image";
import { connection } from "next/server";
import { Suspense } from "react";
import { leerEstado } from "@/lib/estado";
import { IconoDeWhatsApp } from "./IconoDeWhatsApp";
import type { Contenido } from "./leerContenido";
import { ANCHO } from "./Secciones";

/** Sin ruta, la página todavía no existe o no se ha publicado. */
const columnas = (contenido: Contenido | null): [string, [string, string?][]][] => [
  ["Producto", [["Viajes y programación", "/#viajes"], ["Detracción", "/#detraccion"], ["Liquidación", "/#liquidacion"], ["Flota", "/#flota"], ["Planes", "/#planes"]]],
  ["Recursos", [["Blog", "/blog"], ["Preguntas frecuentes", "/#preguntas"], ["Recorrido del producto", "/#video"], ["Demostración", "/#demo"]]],
  ["Empresa", [["Contacto", "/#demo"], ["Términos y condiciones", contenido?.legales.includes("TERMINOS") ? "/terminos" : undefined], ["Política de privacidad", contenido?.legales.includes("PRIVACIDAD") ? "/privacidad" : undefined], ["Libro de reclamaciones", "/libro-de-reclamaciones"]]],
];

/** Se consulta como mucho una vez por minuto, por más visitas que haya. */
async function servicioEnLinea() {
  "use cache";
  cacheLife("minutes");
  return Object.values(await leerEstado()).every(Boolean);
}

async function EstadoDelServicio() {
  await connection();
  const bien = await servicioEnLinea();
  return <><span aria-hidden className={`size-2 rounded-full ${bien ? "bg-ok" : "bg-critico"}`} />{bien ? "Servicio en línea" : "Servicio con problemas"}</>;
}

export function Pie({ contenido, whatsapp }: { contenido: Contenido | null; whatsapp?: string }) {
  const negocio = contenido?.negocio;
  return (
    <footer className="border-t border-linea bg-superficie pt-12 pb-24 sm:pb-8">
      <div className={ANCHO}>
        <div className="grid gap-9 sm:grid-cols-3 lg:grid-cols-[1.6fr_1fr_1fr_1fr]">
          <div className="sm:col-span-3 lg:col-span-1">
            <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="h-auto w-32" />
            <p className="mt-3 max-w-[40ch] text-sm text-gris">Gestión integral de transporte de carga. {negocio && `Un producto de ${negocio.razon_social}, RUC ${negocio.ruc}, Perú.`}</p>
            {negocio?.direccion && <p className="mt-2 max-w-[40ch] text-sm text-gris">{negocio.direccion}</p>}
            {negocio?.correo && <p className="mt-2 text-sm"><a href={`mailto:${negocio.correo}`} className="wrap-anywhere text-azul underline underline-offset-4">{negocio.correo}</a></p>}
            {whatsapp && <a href={whatsapp} target="_blank" rel="noopener noreferrer" className="mt-4 inline-flex min-h-11 items-center gap-2 rounded bg-whatsapp px-4 font-semibold text-superficie"><IconoDeWhatsApp className="size-5" />Escríbanos por WhatsApp</a>}
            {/* El reglamento pide un aviso fácil de reconocer en la página de inicio, con el enlace al libro. */}
            <a href="/libro-de-reclamaciones" className="mt-4 flex w-fit items-center gap-3 rounded border border-control p-3 hover:border-azul"><BookOpen aria-hidden size={30} className="shrink-0 text-azul" /><span><b className="block font-titulo text-azul">Libro de Reclamaciones</b><span className="text-sm text-gris">Registre aquí su reclamo o queja</span></span></a>
            <p className="mt-4 flex items-center gap-2 text-sm text-gris"><Suspense fallback="Revisando el servicio…"><EstadoDelServicio /></Suspense></p>
          </div>
          {columnas(contenido).map(([titulo, enlaces]) => (
            <nav key={titulo} aria-label={titulo}>
              <h2 className="mb-2 font-titulo text-sm font-bold text-gris">{titulo}</h2>
              <ul>{enlaces.map(([nombre, ruta]) => <li key={nombre} className="py-1.5">{ruta ? <a href={ruta} className="hover:text-azul hover:underline">{nombre}</a> : <span className="text-gris">{nombre} <span className="block text-sm">Próximamente</span></span>}</li>)}</ul>
            </nav>
          ))}
        </div>
        <div className="mt-9 flex flex-wrap justify-between gap-x-6 gap-y-2 border-t border-linea pt-5 text-sm text-gris"><p>© 2026 NubeCarga · nubecarga.com</p><p>Los testimonios, logos y datos de pantalla son de ejemplo.</p></div>
      </div>
    </footer>
  );
}
