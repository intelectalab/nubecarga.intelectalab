import type { Dinero } from "@/lib/dinero";
import { dinero } from "@/lib/dinero";
import { fechaCorta } from "@/lib/fechas";

export type Modelo = "VIAJE" | "TONELADA" | "KILOMETRO" | "PALETA" | "BULTO";

export type Tarifa = {
  id: string;
  /** Null: sirve para cualquier ruta sin precio propio, y es por kilómetro. */
  ruta: { id: string; nombre: string; km: number; estado: string } | null;
  /** Con cliente es un convenio. */
  cliente: { id: string; nombre: string; estado: string } | null;
  unidad: string;
  tipo_carga: string | null;
  /** Nombre del tipo de carga. Null es cualquier carga. */
  carga: string | null;
  modelo: Modelo;
  /** Sin IGV. */
  precio: Dinero;
  vigencia_desde: string;
  vigencia_hasta: string | null;
  estado: "VIGENTE" | "PROGRAMADA" | "CERRADA" | "ANULADA";
  /** Días que faltan, solo si vence pronto y no hay otra que siga. */
  vence_en: number | null;
  /** No cubre el costo por kilómetro de esa unidad. */
  bajo_costo: boolean;
  se_puede_anular: boolean;
  autor: string;
  registrado: string;
};

export type FichaTarifa = Tarifa & { historial: (Tarifa & { /** En porcentaje. */ cambio: number | null })[]; otras: Tarifa[] };

export type Opciones = {
  rutas: { id: string; nombre: string; km_reales: number; estado: string }[];
  unidades: string[];
  cargas: { codigo: string; nombre: string }[];
  con_convenio: { id: string; razon_social: string }[];
  clientes: { id: string; razon_social: string }[];
};

export const MODELOS: Record<Modelo, { nombre: string; precio: string; por: string; unidades: string }> = {
  VIAJE: { nombre: "Viaje completo", precio: "Precio por viaje", por: "por viaje", unidades: "" },
  TONELADA: { nombre: "Por tonelada", precio: "Precio por tonelada", por: "por tonelada", unidades: "toneladas" },
  KILOMETRO: { nombre: "Por kilómetro", precio: "Precio por kilómetro", por: "por kilómetro", unidades: "kilómetros" },
  PALETA: { nombre: "Por paleta", precio: "Precio por paleta", por: "por paleta", unidades: "paletas" },
  BULTO: { nombre: "Por bulto", precio: "Precio por bulto", por: "por bulto", unidades: "bultos" },
};

const ESTADOS = {
  VIGENTE: { nombre: "Vigente", tono: "ok" },
  PROGRAMADA: { nombre: "Programada", tono: "info" },
  CERRADA: { nombre: "Cerrada", tono: "neutro" },
  ANULADA: { nombre: "Anulada", tono: "neutro" },
} as const;

export function estadoDe(t: Tarifa): { nombre: string; tono: "ok" | "info" | "alerta" | "neutro" } {
  if (t.vence_en === null) return ESTADOS[t.estado];
  return { nombre: t.vence_en === 0 ? "Vence hoy" : t.vence_en === 1 ? "Vence mañana" : `Vence en ${t.vence_en} días`, tono: "alerta" };
}

export const rutaDe = (t: Pick<Tarifa, "ruta">) => t.ruta?.nombre ?? "Cualquier ruta";
export const cargaDe = (t: Tarifa) => t.carga ?? "Cualquier carga";
export const precioDe = (t: Pick<Tarifa, "precio" | "modelo">) => `${dinero(t.precio)} ${MODELOS[t.modelo].por}`;
export const vigenciaDe = (t: Tarifa) => t.vigencia_hasta ? `${fechaCorta(t.vigencia_desde)} al ${fechaCorta(t.vigencia_hasta)}` : `Desde el ${fechaCorta(t.vigencia_desde)}`;
