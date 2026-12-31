import type { GuiaEmitida, Sustento } from "../../guias/tipos";

export type TipoDePaso = "SALIDA" | "LLEGADA_CARGA" | "CARGADO" | "LLEGADA_DESCARGA" | "DESCARGADO" | "REGRESO";
export type Paso = {
  tipo: TipoDePaso; nombre: string; lleva_odometro: boolean;
  hecho: { fecha: string; ubicacion: string | null; observacion: string | null; odometro: number | null; autor: string } | null;
};

export type EstadoDeIncidencia = "ABIERTA" | "EN_GESTION" | "CON_ASEGURADORA" | "CERRADA" | "ANULADA";
export type Incidencia = {
  id: string; numero: string; tipo: string; nombre: string; estado: EstadoDeIncidencia; fecha: string; ubicacion: string | null; descripcion: string;
  /** La unidad todavía no retoma el viaje. */
  detenida: boolean;
  retomo: string | null; minutos_detenido: number | null;
  /** En céntimos de sol. */
  costo: number | null;
  responsable: string | null; motivo_anulacion: string | null;
  /** No se cierra sin al menos una foto. */
  exige_foto: boolean;
  /** Null: lo puso un transportista contratado. */
  conductor: string | null; autor: string;
  evidencias: { id: string; tipo: string; nombre: string; archivo: string }[];
};

export type Seguimiento = {
  pasos: Paso[];
  guia: { numero: string | null; excepcion: string | null; /** Desde NubeCarga. */ emitida: GuiaEmitida | null };
  /** Cuántas guías por evento pidió. */
  eventos_de_guia: number;
  sustento: Sustento;
  kilometros: { vacio: boolean; km: number; confiable: boolean }[];
  /** Solo si hubo cambio de conductor en ruta. */
  conductores: { nombre: string; desde: string }[];
  incidencias: Incidencia[];
  avisos: string[];
  anulacion: { motivo: string; fecha: string; autor: string } | null;
  historial: { id: string; fecha: string; usuario: string; accion: string; antes: string; despues: string }[];
  puede: Record<"salir" | "anular" | "registrar_pasos" | "cambiar_conductor" | "cambiar_termino" | "registrar_incidencia" | "anotar_tercero" | "anotar_documentos", boolean>;
};

export const ESTADOS_DE_INCIDENCIA: Record<EstadoDeIncidencia, { nombre: string; tono: "neutro" | "alerta" | "ok" }> = {
  ABIERTA: { nombre: "Abierta", tono: "alerta" },
  EN_GESTION: { nombre: "En gestión", tono: "alerta" },
  CON_ASEGURADORA: { nombre: "Con la aseguradora", tono: "alerta" },
  CERRADA: { nombre: "Cerrada", tono: "ok" },
  ANULADA: { nombre: "Anulada", tono: "neutro" },
};
export const TIPOS_DE_INCIDENCIA = [["DEMORA", "Demora"], ["AVERIA", "Avería"], ["ACCIDENTE", "Accidente"], ["RECHAZO_CARGA", "Rechazo de carga"], ["ROBO", "Robo"], ["BLOQUEO_VIA", "Bloqueo de vía"]] as const;
/** Quién responde, y qué pasa con el costo. */
export const RESPONSABLES = [
  ["CLIENTE", "El cliente", "Se podrá cobrar al cliente cuando exista la facturación."],
  ["EMPRESA", "La empresa", "Será un costo del viaje en su liquidación."],
  ["CONDUCTOR", "El conductor", "Se verá en la liquidación del conductor, dentro de lo que permite la ley laboral."],
  ["TERCERO", "Un tercero", "Queda registrado, sin cargarlo a nadie de la empresa."],
  ["FUERZA_MAYOR", "Fuerza mayor", "Queda registrado, sin cargarlo a nadie de la empresa."],
] as const;
export const TIPOS_DE_EVIDENCIA = [["FOTO", "Foto"], ["DENUNCIA", "Denuncia policial"], ["ACTA", "Acta"], ["PARTE", "Parte"]] as const;

/** «1 h 30 min». */
export function duracion(minutos: number): string {
  const [horas, resto] = [Math.floor(minutos / 60), minutos % 60];
  return [horas && `${horas.toLocaleString("es-PE")} h`, (resto || !horas) && `${resto} min`].filter(Boolean).join(" ");
}
