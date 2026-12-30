import type { Hecho } from "../Historial";

export const TEMAS = [["NORMATIVA", "Normativa"], ["TRIBUTARIO", "Tributario"], ["OPERACION", "Operación"], ["COSTOS", "Costos"]] as const;
export const TONO_DE_ESTADO = { BORRADOR: "neutro", PROGRAMADO: "info", PUBLICADO: "ok", ARCHIVADO: "neutro" } as const;

export type Articulo = {
  id: string; titulo: string; slug: string; categoria: { codigo: string; nombre: string };
  estado: { codigo: keyof typeof TONO_DE_ESTADO; nombre: string }; publicado: string | null; cambio: string; minutos: number;
};
export type ArticuloCompleto = Articulo & { resumen: string | null; cuerpo: string; imagen: string | null; imagen_texto: string | null; historial: Hecho[] };
