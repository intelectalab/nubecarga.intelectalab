import type { Dinero } from "@/lib/dinero";

export type Modalidad = "MES" | "VEHICULO_MES";
export const MODALIDADES: [Modalidad, string][] = [["MES", "Monto fijo al mes"], ["VEHICULO_MES", "Por vehículo activo al mes"]];

export type VersionDePlan = {
  version: number; nombre: string; para: string; nota: string | null; incluye: string[]; no_incluye: string | null; etiqueta: string | null;
  precio: Dinero | null; modalidad: Modalidad; precio_visible: boolean; persona: string | null; fecha: string;
};
export type Plan = VersionDePlan & { codigo: string; anteriores: VersionDePlan[] };

export type TipoLegal = "TERMINOS" | "PRIVACIDAD";
export const PAGINA_LEGAL: Record<TipoLegal, string> = { TERMINOS: "/terminos", PRIVACIDAD: "/privacidad" };
export type ResumenLegal = {
  tipo: TipoLegal; nombre: string; borrador: { id: string; fecha: string } | null;
  versiones: { id: string; version: number; vigente: boolean; cambio: string | null; revisado: boolean; persona: string; fecha: string }[];
};
export type DocumentoLegal = {
  id: string; tipo: TipoLegal; nombre: string; estado: "BORRADOR" | "PUBLICADO" | "REEMPLAZADO"; version: number | null;
  titulo: string; cuerpo: string; cambio: string | null; publicado: string | null;
};

export type Negocio = { razon_social: string; ruc: string; direccion: string | null; correo: string | null; whatsapp: string | null; correo_avisos: string | null };
