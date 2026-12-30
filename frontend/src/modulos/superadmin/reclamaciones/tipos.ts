import type { Dinero } from "@/lib/dinero";
import type { Hecho } from "../Historial";

export const TONO_DE_ESTADO = { PENDIENTE: "alerta", VENCIDA: "critico", RESPONDIDA: "ok" } as const;

export type Reclamacion = {
  id: string; numero: string; tipo: { codigo: "RECLAMO" | "QUEJA"; nombre: string }; nombre: string; correo: string; fecha: string;
  /** Último día para responder. `dias` son los hábiles que quedan, solo si está por responder. */
  vence: string; dias: number | null; estado: { codigo: keyof typeof TONO_DE_ESTADO; nombre: string };
};
export type ReclamacionCompleta = Reclamacion & {
  codigo_libro: string; documento: string; domicilio: string; telefono: string | null;
  apoderado: { nombre: string; domicilio: string | null; telefono: string | null; correo: string | null } | null;
  bien: string; descripcion: string; monto: Dinero | null; detalle: string; pedido: string; conformidad: string;
  respuesta: { texto: string; fecha: string; persona: string; enviada: string | null } | null; historial: Hecho[];
};

export const quedan = (dias: number) => (dias === 0 ? "Vence hoy" : dias === 1 ? "Queda 1 día hábil" : `Quedan ${dias} días hábiles`);
