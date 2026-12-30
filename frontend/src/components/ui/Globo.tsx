"use client";

import { useEffect, useState, type FocusEvent, type MouseEvent, type ReactNode } from "react";

/**
 * Nombre que aparece al lado de un botón de solo ícono, con el cursor o con el teclado.
 * El botón debe llevar además su «aria-label»: el globo es solo visual.
 */
export function Globo({ texto, oculto = false, children }: { texto: string; oculto?: boolean; children: ReactNode }) {
  const [lugar, setLugar] = useState<{ top: number; left: number }>();

  function mostrar(e: MouseEvent<HTMLElement> | FocusEvent<HTMLElement>) {
    const caja = e.currentTarget.getBoundingClientRect();
    setLugar({ top: caja.top + caja.height / 2, left: caja.right + 10 });
  }
  const ocultar = () => setLugar(undefined);

  useEffect(() => {
    if (!lugar) return;
    const conEscape = (e: KeyboardEvent) => { if (e.key === "Escape") setLugar(undefined); };
    const alDesplazar = () => setLugar(undefined);
    window.addEventListener("keydown", conEscape);
    window.addEventListener("scroll", alDesplazar, true);
    return () => {
      window.removeEventListener("keydown", conEscape);
      window.removeEventListener("scroll", alDesplazar, true);
    };
  }, [lugar]);

  return (
    <div onMouseEnter={mostrar} onMouseLeave={ocultar} onFocus={mostrar} onBlur={ocultar}>
      {children}
      {lugar && !oculto && (
        <span aria-hidden style={lugar} className="pointer-events-none fixed z-50 -translate-y-1/2 rounded bg-tinta px-2.5 py-1.5 text-sm font-medium whitespace-nowrap text-superficie">
          {texto}
        </span>
      )}
    </div>
  );
}
