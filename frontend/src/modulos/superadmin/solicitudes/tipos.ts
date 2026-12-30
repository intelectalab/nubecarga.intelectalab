import type { Dinero } from "@/lib/dinero";
import type { Hecho } from "../Historial";

export const ETAPAS = [["NUEVO", "Nuevo"], ["CONTACTADO", "Contactado"], ["DEMOSTRACION", "Demostración"], ["PROPUESTA", "Propuesta"], ["CERRADO", "Cerrado"]] as const;
export type Etapa = (typeof ETAPAS)[number][0];

export type Solicitud = {
  id: string;
  nombre: string;
  empresa: string;
  ruc: string | null;
  telefono: string | null;
  correo: string;
  flota: string;
  plan: string;
  etapa: { codigo: Etapa; nombre: string };
  origen: "WEB" | "MANUAL";
  fecha: string;
  archivada: boolean;
  empresa_id: string | null;
};

export type SolicitudCompleta = Solicitud & {
  mensaje: string | null;
  consentimiento: { texto: string; fecha: string };
  notas: { id: string; texto: string; persona: string; fecha: string }[];
  historial: Hecho[];
};

export type Tablero = { valor_mensual: Dinero; etapas: { codigo: Etapa; nombre: string; total: number; solicitudes: Solicitud[] }[] };

export const TONO_DE_ETAPA = { NUEVO: "critico", CONTACTADO: "info", DEMOSTRACION: "info", PROPUESTA: "alerta", CERRADO: "ok" } as const;

/** Conversación de WhatsApp con la persona. Un celular peruano escrito sin código de país lleva el 51. */
export function whatsappDe(s: Solicitud): string | undefined {
  const numero = s.telefono?.replace(/\D/g, "");
  if (!numero || numero.length < 9) return undefined;
  const completo = /^9\d{8}$/.test(numero) ? `51${numero}` : numero;
  return `https://wa.me/${completo}?text=${encodeURIComponent(`Hola, ${s.nombre.split(" ")[0]}. Le escribimos de NubeCarga por su solicitud de demostración.`)}`;
}
