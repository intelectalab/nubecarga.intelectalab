import { Tarjeta } from "@/components/ui";
import { fechaCompleta } from "@/lib/fechas";

export type Hecho = { id: string; fecha: string; persona: string | null; accion: string; detalle: string | null };

/** Qué hizo el equipo sobre una empresa o una solicitud, de lo último a lo primero. */
export function Historial({ hechos, vacio }: { hechos: Hecho[]; vacio: string }) {
  return (
    <Tarjeta className="p-4">
      <h3 className="font-bold text-azul">Historial</h3>
      {hechos.length === 0 && <p className="mt-3 text-gris">{vacio}</p>}
      <ol className="mt-1 divide-y divide-linea">
        {hechos.map((h) => (
          <li key={h.id} className="py-3 last:pb-0">
            <p className="font-medium">{h.accion}</p>
            {h.detalle && <p className="wrap-anywhere">{h.detalle}</p>}
            <p className="mt-0.5 text-sm text-gris">{h.persona ?? "Sin identificar"}, <time dateTime={h.fecha}>{fechaCompleta(h.fecha)}</time></p>
          </li>
        ))}
      </ol>
    </Tarjeta>
  );
}
