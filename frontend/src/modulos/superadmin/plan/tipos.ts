import { dinero, type Dinero } from "@/lib/dinero";
import type { Modalidad } from "../pagina/tipos";

export type PlanRegistrado = {
  id: string; codigo: string; nombre: string; precio: Dinero; modalidad: Modalidad; desde: string; hasta: string | null;
  estado: "VIGENTE" | "PROGRAMADO" | "TERMINADO" | "ANULADO"; nota: string | null; persona: string; fecha: string;
};

export type EmpresaConPlan = {
  id: string; razon_social: string; ruc: string; estado: "ACTIVO" | "SUSPENDIDO"; vehiculos: number;
  plan: { codigo: string; nombre: string; precio: Dinero; modalidad: Modalidad; desde: string; al_mes: Dinero } | null;
};

export const ESTADO_DEL_PLAN = {
  VIGENTE: { nombre: "Vigente", tono: "ok" },
  PROGRAMADO: { nombre: "Programado", tono: "info" },
  TERMINADO: { nombre: "Terminado", tono: "neutro" },
  ANULADO: { nombre: "Anulado", tono: "neutro" },
} as const;

/** «S/ 42 por vehículo activo al mes». */
export const precioDelPlan = (p: { precio: Dinero; modalidad: Modalidad }) => `${dinero(p.precio)} ${p.modalidad === "MES" ? "al mes" : "por vehículo activo al mes"}`;

export const vehiculosActivos = (n: number) => (n === 1 ? "1 vehículo activo" : `${n} vehículos activos`);

/** Hoy en Lima, como «2027-01-10». */
export const hoy = () => new Intl.DateTimeFormat("en-CA", { timeZone: "America/Lima" }).format(new Date());
