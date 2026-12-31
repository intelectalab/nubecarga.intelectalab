import { fechaCorta } from "@/lib/fechas";

export type Estado = "BORRADOR" | "EMITIDA" | "ENVIADA" | "VENCIDA" | "ACEPTADA" | "RECHAZADA";

/** Los importes van en céntimos de sol. */
export type Cotizacion = {
  id: string;
  /** «COT-0042». Null: todavía es un borrador. */
  numero: string | null;
  estado: Estado;
  cliente: string;
  ruta: string;
  unidad: string;
  /** Sin IGV. */
  subtotal: number;
  fuera_de_tarifario: boolean;
  emitida_el: string | null;
  valida_hasta: string;
  /** Días que faltan, solo si espera respuesta y vence pronto. */
  vence_en: number | null;
  /** Por qué la rechazaron. */
  motivo: string | null;
  sucursal: string | null;
  autor: string;
  creada: string;
};

export type Envio = { id: string; para: string; copia: string | null; estado: "EN_COLA" | "ENVIADO" | "FALLIDO"; autor: string; fecha: string };

export type FichaCotizacion = Cotizacion & {
  cliente_id: string;
  ruta_id: string;
  sucursal_id: string | null;
  tipo_carga: string;
  carga: string;
  peso_kg: number | null;
  cantidad: number | null;
  detalle_carga: string | null;
  vuelve_vacio: boolean;
  condiciones: string | null;
  motivo_bajo_costo: string | null;
  km: number;
  /** Solo si el precio no salió de una tarifa. */
  precio_manual: number | null;
  recargos: { tipo: string; horas: number | null }[];
  lineas: { concepto: string; detalle: string | null; monto: number }[];
  igv: number;
  porcentaje_igv: number;
  total: number;
  atencion: string | null;
  cliente_correo: string | null;
  bajo_costo: boolean;
  /** Solo para quien puede ver márgenes. */
  costo: { monto: number; margen: number; porcentaje: number } | null;
  /** Por qué no se puede, o null si se puede. */
  impide_aceptar: string | null;
  impide_rechazar: string | null;
  impide_enviar: string | null;
  emisor: string | null;
  emitida: string | null;
  respondio: string | null;
  respondida: string | null;
  envios: Envio[];
  /** La que nació de esta cotización, si la persona puede verla. */
  solicitud: { id: string; numero: string } | null;
};

export type OpcionesDeCotizacion = {
  clientes: { id: string; razon_social: string }[];
  rutas: { id: string; nombre: string; km_reales: number }[];
  unidades: string[];
  cargas: { codigo: string; nombre: string }[];
  sucursales: { id: string; nombre: string }[];
  sucursal_obligatoria: boolean;
  /** Las habituales de la empresa. */
  condiciones: string | null;
  valida_hasta: string;
  /** El PDF saldría sin logo o sin dirección. */
  faltan_datos: boolean;
};

/** Lo que se escribe en el formulario. */
export type Datos = {
  cliente_id: string; ruta_id: string; sucursal_id: string; unidad: string; tipo_carga: string; peso: string; cantidad: string; precio: string; detalle_carga: string;
  condiciones: string; valida_hasta: string; motivo: string; vacio: boolean; marcados: string[]; horas: string;
};

export const RUTA = "/panel/tarifario/cotizaciones";

const ESTADOS = {
  BORRADOR: { nombre: "Borrador", tono: "neutro" },
  EMITIDA: { nombre: "Emitida, sin enviar", tono: "info" },
  ENVIADA: { nombre: "Enviada", tono: "info" },
  VENCIDA: { nombre: "Vencida", tono: "alerta" },
  ACEPTADA: { nombre: "Aceptada", tono: "ok" },
  RECHAZADA: { nombre: "Rechazada", tono: "critico" },
} as const;

export function estadoDe(c: Cotizacion): { nombre: string; tono: "neutro" | "info" | "alerta" | "ok" | "critico" } {
  if (c.vence_en !== null) return { nombre: c.vence_en === 0 ? "Vence hoy" : c.vence_en === 1 ? "Vence mañana" : `Vence en ${c.vence_en} días`, tono: "alerta" };
  return c.motivo ? { nombre: `Rechazada: ${c.motivo.toLowerCase()}`, tono: "critico" } : ESTADOS[c.estado];
}

export const nombreDe = (c: Pick<Cotizacion, "numero">) => c.numero ?? "Borrador";
export const diaDe = (dia: string | null) => dia ? fechaCorta(dia) : "—";
/** 28500 kilos son «28.5» toneladas. */
export const enToneladas = (kg: number | null) => kg === null ? "" : String(kg / 1000);

const SIMULACION = "nubecarga:simulacion";

/** Pasa lo simulado al formulario de cotización, solo en esta pestaña del navegador. */
export function recordarSimulacion(datos: Partial<Datos>) {
  try {
    sessionStorage.setItem(SIMULACION, JSON.stringify(datos));
  } catch {
    // Sin espacio o en modo privado: el formulario se abre vacío.
  }
}

export function leerSimulacion(): Partial<Datos> {
  try {
    return JSON.parse(sessionStorage.getItem(SIMULACION) ?? "{}");
  } catch {
    return {};
  }
}

export const olvidarSimulacion = () => { try { sessionStorage.removeItem(SIMULACION); } catch { /* No había nada guardado. */ } };
