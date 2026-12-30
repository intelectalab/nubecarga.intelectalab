"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { useLista } from "@/lib/useLista";
import { CATEGORIAS } from "@/modulos/documentos/tipos";
import { PanelDeConductor } from "./PanelDeConductor";
import { PanelDeSctr } from "./PanelDeSctr";
import { situacion, type Conductor } from "./tipos";
import { Vigencia } from "./Vigencia";

type Resumen = { activos: number; inactivos: number; habilitados: number; con_sctr: number; licencias_por_vencer: number };

const SIN_FILTROS = { estado: "", categoria: "" };

export function PantallaConductores() {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_CONDUCTORES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver los conductores">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario } = useSesion();
  const { push } = useRouter();
  const lista = useLista<Conductor, typeof SIN_FILTROS>({
    ruta: "/conductores",
    memoria: `nubecarga:conductores:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<Resumen>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [ventana, setVentana] = useState<"registro" | "sctr">();
  const [hecho, setHecho] = useState<string>();
  const [vuelta, setVuelta] = useState(0);

  useEffect(() => {
    let vigente = true;
    pedir<Resumen>("/conductores/resumen")
      .then((r) => { if (vigente) setResumen(r); })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  function abrir(cual: "registro" | "sctr") {
    setHecho(undefined);
    setVentana(cual);
  }

  const columnas: Columna<Conductor>[] = [
    { clave: "nombre", titulo: "Conductor", ordenable: true, celda: (c) => (
      <>
        <Link href={`/panel/conductores/${c.id}`} className="font-semibold text-azul hover:underline">{c.apellidos}, {c.nombres}</Link>
        {c.telefono && <span className="block text-gris">{c.telefono}</span>}
      </>
    ) },
    { clave: "documento", titulo: "DNI o carné", ordenable: true, celda: (c) => <span className="tabular-nums">{c.numero_documento}</span> },
    { clave: "categoria", titulo: "Licencia", ordenable: true, celda: (c) => c.licencia ? <>{c.licencia.categoria}<span className="block whitespace-nowrap text-gris">{c.licencia.numero}</span></> : <span className="text-critico">Sin subir</span> },
    { clave: "licencia", titulo: "Vence licencia", ordenable: true, celda: (c) => c.licencia ? <Vigencia de={c.licencia} /> : "—" },
    { clave: "sctr", titulo: "Vence SCTR", ordenable: true, celda: (c) => <Vigencia de={c.sctr} /> },
    { clave: "estado", titulo: "Estado", celda: (c) => (
      <>
        <Etiqueta tono={situacion(c).tono}>{situacion(c).nombre}</Etiqueta>
        {c.estado === "ACTIVO" && c.problemas.length > 0 && <span className="mt-1 block text-sm text-gris">{c.problemas.join(". ")}</span>}
      </>
    ) },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (c) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/panel/conductores/${c.id}`} aria-label={`Ver la ficha de ${c.nombre}`}>Ver ficha</EnlaceBoton> },
  ];
  const de = (n?: number) => resumen ? `${n} de ${resumen.activos}` : "…";

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      {hecho && <Aviso tono="ok">{hecho}</Aviso>}
      <dl className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        <Indicador titulo="Conductores habilitados" valor={de(resumen?.habilitados)} detalle="Licencia y SCTR vigentes" tono={resumen && resumen.habilitados < resumen.activos ? "critico" : "ok"} />
        <Indicador titulo="SCTR vigente" valor={de(resumen?.con_sctr)} detalle="Conductores activos" tono={resumen && resumen.con_sctr < resumen.activos ? "critico" : "ok"} />
        <Indicador titulo="Licencias por vencer" valor={resumen?.licencias_por_vencer ?? "…"} detalle="En 30 días" tono="alerta" />
        <Indicador titulo="Con MATPEL" valor="—" detalle="Aún no disponible" />
        <Indicador titulo="Exámenes médicos por vencer" valor="—" detalle="Aún no disponible" />
      </dl>
      <Listado
        titulo="Conductores de la empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(c) => c.id}
        cosa={["conductor", "conductores"]}
        buscador="Nombre, documento o licencia"
        exportacion="/conductores/exportacion"
        vacio={lista.hayFiltros ? "Ningún conductor coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay conductores. Registre el primero con su DNI."}
        acciones={<>
          <Boton tono="linea" tamano="chico" onClick={() => abrir("sctr")}>Subir SCTR</Boton>
          <Boton tamano="chico" onClick={() => abrir("registro")}>Registrar conductor</Boton>
        </>}
        nota="Son datos personales de trabajadores: cada consulta queda en la auditoría. Órdenes, kilómetros y papeletas se verán cuando existan esos módulos."
        filtros={<>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="HABILITADO">Habilitados</option>
            <option value="NO_HABILITADO">No habilitados</option>
            <option value="INACTIVO">Inactivos</option>
          </Selector>
          <Selector etiqueta="Categoría" etiquetaOculta className="max-sm:w-full" value={lista.filtros.categoria} onChange={(e) => lista.filtrar({ categoria: e.target.value })}>
            <option value="">Todas las categorías</option>
            {CATEGORIAS.map((c) => <option key={c} value={c}>{c}</option>)}
          </Selector>
        </>}
      >
        {ventana === "registro" && <PanelDeConductor alCerrar={() => setVentana(undefined)} alTerminar={(_, id) => push(`/panel/conductores/${id}`)} />}
        {ventana === "sctr" && <PanelDeSctr alCerrar={() => setVentana(undefined)} alTerminar={(mensaje) => { setVentana(undefined); setHecho(mensaje); setVuelta((v) => v + 1); lista.recargar(); }} />}
      </Listado>
    </div>
  );
}
