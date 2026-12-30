import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, type LucideIcon } from "lucide-react";
import type { Meta } from "@/lib/api";
import { Selector } from "./Selector";

/** La primera, la última y dos a cada lado de la actual. Un cero marca un salto. */
export function paginasVisibles(actual: number, ultima: number): number[] {
  const cerca = [...new Set([1, actual - 2, actual - 1, actual, actual + 1, actual + 2, ultima])].filter((n) => n >= 1 && n <= ultima).sort((a, b) => a - b);
  return cerca.flatMap((n, i) => {
    const salto = i === 0 ? 1 : n - cerca[i - 1];
    if (salto === 1) return [n];
    // Si solo falta una página, se muestra en vez de los puntos.
    return salto === 2 ? [n - 1, n] : [0, n];
  });
}

const CUADRO = "h-10 min-w-10 shrink-0 place-items-center rounded border text-sm transition-colors";
const LIBRE = "border-linea bg-superficie text-tinta not-disabled:hover:border-azul not-disabled:hover:text-azul disabled:cursor-not-allowed disabled:opacity-40";

export function Paginacion({ meta, cosa, alIr, alCambiarTamano }: {
  meta: Meta;
  /** Singular y plural de lo que se lista. */
  cosa: [string, string];
  alIr: (pagina: number) => void;
  alCambiarTamano: (porPagina: number) => void;
}) {
  if (meta.total === 0) return null;
  const { pagina, paginas } = meta;
  const desde = (pagina - 1) * meta.por_pagina + 1;
  const hasta = Math.min(pagina * meta.por_pagina, meta.total);
  const flecha = (nombre: string, destino: number, Icono: LucideIcon, extremo = false) => (
    <button type="button" title={nombre} aria-label={nombre} disabled={destino < 1 || destino > paginas || destino === pagina} onClick={() => alIr(destino)} className={`${extremo ? "hidden sm:grid" : "grid"} ${CUADRO} ${LIBRE}`}>
      <Icono aria-hidden size={16} />
    </button>
  );
  return (
    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-linea px-4 py-3 text-sm text-gris max-sm:justify-center">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 max-sm:justify-center">
        <p role="status" className="tabular-nums">
          Mostrando <b className="font-semibold text-tinta">{desde}</b> a <b className="font-semibold text-tinta">{hasta}</b> de <b className="font-semibold text-tinta">{meta.total}</b> {cosa[meta.total === 1 ? 0 : 1]}
        </p>
        <div className="flex items-center gap-2 sm:border-l sm:border-linea sm:pl-4">
          <span aria-hidden>Filas por página:</span>
          <Selector etiqueta="Filas por página" etiquetaOculta value={meta.por_pagina} onChange={(e) => alCambiarTamano(Number(e.target.value))}>
            {[10, 20, 50, 100].map((n) => <option key={n} value={n}>{n}</option>)}
          </Selector>
        </div>
      </div>
      <nav aria-label="Páginas de la lista" className="flex items-center gap-1.5">
        {flecha("Primera página", 1, ChevronsLeft, true)}
        {flecha("Página anterior", pagina - 1, ChevronLeft)}
        {/* En celular no entran los números. */}
        <span className="px-3 tabular-nums sm:hidden">Página <b className="font-semibold text-tinta">{pagina}</b> de {paginas}</span>
        {paginasVisibles(pagina, paginas).map((n, i) => n === 0 ? (
          <span key={`salto-${i}`} aria-hidden className="hidden w-6 text-center sm:block">…</span>
        ) : (
          <button key={n} type="button" aria-label={`Página ${n}`} aria-current={n === pagina ? "page" : undefined} onClick={() => { if (n !== pagina) alIr(n); }} className={`hidden px-1 font-semibold tabular-nums sm:grid ${CUADRO} ${n === pagina ? "border-azul bg-azul text-superficie" : LIBRE}`}>
            {n}
          </button>
        ))}
        {flecha("Página siguiente", pagina + 1, ChevronRight)}
        {flecha("Última página", paginas, ChevronsRight, true)}
      </nav>
    </div>
  );
}
