"use client";

import { useState } from "react";
import { Boton, Tarjeta } from "@/components/ui";
import { fechaCompleta } from "@/lib/fechas";
import type { Seguimiento } from "./tipos";

const PRIMEROS = 5;

/** Quién hizo qué con la orden, lo último primero. */
export function Historial({ eventos }: { eventos: Seguimiento["historial"] }) {
  const [todos, setTodos] = useState(false);
  return (
    <Tarjeta>
      <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Historial</h3>
      <ol className="divide-y divide-linea px-4">
        {(todos ? eventos : eventos.slice(0, PRIMEROS)).map((e) => (
          <li key={e.id} className="py-3 text-sm wrap-anywhere">
            <p className="font-semibold">{e.accion}</p>
            <p className="text-gris tabular-nums">{e.usuario}, {fechaCompleta(e.fecha)}</p>
            {e.antes && <p className="mt-1 text-gris">Antes: {e.antes}</p>}
            {e.despues && <p className="mt-1">{e.antes && "Ahora: "}{e.despues}</p>}
          </li>
        ))}
      </ol>
      {eventos.length > PRIMEROS && <div className="border-t border-linea p-3"><Boton tono="linea" tamano="chico" onClick={() => setTodos(!todos)}>{todos ? "Ver solo lo último" : `Ver todo (${eventos.length})`}</Boton></div>}
    </Tarjeta>
  );
}
