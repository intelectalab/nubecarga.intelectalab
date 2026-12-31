export type EstadoDeGuia = "BORRADOR" | "PENDIENTE_ENVIO" | "ACEPTADA" | "RECHAZADA" | "ANULADA";

export const ESTADOS_DE_GUIA: Record<EstadoDeGuia, { nombre: string; tono: "neutro" | "alerta" | "ok" | "critico" }> = {
  /** Solo la guía por evento, que se emite en SUNAT. */
  BORRADOR: { nombre: "Por emitir", tono: "alerta" },
  PENDIENTE_ENVIO: { nombre: "En espera", tono: "alerta" },
  ACEPTADA: { nombre: "Aceptada", tono: "ok" },
  RECHAZADA: { nombre: "Rechazada", tono: "critico" },
  ANULADA: { nombre: "Anulada", tono: "neutro" },
};

/** La última guía que se emitió desde aquí y no se anuló. */
export type GuiaEmitida = { numero: string | null; estado: EstadoDeGuia; prueba: boolean; /** En espera o aceptada. */ vigente: boolean };

type Parte = { tipo_documento: string; numero_documento: string; nombre: string };
type Lugar = { direccion: string | null; ubigeo: string; distrito: string; /** Entre locales de la empresa. */ local?: string | null; codigo?: string | null };
/** Lo que sustenta la carga. El tipo es el código del catálogo de SUNAT. */
export type Documento = { tipo: string; nombre: string; numero: string };
export type Sustento = { documentos: Documento[]; remitente_sin_guia: boolean };
type Unidad = { placa: string; habilitacion?: string | null; carreta: string | null; habilitacion_carreta?: string | null };
export type Contenido = {
  orden: number;
  /** Null: la empresa lleva su propia carga y emite como remitente. */
  transportista: { ruc: string; nombre: string; registro_mtc?: string | null } | null;
  motivo?: { codigo: string; nombre: string; detalle: string | null } | null;
  /** A quién se le compró. */
  proveedor?: Parte | null;
  /** Quién paga el flete, si no es el remitente. */
  pagador?: Parte | null;
  documentos?: Documento[]; remitente_sin_guia?: boolean;
  remitente: Parte; destinatario: Parte | null; partida: Lugar; llegada: Lugar;
  inicio: string;
  vehiculo: Unidad & { configuracion: string | null };
  conductor: { nombre: string; tipo_documento: string; numero_documento: string; licencia: string | null; categoria: string | null };
  carga: { descripcion: string | null; peso_kg: number; bultos: number | null };
};

export type Guia = {
  id: string; numero: string | null; estado: EstadoDeGuia; prueba: boolean; emitida: string; autor: string;
  intentos: number; ultimo_intento: string | null; respondida: string | null;
  rechazo: { codigo: string; mensaje: string } | null;
  anulacion: { motivo: string; fecha: string; autor: string } | null;
};

/** Algo cambió en camino: la guía por evento se emite en SUNAT y aquí se anota. */
export type Evento = {
  id: string; evento: "CAMBIO_CONDUCTOR" | "CAMBIO_UNIDAD" | "CAMBIO_LLEGADA"; nombre: string; estado: EstadoDeGuia; numero: string | null; prueba: boolean; autor: string; emitida: string | null;
  /** Por qué no hacía falta, si se marcó así. */
  no_corresponde: string | null;
  contenido: {
    orden: number; /** La que complementa. */ guia: string; cuando: string; /** Desde dónde sigue el traslado. */ reinicio: string | null;
    conductor?: { nombre: string; tipo_documento: string; numero_documento: string; licencia: string | null }; vehiculo?: Unidad; llegada?: Lugar;
  };
};

/** Quién recibe la carga y dónde, como está en la orden. */
export type Destino = { destinatario: "CLIENTE" | "EMPRESA" | "OTRO" | null; destinatario_tipo_documento: string | null; destinatario_numero_documento: string | null; destinatario_nombre: string | null; destino_ubigeo: string; destino_direccion: string | null; motivo_traslado: string | null };

export type GuiaDeLaOrden = {
  orden: number | null;
  tipo: "REMITENTE" | "TRANSPORTISTA";
  /** Por qué no se puede emitir ahora, o null. */
  impedimento: string | null;
  /** Lo que se emita no tiene validez. */
  de_prueba: boolean;
  /** Lo enviado, o lo que se enviaría. */
  contenido: Contenido | null;
  faltan: string[]; avisos: string[];
  /** Identifica lo que se está revisando: si la orden cambia, no se emite. */
  huella: string | null;
  /** De la guía vigente: por qué causa se puede dar de baja, o por qué no. */
  baja: { causa: "ANTES_DE_SALIR" | "CAMBIO_DESTINATARIO" | null; impide: string | null } | null;
  destino: Destino;
  registro_mtc: string | null;
  eventos: Evento[];
  /** Va en camino con una guía que se puede complementar. */
  admite_eventos: boolean;
  /** De la más nueva a la más antigua. */
  guias: Guia[];
};
