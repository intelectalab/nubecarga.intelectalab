import { BriefcaseBusiness, CircleDollarSign, House, Route, ShieldCheck, Truck, type LucideIcon } from "lucide-react";
import type { Sesion } from "./sesion";

/** Con varios permisos basta tener uno. */
export type Entrada = { ruta: string; nombre: string; permiso?: string | string[]; /** Quien tiene este permiso ya llega por otra entrada. */ salvo?: string; soloAdministrador?: boolean; /** Se ve en el menú, pero solo cuenta qué habrá. */ pronto?: boolean };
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
  { nombre: "Operación", icono: Route, entradas: [
    { ruta: "/panel/programacion", nombre: "Programación", permiso: "PROGRAMAR_VIAJES" },
    { ruta: "/panel/viajes", nombre: "Órdenes de viaje", permiso: "VER_VIAJES" },
  ] },
  { nombre: "Flota", icono: Truck, entradas: [
    { ruta: "/panel/unidades", nombre: "Unidades y remolques", permiso: "VER_UNIDADES" },
  ] },
  { nombre: "Cumplimiento", icono: ShieldCheck, entradas: [
    { ruta: "/panel/guias", nombre: "Guías de remisión", permiso: "EMITIR_GRE" },
    { ruta: "/panel/vencimientos", nombre: "Matriz de vencimientos", permiso: ["VER_UNIDADES", "GESTIONAR_CONDUCTORES"] },
  ] },
  { nombre: "Dinero", icono: CircleDollarSign, entradas: [
    { ruta: "/panel/tarifario", nombre: "Tarifario y cotizaciones", permiso: "VER_TARIFAS" },
    // Las rutas son una pestaña del Tarifario. Quien no ve tarifas, como Contabilidad, entra directo a ellas.
    { ruta: "/panel/tarifario/rutas", nombre: "Rutas", permiso: "VER_RUTAS", salvo: "VER_TARIFAS" },
  ] },
  { nombre: "Gestión", icono: BriefcaseBusiness, entradas: [
    { ruta: "/panel/clientes", nombre: "Clientes", permiso: "GESTIONAR_CLIENTES" },
    { ruta: "/panel/conductores", nombre: "Conductores", permiso: "GESTIONAR_CONDUCTORES" },
    { ruta: "/panel/usuarios", nombre: "Usuarios y roles", permiso: "GESTIONAR_USUARIOS" },
    { ruta: "/panel/auditoria", nombre: "Auditoría", soloAdministrador: true },
  ] },
];

/** Solo ordena lo que se muestra: quien decide si se puede entrar es la API. */
export function gruposPara(sesion: Sesion): Grupo[] {
  const puede = (e: Entrada) => (!e.permiso || [e.permiso].flat().some((p) => sesion.permisos.includes(p))) && !(e.salvo && sesion.permisos.includes(e.salvo)) && (!e.soloAdministrador || sesion.usuario.rol.codigo === "ADMINISTRADOR");
  return GRUPOS.map((g) => ({ ...g, entradas: g.entradas.filter(puede) })).filter((g) => g.entradas.length > 0);
}

/** También cuenta como abierta desde sus páginas interiores, por ejemplo la ficha de un registro. */
export function estaEn(ruta: string, entrada: string): boolean {
  return ruta === entrada || (entrada !== INICIO.ruta && ruta.startsWith(`${entrada}/`));
}

export function tituloDe(ruta: string, sesion?: Sesion): string {
  if (ruta === MI_CUENTA) return "Mi cuenta";
  if (ruta === INICIO.ruta) return INICIO.nombre;
  const nombre = (grupos: Grupo[]) => grupos.flatMap((g) => g.entradas).find((e) => estaEn(ruta, e.ruta))?.nombre;
  return (sesion && nombre(gruposPara(sesion))) ?? nombre(GRUPOS) ?? "NubeCarga";
}
