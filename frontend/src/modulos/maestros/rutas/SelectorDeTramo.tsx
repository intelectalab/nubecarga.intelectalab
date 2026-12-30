"use client";

import { useEffect, useState } from "react";
import { Aviso, Boton, Selector } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { kmVirtuales, nombreDeTramo, soles, type TablaOficial } from "./tipos";

/** La tabla vigente del MTC. Se pide cada vez que se abre el formulario, por si salió una nueva. */
export function useTablaOficial() {
  const [tabla, setTabla] = useState<TablaOficial>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<TablaOficial>("/tramos-oficiales")
      .then((t) => { if (vigente) { setTabla(t); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  return { tabla, falla, reintentar: () => setVuelta((v) => v + 1) };
}

/** Tramo del Anexo II. El sistema no lo adivina: el mismo destino tiene valores distintos según la carretera. */
export function SelectorDeTramo({ tabla, falla, reintentar, origen, valor, alCambiar, retirado, error }: ReturnType<typeof useTablaOficial> & {
  /** Distrito de origen elegido, o lo que se haya elegido hasta el momento. */
  origen: string;
  valor: string;
  alCambiar: (id: string) => void;
  retirado?: string | null;
  error?: string;
}) {
  if (falla) {
    return (
      <div>
        <Aviso tono="critico" className="mb-3" titulo="No se pudo cargar la tabla oficial">Puede guardar la ruta igual: el tramo queda como estaba.</Aviso>
        <Boton tono="linea" tamano="chico" onClick={reintentar}>Volver a intentar</Boton>
      </div>
    );
  }
  const deLima = saleDeLima(tabla, origen);
  const elegido = tabla?.tramos.find((t) => t.id === valor);
  const ayuda = !tabla ? undefined
    : !tabla.norma ? "Hoy no hay una tabla oficial vigente."
    : origen.length < 6 ? "Elija primero el distrito de origen."
    : !deLima ? "La tabla oficial solo tiene tramos que salen de Lima o Callao. Esta ruta queda sin tramo."
    : elegido ? `${kmVirtuales(elegido.km_virtual)} virtuales, ${soles(elegido.valor_tm)} por tonelada. ${tabla.norma.nombre}.`
    : retirado ? `El tramo a ${retirado} ya no está en la tabla vigente. Elija otro.`
    : "Opcional. Fíjese en la carretera: el valor cambia según el camino.";

  return (
    <Selector etiqueta="Tramo oficial" className="min-w-0" disabled={!deLima || !tabla?.norma} value={deLima ? valor : ""} onChange={(e) => alCambiar(e.target.value)} error={error} ayuda={ayuda}>
      <option value="">{tabla ? "Sin tramo oficial" : "Cargando…"}</option>
      {tabla?.tramos.map((t) => <option key={t.id} value={t.id}>{`${nombreDeTramo(t)} · ${kmVirtuales(t.km_virtual)} · ${soles(t.valor_tm)}`}</option>)}
    </Selector>
  );
}

/** Los lugares que cuentan como Lima los dice la API. */
export const saleDeLima = (tabla: TablaOficial | undefined, origen: string) => origen.length === 6 && Boolean(tabla?.origenes.includes(origen.slice(0, 4)));
