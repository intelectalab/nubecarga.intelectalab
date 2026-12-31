"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, Campo, Etiqueta, Indicador, Listado, Selector, Tarjeta, type Columna } from "@/components/ui";
import { comoErrorDeApi, descargar, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCompleta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { AvisoDeError } from "@/modulos/acceso/AvisoDeError";
import { CARGA_PROPIA, RUTA } from "../viajes/tipos";
import { descargarArchivo, reintentar } from "./acciones";
import { ESTADOS_DE_GUIA, type EstadoDeGuia } from "./tipos";

type Fila = {
  id: string; viaje_id: string; numero: string | null; tipo: string; orden: number; cliente: string; ruta: string; unidad: string | null; carreta: string | null;
  /** Null si todavía no se emite. */
  emitida: string | null; estado: EstadoDeGuia; por_evento: boolean; prueba: boolean; intentos: number; rechazo: string | null;
};
type PorAtender = { id: string; viaje_id: string; orden: number; cliente: string; ruta: string; salida: string; es_de_tercero: boolean; /** Ya va en camino, o ya debía salir. */ grave: boolean; motivo: string };
type Resumen = {
  de_prueba: boolean; hay_carga_propia: boolean; cifras: { aceptadas: number; sin_emitir: number; en_espera: number; rechazadas: number };
  por_atender: { total: number; lista: PorAtender[] };
  clientes: { id: string; razon_social: string }[]; unidades: { id: string; placa: string }[];
};

const SIN_FILTROS = { tipo: "", cliente: "", unidad: "", estado: "", desde: "", hasta: "" };
/** Cuántos avisos se ven sin abrir el resto. */
const A_LA_VISTA = 5;

/** Todas las guías: qué falta atender, cómo está cada una y sus archivos. */
export function PantallaGuias() {
  if (useSesion().puede("EMITIR_GRE")) return <Contenido />;
  return <Aviso tono="alerta" titulo="No tiene permiso para ver las guías">Pídalo al administrador de su empresa.</Aviso>;
}

function Contenido() {
  const { usuario } = useSesion();
  const lista = useLista<Fila, typeof SIN_FILTROS>({ ruta: "/guias", memoria: `nubecarga:guias:${usuario.id}`, filtrosIniciales: SIN_FILTROS, ordenInicial: { clave: "emitida", direccion: "desc" } });
  const [r, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [ocupada, setOcupada] = useState<string>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/guias/resumen")
      .then((resumen) => { if (vigente) setResumen(resumen); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  /** Una acción a la vez; al terminar se vuelve a leer todo si algo pudo cambiar. */
  async function hacer(cual: string, accion: () => Promise<void>, cambia = false) {
    setOcupada(cual);
    setFalla(undefined);
    try {
      await accion();
    } catch (causa) {
      setFalla(comoErrorDeApi(causa));
    }
    setOcupada(undefined);
    if (cambia) {
      lista.recargar();
      setVuelta((n) => n + 1);
    }
  }

  const columnas: Columna<Fila>[] = [
    { clave: "documento", titulo: "Documento", ordenable: true, celda: (g) => <><Link href={`${RUTA}/${g.viaje_id}/guia`} className="font-semibold whitespace-nowrap text-azul tabular-nums hover:underline">{g.numero ?? "Sin número"}</Link>{g.prueba && <span className="block text-xs text-alerta-texto">Prueba, sin validez</span>}</> },
    { clave: "tipo", titulo: "Tipo", celda: (g) => g.tipo },
    { clave: "orden", titulo: "Orden", ordenable: true, celda: (g) => <Link href={`${RUTA}/${g.viaje_id}`} className="text-azul tabular-nums hover:underline">{g.orden}</Link> },
    { clave: "cliente", titulo: "Cliente", ordenable: true, celda: (g) => <>{g.cliente}<span className="block text-gris">{g.ruta}</span></> },
    { clave: "unidad", titulo: "Unidad", ordenable: true, celda: (g) => <span className="whitespace-nowrap">{g.unidad ?? "—"}{g.carreta && <span className="block text-gris">{g.carreta}</span>}</span> },
    { clave: "emitida", titulo: "Emitida", ordenable: true, celda: (g) => <span className="tabular-nums">{g.emitida ? fechaCompleta(g.emitida) : "—"}</span> },
    { clave: "estado", titulo: "Estado SUNAT", ordenable: true, celda: (g) => (
      <>
        <Etiqueta tono={ESTADOS_DE_GUIA[g.estado].tono}>{g.por_evento && g.estado === "ANULADA" ? "No corresponde" : ESTADOS_DE_GUIA[g.estado].nombre}</Etiqueta>
        {g.estado === "PENDIENTE_ENVIO" && <span className="mt-0.5 block text-gris">{g.intentos === 1 ? "1 intento" : `${g.intentos} intentos`}</span>}
        {g.rechazo && <span className="mt-0.5 block text-gris">{g.rechazo}</span>}
      </>
    ) },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (g) => g.estado === "ACEPTADA" && !g.por_evento
      ? <Boton tono="linea" tamano="chico" disabled={Boolean(ocupada)} cargando={ocupada === g.id && "Descargando…"} aria-label={`Descargar PDF de ${g.numero}`} onClick={() => hacer(g.id, () => descargarArchivo(g.id, "pdf"))}>PDF</Boton>
      : g.estado === "PENDIENTE_ENVIO" && <Boton tono="linea" tamano="chico" disabled={Boolean(ocupada)} cargando={ocupada === g.id && "Enviando…"} aria-label={`Reintentar la guía de la orden ${g.orden}`} onClick={() => hacer(g.id, () => reintentar(g.id), true)}>Reintentar</Boton> },
  ];

  const c = r?.cifras;
  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid grid-cols-1 gap-5">
      {r?.de_prueba && <Aviso tono="alerta" titulo="PRUEBA, sin validez">Las guías que se emiten aquí no llegan a SUNAT ni amparan un traslado. Es para ver cómo funciona hasta conectar el servicio de emisión.</Aviso>}
      <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Indicador titulo="Aceptadas este mes" valor={c?.aceptadas ?? "…"} detalle="del transportista y del remitente" tono="ok" />
        <Indicador titulo="Sin emitir" valor={c?.sin_emitir ?? "…"} detalle={c?.sin_emitir === 1 ? "viaje que sale hoy o ya debía salir" : "viajes que salen hoy o ya debían salir"} tono={c?.sin_emitir ? "critico" : "ok"} />
        <Indicador titulo="En espera" valor={c?.en_espera ?? "…"} detalle="reintentando el envío" tono={c?.en_espera ? "alerta" : "ok"} />
        <Indicador titulo="Rechazadas" valor={c?.rechazadas ?? "…"} detalle="últimos 30 días" tono={c?.rechazadas ? "critico" : "ok"} />
      </dl>
      {falla && <AvisoDeError error={falla} />}
      {r && r.por_atender.total > 0 && <PorAtender datos={r.por_atender} />}
      <Listado
        titulo="Últimas guías"
        lista={lista}
        columnas={columnas}
        claveDe={(g) => g.id}
        cosa={["guía", "guías"]}
        buscador="Número, orden, cliente o placa"
        exportacion="/guias/exportacion"
        vacio={lista.hayFiltros ? "Ninguna guía coincide con lo que busca. Pruebe con otro dato o limpie los filtros." : "Todavía no hay guías. Se emiten desde cada orden de viaje programada."}
        acciones={<Boton tono="linea" tamano="chico" disabled={!lista.meta?.total || Boolean(ocupada)} cargando={ocupada === "varias" && "Preparando…"} onClick={() => hacer("varias", () => descargar(`/guias/archivos?${lista.consulta}`))}>Descargar XML y CDR</Boton>}
        nota="Si SUNAT no responde, la guía queda en espera y NubeCarga reintenta. La alerta sigue a la vista hasta que la guía sea aceptada. Solo se descargan las aceptadas. Las guías por evento se emiten en SUNAT y aquí se anota su número."
        filtros={<>
          <Selector etiqueta="Tipo" etiquetaOculta className="max-sm:w-full" value={lista.filtros.tipo} onChange={(e) => lista.filtrar({ tipo: e.target.value })}>
            <option value="">Todos los tipos</option>
            <option value="TRANSPORTISTA">Del transportista</option>
            <option value="REMITENTE">Del remitente</option>
            <option value="POR_EVENTO">Por evento</option>
          </Selector>
          <Selector etiqueta="Cliente" etiquetaOculta className="max-sm:w-full sm:max-w-64" value={lista.filtros.cliente} onChange={(e) => lista.filtrar({ cliente: e.target.value })}>
            <option value="">Todos los clientes</option>
            {r?.hay_carga_propia && <option value={CARGA_PROPIA}>Carga propia</option>}
            {r?.clientes.map((x) => <option key={x.id} value={x.id}>{x.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Unidad" etiquetaOculta className="max-sm:w-full" value={lista.filtros.unidad} onChange={(e) => lista.filtrar({ unidad: e.target.value })}>
            <option value="">Todas las unidades</option>
            {r?.unidades.map((x) => <option key={x.id} value={x.id}>{x.placa}</option>)}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            {Object.entries(ESTADOS_DE_GUIA).map(([codigo, e]) => <option key={codigo} value={codigo}>{e.nombre}</option>)}
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="Emitida desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      />
    </div>
  );
}

function PorAtender({ datos }: { datos: Resumen["por_atender"] }) {
  const [todos, setTodos] = useState(false);
  const { total, lista } = datos;
  return (
    <Tarjeta>
      <h2 className="border-b border-linea px-4 py-3 font-bold text-azul">Por atender ({total})</h2>
      <ul className="divide-y divide-linea px-4">
        {(todos ? lista : lista.slice(0, A_LA_VISTA)).map((x) => (
          <li key={x.id} className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3">
            <div className="min-w-0 flex-1 basis-60">
              <p className={`font-semibold ${x.grave ? "text-critico" : "text-alerta-texto"}`}>{x.motivo}</p>
              <p className="text-sm text-gris">Orden {x.orden}, {x.cliente}. {x.ruta}. Salida: {fechaCompleta(x.salida)}</p>
            </div>
            <Link href={x.es_de_tercero ? `${RUTA}/${x.viaje_id}` : `${RUTA}/${x.viaje_id}/guia`} aria-label={`${x.es_de_tercero ? "Ver la orden" : "Ver la guía de la orden"} ${x.orden}`} className="inline-flex min-h-10 items-center text-sm font-medium text-azul hover:underline">{x.es_de_tercero ? "Ver la orden" : "Ver la guía"}</Link>
          </li>
        ))}
      </ul>
      {lista.length > A_LA_VISTA && !todos && <div className="border-t border-linea p-3"><Boton tono="linea" tamano="chico" onClick={() => setTodos(true)}>Ver todo ({lista.length})</Boton></div>}
      {todos && total > lista.length && <p className="border-t border-linea px-4 py-3 text-sm text-gris">Se muestran los {lista.length} más urgentes de {total}.</p>}
    </Tarjeta>
  );
}
