"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Boton, EnlaceBoton, Etiqueta, Tarjeta } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { avisar } from "@/lib/avisos";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { ConPermiso } from "../ConPermiso";
import { diaDe, kilos, RUTA } from "../tipos";
import { TableroDeLaSemana } from "./TableroDeLaSemana";
import { masDias, semanaEscrita, type PorProgramar, type Tablero, type ViajeDelTablero } from "./tipos";
import { VentanaDeMover, type Destino } from "./VentanaDeMover";

export function PantallaProgramacion() {
  return <ConPermiso para="PROGRAMAR_VIAJES"><Contenido /></ConPermiso>;
}

const cuantas = (n: number, una: string, varias: string) => `${n} ${n === 1 ? una : varias}`;
/** Se abre la orden con la unidad y el día donde se soltó. */
const enlaceDe = (x: PorProgramar, destino?: Destino) => {
  const q = new URLSearchParams({ ...(x.tipo === "SOLICITUD" && { solicitud: x.id }), ...(destino && { unidad: destino.unidad, dia: destino.dia }) }).toString();
  return `${RUTA}/${x.tipo === "SOLICITUD" ? "nueva" : x.id}${q && `?${q}`}`;
};

function Contenido() {
  const router = useRouter();
  // Sin semana, el servidor da la actual.
  const [semana, setSemana] = useState<string>();
  const [vuelta, setVuelta] = useState(0);
  const [t, setTablero] = useState<Tablero>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [cargando, setCargando] = useState(true);
  const [enElAire, setEnElAire] = useState<{ viaje: ViajeDelTablero } | { pendiente: PorProgramar }>();
  const [moviendo, setMoviendo] = useState<{ v: ViajeDelTablero; destino?: Destino }>();

  useEffect(() => {
    let vigente = true;
    pedir<Tablero>(`/programacion${semana ? `?semana=${semana}` : ""}`)
      .then((nuevo) => { if (vigente) { setTablero(nuevo); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); })
      .finally(() => { if (vigente) setCargando(false); });
    return () => { vigente = false; };
  }, [semana, vuelta]);

  // Next guarda la página oculta al salir: al volver se pide de nuevo.
  useEffect(() => () => { setTablero(undefined); setMoviendo(undefined); setEnElAire(undefined); setCargando(true); }, []);

  const ir = (dia?: string) => { setCargando(true); setSemana(dia); setVuelta((n) => n + 1); };
  const deEsta = t && t.hoy >= t.semana && t.hoy <= masDias(t.semana, 6);
  const porVencer = t?.conductores.filter((c) => c.avisos.length > 0) ?? [];

  return (
    <div className="grid grid-cols-1 gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="grid gap-2">
          <h2 className="text-xl font-extrabold tracking-tight text-azul sm:text-2xl">{t ? `Semana del ${semanaEscrita(t.semana)}` : "Programación de la semana"}</h2>
          {t && (
            <div className="flex flex-wrap gap-2">
              <Etiqueta tono="info">{cuantas(t.ahora.unidades, "unidad", "unidades")}</Etiqueta>
              <Etiqueta tono="ok">{cuantas(t.ahora.libres, "libre hoy", "libres hoy")}</Etiqueta>
              <Etiqueta>{cuantas(t.ahora.salen, "sale hoy", "salen hoy")}</Etiqueta>
              {t.ahora.salen_sin_guia > 0 && <Etiqueta tono="critico">{cuantas(t.ahora.salen_sin_guia, "sale hoy sin guía", "salen hoy sin guía")}</Etiqueta>}
              <Etiqueta>En taller: próximamente</Etiqueta>
            </div>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          <Boton tono="linea" tamano="chico" disabled={!t || cargando} onClick={() => t && ir(masDias(t.semana, -7))}>Semana anterior</Boton>
          {t && !deEsta && <Boton tono="linea" tamano="chico" disabled={cargando} onClick={() => ir()}>Esta semana</Boton>}
          <Boton tono="linea" tamano="chico" disabled={!t || cargando} onClick={() => t && ir(masDias(t.semana, 7))}>Semana siguiente</Boton>
          <EnlaceBoton tamano="chico" href={`${RUTA}/nueva`}>Nueva orden de viaje</EnlaceBoton>
        </div>
      </div>
      {falla && <div><AvisoDeError error={falla} /><Boton tono="linea" tamano="chico" onClick={() => ir(semana)}>Volver a intentar</Boton></div>}
      {!t && !falla && <p role="status" className="text-gris">Cargando la semana…</p>}
      {t && (
        <>
          {t.por_programar.total > 0 && (
            <Tarjeta>
              <div className="border-b border-linea px-4 py-3">
                <h3 className="font-bold text-azul">Por programar ({t.por_programar.total})</h3>
                <p className="text-sm text-gris"><span className="hidden lg:inline">Arrastre una a la unidad y el día, o ábrala para llenarla.</span><span className="lg:hidden">Ábrala para elegir la unidad y el día.</span></p>
              </div>
              <ul className="flex max-h-56 flex-wrap gap-2 overflow-y-auto p-4">
                {t.por_programar.lista.map((x) => (
                  <li key={x.id} draggable onDragStart={(e) => { e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", x.nombre); setEnElAire({ pendiente: x }); }} onDragEnd={() => setEnElAire(undefined)}
                    className="w-full cursor-grab rounded border border-l-4 border-linea border-l-alerta bg-superficie px-3 py-2 text-sm active:cursor-grabbing sm:w-60">
                    <Link href={enlaceDe(x)} draggable={false} className="font-semibold text-azul hover:underline">{x.nombre}</Link> <span className="text-gris">{x.fecha ? diaDe(x.fecha) : "sin fecha"}</span>
                    <span className="block truncate" title={x.cliente}>{x.cliente}</span>
                    <span className="block text-gris">{x.ruta}{x.peso_kg !== null && ` · ${kilos(x.peso_kg)}`}</span>
                  </li>
                ))}
              </ul>
              {t.por_programar.total > t.por_programar.lista.length && <p className="border-t border-linea px-4 py-3 text-sm text-gris">Se muestran las {t.por_programar.lista.length} más urgentes. El resto está en Órdenes de viaje.</p>}
            </Tarjeta>
          )}
          <Tarjeta className={`overflow-hidden transition-opacity motion-reduce:transition-none ${cargando ? "opacity-60" : ""}`}>
            {t.unidades.length + t.terceros.length === 0 ? <p className="p-6 text-gris">Todavía no hay unidades activas. Regístrelas en «Unidades y remolques» para ver su semana.</p> : (
              <TableroDeLaSemana tablero={t} arrastrando={Boolean(enElAire)} alTomar={(viaje) => setEnElAire({ viaje })} alTerminarDeArrastrar={() => setEnElAire(undefined)} alMover={(v) => setMoviendo({ v })}
                alSoltar={(u, dia) => {
                  const que = enElAire;
                  setEnElAire(undefined);
                  if (!que) return;
                  if ("viaje" in que) setMoviendo({ v: que.viaje, destino: { unidad: u.id, dia } });
                  else router.push(enlaceDe(que.pendiente, { unidad: u.id, dia }));
                }} />
            )}
            <p className="border-t border-linea px-4 py-3 text-sm text-gris">
              Verde: programado. Azul: en ruta. Amarillo: hay algo que revisar. Rojo: con incidencia. Solo se mueven las órdenes que todavía no salen. La licencia y el SCTR vencidos impiden programar; los documentos de la unidad solo avisan. Las unidades en taller se verán cuando exista Mantenimiento.
            </p>
          </Tarjeta>
          {porVencer.length > 0 && (
            <Tarjeta>
              <h3 className="border-b border-linea px-4 py-3 font-bold text-azul">Conductores con documentos por atender ({porVencer.length})</h3>
              <ul className="grid gap-x-6 gap-y-3 p-4 sm:grid-cols-2 xl:grid-cols-3">
                {porVencer.map((c) => <li key={c.id} className="text-sm"><span className="font-semibold">{c.nombre}</span>{c.avisos.map((a) => <span key={a.texto} className={`block ${a.vencido ? "text-critico" : "text-alerta"}`}>{a.texto}</span>)}</li>)}
              </ul>
            </Tarjeta>
          )}
          {moviendo && <VentanaDeMover v={moviendo.v} destino={moviendo.destino} tablero={t} alCerrar={() => setMoviendo(undefined)} alTerminar={(mensaje) => { setMoviendo(undefined); avisar(mensaje); setVuelta((n) => n + 1); }} />}
        </>
      )}
    </div>
  );
}
