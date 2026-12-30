export type TipoDeDocumento = "DNI" | "CE";

export type Conductor = {
  id: string;
  nombre: string;
  nombres: string;
  apellidos: string;
  tipo_documento: TipoDeDocumento;
  numero_documento: string;
  telefono: string | null;
  estado: "ACTIVO" | "INACTIVO";
  licencia: { numero: string; categoria: string; vence: string; dias: number } | null;
  sctr: { vence: string; dias: number } | null;
  /** Lo que le impide salir. Vacío si está habilitado. */
  problemas: string[];
  registrado: string;
};

export function situacion(c: Conductor) {
  if (c.estado === "INACTIVO") return { nombre: "Inactivo", tono: "neutro" } as const;
  return c.problemas.length === 0 ? { nombre: "Habilitado", tono: "ok" } as const : { nombre: "No habilitado", tono: "critico" } as const;
}
