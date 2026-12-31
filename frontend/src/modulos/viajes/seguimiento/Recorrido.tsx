import { Check, Circle } from "lucide-react";
import { Boton, Tarjeta } from "@/components/ui";
import { fechaCompleta } from "@/lib/fechas";
import type { Paso, Seguimiento } from "./tipos";

/** Los pasos del viaje, hechos y por hacer. */
export function Recorrido({ s, gestiona, detenido, alAbrir }: { s: Seguimiento; gestiona: boolean; detenido: boolean; alAbrir: (paso: Paso) => void }) {
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Recorrido</h3>
      <ol className="divide-y divide-linea px-4">
        {s.pasos.map((p) => {
          const bloqueado = p.tipo === "DESCARGADO" && detenido;
          const registra = gestiona && !p.hecho && s.puede.registrar_pasos && p.tipo !== "SALIDA" && (p.tipo !== "REGRESO" || s.pasos.some((x) => x.tipo === "DESCARGADO" && x.hecho));
          return (
            <li key={p.tipo} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
              <span aria-hidden className={`grid size-7 shrink-0 place-items-center rounded-full ${p.hecho ? "bg-ok-tinte text-ok" : "text-gris"}`}>{p.hecho ? <Check size={16} strokeWidth={3} /> : <Circle size={16} />}</span>
              <div className="min-w-0 flex-1 basis-48">
                <p className={p.hecho ? "font-semibold" : "text-gris"}>{p.nombre}{!p.hecho && <span className="sr-only">, pendiente</span>}</p>
                {p.hecho && (
                  <p className="text-sm wrap-anywhere text-gris">
                    <span className="text-tinta tabular-nums">{fechaCompleta(p.hecho.fecha)}</span>
                    {p.hecho.ubicacion && ` · ${p.hecho.ubicacion}`}
                    {p.hecho.odometro !== null && ` · ${p.hecho.odometro.toLocaleString("es-PE")} km en el odómetro`}
                    {p.hecho.observacion && <span className="block">{p.hecho.observacion}</span>}
                  </p>
                )}
                {bloqueado && registra && <p className="text-sm text-alerta-texto">Primero registre que la unidad retomó el viaje.</p>}
              </div>
              {registra && <Boton tono="linea" tamano="chico" disabled={bloqueado} aria-label={`Registrar ${p.nombre.toLowerCase()}`} onClick={() => alAbrir(p)}>Registrar</Boton>}
              {gestiona && p.hecho && s.puede.registrar_pasos && <Boton tono="linea" tamano="chico" aria-label={`Corregir ${p.nombre.toLowerCase()}`} onClick={() => alAbrir(p)}>Corregir</Boton>}
            </li>
          );
        })}
      </ol>
      {(s.guia.numero || s.kilometros.length > 0) && (
        <p className="border-t border-linea px-4 py-3 text-sm text-gris">
          {s.guia.numero && <>Guía de remisión <strong className="text-tinta">{s.guia.numero}</strong>. </>}
          {s.kilometros.map((k) => `Recorrió ${k.km.toLocaleString("es-PE")} km ${k.vacio ? "vacío de regreso" : "con carga"}. `)}
        </p>
      )}
    </Tarjeta>
  );
}
