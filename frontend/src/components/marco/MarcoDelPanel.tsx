"use client";

import Image from "next/image";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { Aviso, Boton } from "@/components/ui";
import { comoErrorDeApi, pedir, SESION_TERMINADA, type ErrorDeApi } from "@/lib/api";
import { ContextoSesion, type Sesion } from "./sesion";

/** Cada módulo agrega aquí su entrada al construirse. Sin permiso no aparece. */
const MENU: { grupo?: string; entradas: { ruta: string; nombre: string; permiso?: string; soloAdministrador?: boolean }[] }[] = [
  { entradas: [{ ruta: "/panel", nombre: "Inicio" }] },
  { grupo: "Gestión", entradas: [
    { ruta: "/panel/usuarios", nombre: "Usuarios y roles", permiso: "GESTIONAR_USUARIOS" },
    { ruta: "/panel/sucursales", nombre: "Sucursales", soloAdministrador: true },
    { ruta: "/panel/auditoria", nombre: "Auditoría", soloAdministrador: true },
  ] },
];

const MI_CUENTA = "/panel/mi-cuenta";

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
  const menuAbierto = abiertoEn === ruta;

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
    }
  }

  const grupos = MENU
    .map((g) => ({ ...g, entradas: g.entradas.filter((e) => (!e.permiso || sesion?.permisos.includes(e.permiso)) && (!e.soloAdministrador || sesion?.usuario.rol.codigo === "ADMINISTRADOR")) }))
    .filter((g) => g.entradas.length > 0);
  const titulo = ruta === MI_CUENTA ? "Mi cuenta" : MENU.flatMap((g) => g.entradas).find((e) => e.ruta === ruta)?.nombre ?? "NubeCarga";

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[15rem_minmax(0,1fr)]">
      <aside className="border-azul-borde bg-lateral max-lg:border-b lg:sticky lg:top-0 lg:flex lg:h-dvh lg:flex-col lg:overflow-y-auto lg:border-r">
        <div className="flex items-center justify-between border-b border-azul-borde bg-superficie px-4 py-2 lg:py-3">
          <Image src="/logo.png" alt="NubeCarga" width={900} height={300} className="h-auto w-28 lg:w-32" priority />
          <Boton tono="linea" tamano="chico" className="lg:hidden" aria-expanded={menuAbierto} aria-controls="menu-principal" onClick={() => setAbiertoEn(menuAbierto ? undefined : ruta)}>
            {menuAbierto ? "Cerrar menú" : "Menú"}
          </Boton>
        </div>
        <div id="menu-principal" className={`lg:flex lg:flex-1 lg:flex-col ${menuAbierto ? "" : "max-lg:hidden"}`}>
          <nav aria-label="Principal" className="p-2.5">
            {sesion && grupos.map((g) => (
              <div key={g.grupo ?? "inicio"}>
                {g.grupo && <p className="px-3 pt-4 pb-1 text-sm font-semibold text-gris">{g.grupo}</p>}
                {g.entradas.map((e) => (
                  <Link
                    key={e.ruta}
                    href={e.ruta}
                    aria-current={e.ruta === ruta ? "page" : undefined}
                    className="flex min-h-10 items-center rounded border-l-3 border-transparent px-3 text-[15px] font-medium text-lateral-texto hover:bg-lateral-activo hover:text-azul aria-[current=page]:border-rojo aria-[current=page]:bg-superficie aria-[current=page]:font-semibold aria-[current=page]:text-azul"
                  >
                    {e.nombre}
                  </Link>
                ))}
              </div>
            ))}
          </nav>
          {sesion && (
            <div className="border-t border-azul-borde p-4 text-sm lg:mt-auto">
              <p className="font-semibold wrap-break-word">{sesion.usuario.nombre}</p>
              <p className="text-lateral-texto">{sesion.usuario.rol.nombre}</p>
              <Link href={MI_CUENTA} aria-current={ruta === MI_CUENTA ? "page" : undefined} className="mt-1 inline-flex min-h-8 items-center font-medium text-azul underline underline-offset-4 aria-[current=page]:font-semibold">Mi cuenta</Link>
              <Boton tono="linea" tamano="chico" className="mt-3 w-full" onClick={salir} cargando={saliendo && "Cerrando…"}>Cerrar sesión</Boton>
            </div>
          )}
        </div>
      </aside>

      <div className="min-w-0">
        <header className="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-b border-linea bg-superficie px-4 py-3.5 lg:px-6">
          <h1 className="text-xl font-extrabold tracking-tight text-azul">{titulo}</h1>
          {sesion && <p className="text-sm text-gris">{sesion.empresa.nombre}, RUC {sesion.empresa.ruc}</p>}
        </header>
        <main className="px-4 py-5 lg:px-6">
          {falla && <Aviso tono="critico" className="mb-5" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
          {!sesion && !falla && <p role="status" className="text-gris">Cargando su sesión…</p>}
          {sesion && <ContextoSesion value={sesion}>{children}</ContextoSesion>}
        </main>
      </div>
    </div>
  );
}
