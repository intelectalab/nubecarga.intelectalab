type Lugar = { distrito: string; provincia: string; departamento: string };

export type Tramo = {
  id: string;
  destino: string;
  carretera: string;
  /** Distancia que fija la norma. No es la real. */
  km_virtual: number;
  /** En céntimos. */
  valor_tm: number;
  moneda: string;
};

export type TablaOficial = {
  norma: { nombre: string; desde: string } | null;
  /** Provincias desde las que salen los tramos. */
  origenes: string[];
  tramos: Tramo[];
};

export type Ruta = {
  id: string;
  nombre: string;
  origen_ubigeo: string;
  destino_ubigeo: string;
  origen: Lugar;
  destino: Lugar;
  /** Distancia de carretera que declara la empresa. No es el kilómetro virtual de la norma. */
  km_reales: number;
  tramo: (Tramo & { norma: string; desde: string }) | null;
  /** El que se eligió, si la tabla vigente ya no lo trae. */
  tramo_retirado: string | null;
  /** Vigentes hoy. Solo llega si la persona puede ver tarifas. */
  tarifas?: number;
  estado: "ACTIVO" | "INACTIVO";
  registrado: string;
};

export const ESTADOS = {
  ACTIVO: { nombre: "Activa", tono: "ok" },
  INACTIVO: { nombre: "Inactiva", tono: "neutro" },
} as const;

export const km = (n: number) => `${n.toLocaleString("es-PE")} km`;

const conDosDecimales = (n: number) => n.toLocaleString("es-PE", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const kmVirtuales = (n: number) => `${conDosDecimales(n)} km`;
export const soles = (centimos: number) => `S/ ${conDosDecimales(centimos / 100)}`;

/** Todos salen de Lima: se dice a dónde y por qué carretera. */
export const porCarretera = (t: Tramo) => t.carretera.replace(/^Lima - /, "");
export const nombreDeTramo = (t: Tramo) => `${t.destino}, por ${porCarretera(t)}`;
