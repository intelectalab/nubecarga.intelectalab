"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso } from "@/components/ui";
import { soles, valorDe, type Forma } from "./conceptos";
import { MODELOS, type Modelo } from "./tipos";

export type RecargoPosible = { tipo: string; nombre: string; /** Se marca solo al elegir esa carga. */ tipo_carga: string | null; /** Null: todavía no tiene precio. */ forma: Forma | null; valor: number | null };
/** Los importes van en céntimos de sol. */
export type Simulacion = {
  km: number;
  flete: { origen: "MANUAL" | "RUTA" | "CUALQUIER_RUTA" | null; tarifa_id?: string; convenio?: string | null; modelo?: Modelo; precio?: number; cantidad?: number; monto?: number };
  cuenta: { recargos: { tipo: string; nombre: string; forma: Forma; valor: number; horas: number | null; monto: number }[]; subtotal: number; igv: number; total: number; porcentaje_igv: number } | null;
  alcanza: boolean | null;
  /** Solo para quien puede ver márgenes. */
  costo: { por_km: number; km: number; monto: number; margen: number; porcentaje: number } | null;
};

export const POR_CANTIDAD: Partial<Record<Modelo, string>> = { TONELADA: "Toneladas que van", PALETA: "Paletas que van", BULTO: "Bultos que van" };
export const numero = (n: number) => n.toLocaleString("es-PE");

/** «28.5» toneladas son 28500 kilos, sin pasar por decimales. Lo demás se cuenta entero. Null si no es una cantidad. */
export function aCantidad(texto: string, modelo?: Modelo): number | null {
  const partes = /^(\d{1,6})(?:\.(\d{1,3}))?$/.exec(texto.replace(/[\s,]/g, ""));
  if (!partes || (partes[2] && modelo !== "TONELADA")) return null;
  return (modelo === "TONELADA" ? Number(partes[1]) * 1000 + Number((partes[2] ?? "").padEnd(3, "0")) : Number(partes[1])) || null;
}

/** La cuenta de un flete, igual en el simulador y en la cotización. Aquí solo se muestra: la hace el servidor. */
export function Resultado({ s, unidad, vacio, campoDelPrecio = "Probar con otro precio" }: { s: Simulacion; unidad: string; vacio: boolean; /** Dónde se escribe un precio a mano. */ campoDelPrecio?: string }) {
  const { puede } = useSesion();
  const { flete, cuenta, costo } = s;
  if (!flete.origen) return <Aviso tono="alerta" titulo={`No hay precio para esta ruta con ${unidad}`}>Escriba uno en «{campoDelPrecio}»: contará como fuera de tarifario. También puede registrar la tarifa en la pestaña «Tarifas».</Aviso>;

  const m = flete.modelo && MODELOS[flete.modelo];
  const origen = flete.origen === "MANUAL" ? "Precio escrito a mano: fuera de tarifario" : (
    <>
      <Link href={`/panel/tarifario/${flete.tarifa_id}`} className="font-medium text-azul hover:underline">{flete.convenio ? `Convenio de ${flete.convenio}` : "Tarifa general"}</Link>
      {flete.origen === "CUALQUIER_RUTA" && ", para cualquier ruta"}
      {m && flete.precio !== undefined && <span className="block">{soles(flete.precio)} {m.por}{flete.cantidad !== undefined && flete.modelo !== "VIAJE" && ` × ${numero(flete.modelo === "TONELADA" ? flete.cantidad / 1000 : flete.cantidad)}${flete.modelo === "KILOMETRO" ? " km" : ` ${m.unidades}`}`}</span>}
    </>
  );
  if (!cuenta || flete.monto === undefined) return <Aviso titulo={`Este precio es ${m?.por}`}>{origen} Escriba {flete.modelo === "BULTO" ? "cuántos" : "cuántas"} {m?.unidades} van para calcular el flete.</Aviso>;

  return (
    <>
      <dl>
        <Renglon nombre="Flete" detalle={origen} valor={soles(flete.monto)} />
        {cuenta.recargos.map((r) => <Renglon key={r.tipo} nombre={r.nombre} detalle={<>{valorDe(r)}{r.horas !== null && ` × ${r.horas} ${r.horas === 1 ? "hora" : "horas"}`}</>} valor={soles(r.monto)} />)}
        <Renglon fuerte nombre="Subtotal sin IGV" valor={soles(cuenta.subtotal)} />
        <Renglon nombre={`IGV (${cuenta.porcentaje_igv} %)`} valor={soles(cuenta.igv)} />
        <Renglon grande nombre="Total a cobrar" valor={soles(cuenta.total)} />
      </dl>
      {costo && (
        <dl className="border-t border-linea pt-2">
          <Renglon nombre="Kilómetros a costear" detalle={vacio ? `${numero(s.km)} de ida y ${numero(s.km)} de regreso` : "Solo la ida"} valor={`${numero(costo.km)} km`} />
          <Renglon nombre="Costo estimado" detalle={`${soles(costo.por_km)} por km × ${numero(costo.km)} km`} valor={soles(costo.monto)} />
          <Renglon grande nombre="Margen estimado" detalle={`${costo.porcentaje} % del subtotal`} valor={soles(costo.margen)} />
        </dl>
      )}
      {s.alcanza === null ? (
        <Aviso tono="alerta" titulo={`${unidad} no tiene costo por kilómetro`}>No se puede saber si este precio alcanza. {puede("CAMBIAR_COSTEO") ? "Regístrelo en «Recargos y costos»." : "Pida al administrador que lo registre."}</Aviso>
      ) : s.alcanza ? <Aviso tono="ok" titulo="El precio cubre el costo estimado">{costo ? `Quedan ${soles(costo.margen)} sin IGV.` : "Puede ofrecerlo."}</Aviso>
        : costo ? <Aviso tono="critico" titulo="Este flete pierde plata">Cobra {soles(cuenta.subtotal)} y el costo estimado es {soles(costo.monto)}: faltan {soles(-costo.margen)}, sin IGV.</Aviso>
          : <Aviso tono="critico" titulo="El precio está por debajo del costo estimado">Consulte con el administrador antes de ofrecerlo.</Aviso>}
    </>
  );
}

export function Renglon({ nombre, detalle, valor, fuerte = false, grande = false }: { nombre: string; detalle?: ReactNode; valor: string; fuerte?: boolean; grande?: boolean }) {
  return (
    <div className={`flex items-baseline justify-between gap-4 border-b border-linea py-2.5 last:border-b-0 ${fuerte || grande ? "font-semibold" : ""}`}>
      <dt className="min-w-0">{nombre}{detalle && <span className="block text-sm font-normal text-gris">{detalle}</span>}</dt>
      <dd className={`shrink-0 tabular-nums ${grande ? "font-titulo text-xl font-extrabold text-azul" : ""}`}>{valor}</dd>
    </div>
  );
}
