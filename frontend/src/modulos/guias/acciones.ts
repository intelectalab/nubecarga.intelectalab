import { descargar, pedir } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import type { EstadoDeGuia } from "./tipos";

/** Los tres archivos de una guía aceptada, como los nombra la API. */
export const ARCHIVOS = [["pdf", "PDF para imprimir"], ["xml", "XML"], ["cdr", "Constancia (CDR)"]] as const;

export const descargarArchivo = (guia: string, archivo: (typeof ARCHIVOS)[number][0]) => descargar(`/guias/${guia}/archivos/${archivo}`);

/** Vuelve a enviar una guía en espera y dice cómo quedó. */
export async function reintentar(guia: string): Promise<void> {
  const r = await pedir<{ numero: string | null; estado: EstadoDeGuia; intentos: number }>(`/guias/${guia}/reintento`, { metodo: "POST" });
  avisar(r.estado === "ACEPTADA" ? `La guía ${r.numero} fue aceptada.` : r.estado === "RECHAZADA" ? `La guía ${r.numero} fue rechazada. Revise el motivo.` : `El servicio sigue sin responder. Ya van ${r.intentos} intentos.`);
}

