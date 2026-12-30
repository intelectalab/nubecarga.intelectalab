import Image from "next/image";
import Link from "next/link";
import { Tarjeta } from "@/components/ui";
import type { Entrada } from "./leerContenido";

export const COLOR_DE_TEMA: Record<string, string> = { NORMATIVA: "bg-rojo", TRIBUTARIO: "bg-azul", OPERACION: "bg-lateral", COSTOS: "bg-azul-700" };

const DIA = new Intl.DateTimeFormat("es-PE", { dateStyle: "long", timeZone: "America/Lima" });

export const datosDe = (e: Entrada) => `${DIA.format(new Date(e.publicado))}, ${e.minutos} ${e.minutos === 1 ? "minuto" : "minutos"} de lectura`;

export function ImagenDePortada({ entrada, className = "" }: { entrada: Entrada; className?: string }) {
  if (!entrada.imagen) return null;
  // Ya viene con su tamaño final desde la API.
  return <Image src={`/api/v1/sitio/blog/imagenes/${entrada.imagen}`} alt={entrada.imagen_texto ?? ""} width={1200} height={630} unoptimized className={`h-auto w-full ${className}`} />;
}

export function TarjetaDeArticulo({ entrada }: { entrada: Entrada }) {
  return (
    <Tarjeta className="relative flex flex-col overflow-hidden focus-within:border-azul hover:border-azul">
      <ImagenDePortada entrada={entrada} />
      <p className={`px-5 pb-3.5 font-titulo font-bold text-superficie ${entrada.imagen ? "pt-3.5" : "pt-10"} ${COLOR_DE_TEMA[entrada.categoria.codigo]}`}>{entrada.categoria.nombre}</p>
      <div className="flex flex-1 flex-col p-5">
        {/* Toda la tarjeta lleva al artículo. */}
        <h3 className="text-lg leading-snug font-bold wrap-anywhere"><Link href={`/blog/${entrada.slug}`} className="after:absolute after:inset-0">{entrada.titulo}</Link></h3>
        <p className="mt-2 mb-4 flex-1 wrap-anywhere text-gris">{entrada.resumen}</p>
        <p className="text-sm text-gris">{datosDe(entrada)}</p>
      </div>
    </Tarjeta>
  );
}
