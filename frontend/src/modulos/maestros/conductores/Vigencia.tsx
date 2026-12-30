import { fechaCorta } from "@/lib/fechas";
import { cuantoFalta, estadoSegun } from "@/modulos/documentos/tipos";

const COLOR = { VENCIDO: "text-critico", CRITICO: "text-critico", PROXIMO: "text-alerta", VIGENTE: "text-gris" };

/** Fecha de vencimiento y, debajo, cuánto falta. */
export function Vigencia({ de }: { de: { vence: string; dias: number } | null }) {
  if (!de) return <span className="font-normal text-critico">Sin subir</span>;
  return (
    <span className="whitespace-nowrap">
      {fechaCorta(de.vence)}
      <span className={`block text-sm font-normal ${COLOR[estadoSegun(de.dias)]}`}>{cuantoFalta(de.dias)}</span>
    </span>
  );
}
