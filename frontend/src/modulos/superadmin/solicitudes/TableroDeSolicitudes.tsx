"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Boton, Indicador } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { dinero } from "@/lib/dinero";
import { haceCuanto } from "@/lib/fechas";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { PanelDeSolicitud } from "./PanelDeSolicitud";
import type { Tablero } from "./tipos";

/** Las solicitudes por etapa. La etapa se cambia en la ficha, con botones: sirve igual con el dedo y el teclado. */
export function TableroDeSolicitudes() {
  const [tablero, setTablero] = useState<Tablero>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [registrando, setRegistrando] = useState(false);

  useEffect(() => {
    let vigente = true;
    pedir<Tablero>("/superadmin/solicitudes/tablero")
      .then((t) => { if (vigente) { setTablero(t); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  const total = (codigo: string) => tablero?.etapas.find((e) => e.codigo === codigo)?.total ?? 0;
  const abiertas = tablero?.etapas.filter((e) => e.codigo !== "CERRADO").reduce((suma, e) => suma + e.total, 0) ?? 0;
  return (
    <div className="grid gap-5">
      {falla && <div><AvisoDeError error={falla} /><Boton tono="linea" tamano="chico" onClick={() => setVuelta((v) => v + 1)}>Volver a intentar</Boton></div>}
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Indicador titulo="Por atender" valor={tablero ? total("NUEVO") : "…"} detalle="nadie las contactó aún" tono={total("NUEVO") ? "critico" : "ok"} />
        <Indicador titulo="Abiertas" valor={tablero ? abiertas : "…"} detalle="sin contar las cerradas" />
        <Indicador titulo="Valor mensual estimado" valor={tablero ? dinero(tablero.valor_mensual) : "…"} detalle="referencia interna, según el plan de interés" />
      </dl>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-bold">Solicitudes por etapa</h2>
        <Boton tamano="chico" onClick={() => setRegistrando(true)}>Registrar solicitud</Boton>
      </div>
      {!tablero && !falla && <p role="status" className="text-gris">Cargando…</p>}
      {tablero && (
        <div tabIndex={0} role="group" aria-label="Tablero de solicitudes" className="grid auto-cols-[minmax(12rem,1fr)] grid-flow-col items-start gap-3 overflow-x-auto pb-3">
          {tablero.etapas.map((e) => (
            <section key={e.codigo} aria-label={e.nombre} className="rounded-lg border border-linea bg-superficie">
              <h3 className="flex items-center justify-between gap-2 border-b border-linea px-3 py-2.5 text-base font-bold">{e.nombre}<span className="rounded-full bg-azul-tinte px-2 text-sm text-azul tabular-nums">{e.total}</span></h3>
              <ul className="grid gap-2 p-2">
                {e.solicitudes.map((s) => (
                  <li key={s.id}>
                    <Link href={`/superadmin/solicitudes/${s.id}`} className="block rounded border border-linea p-3 text-sm hover:border-azul">
                      <span className="block font-semibold wrap-anywhere text-azul">{s.empresa}</span>
                      <span className="block wrap-anywhere">{s.nombre}</span>
                      <span className="mt-1.5 block text-gris">{s.flota} unidades, {s.plan === "Aún no lo sabe" ? "sin plan elegido" : `plan ${s.plan}`}</span>
                      <span className="block text-gris">{haceCuanto(s.fecha)}</span>
                    </Link>
                  </li>
                ))}
                {e.total === 0 && <li className="px-1 py-3 text-sm text-gris">Ninguna en esta etapa.</li>}
                {e.total > e.solicitudes.length && <li><Link href="/superadmin/solicitudes/lista" className="block px-1 py-2 text-sm font-medium text-azul hover:underline">Ver las {e.total} en la lista</Link></li>}
              </ul>
            </section>
          ))}
        </div>
      )}
      {registrando && <PanelDeSolicitud alCerrar={() => setRegistrando(false)} alTerminar={(mensaje) => { setRegistrando(false); avisar(mensaje); setVuelta((v) => v + 1); }} />}
    </div>
  );
}
