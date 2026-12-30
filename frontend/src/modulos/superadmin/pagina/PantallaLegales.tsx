"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { EstadoDeCarga } from "../EstadoDeCarga";
import { useDatos } from "../useDatos";
import { PAGINA_LEGAL, type ResumenLegal, type TipoLegal } from "./tipos";

export function PantallaLegales() {
  const { datos: documentos, falla, recargar } = useDatos<ResumenLegal[]>("/superadmin/legales");
  const [creando, setCreando] = useState<TipoLegal>();
  const [error, setError] = useState<ErrorDeApi>();
  const router = useRouter();

  async function preparar(tipo: TipoLegal) {
    setCreando(tipo);
    setError(undefined);
    try {
      const { id } = await pedir<{ id: string }>(`/superadmin/legales/${tipo}/borrador`, { metodo: "POST" });
      router.push(`/superadmin/legales/${id}`);
    } catch (causa) {
      setError(comoErrorDeApi(causa));
      recargar();
    }
    // También si salió bien: Next conserva esta pantalla y al volver seguiría en «Preparando…».
    setCreando(undefined);
  }

  if (!documentos) return <EstadoDeCarga falla={falla} alReintentar={recargar} />;
  return (
    <>
      {error && <AvisoDeError error={error} />}
      <p className="mb-5 max-w-[75ch] text-gris">Un texto publicado no se modifica: se prepara una versión nueva y la anterior queda guardada. Así siempre se sabe qué decía en cada fecha.</p>
      <div className="grid gap-5 xl:grid-cols-2">
        {documentos.map((d) => {
          const vigente = d.versiones.find((v) => v.vigente);
          return (
            <Tarjeta key={d.tipo} className="p-5">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-extrabold text-azul">{d.nombre}</h2>
                {vigente ? <Etiqueta tono="ok">Publicado</Etiqueta> : <Etiqueta tono="alerta">Sin publicar</Etiqueta>}
              </div>
              {vigente && !vigente.revisado && <Aviso tono="alerta" className="mt-4">La versión publicada figura sin revisión de un abogado.</Aviso>}
              {!vigente && <p className="mt-3 text-gris">{d.borrador ? "Hay un borrador en preparación. " : "Al preparar el primero, parte de un texto base que un abogado debe revisar. "}Mientras no se publique, la página lo muestra como «Próximamente».</p>}
              <div className="mt-4 flex flex-wrap items-center gap-3">
                {d.borrador
                  ? <EnlaceBoton href={`/superadmin/legales/${d.borrador.id}`}>Seguir con el borrador</EnlaceBoton>
                  : <Boton onClick={() => preparar(d.tipo)} disabled={Boolean(creando)} cargando={creando === d.tipo && "Preparando…"}>{vigente ? "Preparar versión nueva" : "Preparar borrador"}</Boton>}
                {vigente && <a href={PAGINA_LEGAL[d.tipo]} target="_blank" className="font-medium text-azul underline underline-offset-4">Ver en la página</a>}
              </div>
              {d.borrador && <p className="mt-2 text-sm text-gris">Borrador guardado el {fechaCompleta(d.borrador.fecha)}</p>}
              {d.versiones.length > 0 && (
                <ul className="mt-5 divide-y divide-linea border-t border-linea">
                  {d.versiones.map((v) => (
                    <li key={v.id} className="py-3 text-sm">
                      <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <Link href={`/superadmin/legales/${v.id}`} className="font-semibold text-azul underline underline-offset-4">Versión {v.version}</Link>
                        <Etiqueta tono={v.vigente ? "ok" : "neutro"}>{v.vigente ? "Vigente" : "Reemplazada"}</Etiqueta>
                        <span className="text-gris">{v.revisado ? "Revisada por un abogado" : "Sin revisión de un abogado"}</span>
                      </div>
                      {v.cambio && <p className="mt-1">{v.cambio}</p>}
                      <p className="mt-1 text-gris">{v.persona}, {fechaCompleta(v.fecha)}</p>
                    </li>
                  ))}
                </ul>
              )}
            </Tarjeta>
          );
        })}
      </div>
    </>
  );
}
