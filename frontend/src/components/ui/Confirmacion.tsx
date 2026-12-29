import type { ReactNode } from "react";
import { Boton } from "./Boton";

/** Contenido de una ventana que pide confirmar y explica la consecuencia. */
export function Confirmacion({ accion, enCurso, procesando, peligro = false, alConfirmar, alCancelar, children }: {
  accion: string;
  /** Texto del botón mientras se procesa, por ejemplo «Suspendiendo…». */
  enCurso: string;
  procesando: boolean;
  peligro?: boolean;
  alConfirmar: () => void;
  alCancelar: () => void;
  children: ReactNode;
}) {
  return (
    <>
      <div className="grid gap-3 leading-relaxed">{children}</div>
      <div className="mt-6 flex flex-wrap justify-end gap-3">
        <Boton autoFocus tono="linea" onClick={alCancelar} disabled={procesando}>Cancelar</Boton>
        <Boton tono={peligro ? "peligro" : "principal"} onClick={alConfirmar} cargando={procesando && enCurso}>{accion}</Boton>
      </div>
    </>
  );
}
