"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import { Aviso, Indicador, Tarjeta } from "@/components/ui";
import type { Entrada } from "@/components/marco/menu";
import { fechaCorta } from "@/lib/fechas";
import { EstadoDeCarga } from "./EstadoDeCarga";
import { quedan } from "./reclamaciones/tipos";
import { useDatos } from "./useDatos";

type Grupo<F> = { total: number; filas: F[] };
type PorLaPagina =
  | { clave: "SIN_CORREO_DE_AVISOS" }
  | { clave: "DATOS_POR_COMPLETAR"; faltan: string[] }
  | { clave: "LEGAL_SIN_PUBLICAR" | "LEGAL_CON_BORRADOR"; tipo: string; nombre: string; id?: string };

type Datos = {
  empresas: { activas: number; suspendidas: number; nuevas: number };
  reclamos: Grupo<{ id: string; numero: string; nombre: string; vence: string; dias: number | null }> & { vencidos: number };
  solicitudes: Grupo<{ id: string; empresa: string; nombre: string; dias: number }>;
  invitaciones: Grupo<{ id: string; nombre: string; empresa_id: string; empresa: string; dias: number }>;
  sin_plan: Grupo<{ id: string; empresa: string; dias: number }>;
  pagina: PorLaPagina[];
};

const hace = (dias: number) => (dias === 0 ? "hoy" : dias === 1 ? "ayer" : `hace ${dias} días`);
const conjunto = new Intl.ListFormat("es", { type: "conjunction" });

export function PantallaInicio() {
  const { datos: d, falla, recargar } = useDatos<Datos>("/superadmin/inicio");
  if (!d) return <EstadoDeCarga falla={falla} alReintentar={recargar} />;
  const alDia = !d.reclamos.total && !d.solicitudes.total && !d.invitaciones.total && !d.sin_plan.total && !d.pagina.length;

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Reclamos por responder" valor={d.reclamos.total} detalle={d.reclamos.vencidos ? `${d.reclamos.vencidos} fuera de plazo` : "ninguno fuera de plazo"} tono={d.reclamos.vencidos ? "critico" : d.reclamos.total ? "alerta" : "ok"} />
        <Indicador titulo="Solicitudes sin responder" valor={d.solicitudes.total} detalle={d.solicitudes.filas[0] ? `la más antigua llegó ${hace(d.solicitudes.filas[0].dias)}` : "todas respondidas"} tono={d.solicitudes.total ? "alerta" : "ok"} />
        <Indicador titulo="Empresas activas" valor={d.empresas.activas} detalle={d.empresas.nuevas === 1 ? "1 nueva este mes" : `${d.empresas.nuevas} nuevas este mes`} />
        <Indicador titulo="Empresas suspendidas" valor={d.empresas.suspendidas} detalle="sin acceso" />
      </dl>

      {alDia && <Aviso tono="ok" titulo="Todo al día">No hay nada por atender ahora.</Aviso>}

      <div className="grid items-start gap-5 xl:grid-cols-2">
        <Pendientes titulo="Reclamos por responder" grupo={d.reclamos} todos="/superadmin/reclamaciones" fila={(r) => (
          <Fila key={r.id} ruta={`/superadmin/reclamaciones/${r.id}`} nombre={r.nombre} detalle={`Hoja ${r.numero}`} urgente={r.dias === null || r.dias <= 3} plazo={r.dias === null ? `Venció el ${fechaCorta(r.vence)}` : quedan(r.dias)} />
        )} />
        <Pendientes titulo="Solicitudes sin responder" grupo={d.solicitudes} todos="/superadmin/solicitudes" fila={(s) => (
          <Fila key={s.id} ruta={`/superadmin/solicitudes/${s.id}`} nombre={s.empresa} detalle={s.nombre} plazo={`Llegó ${hace(s.dias)}`} />
        )} />
        <Pendientes titulo="Invitaciones sin aceptar" grupo={d.invitaciones} todos="/superadmin/empresas" fila={(i) => (
          <Fila key={i.id} ruta={`/superadmin/empresas/${i.empresa_id}`} nombre={i.empresa} detalle={i.nombre} plazo={`Registrada ${hace(i.dias)}`} />
        )} />
        <Pendientes titulo="Empresas sin plan" grupo={d.sin_plan} todos="/superadmin/plan-por-empresa" fila={(e) => (
          <Fila key={e.id} ruta={`/superadmin/empresas/${e.id}`} nombre={e.empresa} plazo={`Alta ${hace(e.dias)}`} />
        )} />
        {d.pagina.length > 0 && (
          <Tarjeta>
            <h2 className="border-b border-linea px-4 py-3 font-bold">Falta completar en la página</h2>
            <ul className="divide-y divide-linea">{d.pagina.map((p) => <FilaDeLaPagina key={"tipo" in p ? p.tipo : p.clave} aviso={p} />)}</ul>
          </Tarjeta>
        )}
      </div>
    </div>
  );
}

/** Los más urgentes de un tipo. Si no hay ninguno, no ocupa lugar. */
function Pendientes<F>({ titulo, grupo, todos, fila }: { titulo: string; grupo: Grupo<F>; todos: Entrada["ruta"]; fila: (f: F) => ReactNode }) {
  if (grupo.total === 0) return null;
  return (
    <Tarjeta>
      <div className="flex flex-wrap items-center justify-between gap-x-4 border-b border-linea px-4 py-3">
        <h2 className="font-bold">{titulo}</h2>
        <Link href={todos} className="text-sm font-medium text-azul underline underline-offset-4">{grupo.total > grupo.filas.length ? `Ver los ${grupo.total}` : "Ver la lista"}</Link>
      </div>
      <ul className="divide-y divide-linea">{grupo.filas.map(fila)}</ul>
    </Tarjeta>
  );
}

function Fila({ ruta, nombre, detalle, plazo, urgente = false }: { ruta: Entrada["ruta"]; nombre: string; detalle?: string; plazo?: string; urgente?: boolean }) {
  return (
    <li>
      <Link href={ruta} className="flex flex-wrap items-baseline justify-between gap-x-4 px-4 py-3 hover:bg-azul-tinte focus-visible:-outline-offset-3">
        <span className="min-w-0"><span className="font-semibold wrap-anywhere text-azul">{nombre}</span>{detalle && <span className="block text-sm wrap-anywhere text-gris">{detalle}</span>}</span>
        {plazo && <span className={`text-sm ${urgente ? "font-semibold text-critico" : "text-gris"}`}>{plazo}</span>}
      </Link>
    </li>
  );
}

function FilaDeLaPagina({ aviso: a }: { aviso: PorLaPagina }) {
  switch (a.clave) {
    case "SIN_CORREO_DE_AVISOS": return <Fila ruta="/superadmin/negocio" nombre="Poner el correo de avisos" detalle="Mientras falte, nadie recibe un correo cuando llega una solicitud o un reclamo." />;
    case "DATOS_POR_COMPLETAR": return <Fila ruta="/superadmin/negocio" nombre="Completar los datos del negocio" detalle={`Falta ${conjunto.format(a.faltan)}.`} />;
    case "LEGAL_SIN_PUBLICAR": return <Fila ruta={a.id ? `/superadmin/legales/${a.id}` : "/superadmin/legales"} nombre={`Publicar: ${a.nombre}`} detalle={a.id ? "Hay un borrador sin publicar." : "Todavía no se escribió."} />;
    case "LEGAL_CON_BORRADOR": return <Fila ruta={`/superadmin/legales/${a.id}`} nombre={`Terminar los cambios: ${a.nombre}`} detalle="Hay un borrador con cambios sin publicar." />;
  }
}
