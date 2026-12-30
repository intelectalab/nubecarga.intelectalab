export type TipoDeDocumento = "RUC" | "DNI";

export type Cliente = {
  id: string;
  tipo_documento: TipoDeDocumento;
  numero_documento: string;
  razon_social: string;
  direccion: string | null;
  ubigeo: string | null;
  distrito: { distrito: string; provincia: string; departamento: string } | null;
  contacto_nombre: string | null;
  contacto_telefono: string | null;
  contacto_email: string | null;
  condicion_pago_dias: number;
  estado: "ACTIVO" | "INACTIVO";
  registrado: string;
};

export const ESTADOS = {
  ACTIVO: { nombre: "Activo", tono: "ok" },
  INACTIVO: { nombre: "Inactivo", tono: "neutro" },
} as const;

export function plazo(dias: number): string {
  return dias === 0 ? "Al contado" : dias === 1 ? "1 día" : `${dias} días`;
}
