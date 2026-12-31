export type EstadoDeGuia = "BORRADOR" | "PENDIENTE_ENVIO" | "ACEPTADA" | "RECHAZADA" | "ANULADA";

export const ESTADOS_DE_GUIA: Record<EstadoDeGuia, { nombre: string; tono: "neutro" | "alerta" | "ok" | "critico" }> = {
  BORRADOR: { nombre: "Borrador", tono: "neutro" },
  PENDIENTE_ENVIO: { nombre: "En espera", tono: "alerta" },
  ACEPTADA: { nombre: "Aceptada", tono: "ok" },
  RECHAZADA: { nombre: "Rechazada", tono: "critico" },
  ANULADA: { nombre: "Anulada", tono: "neutro" },
};

/** La última guía que se emitió desde aquí y no se anuló. */
export type GuiaEmitida = { numero: string | null; estado: EstadoDeGuia; prueba: boolean; /** En espera o aceptada. */ vigente: boolean };

type Parte = { tipo_documento: string; numero_documento: string; nombre: string };
type Lugar = { direccion: string | null; ubigeo: string; distrito: string };
export type Contenido = {
  orden: number;
  transportista: { ruc: string; nombre: string };
  remitente: Parte; destinatario: Parte | null; partida: Lugar; llegada: Lugar;
  inicio: string;
  vehiculo: { placa: string; carreta: string | null; configuracion: string | null };
  conductor: { nombre: string; tipo_documento: string; numero_documento: string; licencia: string | null; categoria: string | null };
  carga: { descripcion: string | null; peso_kg: number; bultos: number | null };
};

export type Guia = {
  id: string; numero: string | null; estado: EstadoDeGuia; prueba: boolean; emitida: string; autor: string;
  intentos: number; ultimo_intento: string | null; respondida: string | null;
  rechazo: { codigo: string; mensaje: string } | null;
  anulacion: { motivo: string; fecha: string; autor: string } | null;
};

export type GuiaDeLaOrden = {
  orden: number | null;
  /** Por qué no se puede emitir ahora, o null. */
  impedimento: string | null;
  /** Lo que se emita no tiene validez. */
  de_prueba: boolean;
  /** Lo enviado, o lo que se enviaría. */
  contenido: Contenido | null;
  faltan: string[]; avisos: string[];
  /** Identifica lo que se está revisando: si la orden cambia, no se emite. */
  huella: string | null;
  se_anula: boolean;
  /** De la más nueva a la más antigua. */
  guias: Guia[];
};
