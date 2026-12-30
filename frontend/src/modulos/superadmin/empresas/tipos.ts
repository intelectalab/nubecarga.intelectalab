import type { Dinero } from "@/lib/dinero";
import type { Hecho } from "../Historial";
import type { PlanRegistrado } from "../plan/tipos";

export type Empresa = { id: string; razon_social: string; ruc: string; estado: "ACTIVO" | "SUSPENDIDO"; alta: string; usuarios: number; unidades: number };

export type Administrador = { id: string; nombre: string; correo: string; estado: "INVITADO" | "ACTIVO" | "SUSPENDIDO"; ultimo_acceso: string | null };

export type FichaCompleta = Empresa & { administradores: Administrador[]; solicitud_id: string | null; vehiculos: number; planes: PlanRegistrado[]; al_mes: Dinero | null; historial: Hecho[] };

export const ESTADOS = { ACTIVO: { nombre: "Activa", tono: "ok" }, SUSPENDIDO: { nombre: "Suspendida", tono: "critico" } } as const;
