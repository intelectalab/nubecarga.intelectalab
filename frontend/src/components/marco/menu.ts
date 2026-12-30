import { BriefcaseBusiness, House, ShieldCheck, Truck, type LucideIcon } from "lucide-react";
import type { Sesion } from "./sesion";

/** Con varios permisos basta tener uno. */
export type Entrada = { ruta: string; nombre: string; permiso?: string | string[]; soloAdministrador?: boolean; /** Se ve en el menú, pero solo cuenta qué habrá. */ pronto?: boolean };
/** Pantalla que va directo en el menú, sin grupo. */
export type EntradaConIcono = Entrada & { icono: LucideIcon };
export type Grupo = { nombre: string; icono: LucideIcon; entradas: Entrada[] };

export const INICIO = { ruta: "/panel", nombre: "Inicio", icono: House };
export const MI_CUENTA = "/panel/mi-cuenta";

/**
 * Cada módulo agrega aquí su entrada al construirse. Sin permiso no aparece.
 * Orden de los grupos en el prototipo: Operación, Flota, Cumplimiento, Dinero, Gestión y Accesos externos.
 */
const GRUPOS: Grupo[] = [
  { nombre: "Flota", icono: Truck, entradas: [
    { ruta: "/panel/unidades", nombre: "Unidades y remolques", permiso: "VER_UNIDADES" },
  ] },
  { nombre: "Cumplimiento", icono: ShieldCheck, entradas: [
    { ruta: "/panel/vencimientos", nombre: "Matriz de vencimientos", permiso: ["VER_UNIDADES", "GESTIONAR_CONDUCTORES"] },
  ] },
  { nombre: "Gestión", icono: BriefcaseBusiness, entradas: [
    { ruta: "/panel/clientes", nombre: "Clientes", permiso: "GESTIONAR_CLIENTES" },
    { ruta: "/panel/conductores", nombre: "Conductores", permiso: "GESTIONAR_CONDUCTORES" },
    { ruta: "/panel/rutas", nombre: "Rutas", permiso: "VER_RUTAS" },
    { ruta: "/panel/usuarios", nombre: "Usuarios y roles", permiso: "GESTIONAR_USUARIOS" },
    { ruta: "/panel/auditoria", nombre: "Auditoría", soloAdministrador: true },
  ] },
];

/** Solo ordena lo que se muestra: quien decide si se puede entrar es la API. */
export function gruposPara(sesion: Sesion): Grupo[] {
  const puede = (e: Entrada) => (!e.permiso || [e.permiso].flat().some((p) => sesion.permisos.includes(p))) && (!e.soloAdministrador || sesion.usuario.rol.codigo === "ADMINISTRADOR");
  return GRUPOS.map((g) => ({ ...g, entradas: g.entradas.filter(puede) })).filter((g) => g.entradas.length > 0);
}

/** También cuenta como abierta desde sus páginas interiores, por ejemplo la ficha de un registro. */
export function estaEn(ruta: string, entrada: string): boolean {
  return ruta === entrada || (entrada !== INICIO.ruta && ruta.startsWith(`${entrada}/`));
}

export function tituloDe(ruta: string): string {
  if (ruta === MI_CUENTA) return "Mi cuenta";
  if (ruta === INICIO.ruta) return INICIO.nombre;
  return GRUPOS.flatMap((g) => g.entradas).find((e) => estaEn(ruta, e.ruta))?.nombre ?? "NubeCarga";
}
