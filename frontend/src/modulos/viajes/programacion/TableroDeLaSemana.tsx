"use client";

import { ArrowLeftRight } from "lucide-react";
import Link from "next/link";
import { useState, type DragEvent, type ReactNode } from "react";
import { Etiqueta } from "@/components/ui";
import { ESTADOS, RUTA, type EstadoDeViaje } from "../tipos";
import { encabezado, enRenglones, masDias, type Barra, type Tablero, type UnidadDelTablero, type ViajeDelTablero } from "./tipos";

const COLORES: Record<EstadoDeViaje, string> = {
  BORRADOR: "", ANULADO: "",
  PROGRAMADO: "border-ok bg-ok-tinte",
  EN_RUTA: "border-azul bg-azul-tinte",
  INCIDENCIA: "border-critico bg-critico-tinte",
  DESCARGADO: "border-control bg-papel", CERRADO: "border-control bg-papel",
};
const color = (v: ViajeDelTablero | null) => !v ? "border-dashed border-control bg-papel text-gris" : v.avisos.length && v.estado !== "INCIDENCIA" ? "border-alerta bg-alerta-tinte" : COLORES[v.estado];
const COLUMNAS = "grid grid-cols-[11rem_repeat(7,minmax(0,1fr))]";

type Props = {
  tablero: Tablero;
  /** Hay algo en el aire que se puede soltar. */
  arrastrando: boolean;
  alTomar: (v: ViajeDelTablero) => void;
  alTerminarDeArrastrar: () => void;
  alSoltar: (unidad: UnidadDelTablero, dia: string) => void;
  alMover: (v: ViajeDelTablero) => void;
};

/** Computadora: unidades por días, arrastrando. Celular y tableta: la misma semana en lista, con el botón «Mover». */
export function TableroDeLaSemana(p: Props) {
  const { tablero: t } = p;
  const dias = [0, 1, 2, 3, 4, 5, 6].map((n) => masDias(t.semana, n));
  return (
    <>
      <div className="hidden lg:block">
        <div aria-hidden className={`${COLUMNAS} border-b border-linea bg-papel text-sm font-semibold`}>
          <span className="px-3 py-2.5">Unidad</span>
          {dias.map((d) => <span key={d} className={`border-l border-linea px-2 py-2.5 ${d === t.hoy ? "bg-azul-tinte text-azul" : ""}`}>{encabezado(d)}{d === t.hoy && <span className="block text-xs">Hoy</span>}</span>)}
        </div>
        <ul>
          {t.unidades.map((u) => <Fila key={u.id} nombre={u.placa} titulo={<Unidad u={u} />} esUnidad barras={u.viajes} dias={dias} hoy={t.hoy} recibe={p.arrastrando && u.activa} {...p} alSoltar={(dia) => p.alSoltar(u, dia)} />)}
          {t.terceros.map((x) => <Fila key={x.nombre} nombre={x.nombre} titulo={<><span className="font-semibold wrap-anywhere">{x.nombre}</span><span className="block text-sm text-gris">Transportista contratado</span></>} barras={x.viajes} dias={dias} hoy={t.hoy} recibe={false} {...p} alSoltar={() => {}} />)}
        </ul>
      </div>
      <ul className="lg:hidden">
        {t.unidades.map((u) => <EnLista key={u.id} titulo={<Unidad u={u} />} barras={u.viajes} dias={dias} alMover={p.alMover} />)}
        {t.terceros.map((x) => <EnLista key={x.nombre} titulo={<><span className="font-semibold">{x.nombre}</span><span className="block text-sm text-gris">Transportista contratado</span></>} barras={x.viajes} dias={dias} alMover={p.alMover} />)}
      </ul>
    </>
  );
}

function Unidad({ u }: { u: UnidadDelTablero }) {
  return (
    <>
      <Link href={`/panel/unidades/${u.id}`} draggable={false} className="font-semibold whitespace-nowrap text-azul hover:underline">{u.placa}</Link> <span className="text-sm text-gris">{u.configuracion}</span>
      {!u.activa && <span className="block"><Etiqueta>Inactiva</Etiqueta></span>}
      {u.avisos.map((a) => <span key={a.texto} className={`block text-xs font-medium ${a.vencido ? "text-critico" : "text-alerta"}`}>{a.texto}</span>)}
    </>
  );
}

function Fila({ nombre, titulo, esUnidad = false, barras, dias, hoy, recibe, alTomar, alTerminarDeArrastrar, alSoltar, alMover }: Pick<Props, "alTomar" | "alTerminarDeArrastrar" | "alMover"> & {
  nombre: string; titulo: ReactNode; /** De un transportista no se sabe qué tiene libre. */ esUnidad?: boolean; barras: Barra[]; dias: string[]; hoy: string; recibe: boolean; alSoltar: (dia: string) => void;
}) {
  const [encima, setEncima] = useState<number>();
  const puestas = enRenglones(barras);
  const renglones = Math.max(1, ...puestas.map((b) => b.renglon + 1));
  // Por posición: los viajes tapan los días, y también se puede soltar sobre ellos.
  const diaDe = (e: DragEvent<HTMLElement>) => { const caja = e.currentTarget.getBoundingClientRect(); return Math.min(6, Math.max(0, Math.floor(((e.clientX - caja.left) / caja.width) * 7))); };
  const sirve = (n: number) => dias[n] >= hoy;

  return (
    <li className={`${COLUMNAS} border-b border-linea last:border-b-0`}>
      <div className="px-3 py-2.5">{titulo}</div>
      <div
        aria-label={`Semana de ${nombre}`} role="group"
        className="relative col-span-7 grid grid-cols-7 gap-y-1"
        style={{ gridTemplateRows: `repeat(${renglones}, minmax(4rem, auto))` }}
        onDragOver={(e) => { if (!recibe) return; const n = diaDe(e); setEncima(n); if (sirve(n)) { e.preventDefault(); e.dataTransfer.dropEffect = "move"; } }}
        onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setEncima(undefined); }}
        onDrop={(e) => { e.preventDefault(); setEncima(undefined); const n = diaDe(e); if (recibe && sirve(n)) alSoltar(dias[n]); }}
      >
        {dias.map((d, n) => {
          const ocupado = barras.some((b) => b.dia <= n && n < b.dia + b.dias);
          return (
            <span key={d} style={{ gridColumn: n + 1, gridRow: `1 / span ${renglones}` }} className={`border-l border-linea px-2 py-2.5 text-sm text-gris ${recibe && encima === n && sirve(n) ? "bg-azul-tinte outline-2 -outline-offset-2 outline-azul" : d < hoy ? "bg-papel" : ""}`}>
              {esUnidad && !ocupado && d >= hoy && "Libre"}
            </span>
          );
        })}
        {puestas.map((b) => (
          <div
            key={b.viaje?.id ?? `${b.dia}-${b.renglon}`}
            draggable={Boolean(b.viaje?.se_mueve)}
            onDragStart={(e) => { if (!b.viaje) return; e.dataTransfer.effectAllowed = "move"; e.dataTransfer.setData("text/plain", `Orden ${b.viaje.numero}`); alTomar(b.viaje); }}
            onDragEnd={alTerminarDeArrastrar}
            style={{ gridColumn: `${b.dia + 1} / span ${b.dias}`, gridRow: b.renglon + 1 }}
            className={`relative m-1 min-w-0 rounded border border-l-4 px-2 py-1.5 text-sm ${color(b.viaje)} ${b.viaje?.se_mueve ? "cursor-grab active:cursor-grabbing" : ""}`}
          >
            <Detalle b={b} alMover={alMover} corto={b.dias === 1} />
          </div>
        ))}
      </div>
    </li>
  );
}

function Detalle({ b, alMover, corto = false }: { b: Barra; alMover: (v: ViajeDelTablero) => void; corto?: boolean }) {
  const v = b.viaje;
  if (!v) return <span>Ocupada en otra sucursal</span>;
  return (
    <div className="flex items-start justify-between gap-1">
      <div className="min-w-0 wrap-anywhere">
        <Link href={`${RUTA}/${v.id}`} draggable={false} className="font-semibold text-azul hover:underline">{v.ruta}</Link>
        <span className="block">{v.numero} · {ESTADOS[v.estado].nombre.toLowerCase()}</span>
        {!corto && <span className="block text-gris">{[v.cliente, v.conductor].filter(Boolean).join(" · ")}{v.carreta && <> · <span className="whitespace-nowrap">carreta {v.carreta}</span></>}</span>}
        {v.avisos.map((a) => <span key={a} className="block font-semibold text-alerta-texto">{a}</span>)}
      </div>
      {v.se_mueve && <button type="button" onClick={() => alMover(v)} aria-label={`Mover orden ${v.numero}`} title="Mover a otro día o unidad" className="grid size-8 shrink-0 place-items-center rounded text-azul hover:bg-superficie max-lg:size-11"><ArrowLeftRight aria-hidden size={16} /></button>}
    </div>
  );
}

function EnLista({ titulo, barras, dias, alMover }: { titulo: ReactNode; barras: Barra[]; dias: string[]; alMover: (v: ViajeDelTablero) => void }) {
  return (
    <li className="grid gap-2 border-b border-linea p-4 last:border-b-0">
      <div>{titulo}</div>
      {barras.length === 0 && <p className="text-sm text-gris">Libre toda la semana</p>}
      {barras.map((b, i) => (
        <div key={b.viaje?.id ?? i} className={`rounded border border-l-4 px-3 py-2 text-sm ${color(b.viaje)}`}>
          <span className="block text-xs font-semibold text-gris">{encabezado(dias[b.dia])}{b.dias > 1 && ` a ${encabezado(dias[b.dia + b.dias - 1]).toLowerCase()}`}</span>
          <Detalle b={b} alMover={alMover} />
        </div>
      ))}
    </li>
  );
}
