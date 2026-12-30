"use client";

import { Activity, Building2, Globe, House, LifeBuoy, ShieldCheck, Wallet } from "lucide-react";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { Marco } from "@/components/marco/Marco";
import { estaEn, type Entrada, type EntradaConIcono, type Grupo } from "@/components/marco/menu";
import { useSesionDelMarco } from "@/components/marco/useSesionDelMarco";
import { PROXIMAS } from "./proximamente";
import { ContextoSuperadmin, recordarDestino, type Superadmin } from "./sesion";

const pronto = (seccion: string): Entrada => ({ ruta: `/superadmin/${seccion}`, nombre: PROXIMAS[seccion].nombre, pronto: true });

const EQUIPO = "/superadmin/equipo";

const ENLACES: EntradaConIcono[] = [{ ruta: "/superadmin/inicio", nombre: "Inicio", icono: House }];

const GRUPOS: Grupo[] = [
  { nombre: "Clientes", icono: Building2, entradas: [
    { ruta: "/superadmin/empresas", nombre: "Empresas" },
    { ruta: "/superadmin/solicitudes", nombre: "Solicitudes" },
    { ruta: "/superadmin/plan-por-empresa", nombre: "Plan de cada empresa" },
  ] },
  { nombre: "Página web", icono: Globe, entradas: [
    { ruta: "/superadmin/planes", nombre: "Planes" },
    { ruta: "/superadmin/legales", nombre: "Documentos legales" },
    { ruta: "/superadmin/negocio", nombre: "Datos del negocio" },
    { ruta: "/superadmin/blog", nombre: "Blog" },
    { ruta: "/superadmin/reclamaciones", nombre: "Libro de reclamaciones" },
  ] },
  { nombre: "Cobranza", icono: Wallet, entradas: [pronto("facturacion"), pronto("cobros"), pronto("mora")] },
  { nombre: "Atención", icono: LifeBuoy, entradas: [pronto("soporte"), pronto("anuncios"), pronto("acceso-de-soporte")] },
  { nombre: "Sistema", icono: Activity, entradas: [pronto("salud"), pronto("errores"), pronto("respaldos")] },
  { nombre: "Administración", icono: ShieldCheck, entradas: [
    { ruta: EQUIPO, nombre: "Usuarios del equipo" },
    { ruta: "/superadmin/auditoria", nombre: "Auditoría" },
  ] },
];

const SIN_EQUIPO = GRUPOS.map((g) => ({ ...g, entradas: g.entradas.filter((e) => e.ruta !== EQUIPO) }));

const PANTALLAS = [...ENLACES, ...GRUPOS.flatMap((g) => g.entradas)];

/** Carga de nuevo la página: así no queda en memoria ningún dato de quien salió. */
function irAlIngreso() {
  recordarDestino(window.location.pathname);
  window.location.replace("/superadmin/ingresar");
}

export function MarcoDeSuperadmin({ children }: { children: ReactNode }) {
  const ruta = usePathname();
  const { sesion, ...estado } = useSesionDelMarco<Superadmin>("/superadmin/sesion", irAlIngreso);

  return (
    <Marco
      {...estado}
      ruta={ruta}
      titulo={PANTALLAS.find((e) => estaEn(ruta, e.ruta))?.nombre ?? "NubeCarga"}
      lugar="Administración de NubeCarga"
      persona={sesion && { nombre: sesion.nombre, detalle: sesion.correo }}
      enlaces={ENLACES}
      grupos={sesion?.administra ? GRUPOS : SIN_EQUIPO}
    >
      {sesion && <ContextoSuperadmin value={sesion}>{children}</ContextoSuperadmin>}
    </Marco>
  );
}
