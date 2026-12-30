import { Check, CirclePlay, Info, Star, X } from "lucide-react";
import type { ReactNode } from "react";
import { EnlaceBoton, Etiqueta, Tarjeta } from "@/components/ui";
import { dinero } from "@/lib/dinero";
import { BENEFICIOS, DESPACHO, ENTRADAS, MODULOS, PREGUNTAS, RECORRIDO, TESTIMONIOS, VENTAJAS } from "./contenido";
import { FormularioDemo } from "./FormularioDemo";
import type { Contenido, Entrada, PlanPublicado } from "./leerContenido";
import { MAQUETAS } from "./Maquetas";
import { TarjetaDeArticulo } from "./TarjetaDeArticulo";

export const ANCHO = "mx-auto w-full max-w-[1180px] px-5";
const Pronto = () => <Etiqueta tono="info">Próximamente</Etiqueta>;
const PedirDemostracion = ({ tono = "marca", className }: { tono?: "marca" | "linea"; className?: string }) => <EnlaceBoton href="#demo" tono={tono} className={className}>Pedir demostración</EnlaceBoton>;

function Lista({ puntos, className = "" }: { puntos: ReactNode[]; className?: string }) {
  return (
    <ul className={`grid gap-2.5 ${className}`}>
      {puntos.map((punto, i) => <li key={i} className="flex gap-2.5"><Check aria-hidden size={18} strokeWidth={2.75} className="mt-1 shrink-0 text-rojo" /><span>{punto}</span></li>)}
    </ul>
  );
}

function Seccion({ id, tema, titulo, texto, fondo = "", children }: { id: string; tema: string; titulo: string; texto?: string; fondo?: string; children: ReactNode }) {
  return (
    <section id={id} aria-labelledby={`${id}-titulo`} className={`scroll-mt-17 border-b border-linea py-14 sm:py-19 ${fondo}`}>
      <div className={ANCHO}>
        <div className="mb-9 max-w-[62ch]">
          <p className="mb-2.5 font-titulo text-sm font-bold text-rojo">{tema}</p>
          <h2 id={`${id}-titulo`} className="text-3xl leading-tight font-extrabold tracking-tight sm:text-4xl">{titulo}</h2>
          {texto && <p className="mt-3.5 text-lg text-gris">{texto}</p>}
        </div>
        {children}
      </div>
    </section>
  );
}

export function AvisoDelPlazo() {
  return (
    <p className="bg-critico px-5 py-2 text-center text-sm font-medium text-superficie">
      <b className="font-bold">28 de febrero de 2027:</b> vence la tolerancia de SUNAT para la GRE Transportista. <a href="#preguntas" className="whitespace-nowrap underline underline-offset-4">Qué significa para su flota</a>
    </p>
  );
}

export function Portada() {
  return (
    <section className="border-b border-linea bg-superficie">
      <div className={`${ANCHO} grid items-center gap-10 py-12 sm:py-16 lg:grid-cols-[1.05fr_.95fr] lg:gap-13`}>
        <div className="min-w-0">
          <p className="mb-4 text-sm font-semibold text-azul">TMS para transporte de carga en el Perú</p>
          <h1 className="text-4xl leading-[1.08] font-extrabold tracking-tight text-azul italic sm:text-[3.4rem]">Sus camiones ya salieron. <span className="block text-rojo">¿Sabe cuánto gana cada uno?</span></h1>
          <p className="mt-5 max-w-[50ch] text-lg text-gris">NubeCarga reúne viajes, flota y costos, la GRE a SUNAT y la detracción con el valor referencial. Sin intermediarios.</p>
          <Lista puntos={VENTAJAS} className="mt-6" />
          <div className="mt-7 flex flex-wrap gap-3">
            <PedirDemostracion />
            <EnlaceBoton href="#modulos" tono="linea">Ver el producto</EnlaceBoton>
          </div>
          <p className="mt-5 text-sm text-gris">Ya disponible: flota, conductores, documentos y rutas. La guía, la detracción y el costeo están en construcción.</p>
        </div>
        <figure className="min-w-0 overflow-hidden rounded-lg border border-linea bg-superficie shadow-xl">
          <figcaption className="flex items-center justify-between gap-3 border-b border-linea bg-papel px-4 py-3 font-titulo text-sm font-bold">Tablero de despacho de hoy <Etiqueta>Datos de ejemplo</Etiqueta></figcaption>
          <table className="w-full text-sm tabular-nums">
            <thead><tr className="border-b border-linea text-left text-gris">{["Unidad", "Ruta", "GRE", "Estado"].map((c, i) => <th key={c} className={`px-3 py-2.5 font-semibold sm:px-4 ${i === 3 ? "max-sm:hidden" : ""}`}>{c}</th>)}</tr></thead>
            <tbody>
              {DESPACHO.map((d) => (
                <tr key={d.placa} className={`border-b border-linea ${d.tono === "critico" ? "bg-critico-tinte" : ""}`}>
                  <td className="px-3 py-3 font-medium whitespace-nowrap sm:px-4">{d.placa}{"extra" in d && <span className="block text-xs font-normal text-gris">{d.extra}</span>}</td>
                  <td className="px-3 py-3 sm:px-4">{d.ruta}</td>
                  <td className="px-3 py-3 sm:px-4"><Etiqueta tono={d.tono}>{d.guia}</Etiqueta></td>
                  <td className="px-4 py-3 max-sm:hidden">{d.estado}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <dl className="grid grid-cols-3 divide-x divide-azul-borde bg-azul-tinte">
            {[["Margen del mes", "S/ 48,120"], ["Detracciones por depositar", "S/ 3,284"], ["Documentos por vencer", "4"]].map(([k, v]) => (
              <div key={k} className="flex flex-col justify-between px-3 py-3 sm:px-4"><dt className="text-xs text-gris">{k}</dt><dd className="mt-1 font-titulo text-base font-bold text-azul tabular-nums sm:text-lg">{v}</dd></div>
            ))}
          </dl>
        </figure>
      </div>
    </section>
  );
}

function Estrellas({ cuantas }: { cuantas: number }) {
  return <span role="img" aria-label={`${cuantas} de 5 estrellas`} className="flex gap-0.5 text-estrella">{Array.from({ length: 5 }, (_, i) => <Star key={i} aria-hidden size={16} fill={i < cuantas ? "currentColor" : "none"} />)}</span>;
}

export function PruebaSocial() {
  return (
    <section aria-label="Empresas de ejemplo" className="border-b border-linea bg-superficie">
      <div className={`${ANCHO} flex flex-wrap items-center justify-between gap-x-10 gap-y-5 py-7`}>
        <p className="flex items-center gap-3"><Estrellas cuantas={5} /><span className="text-sm text-gris">Valoración de clientes</span><Etiqueta>Ejemplo</Etiqueta></p>
        <ul className="flex flex-wrap items-center gap-x-7 gap-y-2 font-titulo font-bold text-gris">
          {["Transportes Sur", "Andina Cargo", "Logística Machu", "Grupo Tacna"].map((l) => <li key={l}>{l}</li>)}
          <li><Etiqueta>Logos de ejemplo</Etiqueta></li>
        </ul>
      </div>
    </section>
  );
}

export function Video() {
  return (
    <section id="video" aria-labelledby="video-titulo" className="scroll-mt-17 border-b border-linea bg-superficie">
      <div className={`${ANCHO} grid items-center gap-9 py-14 lg:grid-cols-[.85fr_1.15fr] lg:gap-12`}>
        <div>
          <p className="mb-2.5 font-titulo text-sm font-bold text-rojo">Vea cómo funcionará</p>
          <h2 id="video-titulo" className="text-3xl leading-tight font-extrabold tracking-tight">De la programación del día a la guía emitida, en 4 minutos</h2>
          <ol className="mt-5 grid gap-3">
            {RECORRIDO.map(([minuto, texto]) => <li key={minuto} className="flex gap-3 text-gris"><b className="w-10 shrink-0 font-titulo text-tinta tabular-nums">{minuto}</b>{texto}</li>)}
          </ol>
        </div>
        <div className="flex aspect-video flex-col overflow-hidden rounded-lg border border-linea bg-azul-tinte">
          <div className="grid flex-1 place-items-center"><CirclePlay aria-hidden size={72} strokeWidth={1.25} className="text-azul" /></div>
          <div className="flex flex-wrap items-center justify-between gap-2 bg-azul px-4 py-3.5 text-superficie"><p><b className="block font-titulo text-lg">Recorrido del producto</b><span className="text-sm text-lateral-texto">Se lo mostramos en vivo en la demostración</span></p><Etiqueta tono="info">Video próximamente</Etiqueta></div>
        </div>
      </div>
    </section>
  );
}

export function Beneficios() {
  return (
    <Seccion id="beneficios" tema="Beneficios" titulo="Lo que cambia en su operación" texto="No es un mapa con camiones moviéndose. Es el control del dinero y del papel que su operación necesita todos los días.">
      <div className="grid gap-px overflow-hidden rounded-lg border border-linea bg-linea sm:grid-cols-2 lg:grid-cols-3">
        {BENEFICIOS.map(({ icono: Icono, titulo, texto, pronto }) => (
          <div key={titulo} className="bg-superficie p-6">
            <div className="mb-4 flex items-center justify-between"><span className="grid size-10 place-items-center rounded bg-azul text-superficie"><Icono aria-hidden size={20} /></span>{pronto ? <Pronto /> : <Etiqueta tono="ok">Disponible</Etiqueta>}</div>
            <h3 className="text-lg leading-snug font-bold">{titulo}</h3>
            <p className="mt-2 leading-relaxed text-gris">{texto}</p>
          </div>
        ))}
      </div>
    </Seccion>
  );
}

export function Producto() {
  return (
    <Seccion id="modulos" tema="El producto" titulo="Cuatro piezas para el trabajo de todos los días" fondo="bg-superficie">
      <div className="divide-y divide-linea">
        {MODULOS.map((m, i) => (
          <article key={m.id} id={m.id} className="grid scroll-mt-17 items-center gap-7 py-11 first:pt-0 last:pb-0 lg:grid-cols-[1fr_1.12fr] lg:gap-13">
            <div className={i % 2 ? "lg:order-2" : ""}>
              <h3 className="text-2xl font-extrabold tracking-tight">{m.titulo}</h3>
              <p className="mt-2">{m.pronto ? <Pronto /> : <Etiqueta tono="ok">Disponible</Etiqueta>}</p>
              <p className="mt-3 mb-5 text-gris">{m.texto}</p>
              <Lista puntos={m.puntos.map((p) => (typeof p === "string" ? p : <>{p.texto} <Pronto /></>))} />
              <PedirDemostracion className="mt-6" />
            </div>
            {MAQUETAS[m.id]}
          </article>
        ))}
      </div>
    </Seccion>
  );
}

export function Valoraciones() {
  return (
    <Seccion id="valoraciones" tema="Valoraciones" titulo="Lo que buscamos que digan de nosotros" texto="Testimonios de ejemplo: las personas y empresas no son reales. Los reemplazaremos por los de nuestros clientes." fondo="bg-azul-tinte">
      <div className="grid gap-4.5 lg:grid-cols-3">
        {TESTIMONIOS.map((t) => (
          <Tarjeta key={t.nombre} className="flex flex-col p-6">
            <div className="mb-3 flex items-center justify-between"><Estrellas cuantas={t.estrellas} /><Etiqueta>Ejemplo</Etiqueta></div>
            <blockquote className="mb-5 flex-1 leading-relaxed">{t.texto}</blockquote>
            <div className="flex items-center gap-3"><span aria-hidden className="grid size-10 shrink-0 place-items-center rounded-full bg-azul font-titulo text-sm font-bold text-superficie">{t.iniciales}</span><p><b className="block font-semibold">{t.nombre}</b><span className="text-sm text-gris">{t.cargo}</span></p></div>
          </Tarjeta>
        ))}
      </div>
    </Seccion>
  );
}

const precioDe = (p: PlanPublicado) => p.precio
  ? <>{dinero(p.precio)} <span className="text-base font-medium text-gris">{p.modalidad === "MES" ? "/ mes" : "/ vehículo activo / mes"}</span></>
  : "Precio según su flota";

export function Planes({ planes }: { planes?: PlanPublicado[] }) {
  return (
    <Seccion id="planes" tema="Planes" titulo="Se cobra por vehículo activo, no por usuario" texto="Vehículo activo es la unidad con al menos un viaje registrado en el mes. Una unidad parada no se cobra, y queda escrito en el contrato.">
      <div className="grid gap-5 lg:grid-cols-3">
        {!planes && <p className="text-gris lg:col-span-3">No pudimos mostrar los planes en este momento. Pida una demostración y se los enviamos.</p>}
        {planes?.map((p) => (
          <div key={p.codigo} className={`flex flex-col rounded-lg bg-superficie p-6 ${p.etiqueta ? "border-2 border-azul shadow-xl" : "border border-linea"}`}>
            <div className="flex items-center justify-between gap-3"><h3 className="text-xl font-extrabold">{p.nombre}</h3>{p.etiqueta && <Etiqueta tono="info">{p.etiqueta}</Etiqueta>}</div>
            <p className="mt-1.5 text-gris lg:min-h-12">{p.para}</p>
            <p className="mt-4 font-titulo text-2xl font-extrabold text-azul">{precioDe(p)}</p>
            <p className="mb-5 text-sm text-gris">{p.nota}</p>
            <ul className="mb-6 grid flex-1 content-start gap-2.5">
              {p.incluye.map((i, n) => <li key={n} className="flex gap-2.5"><Check aria-hidden size={18} className="mt-0.5 shrink-0 text-ok" />{i}</li>)}
              {p.no_incluye && <li className="flex gap-2.5 text-gris"><X aria-hidden size={18} className="mt-0.5 shrink-0" />{p.no_incluye}</li>}
            </ul>
            <PedirDemostracion tono={p.etiqueta ? "marca" : "linea"} />
          </div>
        ))}
      </div>
      <p className="mt-6 flex gap-3 rounded-lg border border-dashed border-control bg-superficie p-4.5 text-gris"><Info aria-hidden size={20} className="mt-0.5 shrink-0 text-azul" /><span><b className="text-tinta">La implementación va aparte, según el tamaño de la flota.</b> Incluye configuración, carga de maestros, capacitación y acompañamiento el primer mes. Los planes reúnen funciones disponibles y otras en construcción: antes de contratar le decimos cuáles son.</span></p>
    </Seccion>
  );
}

export function Preguntas() {
  return (
    <Seccion id="preguntas" tema="Preguntas frecuentes" titulo="Lo que nos preguntan antes de contratar" fondo="bg-superficie">
      <div className="max-w-[820px]">
        {PREGUNTAS.map(({ pregunta, respuesta }, i) => (
          <details key={pregunta} open={i === 0} className="group border-b border-linea">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-5 py-4.5 font-titulo text-lg font-bold hover:text-azul [&::-webkit-details-marker]:hidden">{pregunta}<span aria-hidden className="mr-1.5 mb-1 size-2.5 shrink-0 rotate-45 border-r-2 border-b-2 border-azul transition-transform group-open:mt-2 group-open:mb-0 group-open:rotate-225" /></summary>
            <div className="grid max-w-[68ch] gap-3 pb-5 leading-relaxed text-gris">{respuesta.map((r) => <p key={r}>{r}</p>)}</div>
          </details>
        ))}
      </div>
    </Seccion>
  );
}

/** Los tres artículos más recientes. Mientras no haya ninguno, lo que se está preparando. */
export function UltimasEntradas({ entradas }: { entradas: Entrada[] | null }) {
  if (entradas?.length) {
    return (
      <Seccion id="blog" tema="Blog" titulo="Lo último que publicamos">
        <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">{entradas.slice(0, 3).map((e) => <TarjetaDeArticulo key={e.slug} entrada={e} />)}</div>
        <EnlaceBoton href="/blog" tono="linea" className="mt-7">Ver todos los artículos</EnlaceBoton>
      </Seccion>
    );
  }
  return (
    <Seccion id="blog" tema="Blog" titulo="Lo que publicaremos primero">
      <div className="grid gap-5 lg:grid-cols-3">
        {ENTRADAS.map((e) => (
          <Tarjeta key={e.titulo} className="flex flex-col overflow-hidden">
            <p className={`px-5 pt-10 pb-3.5 font-titulo font-bold text-superficie ${e.color}`}>{e.tema}</p>
            <div className="flex flex-1 flex-col p-5"><h3 className="text-lg leading-snug font-bold">{e.titulo}</h3><p className="mt-2 mb-4 flex-1 text-gris">{e.texto}</p><p><Pronto /></p></div>
          </Tarjeta>
        ))}
      </div>
    </Seccion>
  );
}

export function Demostracion({ contenido }: { contenido: Contenido | null }) {
  return (
    <section id="demo" aria-labelledby="demo-titulo" className="scroll-mt-17 bg-azul-tinte">
      <div className={`${ANCHO} grid items-center gap-9 py-14 sm:py-17 lg:grid-cols-2 lg:gap-14`}>
        <div>
          <h2 id="demo-titulo" className="text-3xl leading-tight font-extrabold tracking-tight text-azul italic sm:text-4xl">Prepárese antes del plazo</h2>
          <p className="mt-4 max-w-[48ch] text-lg text-gris">Déjenos sus datos y le mostramos el sistema con una ruta suya, no con una demostración genérica. La reunión dura 30 minutos.</p>
          <Lista className="mt-5" puntos={["Revisamos con usted la detracción de un viaje real suyo", "Le decimos qué plan le conviene y qué está disponible hoy", "Sin compromiso y sin tarjeta"]} />
        </div>
        <Tarjeta className="relative overflow-hidden p-5 shadow-xl sm:p-7">
          <h3 className="text-xl font-extrabold">Pedir una demostración</h3>
          <p className="mt-1 mb-5 text-gris">Respondemos el mismo día hábil.</p>
          <FormularioDemo planes={contenido?.planes.map((p) => [p.codigo, p.nombre])} negocio={contenido?.negocio} privacidad={contenido?.legales.includes("PRIVACIDAD")} />
        </Tarjeta>
      </div>
    </section>
  );
}
