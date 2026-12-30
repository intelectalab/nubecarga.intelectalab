import { dinero, type Dinero } from "@/lib/dinero";
import { fechaCorta } from "@/lib/fechas";

/** Recargos y costos por kilómetro: rigen entre dos fechas, no se editan y guardan su historial. */
export type Forma = "FIJO" | "HORA" | "PORCENTAJE" | "KILOMETRO";
/** En céntimos sin IGV; si es porcentaje, en centésimas: 15.5 % es 1550. */
export type Valor = { forma: Forma; valor: number };
export type Registro = Valor & { vigencia_desde: string; vigencia_hasta: string | null; autor: string; registrado: string };
export type Concepto = {
  codigo: string;
  nombre: string;
  estado: "VIGENTE" | "PROGRAMADA" | "CERRADA" | "SIN_PRECIO";
  actual: Registro | null;
  /** Solo si ya hay otro esperando su turno. */
  proximo_desde: string | null;
};
export type EnHistorial = Registro & { id: string; estado: "VIGENTE" | "PROGRAMADA" | "CERRADA" | "ANULADA"; se_puede_anular: boolean; /** En porcentaje. */ cambio: number | null };
export type FichaConcepto = Concepto & { historial: EnHistorial[] };

export const soles = (centimos: number): string => dinero({ centimos, moneda: "PEN" } satisfies Dinero);
/** «15 %», «15.5 %», desde centésimas. */
export const porcentaje = (centesimas: number) => `${centesimas / 100} %`;

export const FORMAS: Record<Forma, { nombre: string; campo: string; por: string }> = {
  FIJO: { nombre: "Monto fijo por viaje", campo: "Precio por viaje", por: "por viaje" },
  HORA: { nombre: "Por hora", campo: "Precio por hora", por: "por hora" },
  PORCENTAJE: { nombre: "Porcentaje del flete", campo: "Porcentaje del flete", por: "del flete" },
  KILOMETRO: { nombre: "Por kilómetro", campo: "Costo por kilómetro", por: "por km" },
};

export const valorDe = (v: Valor) => `${v.forma === "PORCENTAJE" ? porcentaje(v.valor) : soles(v.valor)} ${FORMAS[v.forma].por}`;
export const rigeDe = (r: { vigencia_desde: string; vigencia_hasta: string | null }) => r.vigencia_hasta ? `${fechaCorta(r.vigencia_desde)} al ${fechaCorta(r.vigencia_hasta)}` : `Desde el ${fechaCorta(r.vigencia_desde)}`;

export const ESTADOS = {
  VIGENTE: { nombre: "Vigente", tono: "ok" },
  PROGRAMADA: { nombre: "Programado", tono: "info" },
  CERRADA: { nombre: "Cerrado", tono: "neutro" },
  ANULADA: { nombre: "Anulado", tono: "neutro" },
  SIN_PRECIO: { nombre: "Sin registrar", tono: "alerta" },
} as const;

/** Lo que cambia entre las dos listas. */
export const CLASES = {
  recargos: {
    api: "/recargos",
    ruta: "/panel/tarifario/recargos",
    ver: "VER_TARIFAS",
    cambiar: "CAMBIAR_TARIFA",
    lista: "Recargos",
    columna: "Recargo",
    cosa: ["recargo", "recargos"],
    /** Dato con que la API sabe de cuál se trata. */
    clave: "tipo",
    nombre: (c: { nombre: string }) => c.nombre,
    valor: "Precio sin IGV",
    que: "precio",
    formas: ["FIJO", "HORA", "PORCENTAJE"] as Forma[],
    nuevo: "Nuevo recargo",
    nota: "Se suman al flete y siempre se muestran aparte. Un recargo no se edita: se cierra y se crea otro.",
  },
  costos: {
    api: "/costos-km",
    ruta: "/panel/tarifario/costos",
    ver: "VER_MARGENES",
    cambiar: "CAMBIAR_COSTEO",
    lista: "Costo por kilómetro",
    columna: "Unidad",
    cosa: ["tipo de unidad", "tipos de unidad"],
    clave: "unidad",
    nombre: (c: { nombre: string }) => `Costo por kilómetro de ${c.nombre}`,
    valor: "Costo por km",
    que: "costo",
    formas: ["KILOMETRO"] as Forma[],
    nuevo: "Nuevo costo",
    nota: "Es el costo completo de recorrer un kilómetro: combustible, peajes, conductor, mantenimiento, neumáticos, seguros y depreciación.",
  },
} as const;
export type Clase = keyof typeof CLASES;
