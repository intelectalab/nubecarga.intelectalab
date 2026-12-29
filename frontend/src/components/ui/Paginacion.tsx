import type { Meta } from "@/lib/api";
import { Boton } from "./Boton";
import { Selector } from "./Selector";

export function Paginacion({ meta, cosa, alIr, alCambiarTamano }: {
  meta: Meta;
  /** Singular y plural de lo que se lista. */
  cosa: [string, string];
  alIr: (pagina: number) => void;
  alCambiarTamano: (porPagina: number) => void;
}) {
  if (meta.total === 0) return null;
  const desde = (meta.pagina - 1) * meta.por_pagina + 1;
  const hasta = Math.min(meta.pagina * meta.por_pagina, meta.total);
  return (
    <nav aria-label="Páginas de la lista" className="flex flex-wrap items-center justify-between gap-3 border-t border-linea px-4 py-3 text-sm">
      <p role="status" className="text-gris tabular-nums">
        {meta.paginas === 1 ? `${meta.total} ${cosa[meta.total === 1 ? 0 : 1]}` : `${desde} a ${hasta} de ${meta.total} ${cosa[1]}`}
      </p>
      <div className="flex flex-wrap items-center gap-2">
        <Selector etiqueta="Filas por página" etiquetaOculta value={meta.por_pagina} onChange={(e) => alCambiarTamano(Number(e.target.value))}>
          {[10, 20, 50, 100].map((n) => <option key={n} value={n}>{n} por página</option>)}
        </Selector>
        {meta.paginas > 1 && (
          <>
            <Boton tono="linea" tamano="chico" disabled={meta.pagina <= 1} onClick={() => alIr(meta.pagina - 1)}>Anterior</Boton>
            <Boton tono="linea" tamano="chico" disabled={meta.pagina >= meta.paginas} onClick={() => alIr(meta.pagina + 1)}>Siguiente</Boton>
          </>
        )}
      </div>
    </nav>
  );
}
