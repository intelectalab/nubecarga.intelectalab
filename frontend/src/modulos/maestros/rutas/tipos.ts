type Lugar = { distrito: string; provincia: string; departamento: string };

export type Ruta = {
  id: string;
  nombre: string;
  origen_ubigeo: string;
  destino_ubigeo: string;
  origen: Lugar;
  destino: Lugar;
  /** Distancia de carretera que declara la empresa. No es el kilómetro virtual de la norma. */
  km_reales: number;
  estado: "ACTIVO" | "INACTIVO";
  registrado: string;
};

export const ESTADOS = {
  ACTIVO: { nombre: "Activa", tono: "ok" },
  INACTIVO: { nombre: "Inactiva", tono: "neutro" },
} as const;

export const km = (n: number) => `${n.toLocaleString("es-PE")} km`;
