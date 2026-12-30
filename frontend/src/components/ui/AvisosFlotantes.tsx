"use client";

import { CircleCheck, X } from "lucide-react";
import { useEffect, useState, useSyncExternalStore } from "react";
import { alCambiarAvisos, avisosActuales, cerrarAviso, type AvisoFlotante } from "@/lib/avisos";

const DURACION = 5000;
const NINGUNO: AvisoFlotante[] = [];

/** Va una sola vez, en el marco. Para mostrar uno: avisar("Se registró a Prueba SAC."). */
export function AvisosFlotantes() {
  const avisos = useSyncExternalStore(alCambiarAvisos, avisosActuales, () => NINGUNO);
  return (
    <div role="status" className="pointer-events-none fixed right-4 bottom-4 left-4 z-40 flex flex-col items-end gap-2 sm:left-auto">
      {avisos.map((a) => <Flotante key={a.id} {...a} />)}
    </div>
  );
}

function Flotante({ id, texto }: AvisoFlotante) {
  // Mientras se lee o se está por cerrar con el teclado, no desaparece.
  const [detenido, setDetenido] = useState(false);
  useEffect(() => {
    if (detenido) return;
    const espera = setTimeout(() => cerrarAviso(id), DURACION);
    return () => clearTimeout(espera);
  }, [id, detenido]);

  return (
    <div
      // Al mover y no al entrar: suele aparecer bajo el cursor que acaba de pulsar «Guardar».
      onMouseMove={() => setDetenido(true)}
      onMouseLeave={() => setDetenido(false)}
      onFocus={() => setDetenido(true)}
      onBlur={() => setDetenido(false)}
      className="aviso-flotante pointer-events-auto flex w-full items-start gap-2.5 rounded-lg border border-ok/40 bg-ok-tinte py-1 pr-1 pl-4 text-sm leading-relaxed shadow-lg sm:w-96"
    >
      <CircleCheck aria-hidden size={18} className="mt-2.5 shrink-0 text-ok" />
      <p className="min-w-0 flex-1 py-2 wrap-anywhere">{texto}</p>
      <button type="button" onClick={() => cerrarAviso(id)} aria-label="Cerrar aviso" className="grid size-10 shrink-0 place-items-center rounded text-gris hover:text-tinta">
        <X aria-hidden size={16} />
      </button>
    </div>
  );
}
