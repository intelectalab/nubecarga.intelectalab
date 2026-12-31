import type { EstadoDeViaje } from "../tipos";

export type ViajeDelTablero = {
  id: string; numero: number; estado: EstadoDeViaje; cliente: string; ruta: string; carreta: string | null; conductor: string | null;
  vehiculo_id: string | null; remolque_id: string | null; conductor_id: string | null; salida: string; fin: string;
  /** En céntimos de sol, sin IGV. Null: carga propia, que no se cobra. */
  subtotal: number | null;
  avisos: string[];
  /** Todavía no sale y va con flota propia. */
  se_mueve: boolean;
};
/** `dia`: 0 es lunes. Sin `viaje`, la ocupa otra sucursal. */
export type Barra = { dia: number; dias: number; viaje: ViajeDelTablero | null };
export type AvisoDeDocumento = { texto: string; vencido: boolean };
export type UnidadDelTablero = { id: string; placa: string; tipo: string; configuracion: string; activa: boolean; avisos: AvisoDeDocumento[]; viajes: Barra[] };
export type PorProgramar = { tipo: "SOLICITUD" | "BORRADOR"; id: string; nombre: string; cliente: string; ruta: string; peso_kg: number | null; fecha: string | null };
export type Tablero = {
  semana: string; hoy: string;
  unidades: UnidadDelTablero[];
  terceros: { nombre: string; viajes: Barra[] }[];
  remolques: { id: string; placa: string; configuracion: string }[];
  conductores: { id: string; nombre: string; licencia: string | null; avisos: AvisoDeDocumento[] }[];
  por_programar: { total: number; lista: PorProgramar[] };
  ahora: { unidades: number; libres: number; salen: number; salen_sin_guia: number };
};
export type RevisionDeCambio = {
  fin: string; configuracion: string | null; impedimentos: { campo: string; mensaje: string }[]; avisos: string[];
  no_disponibles: Record<"vehiculo_id" | "remolque_id" | "conductor_id", Record<string, string>>;
  subtotal: number | null; subtotal_actual: number | null; falta: { campo: string; mensaje: string } | null;
};

const enUtc = (dia: string) => new Date(`${dia}T00:00:00Z`);
export const masDias = (dia: string, n: number) => new Date(enUtc(dia).getTime() + n * 86_400_000).toISOString().slice(0, 10);
const escrita = (opciones: Intl.DateTimeFormatOptions) => { const f = new Intl.DateTimeFormat("es-PE", { ...opciones, timeZone: "UTC" }); return (dia: string) => f.format(enUtc(dia)); };
const mesEscrito = escrita({ month: "long" });
/** Suelto, el navegador lo escribe con mayúscula. */
const mes = (dia: string) => mesEscrito(dia).toLowerCase();
const nombreDelDia = escrita({ weekday: "short" });
const numero = (dia: string) => Number(dia.slice(8));

/** «Lun 8». */
export const encabezado = (dia: string) => { const n = nombreDelDia(dia).replace(".", ""); return `${n[0].toUpperCase()}${n.slice(1)} ${numero(dia)}`; };
/** «8 al 14 de marzo», «29 de marzo al 4 de abril». */
export function semanaEscrita(lunes: string): string {
  const domingo = masDias(lunes, 6);
  const anio = domingo.slice(0, 4);
  return `${numero(lunes)}${mes(lunes) === mes(domingo) ? "" : ` de ${mes(lunes)}`} al ${numero(domingo)} de ${mes(domingo)} de ${anio}`;
}

/** Cada viaje en el primer renglón donde no tape a otro: el mismo día puede terminar uno y salir el siguiente. */
export function enRenglones(barras: Barra[]): (Barra & { renglon: number })[] {
  const libreDesde: number[] = [];
  return [...barras].sort((a, b) => a.dia - b.dia).map((b) => {
    const hueco = libreDesde.findIndex((dia) => dia <= b.dia);
    const renglon = hueco === -1 ? libreDesde.length : hueco;
    libreDesde[renglon] = b.dia + b.dias;
    return { ...b, renglon };
  });
}
