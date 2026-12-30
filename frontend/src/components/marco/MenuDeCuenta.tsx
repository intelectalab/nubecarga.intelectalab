"use client";

import Link from "next/link";
import { CircleUserRound, LogOut } from "lucide-react";
import { useEffect, useId, useRef, useState } from "react";
import { iniciales } from "@/lib/textos";
import { MI_CUENTA } from "./menu";
import type { Sesion } from "./sesion";

const OPCION = "flex min-h-11 w-full items-center gap-3 px-4 py-2 text-left text-[15px] font-medium text-tinta hover:bg-azul-tinte hover:text-azul focus-visible:-outline-offset-3";

/** El círculo con las iniciales. Abre los accesos a la cuenta de quien ingresó. */
export function MenuDeCuenta({ usuario, saliendo, alSalir }: { usuario: Sesion["usuario"]; saliendo: boolean; alSalir: () => Promise<void> }) {
  const id = useId();
  const caja = useRef<HTMLDivElement>(null);
  const boton = useRef<HTMLButtonElement>(null);
  const [abierto, setAbierto] = useState(false);

  useEffect(() => {
    if (!abierto) return;
    const siEsAfuera = (e: Event) => { if (!caja.current?.contains(e.target as Node)) setAbierto(false); };
    const conEscape = (e: KeyboardEvent) => {
      if (e.key !== "Escape") return;
      setAbierto(false);
      boton.current?.focus();
    };
    document.addEventListener("pointerdown", siEsAfuera);
    document.addEventListener("focusin", siEsAfuera);
    document.addEventListener("keydown", conEscape);
    return () => {
      document.removeEventListener("pointerdown", siEsAfuera);
      document.removeEventListener("focusin", siEsAfuera);
      document.removeEventListener("keydown", conEscape);
    };
  }, [abierto]);

  async function salir() {
    await alSalir();
    setAbierto(false); // Si falló, el aviso está detrás del menú.
  }

  return (
    <div ref={caja} className="relative -mr-1.5 shrink-0">
      <button ref={boton} type="button" onClick={() => setAbierto(!abierto)} aria-label={`Cuenta de ${usuario.nombre}`} aria-expanded={abierto} aria-controls={abierto ? id : undefined} className="group grid size-11 place-items-center rounded-full">
        <span aria-hidden className={`grid size-8 place-items-center rounded-full bg-azul font-titulo text-xs font-bold text-superficie ring-azul-borde transition-shadow group-hover:ring-4 ${abierto ? "ring-4" : ""}`}>{iniciales(usuario.nombre)}</span>
      </button>
      {abierto && (
        <div id={id} role="group" aria-label="Su cuenta" className="absolute top-full right-0 z-30 mt-1 w-64 overflow-hidden rounded border border-linea bg-superficie shadow-lg">
          <div className="border-b border-linea px-4 py-3 text-sm">
            <p className="font-semibold wrap-anywhere">{usuario.nombre}</p>
            <p className="text-gris">{usuario.rol.nombre}</p>
          </div>
          <div className="py-1">
            <Link href={MI_CUENTA} onClick={() => setAbierto(false)} className={OPCION}><CircleUserRound aria-hidden size={18} className="shrink-0" />Mi cuenta</Link>
            <button type="button" onClick={salir} disabled={saliendo} aria-busy={saliendo} className={`${OPCION} disabled:opacity-60`}><LogOut aria-hidden size={18} className="shrink-0" />{saliendo ? "Cerrando…" : "Cerrar sesión"}</button>
          </div>
        </div>
      )}
    </div>
  );
}
