"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Campo, EnlaceBoton, Etiqueta, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { useLista } from "@/lib/useLista";
import { soles } from "../tarifario/conceptos";
import { ConPermiso } from "./ConPermiso";
import { aLocal, CARGA_PROPIA, diaDe, ESTADOS, kilos, RUTA, type Viaje } from "./tipos";

type Resumen = { clientes: { id: string; razon_social: string }[]; unidades: { id: string; placa: string }[]; hay_carga_propia: boolean };

const SIN_FILTROS = { cliente: "", unidad: "", estado: "", modalidad: "", guia: "", desde: "", hasta: "" };
const falta = <span className="text-gris">Sin asignar</span>;

const COLUMNAS: Columna<Viaje>[] = [
  { clave: "numero", titulo: "Orden", ordenable: true, celda: (v) => <Link href={`${RUTA}/${v.id}`} className="font-semibold whitespace-nowrap text-azul hover:underline">{v.numero ?? "Borrador"}</Link> },
  { clave: "cliente", titulo: "Cliente", ordenable: true, celda: (v) => v.cliente },
  { clave: "ruta", titulo: "Ruta", ordenable: true, celda: (v) => v.ruta },
  { clave: "unidad", titulo: "Unidad", ordenable: true, celda: (v) => v.unidad ? <span className="whitespace-nowrap">{v.unidad}{v.carreta && <span className="block text-gris">{v.carreta}</span>}</span> : v.es_de_tercero ? <Etiqueta>De tercero</Etiqueta> : falta },
  { clave: "conductor", titulo: "Conductor", ordenable: true, celda: (v) => v.conductor ?? v.tercero ?? falta },
  { clave: "carga", titulo: "Carga", ordenable: true, celda: (v) => <>{v.carga}{v.peso_kg !== null && <span className="block whitespace-nowrap text-gris tabular-nums">{kilos(v.peso_kg)}</span>}</> },
  { clave: "flete", titulo: "Flete", ordenable: true, celda: (v) => <span className="font-semibold whitespace-nowrap tabular-nums">{v.subtotal === null ? "—" : soles(v.subtotal)}</span> },
  { clave: "salida", titulo: "Salida", ordenable: true, celda: (v) => v.salida ? <span className="whitespace-nowrap">{diaDe(aLocal(v.salida).slice(0, 10))}<span className="block text-gris tabular-nums">{aLocal(v.salida).slice(11)}</span></span> : "—" },
  { clave: "guia", titulo: "Guía", celda: (v) => v.guia === "Rechazada" || v.guia === "En espera" ? <Etiqueta tono={v.guia === "Rechazada" ? "critico" : "alerta"}>{v.guia}</Etiqueta> : <span className={`whitespace-nowrap ${v.guia?.includes("-") ? "" : "text-gris"}`}>{v.guia ?? "—"}</span> },
  { clave: "estado", titulo: "Estado", ordenable: true, celda: (v) => <Etiqueta ajustar tono={ESTADOS[v.estado].tono}>{ESTADOS[v.estado].nombre}</Etiqueta> },
];

export function PantallaViajes() {
  return <ConPermiso><Contenido /></ConPermiso>;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const lista = useLista<Viaje, typeof SIN_FILTROS>({ ruta: "/viajes", memoria: `nubecarga:viajes:${usuario.id}`, filtrosIniciales: SIN_FILTROS, ordenInicial: { clave: "reciente", direccion: "desc" } });
  const [r, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/viajes/resumen")
      .then((resumen) => { if (vigente) setResumen(resumen); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const { desde, hasta } = lista.filtros;
  return (
    <div className="grid grid-cols-1 gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <Listado
        titulo="Órdenes de viaje"
        lista={lista}
        columnas={COLUMNAS}
        claveDe={(v) => v.id}
        cosa={["orden", "órdenes"]}
        buscador="Orden, placa, cliente, conductor o transportista"
        exportacion="/viajes/exportacion"
        vacio={lista.hayFiltros ? "Ninguna orden coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : puede("PROGRAMAR_VIAJES") ? "Todavía no hay órdenes de viaje. Programe la primera con un cliente y una ruta." : "Todavía no hay órdenes de viaje."}
        acciones={puede("PROGRAMAR_VIAJES") && <EnlaceBoton tamano="chico" href={`${RUTA}/nueva`}>Nueva orden</EnlaceBoton>}
        nota="Cada orden lleva un número único que amarra guía, gastos, factura y liquidación. El flete no incluye IGV."
        filtros={<>
          <Selector etiqueta="Cliente" etiquetaOculta className="max-sm:w-full sm:max-w-64" value={lista.filtros.cliente} onChange={(e) => lista.filtrar({ cliente: e.target.value })}>
            <option value="">Todos los clientes</option>
            {r?.hay_carga_propia && <option value={CARGA_PROPIA}>Carga propia</option>}
            {r?.clientes.map((c) => <option key={c.id} value={c.id}>{c.razon_social}</option>)}
          </Selector>
          <Selector etiqueta="Unidad" etiquetaOculta className="max-sm:w-full" value={lista.filtros.unidad} onChange={(e) => lista.filtrar({ unidad: e.target.value })}>
            <option value="">Todas las unidades</option>
            {r?.unidades.map((u) => <option key={u.id} value={u.id}>{u.placa}</option>)}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            {Object.entries(ESTADOS).map(([codigo, e]) => <option key={codigo} value={codigo}>{e.nombre}</option>)}
          </Selector>
          <Selector etiqueta="Quién lo hace" etiquetaOculta className="max-sm:w-full" value={lista.filtros.modalidad} onChange={(e) => lista.filtrar({ modalidad: e.target.value })}>
            <option value="">Flota propia y terceros</option>
            <option value="PROPIO">Flota propia</option>
            <option value="TERCERIZADO">De terceros</option>
          </Selector>
          <Selector etiqueta="Guía" etiquetaOculta className="max-sm:w-full" value={lista.filtros.guia} onChange={(e) => lista.filtrar({ guia: e.target.value })}>
            <option value="">Con y sin guía</option>
            <option value="CON_GUIA">Con guía</option>
            <option value="SIN_EMITIR">Guía sin emitir</option>
            <option value="PENDIENTE_ENVIO">Guía en espera</option>
            <option value="RECHAZADA">Guía rechazada</option>
            <option value="SIN_GUIA">Salió sin guía</option>
          </Selector>
          {/* Si las fechas se cruzan, la otra se ajusta en vez de dar error. */}
          <Campo compacto etiqueta="Sale desde" type="date" className="max-sm:w-full" value={desde} onChange={(e) => lista.filtrar({ desde: e.target.value, hasta: hasta && e.target.value > hasta ? e.target.value : hasta })} />
          <Campo compacto etiqueta="Hasta" type="date" className="max-sm:w-full" value={hasta} onChange={(e) => lista.filtrar({ hasta: e.target.value, desde: e.target.value && desde > e.target.value ? e.target.value : desde })} />
        </>}
      />
    </div>
  );
}
