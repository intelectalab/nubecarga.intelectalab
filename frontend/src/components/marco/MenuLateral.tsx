"use client";

import Image from "next/image";
import Link from "next/link";
import { ChevronRight, CircleUserRound, LogOut, type LucideIcon } from "lucide-react";
import { useEffect, useId, useLayoutEffect, useRef, useState } from "react";
import { Globo } from "@/components/ui";
import type { Persona } from "./Marco";
import { estaEn, type Entrada, type EntradaConIcono, type Grupo } from "./menu";

type Props = {
  /** Sin ella todavía se está comprobando la sesión. */
  persona?: Persona;
  enlaces: EntradaConIcono[];
  grupos: Grupo[];
  ruta: string;
  plegado?: boolean;
  saliendo: boolean;
  alSalir: () => void;
  /** Al elegir una pantalla. En celular cierra el menú. */
  alElegir?: () => void;
};

const FILA = "flex w-full items-center border-l-3 text-left transition-colors duration-200 text-[15px] font-medium focus-visible:-outline-offset-3";
const APAGADA = "border-transparent text-lateral-texto hover:bg-lateral-activo hover:text-superficie focus-visible:outline-superficie";
const ACTIVA = "border-rojo bg-superficie font-semibold text-azul";

// El ícono queda siempre en el mismo lugar: al plegar solo se angosta la barra y se desvanecen los textos.
const clases = (activa: boolean) => `${FILA} ${activa ? ACTIVA : APAGADA} min-h-11 gap-3 overflow-hidden py-2 pr-4 pl-[19px]`;
const texto = (plegado: boolean) => `shrink-0 whitespace-nowrap transition-opacity duration-200 ${plegado ? "opacity-0" : ""}`;
/** Abre y cierra con suavidad un bloque de alto variable. */
const plegable = (abierto: boolean) => `grid transition-[grid-template-rows,opacity] duration-200 ease-out ${abierto ? "grid-rows-[1fr]" : "grid-rows-[0fr] opacity-0"}`;

/** Menú del sistema. Desplegado muestra grupos; plegado, un ícono por grupo con sus pantallas al lado. */
export function MenuLateral({ persona, enlaces, grupos, ruta, plegado = false, saliendo, alSalir, alElegir }: Props) {
  // El grupo de la pantalla actual está abierto; si solo hay un grupo, también. Lo que la persona abra o cierre vale hasta cambiar de pantalla.
  const [elegido, setElegido] = useState<{ ruta: string; grupo?: string }>();
  const actual = grupos.find((g) => g.entradas.some((e) => estaEn(ruta, e.ruta)))?.nombre ?? (grupos.length === 1 ? grupos[0].nombre : undefined);
  const abierto = elegido?.ruta === ruta ? elegido.grupo : actual;

  return (
    <div className="flex min-h-full flex-col bg-lateral text-lateral-texto">
      <div className="relative h-16 shrink-0 overflow-hidden border-b border-azul-borde bg-superficie">
        <div aria-hidden={plegado} className={`absolute inset-y-0 left-4 flex w-36 items-center transition-opacity duration-200 ${plegado ? "opacity-0" : ""}`}>
          <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="h-auto w-36" priority />
        </div>
        <span role="img" aria-label="NubeCarga" aria-hidden={!plegado} className={`absolute inset-y-0 left-0 flex w-16 items-center justify-center font-titulo text-xl font-extrabold tracking-tight text-azul italic transition-opacity duration-200 ${plegado ? "" : "opacity-0"}`}>N<span className="text-rojo">C</span></span>
      </div>

      <nav aria-label="Principal" className="py-2">
        {!persona && <p className="sr-only">Cargando el menú…</p>}
        {persona && (
          <>
            {enlaces.map((e) => <Enlace key={e.ruta} ruta={e.ruta} nombre={e.nombre} icono={e.icono} pronto={e.pronto} activa={estaEn(ruta, e.ruta)} plegado={plegado} alElegir={alElegir} />)}
            {grupos.map((g) => <GrupoDelMenu key={g.nombre} grupo={g} ruta={ruta} plegado={plegado} abierto={abierto === g.nombre} alCambiar={() => setElegido({ ruta, grupo: abierto === g.nombre ? undefined : g.nombre })} alElegir={alElegir} />)}
          </>
        )}
      </nav>

      {persona && (
        <div className="mt-auto border-t border-superficie/20 py-2">
          <div aria-hidden={plegado} className={plegable(!plegado)}>
            <div className="min-h-0 overflow-hidden">
              <div className="w-62 px-4 pt-1 pb-2 text-sm">
                <p className="font-semibold wrap-break-word text-superficie">{persona.nombre}</p>
                <p className="wrap-anywhere">{persona.detalle}</p>
              </div>
            </div>
          </div>
          {persona.cuenta && <Enlace ruta={persona.cuenta} nombre="Mi cuenta" icono={CircleUserRound} activa={ruta === persona.cuenta} plegado={plegado} alElegir={alElegir} />}
          <Globo texto="Cerrar sesión" oculto={!plegado}>
            <button type="button" onClick={alSalir} disabled={saliendo} aria-label={plegado ? "Cerrar sesión" : undefined} aria-busy={saliendo} className={`${clases(false)} disabled:opacity-60`}>
              <LogOut aria-hidden size={20} className="shrink-0" />
              <span className={texto(plegado)}>{saliendo ? "Cerrando…" : "Cerrar sesión"}</span>
            </button>
          </Globo>
        </div>
      )}
    </div>
  );
}

function Enlace({ ruta, nombre, icono: Icono, pronto, activa, plegado, alElegir }: { ruta: string; nombre: string; icono: LucideIcon; pronto?: boolean; activa: boolean; plegado: boolean; alElegir?: () => void }) {
  return (
    <Globo texto={nombre} oculto={!plegado}>
      <Link href={ruta} onClick={alElegir} aria-label={plegado ? nombre : undefined} aria-current={activa ? "page" : undefined} className={clases(activa)}>
        <Icono aria-hidden size={20} className="shrink-0" />
        <span className={texto(plegado)}>{nombre}</span>
        {pronto && !plegado && <Pronto />}
      </Link>
    </Globo>
  );
}

const Pronto = () => <span className="ml-auto shrink-0 pl-2 text-xs font-normal opacity-80">Pronto</span>;

function Pantallas({ entradas, ruta, sangria, alElegir }: { entradas: Entrada[]; ruta: string; sangria: string; alElegir?: () => void }) {
  return entradas.map((e) => {
    const activa = estaEn(ruta, e.ruta);
    return (
      <Link key={e.ruta} href={e.ruta} onClick={alElegir} aria-current={activa ? "page" : undefined} className={`${FILA} min-h-10 py-2 pr-4 ${sangria} ${activa ? ACTIVA : APAGADA}`}>
        {e.nombre}
        {e.pronto && <Pronto />}
      </Link>
    );
  });
}

function GrupoDelMenu({ grupo, ruta, plegado, abierto: listaAbierta, alCambiar, alElegir }: { grupo: Grupo; ruta: string; plegado: boolean; abierto: boolean; alCambiar: () => void; alElegir?: () => void }) {
  const id = useId();
  const caja = useRef<HTMLDivElement>(null);
  const boton = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const [panelAbierto, setAbierto] = useState(false);
  const abierto = plegado && panelAbierto;
  const enLinea = !plegado && listaAbierta;
  const Icono = grupo.icono;

  // Al lado de su ícono, sin salirse de la pantalla.
  useLayoutEffect(() => {
    if (!abierto || !boton.current || !panel.current) return;
    const { top, right } = boton.current.getBoundingClientRect();
    const tope = window.innerHeight - panel.current.offsetHeight - 8;
    panel.current.style.left = `${right + 6}px`;
    panel.current.style.top = `${Math.max(8, Math.min(top, tope))}px`;
  }, [abierto]);

  useEffect(() => {
    if (!abierto) return;
    const siEsAfuera = (e: Event) => { if (!caja.current?.contains(e.target as Node)) setAbierto(false); };
    const conEscape = (e: KeyboardEvent) => {
      if (e.key !== "Escape") return;
      setAbierto(false);
      boton.current?.focus();
    };
    const cerrar = () => setAbierto(false);
    document.addEventListener("pointerdown", siEsAfuera);
    document.addEventListener("focusin", siEsAfuera);
    document.addEventListener("keydown", conEscape);
    window.addEventListener("resize", cerrar);
    return () => {
      document.removeEventListener("pointerdown", siEsAfuera);
      document.removeEventListener("focusin", siEsAfuera);
      document.removeEventListener("keydown", conEscape);
      window.removeEventListener("resize", cerrar);
    };
  }, [abierto]);

  return (
    <div ref={caja}>
      <Globo texto={grupo.nombre} oculto={!plegado || abierto}>
        <button ref={boton} type="button" onClick={() => (plegado ? setAbierto(!abierto) : alCambiar())} aria-label={plegado ? grupo.nombre : undefined} aria-expanded={plegado ? abierto : enLinea} aria-controls={plegado ? (abierto ? `${id}-panel` : undefined) : id} className={clases(plegado && grupo.entradas.some((e) => estaEn(ruta, e.ruta)))}>
          <Icono aria-hidden size={20} className="shrink-0" />
          <span className={texto(plegado)}>{grupo.nombre}</span>
          <ChevronRight aria-hidden size={16} className={`ml-auto shrink-0 transition duration-200 ${enLinea ? "rotate-90" : ""} ${plegado ? "opacity-0" : ""}`} />
        </button>
      </Globo>
      <div id={id} inert={!enLinea} className={plegable(enLinea)}>
        <div className="min-h-0 overflow-hidden bg-tinta/20">
          <div className="min-w-62 py-1"><Pantallas entradas={grupo.entradas} ruta={ruta} sangria="pl-[51px]" alElegir={alElegir} /></div>
        </div>
      </div>
      {abierto && (
        <div ref={panel} id={`${id}-panel`} role="group" aria-label={grupo.nombre} className="fixed z-40 max-h-[calc(100dvh-1rem)] w-60 overflow-y-auto rounded border border-superficie/30 bg-lateral py-2">
          <p className="px-4 pb-1.5 text-sm font-semibold text-superficie">{grupo.nombre}</p>
          <Pantallas entradas={grupo.entradas} ruta={ruta} sangria="pl-4" alElegir={() => setAbierto(false)} />
        </div>
      )}
    </div>
  );
}
