import { fechaCorta } from "@/lib/fechas";
import type { RecargoPosible, Simulacion } from "../tarifario/Resultado";

export const RUTA = "/panel/viajes";
export const RUTA_SOLICITUDES = `${RUTA}/solicitudes`;
export const RUTA_TERCEROS = `${RUTA}/transportistas`;

type Tono = "neutro" | "info" | "alerta" | "ok" | "critico";
export type EstadoDeViaje = "BORRADOR" | "PROGRAMADO" | "EN_RUTA" | "INCIDENCIA" | "DESCARGADO" | "CERRADO" | "ANULADO";
export type EstadoDeSolicitud = "PENDIENTE" | "ATENDIDA" | "ANULADA";

export const ESTADOS: Record<EstadoDeViaje, { nombre: string; tono: Tono }> = {
  BORRADOR: { nombre: "Borrador", tono: "neutro" },
  PROGRAMADO: { nombre: "Programado", tono: "info" },
  EN_RUTA: { nombre: "En ruta", tono: "info" },
  INCIDENCIA: { nombre: "Con incidencia", tono: "alerta" },
  DESCARGADO: { nombre: "Descargado", tono: "ok" },
  CERRADO: { nombre: "Cerrado", tono: "ok" },
  ANULADO: { nombre: "Anulado", tono: "critico" },
};
export const ESTADOS_DE_SOLICITUD: Record<EstadoDeSolicitud, { nombre: string; tono: Tono }> = {
  PENDIENTE: { nombre: "Pendiente", tono: "alerta" },
  ATENDIDA: { nombre: "Con orden", tono: "ok" },
  ANULADA: { nombre: "Anulada", tono: "neutro" },
};

/** El peso va en kilos y los importes en céntimos de sol, sin IGV. */
export type Viaje = {
  id: string;
  /** Null: todavía es un borrador. */
  numero: number | null;
  estado: EstadoDeViaje;
  cliente: string;
  ruta: string;
  unidad: string | null;
  carreta: string | null;
  conductor: string | null;
  /** Quién lo hace, si no va con flota propia. */
  tercero: string | null;
  es_de_tercero: boolean;
  carga: string;
  /** «20 paletas». */
  declarado: string | null;
  peso_kg: number | null;
  subtotal: number | null;
  /** Su número, o «Sin guía», «Sin emitir», «En espera» o «Rechazada». */
  guia: string | null;
  salida: string | null;
  fuera_de_tarifario: boolean;
};

/** Lo que comparten la solicitud y la orden. */
export type CargaGuardada = {
  sucursal_id: string | null; /** Null: es carga de la propia empresa. */ cliente_id: string | null; ruta_id: string; origen_ubigeo: string; origen_direccion: string | null; destino_ubigeo: string; destino_direccion: string | null;
  tipo_carga: string; descripcion_carga: string | null; cantidad_declarada: number | null; unidad_medida: string | null; peso_canonico_kg: number | null;
  origen_distrito: string; destino_distrito: string;
};

/** Sin IGV: lo que se cobra menos lo que se le paga al transportista. */
export type Margen = { monto: number; porcentaje: number };

export type FichaViaje = Viaje & CargaGuardada & {
  vehiculo_id: string | null; remolque_id: string | null; conductor_id: string | null; vuelve_vacio: boolean;
  /** La empresa traslada lo suyo: sin cliente ni flete. */
  carga_propia: boolean;
  /** Código de SUNAT, y como se lee: «Otros: equipos para una feria». */
  motivo_traslado: string | null; motivo: string | null; motivo_detalle: string | null;
  proveedor_tipo_documento: string | null; proveedor_numero_documento: string | null; proveedor_nombre: string | null;
  origen_sucursal_id: string | null; destino_sucursal_id: string | null; origen_local: string | null; destino_local: string | null;
  tercero_id: string | null; tercero_contacto: string | null; comprobante_tercero: string | null;
  /** Null también si la persona no puede saberlo. */
  costo_tercero: number | null; margen_tercero: Margen | null;
  solicitud_id: string | null; solicitud: string | null; cotizacion: string | null;
  km: number;
  configuracion: string | null; carga_util_kg: number | null; carga_util_norma_kg: number | null;
  fin: string | null;
  sucursal: string | null;
  origen_precio: "COTIZACION" | "TARIFA" | "MANUAL" | null;
  precio_manual: number | null;
  solo_flete: number | null;
  recargos: { tipo: string; nombre: string; horas: number | null; monto: number }[];
  /** Para la guía. «OTRO» lleva su documento y su nombre. */
  remitente: "CLIENTE" | "EMPRESA" | "OTRO"; remitente_tipo_documento: string | null; remitente_numero_documento: string | null; remitente_nombre: string | null;
  destinatario: "CLIENTE" | "EMPRESA" | "OTRO" | null; destinatario_tipo_documento: string | null; destinatario_numero_documento: string | null; destinatario_nombre: string | null;
  bultos: number | null;
  se_edita: boolean;
  autor: string; creada: string; programador: string | null; programada: string | null;
};

export type Solicitud = {
  id: string; numero: string; estado: EstadoDeSolicitud; cliente: string; ruta: string; carga: string; declarado: string | null; peso_kg: number | null;
  fecha_requerida: string; atrasada: boolean;
  /** Null si no tiene, o si es de otra sucursal. */
  orden: { id: string; numero: number | null } | null;
  sucursal: string | null;
};
export type FichaSolicitud = Solicitud & CargaGuardada & { cotizacion: string | null; cotizacion_subtotal: number | null; motivo_anulacion: string | null; autor: string; creada: string };

export type Unidad = { id: string; placa: string; tipo: string; configuracion: string; carga_util_kg: number | null };
export type Local = { id: string; nombre: string; direccion: string | null; codigo_sunat: string | null };

/** Los motivos de SUNAT que piden algo más. */
export const MOTIVO = { venta: "01", compra: "02", entreLocales: "04", otros: "13" } as const;
/** En el filtro de clientes. */
export const CARGA_PROPIA = "CARGA_PROPIA";

export type Opciones = {
  clientes: { id: string; razon_social: string }[];
  rutas: { id: string; nombre: string; km_reales: number; origen_ubigeo: string; destino_ubigeo: string; origen: string; destino: string }[];
  cargas: { codigo: string; nombre: string }[];
  medidas: { codigo: string; nombre: string; es_peso: boolean }[];
  vehiculos: Unidad[];
  remolques: Unidad[];
  conductores: { id: string; nombre: string; licencia: string | null }[];
  terceros: { id: string; razon_social: string }[];
  /** Combinaciones que se pueden pedir a un transportista: T3S3, C3… */
  unidades_tercero: string[];
  recargos: RecargoPosible[];
  sucursales: { id: string; nombre: string }[];
  sucursal_obligatoria: boolean;
  /** Entre cuáles se puede mover carga propia. */
  locales: Local[];
  /** Quién recibe, si el motivo ya lo dice. */
  motivos: { codigo: string; nombre: string; destinatario: "EMPRESA" | "OTRO" | null }[];
};

export type Revision = {
  configuracion: string | null; carga_util_kg: number | null; carga_util_norma_kg: number | null;
  impedimentos: { campo: string; mensaje: string }[];
  avisos: string[];
  /** Por identificador, por qué no se puede elegir. */
  no_disponibles: Record<"vehiculo_id" | "remolque_id" | "conductor_id", Record<string, string>>;
  precio: {
    origen: "COTIZACION" | "TARIFA" | "MANUAL" | null; cotizacion: string | null; flete: number | null; recargos: { tipo: string; nombre: string; monto: number }[]; subtotal: number | null;
    simulacion: Simulacion | null; margen_tercero: Margen | null; falta: { campo: string; mensaje: string } | null;
  };
};

export const nombreDe = (v: Pick<Viaje, "numero">) => v.numero === null ? "Orden en borrador" : `Orden ${v.numero}`;
export const kilos = (kg: number | null) => kg === null ? "—" : `${kg.toLocaleString("es-PE")} kg`;
export const diaDe = (dia: string | null) => dia ? fechaCorta(dia) : "—";
export const placasDe = (v: Pick<Viaje, "unidad" | "carreta">) => [v.unidad, v.carreta].filter(Boolean).join(" + ") || null;

const LOCAL = new Intl.DateTimeFormat("sv-SE", { dateStyle: "short", timeStyle: "short", timeZone: "America/Lima" });
/** «2027-03-11T05:00», hora del Perú, para el campo de fecha y hora. */
export const aLocal = (fecha: string | null) => fecha ? LOCAL.format(new Date(fecha)).replace(" ", "T") : "";

/** La unidad y el día donde se soltó en la programación. Es solo una sugerencia: se revisa y se puede cambiar. */
export type Propuesta = { unidad: string; dia: string };
export const propuestaDe = (unidad: unknown, dia: unknown): Propuesta | undefined => typeof unidad === "string" && typeof dia === "string" && /^\d{4}-\d{2}-\d{2}$/.test(dia) ? { unidad, dia } : undefined;
