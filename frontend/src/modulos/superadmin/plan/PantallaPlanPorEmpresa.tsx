"use client";

import Link from "next/link";
import { useMemo, useState } from "react";
import { Aviso, Boton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { avisar } from "@/lib/avisos";
import { dinero, type Dinero } from "@/lib/dinero";
import { fechaCorta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { ESTADOS } from "../empresas/tipos";
import type { Plan } from "../pagina/tipos";
import { useSuperadmin } from "../sesion";
import { useDatos } from "../useDatos";
import { PanelDePlanDeEmpresa } from "./PanelDePlanDeEmpresa";
import { precioDelPlan, type EmpresaConPlan } from "./tipos";

const SIN_FILTROS = { plan: "", estado: "" };

export function PantallaPlanPorEmpresa() {
  const { id } = useSuperadmin();
  const { datos: resumen, falla, recargar } = useDatos<{ con_plan: number; sin_plan: number; al_mes: Dinero }>("/superadmin/plan-por-empresa/resumen");
  const { datos: planes } = useDatos<Plan[]>("/superadmin/planes");
  const [editando, setEditando] = useState<EmpresaConPlan>();
  const lista = useLista<EmpresaConPlan, typeof SIN_FILTROS>({
    ruta: "/superadmin/plan-por-empresa",
    memoria: `nubecarga:superadmin:plan-por-empresa:${id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const columnas = useMemo<Columna<EmpresaConPlan>[]>(() => [
    { clave: "nombre", titulo: "Empresa", ordenable: true, celda: (e) => <><Link href={`/superadmin/empresas/${e.id}`} className="font-semibold text-azul hover:underline">{e.razon_social}</Link><span className="block text-gris tabular-nums">{e.ruc}</span></> },
    { clave: "plan", titulo: "Plan", ordenable: true, celda: (e) => e.plan?.nombre ?? <Etiqueta tono="alerta">Sin plan</Etiqueta> },
    { clave: "precio", titulo: "Precio acordado", celda: (e) => (e.plan ? precioDelPlan(e.plan) : "—") },
    { clave: "desde", titulo: "Desde", ordenable: true, celda: (e) => (e.plan ? <time dateTime={e.plan.desde} className="whitespace-nowrap tabular-nums">{fechaCorta(e.plan.desde)}</time> : "—") },
    { clave: "vehiculos", titulo: "Vehículos activos", ordenable: true, celda: (e) => <span className="tabular-nums">{e.vehiculos}</span> },
    { clave: "al_mes", titulo: "Estimado al mes", celda: (e) => <span className="font-semibold whitespace-nowrap tabular-nums">{e.plan ? dinero(e.plan.al_mes) : "—"}</span> },
    { clave: "estado", titulo: "Estado", celda: (e) => <Etiqueta tono={ESTADOS[e.estado].tono}>{ESTADOS[e.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (e) => <Boton tono="linea" tamano="chico" className="whitespace-nowrap" onClick={() => setEditando(e)} aria-label={`${e.plan ? "Cambiar" : "Asignar"} plan de ${e.razon_social}`}>{e.plan ? "Cambiar plan" : "Asignar plan"}</Boton> },
  ], []);

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Indicador titulo="Con plan" valor={resumen?.con_plan ?? "…"} detalle="empresas activas" tono="ok" />
        <Indicador titulo="Sin plan" valor={resumen?.sin_plan ?? "…"} detalle="empresas activas" tono="alerta" />
        <Indicador titulo="Estimado al mes" valor={resumen ? dinero(resumen.al_mes) : "…"} detalle="de las empresas activas" />
      </dl>
      <Listado
        titulo="Plan de cada empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(e) => e.id}
        cosa={["empresa", "empresas"]}
        buscador="Nombre o RUC"
        exportacion="/superadmin/plan-por-empresa/exportacion"
        vacio={lista.hayFiltros ? "Ninguna empresa coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay empresas. Créelas en «Empresas»."}
        nota="El estimado usa los vehículos activos de hoy: tractos y camiones en servicio, sin contar carretas. No es un comprobante ni un cobro."
        filtros={<>
          <Selector etiqueta="Plan" etiquetaOculta className="max-sm:w-full" value={lista.filtros.plan} onChange={(e) => lista.filtrar({ plan: e.target.value })}>
            <option value="">Todos los planes</option>
            {planes?.map((p) => <option key={p.codigo} value={p.codigo}>{p.nombre}</option>)}
            <option value="NINGUNO">Sin plan</option>
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="ACTIVO">Activas</option>
            <option value="SUSPENDIDO">Suspendidas</option>
          </Selector>
        </>}
      >
        {editando && <PanelDePlanDeEmpresa empresa={editando} alCerrar={() => setEditando(undefined)} alTerminar={(m) => { setEditando(undefined); avisar(m); recargar(); lista.recargar(); }} />}
      </Listado>
    </div>
  );
}
