"use client";

import { useId, useRef } from "react";
import { Boton } from "./Boton";

export function pesoDeArchivo(bytes: number): string {
  return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/** Elegir un archivo. La API vuelve a revisar el tipo y el tamaño. */
export function CampoDeArchivo({ etiqueta, archivo, alCambiar, acepta, error, ayuda, disabled }: {
  etiqueta: string;
  archivo?: File;
  alCambiar: (archivo?: File) => void;
  /** Tipos permitidos, como en el atributo `accept`. */
  acepta: string;
  error?: string;
  ayuda?: string;
  disabled?: boolean;
}) {
  const id = useId();
  const ref = useRef<HTMLInputElement>(null);
  const nota = error ?? ayuda;
  return (
    <div>
      <label htmlFor={id} className="mb-1.5 block text-sm font-semibold">{etiqueta}</label>
      <div className={`flex flex-wrap items-center gap-3 rounded border border-dashed p-3 has-focus-visible:outline-2 has-focus-visible:outline-azul ${error ? "border-critico" : "border-control"}`}>
        <input
          ref={ref} id={id} type="file" accept={acepta} disabled={disabled} className="sr-only"
          aria-invalid={Boolean(error)} aria-describedby={nota ? `${id}-nota` : undefined}
          onChange={(e) => { if (e.target.files?.[0]) alCambiar(e.target.files[0]); }}
        />
        <Boton tono="linea" tamano="chico" tabIndex={-1} aria-hidden disabled={disabled} onClick={() => { if (ref.current) { ref.current.value = ""; ref.current.click(); } }}>{archivo ? "Cambiar archivo" : "Elegir archivo"}</Boton>
        <span className={`min-w-0 flex-1 text-sm wrap-anywhere ${archivo ? "" : "text-gris"}`}>{archivo ? `${archivo.name}, ${pesoDeArchivo(archivo.size)}` : "Ningún archivo elegido"}</span>
      </div>
      {nota && <p id={`${id}-nota`} className={`mt-1.5 text-sm ${error ? "text-critico" : "text-gris"}`}>{nota}</p>}
    </div>
  );
}
