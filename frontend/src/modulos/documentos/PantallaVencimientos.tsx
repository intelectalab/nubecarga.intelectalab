"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { fechaCorta } from "@/lib/fechas";
import { useLista } from "@/lib/useLista";
import { cuantoFalta, ESTADOS, type EstadoDeVencimiento } from "./tipos";

type Vencimiento = {
  id: string;
  nombre: string;
  titular_id: string;
  titular: string;
  /** Tracto, Camión, Carreta o Conductor. */
  clase: string;
  es_conductor: boolean;
  numero: string;
  fecha_vencimiento: string;
  dias: number;
  responsable: string;
  estado: EstadoDeVencimiento;
};
type Resumen = { vencidos: number; en_7_dias: number; en_30_dias: number; origenes: string[]; tipos: { codigo: string; nombre: string }[] };

const fichaDe = (v: Vencimiento) => `/panel/${v.es_conductor ? "conductores" : "unidades"}/${v.titular_id}`;

const SIN_FILTROS = { origen: "", tipo: "", plazo: "", estado: "" };

export function PantallaVencimientos() {
  const { puede } = useSesion();
  if (!puede("VER_UNIDADES") && !puede("GESTIONAR_CONDUCTORES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver los vencimientos">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario } = useSesion();
  const lista = useLista<Vencimiento, typeof SIN_FILTROS>({
    ruta: "/vencimientos",
    memoria: `nubecarga:vencimientos:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "vence", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/vencimientos/resumen")
      .then((r) => { if (vigente) setResumen(r); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, []);

  const columnas: Columna<Vencimiento>[] = [
    { clave: "documento", titulo: "Documento", ordenable: true, celda: (v) => <span className="font-medium">{v.nombre.replaceAll("-", "\u2011")}</span> },
    { clave: "placa", titulo: "Pertenece a", ordenable: true, celda: (v) => (
      <>
        <Link href={fichaDe(v)} className="font-semibold text-azul hover:underline">{v.titular}</Link>
        <span className="block text-gris">{v.clase}</span>
      </>
    ) },
    { clave: "numero", titulo: "Número", ordenable: true, celda: (v) => <span className="wrap-anywhere">{v.numero}</span> },
    { clave: "vence", titulo: "Vence", ordenable: true, celda: (v) => <span className="whitespace-nowrap">{fechaCorta(v.fecha_vencimiento)}</span> },
    { clave: "faltan", titulo: "Faltan", celda: (v) => cuantoFalta(v.dias).replace(/^Faltan? /, "") },
    { clave: "responsable", titulo: "Responsable", celda: (v) => v.responsable },
    { clave: "estado", titulo: "Estado", celda: (v) => <Etiqueta tono={ESTADOS[v.estado].tono}>{ESTADOS[v.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (v) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={fichaDe(v)} aria-label={`Ver la ficha de ${v.titular}`}>Ver ficha</EnlaceBoton> },
  ];

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <Indicador titulo="Vencidos" valor={resumen?.vencidos ?? "…"} detalle={resumen ? (resumen.vencidos ? "Renovar ahora" : "Ninguno") : ""} tono={resumen?.vencidos ? "critico" : "ok"} />
        <Indicador titulo="Vencen en 7 días" valor={resumen?.en_7_dias ?? "…"} detalle="Crítico" tono="critico" />
        <Indicador titulo="Vencen en 30 días" valor={resumen?.en_30_dias ?? "…"} detalle="Programar" tono="alerta" />
        <Indicador titulo="Alertas enviadas hoy" valor="—" detalle="Aún no disponible" />
      </dl>
      <Listado
        titulo="Todo lo que vence"
        lista={lista}
        columnas={columnas}
        claveDe={(v) => v.id}
        cosa={["documento", "documentos"]}
        buscador="Placa, conductor o número"
        exportacion="/vencimientos/exportacion"
        vacio={lista.hayFiltros ? "Ningún documento coincide con lo que busca. Limpie los filtros para ver todos." : "Todavía no hay documentos con vencimiento. Súbalos desde la ficha de cada unidad o conductor."}
        nota="Solo unidades y conductores activos que usted puede ver. Los documentos de la empresa y las alertas por correo aún no están disponibles."
        filtros={<>
          <Selector etiqueta="Pertenece a" etiquetaOculta className="max-sm:w-full" value={lista.filtros.origen} onChange={(e) => lista.filtrar({ origen: e.target.value })}>
            <option value="">Todos</option>
            {resumen?.origenes.includes("VEHICULO") && <><option value="VEHICULO">Tractos y camiones</option><option value="CARRETA">Carretas</option></>}
            {resumen?.origenes.includes("CONDUCTOR") && <option value="CONDUCTOR">Conductores</option>}
            <option disabled>Empresa (aún no disponible)</option>
          </Selector>
          <Selector etiqueta="Documento" etiquetaOculta className="max-sm:w-full" value={lista.filtros.tipo} onChange={(e) => lista.filtrar({ tipo: e.target.value })}>
            <option value="">Todos los documentos</option>
            {resumen?.tipos.map((t) => <option key={t.codigo} value={t.codigo}>{t.nombre}</option>)}
          </Selector>
          <Selector etiqueta="Plazo" etiquetaOculta className="max-sm:w-full" value={lista.filtros.plazo} onChange={(e) => lista.filtrar({ plazo: e.target.value, estado: "" })}>
            <option value="">Cualquier fecha</option>
            {["30", "60", "90"].map((d) => <option key={d} value={d}>Próximos {d} días</option>)}
          </Selector>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value, plazo: "" })}>
            <option value="">Todos los estados</option>
            {Object.entries(ESTADOS).map(([codigo, { nombre }]) => <option key={codigo} value={codigo}>{nombre}</option>)}
          </Selector>
        </>}
      />
    </div>
  );
}
