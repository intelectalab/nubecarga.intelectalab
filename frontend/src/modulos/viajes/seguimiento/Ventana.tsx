"use client";

import { useState, type FormEvent, type ReactNode } from "react";
import { Boton, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";

/** Lo que recibe cada ventana de la ficha. */
export type DeVentana = { alCerrar: () => void; alTerminar: (mensaje: string) => void };

/** Valores, errores y envío de una ventana. El error de un dato va junto a él; los demás, arriba. */
export function useVentana<D extends Record<string, string>>(inicial: () => D) {
  const [datos, setDatos] = useState(inicial);
  const [errores, setErrores] = useState<Partial<Record<string, string>>>({});
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [enviando, setEnviando] = useState(false);

  const cambiar = (cambio: Partial<D>) => {
    setDatos((antes) => ({ ...antes, ...cambio }));
    setErrores((antes) => ({ ...antes, ...Object.fromEntries(Object.keys(cambio).map((c) => [c, undefined])) }));
  };
  const campo = (clave: keyof D & string) => ({ value: datos[clave], error: errores[clave], disabled: enviando, onChange: (e: { target: { value: string } }) => cambiar({ [clave]: e.target.value } as Partial<D>) });

  /** `faltan`: por dato, qué está mal; si hay algo, no se envía. `propios`: nombres de la API que en la ventana se llaman distinto. */
  async function enviar({ ruta, metodo = "POST", envio, faltan = {}, propios = {}, alTerminar }: {
    ruta: string; metodo?: "POST" | "PUT"; envio: unknown; faltan?: Partial<Record<string, string | false>>; propios?: Record<string, string>; alTerminar: () => void;
  }) {
    const mal = Object.fromEntries(Object.entries(faltan).filter(([, mensaje]) => mensaje)) as Record<string, string>;
    setErrores(mal);
    setFalla(undefined);
    if (Object.keys(mal).length) return;
    setEnviando(true);
    try {
      await pedir(ruta, { metodo, datos: envio });
      alTerminar();
    } catch (causa) {
      const error = comoErrorDeApi(causa);
      const clave = error.campo && (propios[error.campo] ?? error.campo);
      if (clave && (clave in datos || Object.values(propios).includes(clave))) setErrores({ [clave]: error.message });
      else setFalla(error);
      setEnviando(false);
    }
  }

  return { datos, errores, setErrores, falla, enviando, cambiar, campo, enviar };
}

export function Ventana({ titulo, accion, enCurso, peligro = false, bloqueada = false, falla, enviando, alEnviar, alCerrar, children }: {
  titulo: string; accion: string; enCurso: string; peligro?: boolean; /** Todavía no se puede confirmar; la ventana dice por qué. */ bloqueada?: boolean; falla?: ErrorDeApi; enviando: boolean; alEnviar: () => void; alCerrar: () => void; children: ReactNode;
}) {
  return (
    <Dialogo titulo={titulo} alCerrar={alCerrar} bloqueado={enviando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate className="grid grid-cols-1 gap-5" onSubmit={(e: FormEvent) => { e.preventDefault(); alEnviar(); }}>
        {children}
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={enviando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" tono={peligro ? "peligro" : "principal"} disabled={bloqueada} cargando={enviando && enCurso}>{accion}</Boton>
        </div>
      </form>
    </Dialogo>
  );
}
