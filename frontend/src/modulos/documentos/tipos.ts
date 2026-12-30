export type EstadoDeVencimiento = "VENCIDO" | "CRITICO" | "PROXIMO" | "VIGENTE";

export type Documento = {
  id: string;
  tipo: string;
  nombre: string;
  numero: string;
  /** Solo la licencia. */
  categoria: string | null;
  fecha_emision: string | null;
  fecha_vencimiento: string | null;
  dias: number | null;
  estado: EstadoDeVencimiento;
  /** Cuántos conductores tienen en uso esta misma póliza. */
  cubre: number;
  archivo: string;
  tamano_bytes: number;
  subido: string;
  subido_por: string;
  archivado: string | null;
  motivo: "RENOVADO" | "RETIRADO" | null;
};

/** Un documento que debe tener la unidad, lo haya subido o no. */
export type Casillero = { tipo: string; nombre: string; vence: boolean; en_uso: Documento | null };

export const CATEGORIAS = ["A-IIb", "A-IIIa", "A-IIIb", "A-IIIc"];

export const ESTADOS = {
  VENCIDO: { nombre: "Vencido", tono: "critico" },
  CRITICO: { nombre: "Crítico", tono: "critico" },
  PROXIMO: { nombre: "Próximo", tono: "alerta" },
  VIGENTE: { nombre: "Vigente", tono: "ok" },
} as const;

/** El mismo corte que usa la API: 30 y 7 días. */
export function estadoSegun(dias: number): EstadoDeVencimiento {
  return dias < 0 ? "VENCIDO" : dias <= 7 ? "CRITICO" : dias <= 30 ? "PROXIMO" : "VIGENTE";
}

/** «Faltan 9 días», «Vence hoy», «Venció hace 1 día». */
export function cuantoFalta(dias: number): string {
  if (dias === 0) return "Vence hoy";
  const n = Math.abs(dias);
  const texto = `${n.toLocaleString("es-PE")} ${n === 1 ? "día" : "días"}`;
  return dias < 0 ? `Venció hace ${texto}` : `${n === 1 ? "Falta" : "Faltan"} ${texto}`;
}
