"use client";

import { Menu, X } from "lucide-react";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState, type ReactNode } from "react";
import { Aviso, AvisosFlotantes } from "@/components/ui";
import { comoErrorDeApi, pedir, SESION_TERMINADA, type ErrorDeApi } from "@/lib/api";
import { tituloDe } from "./menu";
import { MenuDeCuenta } from "./MenuDeCuenta";
import { MenuLateral } from "./MenuLateral";
import { ContextoSesion, type Sesion } from "./sesion";
import { usePlegado } from "./usePlegado";

const HAMBURGUESA = "-ml-2 size-11 shrink-0 place-items-center rounded text-azul hover:bg-azul-tinte";

/** Carga de nuevo la página: así no queda en memoria ningún dato de quien salió. */
function irAlIngreso() {
  window.location.replace("/ingresar");
}

export function MarcoDelPanel({ children }: { children: ReactNode }) {
  const ruta = usePathname();
  const [sesion, setSesion] = useState<Sesion>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [abiertoEn, setAbiertoEn] = useState<string>();
  const [saliendo, setSaliendo] = useState(false);
  const [plegado, setPlegado] = usePlegado();
  // Solo se anima cuando la persona lo pide, no al cargar la página.
  const [animar, setAnimar] = useState(false);

  useEffect(() => {
    let vigente = true;
    window.addEventListener(SESION_TERMINADA, irAlIngreso);
    pedir<Sesion>("/sesiones/actual")
      .then((datos) => { if (vigente) setSesion(datos); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => {
      vigente = false;
      window.removeEventListener(SESION_TERMINADA, irAlIngreso);
    };
  }, []);

  async function salir() {
    setSaliendo(true);
    setFalla(undefined);
    try {
      await pedir("/sesiones/actual", { metodo: "DELETE" });
      irAlIngreso();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
      setSaliendo(false);
      setAbiertoEn(undefined); // El aviso está detrás del menú de celular.
    }
  }

  const menu = { sesion, ruta, saliendo, alSalir: salir };

  return (
    <div className="min-h-dvh lg:flex">
      <aside id="menu-principal" className={`z-20 shrink-0 bg-lateral max-lg:hidden lg:sticky lg:top-0 lg:h-dvh lg:overflow-x-hidden lg:overflow-y-auto ${plegado ? "w-16" : "w-62"} ${animar ? "transition-[width] duration-200 ease-out" : ""}`}>
        <MenuLateral {...menu} plegado={plegado} />
      </aside>
      {/* Se cierra solo al cambiar de pantalla. */}
      <MenuDeCelular abierto={abiertoEn === ruta} alCerrar={() => setAbiertoEn(undefined)}>
        <MenuLateral {...menu} alElegir={() => setAbiertoEn(undefined)} />
      </MenuDeCelular>

      <div className="min-w-0 flex-1">
        <header className="flex min-h-16 items-center gap-2 border-b border-linea bg-superficie px-4 py-2 lg:px-6">
          <button type="button" onClick={() => setAbiertoEn(ruta)} aria-label="Abrir menú" aria-haspopup="dialog" className={`${HAMBURGUESA} grid lg:hidden`}><Menu aria-hidden size={24} /></button>
          <button type="button" onClick={() => { setAnimar(true); setPlegado(!plegado); }} aria-label={plegado ? "Desplegar menú" : "Plegar menú"} aria-expanded={!plegado} aria-controls="menu-principal" className={`${HAMBURGUESA} hidden lg:grid`}><Menu aria-hidden size={24} /></button>
          <div className="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-6">
            <h1 className="text-xl font-extrabold tracking-tight text-azul">{tituloDe(ruta)}</h1>
            {sesion && <p className="text-sm text-gris">{sesion.empresa.nombre} · <span className="whitespace-nowrap">RUC {sesion.empresa.ruc}</span></p>}
          </div>
          {sesion && <MenuDeCuenta usuario={sesion.usuario} saliendo={saliendo} alSalir={salir} />}
        </header>
        <main className="px-4 py-5 lg:px-6">
          {falla && <Aviso tono="critico" className="mb-5" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
          {!sesion && !falla && <p role="status" className="text-gris">Cargando su sesión…</p>}
          {sesion && <ContextoSesion value={sesion}>{children}</ContextoSesion>}
        </main>
      </div>
      <AvisosFlotantes />
    </div>
  );
}

/** El menú encima de la pantalla. Se cierra al elegir, al tocar fuera, con Esc o con el botón. */
function MenuDeCelular({ abierto, alCerrar, children }: { abierto: boolean; alCerrar: () => void; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    if (!abierto) {
      ref.current?.close();
      return;
    }
    ref.current?.showModal();
    // Si la pantalla se ensancha, queda el menú de computadora.
    const ancha = window.matchMedia("(min-width: 64rem)");
    const alCambiar = () => { if (ancha.matches) ref.current?.close(); };
    ancha.addEventListener("change", alCambiar);
    return () => ancha.removeEventListener("change", alCambiar);
  }, [abierto]);

  return (
    <dialog
      ref={ref}
      aria-label="Menú"
      onClose={() => { if (!ref.current?.open) alCerrar(); }}
      onClick={(e) => { if (e.target === e.currentTarget) e.currentTarget.close(); }}
      className="cajon m-0 h-dvh max-h-none w-72 max-w-[85vw] overflow-y-auto bg-lateral backdrop:bg-tinta/50"
    >
      <button type="button" onClick={() => ref.current?.close()} aria-label="Cerrar menú" className="absolute top-2.5 right-2 z-10 grid size-11 place-items-center rounded text-azul hover:bg-azul-tinte"><X aria-hidden size={22} /></button>
      {children}
    </dialog>
  );
}
