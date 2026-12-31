import { fechaCorta } from "@/lib/fechas";
import type { RecargoPosible, Simulacion } from "../tarifario/Resultado";

export const RUTA = "/panel/viajes";
export const RUTA_SOLICITUDES = `${RUTA}/solicitudes`;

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
  carga: string;
  /** «20 paletas». */
  declarado: string | null;
  peso_kg: number | null;
  subtotal: number | null;
  /** «V001-1234», «Sin guía» o «Sin emitir». */
  guia: string | null;
  salida: string | null;
  fuera_de_tarifario: boolean;
};

/** Lo que comparten la solicitud y la orden. */
export type CargaGuardada = {
  sucursal_id: string | null; cliente_id: string; ruta_id: string; origen_ubigeo: string; origen_direccion: string | null; destino_ubigeo: string; destino_direccion: string | null;
  tipo_carga: string; descripcion_carga: string | null; cantidad_declarada: number | null; unidad_medida: string | null; peso_canonico_kg: number | null;
  origen_distrito: string; destino_distrito: string;
};

export type FichaViaje = Viaje & CargaGuardada & {
  vehiculo_id: string | null; remolque_id: string | null; conductor_id: string | null; vuelve_vacio: boolean;
  solicitud_id: string | null; solicitud: string | null; cotizacion: string | null;
  km: number;
  configuracion: string | null; carga_util_kg: number | null; carga_util_norma_kg: number | null;
  fin: string | null;
  sucursal: string | null;
  origen_precio: "COTIZACION" | "TARIFA" | "MANUAL" | null;
  precio_manual: number | null;
  solo_flete: number | null;
  recargos: { tipo: string; nombre: string; horas: number | null; monto: number }[];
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
export type Opciones = {
  clientes: { id: string; razon_social: string }[];
  rutas: { id: string; nombre: string; km_reales: number; origen_ubigeo: string; destino_ubigeo: string; origen: string; destino: string }[];
  cargas: { codigo: string; nombre: string }[];
  medidas: { codigo: string; nombre: string; es_peso: boolean }[];
  vehiculos: Unidad[];
  remolques: Unidad[];
  conductores: { id: string; nombre: string; licencia: string | null }[];
  recargos: RecargoPosible[];
  sucursales: { id: string; nombre: string }[];
  sucursal_obligatoria: boolean;
};

export type Revision = {
  configuracion: string | null; carga_util_kg: number | null; carga_util_norma_kg: number | null;
  impedimentos: { campo: string; mensaje: string }[];
  avisos: string[];
  /** Por identificador, por qué no se puede elegir. */
  no_disponibles: Record<"vehiculo_id" | "remolque_id" | "conductor_id", Record<string, string>>;
  precio: {
    origen: "COTIZACION" | "TARIFA" | "MANUAL" | null; cotizacion: string | null; flete: number | null; recargos: { tipo: string; nombre: string; monto: number }[]; subtotal: number | null;
    simulacion: Simulacion | null; falta: { campo: string; mensaje: string } | null;
  };
};

export const nombreDe = (v: Pick<Viaje, "numero">) => v.numero === null ? "Orden en borrador" : `Orden ${v.numero}`;
export const kilos = (kg: number | null) => kg === null ? "—" : `${kg.toLocaleString("es-PE")} kg`;
export const diaDe = (dia: string | null) => dia ? fechaCorta(dia) : "—";
export const placasDe = (v: Pick<Viaje, "unidad" | "carreta">) => [v.unidad, v.carreta].filter(Boolean).join(" + ") || null;

const LOCAL = new Intl.DateTimeFormat("sv-SE", { dateStyle: "short", timeStyle: "short", timeZone: "America/Lima" });
/** «2027-03-11T05:00», hora del Perú, para el campo de fecha y hora. */
export const aLocal = (fecha: string | null) => fecha ? LOCAL.format(new Date(fecha)).replace(" ", "T") : "";
