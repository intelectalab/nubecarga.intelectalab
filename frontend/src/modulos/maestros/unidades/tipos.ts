export type TipoDeUnidad = "TRACTO" | "CAMION" | "CARRETA";

export type Unidad = {
  id: string;
  placa: string;
  tipo: TipoDeUnidad;
  configuracion: string;
  carroceria: { codigo: string; nombre: string } | null;
  carga_util_kg: number | null;
  marca: string | null;
  modelo: string | null;
  anio: number | null;
  propio: boolean;
  estado: "ACTIVO" | "INACTIVO";
  registrado: string;
};

export type Catalogos = {
  configuraciones: { codigo: string; tipo: TipoDeUnidad }[];
  carrocerias: { codigo: string; nombre: string }[];
};

export const TIPOS: Record<TipoDeUnidad, string> = { TRACTO: "Tracto", CAMION: "Camión", CARRETA: "Carreta" };

export const ESTADOS = {
  ACTIVO: { nombre: "Activa", tono: "ok" },
  INACTIVO: { nombre: "Inactiva", tono: "neutro" },
} as const;

/** «Carreta plataforma», «Tracto». */
export function nombreDeTipo(u: Unidad): string {
  return u.carroceria ? `${TIPOS[u.tipo]} ${u.carroceria.nombre.toLowerCase()}` : TIPOS[u.tipo];
}

export function marcaYModelo(u: Unidad): string {
  return [u.marca, u.modelo].filter(Boolean).join(" ");
}

export function kilos(kg: number): string {
  return `${kg.toLocaleString("es-PE")} kg`;
}
