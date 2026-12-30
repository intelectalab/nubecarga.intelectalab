"use client";

import { useState, type FormEvent, type ReactNode } from "react";
import { Boton, Campo, Confirmacion, Dialogo } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCorta, hoy } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";

type Ventana = {
  /** Dirección del registro en la API, sin la acción. */
  api: string;
  /** Qué se cierra o anula, para el aviso final: «la tarifa de Lima a Arequipa». */
  nombre: string;
  /** Qué pasa después. */
  children: ReactNode;
  alCerrar: () => void;
  alTerminar: (mensaje: string) => void;
};

/** Pone el último día en que rige una tarifa, un recargo o un costo. */
export function CierreDeVigencia({ api, nombre, desde, hasta, children, alCerrar, alTerminar }: Ventana & { desde: string; hasta: string | null }) {
  const primero = desde > hoy() ? desde : hoy();
  const [dia, setDia] = useState(primero);
  const [error, setError] = useState<string>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function guardar(e: FormEvent) {
    e.preventDefault();
    if (!dia) return setError("Elija el último día.");
    setProcesando(true);
    setError(undefined);
    setFalla(undefined);
    try {
      await pedir(`${api}/cierre`, { metodo: "POST", datos: { vigencia_hasta: dia } });
      alTerminar(`${nombre[0].toUpperCase()}${nombre.slice(1)} rige hasta el ${fechaCorta(dia)}.`);
    } catch (causa) {
      const nueva = comoErrorDeApi(causa);
      if (nueva.campo) setError(nueva.message);
      else setFalla(nueva);
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo="Cerrar vigencia" alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <form noValidate onSubmit={guardar} className="grid gap-4">
        <p className="leading-relaxed">{children}</p>
        <Campo etiqueta="Último día en que rige" type="date" min={primero} max={hasta ?? undefined} value={dia} error={error} disabled={procesando} onChange={(e) => { setDia(e.target.value); setError(undefined); }} />
        <div className="flex flex-wrap justify-end gap-3">
          <Boton tono="linea" disabled={procesando} onClick={alCerrar}>Cancelar</Boton>
          <Boton type="submit" tono="peligro" cargando={procesando && "Cerrando…"}>Cerrar vigencia</Boton>
        </div>
      </form>
    </Dialogo>
  );
}

/** Anula lo que todavía no completó un día. */
export function Anulacion({ api, nombre, titulo, children, alCerrar, alTerminar }: Ventana & { titulo: string }) {
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [procesando, setProcesando] = useState(false);

  async function confirmar() {
    setProcesando(true);
    setFalla(undefined);
    try {
      await pedir(`${api}/anulacion`, { metodo: "POST" });
      alTerminar(`Se anuló ${nombre}.`);
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setProcesando(false);
    }
  }

  return (
    <Dialogo titulo={titulo} alCerrar={alCerrar} bloqueado={procesando}>
      {falla && <AvisoDeError error={falla} />}
      <Confirmacion peligro accion={titulo} enCurso="Anulando…" procesando={procesando} alCancelar={alCerrar} alConfirmar={confirmar}>{children}</Confirmacion>
    </Dialogo>
  );
}
