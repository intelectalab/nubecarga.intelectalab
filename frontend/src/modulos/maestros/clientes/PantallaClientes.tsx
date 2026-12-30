"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSesion } from "@/components/marco/sesion";
import { Aviso, Boton, EnlaceBoton, Etiqueta, Indicador, Listado, Selector, type Columna } from "@/components/ui";
import { comoErrorDeApi, pedir, type ErrorDeApi } from "@/lib/api";
import { useLista } from "@/lib/useLista";
import { lugares, useUbigeos } from "@/lib/useUbigeos";
import { PanelDeCliente } from "./PanelDeCliente";
import { ESTADOS, type Cliente } from "./tipos";

const SIN_FILTROS = { estado: "", departamento: "", documento: "" };

/** Depende de un módulo que aún no existe. */
const PENDIENTE = <span className="text-gris"><span aria-hidden>—</span><span className="sr-only">Aún no disponible</span></span>;

export function PantallaClientes() {
  const { puede } = useSesion();
  if (!puede("GESTIONAR_CLIENTES")) return <Aviso tono="alerta" titulo="No tiene permiso para ver los clientes">Pídalo al administrador de su empresa.</Aviso>;
  return <Contenido />;
}

function Contenido() {
  const { usuario, puede } = useSesion();
  const veMargenes = puede("VER_MARGENES");
  const { ubigeos } = useUbigeos();
  const lista = useLista<Cliente, typeof SIN_FILTROS>({
    ruta: "/clientes",
    memoria: `nubecarga:clientes:${usuario.id}`,
    filtrosIniciales: SIN_FILTROS,
    ordenInicial: { clave: "nombre", direccion: "asc" },
  });
  const [resumen, setResumen] = useState<{ activos: number; inactivos: number }>();
  const [falla, setFalla] = useState<ErrorDeApi>();
  const [vuelta, setVuelta] = useState(0);
  const [registrando, setRegistrando] = useState(false);
  const [hecho, setHecho] = useState<string>();

  useEffect(() => {
    let vigente = true;
    pedir<{ activos: number; inactivos: number }>("/clientes/resumen")
      .then((r) => { if (vigente) { setResumen(r); setFalla(undefined); } })
      .catch((causa) => { if (vigente) setFalla(comoErrorDeApi(causa)); });
    return () => { vigente = false; };
  }, [vuelta]);

  const columnas: Columna<Cliente>[] = [
    { clave: "nombre", titulo: "Cliente", ordenable: true, celda: (c) => (
      <>
        <Link href={`/panel/clientes/${c.id}`} className="font-semibold text-azul hover:underline">{c.razon_social}</Link>
        {c.distrito && <span className="block text-gris">{c.distrito.distrito}, {c.distrito.departamento}</span>}
      </>
    ) },
    { clave: "documento", titulo: "RUC o DNI", ordenable: true, celda: (c) => <span className="tabular-nums">{c.numero_documento}</span> },
    { clave: "ordenes", titulo: "Órdenes", celda: () => PENDIENTE },
    { clave: "facturado", titulo: "Facturado", celda: () => PENDIENTE },
    ...(veMargenes ? [{ clave: "margen", titulo: "Margen", celda: () => PENDIENTE }] : []),
    { clave: "por_cobrar", titulo: "Por cobrar", celda: () => PENDIENTE },
    { clave: "dias_de_pago", titulo: "Días de pago", celda: () => PENDIENTE },
    { clave: "estado", titulo: "Estado", ordenable: true, celda: (c) => <Etiqueta tono={ESTADOS[c.estado].tono}>{ESTADOS[c.estado].nombre}</Etiqueta> },
    { clave: "acciones", titulo: "Acciones", acciones: true, celda: (c) => <EnlaceBoton tono="linea" tamano="chico" className="whitespace-nowrap" href={`/panel/clientes/${c.id}`} aria-label={`Ver la ficha de ${c.razon_social}`}>Ver ficha</EnlaceBoton> },
  ];

  return (
    <div className="grid gap-5">
      {falla && <Aviso tono="critico" titulo={falla.partes.titulo}>{falla.partes.detalle}</Aviso>}
      <dl className={`grid grid-cols-2 gap-3 ${veMargenes ? "xl:grid-cols-4" : ""}`}>
        <Indicador titulo="Clientes activos" valor={resumen?.activos ?? "…"} detalle={resumen ? `${resumen.inactivos} ${resumen.inactivos === 1 ? "inactivo" : "inactivos"}` : ""} />
        <Indicador titulo="Facturado del mes" valor="—" detalle="Aún no disponible" />
        {veMargenes && <Indicador titulo="Margen promedio" valor="—" detalle="Aún no disponible" />}
        {veMargenes && <Indicador titulo="Con margen negativo" valor="—" detalle="Aún no disponible" tono="critico" />}
      </dl>
      <Listado
        titulo="Clientes de la empresa"
        lista={lista}
        columnas={columnas}
        claveDe={(c) => c.id}
        cosa={["cliente", "clientes"]}
        buscador="Nombre, documento o contacto"
        exportacion="/clientes/exportacion"
        vacio={lista.hayFiltros ? "Ningún cliente coincide con lo que busca. Pruebe con otro nombre o limpie los filtros." : "Todavía no hay clientes. Registre el primero con su RUC o DNI."}
        hecho={hecho}
        acciones={<Boton tamano="chico" onClick={() => { setHecho(undefined); setRegistrando(true); }}>Registrar cliente</Boton>}
        nota={`Órdenes, facturado${veMargenes ? ", margen" : ""}, por cobrar y días de pago se llenarán cuando existan los viajes, la facturación y las cobranzas.`}
        filtros={<>
          <Selector etiqueta="Estado" etiquetaOculta className="max-sm:w-full" value={lista.filtros.estado} onChange={(e) => lista.filtrar({ estado: e.target.value })}>
            <option value="">Todos los estados</option>
            <option value="ACTIVO">Activos</option>
            <option value="INACTIVO">Inactivos</option>
          </Selector>
          <Selector etiqueta="Departamento" etiquetaOculta className="max-sm:w-full" value={lista.filtros.departamento} onChange={(e) => lista.filtrar({ departamento: e.target.value })}>
            <option value="">Todos los departamentos</option>
            {lugares(ubigeos, 2).map((d) => <option key={d.codigo} value={d.codigo}>{d.nombre}</option>)}
          </Selector>
          <Selector etiqueta="Documento" etiquetaOculta className="max-sm:w-full" value={lista.filtros.documento} onChange={(e) => lista.filtrar({ documento: e.target.value })}>
            <option value="">RUC y DNI</option>
            <option value="RUC">Solo RUC</option>
            <option value="DNI">Solo DNI</option>
          </Selector>
        </>}
      >
        {registrando && (
          <PanelDeCliente
            alCerrar={() => setRegistrando(false)}
            alTerminar={(mensaje) => { setRegistrando(false); setHecho(mensaje); setVuelta((v) => v + 1); lista.recargar(); }}
          />
        )}
      </Listado>
    </div>
  );
}
